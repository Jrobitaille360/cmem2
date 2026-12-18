-- ============================================================
-- 20261218_game_masters.sql — profil et secteur des Maîtres de Jeu Traque
-- Directive traque #915, second lot : /traque/gm/me, /traque/gm/sector,
-- /traque/admin/gm/list, /traque/admin/gm/{user_id}/status
--
-- Le rôle `gm` reste porté par traque_roles (accord, révocation, journal).
-- Cette table ne contient que le profil. Pas de ligne = MJ actif sans secteur :
-- aucune reprise de données pour les MJ existants.
--
-- Additive et rejouable. Retour arrière : DROP TABLE `game_masters`;
-- ============================================================

CREATE TABLE IF NOT EXISTS `game_masters` (
  `user_id`        INT(11) NOT NULL,
  `status`         ENUM('active','suspended') NOT NULL DEFAULT 'active'
                   COMMENT 'suspended = garde le rôle gm mais ne peut plus agir',
  `sector_name`    VARCHAR(100) NULL,
  `sector_lore`    TEXT NULL,
  `sector_polygon` LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL
                   COMMENT 'GeoJSON Polygon, [lng, lat]'
                   CHECK (`sector_polygon` IS NULL OR json_valid(`sector_polygon`)),
  `sector_biome`   ENUM('forest','peak','water','cemetery','worship','industrial','urban') NULL
                   COMMENT 'mêmes valeurs que monsters.biome',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  KEY `idx_game_masters_status` (`status`),
  CONSTRAINT `fk_game_masters_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
