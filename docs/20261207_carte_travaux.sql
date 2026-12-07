-- ============================================================
-- carte_ouverte — travaux routiers et projets du PQI (directive carte_ouverte #670, phase 9)
-- ============================================================
-- Données vivantes ingérées par tâche cron (src/carte_ouverte/cli/import_travaux.php) :
--   - carte_chantiers         : chantiers en cours ou à venir, 6 sources (MTMD, Montréal, Québec,
--                               Laval, Saguenay, Trois-Rivières), modèle commun normalisé ;
--   - carte_pqi_projets       : projets du Plan québécois des infrastructures (20 M$ et plus),
--                               sans coordonnées ;
--   - carte_pqi_lieux         : lieux d'un projet (champ « localisation » éclaté, normalisé sans
--                               accents ni casse, alias d'anciens noms résolus) ;
--   - carte_travaux_sources   : état d'ingestion par source (surveillance > 48 h).
--
-- Minimisation : aucun nom d'organisation ou de demandeur n'est stocké (Montréal
-- organizationname / submittercategory, Laval RESPONSABLE, Trois-Rivières DESCRIPTION).
--
-- Géométrie : GeoJSON WGS84 déjà simplifié (~5 m) et arrondi (6 décimales), lu tel quel par
-- GET /carte/travaux et pour le calcul de distance de la fiche (PHP). Préfiltre par rectangle
-- englobant (index B-tree), comme carte_objets / carte_limites (erreur 1207 du R-tree, #635).
-- Dates en UTC.
--
-- Provenance : une ligne carte_couches par source (travaux_mtmd, travaux_montreal,
-- travaux_quebec, travaux_laval, travaux_saguenay, travaux_trois_rivieres, projets_pqi),
-- écrite à chaque ingestion réussie.
-- ============================================================

CREATE TABLE IF NOT EXISTS `carte_chantiers` (
  `id`           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `source`       varchar(30)  NOT NULL COMMENT 'mtmd | montreal | quebec | laval | saguenay | trois_rivieres',
  `source_id`    varchar(100) NOT NULL COMMENT 'Identifiant du producteur (Laval : empreinte stable)',
  `nature`       varchar(500) DEFAULT NULL,
  `entrave`      varchar(255) DEFAULT NULL,
  `localisation` varchar(500) DEFAULT NULL,
  `debut`        datetime     DEFAULT NULL COMMENT 'UTC',
  `fin`          datetime     DEFAULT NULL COMMENT 'UTC, NULL = indéterminée',
  `maj`          datetime     DEFAULT NULL COMMENT 'Date de la donnée du producteur, UTC',
  `geometrie`    longtext     CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'GeoJSON WGS84 simplifié' CHECK (json_valid(`geometrie`)),
  `min_lon`      double       NOT NULL COMMENT 'Rectangle englobant de geometrie',
  `min_lat`      double       NOT NULL,
  `max_lon`      double       NOT NULL,
  `max_lat`      double       NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_carte_chantiers_source` (`source`, `source_id`),
  KEY `idx_carte_chantiers_bbox` (`min_lat`, `max_lat`, `min_lon`, `max_lon`),
  KEY `idx_carte_chantiers_fin` (`fin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_pqi_projets` (
  `no`              varchar(20)   NOT NULL COMMENT 'no_projet du tableau de bord',
  `nom`             varchar(500)  NOT NULL,
  `etat`            varchar(50)   NOT NULL COMMENT 'En réalisation | En planification | À l''étude (En service exclu)',
  `secteur`         varchar(255)  DEFAULT NULL,
  `nature`          varchar(255)  DEFAULT NULL,
  `cout_total_m`    decimal(10,2) DEFAULT NULL COMMENT 'M$',
  `mise_en_service` varchar(50)   DEFAULT NULL COMMENT 'Texte du producteur, ex. « Septembre 2031 »',
  `organisme`       varchar(255)  DEFAULT NULL,
  `localisation`    varchar(255)  DEFAULT NULL COMMENT 'Texte du producteur',
  PRIMARY KEY (`no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_pqi_lieux` (
  `no`   varchar(20)  NOT NULL,
  `lieu` varchar(255) NOT NULL COMMENT 'Nom de municipalité normalisé (sans accents, minuscules), alias résolus',
  PRIMARY KEY (`no`, `lieu`),
  KEY `idx_carte_pqi_lieux_lieu` (`lieu`),
  CONSTRAINT `fk_carte_pqi_lieux_projet` FOREIGN KEY (`no`) REFERENCES `carte_pqi_projets` (`no`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_travaux_sources` (
  `source`             varchar(30)  NOT NULL COMMENT 'Identifiant de source (mtmd … pqi)',
  `derniere_reussite`  datetime     DEFAULT NULL COMMENT 'Dernière ingestion réussie, UTC',
  `derniere_tentative` datetime     DEFAULT NULL COMMENT 'UTC',
  `derniere_erreur`    varchar(500) DEFAULT NULL COMMENT 'NULL après une réussite',
  `date_donnee`        date         DEFAULT NULL COMMENT 'Date de la donnée (dernière réussite, PQI : date du tableau de bord)',
  `nb`                 int(11)      DEFAULT NULL COMMENT 'Éléments gardés à la dernière réussite',
  PRIMARY KEY (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
