-- Migration 2026-12-12 : lien vers un calendrier cmemweb ordinaire sur les tâches Pomo
-- Directive pomodoro #749 : pomo_tasks.cmem_calendar_id (VTODO hors projet, calendar_todos.project_id NULL).
-- Valeur libre (sans FK) : le calendrier peut être supprimé ensuite, le client gère le 404.
-- Prérequis : docs/20261211_pomo_tasks_cmem_links.sql (colonne cmem_task_id).
-- Retour arrière :
--   ALTER TABLE pomo_tasks DROP COLUMN cmem_calendar_id;

ALTER TABLE pomo_tasks
    ADD COLUMN cmem_calendar_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'calendars.id cmemweb (sans FK)' AFTER cmem_task_id;
