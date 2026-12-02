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
            $features = array_values(array_filter($fc['features'], fn ($f) => !empty($f['geometry'])));
            foreach ($features as $f) {
                self::etendre($bbox, $f['geometry']);
            }
            $collections[$id] = $features;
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

            $upCouche = $this->db->prepare(
                'INSERT INTO carte_couches
                    (id, titre, producteur, source, licence, licence_url, millesime, date_donnee, date_ingestion, lien_officiel, ordre)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE titre = VALUES(titre), producteur = VALUES(producteur), source = VALUES(source),
                    licence = VALUES(licence), licence_url = VALUES(licence_url), millesime = VALUES(millesime),
                    date_donnee = VALUES(date_donnee), date_ingestion = VALUES(date_ingestion),
                    lien_officiel = VALUES(lien_officiel), ordre = VALUES(ordre)'
            );
            $couverture = $this->db->prepare(
                'INSERT INTO carte_couche_municipalite (couche_id, municipalite, nb_objets, date_ingestion) VALUES (?, ?, ?, ?)'
            );

            $bilan = [];
            foreach ($manifest['couches'] as $ordre => $c) {
                $id = (string) $c['id'];
                $upCouche->execute([
                    $id, (string) ($c['titre'] ?? $id), $c['producteur'] ?? null, $c['source'] ?? null,
                    $c['licence'] ?? null, $c['licence_url'] ?? null,
                    isset($c['millesime']) ? (int) $c['millesime'] : null,
                    $c['date_donnee'] ?? null, $c['date_ingestion'] ?? null, $c['lien_officiel'] ?? null, $ordre,
                ]);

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

    private function insererObjets(string $couche, string $code, array $features): int
    {
        $n = 0;
        foreach (array_chunk($features, self::BATCH) as $lot) {
            $sql = 'INSERT INTO carte_objets (couche_id, municipalite, geom, proprietes) VALUES '
                 . implode(',', array_fill(0, count($lot), '(?, ?, ST_GeomFromGeoJSON(?), ?)'));
            $params = [];
            foreach ($lot as $f) {
                array_push(
                    $params,
                    $couche,
                    $code,
                    json_encode($f['geometry']),
                    json_encode($f['properties'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE)
                );
            }
            $this->db->prepare($sql)->execute($params);
            $n += count($lot);
        }
        return $n;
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
