-- ============================================================================
-- 2026-12-01 — Résumé quotidien (API-09, task #259) + users.timezone_mode
-- Directive cmem_web #589 (débloque WEB-09, cmem_web #246).
--
-- 1. users.timezone_mode : indicateur lu par les clients ('auto' = le client
--    synchronise le fuseau de l'appareil ; 'fixed' = fuseau saisi, ne pas écraser).
--    Le serveur ne change rien selon le mode. Tous les comptes existants à 'auto'.
-- 2. assistant_daily_summary : préférences du résumé quotidien par courriel
--    (module assistant). Absence de ligne = { enabled: false, send_time: 07:00 }.
--    last_sent_on = date locale (fuseau du compte) du dernier envoi : idempotence,
--    un seul résumé par jour local.
-- ============================================================================

ALTER TABLE `users`
  ADD COLUMN `timezone_mode` enum('auto','fixed') NOT NULL DEFAULT 'auto'
    COMMENT 'auto = synchro fuseau appareil par le client, fixed = fuseau saisi (indicateur client)'
    AFTER `timezone`;

CREATE TABLE IF NOT EXISTS `assistant_daily_summary` (
  `user_id`      int(11) NOT NULL,
  `enabled`      tinyint(1) NOT NULL DEFAULT 0,
  `send_time`    time NOT NULL DEFAULT '07:00:00' COMMENT 'Heure locale (fuseau du compte), à la minute',
  `last_sent_on` date DEFAULT NULL COMMENT 'Date locale du dernier résumé envoyé',
  `created_at`   datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at`   datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  KEY `idx_assistant_daily_summary_enabled` (`enabled`),
  CONSTRAINT `fk_assistant_daily_summary_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
