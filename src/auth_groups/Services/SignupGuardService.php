<?php

namespace AuthGroups\Services;

use Database;

/**
 * Défense anti-bot à l'inscription (plan login-bot-defense, phase 5).
 *
 *   - filtre bon marché : domaines jetables (liste locale) et parties locales triviales ;
 *   - limites d'inscription par IP et globale, sur une heure glissante
 *     (login_attempts, endpoint « signup ») ;
 *   - purge des comptes pending jamais vérifiés (appelée par MaintenanceService).
 *
 * « Inscription » = création de compte par /users/register, ou envoi d'un code OTP
 * à un courriel inconnu (le compte sera créé par /auth/verify-code).
 */
class SignupGuardService
{
    public const ENDPOINT = 'signup';

    /** Fenêtre des limites d'inscription, en minutes. */
    public const WINDOW_MINUTES = 60;

    /** Parties locales refusées telles quelles (en plus de celles d'un seul caractère). */
    private const TRIVIAL_LOCAL_PARTS = [
        'test', 'testing', 'asdf', 'asdfgh', 'qwerty', 'azerty', 'abc', 'abcd', 'abcdef',
        'aaa', 'aaaa', 'xxx', 'xxxx', 'foo', 'bar', 'foobar', 'none', 'null', 'fake', 'spam',
    ];

    private static ?array $disposable = null;

    // -----------------------------------------------------------------------
    // Filtre
    // -----------------------------------------------------------------------

    public static function isAcceptableEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        $at    = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $local  = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        if (strlen($local) < 2 || in_array($local, self::TRIVIAL_LOCAL_PARTS, true)) {
            return false;
        }

        // Domaine jetable ou l'un de ses sous-domaines
        $list = self::disposableDomains();
        $labels = explode('.', $domain);
        for ($i = 0; $i < count($labels) - 1; $i++) {
            if (isset($list[implode('.', array_slice($labels, $i))])) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string,true> */
    private static function disposableDomains(): array
    {
        if (self::$disposable === null) {
            self::$disposable = [];
            $file = __DIR__ . '/../data/disposable_domains.txt';
            foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
                $line = strtolower(trim($line));
                if ($line !== '' && $line[0] !== '#') {
                    self::$disposable[$line] = true;
                }
            }
        }
        return self::$disposable;
    }

    // -----------------------------------------------------------------------
    // Limites
    // -----------------------------------------------------------------------

    /**
     * @param array{ip:int,global:int} $counts
     * @param array{enabled:bool,per_ip_hour:int,global_hour:int} $cfg
     */
    public static function decideSignup(array $counts, array $cfg): bool
    {
        return self::verdictSignup($counts, $cfg) !== RiskService::DROP;
    }

    /**
     * Verdict d'inscription : drop au-delà des limites dures (SIGNUP_MAX_*),
     * challenge au-delà des seuils de défi (SIGNUP_CHALLENGE_*), sinon allow.
     * Un seuil à 0 est désactivé.
     *
     * @param array{ip:int,global:int} $counts
     * @param array{enabled:bool,per_ip_hour:int,global_hour:int,challenge_per_ip_hour?:int,challenge_global_hour?:int} $cfg
     */
    public static function verdictSignup(array $counts, array $cfg): string
    {
        if (empty($cfg['enabled'])) {
            return RiskService::ALLOW;
        }
        $over = fn (int $count, int $limit): bool => $limit > 0 && $count >= $limit;
        $ip     = (int) $counts['ip'];
        $global = (int) $counts['global'];

        if ($over($ip, (int) $cfg['per_ip_hour']) || $over($global, (int) $cfg['global_hour'])) {
            return RiskService::DROP;
        }
        if ($over($ip, (int) ($cfg['challenge_per_ip_hour'] ?? 0))
            || $over($global, (int) ($cfg['challenge_global_hour'] ?? 0))) {
            return RiskService::CHALLENGE;
        }
        return RiskService::ALLOW;
    }

    /**
     * Verdict appliqué : en observe, un challenge passe ; en enforce, il est levé par
     * un jeton valide ou par Turnstile indisponible (échec ouvert). drop jamais levé.
     * $captcha n'est appelé que pour un challenge appliqué.
     *
     * @param callable():string $captcha résultat CaptchaService (valid|invalid|missing|unavailable)
     */
    public static function finalVerdict(string $verdict, string $mode, callable $captcha): string
    {
        $verdict = RiskService::effective($verdict, $mode);
        if ($verdict !== RiskService::CHALLENGE) {
            return $verdict;
        }
        return RiskService::resolveChallenge($captcha());
    }

    /** Verdict appliqué pour une inscription par /users/register. Journalise défi et refus. */
    public static function checkSignup(string $email, mixed $captchaToken = null): string
    {
        $ip      = RateLimitService::getClientIp();
        $counts  = self::signupCounts($ip);
        $verdict = self::verdictSignup($counts, self::config());
        if ($verdict === RiskService::ALLOW) {
            return $verdict;
        }

        $mode     = RiskService::config()['mode'];
        $captcha  = null;
        $final    = self::finalVerdict($verdict, $mode, function () use ($captchaToken, &$captcha): string {
            return $captcha = CaptchaService::verify(is_string($captchaToken) ? $captchaToken : null);
        });

        LogService::warning('Inscription : risque ' . $verdict . ' (' . $mode . ')', [
            'email'   => $email,
            'ip'      => $ip,
            'counts'  => $counts,
            'captcha' => $captcha,
            'final'   => $final,
        ]);
        return $final;
    }

    /** @return array{ip:int,global:int} */
    public static function signupCounts(string $ip): array
    {
        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'SELECT COUNT(*) AS global_count, COALESCE(SUM(ip_address = :ip), 0) AS ip_count
               FROM login_attempts
              WHERE endpoint = :endpoint
                AND created_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)'
        );
        $stmt->execute(['ip' => $ip, 'endpoint' => self::ENDPOINT, 'window' => self::WINDOW_MINUTES]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        return ['ip' => (int) ($row['ip_count'] ?? 0), 'global' => (int) ($row['global_count'] ?? 0)];
    }

    /** L'IP courante peut-elle encore s'inscrire ? Journalise le refus. */
    public static function allowSignup(string $email): bool
    {
        $ip     = RateLimitService::getClientIp();
        $counts = self::signupCounts($ip);
        if (self::decideSignup($counts, self::config())) {
            return true;
        }
        LogService::warning('Limite d\'inscription atteinte', ['email' => $email, 'ip' => $ip, 'counts' => $counts]);
        return false;
    }

    public static function record(string $email): void
    {
        RateLimitService::record($email, self::ENDPOINT);
    }

    /** @return array{enabled:bool,per_ip_hour:int,global_hour:int,challenge_per_ip_hour:int,challenge_global_hour:int} */
    public static function config(): array
    {
        return [
            'enabled'               => defined('ENABLE_RATE_LIMITING') ? (bool) ENABLE_RATE_LIMITING : true,
            'per_ip_hour'           => defined('SIGNUP_MAX_PER_IP_HOUR') ? (int) SIGNUP_MAX_PER_IP_HOUR : 10,
            'global_hour'           => defined('SIGNUP_MAX_GLOBAL_HOUR') ? (int) SIGNUP_MAX_GLOBAL_HOUR : 100,
            'challenge_per_ip_hour' => defined('SIGNUP_CHALLENGE_PER_IP_HOUR') ? (int) SIGNUP_CHALLENGE_PER_IP_HOUR : 3,
            'challenge_global_hour' => defined('SIGNUP_CHALLENGE_GLOBAL_HOUR') ? (int) SIGNUP_CHALLENGE_GLOBAL_HOUR : 30,
        ];
    }

    // -----------------------------------------------------------------------
    // Purge
    // -----------------------------------------------------------------------

    public static function purgeDays(): int
    {
        return defined('SIGNUP_PENDING_PURGE_DAYS') ? max(0, (int) SIGNUP_PENDING_PURGE_DAYS) : 7;
    }

    /**
     * Comptes à purger : en attente d'approbation, courriel jamais vérifié, jamais
     * connectés, simples usagers, non supprimés, créés il y a plus de $days jours.
     * Un compte invité est approuvé à la création, donc jamais concerné.
     *
     * @return int[]
     */
    public static function findPurgeablePending(\PDO $db, int $days): array
    {
        if ($days <= 0) {
            return [];
        }
        $stmt = $db->prepare(
            "SELECT id FROM users
              WHERE access_status = 'pending'
                AND email_verified = 0
                AND last_login IS NULL
                AND role = 'UTILISATEUR'
                AND deleted_at IS NULL
                AND created_at < NOW() - INTERVAL ? DAY"
        );
        $stmt->execute([$days]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
