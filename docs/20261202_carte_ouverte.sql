-- ============================================================================
-- 2026-12-02 — Plugin carte_ouverte (directive carte_ouverte #595, phase 4)
--
-- Croisement en direct d'un point WGS84 avec les couches « terrain » importées
-- par municipalité (src/carte_ouverte/cli/import_couches.php).
--
-- 1. carte_couches             : provenance de chaque couche (exigence CC-BY).
-- 2. carte_municipalites       : emprise de chaque municipalité importée
--                                (limite officielle si fournie, sinon rectangle
--                                englobant des objets importés).
-- 3. carte_couche_municipalite : couverture couche × municipalité (une couche
--                                sans ligne ici est « indisponible » pour cette
--                                municipalité).
-- 4. carte_objets              : géométries (WGS84, SRID 4326 passé par les requêtes ; index spatial) + propriétés
--                                brutes du GeoJSON source.
--
-- Aucune donnée cadastrale, aucune donnée personnelle.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `carte_couches` (
  `id`             varchar(40)  NOT NULL,
  `titre`          varchar(255) NOT NULL,
  `producteur`     varchar(255) DEFAULT NULL,
  `source`         varchar(255) DEFAULT NULL,
  `licence`        varchar(80)  DEFAULT NULL,
  `licence_url`    varchar(500) DEFAULT NULL,
  `millesime`      smallint(6)  DEFAULT NULL,
  `date_donnee`    date         DEFAULT NULL,
  `date_ingestion` date         DEFAULT NULL,
  `lien_officiel`  varchar(500) DEFAULT NULL,
  `ordre`          smallint(6)  NOT NULL DEFAULT 0 COMMENT 'Ordre dans couches.json',
  `updated_at`     datetime     NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_municipalites` (
  `code`          varchar(10) NOT NULL COMMENT 'Code géographique MAMH (ex. 64015)',
  `emprise`       geometry    NOT NULL,
  `emprise_type`  enum('limite','rectangle') NOT NULL DEFAULT 'rectangle'
                  COMMENT 'limite = polygone officiel fourni, rectangle = englobant des objets',
  `imported_at`   datetime    NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`code`),
  SPATIAL KEY `sp_carte_municipalites_emprise` (`emprise`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_couche_municipalite` (
  `couche_id`      varchar(40) NOT NULL,
  `municipalite`   varchar(10) NOT NULL,
  `nb_objets`      int(11)     DEFAULT NULL COMMENT 'NULL = couche non géographique (ex. rôle en PMTiles)',
  `date_ingestion` date        DEFAULT NULL,
  PRIMARY KEY (`couche_id`, `municipalite`),
  KEY `idx_carte_cm_municipalite` (`municipalite`),
  CONSTRAINT `fk_carte_cm_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_carte_cm_municipalite` FOREIGN KEY (`municipalite`) REFERENCES `carte_municipalites` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_objets` (
  `id`           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `couche_id`    varchar(40) NOT NULL,
  `municipalite` varchar(10) NOT NULL,
  `geom`         geometry    NOT NULL,
  `proprietes`   longtext    CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`proprietes`)),
  PRIMARY KEY (`id`),
  KEY `idx_carte_objets_couche_mun` (`couche_id`, `municipalite`),
  SPATIAL KEY `sp_carte_objets_geom` (`geom`),
  CONSTRAINT `fk_carte_objets_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_carte_objets_municipalite` FOREIGN KEY (`municipalite`) REFERENCES `carte_municipalites` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
