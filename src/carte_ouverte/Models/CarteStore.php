<?php

namespace CarteOuverte\Models;

use PDO;

/**
 * Accès aux tables carte_* (migration docs/versions-old/v-2-30-0/20261202_carte_ouverte.sql).
 *
 * Géométries en SRID 4326, axe X = longitude, Y = latitude (ordre GeoJSON).
 * Le préfiltre des objets passe par leur rectangle englobant (colonnes min_/max_lon/lat,
 * index B-tree idx_carte_objets_bbox, migration docs/versions-old/v-2-31-0/20261204_carte_objets_bbox.sql) ;
 * celui des municipalités par l'index spatial. Le test exact point-dans-polygone est
 * fait en PHP (CarteFicheService), à l'identique de l'algorithme de référence de
 * carte_ouverte (src/lib/geo.ts).
 */
class CarteStore
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? \Database::getInstance()->getConnection();
    }

    public function db(): PDO
    {
        return $this->db;
    }

    /**
     * Exécute une requête par un index spatial ; repli sans l'index si InnoDB lève
     * l'erreur 1207 (seul carte_municipalites l'utilise encore, #635).
     *
     * MariaDB 10.11 (serveur WHC) lève de façon intermittente « 1207 Update locks
     * cannot be acquired during a READ UNCOMMITTED transaction » sur une recherche
     * R-tree, quel que soit le niveau d'isolation de la session (constaté le
     * 2026-12-02 sur zone_agricole / zones_inondables / feux_foret, pas sur
     * milieux_humides).
     *
     * $sql contient le jeton {HINT}, remplacé par '' ou par l'IGNORE INDEX.
     */
    private function selectSpatial(string $sql, array $params, string $index): array
    {
        try {
            $st = $this->db->prepare(str_replace('{HINT}', '', $sql));
            $st->execute($params);
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1207) {
                throw $e;
            }
            $st = $this->db->prepare(str_replace('{HINT}', "IGNORE INDEX ({$index})", $sql));
            $st->execute($params);
        }
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function pointWkt(float $lon, float $lat): string
    {
        return sprintf('POINT(%.12F %.12F)', $lon, $lat);
    }

    private static function inList(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    /** Couches et municipalités couvertes, dans l'ordre de couches.json. */
    public function couches(): array
    {
        $rows = $this->db->query(
            "SELECT c.id, c.titre, c.producteur, c.source, c.licence, c.licence_url, c.millesime,
                    c.date_donnee, c.date_ingestion, c.lien_officiel, c.sources_liees,
                    GROUP_CONCAT(cm.municipalite ORDER BY cm.municipalite SEPARATOR ',') AS municipalites
               FROM carte_couches c
               LEFT JOIN carte_couche_municipalite cm ON cm.couche_id = c.id
              GROUP BY c.id
              ORDER BY c.ordre, c.id"
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function (array $r): array {
            $r['millesime']     = $r['millesime'] !== null ? (int) $r['millesime'] : null;
            $r['municipalites'] = $r['municipalites'] !== null && $r['municipalites'] !== ''
                ? explode(',', $r['municipalites']) : [];
            // Champ facultatif : présent seulement pour les couches à plusieurs jeux de données (#625).
            $liees = $r['sources_liees'] !== null ? json_decode($r['sources_liees'], true) : null;
            unset($r['sources_liees']);
            if (is_array($liees) && $liees !== []) {
                $r['sources_liees'] = $liees;
            }
            return $r;
        }, $rows);
    }

    /** Codes des municipalités importées dont l'emprise contient le point. */
    public function municipalitesAt(float $lon, float $lat): array
    {
        $wkt = self::pointWkt($lon, $lat);
        $rows = $this->selectSpatial(
            "SELECT code FROM carte_municipalites {HINT}
              WHERE MBRContains(emprise, ST_GeomFromText(?, 4326))
                AND (emprise_type = 'rectangle' OR ST_Contains(emprise, ST_GeomFromText(?, 4326)))",
            [$wkt, $wkt],
            'sp_carte_municipalites_emprise'
        );
        return array_column($rows, 'code');
    }

    /** Couches disponibles pour au moins une des municipalités. */
    public function couchesCouvertes(array $municipalites): array
    {
        if ($municipalites === []) {
            return [];
        }
        $st = $this->db->prepare(
            'SELECT DISTINCT couche_id FROM carte_couche_municipalite
              WHERE nb_objets IS NOT NULL AND municipalite IN (' . self::inList($municipalites) . ')'
        );
        $st->execute(array_values($municipalites));
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Objets dont le rectangle englobant contient le point : [['wkb' => string, 'proprietes' => array]].
     *
     * WKB plutôt que GeoJSON : un polygone de feux de 62906 pèse 6,9 Mo ; décodés en tableaux
     * PHP, les candidats d'un point dépassaient la limite mémoire web (128 Mo) — #635.
     */
    public function candidatsContenant(string $couche, array $municipalites, float $lon, float $lat): array
    {
        $st = $this->db->prepare(
            'SELECT ST_AsWKB(geom) AS w, proprietes FROM carte_objets
              WHERE couche_id = ? AND municipalite IN (' . self::inList($municipalites) . ')
                AND min_lat <= ? AND max_lat >= ? AND min_lon <= ? AND max_lon >= ?'
        );
        $st->execute(array_merge([$couche], array_values($municipalites), [$lat, $lat, $lon, $lon]));
        return array_map(fn (array $r) => [
            'wkb'        => (string) $r['w'],
            'proprietes' => json_decode((string) $r['proprietes'], true) ?? [],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Points d'une couche dans un rectangle [minLon, minLat, maxLon, maxLat] : [['lon','lat','proprietes']]. */
    public function pointsDans(string $couche, array $municipalites, array $bbox): array
    {
        [$x1, $y1, $x2, $y2] = $bbox;
        // Point : min_lat = max_lat = lat, d'où un intervalle fermé sur min_lat (plage d'index).
        $st = $this->db->prepare(
            'SELECT ST_X(geom) AS lon, ST_Y(geom) AS lat, proprietes FROM carte_objets
              WHERE couche_id = ? AND municipalite IN (' . self::inList($municipalites) . ')
                AND min_lat BETWEEN ? AND ? AND min_lon BETWEEN ? AND ?
                AND ST_GeometryType(geom) = \'POINT\''
        );
        $st->execute(array_merge([$couche], array_values($municipalites), [$y1, $y2, $x1, $x2]));
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn (array $r) => [
            'lon'        => (float) $r['lon'],
            'lat'        => (float) $r['lat'],
            'proprietes' => json_decode((string) $r['proprietes'], true) ?? [],
        ], $rows);
    }

    /** Découpages administratifs ayant au moins un territoire importé (#652). */
    public function limitesDisponibles(): array
    {
        return $this->db->query('SELECT couche_id FROM carte_limites GROUP BY couche_id')->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Polygones d'un découpage dont le rectangle englobant contient le point, sans géométrie :
     * [['id', 'code', 'nom']], les plus petits rectangles d'abord.
     */
    public function limitesCandidates(string $couche, float $lon, float $lat): array
    {
        $st = $this->db->prepare(
            'SELECT id, code, nom FROM carte_limites
              WHERE couche_id = ? AND min_lat <= ? AND max_lat >= ? AND min_lon <= ? AND max_lon >= ?
              ORDER BY (max_lon - min_lon) * (max_lat - min_lat), code, id'
        );
        $st->execute([$couche, $lat, $lat, $lon, $lon]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** WKB d'un polygone de carte_limites (lu un à un : jusqu'à ~10 Mo pour un TNO). */
    public function limiteWkb(int $id): string
    {
        $st = $this->db->prepare('SELECT ST_AsWKB(geom) FROM carte_limites WHERE id = ?');
        $st->execute([$id]);
        return (string) $st->fetchColumn();
    }

    /** Couches de services ayant au moins un établissement importé. */
    public function servicesDisponibles(): array
    {
        return $this->db->query('SELECT DISTINCT couche_id FROM carte_services')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Établissements d'une couche de services dans un rectangle [minLon, minLat, maxLon, maxLat]. */
    public function servicesDans(string $couche, array $bbox): array
    {
        [$x1, $y1, $x2, $y2] = $bbox;
        $st = $this->db->prepare(
            'SELECT cat, langue, nom, adresse, lon, lat FROM carte_services
              WHERE couche_id = ? AND lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?'
        );
        $st->execute([$couche, $y1, $y2, $x1, $x2]);
        return array_map(function (array $r): array {
            $r['lon'] = (float) $r['lon'];
            $r['lat'] = (float) $r['lat'];
            return $r;
        }, $st->fetchAll(PDO::FETCH_ASSOC));
    }

}
