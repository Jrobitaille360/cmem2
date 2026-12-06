-- ============================================================
-- carte_ouverte — limites administratives (directive carte_ouverte #652)
-- ============================================================
-- Section « Territoire » de la fiche : municipalité, MRC, région administrative (SDA 1/20 000,
-- MRNF), centre de services scolaire francophone et commission scolaire anglophone (MEQ,
-- version calée sur le SDA). Tout le Québec, hors municipalités importées.
--
-- Une ligne par polygone : les MultiPolygon sont éclatés à l'import (un territoire = plusieurs
-- lignes de même code), ce qui resserre les rectangles englobants. Le test point-dans-polygone
-- se fait en PHP sur le WKB (CarteFicheService::pointDansWkb), comme pour carte_objets.
--
-- Préfiltre par rectangle englobant (index B-tree idx_carte_limites_bbox) : sur MariaDB 10.11
-- (WHC), une recherche R-tree lève de façon intermittente l'erreur 1207 (#635). L'index
-- spatial est tout de même créé (requêtes ad hoc, contrôles).
--
-- Remplie par : php src/carte_ouverte/cli/import_couches.php --limites --dir=<dossier>
-- ============================================================

CREATE TABLE IF NOT EXISTS `carte_limites` (
  `id`        bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `couche_id` varchar(40)  NOT NULL COMMENT 'regions | mrc | municipalites | css_fr | css_en',
  `code`      varchar(20)  NOT NULL COMMENT 'Code officiel (RES_CO_REG, MRS_CO_MRC, MUS_CO_GEO, CD_CS_FRA/ANG/STA)',
  `nom`       varchar(255) NOT NULL,
  `geom`      geometry     NOT NULL COMMENT 'Un polygone, WGS84 (X = longitude)',
  `min_lon`   double       NOT NULL COMMENT 'Rectangle englobant de geom',
  `min_lat`   double       NOT NULL,
  `max_lon`   double       NOT NULL,
  `max_lat`   double       NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_carte_limites_bbox` (`couche_id`, `min_lat`, `max_lat`, `min_lon`, `max_lon`),
  KEY `idx_carte_limites_code` (`couche_id`, `code`),
  SPATIAL KEY `sp_carte_limites_geom` (`geom`),
  CONSTRAINT `fk_carte_limites_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
