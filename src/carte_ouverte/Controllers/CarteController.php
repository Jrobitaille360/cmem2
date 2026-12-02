<?php

namespace CarteOuverte\Controllers;

use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\Response;
use CarteOuverte\Models\CarteStore;
use CarteOuverte\Services\CarteFicheService;

/**
 * Routes publiques /carte/* — directive carte_ouverte #595.
 *
 * Vie privée : les coordonnées ne sont jamais journalisées (voir LoggingMiddleware,
 * chemins /carte/), l'IP ne sert qu'au rate-limit.
 */
class CarteController
{
    private const RATE_MAX_PAR_MINUTE = 60;
    private const CACHE_COUCHES_S     = 3600;
    private const CACHE_FICHE_S       = 86400;

    private function rateLimited(string $bucket): bool
    {
        $ip = RateLimitService::getClientIp();
        if (!RateLimitService::check($ip, $bucket, self::RATE_MAX_PAR_MINUTE, 1)) {
            Response::error('Trop de requêtes, réessayez dans une minute.', ['code' => 'RATE_LIMITED'], 429);
            return true;
        }
        RateLimitService::record($ip, $bucket);
        return false;
    }

    /** GET /carte/couches */
    public function couches(): void
    {
        if ($this->rateLimited('carte_couches')) {
            return;
        }
        $couches = (new CarteStore())->couches();
        header('Cache-Control: public, max-age=' . self::CACHE_COUCHES_S);
        Response::success('OK', ['couches' => $couches]);
    }

    /** GET /carte/fiche?lon=&lat= */
    public function fiche(): void
    {
        if ($this->rateLimited('carte_fiche')) {
            return;
        }

        $errors = [];
        $coord  = [];
        foreach (['lon', 'lat'] as $k) {
            $v = $_GET[$k] ?? null;
            if (!is_string($v) || !is_numeric(trim($v)) || !is_finite((float) $v)) {
                $errors[$k] = "Paramètre {$k} requis, nombre décimal (WGS84).";
            } else {
                $coord[$k] = (float) $v;
            }
        }
        if ($errors === [] && !CarteFicheService::dansQuebec($coord['lon'], $coord['lat'])) {
            $errors['point'] = 'Point hors de l\'emprise du Québec.';
        }
        if ($errors !== []) {
            Response::error('Coordonnées invalides.', $errors, 422);
            return;
        }

        $fiche = (new CarteFicheService())->fiche($coord['lon'], $coord['lat']);
        header('Cache-Control: public, max-age=' . self::CACHE_FICHE_S);
        Response::success('OK', $fiche);
    }
}
