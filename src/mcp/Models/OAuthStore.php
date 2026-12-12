<?php

namespace Mcp\Models;

use Database;
use Mcp\Services\McpConfig;
use PDO;

/**
 * Stockage OAuth du serveur MCP (migration docs/20261212_mcp_oauth.sql).
 * Codes et jetons : seule l'empreinte SHA-256 est stockée, jamais la valeur.
 */
class OAuthStore
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /** Valeur aléatoire base64url (256 bits). */
    public static function randomToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    // ------------------------------------------------------------------
    // Clients (DCR)
    // ------------------------------------------------------------------

    /** @return array{client_id: string, client_secret: ?string} */
    public function createClient(?string $name, array $redirectUris, string $authMethod): array
    {
        $clientId = 'cmo_' . bin2hex(random_bytes(16));
        $secret   = $authMethod === 'none' ? null : self::randomToken();
        $this->pdo->prepare(
            'INSERT INTO oauth_clients (client_id, client_secret_hash, client_name, redirect_uris, token_endpoint_auth_method)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$clientId, $secret !== null ? self::hash($secret) : null, $name, json_encode(array_values($redirectUris)), $authMethod]);
        return ['client_id' => $clientId, 'client_secret' => $secret];
    }

    /** Client CIMD : crée ou met à jour (nom, URL de retour) sous son identifiant interne. */
    public function upsertMetadataClient(string $internalId, ?string $name, array $redirectUris): void
    {
        $this->pdo->prepare(
            "INSERT INTO oauth_clients (client_id, client_secret_hash, client_name, redirect_uris, token_endpoint_auth_method)
             VALUES (?, NULL, ?, ?, 'none')
             ON DUPLICATE KEY UPDATE client_name = VALUES(client_name), redirect_uris = VALUES(redirect_uris)"
        )->execute([$internalId, $name, json_encode(array_values($redirectUris))]);
    }

    public function findClient(string $clientId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM oauth_clients WHERE client_id = ?');
        $st->execute([$clientId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['redirect_uris'] = json_decode((string) $row['redirect_uris'], true) ?: [];
        return $row;
    }

    // ------------------------------------------------------------------
    // Codes d'autorisation
    // ------------------------------------------------------------------

    /** Crée un code ; retourne sa valeur en clair (à remettre une seule fois). */
    public function createCode(string $clientId, int $userId, string $redirectUri, string $challenge, string $scope, ?string $resource): string
    {
        $code = self::randomToken();
        $this->pdo->prepare(
            'INSERT INTO oauth_auth_codes (code_hash, client_id, user_id, redirect_uri, code_challenge, scope, resource, family_id, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . McpConfig::CODE_TTL_SECONDS . ' SECOND))'
        )->execute([self::hash($code), $clientId, $userId, $redirectUri, $challenge, $scope, $resource, bin2hex(random_bytes(16))]);
        return $code;
    }

    public function findCode(string $code): ?array
    {
        $st = $this->pdo->prepare('SELECT *, (expires_at <= NOW()) AS expired FROM oauth_auth_codes WHERE code_hash = ?');
        $st->execute([self::hash($code)]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Marque le code utilisé ; false s'il l'était déjà (échange concurrent). */
    public function consumeCode(string $codeHash): bool
    {
        $st = $this->pdo->prepare('UPDATE oauth_auth_codes SET used_at = NOW() WHERE code_hash = ? AND used_at IS NULL');
        $st->execute([$codeHash]);
        return $st->rowCount() === 1;
    }

    // ------------------------------------------------------------------
    // Jetons
    // ------------------------------------------------------------------

    /** Émet une paire accès + rafraîchissement dans une famille. @return array{access: string, refresh: string} */
    public function issuePair(string $familyId, string $clientId, int $userId, string $scope, ?string $resource): array
    {
        $access  = McpConfig::ACCESS_PREFIX . self::randomToken();
        $refresh = McpConfig::REFRESH_PREFIX . self::randomToken();
        $ins     = $this->pdo->prepare(
            'INSERT INTO oauth_tokens (token_hash, kind, family_id, client_id, user_id, scope, resource, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))'
        );
        $ins->execute([self::hash($access), 'access', $familyId, $clientId, $userId, $scope, $resource, McpConfig::ACCESS_TTL_SECONDS]);
        $ins->execute([self::hash($refresh), 'refresh', $familyId, $clientId, $userId, $scope, $resource, McpConfig::REFRESH_TTL_SECONDS]);
        $this->pdo->prepare('UPDATE oauth_clients SET last_used_at = NOW() WHERE client_id = ?')->execute([$clientId]);
        return ['access' => $access, 'refresh' => $refresh];
    }

    public function findToken(string $token): ?array
    {
        $st = $this->pdo->prepare('SELECT *, (expires_at <= NOW()) AS expired FROM oauth_tokens WHERE token_hash = ?');
        $st->execute([self::hash($token)]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Jeton d'accès valide (non révoqué, non expiré) ou null. */
    public function findActiveAccessToken(string $token): ?array
    {
        $row = $this->findToken($token);
        if (!$row || $row['kind'] !== 'access' || $row['revoked_at'] !== null || (int) $row['expired'] === 1) {
            return null;
        }
        // Dernier usage : écrit au plus toutes les 5 minutes.
        if ($row['last_used_at'] === null || strtotime((string) $row['last_used_at']) < time() - 300) {
            $this->pdo->prepare('UPDATE oauth_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$row['id']]);
        }
        return $row;
    }

    /** Marque un jeton de rafraîchissement échangé ; false s'il l'était déjà ou est révoqué. */
    public function rotateRefresh(int $id): bool
    {
        $st = $this->pdo->prepare('UPDATE oauth_tokens SET rotated_at = NOW(), last_used_at = NOW() WHERE id = ? AND rotated_at IS NULL AND revoked_at IS NULL');
        $st->execute([$id]);
        return $st->rowCount() === 1;
    }

    public function revokeFamily(string $familyId): int
    {
        $st = $this->pdo->prepare('UPDATE oauth_tokens SET revoked_at = NOW() WHERE family_id = ? AND revoked_at IS NULL');
        $st->execute([$familyId]);
        return $st->rowCount();
    }

    public function revokeToken(int $id): void
    {
        $this->pdo->prepare('UPDATE oauth_tokens SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL')->execute([$id]);
    }

    // ------------------------------------------------------------------
    // Applications connectées (page cmem_web, B11)
    // ------------------------------------------------------------------

    /** Clients avec un jeton de rafraîchissement vivant pour l'usager. */
    public function connectedClients(int $userId): array
    {
        $st = $this->pdo->prepare(
            "SELECT t.client_id, c.client_name,
                    MIN(t.created_at) AS connected_at,
                    MAX(COALESCE(t.last_used_at, t.created_at)) AS last_used_at,
                    GROUP_CONCAT(DISTINCT t.scope SEPARATOR ' ') AS scopes
               FROM oauth_tokens t
               JOIN oauth_clients c ON c.client_id = t.client_id
              WHERE t.user_id = ? AND t.kind = 'refresh'
                AND t.revoked_at IS NULL AND t.rotated_at IS NULL AND t.expires_at > NOW()
              GROUP BY t.client_id, c.client_name
              ORDER BY connected_at"
        );
        $st->execute([$userId]);
        return array_map(fn($r) => [
            'client_id'    => $r['client_id'],
            'client_name'  => $r['client_name'],
            'scopes'       => array_values(array_unique(array_filter(explode(' ', (string) $r['scopes'])))),
            'connected_at' => $r['connected_at'],
            'last_used_at' => $r['last_used_at'],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Révoque tous les jetons vivants d'un usager pour un client ; retourne le nombre révoqué. */
    public function disconnect(int $userId, string $clientId): int
    {
        $st = $this->pdo->prepare(
            'UPDATE oauth_tokens SET revoked_at = NOW()
              WHERE user_id = ? AND client_id = ? AND revoked_at IS NULL AND expires_at > NOW()'
        );
        $st->execute([$userId, $clientId]);
        $n = $st->rowCount();
        $this->pdo->prepare('UPDATE oauth_auth_codes SET used_at = NOW() WHERE user_id = ? AND client_id = ? AND used_at IS NULL')
            ->execute([$userId, $clientId]);
        return $n;
    }

    // ------------------------------------------------------------------
    // Purge (cron cleanup.php, B9)
    // ------------------------------------------------------------------

    /**
     * Supprime codes et jetons expirés, utilisés ou révoqués depuis plus d'un jour, les clients
     * sans jeton ni code depuis 30 jours, et le journal mcp_audit au-delà de la rétention.
     * @return array{codes: int, tokens: int, clients: int, audit: int}
     */
    public static function purgeExpired(?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Database::getInstance()->getConnection();
        $out = [];

        $out['codes'] = $pdo->exec(
            'DELETE FROM oauth_auth_codes
              WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY) OR used_at < DATE_SUB(NOW(), INTERVAL 1 DAY)'
        );
        $out['tokens'] = $pdo->exec(
            'DELETE FROM oauth_tokens
              WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY) OR revoked_at < DATE_SUB(NOW(), INTERVAL 1 DAY)
                 OR (rotated_at IS NOT NULL AND rotated_at < DATE_SUB(NOW(), INTERVAL 1 DAY) AND expires_at < NOW())'
        );
        $out['clients'] = $pdo->exec(
            'DELETE FROM oauth_clients
              WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
                AND COALESCE(last_used_at, created_at) < DATE_SUB(NOW(), INTERVAL 30 DAY)
                AND NOT EXISTS (SELECT 1 FROM oauth_tokens t WHERE t.client_id = oauth_clients.client_id)
                AND NOT EXISTS (SELECT 1 FROM oauth_auth_codes a WHERE a.client_id = oauth_clients.client_id)'
        );
        $out['audit'] = $pdo->exec(
            'DELETE FROM mcp_audit WHERE created_at < DATE_SUB(NOW(), INTERVAL ' . McpConfig::auditRetentionDays() . ' DAY)'
        );
        return array_map('intval', $out);
    }
}
