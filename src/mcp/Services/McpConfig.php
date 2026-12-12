<?php

namespace Mcp\Services;

/**
 * Réglages .env du serveur MCP.
 *
 *   MCP_ENABLED                 true pour servir /mcp (sinon 404)
 *   MCP_DEV_ALLOW_JWT           true pour accepter un JWT cmem2 sur /mcp (dev seulement :
 *                               ignoré quand APP_ENV=production)
 *   MCP_RATE_LIMIT_PER_MINUTE   requêtes /mcp par usager et par minute (défaut 120)
 *   MCP_ALLOWED_ORIGINS         origines navigateur admises en plus de ALLOWED_ORIGINS
 *                               (défaut https://claude.ai,https://claude.com)
 *   MCP_CIMD_ENABLED            false pour refuser les client_id en URL (CIMD, défaut true)
 */
final class McpConfig
{
    /** Versions du protocole MCP acceptées, la plus récente en premier. */
    public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private static function flag(string $key): bool
    {
        return filter_var($_ENV[$key] ?? getenv($key) ?: 'false', FILTER_VALIDATE_BOOLEAN);
    }

    private static function isProduction(): bool
    {
        return defined('APP_ENV') && APP_ENV === 'production';
    }

    public static function enabled(): bool
    {
        return self::flag('MCP_ENABLED');
    }

    public static function devJwtAllowed(): bool
    {
        return self::flag('MCP_DEV_ALLOW_JWT') && !self::isProduction();
    }

    public static function devJwtRequestedInProduction(): bool
    {
        return self::flag('MCP_DEV_ALLOW_JWT') && self::isProduction();
    }

    public static function rateLimitPerMinute(): int
    {
        $v = (int) ($_ENV['MCP_RATE_LIMIT_PER_MINUTE'] ?? 120);
        return $v > 0 ? $v : 120;
    }

    /** @return string[] */
    public static function allowedOrigins(): array
    {
        $extra = array_filter(array_map('trim', explode(',', (string) ($_ENV['MCP_ALLOWED_ORIGINS'] ?? 'https://claude.ai,https://claude.com'))));
        $base  = defined('ALLOWED_ORIGINS') && is_array(ALLOWED_ORIGINS) ? ALLOWED_ORIGINS : [];
        return array_values(array_unique(array_merge($base, $extra)));
    }

    /** URL des métadonnées de ressource protégée (RFC 9728), annoncée dans le 401. */
    public static function resourceMetadataUrl(): string
    {
        return self::issuer() . '/.well-known/oauth-protected-resource';
    }

    // ------------------------------------------------------------------
    // OAuth 2.1 (phase 2)
    // ------------------------------------------------------------------

    /** Scopes de lecture (C2 : l'écriture viendra par une seconde autorisation, phase 3). */
    public const READ_SCOPES = ['calendar.read', 'tasks.read'];

    /** Scopes d'écriture (phase 3) : accordés seulement si l'usager coche la case de la page de consentement (C2). */
    public const WRITE_SCOPES = ['calendar.write', 'tasks.write'];

    public const OFFLINE_SCOPE = 'offline_access';

    public const CODE_TTL_SECONDS    = 600;
    public const ACCESS_TTL_SECONDS  = 3600;
    public const REFRESH_TTL_SECONDS = 2592000; // 30 jours

    /** Préfixes des jetons opaques (seule leur empreinte SHA-256 est stockée). */
    public const ACCESS_PREFIX  = 'cmo_at_';
    public const REFRESH_PREFIX = 'cmo_rt_';

    /** @return string[] */
    public static function supportedScopes(): array
    {
        return array_merge(self::READ_SCOPES, self::WRITE_SCOPES, [self::OFFLINE_SCOPE]);
    }

    /** Scopes accordés quand le client n'en demande aucun : lecture seule. */
    public static function defaultScopes(): array
    {
        return array_merge(self::READ_SCOPES, [self::OFFLINE_SCOPE]);
    }

    /** Émetteur (RFC 8414) = BASE_URL, sans barre finale : dev et prod répondent chacun pour eux. */
    public static function issuer(): string
    {
        return defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
    }

    /** Ressource protégée = URL exacte saisie dans Claude. */
    public static function resourceUrl(): string
    {
        return self::issuer() . '/mcp';
    }

    /** URL de retour exactes admises à l'enregistrement (en plus du loopback http). */
    public static function allowedRedirectUris(): array
    {
        $raw = (string) ($_ENV['MCP_OAUTH_REDIRECT_URIS'] ?? 'https://claude.ai/api/mcp/auth_callback,https://claude.com/api/mcp/auth_callback');
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /** CIMD (client_id = URL d'un document de métadonnées, #735) ; actif par défaut. */
    public static function cimdEnabled(): bool
    {
        return filter_var($_ENV['MCP_CIMD_ENABLED'] ?? getenv('MCP_CIMD_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN);
    }

    /** Document CIMD de test (GET /oauth/dev-client-metadata) : jamais en production. */
    public static function cimdTestDocumentAllowed(): bool
    {
        return !self::isProduction();
    }

    /** Enregistrements DCR par IP et par heure (aussi : documents CIMD lus par IP et par heure). */
    public static function registerPerHour(): int
    {
        $v = (int) ($_ENV['MCP_OAUTH_REGISTER_PER_HOUR'] ?? 100);
        return $v > 0 ? $v : 100;
    }

    /** Appels /oauth/token par IP et par minute (Claude sort de quelques adresses partagées). */
    public static function tokenPerMinute(): int
    {
        $v = (int) ($_ENV['MCP_OAUTH_TOKEN_PER_MINUTE'] ?? 300);
        return $v > 0 ? $v : 300;
    }

    /** Rétention du journal mcp_audit, en jours. */
    public static function auditRetentionDays(): int
    {
        $v = (int) ($_ENV['MCP_AUDIT_RETENTION_DAYS'] ?? 365);
        return $v > 0 ? $v : 365;
    }
}
