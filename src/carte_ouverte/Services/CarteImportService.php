<?php

namespace CarteOuverte\Services;

use PDO;

/**
 * Import d'une municipalité : couches.json + GeoJSON produits par
 * carte_ouverte/scripts/couches_terrain.sh (WGS84, RFC 7946).
 *
 * Ré-exécutable sans doublon : la municipalité est supprimée (cascade sur ses objets
 * et sa couverture) puis réimportée dans une transaction.
 *
 * Fichiers attendus dans le dossier :
 *   couches.json                   provenance ; champ « fichier » par couche
 *   {couche}_{code}.geojson        une FeatureCollection par couche (absente = couche indisponible)
 *   limite_{code}.geojson          facultatif : limite officielle de la municipalité ; sinon
 *                                  emprise = rectangle englobant les objets importés
 */
class CarteImportService
{
    private const BATCH = 200;
    /** Taille maximale d'un INSERT groupé (géométries encodées), sous max_allowed_packet. */
    private const BATCH_OCTETS = 8 * 1024 * 1024;

    /** @var callable(string):void */
    private $out;

    public function __construct(private PDO $db, ?callable $out = null)
    {
        $this->out = $out ?? fn (string $l) => null;
    }

    public static function codeValide(string $code): bool
    {
        return (bool) preg_match('/^[0-9A-Za-z]{1,10}$/', $code);
    }

    public function supprimer(string $code): int
    {
        $st = $this->db->prepare('DELETE FROM carte_municipalites WHERE code = ?');
        $st->execute([$code]);
        $n = $st->rowCount();
        ($this->out)("Municipalité {$code} : " . ($n ? 'supprimée' : 'absente'));
        return $n;
    }

    /** @return array<string,int|null> objets importés par couche (null = couche sans GeoJSON) */
    public function importer(string $code, string $dir): array
    {
        $dir = rtrim($dir, '/\\');
        $manifest = json_decode((string) @file_get_contents("{$dir}/couches.json"), true);
        if (!is_array($manifest['couches'] ?? null)) {
            throw new \RuntimeException("couches.json absent ou invalide dans {$dir}");
        }

        // 1. Lecture des GeoJSON (avant toute écriture) et calcul de l'emprise.
        $collections = [];
        $bbox = [INF, INF, -INF, -INF];
        foreach ($manifest['couches'] as $c) {
            $id = (string) ($c['id'] ?? '');
            if ($id === '') {
                throw new \RuntimeException('Couche sans id dans couches.json');
            }
            if (in_array($id, CarteFicheService::COUCHES_SERVICES, true) || in_array($id, CarteFicheService::COUCHES_LIMITES, true)) {
                continue; // services et limites : tout le Québec, importés par importerServices() / importerLimites()
            }
            $fichier = (string) ($c['fichier'] ?? '');
            if (!str_ends_with($fichier, '.geojson')) {
                continue; // couche non géographique ici (ex. rôle en PMTiles)
            }
            $path = "{$dir}/" . basename($fichier);
            if (!file_exists($path)) {
                ($this->out)("  {$id} : {$fichier} absent → couche indisponible pour {$code}");
                $collections[$id] = false;
                continue;
            }
            $fc = json_decode((string) file_get_contents($path), true);
            if (($fc['type'] ?? '') !== 'FeatureCollection' || !is_array($fc['features'] ?? null)) {
                throw new \RuntimeException("{$fichier} : FeatureCollection attendue");
            }
            // Objets gardés encodés avec leur rectangle englobant : le tableau décodé d'un gros
            // fichier (42,8 Mo → ~440 Mo en PHP) est libéré avant de lire le suivant (#635).
            $objets = [];
            foreach ($fc['features'] as $f) {
                if (empty($f['geometry'])) {
                    continue;
                }
                $b = [INF, INF, -INF, -INF];
                self::etendre($b, $f['geometry']);
                if (!is_finite($b[0])) {
                    throw new \RuntimeException("{$fichier} : géométrie sans coordonnées");
                }
                $bbox = [min($bbox[0], $b[0]), min($bbox[1], $b[1]), max($bbox[2], $b[2]), max($bbox[3], $b[3])];
                $objets[] = [
                    json_encode($f['geometry']),
                    json_encode($f['properties'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE),
                    $b,
                ];
            }
            unset($fc);
            $collections[$id] = $objets;
        }

        $limite = null;
        if (file_exists("{$dir}/limite_{$code}.geojson")) {
            $lj = json_decode((string) file_get_contents("{$dir}/limite_{$code}.geojson"), true);
            $limite = ($lj['type'] ?? '') === 'FeatureCollection' ? ($lj['features'][0]['geometry'] ?? null)
                    : (($lj['type'] ?? '') === 'Feature' ? ($lj['geometry'] ?? null) : $lj);
            if (!$limite) {
                throw new \RuntimeException("limite_{$code}.geojson : géométrie introuvable");
            }
        } elseif (!is_finite($bbox[0])) {
            throw new \RuntimeException("Aucun objet géographique : emprise de {$code} impossible à calculer");
        }

        // 2. Écriture transactionnelle.
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM carte_municipalites WHERE code = ?')->execute([$code]);

            if ($limite) {
                $this->db->prepare(
                    "INSERT INTO carte_municipalites (code, emprise, emprise_type) VALUES (?, ST_GeomFromGeoJSON(?), 'limite')"
                )->execute([$code, json_encode($limite)]);
            } else {
                [$x1, $y1, $x2, $y2] = $bbox;
                $wkt = sprintf(
                    'POLYGON((%1$.12F %2$.12F,%3$.12F %2$.12F,%3$.12F %4$.12F,%1$.12F %4$.12F,%1$.12F %2$.12F))',
                    $x1, $y1, $x2, $y2
                );
                $this->db->prepare(
                    "INSERT INTO carte_municipalites (code, emprise, emprise_type) VALUES (?, ST_GeomFromText(?, 4326), 'rectangle')"
                )->execute([$code, $wkt]);
            }

            $couverture = $this->db->prepare(
                'INSERT INTO carte_couche_municipalite (couche_id, municipalite, nb_objets, date_ingestion) VALUES (?, ?, ?, ?)'
            );

            $bilan = [];
            foreach ($manifest['couches'] as $ordre => $c) {
                $id = (string) $c['id'];
                if (in_array($id, CarteFicheService::COUCHES_LIMITES, true)) {
                    continue; // limites administratives : ni provenance ni couverture ici (#652)
                }
                $this->upsertCouche($id, $c, $ordre);

                if (in_array($id, CarteFicheService::COUCHES_SERVICES, true)) {
                    continue; // provenance seulement : aucun objet ni couverture municipale
                }
                if (!array_key_exists($id, $collections)) {
                    // Couche non géographique : couverte, sans objets.
                    $couverture->execute([$id, $code, null, $c['date_ingestion'] ?? null]);
                    $bilan[$id] = null;
                    continue;
                }
                if ($collections[$id] === false) {
                    continue; // fichier absent : pas de couverture → indisponible
                }
                $n = $this->insererObjets($id, $code, $collections[$id]);
                $couverture->execute([$id, $code, $n, $c['date_ingestion'] ?? null]);
                $bilan[$id] = $n;
                ($this->out)("  {$id} : {$n} objet(s)");
            }

            $this->db->commit();
            return $bilan;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Import des couches de services (tout le Québec) depuis couches.json + services_*.geojson
     * (carte_ouverte/scripts/services.sh) — directive #613.
     *
     * Chaque couche présente est remplacée en entier (transaction) ; un fichier absent laisse
     * la couche telle quelle.
     *
     * @return array<string,int> établissements importés par couche
     */
    public function importerServices(string $dir): array
    {
        $dir = rtrim($dir, '/\\');
        $manifest = json_decode((string) @file_get_contents("{$dir}/couches.json"), true);
        if (!is_array($manifest['couches'] ?? null)) {
            throw new \RuntimeException("couches.json absent ou invalide dans {$dir}");
        }

        // 1. Lecture et validation (avant toute écriture).
        $lots = [];
        foreach ($manifest['couches'] as $ordre => $c) {
            $id = (string) ($c['id'] ?? '');
            if (!in_array($id, CarteFicheService::COUCHES_SERVICES, true)) {
                continue;
            }
            $fichier = basename((string) ($c['fichier'] ?? ''));
            $path = "{$dir}/{$fichier}";
            if ($fichier === '' || !file_exists($path)) {
                ($this->out)("  {$id} : {$fichier} absent → couche inchangée");
                continue;
            }
            $fc = json_decode((string) file_get_contents($path), true);
            if (($fc['type'] ?? '') !== 'FeatureCollection' || !is_array($fc['features'] ?? null)) {
                throw new \RuntimeException("{$fichier} : FeatureCollection attendue");
            }
            $lignes = [];
            foreach ($fc['features'] as $i => $f) {
                $g = $f['geometry'] ?? null;
                $p = $f['properties'] ?? [];
                if (($g['type'] ?? '') !== 'Point' || !is_numeric($g['coordinates'][0] ?? null) || !is_numeric($g['coordinates'][1] ?? null)
                    || (string) ($p['cat'] ?? '') === '' || (string) ($p['nom'] ?? '') === '') {
                    throw new \RuntimeException("{$fichier} : objet {$i} invalide (Point, cat et nom requis)");
                }
                $langue = $id === 'ecoles' ? (($p['langue'] ?? null) !== null ? (string) $p['langue'] : null) : null;
                $lignes[] = [
                    $id, isset($p['id']) ? (string) $p['id'] : null, (string) $p['cat'], $langue, (string) $p['nom'],
                    isset($p['adresse']) && $p['adresse'] !== '' ? (string) $p['adresse'] : null,
                    (float) $g['coordinates'][0], (float) $g['coordinates'][1],
                ];
            }
            $lots[$id] = ['c' => $c, 'ordre' => $ordre, 'lignes' => $lignes];
        }
        if ($lots === []) {
            throw new \RuntimeException('Aucune couche de services (' . implode(', ', CarteFicheService::COUCHES_SERVICES) . ") dans {$dir}");
        }

        // 2. Écriture transactionnelle : provenance + remplacement complet.
        $this->db->beginTransaction();
        try {
            $bilan = [];
            foreach ($lots as $id => ['c' => $c, 'ordre' => $ordre, 'lignes' => $lignes]) {
                $this->upsertCouche($id, $c, $ordre);
                $this->db->prepare('DELETE FROM carte_services WHERE couche_id = ?')->execute([$id]);
                foreach (array_chunk($lignes, self::BATCH) as $lot) {
                    $this->db->prepare(
                        'INSERT INTO carte_services (couche_id, ext_id, cat, langue, nom, adresse, lon, lat) VALUES '
                        . implode(',', array_fill(0, count($lot), '(?, ?, ?, ?, ?, ?, ?, ?)'))
                    )->execute(array_merge(...$lot));
                }
                $bilan[$id] = count($lignes);
                ($this->out)("  {$id} : {$bilan[$id]} établissement(s)");
            }
            $this->db->commit();
            return $bilan;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Fichiers lus par découpage, dans l'ordre de préférence (directive #652). Les fichiers
     * officiels du MEQ (cs_*_sda.geojson, WGS84) passent avant les copies de carte_ouverte ;
     * les commissions à statut particulier (cs_sta) desservent tous les élèves de leur
     * territoire : ajoutées aux francophones et aux anglophones.
     */
    private const FICHIERS_LIMITES = [
        'regions'       => [['regions.geojson']],
        'mrc'           => [['mrc.geojson']],
        'municipalites' => [['municipalites.geojson']],
        'css_fr'        => [['cs_fra_sda.geojson', 'cs_sta_sda.geojson'], ['css_fr.geojson']],
        'css_en'        => [['cs_ang_sda.geojson', 'cs_sta_sda.geojson'], ['css_en.geojson']],
    ];

    /** Propriétés code / nom reconnues : copies carte_ouverte, SDA, MEQ. */
    private const CHAMPS_CODE = ['code', 'RES_CO_REG', 'MRS_CO_MRC', 'MUS_CO_GEO', 'CD_CS_FRA', 'CD_CS_ANG', 'CD_CS_STA'];
    private const CHAMPS_NOM  = ['nom', 'RES_NM_REG', 'MRS_NM_MRC', 'MUS_NM_MUN', 'NOM_OFFCL_CS_FRA', 'NOM_OFFCL_CS_ANG', 'NOM_OFFCL_CS_STA'];

    /** Ressources du jeu MEQ « territoires-des-commissions-scolaires-du-quebec » (données Québec). */
    private const MEQ_JEU = 'territoires-des-commissions-scolaires-du-quebec';
    private const MEQ_URL = 'https://www.donneesquebec.ca/recherche/dataset/37d944eb-335b-40fe-8d80-835ff77bc5cb/resource';
    private const MEQ_RESSOURCES = [
        'cs_fra_sda.geojson' => '4cd70cc8-2663-4f10-bfce-bb46f62a77da',
        'cs_ang_sda.geojson' => '17ce5f5a-c6b1-454b-bedb-97d29be31943',
        'cs_sta_sda.geojson' => '957145e9-2759-4951-91d4-3cc3bc06749f',
    ];

    /**
     * Import des limites administratives (tout le Québec) depuis couches.json + GeoJSON WGS84
     * (directive #652). Chaque découpage dont un fichier est présent est remplacé en entier ;
     * tous les fichiers sont lus et validés avant la transaction unique (tout ou rien).
     *
     * @return array<string,array{territoires:int,polygones:int}> par découpage importé
     */
    public function importerLimites(string $dir): array
    {
        $dir = rtrim($dir, '/\\');
        $manifest = json_decode((string) @file_get_contents("{$dir}/couches.json"), true);
        if (!is_array($manifest['couches'] ?? null)) {
            throw new \RuntimeException("couches.json absent ou invalide dans {$dir}");
        }
        $provenance = [];
        foreach ($manifest['couches'] as $ordre => $c) {
            $id = (string) ($c['id'] ?? '');
            if (in_array($id, CarteFicheService::COUCHES_LIMITES, true)) {
                $provenance[$id] = [$c, 100 + $ordre];
            }
        }

        // 1. Lecture et validation (avant toute écriture).
        $lots = [];
        $bilan = [];
        foreach (self::FICHIERS_LIMITES as $id => $choix) {
            $fichiers = null;
            foreach ($choix as $jeu) {
                if (file_exists("{$dir}/{$jeu[0]}")) {
                    $fichiers = array_values(array_filter($jeu, fn ($f) => file_exists("{$dir}/{$f}")));
                    break;
                }
            }
            if ($fichiers === null) {
                ($this->out)("  {$id} : aucun fichier → découpage inchangé");
                continue;
            }
            if (!isset($provenance[$id])) {
                throw new \RuntimeException("{$id} : entrée absente de couches.json");
            }
            $lignes = [];
            $codes = [];
            foreach ($fichiers as $f) {
                foreach (self::lireFeatures("{$dir}/{$f}") as $i => $feat) {
                    $p = is_array($feat['properties'] ?? null) ? $feat['properties'] : [];
                    $code = self::premierChamp($p, self::CHAMPS_CODE);
                    $nom  = self::premierChamp($p, self::CHAMPS_NOM);
                    $polys = self::polygones($feat['geometry'] ?? null);
                    if ($code === null || $nom === null || $polys === []) {
                        throw new \RuntimeException("{$f} : objet {$i} invalide (code, nom et géométrie polygonale requis)");
                    }
                    foreach ($polys as $anneaux) {
                        $b = [INF, INF, -INF, -INF];
                        self::etendre($b, ['type' => 'Polygon', 'coordinates' => $anneaux]);
                        $lignes[] = [$code, $nom, self::wkbPolygone($anneaux), $b];
                    }
                    $codes[$code] = true;
                }
            }
            $lots[$id] = $lignes;
            ($this->out)(sprintf('  %s : %d territoire(s), %d polygone(s) lus (%s)', $id, count($codes), count($lignes), implode(' + ', $fichiers)));
            $bilan[$id] = ['territoires' => count($codes), 'polygones' => count($lignes)];
        }
        if ($lots === []) {
            throw new \RuntimeException('Aucun fichier de limites (' . implode(', ', array_keys(self::FICHIERS_LIMITES)) . ") dans {$dir}");
        }

        // 2. Écriture transactionnelle : provenance + remplacement complet de chaque découpage.
        $this->db->beginTransaction();
        try {
            foreach ($lots as $id => $lignes) {
                [$c, $ordre] = $provenance[$id];
                $this->upsertCouche($id, $c, $ordre);
                $this->db->prepare('DELETE FROM carte_limites WHERE couche_id = ?')->execute([$id]);
                $lot = [];
                $octets = 0;
                foreach ($lignes as $l) {
                    if ($lot !== [] && (count($lot) >= self::BATCH || $octets + strlen($l[2]) > self::BATCH_OCTETS)) {
                        $this->insererLimites($id, $lot);
                        [$lot, $octets] = [[], 0];
                    }
                    $lot[] = $l;
                    $octets += strlen($l[2]);
                }
                if ($lot !== []) {
                    $this->insererLimites($id, $lot);
                }
            }
            $this->db->commit();
            return $bilan;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function insererLimites(string $couche, array $lot): void
    {
        $sql = 'INSERT INTO carte_limites (couche_id, code, nom, geom, min_lon, min_lat, max_lon, max_lat) VALUES '
             . implode(',', array_fill(0, count($lot), '(?, ?, ?, ST_GeomFromWKB(UNHEX(?), 4326), ?, ?, ?, ?)'));
        $params = [];
        foreach ($lot as [$code, $nom, $wkb, $b]) {
            array_push($params, $couche, $code, $nom, bin2hex($wkb), $b[0], $b[1], $b[2], $b[3]);
        }
        $this->db->prepare($sql)->execute($params);
    }

    /**
     * Télécharge les 3 fichiers officiels du MEQ dans $dir et met à jour la provenance de
     * css_fr / css_en dans couches.json (date du jeu sur CKAN, date d'ingestion du jour).
     * Le MEQ met ces territoires à jour chaque mois (directive #652).
     */
    public function telechargerMeq(string $dir): void
    {
        $dir = rtrim($dir, '/\\');
        $manifestPath = "{$dir}/couches.json";
        $manifest = json_decode((string) @file_get_contents($manifestPath), true);
        if (!is_array($manifest['couches'] ?? null)) {
            throw new \RuntimeException("couches.json absent ou invalide dans {$dir}");
        }
        foreach (self::MEQ_RESSOURCES as $fichier => $ressource) {
            $corps = self::telecharger(self::MEQ_URL . "/{$ressource}/download/{$fichier}");
            $fc = json_decode($corps, true);
            if (($fc['type'] ?? '') !== 'FeatureCollection' || !is_array($fc['features'] ?? null) || $fc['features'] === []) {
                throw new \RuntimeException("{$fichier} : FeatureCollection attendue");
            }
            unset($fc);
            if (file_put_contents("{$dir}/{$fichier}.tmp", $corps) === false || !rename("{$dir}/{$fichier}.tmp", "{$dir}/{$fichier}")) {
                throw new \RuntimeException("{$fichier} : écriture impossible dans {$dir}");
            }
            ($this->out)(sprintf('  %s : %.1f Mo téléchargés', $fichier, strlen($corps) / 1048576));
        }

        $ckan = json_decode(self::telecharger('https://www.donneesquebec.ca/recherche/api/3/action/package_show?id=' . self::MEQ_JEU), true);
        $date = substr((string) ($ckan['result']['metadata_modified'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new \RuntimeException('Date du jeu MEQ introuvable sur CKAN');
        }
        foreach ($manifest['couches'] as &$c) {
            if (in_array($c['id'] ?? '', ['css_fr', 'css_en'], true)) {
                $c['date_donnee']    = $date;
                $c['millesime']      = (int) substr($date, 0, 4);
                $c['date_ingestion'] = date('Y-m-d');
            }
        }
        unset($c);
        file_put_contents($manifestPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
        ($this->out)("  couches.json : css_fr, css_en date_donnee {$date}");
    }

    private static function telecharger(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT        => 600,
            CURLOPT_USERAGENT      => 'cmem2-api carte_ouverte',
        ]);
        $corps = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        curl_close($ch);
        if (!is_string($corps) || $code !== 200) {
            throw new \RuntimeException("Téléchargement en échec ({$code}) : {$url}" . ($err ? " — {$err}" : ''));
        }
        return $corps;
    }

    /**
     * Objets d'une FeatureCollection. Format ogr2ogr (un objet par ligne, ouverture « { » seule
     * sur la première ligne) lu ligne à ligne : la copie des municipalités pèse 115 Mo ;
     * sinon décodage complet (fichiers MEQ, une seule ligne de 6 à 19 Mo).
     *
     * @return \Generator<int,array>
     */
    private static function lireFeatures(string $path): \Generator
    {
        $h = fopen($path, 'r');
        if ($h === false) {
            throw new \RuntimeException(basename($path) . ' : lecture impossible');
        }
        try {
            if (rtrim((string) fgets($h), "\r\n") === '{') {
                $i = 0;
                while (($l = fgets($h)) !== false) {
                    $l = rtrim($l, " \t\r\n");
                    if (!str_starts_with($l, '{')) {
                        continue; // en-tête, « ] » et « } » de fin
                    }
                    $f = json_decode(rtrim($l, ','), true);
                    if (($f['type'] ?? '') !== 'Feature') {
                        throw new \RuntimeException(basename($path) . " : objet {$i} illisible");
                    }
                    yield $i++ => $f;
                }
                return;
            }
        } finally {
            fclose($h);
        }
        $fc = json_decode((string) file_get_contents($path), true);
        if (($fc['type'] ?? '') !== 'FeatureCollection' || !is_array($fc['features'] ?? null)) {
            throw new \RuntimeException(basename($path) . ' : FeatureCollection attendue');
        }
        foreach ($fc['features'] as $i => $f) {
            yield $i => $f;
        }
    }

    private static function premierChamp(array $p, array $champs): ?string
    {
        foreach ($champs as $k) {
            if (isset($p[$k]) && trim((string) $p[$k]) !== '') {
                return trim((string) $p[$k]);
            }
        }
        return null;
    }

    /** Polygones (listes d'anneaux) d'une géométrie GeoJSON ; lignes et points ignorés. */
    private static function polygones(?array $g): array
    {
        return match ($g['type'] ?? '') {
            'Polygon'            => ($g['coordinates'] ?? []) !== [] ? [$g['coordinates']] : [],
            'MultiPolygon'       => array_values(array_filter($g['coordinates'] ?? [], fn ($p) => $p !== [])),
            'GeometryCollection' => array_merge([], ...array_map(fn ($s) => self::polygones($s), $g['geometries'] ?? [])),
            default              => [],
        };
    }

    /** WKB (petit-boutiste, 2D) d'un polygone GeoJSON. */
    private static function wkbPolygone(array $anneaux): string
    {
        $wkb = pack('CVV', 1, 3, count($anneaux));
        foreach ($anneaux as $anneau) {
            $xy = [];
            foreach ($anneau as $pos) {
                $xy[] = (float) $pos[0];
                $xy[] = (float) $pos[1];
            }
            $wkb .= pack('V', count($anneau)) . pack('e*', ...$xy);
        }
        return $wkb;
    }

    /** Provenance d'une couche (entrée de couches.json), créée ou mise à jour. */
    private function upsertCouche(string $id, array $c, int $ordre): void
    {
        $this->db->prepare(
            'INSERT INTO carte_couches
                (id, titre, producteur, source, licence, licence_url, millesime, date_donnee, date_ingestion,
                 lien_officiel, sources_liees, ordre)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE titre = VALUES(titre), producteur = VALUES(producteur), source = VALUES(source),
                licence = VALUES(licence), licence_url = VALUES(licence_url), millesime = VALUES(millesime),
                date_donnee = VALUES(date_donnee), date_ingestion = VALUES(date_ingestion),
                lien_officiel = VALUES(lien_officiel), sources_liees = VALUES(sources_liees), ordre = VALUES(ordre)'
        )->execute([
            $id, (string) ($c['titre'] ?? $id), $c['producteur'] ?? null, $c['source'] ?? null,
            $c['licence'] ?? null, $c['licence_url'] ?? null,
            isset($c['millesime']) ? (int) $c['millesime'] : null,
            $c['date_donnee'] ?? null, $c['date_ingestion'] ?? null, $c['lien_officiel'] ?? null,
            self::sourcesLiees($c['sources_liees'] ?? null), $ordre,
        ]);
    }

    /** Sources liées d'une couche : tableau d'objets aux 5 champs texte, JSON ou null si absent/vide. */
    private static function sourcesLiees(mixed $liste): ?string
    {
        if (!is_array($liste) || !array_is_list($liste)) {
            return null;
        }
        $champs = ['titre', 'producteur', 'licence', 'licence_url', 'lien_officiel'];
        $out = [];
        foreach ($liste as $s) {
            if (!is_array($s)) {
                continue;
            }
            $o = [];
            foreach ($champs as $k) {
                $o[$k] = isset($s[$k]) ? (string) $s[$k] : '';
            }
            $out[] = $o;
        }
        return $out === [] ? null : json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param list<array{0:string,1:string,2:array{float,float,float,float}}> $objets géométrie, propriétés (JSON), rectangle */
    private function insererObjets(string $couche, string $code, array $objets): int
    {
        $lot = [];
        $octets = 0;
        foreach ($objets as $o) {
            $taille = strlen($o[0]) + strlen($o[1]);
            if ($lot !== [] && (count($lot) >= self::BATCH || $octets + $taille > self::BATCH_OCTETS)) {
                $this->insererLot($couche, $code, $lot);
                [$lot, $octets] = [[], 0];
            }
            $lot[] = $o;
            $octets += $taille;
        }
        if ($lot !== []) {
            $this->insererLot($couche, $code, $lot);
        }
        return count($objets);
    }

    private function insererLot(string $couche, string $code, array $lot): void
    {
        $sql = 'INSERT INTO carte_objets (couche_id, municipalite, geom, min_lon, min_lat, max_lon, max_lat, proprietes) VALUES '
             . implode(',', array_fill(0, count($lot), '(?, ?, ST_GeomFromGeoJSON(?), ?, ?, ?, ?, ?)'));
        $params = [];
        foreach ($lot as [$geom, $props, $b]) {
            array_push($params, $couche, $code, $geom, $b[0], $b[1], $b[2], $b[3], $props);
        }
        $this->db->prepare($sql)->execute($params);
    }

    /** Étend le rectangle [minX, minY, maxX, maxY] avec toutes les positions de la géométrie. */
    private static function etendre(array &$bbox, array $g): void
    {
        if (($g['type'] ?? '') === 'GeometryCollection') {
            foreach ($g['geometries'] ?? [] as $s) {
                self::etendre($bbox, $s);
            }
            return;
        }
        $walk = function ($c) use (&$walk, &$bbox): void {
            if (is_array($c) && isset($c[0]) && is_numeric($c[0]) && isset($c[1]) && is_numeric($c[1])) {
                $bbox[0] = min($bbox[0], (float) $c[0]);
                $bbox[1] = min($bbox[1], (float) $c[1]);
                $bbox[2] = max($bbox[2], (float) $c[0]);
                $bbox[3] = max($bbox[3], (float) $c[1]);
                return;
            }
            if (is_array($c)) {
                foreach ($c as $sub) {
                    $walk($sub);
                }
            }
        };
        $walk($g['coordinates'] ?? []);
    }
}
