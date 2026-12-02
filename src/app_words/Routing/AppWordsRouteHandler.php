<?php

namespace AppWords\Routing;

use AppWords\Controllers\AppWordsController;
use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Utils\Response;

/**
 * AppWordsRouteHandler — /apps/{app_id}/… (directive XMGame #600).
 *
 *   GET    /apps/{app}/words?lang=                  public
 *   POST   /apps/{app}/words                        public (invités) ; JWT facultatif (auteur)
 *   GET    /apps/{app}/admin/words?lang=            JWT ADMINISTRATEUR / SUPERADMINISTRATEUR
 *   DELETE /apps/{app}/admin/words/{lang}/{word}    JWT ADMINISTRATEUR / SUPERADMINISTRATEUR
 */
class AppWordsRouteHandler extends BaseRouteHandler
{
    protected bool $requiresAuth = false;

    private const ADMIN_ROLES = ['ADMINISTRATEUR', 'SUPERADMINISTRATEUR'];

    protected function getSupportedControllers(): array
    {
        return ['apps'];
    }

    protected function handleRoute(array $request): void
    {
        $method = $request['method']   ?? 'GET';
        $s      = $request['segments'] ?? [];
        $appId  = strtolower((string) ($s[1] ?? ''));

        if (!AppWordsController::knownApp($appId)) {
            Response::error('Endpoint non trouvé', null, 404);
        }

        $c = new AppWordsController();
        $n = count($s);

        match (true) {
            $n === 3 && $s[2] === 'words' && $method === 'GET'  => $c->list($appId),
            $n === 3 && $s[2] === 'words' && $method === 'POST' => $c->add($appId, $this->optionalUser()),
            $n === 4 && $s[2] === 'admin' && $s[3] === 'words' && $method === 'GET'
                => $this->withAdmin(fn() => $c->adminList($appId)),
            $n === 6 && $s[2] === 'admin' && $s[3] === 'words' && $method === 'DELETE'
                => $this->withAdmin(fn(array $admin) => $c->adminDelete($appId, (string) $s[4], (string) $s[5], $admin)),
            default => Response::error('Endpoint non trouvé', null, 404),
        };
    }

    private function bearer(): ?string
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!str_starts_with($h, 'Bearer ')) {
            return null;
        }
        $t = trim(substr($h, 7));
        return $t === '' ? null : $t;
    }

    /** JWT lu seulement s'il est présent et en a la forme (invalide → 401 envoyé par le middleware JWT). */
    private function optionalUser(): ?array
    {
        $t = $this->bearer();
        if ($t === null || substr_count($t, '.') !== 2) {
            return null;
        }
        return $this->authService?->authenticate();
    }

    private function withAdmin(callable $fn): void
    {
        $user = $this->bearer() !== null ? $this->authService?->authenticate() : null;
        if (!$user) {
            Response::error('Authentification requise', null, 401);
        }
        if (!in_array($user['role'] ?? null, self::ADMIN_ROLES, true)) {
            Response::error('Réservé aux administrateurs', null, 403);
        }
        $fn($user);
    }
}
