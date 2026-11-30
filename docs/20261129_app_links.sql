-- ============================================================
-- Migration 2026-11-29 — lien compte ↔ application (directive #557, plan #560-#568)
-- ============================================================
-- Phase P1 (task #562).
--
-- 1. user_app_setup.last_seen_at : dernière connexion de l'usager à l'application.
--    La table sert désormais de table de lien compte ↔ application :
--    created_at = date de liaison, deleted_at NULL = lien actif.
-- 2. items.app_id : application propriétaire de l'item (NULL = non rattaché,
--    jamais supprimé par un délier — ex. fiches catalogue jdb).
--    Valeurs autorisées : constante AuthGroups\Services\AppRegistry.
--
-- Aucune donnée modifiée. Idempotente (MariaDB 10.11 : IF NOT EXISTS).
-- À appliquer avant le déploiement du code de la version qui l'intègre.

ALTER TABLE `user_app_setup`
    ADD COLUMN IF NOT EXISTS `last_seen_at` DATETIME NULL DEFAULT NULL
        COMMENT 'Dernière connexion à l''application (lien compte ↔ application)'
        AFTER `json_data`;

ALTER TABLE `items`
    ADD COLUMN IF NOT EXISTS `app_id` VARCHAR(64) NULL DEFAULT NULL
        COMMENT 'Application propriétaire (AppRegistry) ; NULL = non rattaché'
        AFTER `owner_user_id`,
    ADD INDEX IF NOT EXISTS `idx_items_owner_app` (`owner_user_id`, `app_id`);
