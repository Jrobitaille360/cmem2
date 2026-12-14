-- Migration : temps prévu / réel en minutes sur les tâches (calendar_todos — projets et VTODO)
-- Date : 2026-12-14
-- Référence : directive pomodoro → cmem2_API #810 (pomodoro #808)
--
-- estimated_minutes : temps prévu en minutes ; NULL = non renseigné
-- actual_minutes    : temps réel en minutes, tenu par le client ; NULL = non renseigné
-- Toujours en clair, même quand enc_alg est renseigné (comme percent_complete).
-- estimated_pomodoros / completed_pomodoros sont dépréciés (conservés pour l'instant).

ALTER TABLE calendar_todos
    ADD COLUMN estimated_minutes MEDIUMINT UNSIGNED DEFAULT NULL
        COMMENT 'Temps prévu en minutes (0-16777215). NULL = non renseigné'
        AFTER completed_pomodoros,
    ADD COLUMN actual_minutes MEDIUMINT UNSIGNED DEFAULT NULL
        COMMENT 'Temps réel en minutes (0-16777215). NULL = non renseigné'
        AFTER estimated_minutes;
