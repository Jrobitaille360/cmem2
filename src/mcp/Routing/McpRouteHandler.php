<?php

namespace Mcp\Routing;

use Access\Config\CmemModules;
use Access\Services\ModuleGrantService;
use AuthGroups\Models\TenantModule;
use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Services\JwtService;
use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\Response;
use Database;
use AuthGroups\Models\User;
use Mcp\Models\OAuthStore;
use Mcp\Services\McpConfig;
use Mcp\Services\McpServer;

/**
 * POST /mcp — transport HTTP « streamable » sans état (plan docs/PLAN_mcp_cmemweb.md).
 *
 *   POST          JSON-RPC (réponse application/json, jamais de Mcp-Session-Id)
 *   GET, DELETE   405 (ni flux SSE ni session)
 *
 * Ordre des gardes : MCP_ENABLED (404) → méthode (405) → Origin (403) → jeton (401 +
 * WWW-Authenticate resource_metadata) → statut du compte (403, JwtAuthMiddleware) →
 * module `mcp` coché et activé (403 MODULE_NOT_AVAILABLE) → débit par usager (429) →
 * version de protocole annoncée (400).
 *
 * Jetons acceptés : jeton d'accès OAuth (préfixe cmo_at_, phase 2 #718, scopes du jeton),
 * ou JWT cmem2 si MCP_DEV_ALLOW_JWT=true hors production (tous les scopes de lecture).
 */
class McpRouteHandler extends BaseRouteHandler
{
    private const MODULE_KEY    = 'mcp';
    private const RATE_ENDPOINT = 'mcp';

    protected bool $requiresAuth = false;

    protected function getSupportedControllers(): array
    {
        return ['mcp'];
    }

    protected function handleRoute(array $request): void
    {
        $segments = $request['segments'] ?? [];
        if (!McpConfig::enabled() || count($segments) !== 1) {
            Response::error('Endpoint non trouvé', null, 404);
            return;
        }

        $method = $request['method'] ?? 'GET';
        if ($method !== 'POST') {
            header('Allow: POST');
            $this->send(405, McpServer::error(null, McpServer::INVALID_REQUEST, 'Méthode non permise : POST seulement (serveur sans état, sans flux SSE)'));
            return;
        }

        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && !in_array($origin, McpConfig::allowedOrigins(), true)) {
            $this->send(403, McpServer::error(null, McpServer::INVALID_REQUEST, 'Origine non autorisée'));
            return;
        }

        $auth = $this->authenticate();
        if ($auth === null) {
            return;
        }
        [$userId, $scopes, $clientId] = $auth;

        if (!$this->moduleAvailable($userId)) {
            $this->send(403, McpServer::error(null, McpServer::INVALID_REQUEST,
                "Le module « mcp » n'est pas disponible ou n'est pas activé pour ce compte.",
                ['code' => 'MODULE_NOT_AVAILABLE', 'module' => self::MODULE_KEY]));
            return;
        }

        if (!$this->rateLimitOk($userId)) {
            header('Retry-After: 60');
            $this->send(429, McpServer::error(null, McpServer::INVALID_REQUEST, 'Trop de requêtes : réessayer dans une minute.',
                ['code' => 'RATE_LIMITED', 'max_per_minute' => McpConfig::rateLimitPerMinute()]));
            return;
        }

        $announced = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null;
        if ($announced !== null && !in_array($announced, McpConfig::PROTOCOL_VERSIONS, true)) {
            $this->send(400, McpServer::error(null, McpServer::INVALID_REQUEST, "Version de protocole MCP non prise en charge : {$announced}",
                ['supported' => McpConfig::PROTOCOL_VERSIONS]));
            return;
        }

        [$code, $message] = (new McpServer($userId, $scopes, $clientId))->handle((string) file_get_contents('php://input'));
        $this->send($code, $message);
    }

    /** [usager, scopes, client_id|null] authentifié, ou null (réponse déjà envoyée). */
    private function authenticate(): ?array
    {
        $token = $this->bearerToken();
        if ($token !== null && str_starts_with($token, McpConfig::ACCESS_PREFIX)) {
            return $this->authenticateOAuth($token);
        }
        if ($token === null || !McpConfig::devJwtAllowed() || !JwtService::validate($token)) {
            $this->unauthorized();
            return null;
        }
        // Jeton valide : statut du compte (pending / suspended → 403) et compte supprimé.
        $user = $this->authService?->authenticate();
        return $user ? [(int) $user['user_id'], McpConfig::READ_SCOPES, null] : null;
    }

    /** Jeton d'accès OAuth : actif, émis pour cette ressource, compte encore accessible. */
    private function authenticateOAuth(string $token): ?array
    {
        $row = (new OAuthStore())->findActiveAccessToken($token);
        if (!$row || ($row['resource'] !== null && $row['resource'] !== McpConfig::resourceUrl())) {
            $this->unauthorized();
            return null;
        }
        $user = (new User())->findById((int) $row['user_id']);
        if (!$user || !empty($user['deleted_at'])) {
            $this->unauthorized();
            return null;
        }
        $status = $user['access_status'] ?? 'approved';
        if ($status !== 'approved') {
            $code = $status === 'suspended' ? 'ACCOUNT_SUSPENDED' : 'ACCOUNT_PENDING';
            $this->send(403, McpServer::error(null, McpServer::INVALID_REQUEST, 'Compte non accessible.', ['code' => $code]));
            return null;
        }
        return [(int) $row['user_id'], explode(' ', (string) $row['scope']), (string) $row['client_id']];
    }

    private function unauthorized(): void
    {
        header('WWW-Authenticate: Bearer resource_metadata="' . McpConfig::resourceMetadataUrl() . '"');
        $this->send(401, McpServer::error(null, -32001, 'Authentification requise'));
    }

    private function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if ($header === null && function_exists('apache_request_headers')) {
            $h      = apache_request_headers();
            $header = $h['Authorization'] ?? $h['authorization'] ?? null;
        }
        return is_string($header) && preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m) ? $m[1] : null;
    }

    /** Module coché (grant) ET activé — même règle que le module assistant. */
    private function moduleAvailable(int $userId): bool
    {
        if (!(new ModuleGrantService())->isAvailable($userId, self::MODULE_KEY)) {
            return false;
        }
        $row = (new TenantModule())->findByOwnerAndKey($userId, self::MODULE_KEY);
        return $row !== null ? (int) $row['enabled'] === 1 : CmemModules::isEnabledByDefault(self::MODULE_KEY);
    }

    /**
     * Limite par usager, indépendante de l'IP (constat B7 : tout le trafic de Claude sort des
     * mêmes adresses) et de ENABLE_RATE_LIMITING. Fenêtre glissante d'une minute.
     */
    private function rateLimitOk(int $userId): bool
    {
        $pdo = Database::getInstance()->getConnection();
        $key = 'mcp#' . $userId;
        $st  = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
              WHERE email = ? AND endpoint = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)'
        );
        $st->execute([$key, self::RATE_ENDPOINT]);
        if ((int) $st->fetchColumn() >= McpConfig::rateLimitPerMinute()) {
            return false;
        }
        $pdo->prepare('INSERT INTO login_attempts (email, ip_address, endpoint) VALUES (?, ?, ?)')
            ->execute([$key, RateLimitService::getClientIp(), self::RATE_ENDPOINT]);
        return true;
    }

    private function send(int $code, ?array $message): void
    {
        http_response_code($code);
        if ($message === null) {
            header_remove('Content-Type');
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
