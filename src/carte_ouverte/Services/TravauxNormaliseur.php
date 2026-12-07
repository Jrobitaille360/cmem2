<?php

namespace CarteOuverte\Services;

/**
 * Normalisation des sources « travaux » et PQI (directive carte_ouverte #670, phase 9).
 *
 * PHP pur, sans base : chaque source est ramenée au modèle commun
 * { source, id, nature, entrave, localisation, debut, fin, maj, geometrie } — dates ISO 8601 UTC
 * (« …Z ») ou null, géométrie GeoJSON WGS84 simplifiée (~5 m) et arrondie à 6 décimales.
 * Seuls les chantiers en cours ou à venir (fin nulle ou postérieure à $now) sont rendus.
 *
 * Minimisation : aucun nom d'organisation, de demandeur ou de personne n'est repris
 * (Montréal organizationname / submittercategory, Laval RESPONSABLE, Trois-Rivières DESCRIPTION).
 *
 * Toute entrée illisible lève une exception : la source garde alors ses dernières données.
 */
final class TravauxNormaliseur
{
    public const SOURCES_CHANTIERS = ['mtmd', 'quebec', 'saguenay', 'montreal', 'laval', 'trois_rivieres'];

    /** Fuseau des dates locales des producteurs (MTMD, Saguenay, Laval). */
    private const FUSEAU_LOCAL = 'America/Toronto';

    /** Tolérance de simplification des géométries, en mètres. */
    public const TOLERANCE_M = 5.0;

    /** Mètres par degré de latitude (rayon terrestre moyen, identique au front). */
    private const M_PAR_DEG = 6371008.8 * M_PI / 180;

    /** WZDx vehicle_impact → libellé. */
    private const IMPACTS_WZDX = [
        'all-lanes-closed'    => 'Fermeture complète',
        'some-lanes-closed'   => 'Fermeture partielle',
        'all-lanes-open'      => 'Voies ouvertes',
        'alternating-one-way' => 'Circulation en alternance',
        'unknown'             => null,
    ];

    /** Laval : statuts gardés ; types qui ne sont pas des chantiers (itinéraires de camions). */
    private const LAVAL_STATUTS      = ['Existant', 'Proposé'];
    private const LAVAL_TYPES_EXCLUS = ['Parcours - Itinéraire'];

    /** PQI : anciens noms → municipalité actuelle (noms normalisés). */
    public const ALIAS_LIEUX = [
        'jonquiere'      => 'saguenay',
        'chicoutimi'     => 'saguenay',
        'la baie'        => 'saguenay',
        'laterriere'     => 'saguenay',
        'shipshaw'       => 'saguenay',
        'lac-kenogami'   => 'saguenay',
        'canton-tremblay' => 'saguenay',
    ];

    public const PQI_ETAT_EXCLU = 'En service';

    // ─────────────────────────────────────────────────────────────────────────
    // Chantiers
    // ─────────────────────────────────────────────────────────────────────────

    /** @return list<array{source:string,id:string,nature:?string,entrave:?string,localisation:?string,debut:?string,fin:?string,maj:?string,geometrie:array}> */
    public static function chantiers(string $source, string $brut, \DateTimeImmutable $now): array
    {
        if (!in_array($source, self::SOURCES_CHANTIERS, true)) {
            throw new \InvalidArgumentException("Source inconnue : {$source}");
        }
        $lignes = $source === 'montreal' ? self::montreal($brut) : self::geojson($source, $brut);

        $limite = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $res = [];
        foreach ($lignes as $c) {
            if ($c === null || $c['id'] === '' || $c['geometrie'] === null) {
                continue;
            }
            if ($c['fin'] !== null && $c['fin'] <= $limite) {
                continue; // terminé (ISO UTC : comparaison lexicale)
            }
            $res[] = ['source' => $source] + $c;
        }
        return $res;
    }

    /** @return iterable<?array> */
    private static function geojson(string $source, string $brut): iterable
    {
        $fc = json_decode($brut, true);
        if (!is_array($fc) || !isset($fc['features']) || !is_array($fc['features'])) {
            throw new \RuntimeException("{$source} : FeatureCollection illisible (" . json_last_error_msg() . ')');
        }
        foreach ($fc['features'] as $f) {
            $p = is_array($f['properties'] ?? null) ? $f['properties'] : [];
            $g = self::geometrie($f['geometry'] ?? null);
            yield match ($source) {
                'mtmd'           => self::mtmd($f, $p, $g),
                'quebec'         => self::quebec($f, $p, $g),
                'saguenay'       => self::saguenay($p, $g),
                'laval'          => self::laval($f, $p, $g),
                'trois_rivieres' => self::troisRivieres($p, $g),
            };
        }
    }

    private static function mtmd(array $f, array $p, ?array $g): array
    {
        $entrave = self::texte($p['entrave'] ?? null);
        $type    = self::texte($p['entraveType'] ?? null);
        return self::chantier(
            (string) ($p['identifiant'] ?? $f['id'] ?? ''),
            $p['identificationDesTravaux'] ?? null,
            $entrave !== null && $type !== null ? "{$entrave} — {$type}" : ($entrave ?? $type),
            $p['localisation'] ?? null,
            self::dateLocale('Y/m/d H:i:s', $p['debut'] ?? null),
            self::dateLocale('Y/m/d H:i:s', $p['fin'] ?? null),
            self::dateLocale('Y/m/d H:i:s', $p['miseAJour'] ?? null),
            $g
        );
    }

    private static function quebec(array $f, array $p, ?array $g): ?array
    {
        if (($p['event_status'] ?? null) === 'completed') {
            return null;
        }
        $impact = (string) ($p['vehicle_impact'] ?? '');
        $rues   = array_filter(array_map(fn ($r) => self::texte($r), (array) ($p['road_names'] ?? [])));
        return self::chantier(
            (string) ($f['id'] ?? $p['road_event_id'] ?? ''),
            $p['description'] ?? null,
            array_key_exists($impact, self::IMPACTS_WZDX) ? self::IMPACTS_WZDX[$impact] : $impact,
            $rues !== [] ? implode(', ', $rues) : ($p['description'] ?? null),
            self::dateIso($p['start_date'] ?? null),
            self::dateIso($p['end_date'] ?? null),
            self::dateIso($p['update_date'] ?? null),
            $g
        );
    }

    private static function saguenay(array $p, ?array $g): array
    {
        $lieu = self::texte($p['localisation'] ?? null);
        $arr  = self::texte($p['arrondissement'] ?? null);
        return self::chantier(
            (string) ($p['id'] ?? ''),
            $p['type'] ?? null,
            $p['etat'] ?? null,
            $lieu !== null && $arr !== null ? "{$lieu} ({$arr})" : ($lieu ?? $arr),
            self::dateLocale('Y-m-d\TH:i:s', isset($p['date_debut']) ? substr((string) $p['date_debut'], 0, 19) : null),
            self::dateLocale('Y-m-d\TH:i:s', isset($p['date_fin']) ? substr((string) $p['date_fin'], 0, 19) : null),
            null,
            $g
        );
    }

    private static function laval(array $f, array $p, ?array $g): ?array
    {
        if (!in_array($p['STATUT'] ?? null, self::LAVAL_STATUTS, true) || in_array($p['TYPE'] ?? null, self::LAVAL_TYPES_EXCLUS, true)) {
            return null;
        }
        // Aucun identifiant dans la source : empreinte stable des champs descriptifs (RESPONSABLE exclu).
        $id = substr(sha1(json_encode([
            $p['TYPE'] ?? null, $p['NATURE_TRAVAUX'] ?? null, $p['LOCALISATION'] ?? null,
            $p['DATE_DEBUT'] ?? null, $p['DATE_FIN'] ?? null, $f['geometry']['coordinates'] ?? null,
        ])), 0, 20);
        return self::chantier(
            $id,
            self::texte($p['NATURE_TRAVAUX'] ?? null) ?? ($p['TYPE'] ?? null),
            self::texte($p['ENTRAVE'] ?? null) ?? ($p['CIRCULATION'] ?? null),
            $p['LOCALISATION'] ?? null,
            self::dateLocale('m/d/Y H:i:s', $p['DATE_DEBUT'] ?? null),
            self::dateLocale('m/d/Y H:i:s', $p['DATE_FIN'] ?? null),
            null,
            $g
        );
    }

    /** NOM_PROJET « lieu - nature » ; DESCRIPTION jamais reprise (noms de personnes). */
    private static function troisRivieres(array $p, ?array $g): array
    {
        $nom  = (string) self::texte($p['NOM_PROJET'] ?? null);
        $pos  = strpos($nom, ' - ');
        $lieu = $pos !== false ? substr($nom, 0, $pos) : null;
        $nat  = $pos !== false ? substr($nom, $pos + 3) : $nom;
        $utc  = fn ($v) => self::dateFormat('YmdHis', $v, new \DateTimeZone('UTC'));
        return self::chantier(
            (string) ($p['OBJECTID'] ?? ''),
            $nat,
            $p['TYPE_TRAVAUX'] ?? null,
            $lieu,
            $utc($p['DATE_DEBUT'] ?? null),
            $utc($p['DATE_FIN'] ?? null),
            null,
            $g
        );
    }

    /** Montréal : CSV, points longitude / latitude. organizationname et submittercategory ignorés. */
    private static function montreal(string $brut): iterable
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, $brut);
        rewind($h);
        $entete = fgetcsv($h, 0, ',', '"', '');
        if (!is_array($entete)) {
            throw new \RuntimeException('montreal : CSV vide');
        }
        $entete[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $entete[0]);
        foreach (['id', 'longitude', 'latitude', 'duration_end_date'] as $col) {
            if (!in_array($col, $entete, true)) {
                fclose($h);
                throw new \RuntimeException("montreal : colonne {$col} absente");
            }
        }
        $n = count($entete);
        try {
            while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (count($r) !== $n) {
                    continue;
                }
                $a = array_combine($entete, $r);
                $lon = $a['longitude'];
                $lat = $a['latitude'];
                $g = is_numeric($lon) && is_numeric($lat)
                    ? self::geometrie(['type' => 'Point', 'coordinates' => [(float) $lon, (float) $lat]]) : null;
                yield self::chantier(
                    (string) $a['id'],
                    $a['reason_category'] ?? null,
                    null,
                    $a['occupancy_name'] ?? null,
                    self::dateIso($a['duration_start_date'] ?? null),
                    self::dateIso($a['duration_end_date'] ?? null),
                    self::dateIso($a['load_date'] ?? null),
                    $g
                );
            }
        } finally {
            fclose($h);
        }
    }

    private static function chantier(string $id, mixed $nature, mixed $entrave, mixed $lieu, ?string $debut, ?string $fin, ?string $maj, ?array $g): array
    {
        return [
            'id'           => mb_substr(trim($id), 0, 100),
            'nature'       => self::texte($nature, 500),
            'entrave'      => self::texte($entrave, 255),
            'localisation' => self::texte($lieu, 500),
            'debut'        => $debut,
            'fin'          => $fin,
            'maj'          => $maj,
            'geometrie'    => $g,
        ];
    }

    private static function texte(mixed $v, int $max = 500): ?string
    {
        if (!is_scalar($v)) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    private static function dateIso(mixed $v): ?string
    {
        if (!is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable(trim($v)))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        } catch (\Exception $e) {
            return null;
        }
    }

    private static function dateLocale(string $format, mixed $v): ?string
    {
        return self::dateFormat($format, $v, new \DateTimeZone(self::FUSEAU_LOCAL));
    }

    private static function dateFormat(string $format, mixed $v, \DateTimeZone $tz): ?string
    {
        if (!is_scalar($v) || trim((string) $v) === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!' . $format, trim((string) $v), $tz);
        return $d === false ? null : $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PQI
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Projets du tableau de bord (CSV), « En service » exclu.
     *
     * @return list<array{no:string,nom:string,etat:string,secteur:?string,nature:?string,cout_total_m:?float,mise_en_service:?string,organisme:?string,localisation:?string,lieux:list<string>}>
     */
    public static function pqi(string $csv): array
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, $csv);
        rewind($h);
        try {
            $entete = fgetcsv($h, 0, ',', '"', '');
            if (!is_array($entete)) {
                throw new \RuntimeException('pqi : CSV vide');
            }
            $entete[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $entete[0]);
            foreach (['no_projet', 'nom_projet', 'etat_avancement', 'localisation', 'cout_total'] as $col) {
                if (!in_array($col, $entete, true)) {
                    throw new \RuntimeException("pqi : colonne {$col} absente");
                }
            }
            $n = count($entete);
            $projets = [];
            while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (count($r) !== $n) {
                    continue;
                }
                $a = array_combine($entete, $r);
                $no   = self::texte($a['no_projet'], 20);
                $etat = self::texte($a['etat_avancement'], 50);
                if ($no === null || $etat === null || $etat === self::PQI_ETAT_EXCLU) {
                    continue;
                }
                $cout = str_replace([' ', ','], ['', '.'], (string) $a['cout_total']);
                $lieu = self::texte($a['localisation'], 255);
                $projets[] = [
                    'no'              => $no,
                    'nom'             => (string) self::texte($a['nom_projet'], 500),
                    'etat'            => $etat,
                    'secteur'         => self::texte($a['secteur_activite'] ?? null, 255),
                    'nature'          => self::texte($a['nature_travaux'] ?? null, 255),
                    'cout_total_m'    => is_numeric($cout) ? round((float) $cout, 2) : null,
                    'mise_en_service' => self::texte($a['date_fin_mise_en_service'] ?? null, 50),
                    'organisme'       => self::texte($a['organisme'] ?? null, 255),
                    'localisation'    => $lieu,
                    'lieux'           => $lieu !== null ? self::lieux($lieu) : [],
                ];
            }
        } finally {
            fclose($h);
        }
        if ($projets === []) {
            throw new \RuntimeException('pqi : aucun projet lu');
        }
        return $projets;
    }

    /** « A et B », « A, B et C », « De A à B » → noms normalisés, alias résolus, sans doublon. */
    public static function lieux(string $localisation): array
    {
        $s = trim($localisation);
        $parts = preg_match('/^De\s+(.+?)\s+à\s+(.+)$/u', $s, $m)
            ? [$m[1], $m[2]]
            : preg_split('/\s*,\s*|\s+et\s+/u', $s);
        $res = [];
        foreach ($parts ?: [] as $p) {
            $n = self::normaliserNom($p);
            if ($n !== '') {
                $res[] = self::ALIAS_LIEUX[$n] ?? $n;
            }
        }
        return array_values(array_unique($res));
    }

    /** Minuscules, sans accents, espaces réduits ; apostrophes et traits d'union gardés. */
    public static function normaliserNom(string $nom): string
    {
        $s = mb_strtolower(trim($nom), 'UTF-8');
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u',
            'ü' => 'u', 'ú' => 'u', 'ç' => 'c', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', '’' => "'", '–' => '-',
        ]);
        return preg_replace('/\s+/u', ' ', $s) ?? $s;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Géométrie
    // ─────────────────────────────────────────────────────────────────────────

    /** Géométrie validée, simplifiée et arrondie ; null si absente ou invalide. */
    private static function geometrie(mixed $g): ?array
    {
        if (!is_array($g) || !in_array($g['type'] ?? null, ['Point', 'LineString', 'Polygon', 'MultiPoint', 'MultiLineString', 'MultiPolygon'], true)
            || !is_array($g['coordinates'] ?? null) || $g['coordinates'] === []) {
            return null;
        }
        try {
            $s = self::simplifier($g);
            self::rectangle($s); // lève si coordonnées non numériques
            return $s;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Douglas-Peucker (tolérance en mètres, projection locale), coordonnées arrondies à 6 décimales. */
    public static function simplifier(array $g, float $toleranceM = self::TOLERANCE_M): array
    {
        $ligne = fn (array $pts, int $min) => self::arrondir(self::douglasPeucker($pts, $toleranceM, $min));
        $c = $g['coordinates'];
        $coords = match ($g['type']) {
            'Point'           => self::arrondir([$c])[0],
            'MultiPoint'      => self::arrondir($c),
            'LineString'      => $ligne($c, 2),
            'MultiLineString' => array_map(fn ($l) => $ligne($l, 2), $c),
            'Polygon'         => array_map(fn ($r) => $ligne($r, 4), $c),
            'MultiPolygon'    => array_map(fn ($p) => array_map(fn ($r) => $ligne($r, 4), $p), $c),
        };
        return ['type' => $g['type'], 'coordinates' => $coords];
    }

    private static function arrondir(array $pts): array
    {
        return array_map(fn ($p) => [round((float) $p[0], 6), round((float) $p[1], 6)], $pts);
    }

    private static function douglasPeucker(array $pts, float $tol, int $min): array
    {
        $n = count($pts);
        if ($n <= 2) {
            return $pts;
        }
        $cosLat = cos(deg2rad((float) $pts[0][1]));
        $xy = array_map(fn ($p) => [(float) $p[0] * $cosLat * self::M_PAR_DEG, (float) $p[1] * self::M_PAR_DEG], $pts);
        $garde = array_fill(0, $n, false);
        $garde[0] = $garde[$n - 1] = true;
        $pile = [[0, $n - 1]];
        while ($pile) {
            [$a, $b] = array_pop($pile);
            $dMax = 0.0;
            $iMax = -1;
            for ($i = $a + 1; $i < $b; $i++) {
                $d = self::distanceSegment($xy[$i][0], $xy[$i][1], $xy[$a], $xy[$b]);
                if ($d > $dMax) {
                    $dMax = $d;
                    $iMax = $i;
                }
            }
            if ($iMax >= 0 && $dMax > $tol) {
                $garde[$iMax] = true;
                $pile[] = [$a, $iMax];
                $pile[] = [$iMax, $b];
            }
        }
        $res = [];
        foreach ($pts as $i => $p) {
            if ($garde[$i]) {
                $res[] = $p;
            }
        }
        return count($res) >= $min ? $res : $pts;
    }

    private static function distanceSegment(float $px, float $py, array $a, array $b): float
    {
        [$ax, $ay] = $a;
        [$bx, $by] = $b;
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $l2 = $dx * $dx + $dy * $dy;
        $t  = $l2 > 0 ? max(0.0, min(1.0, (($px - $ax) * $dx + ($py - $ay) * $dy) / $l2)) : 0.0;
        return hypot($px - ($ax + $t * $dx), $py - ($ay + $t * $dy));
    }

    /** Rectangle englobant [minLon, minLat, maxLon, maxLat]. */
    public static function rectangle(array $g): array
    {
        $r = [INF, INF, -INF, -INF];
        $walk = function ($c) use (&$walk, &$r): void {
            if (is_array($c) && isset($c[0]) && !is_array($c[0])) {
                if (!is_numeric($c[0]) || !is_numeric($c[1] ?? null)) {
                    throw new \RuntimeException('coordonnée invalide');
                }
                $r = [min($r[0], (float) $c[0]), min($r[1], (float) $c[1]), max($r[2], (float) $c[0]), max($r[3], (float) $c[1])];
                return;
            }
            foreach ((array) $c as $s) {
                $walk($s);
            }
        };
        $walk($g['coordinates'] ?? []);
        if ($r[0] === INF) {
            throw new \RuntimeException('géométrie vide');
        }
        return $r;
    }

    /** Distance (m) du point à la géométrie : point le plus proche ; 0 dans un polygone. */
    public static function distanceM(float $lon, float $lat, array $g): float
    {
        $k  = cos(deg2rad($lat)) * self::M_PAR_DEG;
        $xy = fn (array $p) => [((float) $p[0] - $lon) * $k, ((float) $p[1] - $lat) * self::M_PAR_DEG];
        $ligne = function (array $pts) use ($xy): float {
            $min = INF;
            $prec = null;
            foreach ($pts as $p) {
                $q = $xy($p);
                $min = min($min, $prec === null ? hypot($q[0], $q[1]) : self::distanceSegment(0.0, 0.0, $prec, $q));
                $prec = $q;
            }
            return $min;
        };
        $c = $g['coordinates'] ?? [];
        switch ($g['type'] ?? '') {
            case 'Point':
                return $ligne([$c]);
            case 'MultiPoint':
            case 'LineString':
                return $ligne($c);
            case 'MultiLineString':
                return $c ? min(array_map($ligne, $c)) : INF;
            case 'Polygon':
            case 'MultiPolygon':
                if (CarteFicheService::pointDansGeometrie($lon, $lat, $g)) {
                    return 0.0;
                }
                $anneaux = $g['type'] === 'Polygon' ? $c : array_merge(...array_values($c));
                return $anneaux ? min(array_map($ligne, $anneaux)) : INF;
            default:
                return INF;
        }
    }
}
