<?php

namespace CarteOuverte\Routing;

use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Utils\Response;
use CarteOuverte\Controllers\CarteController;

/**
 * CarteRouteHandler — routes publiques /carte/* (sans JWT, rate-limitées par IP).
 *
 *   GET /carte/couches             provenance des couches
 *   GET /carte/fiche?lon=&lat=     croisement d'un point avec les couches « terrain »
 *   GET /carte/travaux             chantiers en cours ou à venir (GeoJSON brut, #670)
 */
class CarteRouteHandler extends BaseRouteHandler
{
    protected bool $requiresAuth = false;

    protected function getSupportedControllers(): array
    {
        return ['carte'];
    }

    protected function handleRoute(array $request): void
    {
        $method   = $request['method']   ?? 'GET';
        $segments = $request['segments'] ?? [];
        $action   = $segments[1] ?? '';
        $extra    = $segments[2] ?? '';

        match (true) {
            $action === 'couches' && $extra === '' && $method === 'GET' => (new CarteController())->couches(),
            $action === 'fiche'   && $extra === '' && $method === 'GET' => (new CarteController())->fiche(),
            $action === 'travaux' && $extra === '' && $method === 'GET' => (new CarteController())->travaux(),
            default => Response::error('Endpoint non trouvé', null, 404),
        };
    }
}
