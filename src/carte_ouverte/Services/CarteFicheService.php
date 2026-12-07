<?php

namespace CarteOuverte\Services;

use AuthGroups\Services\LogService;
use CarteOuverte\Models\CarteStore;

/**
 * Fiche « terrain » : croise un point WGS84 avec les 5 couches « terrain » (par municipalité),
 * cherche les services à proximité (écoles, santé, épiceries ; tout le Québec, #613), les
 * chantiers à 500 m et les projets PQI de la municipalité (#670).
 *
 * Résultats bruts par couche (les libellés restent côté front). Chaque couche porte
 * `statut` = ok | indisponible ; une couche en échec n'empêche pas les autres.
 * Algorithmes repris de carte_ouverte src/lib/geo.ts et src/lib/terrain.ts.
 */
class CarteFicheService
{
    public const COUCHES_TERRAIN = ['zone_agricole', 'zones_inondables', 'milieux_humides', 'feux_foret', 'internet'];

    /** Couches de services à proximité (tout le Québec, hors municipalités) — directive #613. */
    public const COUCHES_SERVICES = ['ecoles', 'sante', 'epiceries'];

    /**
     * Limites administratives, tout le Québec (directive #652) : id de couche → clé de
     * couches.territoire dans la fiche.
     */
    public const COUCHES_LIMITES = ['municipalites', 'mrc', 'regions', 'css_fr', 'css_en'];
    private const CLES_TERRITOIRE = [
        'municipalites' => 'municipalite',
        'mrc'           => 'mrc',
        'regions'       => 'region',
        'css_fr'        => 'css_fr',
        'css_en'        => 'css_en',
    ];

    /** Rayon de recherche des services, en mètres. */
    public const RAYON_SERVICES_M = 50000;

    /** Rayon de recherche du pseudo-logement le plus proche (DNLB), en mètres. */
    public const RAYON_INTERNET_M = 500;

    /** Rayon terrestre moyen (m), identique au front. */
    private const RAYON_TERRE_M = 6371008.8;

    /** Emprise du Québec (WGS84), avec marge. */
    public const EMPRISE_QUEBEC = ['lon_min' => -79.8, 'lon_max' => -57.0, 'lat_min' => 44.9, 'lat_max' => 62.7];

    public function __construct(private CarteStore $store = new CarteStore(), private ?CarteTravauxService $travaux = null)
    {
    }

    public static function dansQuebec(float $lon, float $lat): bool
    {
        $e = self::EMPRISE_QUEBEC;
        return $lon >= $e['lon_min'] && $lon <= $e['lon_max'] && $lat >= $e['lat_min'] && $lat <= $e['lat_max'];
    }

    public function fiche(float $lon, float $lat): array
    {
        $couches = ['territoire' => $this->territoire($lon, $lat)];
        try {
            $municipalites = $this->store->municipalitesAt($lon, $lat);
            $couvertes     = $this->store->couchesCouvertes($municipalites);
        } catch (\Throwable $e) {
            $this->logErreur('municipalites', $e);
            $municipalites = [];
            $couvertes     = [];
        }

        foreach (self::COUCHES_TERRAIN as $id) {
            if (!in_array($id, $couvertes, true)) {
                $couches[$id] = ['statut' => 'indisponible'];
                continue;
            }
            try {
                $couches[$id] = ['statut' => 'ok'] + $this->croiser($id, $municipalites, $lon, $lat);
            } catch (\Throwable $e) {
                $this->logErreur($id, $e);
                $couches[$id] = ['statut' => 'indisponible'];
            }
        }

        try {
            $services = $this->store->servicesDisponibles();
        } catch (\Throwable $e) {
            $this->logErreur('services', $e);
            $services = [];
        }
        foreach (self::COUCHES_SERVICES as $id) {
            if (!in_array($id, $services, true)) {
                $couches[$id] = ['statut' => 'indisponible'];
                continue;
            }
            try {
                $couches[$id] = ['statut' => 'ok', 'proches' => $this->proches($id, $lon, $lat)];
            } catch (\Throwable $e) {
                $this->logErreur($id, $e);
                $couches[$id] = ['statut' => 'indisponible'];
            }
        }

        $mun = $couches['territoire']['municipalite'] ?? null;
        [$couches['travaux'], $couches['projets_pqi']] = $this->travaux($lon, $lat, is_array($mun) ? $mun : null);

        return ['point' => ['lon' => $lon, 'lat' => $lat], 'couches' => $couches];
    }

    /**
     * Chantiers à 500 m et projets PQI de la municipalité (directive #670). La municipalité vient
     * de la section « Territoire » (SDA) ; sans elle, couverture_municipale false et aucun projet.
     */
    private function travaux(float $lon, float $lat, ?array $municipalite): array
    {
        $svc = $this->travaux ?? new CarteTravauxService($this->store->db());
        try {
            $travaux = $svc->chantiersDisponibles()
                ? [
                    'statut'                => 'ok',
                    'rayon_m'               => CarteTravauxService::RAYON_M,
                    'couverture_municipale' => isset(CarteTravauxService::MUNICIPALITES_COUVERTES[(string) ($municipalite['code'] ?? '')]),
                    'chantiers'             => $svc->chantiersProches($lon, $lat),
                ]
                : ['statut' => 'indisponible'];
        } catch (\Throwable $e) {
            $this->logErreur('travaux', $e);
            $travaux = ['statut' => 'indisponible'];
        }
        try {
            $nom = $municipalite['nom'] ?? null;
            $pqi = $svc->pqiDisponible()
                ? ['statut' => 'ok', 'municipalite' => $nom, 'projets' => $nom !== null ? $svc->projetsPqi($nom) : []]
                : ['statut' => 'indisponible'];
        } catch (\Throwable $e) {
            $this->logErreur('projets_pqi', $e);
            $pqi = ['statut' => 'indisponible'];
        }
        return [$travaux, $pqi];
    }

    /**
     * Section « Territoire » : { code, nom } du territoire contenant le point pour chaque
     * découpage, null hors de tout territoire. « indisponible » tant qu'un des 5 découpages
     * n'est pas importé (un null serait alors trompeur).
     */
    private function territoire(float $lon, float $lat): array
    {
        try {
            if (array_diff(self::COUCHES_LIMITES, $this->store->limitesDisponibles()) !== []) {
                return ['statut' => 'indisponible'];
            }
            $t = ['statut' => 'ok'];
            foreach (self::CLES_TERRITOIRE as $couche => $cle) {
                $t[$cle] = null;
                foreach ($this->store->limitesCandidates($couche, $lon, $lat) as $c) {
                    if (self::pointDansWkb($lon, $lat, $this->store->limiteWkb((int) $c['id']))) {
                        $t[$cle] = ['code' => (string) $c['code'], 'nom' => (string) $c['nom']];
                        break;
                    }
                }
            }
            return $t;
        } catch (\Throwable $e) {
            $this->logErreur('territoire', $e);
            return ['statut' => 'indisponible'];
        }
    }

    /** Établissement le plus proche par couple (cat, langue), à moins de 50 km (haversine). */
    private function proches(string $id, float $lon, float $lat): array
    {
        $plus = [];
        foreach ($this->store->servicesDans($id, self::rectangleAutour($lon, $lat, self::RAYON_SERVICES_M)) as $s) {
            $d = self::distanceM($lon, $lat, $s['lon'], $s['lat']);
            $cle = $s['cat'] . '|' . ($s['langue'] ?? '');
            if ($d <= self::RAYON_SERVICES_M && (!isset($plus[$cle]) || $d < $plus[$cle]['d'])) {
                $plus[$cle] = ['d' => $d, 's' => $s];
            }
        }
        ksort($plus);

        $proches = [];
        foreach ($plus as ['d' => $d, 's' => $s]) {
            $p = ['cat' => $s['cat']];
            if ($id === 'ecoles') {
                $p['langue'] = $s['langue'];
            }
            $proches[] = $p + ['nom' => $s['nom'], 'adresse' => $s['adresse'], 'distance_m' => (int) round($d)];
        }
        return $proches;
    }

    /** Rectangle englobant le cercle de rayon $m autour du point (marge de 1 %). */
    private static function rectangleAutour(float $lon, float $lat, float $m): array
    {
        $dLat = rad2deg($m / self::RAYON_TERRE_M) * 1.01;
        $dLon = $dLat / max(cos(deg2rad($lat)), 1e-6);
        return [$lon - $dLon, $lat - $dLat, $lon + $dLon, $lat + $dLat];
    }

    private function croiser(string $id, array $municipalites, float $lon, float $lat): array
    {
        if ($id === 'internet') {
            return ['proche' => $this->internet($municipalites, $lon, $lat)];
        }

        $proprietes = [];
        foreach ($this->store->candidatsContenant($id, $municipalites, $lon, $lat) as $objet) {
            if (self::pointDansWkb($lon, $lat, $objet['wkb'])) {
                $proprietes[] = $objet['proprietes'];
            }
        }
        $dedans = $proprietes !== [];

        return match ($id) {
            'zone_agricole'    => ['dedans' => $dedans],
            'zones_inondables' => ['dedans' => $dedans, 'zones' => self::zonesInondables($proprietes)],
            'milieux_humides'  => ['dedans' => $dedans, 'milieux' => self::milieuxHumides($proprietes)],
            'feux_foret'       => ['classe' => self::classeFeu($proprietes)],
        };
    }

    /** Liste dédoublonnée, grand courant (0-20 ans) avant faible courant. */
    private static function zonesInondables(array $objets): array
    {
        $zones = [];
        foreach ($objets as $o) {
            $z = [
                'description'  => $o['Description']  ?? null,
                'no_rapport'   => $o['No_rapport']   ?? null,
                'nm_rapport'   => $o['Nm_rapport']   ?? null,
                'date_rapport' => $o['Date_rapport'] ?? null,
            ];
            $zones[json_encode($z)] = $z;
        }
        $zones = array_values($zones);
        $rang  = fn (array $z) => preg_match('/grand courant/i', (string) $z['description']) ? 0 : 1;
        usort($zones, fn ($a, $b) => $rang($a) <=> $rang($b));
        return $zones;
    }

    private static function milieuxHumides(array $objets): array
    {
        $milieux = [];
        foreach ($objets as $o) {
            $m = ['classe' => $o['CLASSE'] ?? null, 'confiance' => $o['CONFIANCE'] ?? null];
            $milieux[json_encode($m)] = $m;
        }
        return array_values($milieux);
    }

    /** Classe la plus élevée (1 à 5) ; 0 ou aucune → null. */
    private static function classeFeu(array $objets): ?int
    {
        $max = 0;
        foreach ($objets as $o) {
            $max = max($max, (int) ($o['classe'] ?? 0));
        }
        return $max > 0 ? $max : null;
    }

    private function internet(array $municipalites, float $lon, float $lat): ?array
    {
        $bbox = self::rectangleAutour($lon, $lat, self::RAYON_INTERNET_M);

        $meilleur = null;
        foreach ($this->store->pointsDans('internet', $municipalites, $bbox) as $p) {
            $d = self::distanceM($lon, $lat, $p['lon'], $p['lat']);
            if ($d <= self::RAYON_INTERNET_M && ($meilleur === null || $d < $meilleur['d'])) {
                $meilleur = ['d' => $d, 'p' => $p['proprietes']];
            }
        }
        if ($meilleur === null) {
            return null;
        }
        $pr = $meilleur['p'];
        return [
            'c'          => $pr['c'] ?? null,
            'f'          => $pr['f'] ?? null,
            's'          => $pr['s'] ?? null,
            'm'          => isset($pr['m']) ? (int) $pr['m'] : null,
            'distance_m' => (int) round($meilleur['d']),
        ];
    }

    /** Haversine, rayon terrestre moyen. */
    public static function distanceM(float $lon1, float $lat1, float $lon2, float $lat2): float
    {
        $r = M_PI / 180;
        $h = sin(($lat2 - $lat1) * $r / 2) ** 2
           + cos($lat1 * $r) * cos($lat2 * $r) * sin(($lon2 - $lon1) * $r / 2) ** 2;
        return 2 * self::RAYON_TERRE_M * asin(sqrt($h));
    }

    /** Point dans Polygon / MultiPolygon / GeometryCollection ; lignes et points ne contiennent rien. */
    public static function pointDansGeometrie(float $x, float $y, ?array $g): bool
    {
        if (!$g) {
            return false;
        }
        switch ($g['type'] ?? '') {
            case 'Polygon':
                return self::dansPolygone($x, $y, $g['coordinates'] ?? []);
            case 'MultiPolygon':
                foreach ($g['coordinates'] ?? [] as $poly) {
                    if (self::dansPolygone($x, $y, $poly)) {
                        return true;
                    }
                }
                return false;
            case 'GeometryCollection':
                foreach ($g['geometries'] ?? [] as $sous) {
                    if (self::pointDansGeometrie($x, $y, $sous)) {
                        return true;
                    }
                }
                return false;
            default:
                return false;
        }
    }

    /** Premier anneau = contour, suivants = trous. */
    private static function dansPolygone(float $x, float $y, array $anneaux): bool
    {
        if ($anneaux === [] || !self::dansAnneau($x, $y, $anneaux[0])) {
            return false;
        }
        for ($i = 1, $n = count($anneaux); $i < $n; $i++) {
            if (self::dansAnneau($x, $y, $anneaux[$i])) {
                return false;
            }
        }
        return true;
    }

    /** Lancer de rayon (pair-impair). */
    private static function dansAnneau(float $x, float $y, array $anneau): bool
    {
        $dedans = false;
        $n = count($anneau);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $anneau[$i];
            [$xj, $yj] = $anneau[$j];
            if (($yi > $y) !== ($yj > $y) && $x < (($xj - $xi) * ($y - $yi)) / ($yj - $yi) + $xi) {
                $dedans = !$dedans;
            }
        }
        return $dedans;
    }

    /**
     * Point dans une géométrie WKB (OGC, sans SRID) : même lancer de rayon que pointDansGeometrie,
     * sur les coordonnées lues anneau par anneau (tableau plat x0, y0, x1, y1…), sans construire
     * les tableaux imbriqués du GeoJSON (#635).
     */
    public static function pointDansWkb(float $x, float $y, string $wkb): bool
    {
        $o = 0;
        return self::wkbDans($x, $y, $wkb, $o);
    }

    /** Lit une géométrie à partir de $o (avancé jusqu'à sa fin, sauf retour anticipé sur true). */
    private static function wkbDans(float $x, float $y, string $wkb, int &$o): bool
    {
        $le   = ord($wkb[$o]) === 1;
        $u32  = $le ? 'V' : 'N';
        $type = unpack($u32, $wkb, $o + 1)[1] % 1000;
        $o += 5;

        switch ($type) {
            case 1: // Point
                $o += 16;
                return false;
            case 2: // LineString
                $o += 4 + 16 * unpack($u32, $wkb, $o)[1];
                return false;
            case 3: // Polygon : premier anneau = contour, suivants = trous
                $nAnneaux = unpack($u32, $wkb, $o)[1];
                $o += 4;
                $dedans = false;
                for ($r = 0; $r < $nAnneaux; $r++) {
                    $n = unpack($u32, $wkb, $o)[1];
                    $o += 4;
                    if ($r === 0) {
                        $dedans = $n > 0 && self::wkbAnneau($x, $y, $wkb, $o, $n, $le);
                    } elseif ($dedans && self::wkbAnneau($x, $y, $wkb, $o, $n, $le)) {
                        $dedans = false;
                    }
                    $o += 16 * $n;
                }
                return $dedans;
            case 4: case 5: case 6: case 7: // Multi* et GeometryCollection
                $n = unpack($u32, $wkb, $o)[1];
                $o += 4;
                for ($i = 0; $i < $n; $i++) {
                    if (self::wkbDans($x, $y, $wkb, $o)) {
                        return true;
                    }
                }
                return false;
            default:
                throw new \RuntimeException("WKB : type de géométrie {$type} non pris en charge");
        }
    }

    /** Lancer de rayon (pair-impair) sur un anneau de $n positions commençant à $o. */
    private static function wkbAnneau(float $x, float $y, string $wkb, int $o, int $n, bool $le): bool
    {
        $c = unpack(($le ? 'e' : 'E') . (2 * $n), $wkb, $o); // clés 1..2n
        $dedans = false;
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $xi = $c[2 * $i + 1];
            $yi = $c[2 * $i + 2];
            $xj = $c[2 * $j + 1];
            $yj = $c[2 * $j + 2];
            if (($yi > $y) !== ($yj > $y) && $x < (($xj - $xi) * ($y - $yi)) / ($yj - $yi) + $xi) {
                $dedans = !$dedans;
            }
        }
        return $dedans;
    }

    /** Journalise l'échec d'une couche, sans les coordonnées demandées. */
    private function logErreur(string $couche, \Throwable $e): void
    {
        LogService::error('carte_ouverte : couche en échec', ['couche' => $couche, 'erreur' => $e->getMessage()]);
    }
}
