-- Migration : lien session Pomo → tâche cmemweb (pomo_sessions.cmem_task_key)
-- Date : 2026-12-13
-- Référence : directive pomodoro → cmem2_API #778
--
-- cmem_task_key : « project:<id> » (tâche de projet) ou « todo:<id> » (VTODO).
-- NULL = session non liée. Non vérifiée contre calendar_todos (ordre de synchro libre).
-- task_id (UUID de pomo_tasks) reste inchangé pour les anciennes sessions.

ALTER TABLE pomo_sessions
    ADD COLUMN cmem_task_key VARCHAR(32) NULL DEFAULT NULL
        COMMENT 'Tâche cmemweb liée : project:<id> ou todo:<id>. NULL = non liée'
        AFTER task_id;
