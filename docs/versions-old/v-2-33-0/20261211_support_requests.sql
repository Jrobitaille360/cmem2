-- Migration 2026-12-11 : support générique pour toutes les applications JdB
-- Directive pomodoro #743 : POST /support (JWT, app_id), table commune support_requests.
-- Reprise des demandes existantes de pomo_support_requests (mêmes id et reference_id,
-- app_id = 'pomodoro', kind = 'support') : la numérotation SUP-AAAA-NNNNNN continue.
-- pomo_support_requests n'est plus écrite (POST /pomo/support devient un alias) ; elle sera
-- supprimée avec l'alias, une fois Pomodoro basculé sur /support.
-- Prérequis : à appliquer AVANT le déploiement du code (le code écrit dans support_requests).
-- Si des demandes Pomodoro arrivent entre la migration et le déploiement, rejouer l'INSERT IGNORE.
-- Retour arrière : DROP TABLE support_requests; (pomo_support_requests est intacte).

CREATE TABLE IF NOT EXISTS `support_requests` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `reference_id` VARCHAR(20)  NULL COMMENT 'SUP-AAAA-NNNNNN, posé après insertion',
    `app_id`       VARCHAR(32)  NOT NULL COMMENT 'Application cliente (AppRegistry)',
    `kind`         ENUM('support','amelioration','bug') NOT NULL DEFAULT 'support',
    `user_id`      INT(11)      NOT NULL,
    `email`        VARCHAR(254) NOT NULL,
    `message`      TEXT         NOT NULL,
    `infos`        LONGTEXT     NULL COMMENT 'Contexte technique JSON (plateforme, version, langue…)',
    `created_at`   DATETIME     NOT NULL,
    UNIQUE KEY `uq_support_ref` (`reference_id`),
    KEY `idx_support_user` (`user_id`, `created_at`),
    KEY `idx_support_app` (`app_id`, `created_at`),
    CONSTRAINT `fk_support_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `support_requests` (id, reference_id, app_id, kind, user_id, email, message, infos, created_at)
SELECT id, reference_id, 'pomodoro', 'support', user_id, email, message, infos, created_at
FROM `pomo_support_requests`;
