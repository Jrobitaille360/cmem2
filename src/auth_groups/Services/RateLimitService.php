<?php

namespace AuthGroups\Services;

use Database;

/**
 * Service de rate limiting pour les endpoints d'authentification.
 *
 * Logique par endpoint :
 *   - login    : enregistre les ÉCHECS uniquement ; efface sur succès
 *   - send-code: enregistre CHAQUE appel (prévenir le bombing d'emails)
 *
 * Seuil : RATE_LIMIT_AUTH_MAX_ATTEMPTS tentatives dans RATE_LIMIT_AUTH_WINDOW_MINUTES minutes
 * par couple (email + IP). Retourne faux si la limite est atteinte.
 */
class RateLimitService
{
    // -----------------------------------------------------------------------
    // API publique
    // -----------------------------------------------------------------------

    /**
     * Vérifie si le couple (email, IP) a dépassé la limite pour un endpoint.
     *
     * @param  string   $email
     * @param  string   $endpoint      'login' | 'send-code' | tout autre nom de bucket (VARCHAR(20))
     * @param  int|null $maxOverride    Seuil spécifique à ce endpoint, sinon RATE_LIMIT_AUTH_MAX_ATTEMPTS
     * @param  int|null $windowOverride Fenêtre (minutes) spécifique, sinon RATE_LIMIT_AUTH_WINDOW_MINUTES
     * @return bool     true = sous la limite (requête autorisée)
     *                  false = limite dépassée → retourner 429
     */
    public static function check(string $email, string $endpoint, ?int $maxOverride = null, ?int $windowOverride = null): bool
    {
        if (!ENABLE_RATE_LIMITING) {
            return true;
        }

        $ip      = self::getClientIp();
        $max     = $maxOverride    ?? (defined('RATE_LIMIT_AUTH_MAX_ATTEMPTS')    ? RATE_LIMIT_AUTH_MAX_ATTEMPTS    : 5);
        $window  = $windowOverride ?? (defined('RATE_LIMIT_AUTH_WINDOW_MINUTES')  ? RATE_LIMIT_AUTH_WINDOW_MINUTES  : 10);

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts
              WHERE email      = :email
                AND ip_address = :ip
                AND endpoint   = :endpoint
                AND created_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)'
        );
        $stmt->execute([
            'email'    => strtolower(trim($email)),
            'ip'       => $ip,
            'endpoint' => $endpoint,
            'window'   => $window,
        ]);

        return (int) $stmt->fetchColumn() < $max;
    }

    /**
     * Comme check(), mais toutes IP confondues : la limite suit la clé (ex. un appareil),
     * pas l'adresse. Une limite <= 0 désactive le contrôle.
     */
    public static function checkKey(string $key, string $endpoint, int $max, int $windowMinutes): bool
    {
        if (!ENABLE_RATE_LIMITING || $max <= 0) {
            return true;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM login_attempts
              WHERE email      = :email
                AND endpoint   = :endpoint
                AND created_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)'
        );
        $stmt->execute([
            'email'    => strtolower(trim($key)),
            'endpoint' => $endpoint,
            'window'   => $windowMinutes,
        ]);

        return (int) $stmt->fetchColumn() < $max;
    }

    /**
     * Enregistre une tentative (échec pour login, tout appel pour send-code).
     *
     * @param string $email
     * @param string $endpoint  'login' | 'send-code'
     */
    public static function record(string $email, string $endpoint): void
    {
        if (!ENABLE_RATE_LIMITING) {
            return;
        }

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'INSERT INTO login_attempts (email, ip_address, endpoint)
             VALUES (:email, :ip, :endpoint)'
        );
        $stmt->execute([
            'email'    => strtolower(trim($email)),
            'ip'       => self::getClientIp(),
            'endpoint' => $endpoint,
        ]);
    }

    /**
     * Supprime les tentatives d'un couple (email, IP) sur un endpoint.
     * Appelé après un login réussi pour réinitialiser le compteur.
     *
     * @param string $email
     * @param string $endpoint
     */
    public static function clear(string $email, string $endpoint): void
    {
        if (!ENABLE_RATE_LIMITING) {
            return;
        }

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'DELETE FROM login_attempts
              WHERE email      = :email
                AND ip_address = :ip
                AND endpoint   = :endpoint'
        );
        $stmt->execute([
            'email'    => strtolower(trim($email)),
            'ip'       => self::getClientIp(),
            'endpoint' => $endpoint,
        ]);
    }

    /**
     * Supprime les tentatives expirées (pour le cron de nettoyage).
     *
     * @return int Nombre de lignes supprimées
     */
    public static function deleteExpired(): int
    {
        $window = self::retentionMinutes();
        $db     = Database::getInstance()->getConnection();
        $stmt   = $db->prepare(
            'DELETE FROM login_attempts
              WHERE created_at < DATE_SUB(NOW(), INTERVAL :window MINUTE)'
        );
        $stmt->execute(['window' => $window]);
        return $stmt->rowCount();
    }

    /**
     * Durée de conservation des tentatives : la plus longue fenêtre qui les lit
     * (rate limit par couple courriel + IP, tri de risque RiskService, limites
     * d'inscription SignupGuardService).
     */
    public static function retentionMinutes(): int
    {
        $rate = defined('RATE_LIMIT_AUTH_WINDOW_MINUTES') ? (int) RATE_LIMIT_AUTH_WINDOW_MINUTES : 10;
        return max($rate, RiskService::windowMinutes(), SignupGuardService::WINDOW_MINUTES);
    }

    // -----------------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------------

    /**
     * Retourne l'adresse IP réelle du client.
     * Public : sert aussi de clé d'identification pour les endpoints publics anonymes
     * (ex. booking) qui n'ont pas d'email à passer à check()/record().
     */
    public static function getClientIp(): string
    {
        $trusted = defined('TRUSTED_PROXIES') ? TRUSTED_PROXIES : [];
        return self::resolveClientIp($_SERVER, is_array($trusted) ? $trusted : []);
    }

    /**
     * X-Forwarded-For n'est honoré que si la connexion vient d'un proxy de confiance
     * (TRUSTED_PROXIES) : sinon n'importe quel client peut le forger et contourner
     * toutes les limites par IP.
     *
     * @param array    $server  $_SERVER ou équivalent
     * @param string[] $trusted IP des proxies de confiance
     */
    public static function resolveClientIp(array $server, array $trusted): string
    {
        $remote = $server['REMOTE_ADDR'] ?? '0.0.0.0';

        if (!empty($server['HTTP_X_FORWARDED_FOR']) && in_array($remote, $trusted, true)) {
            // Première IP de la chaîne = client original
            $ip = trim(explode(',', $server['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return $remote;
    }
}
