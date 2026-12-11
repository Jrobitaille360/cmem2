<?php

namespace Pomo\Routing;

use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Utils\Response;
use Pomo\Controllers\SettingsController;
use Pomo\Controllers\SupportController;
use Pomo\Controllers\SyncController;

/**
 * PomoRouteHandler — gestionnaire unique pour toutes les routes /pomo/*
 *
 * Ph1A (POST /pomo/engagement) retirée — directive pomodoro #701, aucune donnée pomo-api transférée → 404.
 * Ph1B : POST /pomo/support                     — JWT
 * Ph2  : GET|POST /pomo/sessions, PUT|DELETE /pomo/sessions/{id}  — JWT
 *        GET|POST /pomo/tasks,    PUT|DELETE /pomo/tasks/{id}     — JWT
 *        GET|PUT  /pomo/settings                                   — JWT
 * Ph3 (Stripe) et /pomo/stats : non implémentés (directive pomodoro #690) → 404.
 *
 * Auth optionnelle : JWT résolu s'il est présent ; les routes connues exigent $user (sinon 401).
 */
class PomoRouteHandler extends BaseRouteHandler
{
    protected bool $requiresAuth = false;

    protected function getMiddlewares(): array
    {
        return [
            function (array $request): array {
                $request['user'] = $this->authService?->authenticate();
                return $request;
            },
        ];
    }

    protected function getSupportedControllers(): array
    {
        return ['pomo'];
    }

    protected function handleRoute(array $request): void
    {
        $method   = $request['method']   ?? 'GET';
        $segments = $request['segments'] ?? [];
        $user     = $request['user'] ?? null;

        // segments[0] = 'pomo', [1] = action, [2] = id éventuel
        $action = $segments[1] ?? '';
        $id     = $segments[2] ?? null;
        $extra  = isset($segments[3]);

        $isSync = in_array($action, ['sessions', 'tasks'], true);
        $known  = ($action === 'support' && $id === null)
               || ($action === 'settings' && $id === null)
               || ($isSync && !$extra);
        if (!$known) {
            Response::error('Endpoint non trouvé', null, 404);
            return;
        }

        if (!$user) {
            Response::error('Utilisateur non authentifié', null, 401);
            return;
        }

        match (true) {
            $action === 'support'  && $method === 'POST' => (new SupportController())->submit($user),
            $action === 'settings' && $method === 'GET'  => (new SettingsController())->show($user),
            $action === 'settings' && $method === 'PUT'  => (new SettingsController())->replace($user),
            $isSync && $id === null && $method === 'GET'    => (new SyncController($action))->list($user),
            $isSync && $id === null && $method === 'POST'   => (new SyncController($action))->create($user),
            $isSync && $id !== null && $method === 'PUT'    => (new SyncController($action))->update($user, $id),
            $isSync && $id !== null && $method === 'DELETE' => (new SyncController($action))->delete($user, $id),
            default => Response::error('Méthode non autorisée', null, 405),
        };
    }
}
