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
        $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
        return $base . '/.well-known/oauth-protected-resource';
    }
}
