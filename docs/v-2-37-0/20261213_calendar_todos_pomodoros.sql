-- Migration : compteurs Pomodoro sur les tâches (calendar_todos — projets et VTODO)
-- Date : 2026-12-13
-- Référence : directive pomodoro → cmem2_API #774
--
-- estimated_pomodoros : nombre de pomodoros prévus ; NULL = non renseigné
-- completed_pomodoros : nombre de pomodoros faits   ; NULL = non renseigné
-- Toujours en clair, même quand enc_alg est renseigné (comme percent_complete).

ALTER TABLE calendar_todos
    ADD COLUMN estimated_pomodoros SMALLINT UNSIGNED DEFAULT NULL
        COMMENT 'Pomodoros prévus (0-65535). NULL = non renseigné'
        AFTER percent_complete,
    ADD COLUMN completed_pomodoros SMALLINT UNSIGNED DEFAULT NULL
        COMMENT 'Pomodoros faits (0-65535). NULL = non renseigné'
        AFTER estimated_pomodoros;
