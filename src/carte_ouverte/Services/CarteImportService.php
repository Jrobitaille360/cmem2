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
            if (in_array($id, CarteFicheService::COUCHES_SERVICES, true)) {
                continue; // services : tout le Québec, importés par importerServices()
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
