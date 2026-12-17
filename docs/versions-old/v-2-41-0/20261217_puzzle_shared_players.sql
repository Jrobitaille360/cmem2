-- 20261217 — Parties partagées puzzle sans compte, par lien, jusqu'à 6 joueurs (task #896),
--            réglages de partie et positions précises (directive puzzle #898)
--
-- À appliquer AVANT le déploiement du code. Compatible avec le code 2.40.0 : il n'utilise ni la
-- nouvelle table ni les nouvelles colonnes, et creator_id / partner_id restent remplis pour les
-- parties créées par pseudonyme.
-- Rejouable : IF NOT EXISTS partout, et la reprise ignore les parties déjà converties.

-- 1. Partie : lien d'invitation, créateur et partenaire facultatifs -----------------------------
ALTER TABLE `puzzle_shared`
    MODIFY `creator_id` INT(11) NULL COMMENT 'FK users.id — NULL pour une partie par lien',
    MODIFY `partner_id` INT(11) NULL COMMENT 'FK users.id — NULL pour une partie par lien',
    ADD COLUMN IF NOT EXISTS `max_players`     TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER `partner_id`,
    ADD COLUMN IF NOT EXISTS `join_code_hash`  CHAR(64) NULL COMMENT 'SHA-256 du code d''invitation' AFTER `max_players`,
    ADD COLUMN IF NOT EXISTS `join_expires_at` DATETIME NULL AFTER `join_code_hash`,
    ADD COLUMN IF NOT EXISTS `grid_rows`        SMALLINT UNSIGNED NULL COMMENT 'NULL pour une partie par pseudonyme' AFTER `piece_count`,
    ADD COLUMN IF NOT EXISTS `grid_cols`        SMALLINT UNSIGNED NULL AFTER `grid_rows`,
    ADD COLUMN IF NOT EXISTS `piece_type`       ENUM('jigsaw','square') NOT NULL DEFAULT 'jigsaw' AFTER `grid_cols`,
    ADD COLUMN IF NOT EXISTS `rotation_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `piece_type`,
    ADD UNIQUE KEY IF NOT EXISTS `uq_shared_join_code` (`join_code_hash`);

-- 2. Joueurs : une ligne par place, tenue par un appareil et / ou un compte ---------------------
CREATE TABLE IF NOT EXISTS `puzzle_shared_players` (
    `id`           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `shared_id`    INT UNSIGNED     NOT NULL,
    `seat`         TINYINT UNSIGNED NOT NULL COMMENT '1 à max_players',
    `is_creator`   TINYINT(1)       NOT NULL DEFAULT 0,
    `device_type`  ENUM('android','web') NULL COMMENT 'Table de device_id ; NULL = compte seul',
    `device_id`    BIGINT UNSIGNED  NULL COMMENT 'android_devices.id ou web_devices.id, sans FK',
    `user_id`      INT(11)          NULL COMMENT 'FK users.id',
    `display_name` VARCHAR(30)      NULL COMMENT 'NULL = pseudonyme du compte',
    `last_seen_at` DATETIME         NULL,
    `joined_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_player_seat`   (`shared_id`, `seat`),
    UNIQUE KEY `uq_player_device` (`shared_id`, `device_type`, `device_id`),
    UNIQUE KEY `uq_player_user`   (`shared_id`, `user_id`),
    KEY `idx_player_device` (`device_type`, `device_id`),
    KEY `idx_player_user`   (`user_id`),
    CONSTRAINT `fk_player_shared`
        FOREIGN KEY (`shared_id`) REFERENCES `puzzle_shared` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_player_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Pièces et événements : auteur = joueur -----------------------------------------------------
--    x et y : FLOAT ne rendait qu'environ 6 chiffres significatifs.
--    held_by_id / by_id (users.id) sont conservés une version, pour permettre un retour arrière.
ALTER TABLE `puzzle_shared_pieces`
    MODIFY `x` DOUBLE NULL DEFAULT NULL,
    MODIFY `y` DOUBLE NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `held_by_player_id` INT UNSIGNED NULL AFTER `held_by_id`,
    ADD COLUMN IF NOT EXISTS `by_player_id`      INT UNSIGNED NULL AFTER `by_id`,
    ADD CONSTRAINT `fk_pieces_held_player` FOREIGN KEY IF NOT EXISTS (`held_by_player_id`)
        REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `fk_pieces_by_player` FOREIGN KEY IF NOT EXISTS (`by_player_id`)
        REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL;

ALTER TABLE `puzzle_shared_events`
    MODIFY `x` DOUBLE NULL DEFAULT NULL,
    MODIFY `y` DOUBLE NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `held_by_player_id` INT UNSIGNED NULL AFTER `held_by_id`,
    ADD COLUMN IF NOT EXISTS `by_player_id`      INT UNSIGNED NULL AFTER `by_id`,
    ADD CONSTRAINT `fk_events_held_player` FOREIGN KEY IF NOT EXISTS (`held_by_player_id`)
        REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `fk_events_by_player` FOREIGN KEY IF NOT EXISTS (`by_player_id`)
        REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL;

-- 4. Reprise des parties existantes : créateur en place 1, partenaire en place 2 ----------------
--    (une partie dont les deux côtés sont le même compte n'a qu'une place)
INSERT IGNORE INTO `puzzle_shared_players` (`shared_id`, `seat`, `is_creator`, `user_id`, `joined_at`)
SELECT `id`, 1, 1, `creator_id`, `created_at` FROM `puzzle_shared` WHERE `creator_id` IS NOT NULL;

INSERT IGNORE INTO `puzzle_shared_players` (`shared_id`, `seat`, `is_creator`, `user_id`, `joined_at`)
SELECT `id`, 2, 0, `partner_id`, `created_at` FROM `puzzle_shared`
 WHERE `partner_id` IS NOT NULL AND `partner_id` <> `creator_id`;

UPDATE `puzzle_shared_pieces` p
  LEFT JOIN `puzzle_shared_players` h ON h.shared_id = p.shared_id AND h.user_id = p.held_by_id
  LEFT JOIN `puzzle_shared_players` b ON b.shared_id = p.shared_id AND b.user_id = p.by_id
   SET p.held_by_player_id = h.id, p.by_player_id = b.id
 WHERE (p.held_by_id IS NOT NULL AND p.held_by_player_id IS NULL)
    OR (p.by_id IS NOT NULL AND p.by_player_id IS NULL);

UPDATE `puzzle_shared_events` e
  LEFT JOIN `puzzle_shared_players` h ON h.shared_id = e.shared_id AND h.user_id = e.held_by_id
  LEFT JOIN `puzzle_shared_players` b ON b.shared_id = e.shared_id AND b.user_id = e.by_id
   SET e.held_by_player_id = h.id, e.by_player_id = b.id
 WHERE (e.held_by_id IS NOT NULL AND e.held_by_player_id IS NULL)
    OR (e.by_id IS NOT NULL AND e.by_player_id IS NULL);

-- Contrôle : 0 attendu (partie active sans joueur)
-- SELECT COUNT(*) FROM puzzle_shared s LEFT JOIN puzzle_shared_players p ON p.shared_id = s.id
--  WHERE s.status = 'active' AND p.id IS NULL;
