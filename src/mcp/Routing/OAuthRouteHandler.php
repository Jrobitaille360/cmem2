<?php

namespace Mcp\Routing;

use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Utils\Response;
use Mcp\Controllers\OAuthController;
use Mcp\Services\McpConfig;

/**
 * Serveur d'autorisation OAuth du serveur MCP (phase 2, tâche #718).
 *
 *   GET       /.well-known/oauth-protected-resource[/mcp]   (RFC 9728, deux chemins : B10)
 *   GET       /.well-known/oauth-authorization-server       (RFC 8414)
 *   POST      /oauth/register                               (DCR, RFC 7591)
 *   GET|POST  /oauth/authorize                              (page OTP + consentement)
 *   POST      /oauth/token                                  (code, refresh rotatif)
 *   POST      /oauth/revoke                                 (RFC 7009)
 *   GET       /oauth/dev-client-metadata                    (document CIMD de test, hors production)
 *   GET       /oauth/clients                                (JWT : applications connectées)
 *   DELETE    /oauth/clients/{client_id}                    (JWT : déconnexion)
 *
 * Toutes publiques sauf /oauth/clients (JWT vérifié ici). MCP_ENABLED=false → 404.
 */
class OAuthRouteHandler extends BaseRouteHandler
{
    protected bool $requiresAuth = false;

    protected function getSupportedControllers(): array
    {
        return ['oauth', '.well-known'];
    }

    protected function handleRoute(array $request): void
    {
        if (!McpConfig::enabled()) {
            Response::error('Endpoint non trouvé', null, 404);
            return;
        }
        $method = $request['method'] ?? 'GET';
        $seg    = $request['segments'] ?? [];
        $c      = new OAuthController();

        if (($seg[0] ?? '') === '.well-known') {
            $doc  = $seg[1] ?? '';
            $rest = array_slice($seg, 2);
            match (true) {
                $method === 'GET' && $doc === 'oauth-protected-resource' && ($rest === [] || $rest === ['mcp']) => $c->protectedResource(),
                $method === 'GET' && $doc === 'oauth-authorization-server' && $rest === [] => $c->authorizationServer(),
                default => Response::error('Endpoint non trouvé', null, 404),
            };
            return;
        }

        $action = $seg[1] ?? '';
        $id     = isset($seg[2]) ? rawurldecode($seg[2]) : '';
        $extra  = count($seg) > 3;

        if ($action === 'clients' && !$extra) {
            $user = $this->authService?->authenticate();
            if (!$user) {
                if (!headers_sent()) {
                    Response::error('Utilisateur non authentifié', null, 401);
                }
                return;
            }
            $userId = (int) $user['user_id'];
            match (true) {
                $id === '' && $method === 'GET'    => $c->listClients($userId),
                $id !== '' && $method === 'DELETE' => $c->deleteClient($userId, $id),
                default => Response::error('Endpoint non trouvé', null, 404),
            };
            return;
        }

        match (true) {
            $action === 'register' && $id === '' && $method === 'POST'  => $c->register(),
            $action === 'authorize' && $id === '' && $method === 'GET' => $c->authorizeGet(),
            $action === 'authorize' && $id === '' && $method === 'POST' => $c->authorizePost(),
            $action === 'token' && $id === '' && $method === 'POST'     => $c->token(),
            $action === 'revoke' && $id === '' && $method === 'POST'    => $c->revoke(),
            $action === 'dev-client-metadata' && $id === '' && $method === 'GET' => $c->devClientMetadata(),
            default => Response::error('Endpoint non trouvé', null, 404),
        };
    }
}
