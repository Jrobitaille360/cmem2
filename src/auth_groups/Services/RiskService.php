<?php

namespace AuthGroups\Services;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Utils\Response;
use Database;

/**
 * Tri de risque bon marché, exécuté avant bcrypt (login) et avant tout envoi de
 * courriel (send-code, pwd-reset-req, verify-email-req). Plan login-bot-defense, phase 2.
 *
 * Signaux (table login_attempts, sans nouvelle table) :
 *   - email  : tentatives sur ce courriel pour cet endpoint, TOUTES IP confondues,
 *              sur RISK_WINDOW_MINUTES (credential stuffing distribué) ;
 *   - global : tentatives sur cet endpoint, tous courriels, sur la dernière minute
 *              (mode attaque) ;
 *   - appareil connu : device_id associé au compte dans device_tokens (actif).
 *
 * Verdict : allow | challenge | drop. Un appareil connu passe toujours (pas de
 * verrouillage du vrai usager par un attaquant). En mode `observe` (défaut tant que
 * le client ne gère pas le CAPTCHA), challenge est journalisé puis laissé passer ;
 * en mode `enforce`, challenge exige un jeton Turnstile (CaptchaService, phase 3).
 * drop est toujours appliqué, jeton ou non.
 */
class RiskService
{
    public const ALLOW     = 'allow';
    public const CHALLENGE = 'challenge';
    public const DROP      = 'drop';

    // -----------------------------------------------------------------------
    // Décision (pure)
    // -----------------------------------------------------------------------

    /**
     * @param array{email:int,global:int} $counts
     * @param array{enabled?:bool,email_challenge?:int,email_drop?:int,global_per_min?:int} $cfg
     */
    public static function decide(array $counts, bool $knownDevice, array $cfg): string
    {
        if (empty($cfg['enabled']) || $knownDevice) {
            return self::ALLOW;
        }

        $email  = (int) ($counts['email'] ?? 0);
        $global = (int) ($counts['global'] ?? 0);

        if ($email >= (int) $cfg['email_drop']) {
            return self::DROP;
        }
        if ($email >= (int) $cfg['email_challenge'] || $global >= (int) $cfg['global_per_min']) {
            return self::CHALLENGE;
        }
        return self::ALLOW;
    }

    /** Verdict effectivement appliqué selon le mode (observe par défaut). */
    public static function effective(string $verdict, string $mode): string
    {
        if ($verdict === self::CHALLENGE && $mode !== 'enforce') {
            return self::ALLOW;
        }
        return $verdict;
    }

    // -----------------------------------------------------------------------
    // Signaux (base)
    // -----------------------------------------------------------------------

    /** @return array{email:int,global:int} */
    public static function counts(string $email, string $endpoint): array
    {
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts
              WHERE email = :email AND endpoint = :endpoint
                AND created_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)'
        );
        $stmt->execute([
            'email'    => strtolower(trim($email)),
            'endpoint' => $endpoint,
            'window'   => self::windowMinutes(),
        ]);
        $emailCount = (int) $stmt->fetchColumn();

        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts
              WHERE endpoint = :endpoint
                AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)'
        );
        $stmt->execute(['endpoint' => $endpoint]);

        return ['email' => $emailCount, 'global' => (int) $stmt->fetchColumn()];
    }

    /** Appareil actif (non révoqué, non expiré) du compte. */
    public static function isKnownDevice(int $userId, ?string $deviceId): bool
    {
        $deviceId = trim((string) $deviceId);
        if ($userId <= 0 || $deviceId === '') {
            return false;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT 1 FROM device_tokens
              WHERE user_id = :uid AND device_id = :did
                AND revoked_at IS NULL AND expires_at > NOW()
              LIMIT 1'
        );
        $stmt->execute(['uid' => $userId, 'did' => $deviceId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Verdict brut pour (courriel, endpoint, appareil). */
    public static function assess(string $email, string $endpoint, ?string $deviceId = null): string
    {
        $cfg = self::config();
        if (!$cfg['enabled']) {
            return self::ALLOW;
        }

        $counts  = self::counts($email, $endpoint);
        $verdict = self::decide($counts, false, $cfg);

        // Requête appareil seulement si elle peut changer le verdict
        if ($verdict !== self::ALLOW && trim((string) $deviceId) !== '') {
            $stmt = Database::getInstance()->getConnection()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([strtolower(trim($email))]);
            $userId = (int) $stmt->fetchColumn();
            if (self::isKnownDevice($userId, $deviceId)) {
                $verdict = self::ALLOW;
            }
        }

        if ($verdict !== self::ALLOW) {
            LogService::warning('Risque ' . $verdict . ' (' . $cfg['mode'] . ')', [
                'email'    => $email,
                'endpoint' => $endpoint,
                'counts'   => $counts,
                'ip'       => RateLimitService::getClientIp(),
            ]);
        }

        return $verdict;
    }

    /**
     * Verdict après défi CAPTCHA (phase 3). Turnstile indisponible = échec ouvert :
     * la requête passe (drop reste appliqué en amont, indépendamment du jeton).
     */
    public static function resolveChallenge(string $captchaResult): string
    {
        return in_array($captchaResult, [CaptchaService::VALID, CaptchaService::UNAVAILABLE], true)
            ? self::ALLOW
            : self::CHALLENGE;
    }

    /**
     * Applique le verdict : envoie la réponse 429 et retourne true si la requête
     * doit s'arrêter là (avant bcrypt / avant envoi de courriel).
     * Un challenge appliqué (enforce) est levé par un jeton Turnstile valide ;
     * siteverify n'est appelé que dans ce cas.
     */
    public static function blockIfRisky(string $email, string $endpoint, ?string $deviceId = null, mixed $captchaToken = null): bool
    {
        $verdict = self::effective(self::assess($email, $endpoint, $deviceId), self::config()['mode']);

        if ($verdict === self::CHALLENGE) {
            $captcha = CaptchaService::verify(is_string($captchaToken) ? $captchaToken : null);
            $verdict = self::resolveChallenge($captcha);
            if ($captcha === CaptchaService::UNAVAILABLE) {
                LogService::warning('CAPTCHA indisponible : défi levé (échec ouvert)', ['email' => $email, 'endpoint' => $endpoint]);
            } elseif ($captcha === CaptchaService::INVALID) {
                LogService::warning('CAPTCHA invalide', ['email' => $email, 'endpoint' => $endpoint]);
            }
        }

        if ($verdict === self::DROP) {
            LoggingMiddleware::logExit(429);
            Response::error('Trop de tentatives', [
                'error'   => 'RATE_LIMIT_EXCEEDED',
                'message' => 'Trop de tentatives. Réessayez plus tard.',
            ], 429);
            return true;
        }
        if ($verdict === self::CHALLENGE) {
            LoggingMiddleware::logExit(429);
            Response::error('Vérification requise', [
                'error'    => 'CHALLENGE_REQUIRED',
                'message'  => 'Une vérification supplémentaire est requise.',
                'site_key' => CaptchaService::siteKey(),
            ], 429);
            return true;
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Configuration
    // -----------------------------------------------------------------------

    public static function windowMinutes(): int
    {
        return defined('RISK_WINDOW_MINUTES') ? max(1, (int) RISK_WINDOW_MINUTES) : 15;
    }

    /** @return array{enabled:bool,mode:string,email_challenge:int,email_drop:int,global_per_min:int} */
    public static function config(): array
    {
        return [
            'enabled'         => (defined('RISK_ENABLED') ? (bool) RISK_ENABLED : true)
                                 && (defined('ENABLE_RATE_LIMITING') ? (bool) ENABLE_RATE_LIMITING : true),
            'mode'            => defined('RISK_MODE') ? (string) RISK_MODE : 'observe',
            'email_challenge' => defined('RISK_EMAIL_CHALLENGE') ? (int) RISK_EMAIL_CHALLENGE : 10,
            'email_drop'      => defined('RISK_EMAIL_DROP') ? (int) RISK_EMAIL_DROP : 50,
            'global_per_min'  => defined('RISK_GLOBAL_PER_MIN') ? (int) RISK_GLOBAL_PER_MIN : 100,
        ];
    }
}
