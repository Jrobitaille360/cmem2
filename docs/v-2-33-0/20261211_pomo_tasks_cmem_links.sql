-- Migration 2026-12-11 : liens cmemweb sur les tâches Pomo
-- Directive pomodoro #744 : pomo_tasks.cmem_task_id (+ cmem_project_id, demande utilisateur).
-- Valeurs libres (sans FK) : la tâche/le projet cmem peut être supprimé ensuite, le client gère le 404.
-- Prérequis : aucun (colonnes NULL par défaut, le code actuel les ignore).
-- Retour arrière :
--   ALTER TABLE pomo_tasks DROP COLUMN cmem_task_id, DROP COLUMN cmem_project_id;

ALTER TABLE pomo_tasks
    ADD COLUMN cmem_project_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'projets.id cmemweb (sans FK)' AFTER completed_at,
    ADD COLUMN cmem_task_id    INT UNSIGNED NULL DEFAULT NULL COMMENT 'projets tasks.id cmemweb (sans FK)' AFTER cmem_project_id;
