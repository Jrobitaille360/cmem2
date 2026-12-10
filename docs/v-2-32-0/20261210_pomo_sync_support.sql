-- Directive pomodoro #690 : plugin Pomo — support (Ph1B) et synchronisation (Ph2)
-- Client : PWA Pomodoro (app_id = pomodoro), « local d'abord » : ids UUID v4 générés
-- côté client, suppressions en tombstones (deleted_at) pour le delta GET ?since=.
-- Toutes les dates sont stockées en UTC (UTC_TIMESTAMP()).

CREATE TABLE IF NOT EXISTS `pomo_support_requests` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `reference_id` VARCHAR(20)  NULL COMMENT 'SUP-AAAA-NNNNNN, posé après insertion',
    `user_id`      INT(11)      NOT NULL,
    `email`        VARCHAR(254) NOT NULL,
    `message`      TEXT         NOT NULL,
    `infos`        LONGTEXT     NULL COMMENT 'Contexte technique JSON (plateforme, version, fuseau…)',
    `created_at`   DATETIME     NOT NULL,
    UNIQUE KEY `uq_pomo_support_ref` (`reference_id`),
    KEY `idx_pomo_support_user` (`user_id`, `created_at`),
    CONSTRAINT `fk_pomo_support_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pomo_sessions` (
    `id`               CHAR(36)    NOT NULL COMMENT 'UUID v4 généré par le client',
    `user_id`          INT(11)     NOT NULL,
    `task_id`          CHAR(36)    NULL COMMENT 'UUID de pomo_tasks.id (sans FK : ordre de synchro libre)',
    `planned_duration` INT         NOT NULL DEFAULT 0 COMMENT 'secondes',
    `actual_duration`  INT         NOT NULL DEFAULT 0 COMMENT 'secondes',
    `completed`        TINYINT(1)  NOT NULL DEFAULT 0,
    `interruptions`    INT         NOT NULL DEFAULT 0,
    `started_at`       DATETIME    NOT NULL,
    `ended_at`         DATETIME    NULL,
    `status`           VARCHAR(32) NOT NULL DEFAULT '',
    `updated_at`       DATETIME    NOT NULL,
    `deleted_at`       DATETIME    NULL COMMENT 'Tombstone (DELETE)',
    PRIMARY KEY (`id`),
    KEY `idx_pomo_sessions_delta` (`user_id`, `updated_at`),
    CONSTRAINT `fk_pomo_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pomo_tasks` (
    `id`                  CHAR(36)     NOT NULL COMMENT 'UUID v4 généré par le client',
    `user_id`             INT(11)      NOT NULL,
    `title`               VARCHAR(255) NOT NULL,
    `description`         TEXT         NULL,
    `priority`            TINYINT      NOT NULL DEFAULT 2 COMMENT '1-3',
    `estimated_pomodoros` INT          NOT NULL DEFAULT 1,
    `completed_pomodoros` INT          NOT NULL DEFAULT 0,
    `status`              ENUM('todo','in_progress','done') NOT NULL DEFAULT 'todo',
    `order_index`         INT          NOT NULL DEFAULT 0,
    `created_at`          DATETIME     NOT NULL COMMENT 'Date de création côté client',
    `completed_at`        DATETIME     NULL,
    `updated_at`          DATETIME     NOT NULL,
    `deleted_at`          DATETIME     NULL COMMENT 'Tombstone (DELETE)',
    PRIMARY KEY (`id`),
    KEY `idx_pomo_tasks_delta` (`user_id`, `updated_at`),
    CONSTRAINT `fk_pomo_tasks_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pomo_settings` (
    `user_id`    INT(11)  NOT NULL,
    `settings`   LONGTEXT NOT NULL COMMENT 'Document JSON opaque pour le serveur',
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `fk_pomo_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
