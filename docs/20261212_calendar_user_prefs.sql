-- ============================================================
-- 2026-12-12 — Préférences d'affichage d'un calendrier par usager
-- Directive #755 (from-pomodoro) : drapeau `hidden` par usager,
-- lu par GET /calendars, écrit par PUT|PATCH /calendars/{id}/preferences.
-- Absence de ligne = calendrier visible (hidden = 0).
-- ============================================================

CREATE TABLE IF NOT EXISTS `calendar_user_prefs` (
  `calendar_id` int(11) NOT NULL,
  `user_id`     int(11) NOT NULL,
  `hidden`      tinyint(1) NOT NULL DEFAULT 0,
  `created_at`  timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at`  timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`calendar_id`, `user_id`),
  KEY `idx_calendar_user_prefs_user` (`user_id`),
  CONSTRAINT `fk_calendar_user_prefs_calendar` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_calendar_user_prefs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
