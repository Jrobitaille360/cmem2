-- Directive kestyon #676 : temps restant calculé par le serveur
-- Début de la question courante, mis à NOW() à chaque POST /quiz/sessions/{sid}/next.
-- Sert au calcul de question_remaining_sec (GET /quiz/session/{sid}, GET /quiz/sessions/{sid}/results).

ALTER TABLE `quiz_sessions`
    ADD COLUMN `question_started_at` DATETIME NULL
        COMMENT 'Début de la question courante (NOW() à chaque next)'
        AFTER `started_at`;
