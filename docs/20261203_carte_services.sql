-- ============================================================================
-- 2026-12-03 — carte_ouverte phase 5 : services à proximité (directive carte_ouverte #613)
--
-- Établissements ponctuels pour tout le Québec, sans lien avec les municipalités
-- importées : écoles (MEQ), santé (MSSS : urgence, clsc), épiceries (OSM, ODbL).
-- Importés par src/carte_ouverte/cli/import_couches.php --services (remplacement
-- complet par couche). Provenance dans carte_couches (mêmes champs que les autres
-- couches).
--
-- Recherche : rectangle englobant (couche_id, lat) puis haversine en PHP
-- (environ 5 600 points au total) ; pas d'index spatial.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `carte_services` (
  `id`        bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `couche_id` varchar(40)  NOT NULL COMMENT 'ecoles | sante | epiceries',
  `ext_id`    varchar(64)  DEFAULT NULL COMMENT 'Identifiant source (MEQ, MSSS, OSM)',
  `cat`       varchar(20)  NOT NULL COMMENT 'primaire, secondaire, urgence, clsc, epicerie',
  `langue`    char(2)      DEFAULT NULL COMMENT 'fr | en (écoles seulement)',
  `nom`       varchar(255) NOT NULL,
  `adresse`   varchar(500) DEFAULT NULL,
  `lon`       double       NOT NULL,
  `lat`       double       NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_carte_services_couche_lat` (`couche_id`, `lat`),
  CONSTRAINT `fk_carte_services_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
