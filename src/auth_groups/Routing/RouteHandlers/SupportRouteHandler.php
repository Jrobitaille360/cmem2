<?php

namespace AuthGroups\Routing\RouteHandlers;

use AuthGroups\Controllers\SupportController;
use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Utils\Response;

/**
 * SupportRouteHandler — POST /support (JWT requis, directive pomodoro #743).
 */
class SupportRouteHandler extends BaseRouteHandler
{
    protected function getSupportedControllers(): array
    {
        return ['support'];
    }

    protected function handleRoute(array $request): void
    {
        $segs = $request['segments'] ?? [];
        if (($segs[1] ?? '') !== '') {
            Response::error('Endpoint non trouvé', null, 404);
            return;
        }
        if (($request['method'] ?? 'GET') !== 'POST') {
            Response::error('Méthode non autorisée', null, 405);
            return;
        }
        (new SupportController())->submit($request['user']);
    }
}
