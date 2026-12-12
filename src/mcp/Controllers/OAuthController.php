<?php

namespace Mcp\Controllers;

use Access\Services\ModuleGrantService;
use AuthGroups\Models\TenantModule;
use AuthGroups\Models\User;
use AuthGroups\Services\JwtService;
use AuthGroups\Services\LogService;
use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\Response;
use Database;
use Mcp\Models\OAuthStore;
use Mcp\Services\ClientMetadataDocument;
use Mcp\Services\McpConfig;
use Mcp\Views\AuthorizePage;

/**
 * Serveur d'autorisation OAuth 2.1 du serveur MCP (phase 2, tâche #718).
 *
 * Exigences de Claude (plan § « Authentification OAuth ») : métadonnées RFC 9728 et
 * RFC 8414, DCR RFC 7591, PKCE S256 obligatoire, jeton par formulaire urlencoded,
 * rafraîchissement rotatif (réutilisation = famille révoquée), révocation RFC 7009.
 *
 * Réponses OAuth au format RFC (pas l'enveloppe { success, data }), sauf /oauth/clients
 * qui est une route d'API ordinaire pour cmem_web.
 */
class OAuthController
{
    private OAuthStore $store;

    public function __construct(?OAuthStore $store = null)
    {
        $this->store = $store ?? new OAuthStore();
    }

    // ------------------------------------------------------------------
    // Découverte
    // ------------------------------------------------------------------

    /** GET /.well-known/oauth-protected-resource[/mcp] (RFC 9728). */
    public function protectedResource(): void
    {
        $this->json(200, [
            'resource'                 => McpConfig::resourceUrl(),
            'authorization_servers'    => [McpConfig::issuer()],
            'scopes_supported'         => McpConfig::supportedScopes(),
            'bearer_methods_supported' => ['header'],
            'resource_name'            => 'Cmemweb',
        ], ['Cache-Control: public, max-age=3600']);
    }

    /** GET /.well-known/oauth-authorization-server (RFC 8414). */
    public function authorizationServer(): void
    {
        $iss = McpConfig::issuer();
        $this->json(200, [
            'issuer'                                => $iss,
            'authorization_endpoint'                => $iss . '/oauth/authorize',
            'token_endpoint'                        => $iss . '/oauth/token',
            'registration_endpoint'                 => $iss . '/oauth/register',
            'revocation_endpoint'                   => $iss . '/oauth/revoke',
            'response_types_supported'              => ['code'],
            'response_modes_supported'              => ['query'],
            'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported'      => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'scopes_supported'                      => McpConfig::supportedScopes(),
            'authorization_response_iss_parameter_supported' => true,
        ] + (McpConfig::cimdEnabled() ? ['client_id_metadata_document_supported' => true] : []), ['Cache-Control: public, max-age=3600']);
    }

    /**
     * GET /oauth/dev-client-metadata[?v=mismatch|badredirect|secret|notjson] : document CIMD de
     * test, servi hors production seulement (tests test_mcp_cimd.php). Son client_id = sa propre URL.
     */
    public function devClientMetadata(): void
    {
        if (!McpConfig::cimdTestDocumentAllowed()) {
            Response::error('Endpoint non trouvé', null, 404);
            return;
        }
        $v   = is_string($_GET['v'] ?? null) ? $_GET['v'] : '';
        $url = McpConfig::issuer() . '/oauth/dev-client-metadata' . ($v !== '' ? '?v=' . rawurlencode($v) : '');
        if ($v === 'notjson') {
            http_response_code(200);
            header('Content-Type: application/json');
            echo 'pas du json';
            return;
        }
        $doc = [
            'client_id'                  => $v === 'mismatch' ? $url . '-autre' : $url,
            'client_name'                => 'Client CIMD de test',
            'redirect_uris'              => [$v === 'badredirect' ? 'https://evil.example/cb' : 'https://claude.ai/api/mcp/auth_callback'],
            'token_endpoint_auth_method' => $v === 'secret' ? 'client_secret_post' : 'none',
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'response_types'             => ['code'],
        ];
        $this->json(200, $doc, ['Cache-Control: no-store']);
    }

    /**
     * client_id → client enregistré. URL https (CIMD) : avec $fetch, le document est lu et le
     * client créé ou mis à jour ; sans, simple recherche de l'identifiant interne (jeton, révocation).
     * @return array|string|null client, motif de refus CIMD, ou null si inconnu
     */
    private function resolveClient(string $clientId, bool $fetch): array|string|null
    {
        if ($clientId === '') {
            return null;
        }
        if (!ClientMetadataDocument::isMetadataUrl($clientId)) {
            return $this->store->findClient($clientId);
        }
        if (!McpConfig::cimdEnabled()) {
            return null;
        }
        $internal = ClientMetadataDocument::internalId($clientId);
        if (!$fetch) {
            return $this->store->findClient($internal);
        }
        if (!$this->ipRateOk('oauth-cimd', McpConfig::registerPerHour(), 60)) {
            return 'Trop de demandes depuis cette adresse.';
        }
        $doc = ClientMetadataDocument::fetch($clientId);
        if (is_string($doc)) {
            LogService::warning('OAuth : document CIMD refusé', ['client_id' => mb_substr($clientId, 0, 200), 'motif' => $doc]);
            return $doc;
        }
        $host = (string) parse_url($clientId, PHP_URL_HOST);
        $name = $doc['client_name'] !== null ? $doc['client_name'] . ' (' . $host . ')' : $host;
        $this->store->upsertMetadataClient($internal, mb_substr($name, 0, 255), $doc['redirect_uris']);
        return $this->store->findClient($internal);
    }

    // ------------------------------------------------------------------
    // POST /oauth/register (RFC 7591)
    // ------------------------------------------------------------------

    public function register(): void
    {
        if (!$this->ipRateOk('oauth-register', McpConfig::registerPerHour(), 60)) {
            $this->oauthError(429, 'slow_down', "Trop d'enregistrements depuis cette adresse.");
            return;
        }
        $in = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($in)) {
            $this->oauthError(400, 'invalid_client_metadata', 'Corps JSON attendu.');
            return;
        }

        $uris = $in['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === [] || count($uris) > 10) {
            $this->oauthError(400, 'invalid_redirect_uri', 'redirect_uris : liste de 1 à 10 URL requise.');
            return;
        }
        foreach ($uris as $uri) {
            if (!is_string($uri) || !self::isAllowedRedirectUri($uri)) {
                $this->oauthError(400, 'invalid_redirect_uri', 'URL de retour non autorisée : ' . (is_string($uri) ? $uri : '(invalide)'));
                return;
            }
        }

        $method = $in['token_endpoint_auth_method'] ?? 'none';
        if (!in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            $this->oauthError(400, 'invalid_client_metadata', 'token_endpoint_auth_method non pris en charge.');
            return;
        }
        foreach ((array) ($in['grant_types'] ?? []) as $g) {
            if (!in_array($g, ['authorization_code', 'refresh_token'], true)) {
                $this->oauthError(400, 'invalid_client_metadata', "grant_type non pris en charge : {$g}");
                return;
            }
        }
        foreach ((array) ($in['response_types'] ?? []) as $r) {
            if ($r !== 'code') {
                $this->oauthError(400, 'invalid_client_metadata', "response_type non pris en charge : {$r}");
                return;
            }
        }
        $name = isset($in['client_name']) && is_string($in['client_name']) ? mb_substr(trim($in['client_name']), 0, 255) : null;

        $client = $this->store->createClient($name ?: null, $uris, $method);
        LogService::info('OAuth : client enregistré (DCR)', ['client_id' => $client['client_id'], 'client_name' => $name]);

        $out = [
            'client_id'                  => $client['client_id'],
            'client_id_issued_at'        => time(),
            'client_name'                => $name,
            'redirect_uris'              => array_values($uris),
            'token_endpoint_auth_method' => $method,
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'response_types'             => ['code'],
        ];
        if ($client['client_secret'] !== null) {
            $out['client_secret']            = $client['client_secret'];
            $out['client_secret_expires_at'] = 0;
        }
        $this->json(201, $out, ['Cache-Control: no-store']);
    }

    /** Claude.ai (liste exacte) ou loopback http://localhost|127.0.0.1[:port]/<chemin> (Claude Code, MCP Inspector). */
    public static function isAllowedRedirectUri(string $uri): bool
    {
        if (in_array($uri, McpConfig::allowedRedirectUris(), true)) {
            return true;
        }
        $p = parse_url($uri);
        return is_array($p)
            && ($p['scheme'] ?? '') === 'http'
            && in_array($p['host'] ?? '', ['localhost', '127.0.0.1'], true)
            && str_starts_with($p['path'] ?? '', '/')
            && !isset($p['user'], $p['pass'], $p['fragment']);
    }

    // ------------------------------------------------------------------
    // /oauth/authorize
    // ------------------------------------------------------------------

    /** GET /oauth/authorize : page de connexion OTP + consentement (C1, C6). */
    public function authorizeGet(): void
    {
        $req = $this->validateAuthorizeRequest($_GET);
        if ($req === null) {
            return;
        }
        $this->html(200, AuthorizePage::render($req, $req['client'], McpConfig::issuer()), $req['redirect_uri']);
    }

    /** POST /oauth/authorize : décision de l'usager (session_token = JWT obtenu par OTP sur la page). */
    public function authorizePost(): void
    {
        $req = $this->validateAuthorizeRequest($_POST);
        if ($req === null) {
            return;
        }
        if (($_POST['decision'] ?? '') !== 'allow') {
            $this->redirectWith($req, ['error' => 'access_denied', 'error_description' => "L'usager a refusé l'accès."]);
            return;
        }

        $token   = (string) ($_POST['session_token'] ?? '');
        $payload = $token !== '' ? JwtService::validate($token) : null;
        if (!$payload || empty($payload['sub'])) {
            $this->html(401, AuthorizePage::error('Session expirée', 'La connexion a expiré. Recommencez depuis Claude.'));
            return;
        }
        $userId = (int) $payload['sub'];
        $user   = (new User())->findById($userId);
        if (!$user || !empty($user['deleted_at'])) {
            $this->html(401, AuthorizePage::error('Compte introuvable', 'Ce compte n\'est plus accessible.'));
            return;
        }
        if (($user['access_status'] ?? 'approved') !== 'approved') {
            $this->html(403, AuthorizePage::error('Compte non approuvé', 'Ce compte doit être approuvé par un administrateur avant de connecter Claude.'));
            return;
        }
        if (!(new ModuleGrantService())->isAvailable($userId, 'mcp')) {
            $this->html(403, AuthorizePage::error('Accès non disponible', "La connexion de Claude n'est pas ouverte pour ce compte. Contactez l'administrateur de Cmemweb."));
            return;
        }

        // Le consentement vaut activation du module (le grant reste décidé par l'admin).
        $tm  = new TenantModule();
        $row = $tm->findByOwnerAndKey($userId, 'mcp');
        if ($row === null || (int) $row['enabled'] !== 1) {
            $tm->setEnabled($userId, 'cmemweb', 'mcp', true);
        }

        // Écriture (C2) : accordée seulement si la case a été cochée ; sinon les scopes write sont retirés.
        if (($_POST['grant_write'] ?? '') !== '1') {
            $req['scope'] = implode(' ', array_diff(explode(' ', $req['scope']), McpConfig::WRITE_SCOPES));
        }

        $code = $this->store->createCode($req['client']['client_id'], $userId, $req['redirect_uri'], $req['code_challenge'], $req['scope'], $req['resource']);
        LogService::info('OAuth : consentement accordé', ['user_id' => $userId, 'client_id' => $req['client']['client_id'], 'scope' => $req['scope']]);
        $this->redirectWith($req, ['code' => $code]);
    }

    /**
     * Valide une demande d'autorisation. Client ou URL de retour invalide : page d'erreur
     * (jamais de redirection vers une URL non vérifiée). Autres erreurs : redirection avec
     * error + state. Retourne la demande normalisée, ou null si une réponse est partie.
     */
    private function validateAuthorizeRequest(array $p): ?array
    {
        $clientId = is_string($p['client_id'] ?? null) ? $p['client_id'] : '';
        $client   = $this->resolveClient($clientId, true);
        if (is_string($client)) {
            $this->html(400, AuthorizePage::error('Application refusée', $client));
            return null;
        }
        if (!$client) {
            $this->html(400, AuthorizePage::error('Application inconnue', "L'application qui demande l'accès n'est pas enregistrée."));
            return null;
        }

        $redirect = is_string($p['redirect_uri'] ?? null) ? $p['redirect_uri'] : '';
        if ($redirect === '' && count($client['redirect_uris']) === 1) {
            $redirect = $client['redirect_uris'][0];
        }
        if (!self::redirectMatches($redirect, $client['redirect_uris'])) {
            $this->html(400, AuthorizePage::error('Adresse de retour invalide', "L'adresse de retour ne correspond pas à l'application enregistrée."));
            return null;
        }

        $req = [
            'client'         => $client,
            'redirect_uri'   => $redirect,
            'state'          => is_string($p['state'] ?? null) ? mb_substr($p['state'], 0, 512) : null,
            'code_challenge' => is_string($p['code_challenge'] ?? null) ? $p['code_challenge'] : '',
            'scope'          => '',
            'resource'       => null,
        ];

        if (($p['response_type'] ?? '') !== 'code') {
            $this->redirectWith($req, ['error' => 'unsupported_response_type', 'error_description' => 'response_type=code attendu.']);
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $req['code_challenge']) || ($p['code_challenge_method'] ?? '') !== 'S256') {
            $this->redirectWith($req, ['error' => 'invalid_request', 'error_description' => 'PKCE S256 obligatoire (code_challenge, code_challenge_method=S256).']);
            return null;
        }

        $scope = self::normalizeScope($p['scope'] ?? null);
        if ($scope === null) {
            $this->redirectWith($req, ['error' => 'invalid_scope', 'error_description' => 'Scopes acceptés : ' . implode(' ', McpConfig::supportedScopes()) . '.']);
            return null;
        }
        $req['scope'] = $scope;

        $resource = $p['resource'] ?? null;
        if ($resource !== null && $resource !== '') {
            if (!is_string($resource) || rtrim($resource, '/') !== McpConfig::resourceUrl()) {
                $this->redirectWith($req, ['error' => 'invalid_target', 'error_description' => 'Ressource attendue : ' . McpConfig::resourceUrl()]);
                return null;
            }
            $req['resource'] = McpConfig::resourceUrl();
        }
        return $req;
    }

    /** Scope demandé → scope normalisé (ordre canonique), défaut = tout ; null si inconnu ou vide. */
    public static function normalizeScope(mixed $scope): ?string
    {
        if ($scope === null || $scope === '') {
            return implode(' ', McpConfig::defaultScopes());
        }
        if (!is_string($scope)) {
            return null;
        }
        $asked = array_values(array_unique(preg_split('/\s+/', trim($scope)) ?: []));
        if (array_diff($asked, McpConfig::supportedScopes())) {
            return null;
        }
        $ordered = array_values(array_intersect(McpConfig::supportedScopes(), $asked));
        return array_intersect($ordered, McpConfig::READ_SCOPES) ? implode(' ', $ordered) : null;
    }

    /** Correspondance exacte ; pour le loopback, le port peut varier (RFC 8252 §7.3). */
    private static function redirectMatches(string $uri, array $registered): bool
    {
        if ($uri === '') {
            return false;
        }
        if (in_array($uri, $registered, true)) {
            return true;
        }
        $p = parse_url($uri);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'http' || !in_array($p['host'] ?? '', ['localhost', '127.0.0.1'], true)) {
            return false;
        }
        foreach ($registered as $r) {
            $q = parse_url($r);
            if (is_array($q) && ($q['scheme'] ?? '') === 'http' && ($q['host'] ?? '') === $p['host']
                && ($q['path'] ?? '') === ($p['path'] ?? '') && ($q['query'] ?? null) === ($p['query'] ?? null)) {
                return true;
            }
        }
        return false;
    }

    private function redirectWith(array $req, array $params): void
    {
        if ($req['state'] !== null) {
            $params['state'] = $req['state'];
        }
        $params['iss'] = McpConfig::issuer();
        $sep = str_contains($req['redirect_uri'], '?') ? '&' : '?';
        http_response_code(302);
        header('Location: ' . $req['redirect_uri'] . $sep . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        header('Cache-Control: no-store');
        header_remove('Content-Type');
    }

    // ------------------------------------------------------------------
    // POST /oauth/token
    // ------------------------------------------------------------------

    public function token(): void
    {
        if (!$this->ipRateOk('oauth-token', McpConfig::tokenPerMinute(), 1)) {
            $this->oauthError(429, 'slow_down', 'Trop de requêtes.');
            return;
        }
        $p      = $this->formParams();
        $client = $this->authenticateClient($p);
        if ($client === null) {
            return;
        }

        match ($p['grant_type'] ?? '') {
            'authorization_code' => $this->grantAuthorizationCode($client, $p),
            'refresh_token'      => $this->grantRefreshToken($client, $p),
            default              => $this->oauthError(400, 'unsupported_grant_type', 'grant_type : authorization_code ou refresh_token.'),
        };
    }

    private function grantAuthorizationCode(array $client, array $p): void
    {
        $code     = (string) ($p['code'] ?? '');
        $verifier = (string) ($p['code_verifier'] ?? '');
        $redirect = (string) ($p['redirect_uri'] ?? '');
        if ($code === '' || $verifier === '') {
            $this->oauthError(400, 'invalid_request', 'code et code_verifier requis.');
            return;
        }

        $row = $this->store->findCode($code);
        if (!$row || $row['client_id'] !== $client['client_id']) {
            $this->oauthError(400, 'invalid_grant', 'Code invalide.');
            return;
        }
        if ($row['used_at'] !== null) {
            // Code rejoué : les jetons déjà émis avec lui sont révoqués (RFC 6749 §4.1.2).
            $this->store->revokeFamily($row['family_id']);
            LogService::warning('OAuth : code d\'autorisation réutilisé, famille révoquée', ['client_id' => $client['client_id'], 'user_id' => $row['user_id']]);
            $this->oauthError(400, 'invalid_grant', 'Code déjà utilisé.');
            return;
        }
        if ((int) $row['expired'] === 1) {
            $this->oauthError(400, 'invalid_grant', 'Code expiré.');
            return;
        }
        if ($redirect !== '' ? $redirect !== $row['redirect_uri'] : count($client['redirect_uris']) !== 1) {
            $this->oauthError(400, 'invalid_grant', 'redirect_uri différente de celle de la demande.');
            return;
        }
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!hash_equals($row['code_challenge'], $challenge)) {
            $this->oauthError(400, 'invalid_grant', 'code_verifier invalide (PKCE).');
            return;
        }
        $resource = $p['resource'] ?? null;
        if ($resource !== null && $resource !== '' && rtrim((string) $resource, '/') !== McpConfig::resourceUrl()) {
            $this->oauthError(400, 'invalid_target', 'Ressource attendue : ' . McpConfig::resourceUrl());
            return;
        }
        if (!$this->userUsable((int) $row['user_id'])) {
            $this->oauthError(400, 'invalid_grant', 'Compte non accessible.');
            return;
        }
        if (!$this->store->consumeCode($row['code_hash'])) {
            $this->store->revokeFamily($row['family_id']);
            $this->oauthError(400, 'invalid_grant', 'Code déjà utilisé.');
            return;
        }

        $pair = $this->store->issuePair($row['family_id'], $client['client_id'], (int) $row['user_id'], $row['scope'], $row['resource'] ?? null);
        $this->tokenResponse($pair, $row['scope']);
    }

    private function grantRefreshToken(array $client, array $p): void
    {
        $refresh = (string) ($p['refresh_token'] ?? '');
        $row     = $refresh !== '' ? $this->store->findToken($refresh) : null;
        if (!$row || $row['kind'] !== 'refresh' || $row['client_id'] !== $client['client_id']) {
            $this->oauthError(400, 'invalid_grant', 'Jeton de rafraîchissement invalide.');
            return;
        }
        if ($row['revoked_at'] !== null) {
            $this->oauthError(400, 'invalid_grant', 'Jeton de rafraîchissement révoqué.');
            return;
        }
        if ($row['rotated_at'] !== null) {
            // Ancien jeton rejoué : vol présumé, toute la famille tombe.
            $this->store->revokeFamily($row['family_id']);
            LogService::warning('OAuth : jeton de rafraîchissement réutilisé, famille révoquée', ['client_id' => $client['client_id'], 'user_id' => $row['user_id']]);
            $this->oauthError(400, 'invalid_grant', 'Jeton de rafraîchissement déjà utilisé.');
            return;
        }
        if ((int) $row['expired'] === 1) {
            $this->oauthError(400, 'invalid_grant', 'Jeton de rafraîchissement expiré.');
            return;
        }
        if (!$this->userUsable((int) $row['user_id'])) {
            $this->store->revokeFamily($row['family_id']);
            $this->oauthError(400, 'invalid_grant', 'Compte non accessible.');
            return;
        }

        // Scope réduit possible, jamais élargi.
        $scope = $row['scope'];
        if (!empty($p['scope'])) {
            $asked = self::normalizeScope($p['scope']);
            if ($asked === null || array_diff(explode(' ', $asked), explode(' ', $row['scope']))) {
                $this->oauthError(400, 'invalid_scope', 'Le scope ne peut pas être élargi.');
                return;
            }
            $scope = $asked;
        }

        if (!$this->store->rotateRefresh((int) $row['id'])) {
            $this->store->revokeFamily($row['family_id']);
            $this->oauthError(400, 'invalid_grant', 'Jeton de rafraîchissement déjà utilisé.');
            return;
        }
        $pair = $this->store->issuePair($row['family_id'], $client['client_id'], (int) $row['user_id'], $scope, $row['resource'] ?? null);
        $this->tokenResponse($pair, $scope);
    }

    private function tokenResponse(array $pair, string $scope): void
    {
        $this->json(200, [
            'access_token'  => $pair['access'],
            'token_type'    => 'Bearer',
            'expires_in'    => McpConfig::ACCESS_TTL_SECONDS,
            'refresh_token' => $pair['refresh'],
            'scope'         => $scope,
        ], ['Cache-Control: no-store', 'Pragma: no-cache']);
    }

    // ------------------------------------------------------------------
    // POST /oauth/revoke (RFC 7009)
    // ------------------------------------------------------------------

    public function revoke(): void
    {
        $p      = $this->formParams();
        $client = $this->authenticateClient($p);
        if ($client === null) {
            return;
        }
        $token = (string) ($p['token'] ?? '');
        $row   = $token !== '' ? $this->store->findToken($token) : null;
        if ($row && $row['client_id'] === $client['client_id']) {
            if ($row['kind'] === 'refresh') {
                $this->store->revokeFamily($row['family_id']);
            } else {
                $this->store->revokeToken((int) $row['id']);
            }
        }
        // Jeton inconnu ou d'un autre client : 200 quand même (RFC 7009 §2.2).
        http_response_code(200);
        header('Cache-Control: no-store');
        header_remove('Content-Type');
    }

    // ------------------------------------------------------------------
    // /oauth/clients (JWT, page « Applications connectées » de cmem_web)
    // ------------------------------------------------------------------

    public function listClients(int $userId): void
    {
        $clients = $this->store->connectedClients($userId);
        Response::success('Applications connectées', ['clients' => $clients, 'count' => count($clients)]);
    }

    public function deleteClient(int $userId, string $clientId): void
    {
        $n = $this->store->disconnect($userId, $clientId);
        if ($n === 0) {
            Response::error('Application non connectée', ['code' => 'CLIENT_NOT_CONNECTED'], 404);
            return;
        }
        LogService::info('OAuth : application déconnectée par l\'usager', ['user_id' => $userId, 'client_id' => $clientId, 'revoked' => $n]);
        Response::success('Application déconnectée', ['client_id' => $clientId, 'revoked' => $n]);
    }

    // ------------------------------------------------------------------
    // Utilitaires
    // ------------------------------------------------------------------

    /** Paramètres de formulaire (application/x-www-form-urlencoded), JSON accepté en repli. */
    private function formParams(): array
    {
        if (!empty($_POST)) {
            return $_POST;
        }
        $raw = (string) file_get_contents('php://input');
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
        $out = [];
        parse_str($raw, $out);
        return $out;
    }

    /** Client authentifié (Basic, client_secret_post ou public), ou null (401 envoyé). */
    private function authenticateClient(array $p): ?array
    {
        $id = null;
        $secret = null;
        $basic = false;
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Basic\s+(\S+)$/i', $auth, $m)) {
            $decoded = base64_decode($m[1], true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                [$id, $secret] = array_map('rawurldecode', explode(':', $decoded, 2));
                $basic = true;
            }
        }
        $id     = $id ?? (is_string($p['client_id'] ?? null) ? $p['client_id'] : null);
        $secret = $secret ?? (is_string($p['client_secret'] ?? null) ? $p['client_secret'] : null);

        $client = $id ? $this->resolveClient($id, false) : null;
        $client = is_array($client) ? $client : null;
        $ok     = $client !== null;
        if ($ok && $client['client_secret_hash'] !== null) {
            $ok = $secret !== null && hash_equals($client['client_secret_hash'], OAuthStore::hash($secret));
        }
        if (!$ok) {
            if ($basic) {
                header('WWW-Authenticate: Basic realm="cmemweb"');
            }
            $this->oauthError(401, 'invalid_client', 'Authentification du client échouée.');
            return null;
        }
        return $client;
    }

    /** Compte existant, non supprimé, approuvé, avec le module mcp coché. */
    private function userUsable(int $userId): bool
    {
        $user = (new User())->findById($userId);
        return $user && empty($user['deleted_at']) && ($user['access_status'] ?? 'approved') === 'approved'
            && (new ModuleGrantService())->isAvailable($userId, 'mcp');
    }

    /** Limite par IP (indépendante de ENABLE_RATE_LIMITING) sur une fenêtre de $windowMin minutes. */
    private function ipRateOk(string $endpoint, int $max, int $windowMin): bool
    {
        $pdo = Database::getInstance()->getConnection();
        $ip  = RateLimitService::getClientIp();
        $key = $endpoint . '#' . $ip;
        $st  = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND endpoint = ? AND created_at > DATE_SUB(NOW(), INTERVAL ' . (int) $windowMin . ' MINUTE)'
        );
        $st->execute([$key, $endpoint]);
        if ((int) $st->fetchColumn() >= $max) {
            return false;
        }
        $pdo->prepare('INSERT INTO login_attempts (email, ip_address, endpoint) VALUES (?, ?, ?)')->execute([$key, $ip, $endpoint]);
        return true;
    }

    private function oauthError(int $status, string $error, string $description): void
    {
        $this->json($status, ['error' => $error, 'error_description' => $description], ['Cache-Control: no-store']);
    }

    private function json(int $status, array $body, array $headers = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $h) {
            header($h);
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Page HTML ; $redirectUri sert à la directive CSP form-action (redirections après envoi). */
    private function html(int $status, string $html, ?string $redirectUri = null): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        $formAction = "'self'";
        if ($redirectUri !== null) {
            $p = parse_url($redirectUri);
            if (is_array($p) && isset($p['scheme'], $p['host'])) {
                $formAction .= ' ' . $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
            }
        }
        header("Content-Security-Policy: default-src 'none'; script-src '" . AuthorizePage::scriptHash() . "'; style-src 'unsafe-inline'; connect-src 'self'; form-action {$formAction}; frame-ancestors 'none'; base-uri 'none'");
        echo $html;
    }
}
