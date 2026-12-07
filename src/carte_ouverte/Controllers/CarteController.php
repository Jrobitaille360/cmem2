<?php

namespace CarteOuverte\Controllers;

use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\Response;
use CarteOuverte\Models\CarteStore;
use CarteOuverte\Services\CarteFicheService;
use CarteOuverte\Services\CarteTravauxService;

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
    /** Une heure : la fiche porte des données vivantes (travaux, #670). */
    private const CACHE_FICHE_S       = 3600;
    private const CACHE_TRAVAUX_S     = 3600;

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

    /** GET /carte/travaux — GeoJSON brut, sans enveloppe (lu tel quel par MapLibre). */
    public function travaux(): void
    {
        if ($this->rateLimited('carte_travaux')) {
            return;
        }
        $json = (new CarteTravauxService())->featureCollection();
        http_response_code(200);
        header('Content-Type: application/geo+json; charset=utf-8');
        header('Cache-Control: public, max-age=' . self::CACHE_TRAVAUX_S);
        header('Vary: Origin, Accept-Encoding');
        // ~700 Ko bruts, le serveur ne compresse pas : gzip ici (~10 fois plus léger).
        if (function_exists('gzencode') && str_contains(strtolower($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip')) {
            $json = gzencode($json, 6);
            header('Content-Encoding: gzip');
        }
        header('Content-Length: ' . strlen($json));
        echo $json;
    }
}
