-- ============================================================
-- COLLECTIVE MEMORIES â€” Structure de la base de donnÃ©es
-- Version : 2.42.0 - 2026-12-18 (schema identique a 2.41.1) (base historique 2.7.0)
-- ============================================================
-- Ce fichier contient UNIQUEMENT la structure (DDL).
-- Les donnÃ©es de dÃ©marrage sensibles (utilisateurs) sont dans
-- docs/seed_users.sql (ignorÃ© par git).
-- Migrations intégrées :
--   20260523_v270_migration.sql     (android_devices, web_devices, app_user_settings,
--                                    playstore_subscriptions, stripe_subscriptions,
--                                    refonte puzzle_shared + pieces + events)
--   20260524_playstore_subscriptions_device_uuid.sql
--   20260529_backup_json_devices.sql
--   v2.8.0 a v2.10.0 : voir sections « Migrations v2.x.x » en fin de fichier
--   v2.11.0 : 20260724_interactions.sql, 20260724_interactions_crm.sql,
--             20260724_links_ged.sql, 20260724_opportunite.sql,
--             20260726_contacts_relance.sql, 20260726_users_timezone.sql,
--             20260726_web_push.sql
--   v2.12.0 : 20260727_tenant_modules.sql            → table `tenant_modules`
--             20260728_password_resets_attempts.sql  → intégrée dans `password_resets`
--             20260729_email_verifications_attempts.sql → intégrée dans `email_verifications`
--             20260802_suppression_compte_purge.sql  → table `billing_archive`
--   v2.14.0 : 20260803_journaux_e2e.sql         → intégrée dans `calendar_journals`
--             20260803_user_e2e_keys.sql        → table `user_e2e_keys`
--             20260804_e2e_taches_contacts.sql  → intégrée dans `calendar_todos` et `contacts`
--   (v2.13.0 n'a apporté aucune migration de schéma)
--   v2.17.3 : 20260828_push_show_entity_detail.sql → notification_prefs.show_entity_detail
--   v2.17.5 : 20260901_stripe_subscriptions_is_premium.sql → stripe_subscriptions.is_premium
--   (v2.17.6 n'a apporté aucune migration de schéma)
--   v2.18.0 : 20261108_ai_budget.sql → table `ai_usage` + users.ai_budget_usd_monthly
--   v2.19.0 : 20261109_access_approval.sql → users.access_status + table `access_invitations`
--             20261109_user_module_grants.sql → table `user_module_grants`
--   (v2.19.1 n'a apporté aucune migration de schéma)
--   v2.20.0 : 20261109_resource_caps.sql → tables `user_resource_caps` et `group_resource_caps`
--   v2.21.0 : 20261111_drop_payment_tables.sql → suppression stripe_subscriptions,
--             stripe_processed_events, playstore_subscriptions, subscriptions
--             20261111_drop_legacy_plans.sql → suppression plans, plan_invitations,
--             users.plan_id / plan_expires_at / plan_auto_renew
--   v2.22.0 : 20261112_notifications_unifiees.sql → tables `notification_defaults` et
--             `reminder_log`, push_subscriptions.kinds / quiet_from / quiet_to, colonnes
--             `notifications` de calendar_todos, contacts, opportunite
--   v2.23.0 : 20261114_module_assistant.sql → clé `assistant` dans les ENUM module_key
--             (tenant_modules, user_module_grants), ai_usage.feature, tables
--             `assistant_consents`, `assistant_conversations`, `assistant_messages`,
--             `assistant_actions` (section « Migrations v2.23.0 » en fin de fichier)
--   v2.24.0 : 20261114_user_smtp_settings.sql → table `user_smtp_settings`
--             (section « Migrations v2.24.0 » en fin de fichier)
--   v2.25.0 : 20261118_jesaisquand.sql → tables `jsq_paquets`, `jsq_cartes`,
--             `jsq_cartes_journal`, `jsq_parties`, `jsq_joueurs`, `jsq_coups`
--             (section « Migrations v2.25.0 » en fin de fichier)
--   v2.26.0 : 20261120_remove_deprecated_reminders.sql → suppression notification_prefs,
--             push_notification_log, email_notification_queue, calendar_todos.remind_minutes_before,
--             users.notification_email (intégré dans les définitions ci-dessus)
--   v2.26.1 : aucune migration de schéma (version de correctifs)
--   v2.27.0 : 20261128_login_risk_indexes.sql -> index `idx_risk_email`, `idx_risk_global` de `login_attempts`
--             20261129_app_links.sql -> user_app_setup.last_seen_at (lien compte - application),
--             items.app_id + index `idx_items_owner_app` (integres dans les definitions ci-dessous)
--   v2.28.0 : aucune migration (schema identique a 2.27.0)
--   v2.29.0 : aucune migration (schema identique a 2.28.0)
--   v2.30.0 : 20261201_daily_summary_timezone_mode.sql -> users.timezone_mode (integre dans
--             la definition ci-dessous) + table `assistant_daily_summary`
--             20261202_app_words.sql -> table `app_words`
--             20261202_carte_ouverte.sql -> tables `carte_couches`, `carte_municipalites`,
--             `carte_couche_municipalite`, `carte_objets`
--             20261203_carte_services.sql -> table `carte_services`
--             20261204_carte_sources_liees.sql -> carte_couches.sources_liees (integre)
--             (section « Migrations v2.30.0 » en fin de fichier)
--   v2.31.0 : 20261204_carte_objets_bbox.sql -> carte_objets.min_lon/min_lat/max_lon/max_lat,
--             index `idx_carte_objets_bbox` (remplace `idx_carte_objets_couche_mun`, integre)
--             20261206_carte_limites.sql -> table `carte_limites`
--             20261207_carte_travaux.sql -> tables `carte_chantiers`, `carte_pqi_projets`,
--             `carte_pqi_lieux`, `carte_travaux_sources`
--             (section « Migrations v2.31.0 » en fin de fichier)
--   v2.32.0 : 20261208_quiz_question_started_at.sql -> quiz_sessions.question_started_at (integre)
--             20261210_pomo_sync_support.sql -> tables `pomo_support_requests`, `pomo_sessions`,
--             `pomo_tasks`, `pomo_settings` (section « Migrations v2.32.0 » en fin de fichier)
--   v2.33.0 : 20261211_drop_pomo_engagements.sql -> table `pomo_engagements` retirée
--             20261211_pomo_tasks_cmem_links.sql -> pomo_tasks.cmem_project_id, cmem_task_id (integre)
--             20261212_pomo_tasks_cmem_calendar.sql -> pomo_tasks.cmem_calendar_id (integre)
--             20261211_support_requests.sql -> table `support_requests`
--             (section « Migrations v2.33.0 » en fin de fichier)
--   v2.34.0 : 20261212_module_mcp.sql -> clé `mcp` dans les ENUM module_key (integre)
--             20261212_mcp_oauth.sql -> tables `oauth_clients`, `oauth_auth_codes`,
--             `oauth_tokens`, `mcp_audit`
--             20261212_calendar_user_prefs.sql -> table `calendar_user_prefs`
--             (section « Migrations v2.34.0 » en fin de fichier)
--   v2.35.0 : aucune migration (schema identique a v2.34.0)
--   v2.36.0 : 20261212_drop_pomo_support_requests.sql -> table `pomo_support_requests` retiree
--   v2.37.0 : 20261213_calendar_todos_pomodoros.sql -> calendar_todos.estimated_pomodoros,
--             completed_pomodoros (integre dans la definition ci-dessous)
--   v2.38.0 : 20261213_pomo_sessions_cmem_task_key.sql -> pomo_sessions.cmem_task_key
--             (integre dans la definition ci-dessous)
--   v2.39.0 : 20261214_calendar_todos_minutes.sql -> calendar_todos.estimated_minutes,
--             actual_minutes (integre dans la definition ci-dessous)
--   (v2.40.0 n'a apporté aucune migration de schéma)
--   v2.41.0 : 20261217_puzzle_shared_players.sql -> table puzzle_shared_players, colonnes de puzzle_shared,
--             puzzle_shared_pieces et puzzle_shared_events
--             20261217_puzzle_translations_de_pt.sql -> langues de et pt
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- ============================================================
-- VUES â€” Doublures de structure (requises avant les vraies vues)
-- ============================================================

DROP VIEW IF EXISTS `active_user_sessions`;
CREATE TABLE `active_user_sessions` (
`id` int(11)
,`user_id` int(11)
,`login_at` timestamp
,`last_activity_at` timestamp
,`logout_at` timestamp
,`expires_at` timestamp
,`ip_address` varchar(45)
,`user_agent` text
,`is_active` tinyint(1)
,`session_data` longtext
,`email` varchar(255)
,`username` varchar(255)
,`role` enum('ADMINISTRATEUR','UTILISATEUR')
,`minutes_since_activity` bigint(21)
,`session_duration_minutes` bigint(21)
);

DROP VIEW IF EXISTS `user_sessions_stats`;
CREATE TABLE `user_sessions_stats` (
`total_active_sessions` bigint(21)
,`unique_users_online` bigint(21)
,`avg_session_duration_minutes` decimal(24,4)
,`active_last_5min` bigint(21)
,`active_last_30min` bigint(21)
,`sessions_today` bigint(21)
);

DROP VIEW IF EXISTS `v_admin_dashboard`;
CREATE TABLE `v_admin_dashboard` (
`total_users` bigint(21)
,`active_users_7d` bigint(21)
,`total_groups` bigint(21)
,`total_tags` bigint(21)
,`total_files` bigint(21)
,`total_storage_mb` decimal(35,2)
,`pending_invitations` bigint(21)
);

-- ============================================================
-- TABLES
-- ============================================================

-- ------------------------------------------------------------
-- caldav_locks
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `caldav_locks`;
CREATE TABLE `caldav_locks` (
  `id` int(11) NOT NULL,
  `resource_path` varchar(500) NOT NULL,
  `lock_token` varchar(255) NOT NULL,
  `lock_scope` enum('exclusive','shared') DEFAULT 'exclusive',
  `lock_type` enum('write') DEFAULT 'write',
  `lock_owner` varchar(500) DEFAULT NULL,
  `depth` enum('0','infinity') DEFAULT '0',
  `timeout` int(11) DEFAULT 3600,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  `calendar_id` int(11) DEFAULT NULL,
  `event_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- caldav_sync_log
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `caldav_sync_log`;
CREATE TABLE `caldav_sync_log` (
  `id` int(11) NOT NULL,
  `calendar_id` int(11) NOT NULL,
  `event_id` int(11) DEFAULT NULL,
  `change_type` enum('created','updated','deleted') NOT NULL,
  `sync_token` varchar(64) NOT NULL,
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `user_id` int(11) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- calendars
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `calendars`;
CREATE TABLE `calendars` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `timezone` varchar(50) DEFAULT 'America/Montreal',
  `color` varchar(7) DEFAULT '#3174ad',
  `visibility` enum('public','private') DEFAULT 'private',
  `max_members` int(11) DEFAULT 100,
  `share_token` varchar(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  `ctag` varchar(64) DEFAULT NULL COMMENT 'Collection Tag pour CalDAV',
  `sync_token` varchar(64) DEFAULT NULL COMMENT 'Token de synchronisation CalDAV'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- calendar_events
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `calendar_events`;
CREATE TABLE `calendar_events` (
  `id` int(11) NOT NULL,
  `calendar_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `all_day` tinyint(1) DEFAULT 0,
  `location` varchar(255) DEFAULT NULL,
  `attendees` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`attendees`)),
  `recurrence_rule` varchar(255) DEFAULT NULL,
  `status` enum('confirmed','tentative','cancelled') DEFAULT 'confirmed',
  `timezone` varchar(100) DEFAULT 'America/Montreal',
  `meeting_link` text DEFAULT NULL,
  `notifications` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`notifications`)),
  `color` varchar(7) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  `etag` varchar(64) DEFAULT NULL COMMENT 'Entity Tag pour CalDAV',
  `uid` varchar(255) DEFAULT NULL COMMENT 'UID unique iCalendar',
  `sequence` int(11) DEFAULT 0 COMMENT 'NumÃ©ro de sÃ©quence CalDAV',
  `last_modified` timestamp NULL DEFAULT NULL COMMENT 'DerniÃ¨re modification CalDAV'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- calendar_shares
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `calendar_shares`;
CREATE TABLE `calendar_shares` (
  `id` int(11) NOT NULL,
  `calendar_id` int(11) NOT NULL,
  `shared_with_user_id` int(11) DEFAULT NULL,
  `shared_with_email` varchar(255) DEFAULT NULL,
  `shared_with_group_id` int(11) DEFAULT NULL,
  `permission` enum('read','write') DEFAULT 'read',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- calendar_tags
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `calendar_tags`;
CREATE TABLE `calendar_tags` (
  `id` int(11) NOT NULL,
  `calendar_id` int(11) NOT NULL,
  `name` varchar(191) NOT NULL,
  `color` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  UNIQUE KEY `uniq_calendar_tag_name` (`calendar_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- email_verifications
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `email_verifications`;
CREATE TABLE `email_verifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 5,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- ------------------------------------------------------------
-- event_occurrences
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `event_occurrences`;
CREATE TABLE `event_occurrences` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `calendar_id` int(11) NOT NULL,
  `occurrence_date` date NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `recurrence_index` int(11) NOT NULL DEFAULT 0,
  `is_modified` tinyint(1) DEFAULT 0,
  `is_cancelled` tinyint(1) DEFAULT 0,
  `modified_title` varchar(255) DEFAULT NULL,
  `modified_description` text DEFAULT NULL,
  `modified_location` varchar(255) DEFAULT NULL,
  `modified_start_datetime` datetime DEFAULT NULL,
  `modified_end_datetime` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- files
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `files`;
CREATE TABLE `files` (
  `id` int(11) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `upload_ip` varchar(45) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_size` int(11) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `media_type` enum('text','audio','video','image','gpx','summary','event','todo','document','executable') DEFAULT NULL,
  `uploaded_by` int(11) NOT NULL,
  `accessibility` enum('public','private','grand-public') NOT NULL DEFAULT 'private',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `download_count` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- file_tag_relations
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `file_tag_relations`;
CREATE TABLE `file_tag_relations` (
  `file_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- groups
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `groups`;
CREATE TABLE `groups` (
  `id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `owner_id` int(11) DEFAULT NULL,
  `max_members` int(11) DEFAULT NULL,
  `visibility` enum('private','shared','public') DEFAULT 'private',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS `add_group_creator_as_admin`;
DELIMITER $$
CREATE TRIGGER `add_group_creator_as_admin` AFTER INSERT ON `groups` FOR EACH ROW BEGIN
    INSERT INTO group_members (group_id, user_id, invited_by, role, joined_at)
    VALUES (NEW.id, NEW.owner_id, NEW.owner_id, 'admin', NOW());
END
$$
DELIMITER ;

-- ------------------------------------------------------------
-- group_invitations
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `group_invitations`;
CREATE TABLE `group_invitations` (
  `id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `invited_email` varchar(255) NOT NULL,
  `invited_role` enum('admin','moderator','member') NOT NULL DEFAULT 'member',
  `invited_by` int(11) NOT NULL,
  `invitation_token` varchar(100) NOT NULL,
  `status` enum('pending','accepted','declined','expired') NOT NULL DEFAULT 'pending',
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `responded_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- group_members
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `group_members`;
CREATE TABLE `group_members` (
  `id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `invited_by` int(11) DEFAULT NULL,
  `role` enum('admin','moderator','member') NOT NULL DEFAULT 'member',
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- group_stats_snapshot
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `group_stats_snapshot`;
CREATE TABLE `group_stats_snapshot` (
  `id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `group_name` varchar(255) DEFAULT NULL,
  `visibility` enum('private','shared','public') DEFAULT NULL,
  `member_count` int(11) DEFAULT 0,
  `tag_count` int(11) DEFAULT 0,
  `file_count` int(11) DEFAULT 0,
  `storage_mb` decimal(10,2) DEFAULT 0.00,
  `last_activity_date` timestamp NULL DEFAULT NULL,
  `days_since_creation` int(11) DEFAULT 0,
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- group_tag_relations
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `group_tag_relations`;
CREATE TABLE `group_tag_relations` (
  `group_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- notifications
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `extra_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`extra_payload`)),
  `type` enum('invitation','memory_update','group_event','system','reminder') NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `read_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- password_resets
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 5,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `used_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- ------------------------------------------------------------
-- platform_stats
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `platform_stats`;
CREATE TABLE `platform_stats` (
  `id` int(11) NOT NULL,
  `total_users` int(11) DEFAULT 0,
  `active_users_7d` int(11) DEFAULT 0,
  `active_users_30d` int(11) DEFAULT 0,
  `total_groups` int(11) DEFAULT 0,
  `total_tags` int(11) DEFAULT 0,
  `total_files` int(11) DEFAULT 0,
  `total_storage_mb` decimal(12,2) DEFAULT 0.00,
  `pending_invitations` int(11) DEFAULT 0,
  `avg_group_size` decimal(5,2) DEFAULT 0.00,
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- tags
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `tags`;
CREATE TABLE `tags` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `table_associate` enum('groups','memories','elements','files','all','quiz_questions') DEFAULT NULL,
  `color` varchar(7) DEFAULT '#3498db',
  `tag_owner` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- users  (structure seulement â€” donnÃ©es dans docs/seed_users.sql)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('SUPERADMINISTRATEUR','ADMINISTRATEUR','UTILISATEUR') NOT NULL DEFAULT 'UTILISATEUR',
  `profile_image` varchar(500) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `timezone` varchar(50) DEFAULT NULL COMMENT 'Identifiant IANA (ex. Europe/Paris) posé par le client ; NULL = repli calendrier',
  `timezone_mode` enum('auto','fixed') NOT NULL DEFAULT 'auto' COMMENT 'auto = synchro fuseau appareil par le client, fixed = fuseau saisi (indicateur client)',
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `last_login` timestamp NULL DEFAULT NULL,
  `payment_status` enum('pending','paid','expired') DEFAULT 'pending',
  `license_expires_at` datetime DEFAULT NULL,
  `payment_plan` enum('basic','standard','premium','lifetime') DEFAULT 'basic',
  `payment_date` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `cmem_plan_override` varchar(20) DEFAULT NULL COMMENT 'Override manuel plan cmem (ex. ami), hors flux Stripe',
  `ai_budget_usd_monthly` decimal(10,2) DEFAULT NULL COMMENT 'Budget IA mensuel en dollars (NULL = AI_DEFAULT_BUDGET_USD)',
  `access_status` enum('pending','approved','suspended') NOT NULL DEFAULT 'pending' COMMENT 'Accès sur approbation : pending (en attente), approved, suspended'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- user_app_setup
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `user_app_setup`;
CREATE TABLE `user_app_setup` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `app_id` varchar(255) NOT NULL,
  `json_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`json_data`)),
  `last_seen_at` datetime DEFAULT NULL COMMENT 'Derniere connexion a l''application (lien compte - application)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- user_sessions
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `user_sessions`;
CREATE TABLE `user_sessions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `login_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_activity_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `logout_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `session_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`session_data`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- user_stats_snapshot
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `user_stats_snapshot`;
CREATE TABLE `user_stats_snapshot` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_name` varchar(255) DEFAULT NULL,
  `role` enum('ADMINISTRATEUR','UTILISATEUR') DEFAULT NULL,
  `last_login` timestamp NULL DEFAULT NULL,
  `groups_created` int(11) DEFAULT 0,
  `groups_joined` int(11) DEFAULT 0,
  `tags_created` int(11) DEFAULT 0,
  `files_uploaded` int(11) DEFAULT 0,
  `storage_used_mb` decimal(10,2) DEFAULT 0.00,
  `invitations_sent` int(11) DEFAULT 0,
  `days_since_registration` int(11) DEFAULT 0,
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- INDEX
-- ============================================================

ALTER TABLE `caldav_locks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `lock_token` (`lock_token`),
  ADD KEY `calendar_id` (`calendar_id`),
  ADD KEY `event_id` (`event_id`),
  ADD KEY `idx_resource_path` (`resource_path`),
  ADD KEY `idx_expires` (`expires_at`);

ALTER TABLE `caldav_sync_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `event_id` (`event_id`),
  ADD KEY `idx_calendar_sync` (`calendar_id`,`sync_token`),
  ADD KEY `idx_changed_at` (`changed_at`);

ALTER TABLE `calendars`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `share_token` (`share_token`),
  ADD KEY `idx_user_calendars` (`user_id`),
  ADD KEY `idx_share_token` (`share_token`),
  ADD KEY `idx_ctag` (`ctag`);

ALTER TABLE `calendar_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_calendar_events` (`calendar_id`),
  ADD KEY `idx_user_events` (`user_id`),
  ADD KEY `idx_event_dates` (`start_datetime`,`end_datetime`),
  ADD KEY `idx_etag` (`etag`),
  ADD KEY `idx_uid` (`uid`);

ALTER TABLE `calendar_shares`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_share` (`calendar_id`,`shared_with_user_id`),
  ADD UNIQUE KEY `unique_email_share` (`calendar_id`,`shared_with_email`),
  ADD KEY `shared_with_user_id` (`shared_with_user_id`);

ALTER TABLE `calendar_tags`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_calendar_tags_calendar_id` (`calendar_id`);

ALTER TABLE `email_verifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `idx_token` (`token`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_deleted_att` (`deleted_at`);

ALTER TABLE `event_occurrences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_event_occurrence` (`event_id`,`occurrence_date`,`recurrence_index`),
  ADD KEY `idx_event_occurrences` (`event_id`),
  ADD KEY `idx_calendar_occurrences` (`calendar_id`),
  ADD KEY `idx_occurrence_dates` (`occurrence_date`),
  ADD KEY `idx_date_range` (`start_datetime`,`end_datetime`),
  ADD KEY `idx_calendar_dates` (`calendar_id`,`start_datetime`,`end_datetime`);

ALTER TABLE `files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_file_uploaded_by` (`uploaded_by`),
  ADD KEY `idx_file_uploaded_at` (`uploaded_at`),
  ADD KEY `idx_file_mime_type` (`mime_type`);

ALTER TABLE `file_tag_relations`
  ADD PRIMARY KEY (`file_id`,`tag_id`),
  ADD KEY `tag_id` (`tag_id`),
  ADD KEY `idx_file_tag_relations_created_at` (`created_at`);

ALTER TABLE `groups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_group_owner_id` (`owner_id`),
  ADD KEY `idx_group_visibility` (`visibility`),
  ADD KEY `idx_group_created_at` (`created_at`);

ALTER TABLE `group_invitations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invitation_token` (`invitation_token`),
  ADD KEY `idx_group_invitation_invited_by` (`invited_by`),
  ADD KEY `idx_group_invitation_group_id` (`group_id`),
  ADD KEY `idx_group_invitation_invited_email` (`invited_email`),
  ADD KEY `idx_group_invitation_invitation_token` (`invitation_token`),
  ADD KEY `idx_group_invitation_status` (`status`),
  ADD KEY `idx_group_invitation_expires_at` (`expires_at`);

ALTER TABLE `group_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_group_user` (`group_id`,`user_id`),
  ADD KEY `idx_group_member_invited_by` (`invited_by`),
  ADD KEY `idx_group_member_group_id` (`group_id`),
  ADD KEY `idx_group_member_user_id` (`user_id`),
  ADD KEY `idx_group_member_role` (`role`),
  ADD KEY `idx_group_member_joined_at` (`joined_at`),
  ADD KEY `idx_group_member_deleted_at` (`deleted_at`);

ALTER TABLE `group_stats_snapshot`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_group_stats_group_id` (`group_id`),
  ADD KEY `idx_group_stats_generated_at` (`generated_at`);

ALTER TABLE `group_tag_relations`
  ADD PRIMARY KEY (`group_id`,`tag_id`),
  ADD KEY `tag_id` (`tag_id`);

ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user_id` (`user_id`),
  ADD KEY `idx_notifications_type` (`type`),
  ADD KEY `idx_notifications_extra_payload` (`extra_payload`(768)),
  ADD KEY `idx_notifications_is_read` (`is_read`),
  ADD KEY `idx_notifications_created_at` (`created_at`);

ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `idx_token` (`token`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_expires_at` (`expires_at`);

ALTER TABLE `platform_stats`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_platform_stats_generated_at` (`generated_at`);

ALTER TABLE `tags`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`,`table_associate`),
  ADD KEY `idx_tag_name` (`name`),
  ADD KEY `idx_tag_owner` (`tag_owner`),
  ADD KEY `idx_tag_table_associate` (`table_associate`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_users_email` (`email`),
  ADD KEY `idx_users_role` (`role`),
  ADD KEY `idx_users_deleted_at` (`deleted_at`),
  ADD KEY `idx_users_created_at` (`created_at`),
  ADD KEY `idx_users_last_login` (`last_login`);

ALTER TABLE `user_app_setup`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_app` (`user_id`,`app_id`),
  ADD KEY `idx_user_app_setup_user_id` (`user_id`),
  ADD KEY `idx_user_app_setup_app_id` (`app_id`),
  ADD KEY `idx_user_app_setup_deleted_at` (`deleted_at`);

ALTER TABLE `user_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_active_sessions` (`user_id`,`is_active`,`expires_at`),
  ADD KEY `idx_cleanup` (`expires_at`,`is_active`);

ALTER TABLE `user_stats_snapshot`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_stats_user_id` (`user_id`),
  ADD KEY `idx_user_stats_role` (`role`),
  ADD KEY `idx_user_stats_generated_at` (`generated_at`);

-- ============================================================
-- AUTO_INCREMENT
-- ============================================================

ALTER TABLE `caldav_locks`        MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `caldav_sync_log`     MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `calendars`           MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `calendar_events`     MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `calendar_shares`     MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `calendar_tags`       MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `email_verifications` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `event_occurrences`   MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `files`               MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `groups`              MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `group_invitations`   MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `group_members`       MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `group_stats_snapshot` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `notifications`       MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `password_resets`     MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `platform_stats`      MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tags`                MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `users`               MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `user_app_setup`      MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `user_sessions`       MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `user_stats_snapshot` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- ============================================================
-- VUES RÃ‰ELLES
-- ============================================================

DROP TABLE IF EXISTS `active_user_sessions`;
DROP VIEW IF EXISTS `active_user_sessions`;
CREATE VIEW `active_user_sessions` AS
  SELECT `us`.`id`, `us`.`user_id`, `us`.`login_at`, `us`.`last_activity_at`,
    `us`.`logout_at`, `us`.`expires_at`, `us`.`ip_address`, `us`.`user_agent`, `us`.`is_active`,
    `us`.`session_data`, `u`.`email`, `u`.`name` AS `username`, `u`.`role`,
    TIMESTAMPDIFF(MINUTE, `us`.`last_activity_at`, CURRENT_TIMESTAMP()) AS `minutes_since_activity`,
    TIMESTAMPDIFF(MINUTE, `us`.`login_at`, IFNULL(`us`.`logout_at`, CURRENT_TIMESTAMP())) AS `session_duration_minutes`
  FROM `user_sessions` `us`
    JOIN `users` `u` ON `us`.`user_id` = `u`.`id`
  WHERE `us`.`is_active` = 1
    AND `us`.`expires_at` > CURRENT_TIMESTAMP()
    AND `u`.`deleted_at` IS NULL;

DROP TABLE IF EXISTS `user_sessions_stats`;
DROP VIEW IF EXISTS `user_sessions_stats`;
CREATE VIEW `user_sessions_stats` AS
  SELECT COUNT(0) AS `total_active_sessions`,
    COUNT(DISTINCT `active_user_sessions`.`user_id`) AS `unique_users_online`,
    AVG(TIMESTAMPDIFF(MINUTE, `active_user_sessions`.`login_at`, IFNULL(`active_user_sessions`.`logout_at`, CURRENT_TIMESTAMP()))) AS `avg_session_duration_minutes`,
    COUNT(CASE WHEN `active_user_sessions`.`last_activity_at` > CURRENT_TIMESTAMP() - INTERVAL 5 MINUTE THEN 1 END) AS `active_last_5min`,
    COUNT(CASE WHEN `active_user_sessions`.`last_activity_at` > CURRENT_TIMESTAMP() - INTERVAL 30 MINUTE THEN 1 END) AS `active_last_30min`,
    COUNT(CASE WHEN `active_user_sessions`.`login_at` > CURRENT_TIMESTAMP() - INTERVAL 1 DAY THEN 1 END) AS `sessions_today`
  FROM `active_user_sessions`;

DROP TABLE IF EXISTS `v_admin_dashboard`;
DROP VIEW IF EXISTS `v_admin_dashboard`;
CREATE VIEW `v_admin_dashboard` AS
  SELECT
    (SELECT COUNT(0) FROM `users` WHERE `deleted_at` IS NULL) AS `total_users`,
    (SELECT COUNT(0) FROM `users` WHERE `deleted_at` IS NULL AND `last_login` >= CURRENT_TIMESTAMP() - INTERVAL 7 DAY) AS `active_users_7d`,
    (SELECT COUNT(0) FROM `groups` WHERE `deleted_at` IS NULL) AS `total_groups`,
    (SELECT COUNT(0) FROM `tags` WHERE `deleted_at` IS NULL) AS `total_tags`,
    (SELECT COUNT(0) FROM `files`) AS `total_files`,
    (SELECT ROUND(COALESCE(SUM(`file_size`), 0) / 1024 / 1024, 2) FROM `files`) AS `total_storage_mb`,
    (SELECT COUNT(0) FROM `group_invitations` WHERE `status` = 'pending' AND (`expires_at` IS NULL OR `expires_at` > CURRENT_TIMESTAMP())) AS `pending_invitations`;

-- ============================================================
-- CONTRAINTES (CLÃ‰S Ã‰TRANGÃˆRES)
-- ============================================================

ALTER TABLE `caldav_locks`
  ADD CONSTRAINT `caldav_locks_ibfk_1` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `caldav_locks_ibfk_2` FOREIGN KEY (`event_id`) REFERENCES `calendar_events` (`id`) ON DELETE CASCADE;

ALTER TABLE `caldav_sync_log`
  ADD CONSTRAINT `caldav_sync_log_ibfk_1` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `caldav_sync_log_ibfk_2` FOREIGN KEY (`event_id`) REFERENCES `calendar_events` (`id`) ON DELETE SET NULL;

ALTER TABLE `calendars`
  ADD CONSTRAINT `calendars_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `calendar_events`
  ADD CONSTRAINT `calendar_events_ibfk_1` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `calendar_events_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `calendar_shares`
  ADD CONSTRAINT `calendar_shares_ibfk_1` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `calendar_shares_ibfk_2` FOREIGN KEY (`shared_with_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_calendar_shares_group` FOREIGN KEY (`shared_with_group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE;

ALTER TABLE `calendar_tags`
  ADD CONSTRAINT `fk_calendar_tags_calendar` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE;

ALTER TABLE `email_verifications`
  ADD CONSTRAINT `email_verifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `event_occurrences`
  ADD CONSTRAINT `event_occurrences_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `calendar_events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `event_occurrences_ibfk_2` FOREIGN KEY (`calendar_id`) REFERENCES `calendars` (`id`) ON DELETE CASCADE;

ALTER TABLE `file_tag_relations`
  ADD CONSTRAINT `file_tag_relations_ibfk_1` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `file_tag_relations_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE;

ALTER TABLE `groups`
  ADD CONSTRAINT `groups_ibfk_1` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `group_invitations`
  ADD CONSTRAINT `group_invitations_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_invitations_ibfk_2` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `group_members`
  ADD CONSTRAINT `group_members_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_members_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_members_ibfk_3` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `group_stats_snapshot`
  ADD CONSTRAINT `group_stats_snapshot_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE;

ALTER TABLE `group_tag_relations`
  ADD CONSTRAINT `group_tag_relations_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_tag_relations_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE;

ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `password_resets`
  ADD CONSTRAINT `password_resets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `tags`
  ADD CONSTRAINT `tags_ibfk_1` FOREIGN KEY (`tag_owner`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_app_setup`
  ADD CONSTRAINT `user_app_setup_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_sessions`
  ADD CONSTRAINT `fk_user_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_stats_snapshot`
  ADD CONSTRAINT `user_stats_snapshot_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;


-- otp_codes
CREATE TABLE IF NOT EXISTS `otp_codes` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email`        VARCHAR(255) NOT NULL,
    `code_hash`    VARCHAR(255) NOT NULL COMMENT 'bcrypt du code Ã  6 chiffres',
    `expires_at`   DATETIME     NOT NULL,
    `attempts`     TINYINT      NOT NULL DEFAULT 0,
    `max_attempts` TINYINT      NOT NULL DEFAULT 5,
    `used_at`      DATETIME     NULL DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_otp_email`   (`email`),
    INDEX `idx_otp_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- device_tokens
CREATE TABLE IF NOT EXISTS `device_tokens` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`      INT UNSIGNED NOT NULL,
    `device_id`    VARCHAR(128) NOT NULL COMMENT 'UUID stable cÃ´tÃ© client',
    `device_name`  VARCHAR(255) NOT NULL DEFAULT 'Appareil inconnu',
    `family_id`    VARCHAR(36)  NULL COMMENT 'UUID de la famille de rotation — tokens issus d un meme appareil partagent le meme family_id',
    `token_hash`   VARCHAR(64)  NOT NULL COMMENT 'SHA-256 du token en clair',
    `expires_at`   DATETIME     NOT NULL,
    `revoked_at`   DATETIME     NULL DEFAULT NULL,
    `last_used_at` DATETIME     NULL DEFAULT NULL,
    `last_ip`      VARCHAR(45)  NULL DEFAULT NULL,
    `last_ua`      VARCHAR(512) NULL DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_device_token_hash` (`token_hash`),
    INDEX `idx_device_user`      (`user_id`),
    INDEX `idx_device_device_id` (`device_id`),
    INDEX `idx_device_expires`   (`expires_at`),
    INDEX `idx_device_family`    (`family_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- jwt_blacklist
CREATE TABLE IF NOT EXISTS `jwt_blacklist` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jti`        VARCHAR(36)  NOT NULL COMMENT 'UUID v4 du token rÃ©voquÃ©',
    `user_id`    INT UNSIGNED NOT NULL,
    `expires_at` DATETIME     NOT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_jti`          (`jti`),
    INDEX       `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- login_attempts
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email`      VARCHAR(255) NOT NULL,
    `ip_address` VARCHAR(45)  NOT NULL,
    `endpoint`   VARCHAR(20)  NOT NULL DEFAULT 'login' COMMENT 'login | send-code',
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_rate_limit` (`email`, `ip_address`, `endpoint`, `created_at`),
    INDEX `idx_risk_email`  (`email`, `endpoint`, `created_at`),
    INDEX `idx_risk_global` (`endpoint`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
COMMIT;

-- ============================================================
-- PROCÃ‰DURES STOCKÃ‰ES
-- ============================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS `CleanupExpiredSessions`$$
$$
DROP PROCEDURE IF EXISTS `CleanupOldStats`$$
$$
DROP PROCEDURE IF EXISTS `GenerateGroupStats`$$
$$
DROP PROCEDURE IF EXISTS `GeneratePlatformStats`$$
$$
DROP PROCEDURE IF EXISTS `GenerateUserStats`$$
$$

DELIMITER ;

DELIMITER $$

-- ===== ProcÃ©dure pour gÃ©nÃ©rer les statistiques globales =====
CREATE PROCEDURE GeneratePlatformStats()
BEGIN
    INSERT INTO platform_stats (
        total_users, active_users_7d, active_users_30d, total_groups, 
        total_tags, total_files, total_storage_mb, pending_invitations, avg_group_size
    )
    SELECT 
        (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL) as total_users,
        (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as active_users_7d,
        (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as active_users_30d,
        (SELECT COUNT(*) FROM groups WHERE deleted_at IS NULL) as total_groups,
        (SELECT COUNT(*) FROM tags WHERE deleted_at IS NULL) as total_tags,
        (SELECT COUNT(*) FROM files) as total_files,
        (SELECT ROUND(COALESCE(SUM(file_size), 0) / 1024 / 1024, 2) FROM files) as total_storage_mb,
        (SELECT COUNT(*) FROM group_invitations WHERE status = 'pending' AND (expires_at IS NULL OR expires_at > NOW())) as pending_invitations,
        (SELECT ROUND(AVG(member_count), 2) FROM (
            SELECT COUNT(gm.user_id) as member_count 
            FROM groups g 
            LEFT JOIN group_members gm ON g.id = gm.group_id AND gm.deleted_at IS NULL 
            WHERE g.deleted_at IS NULL 
            GROUP BY g.id
        ) as group_sizes) as avg_group_size;
END$$

-- ===== ProcÃ©dure pour gÃ©nÃ©rer les statistiques par groupe =====
CREATE PROCEDURE GenerateGroupStats()
BEGIN
    -- Supprimer les anciens snapshots (garder seulement les 30 derniers jours)
    DELETE FROM group_stats_snapshot WHERE generated_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    INSERT INTO group_stats_snapshot (
        group_id, group_name, visibility, member_count, tag_count, days_since_creation
    )
    SELECT 
        g.id,
        g.name,
        g.visibility,
        COALESCE(gm_count.member_count, 0),
        COALESCE(gt_count.tag_count, 0),
        DATEDIFF(NOW(), g.created_at) as days_since_creation
    FROM groups g
    LEFT JOIN (
        SELECT group_id, COUNT(*) as member_count 
        FROM group_members 
        WHERE deleted_at IS NULL 
        GROUP BY group_id
    ) gm_count ON g.id = gm_count.group_id
    LEFT JOIN (
        SELECT group_id, COUNT(*) as tag_count 
        FROM group_tag_relations 
        WHERE deleted_at IS NULL 
        GROUP BY group_id
    ) gt_count ON g.id = gt_count.group_id
    WHERE g.deleted_at IS NULL;
END$$

-- ===== ProcÃ©dure pour gÃ©nÃ©rer les statistiques par utilisateur =====
CREATE PROCEDURE GenerateUserStats()
BEGIN
    -- Supprimer les anciens snapshots (garder seulement les 30 derniers jours)
    DELETE FROM user_stats_snapshot WHERE generated_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    INSERT INTO user_stats_snapshot (
        user_id, user_name, role, last_login, groups_created, groups_joined,
        tags_created, files_uploaded, storage_used_mb, invitations_sent, days_since_registration
    )
    SELECT 
        u.id,
        u.name,
        u.role,
        u.last_login,
        COALESCE(groups_created.count, 0),
        COALESCE(groups_joined.count, 0),
        COALESCE(tags_created.count, 0),
        COALESCE(files_uploaded.count, 0),
        COALESCE(storage_used.storage_mb, 0),
        COALESCE(invitations_sent.count, 0),
        DATEDIFF(NOW(), u.created_at) as days_since_registration
    FROM users u
    LEFT JOIN (
        SELECT owner_id, COUNT(*) as count 
        FROM groups 
        WHERE deleted_at IS NULL 
        GROUP BY owner_id
    ) groups_created ON u.id = groups_created.owner_id
    LEFT JOIN (
        SELECT user_id, COUNT(*) as count 
        FROM group_members 
        WHERE deleted_at IS NULL 
        GROUP BY user_id
    ) groups_joined ON u.id = groups_joined.user_id
    LEFT JOIN (
        SELECT tag_owner, COUNT(*) as count 
        FROM tags 
        WHERE deleted_at IS NULL 
        GROUP BY tag_owner
    ) tags_created ON u.id = tags_created.tag_owner
    LEFT JOIN (
        SELECT uploaded_by, COUNT(*) as count 
        FROM files 
        GROUP BY uploaded_by
    ) files_uploaded ON u.id = files_uploaded.uploaded_by
    LEFT JOIN (
        SELECT uploaded_by, ROUND(COALESCE(SUM(file_size), 0) / 1024 / 1024, 2) as storage_mb
        FROM files 
        GROUP BY uploaded_by
    ) storage_used ON u.id = storage_used.uploaded_by
    LEFT JOIN (
        SELECT invited_by, COUNT(*) as count 
        FROM group_invitations 
        GROUP BY invited_by
    ) invitations_sent ON u.id = invitations_sent.invited_by
    WHERE u.deleted_at IS NULL;
END$$

-- ===== ProcÃ©dure de nettoyage des anciennes statistiques =====
CREATE PROCEDURE CleanupOldStats()
BEGIN
    -- Garder seulement les 100 derniers snapshots de statistiques globales
    DELETE FROM platform_stats 
    WHERE id NOT IN (
        SELECT id FROM (
            SELECT id FROM platform_stats 
            ORDER BY generated_at DESC 
            LIMIT 100
        ) as keep_stats
    );
    
    -- Nettoyer les snapshots de plus de 30 jours
    DELETE FROM group_stats_snapshot WHERE generated_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
    DELETE FROM user_stats_snapshot WHERE generated_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    SELECT 'Nettoyage des anciennes statistiques terminÃ©' as message, NOW() as cleaned_at;
END$$

CREATE PROCEDURE CleanupExpiredSessions()
BEGIN
    -- Marquer les sessions expirÃ©es comme inactives
    UPDATE user_sessions 
    SET is_active = 0, logout_at = NOW()
    WHERE is_active = 1 
      AND expires_at < NOW();
      
    -- Supprimer les anciennes sessions (plus de 30 jours)
    DELETE FROM user_sessions 
    WHERE logout_at < NOW() - INTERVAL 30 DAY
       OR (is_active = 0 AND login_at < NOW() - INTERVAL 30 DAY);
       
    SELECT ROW_COUNT() as cleaned_sessions;
END$$
DELIMITER ;


-- Phase 2 â€” PropriÃ©tÃ©s VEVENT manquantes
-- Items : 2.1 CATEGORIES, 2.2 PRIORITY, 2.3 CLASS, 2.4 TRANSP,
--          2.5 URL/GEO, 2.6 ATTACH
-- Cible : table calendar_events

ALTER TABLE calendar_events
    -- 2.2 PRIORITY : RFC 5545 Â§3.8.1.9 â€” 0=non dÃ©fini, 1=haute, 5=normale, 9=basse
    ADD COLUMN priority TINYINT(1) UNSIGNED NOT NULL DEFAULT 0
        COMMENT 'RFC 5545 PRIORITY: 0=non dÃ©fini, 1=haute, 5=normale, 9=basse'
        AFTER uid,

    -- 2.3 CLASS : confidentialitÃ© de l'Ã©vÃ©nement
    ADD COLUMN class ENUM('PUBLIC','PRIVATE','CONFIDENTIAL') NOT NULL DEFAULT 'PUBLIC'
        COMMENT 'RFC 5545 CLASS'
        AFTER priority,

    -- 2.4 TRANSP : indique si l'Ã©vÃ©nement bloque le temps libre
    ADD COLUMN transp ENUM('OPAQUE','TRANSPARENT') NOT NULL DEFAULT 'OPAQUE'
        COMMENT 'RFC 5545 TRANSP â€” OPAQUE bloque le temps libre'
        AFTER class,

    -- 2.1 CATEGORIES : tableau JSON de chaÃ®nes (ex. ["Travail","RÃ©union"])
    ADD COLUMN categories JSON NULL
        COMMENT 'RFC 5545 CATEGORIES â€” tableau de chaÃ®nes'
        AFTER transp,

    -- 2.5 GEO latitude
    ADD COLUMN geo_lat DECIMAL(10,7) NULL
        COMMENT 'RFC 5545 GEO latitude'
        AFTER categories,

    -- 2.5 GEO longitude
    ADD COLUMN geo_lng DECIMAL(10,7) NULL
        COMMENT 'RFC 5545 GEO longitude'
        AFTER geo_lat,

    -- 2.6 ATTACH : [{url, encoding, mime_type}] ou [{data_base64, mime_type}]
    ADD COLUMN attachments JSON NULL
        COMMENT 'RFC 5545 ATTACH â€” [{url, mime_type}] ou [{data_base64, mime_type}]'
        AFTER geo_lng;


-- Phase 3 â€” ATTENDEE & ORGANIZER complets
-- Item 3.2 : colonnes ORGANIZER optionnelles sur calendar_events
-- Permet de surcharger l'organisateur dÃ©duit du user_id de l'Ã©vÃ©nement.

ALTER TABLE calendar_events
    -- Adresse email de l'organisateur (override de l'email du user_id propriÃ©taire)
    ADD COLUMN organizer_email VARCHAR(255) NULL
        COMMENT 'RFC 5545 ORGANIZER â€” email (override du user_id propriÃ©taire)'
        AFTER attachments,

    -- Nom affichÃ© de l'organisateur (CN)
    ADD COLUMN organizer_name VARCHAR(255) NULL
        COMMENT 'RFC 5545 ORGANIZER CN â€” nom affichÃ©'
        AFTER organizer_email;

-- Phase 4 â€” RÃ©currence avancÃ©e & VALARM
-- Items 4.2 (RDATE), 4.3 (RELATED-TO), 4.5 (DURATION)
-- Note : VALARM (4.4) est dÃ©rivÃ© de la colonne notifications existante â€” aucune colonne supplÃ©mentaire.
-- Note : EXDATE (4.1) est dÃ©rivÃ© de event_occurrences.is_cancelled â€” aucune colonne supplÃ©mentaire.

ALTER TABLE calendar_events

    -- 4.2 â€” RDATE : dates additionnelles (ISO datetimes locales sÃ©parÃ©es par virgule)
    ADD COLUMN rdate TEXT NULL
        COMMENT 'RFC 5545 RDATE â€” dates additionnelles (ISO datetimes CSV, ex: 2026-04-15 14:00:00,2026-04-22 14:00:00)'
        AFTER organizer_name,

    -- 4.3 â€” RELATED-TO : UID de l'Ã©vÃ©nement parent (lien hiÃ©rarchique RFC 5545 Â§3.8.4.5)
    ADD COLUMN related_to VARCHAR(255) NULL
        COMMENT 'RFC 5545 RELATED-TO â€” UID de l Ã©vÃ©nement parent'
        AFTER rdate,

    -- 4.5 â€” DURATION : durÃ©e ISO 8601, exclusif avec DTEND (RFC 5545 Â§3.8.2.5)
    ADD COLUMN duration VARCHAR(20) NULL
        COMMENT 'RFC 5545 DURATION â€” format ISO 8601 (ex: PT1H30M) â€” si dÃ©fini, DTEND n est pas exportÃ©'
        AFTER related_to;

-- Phase 5 â€” Composants CalDAV additionnels : VTODO + VJOURNAL
-- Date : 2026-04-01
-- RÃ©fÃ©rence plan : items 5.1 et 5.2

-- ============================================================
-- 5.1 â€” VTODO
-- ============================================================
CREATE TABLE IF NOT EXISTS calendar_todos (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    calendar_id     INT(11) NOT NULL,
    user_id         INT(11) NOT NULL,
    uid             VARCHAR(255) NOT NULL UNIQUE COMMENT 'RFC 5545 Â§3.8.4.7 â€” UUID v4',
    title           VARCHAR(2000) NOT NULL
                    COMMENT 'Clair, ou base64 opaque si enc_alg renseigné',
    description     MEDIUMTEXT    DEFAULT NULL
                    COMMENT 'Clair, ou base64 opaque si enc_alg renseigné',
    enc_alg         VARCHAR(32)   DEFAULT NULL
                    COMMENT 'Algorithme de chiffrement client, ex. AES-GCM-256. NULL = tâche en clair',
    enc_iv          VARCHAR(32)   DEFAULT NULL
                    COMMENT 'Vecteur d''initialisation base64 (12 octets → 16 caractères). NULL = tâche en clair',
    due             DATETIME      DEFAULT NULL COMMENT 'DUE : date limite',
    dtstart         DATETIME      DEFAULT NULL COMMENT 'DTSTART optionnel',
    completed       DATETIME      DEFAULT NULL COMMENT 'COMPLETED : horodatage complÃ©tion',
    status          ENUM('NEEDS-ACTION','IN-PROCESS','COMPLETED','CANCELLED')
                    NOT NULL DEFAULT 'NEEDS-ACTION',
    priority        TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '0=indÃ©fini 1=haute 5=normale 9=basse',
    percent_complete TINYINT(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT '0-100',
    estimated_pomodoros SMALLINT UNSIGNED DEFAULT NULL
                    COMMENT 'Pomodoros prevus (0-65535). NULL = non renseigne',
    completed_pomodoros SMALLINT UNSIGNED DEFAULT NULL
                    COMMENT 'Pomodoros faits (0-65535). NULL = non renseigne',
    estimated_minutes MEDIUMINT UNSIGNED DEFAULT NULL
                    COMMENT 'Temps prevu en minutes (0-16777215). NULL = non renseigne',
    actual_minutes  MEDIUMINT UNSIGNED DEFAULT NULL
                    COMMENT 'Temps reel en minutes (0-16777215). NULL = non renseigne',
    location        VARCHAR(255)  DEFAULT NULL,
    categories      JSON          DEFAULT NULL,
    url             VARCHAR(2083) DEFAULT NULL,
    related_to      VARCHAR(255)  DEFAULT NULL COMMENT 'UID parent',
    recurrence_rule VARCHAR(255)  DEFAULT NULL COMMENT 'RRULE RFC 5545 Â§3.8.5.4',
    organizer_email VARCHAR(255)  DEFAULT NULL,
    organizer_name  VARCHAR(255)  DEFAULT NULL,
    attendees       JSON          DEFAULT NULL,
    sequence        INT UNSIGNED  NOT NULL DEFAULT 0,
    timezone        VARCHAR(50)   NOT NULL DEFAULT 'America/Montreal',
    created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      TIMESTAMP     NULL DEFAULT NULL,
    INDEX idx_calendar_todos_calendar_id  (calendar_id),
    INDEX idx_calendar_todos_user_id      (user_id),
    INDEX idx_calendar_todos_due          (due),
    INDEX idx_calendar_todos_status       (status),
    INDEX idx_calendar_todos_deleted_at   (deleted_at),
    CONSTRAINT fk_calendar_todos_calendar FOREIGN KEY (calendar_id) REFERENCES calendars(id) ON DELETE CASCADE,
    CONSTRAINT fk_calendar_todos_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5.2 â€” VJOURNAL
-- ============================================================
CREATE TABLE IF NOT EXISTS calendar_journals (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    calendar_id     INT(11) NOT NULL,
    user_id         INT(11) NOT NULL,
    uid             VARCHAR(255) NOT NULL UNIQUE COMMENT 'RFC 5545 Â§3.8.4.7 â€” UUID v4',
    summary         VARCHAR(2000) NOT NULL
                    COMMENT 'Clair, ou base64 opaque si enc_alg renseigné',
    description     MEDIUMTEXT    DEFAULT NULL
                    COMMENT 'Clair, ou base64 opaque si enc_alg renseigné',
    enc_alg         VARCHAR(32)   DEFAULT NULL
                    COMMENT 'Algorithme de chiffrement client, ex. AES-GCM-256. NULL = journal en clair',
    enc_iv          VARCHAR(32)   DEFAULT NULL
                    COMMENT 'Vecteur d''initialisation base64 (12 octets → 16 caractères). NULL = journal en clair',
    dtstart         DATETIME      DEFAULT NULL COMMENT 'Date du journal',
    status          ENUM('DRAFT','FINAL','CANCELLED')
                    NOT NULL DEFAULT 'DRAFT',
    categories      JSON          DEFAULT NULL,
    url             VARCHAR(2083) DEFAULT NULL,
    related_to      VARCHAR(255)  DEFAULT NULL,
    organizer_email VARCHAR(255)  DEFAULT NULL,
    organizer_name  VARCHAR(255)  DEFAULT NULL,
    sequence        INT UNSIGNED  NOT NULL DEFAULT 0,
    timezone        VARCHAR(50)   NOT NULL DEFAULT 'America/Montreal',
    created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      TIMESTAMP     NULL DEFAULT NULL,
    INDEX idx_calendar_journals_calendar_id (calendar_id),
    INDEX idx_calendar_journals_user_id     (user_id),
    INDEX idx_calendar_journals_dtstart     (dtstart),
    INDEX idx_calendar_journals_deleted_at  (deleted_at),
    CONSTRAINT fk_calendar_journals_calendar FOREIGN KEY (calendar_id) REFERENCES calendars(id) ON DELETE CASCADE,
    CONSTRAINT fk_calendar_journals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- pomo_engagements (Pomo Ph1A) retirée en v2.33.0 (directive pomodoro #701,
-- docs/v-2-33-0/20261211_drop_pomo_engagements.sql).


-- Migration : ajout du champ is_all_day sur calendar_todos
-- Date : 2026-04-04
-- RÃ©fÃ©rence : Phase 5.1 â€” VTODO journÃ©e entiÃ¨re

ALTER TABLE calendar_todos
    ADD COLUMN is_all_day TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'JournÃ©e entiÃ¨re : 1 = oui, 0 = non'
    AFTER timezone;

-- Migration 001 : tables de base du plugin Quiz
-- Phase 1 â€” MVP REST

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- -------------------------------------------------------
-- quiz_quizzes
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_quizzes` (
    `id`          INT           NOT NULL AUTO_INCREMENT,
    `user_id`     INT           NOT NULL COMMENT 'FK users.id (hÃ´te)',
    `title`       VARCHAR(255)  NOT NULL,
    `description` TEXT          NULL,
    `status`      ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
    `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- quiz_questions
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_questions` (
    `id`             INT       NOT NULL AUTO_INCREMENT,
    `quiz_id`        INT       NOT NULL COMMENT 'FK quiz_quizzes.id',
    `position`       SMALLINT  NOT NULL DEFAULT 0,
    `type`           ENUM('mcq','truefalse','numerical') NOT NULL,
    `content`        JSON      NOT NULL COMMENT '{text, latex, image_url}',
    `points`         INT       NOT NULL DEFAULT 100,
    `time_limit_sec` INT       NOT NULL DEFAULT 30,
    `created_at`     DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_quiz_id` (`quiz_id`),
    CONSTRAINT `fk_questions_quiz` FOREIGN KEY (`quiz_id`)
        REFERENCES `quiz_quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- quiz_choices
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_choices` (
    `id`          INT      NOT NULL AUTO_INCREMENT,
    `question_id` INT      NOT NULL COMMENT 'FK quiz_questions.id',
    `position`    SMALLINT NOT NULL DEFAULT 0,
    `content`     JSON     NOT NULL COMMENT '{text, latex}',
    `is_correct`  TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    INDEX `idx_question_id` (`question_id`),
    CONSTRAINT `fk_choices_question` FOREIGN KEY (`question_id`)
        REFERENCES `quiz_questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- quiz_sessions
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_sessions` (
    `id`                   INT          NOT NULL AUTO_INCREMENT,
    `quiz_id`              INT          NOT NULL COMMENT 'FK quiz_quizzes.id',
    `host_user_id`         INT          NOT NULL COMMENT 'FK users.id',
    `session_code`         VARCHAR(8)   NOT NULL,
    `status`               ENUM('waiting','active','reviewing','ended') NOT NULL DEFAULT 'waiting',
    `current_question_idx` INT          NOT NULL DEFAULT -1,
    `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `started_at`           DATETIME     NULL,
    `question_started_at`  DATETIME     NULL COMMENT 'Début de la question courante (NOW() à chaque next)',
    `ended_at`             DATETIME     NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_session_code` (`session_code`),
    INDEX `idx_quiz_id` (`quiz_id`),
    INDEX `idx_host_user_id` (`host_user_id`),
    CONSTRAINT `fk_sessions_quiz` FOREIGN KEY (`quiz_id`)
        REFERENCES `quiz_quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- quiz_participants
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_participants` (
    `id`                INT          NOT NULL AUTO_INCREMENT,
    `session_id`        INT          NOT NULL COMMENT 'FK quiz_sessions.id',
    `display_name`      VARCHAR(64)  NOT NULL,
    `device_id`         VARCHAR(36)  NOT NULL,
    `participant_token` VARCHAR(64)  NOT NULL,
    `score`             INT          NOT NULL DEFAULT 0,
    `rank`              INT          NULL,
    `joined_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_participant_token` (`participant_token`),
    INDEX `idx_session_id` (`session_id`),
    CONSTRAINT `fk_participants_session` FOREIGN KEY (`session_id`)
        REFERENCES `quiz_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- quiz_participant_answers
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_participant_answers` (
    `id`               INT      NOT NULL AUTO_INCREMENT,
    `participant_id`   INT      NOT NULL COMMENT 'FK quiz_participants.id',
    `session_id`       INT      NOT NULL,
    `question_id`      INT      NOT NULL,
    `value`            TEXT     NOT NULL COMMENT 'choice_id ou valeur numÃ©rique',
    `is_correct`       TINYINT(1) NOT NULL DEFAULT 0,
    `points_earned`    INT      NOT NULL DEFAULT 0,
    `response_time_ms` INT      NOT NULL DEFAULT 0,
    `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_participant_question` (`participant_id`, `question_id`),
    INDEX `idx_session_question` (`session_id`, `question_id`),
    CONSTRAINT `fk_answers_participant` FOREIGN KEY (`participant_id`)
        REFERENCES `quiz_participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;

-- Migration : paramÃ¨tres de quiz (visibilitÃ© rÃ©sultats + mode temps)
-- Date : 2026-04-05

ALTER TABLE `quiz_quizzes`
    ADD COLUMN `result_visibility` ENUM('immediate','simultaneous','end_only')
        NOT NULL DEFAULT 'immediate'
        COMMENT 'Quand les joueurs voient leur rÃ©sultat par question',
    ADD COLUMN `time_mode` ENUM('per_question','total','unlimited')
        NOT NULL DEFAULT 'per_question'
        COMMENT 'Mode de gestion du temps : par question, total quiz, ou illimitÃ©',
    ADD COLUMN `total_time_sec` INT NULL DEFAULT NULL
        COMMENT 'DurÃ©e totale du quiz en secondes (time_mode=total uniquement)',
    ADD COLUMN `show_leaderboard` TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = afficher classement aux joueurs en fin de partie',
    ADD COLUMN `show_question_to_player` TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = afficher la question au joueur (sinon vue hÃ´te uniquement)';


-- Migration 001 : tables de base du plugin Puzzle
-- Phases 1â€“4 (auth appareil, banque d'images, thÃ¨mes, sauvegarde, partagÃ©s)

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- -------------------------------------------------------
-- android_devices
-- Devices Android par app (v2.7.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `android_devices` (
    `id`               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`          INT(11)          NULL,
    `app_id`           VARCHAR(64)      NOT NULL,
    `device_uuid`      VARCHAR(64)      NOT NULL,
    `device_token`     VARCHAR(256)     NOT NULL,
    `token_expires_at` DATETIME         NOT NULL,
    `last_seen_at`     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_replaced_at` DATE             NULL DEFAULT NULL,
    `backup_json`      MEDIUMTEXT       NULL,
    `backup_saved_at`  DATETIME         NULL,
    `created_at`       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_device` (`app_id`, `device_uuid`),
    KEY `idx_user_app` (`user_id`, `app_id`),
    CONSTRAINT `fk_ad_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- web_devices
-- Devices Web/Windows par app (v2.7.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `web_devices` (
    `id`               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`          INT(11)          NULL,
    `app_id`           VARCHAR(64)      NOT NULL,
    `device_uuid`      VARCHAR(64)      NOT NULL,
    `device_token`     VARCHAR(256)     NOT NULL,
    `token_expires_at` DATETIME         NOT NULL,
    `last_seen_at`     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_replaced_at` DATE             NULL DEFAULT NULL,
    `backup_json`      MEDIUMTEXT       NULL,
    `backup_saved_at`  DATETIME         NULL,
    `created_at`       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_wd_device` (`app_id`, `device_uuid`),
    KEY `idx_wd_user_app` (`user_id`, `app_id`),
    CONSTRAINT `fk_wd_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- app_user_settings
-- Pseudonymes par (user_id, app_id) (v2.7.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_user_settings` (
    `user_id`   INT(11)      NOT NULL,
    `app_id`    VARCHAR(64)  NOT NULL,
    `pseudonym` VARCHAR(64)  NULL,
    PRIMARY KEY (`user_id`, `app_id`),
    UNIQUE KEY `uq_pseudo_app` (`app_id`, `pseudonym`),
    CONSTRAINT `fk_aus_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- -------------------------------------------------------
-- puzzle_images
-- Banque d'images servies Ã  l'app (labels dans puzzle_image_translations)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_images` (
    `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `uid`          VARCHAR(36)   NOT NULL COMMENT 'UUID exposÃ© Ã  l\'app',
    `thumb_path`   VARCHAR(500)  NOT NULL COMMENT 'Chemin relatif depuis PUZZLE_UPLOAD_DIR',
    `full_path`    VARCHAR(500)  NOT NULL COMMENT 'Chemin relatif depuis PUZZLE_UPLOAD_DIR',
    `is_carousel`  TINYINT(1)    NOT NULL DEFAULT 1,
    `sort_order`   INT           NOT NULL DEFAULT 0,
    `status`       ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_image_uid` (`uid`),
    INDEX `idx_carousel_status` (`is_carousel`, `status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- puzzle_image_translations
-- Labels multilingues des images (fr obligatoire, repli sur fr)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_image_translations` (
    `image_id` INT UNSIGNED NOT NULL,
    `lang`     ENUM('fr','en','es','de','pt') NOT NULL,
    `label`    VARCHAR(255) NOT NULL,
    PRIMARY KEY (`image_id`, `lang`),
    CONSTRAINT `fk_img_trans_image`
        FOREIGN KEY (`image_id`) REFERENCES `puzzle_images` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- puzzle_themes
-- ThÃ¨mes associÃ©s aux images (labels dans puzzle_theme_translations)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_themes` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`       VARCHAR(100) NOT NULL,
    `thumb_path` VARCHAR(500) NOT NULL COMMENT 'Chemin relatif depuis PUZZLE_UPLOAD_DIR',
    `sort_order` INT          NOT NULL DEFAULT 0,
    `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_theme_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- puzzle_theme_translations
-- Labels multilingues des thÃ¨mes
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_theme_translations` (
    `theme_id` INT UNSIGNED NOT NULL,
    `lang`     ENUM('fr','en','es','de','pt') NOT NULL,
    `label`    VARCHAR(255) NOT NULL,
    PRIMARY KEY (`theme_id`, `lang`),
    CONSTRAINT `fk_theme_trans_theme`
        FOREIGN KEY (`theme_id`) REFERENCES `puzzle_themes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- puzzle_image_themes
-- Association many-to-many image â†” thÃ¨me
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_image_themes` (
    `image_id` INT UNSIGNED NOT NULL,
    `theme_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`image_id`, `theme_id`),
    CONSTRAINT `fk_imgtheme_image`
        FOREIGN KEY (`image_id`) REFERENCES `puzzle_images` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_imgtheme_theme`
        FOREIGN KEY (`theme_id`) REFERENCES `puzzle_themes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- puzzle_shared
-- Casse-tetes partages, par lien ou par pseudonyme (v2.7.0, v2.41.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_shared` (
    `id`               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `shared_uid`       VARCHAR(36)       NOT NULL COMMENT 'UUID expose a l''app',
    `image_id`         INT UNSIGNED      NOT NULL,
    `piece_count`      SMALLINT UNSIGNED NOT NULL,
    `grid_rows`        SMALLINT UNSIGNED NULL     COMMENT 'NULL pour une partie par pseudonyme',
    `grid_cols`        SMALLINT UNSIGNED NULL,
    `piece_type`       ENUM('jigsaw','square') NOT NULL DEFAULT 'jigsaw',
    `rotation_enabled` TINYINT(1)        NOT NULL DEFAULT 0,
    `seed`             INT UNSIGNED      NULL     COMMENT 'NULL si initial_pieces fourni',
    `creator_id`       INT(11)           NULL     COMMENT 'FK users.id — NULL pour une partie par lien',
    `partner_id`       INT(11)           NULL     COMMENT 'FK users.id — NULL pour une partie par lien',
    `max_players`      TINYINT UNSIGNED  NOT NULL DEFAULT 2,
    `join_code_hash`   CHAR(64)          NULL     COMMENT 'SHA-256 du code d''invitation',
    `join_expires_at`  DATETIME          NULL,
    `completion`       TINYINT UNSIGNED  NOT NULL DEFAULT 0 COMMENT 'Pourcentage 0-100',
    `status`           ENUM('active','archived','complete') NOT NULL DEFAULT 'active',
    `created_at`       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_activity_at` DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_shared_uid` (`shared_uid`),
    UNIQUE KEY `uq_shared_join_code` (`join_code_hash`),
    INDEX `idx_creator` (`creator_id`, `status`),
    INDEX `idx_partner` (`partner_id`, `status`),
    CONSTRAINT `fk_shared_image`
        FOREIGN KEY (`image_id`)   REFERENCES `puzzle_images` (`id`),
    CONSTRAINT `fk_shared_creator`
        FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_shared_partner`
        FOREIGN KEY (`partner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- -------------------------------------------------------
-- puzzle_shared_players
-- Une ligne par place, tenue par un appareil et / ou un compte (v2.41.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_shared_players` (
    `id`           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `shared_id`    INT UNSIGNED     NOT NULL,
    `seat`         TINYINT UNSIGNED NOT NULL COMMENT '1 à max_players',
    `is_creator`   TINYINT(1)       NOT NULL DEFAULT 0,
    `device_type`  ENUM('android','web') NULL COMMENT 'Table de device_id ; NULL = compte seul',
    `device_id`    BIGINT UNSIGNED  NULL COMMENT 'android_devices.id ou web_devices.id, sans FK',
    `user_id`      INT(11)          NULL COMMENT 'FK users.id',
    `display_name` VARCHAR(30)      NULL COMMENT 'NULL = pseudonyme du compte',
    `last_seen_at` DATETIME         NULL,
    `joined_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_player_seat`   (`shared_id`, `seat`),
    UNIQUE KEY `uq_player_device` (`shared_id`, `device_type`, `device_id`),
    UNIQUE KEY `uq_player_user`   (`shared_id`, `user_id`),
    KEY `idx_player_device` (`device_type`, `device_id`),
    KEY `idx_player_user`   (`user_id`),
    CONSTRAINT `fk_player_shared`
        FOREIGN KEY (`shared_id`) REFERENCES `puzzle_shared` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_player_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- -------------------------------------------------------
-- puzzle_shared_pieces
-- Etat courant de chaque piece (v2.7.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_shared_pieces` (
    `shared_id`  INT UNSIGNED      NOT NULL,
    `piece_id`   SMALLINT UNSIGNED NOT NULL,
    `state`      ENUM('tray','floating','locked','held') NOT NULL DEFAULT 'tray',
    `x`          DOUBLE            NULL DEFAULT NULL,
    `y`          DOUBLE            NULL DEFAULT NULL,
    `rotation`   SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0-3 quarts de tour',
    `held_by_id` INT(11)           NULL DEFAULT NULL COMMENT 'FK users.id',
    `held_by_player_id` INT UNSIGNED NULL,
    `prev_state` ENUM('tray','floating') NOT NULL DEFAULT 'tray',
    `held_at`    DATETIME          NULL DEFAULT NULL,
    `by_id`      INT(11)           NULL DEFAULT NULL COMMENT 'FK users.id',
    `by_player_id` INT UNSIGNED    NULL,
    PRIMARY KEY (`shared_id`, `piece_id`),
    CONSTRAINT `fk_pieces_shared`
        FOREIGN KEY (`shared_id`) REFERENCES `puzzle_shared` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pieces_held_by`
        FOREIGN KEY (`held_by_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pieces_by`
        FOREIGN KEY (`by_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pieces_held_player`
        FOREIGN KEY (`held_by_player_id`) REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pieces_by_player`
        FOREIGN KEY (`by_player_id`) REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- -------------------------------------------------------
-- puzzle_shared_events
-- Journal des mouvements pour le polling (v2.7.0)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS `puzzle_shared_events` (
    `id`         INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `shared_id`  INT UNSIGNED      NOT NULL,
    `device_id`  INT(11)           NULL DEFAULT NULL COMMENT 'user_id (users.id) - nomme device_id pour compat. historique',
    `piece_id`   SMALLINT UNSIGNED NOT NULL,
    `state`      ENUM('tray','floating','locked','held') NOT NULL DEFAULT 'floating',
    `x`          DOUBLE            NULL DEFAULT NULL,
    `y`          DOUBLE            NULL DEFAULT NULL,
    `rotation`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `held_by_id` INT(11)           NULL DEFAULT NULL,
    `held_by_player_id` INT UNSIGNED NULL,
    `by_id`      INT(11)           NULL DEFAULT NULL,
    `by_player_id` INT UNSIGNED    NULL,
    `created_at` DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_events_poll` (`shared_id`, `id`),
    CONSTRAINT `fk_events_shared`
        FOREIGN KEY (`shared_id`) REFERENCES `puzzle_shared` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_events_device`
        FOREIGN KEY (`device_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_events_held_by`
        FOREIGN KEY (`held_by_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_events_by`
        FOREIGN KEY (`by_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_events_held_player`
        FOREIGN KEY (`held_by_player_id`) REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_events_by_player`
        FOREIGN KEY (`by_player_id`) REFERENCES `puzzle_shared_players` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET foreign_key_checks = 1;

-- Migration : SystÃ¨me de notifications email
-- Date : 2026-03-22
-- Description : CrÃ©e la table de queue des notifications email et ajoute
--               les prÃ©fÃ©rences de notification aux utilisateurs.

-- ============================================================
-- Colonnes de prÃ©fÃ©rences de notifications dans la table users
-- ============================================================
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `email_notifications_enabled`
        TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = notifications email activÃ©es, 0 = suspendues (R4)';

-- ============================================================
-- v2.3.0 â€” Plugin Items Manager
-- ============================================================

CREATE TABLE IF NOT EXISTS `items` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_user_id` INT(11)      NOT NULL                  COMMENT 'FK vers users.id',
    `app_id`        VARCHAR(64)  NULL DEFAULT NULL         COMMENT 'Application proprietaire (AppRegistry) ; NULL = non rattache',
    `access`        ENUM('private','public','share')
                    NOT NULL DEFAULT 'private'             COMMENT 'private=owner+admin, public=tous, share=liste explicite',
    `categories`    JSON         NULL                      COMMENT 'Tableau JSON de chaÃ®nes ex. ["a","b"]',
    `json_item`     LONGTEXT     NULL                      COMMENT 'Blob JSON arbitraire',
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at`    DATETIME     NULL                      COMMENT 'Soft-delete',
    PRIMARY KEY (`id`),
    INDEX `idx_items_owner`   (`owner_user_id`),
    INDEX `idx_items_access`  (`access`),
    INDEX `idx_items_deleted` (`deleted_at`),
    INDEX `idx_items_owner_app` (`owner_user_id`, `app_id`),
    CONSTRAINT `fk_items_owner`
        FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `item_user_access` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id`    INT UNSIGNED NOT NULL                    COMMENT 'FK vers items.id',
    `user_id`    INT(11)      NOT NULL                    COMMENT 'FK vers users.id',
    `can_update` TINYINT(1)   NOT NULL DEFAULT 0          COMMENT '0=lecture seule, 1=lecture+Ã©criture',
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_item_user` (`item_id`, `user_id`),
    INDEX `idx_iua_user` (`user_id`),
    CONSTRAINT `fk_iua_item`
        FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_iua_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- v2.8.0 — Module traque (gamification géolocalisée)
-- ============================================================

-- ------------------------------------------------------------
-- monsters
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `monsters` (
  `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`             VARCHAR(100) NOT NULL,
  `asset_key`        VARCHAR(80)  NOT NULL,
  `lore`             TEXT         NULL,
  `level_base`       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `lat`              DECIMAL(10,7) NOT NULL,
  `lng`              DECIMAL(10,7) NOT NULL,
  `hp_max`           SMALLINT UNSIGNED NOT NULL,
  `hp_current`       SMALLINT UNSIGNED NOT NULL,
  `ac`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `damage_dice`      VARCHAR(20)  NOT NULL DEFAULT '1d6',
  `xp_reward`        SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  `is_alive`         TINYINT(1)   NOT NULL DEFAULT 1,
  `respawn_at`       DATETIME     NULL,
  `behavior_type`    ENUM('static','patrol','roam','elusive') NOT NULL DEFAULT 'static',
  `move_radius_m`    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `last_move_at`     DATETIME     NULL,
  `spawn_hour_start` TINYINT UNSIGNED NULL COMMENT 'NULL = toujours actif',
  `spawn_hour_end`   TINYINT UNSIGNED NULL COMMENT 'NULL = toujours actif',
  `biome`            ENUM('forest','peak','water','cemetery','worship','industrial','urban') NOT NULL DEFAULT 'urban',
  `is_boss`          TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'boss MJ : niveau fixe, ignore scaling',
  `special_attack`   ENUM('none','poison','spell') NOT NULL DEFAULT 'none',
  `save_dc`          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `save_stat`        ENUM('con','sag') NOT NULL DEFAULT 'con',
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_combat_sessions
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_combat_sessions` (
  `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `player_id`        INT(11) NOT NULL,
  `monster_id`       INT UNSIGNED NOT NULL,
  `status`           ENUM('active','victory','defeat','fled') NOT NULL DEFAULT 'active',
  `turn`             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `player_hp_start`  SMALLINT UNSIGNED NOT NULL,
  `monster_hp_start` SMALLINT UNSIGNED NOT NULL,
  `monster_level`    TINYINT UNSIGNED NOT NULL COMMENT 'niveau effectif au moment du start',
  `started_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ended_at`         DATETIME NULL,
  CONSTRAINT `fk_cs_player`  FOREIGN KEY (`player_id`)  REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cs_monster` FOREIGN KEY (`monster_id`) REFERENCES `monsters`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_combat_log
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_combat_log` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `session_id` INT UNSIGNED NOT NULL,
  `turn`       TINYINT UNSIGNED NOT NULL,
  `actor`      ENUM('player','monster') NOT NULL,
  `action`     ENUM('attack','miss','damage','save','flee','victory','defeat') NOT NULL,
  `roll`       TINYINT UNSIGNED NULL COMMENT 'valeur brute du dé',
  `modifier`   TINYINT NULL,
  `result`     SMALLINT NULL COMMENT 'dégâts infligés ou résultat sauvegarde',
  `log_text`   VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_cl_session` FOREIGN KEY (`session_id`) REFERENCES `traque_combat_sessions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_player_journal
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_player_journal` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `player_id`     INT(11) NOT NULL,
  `session_id`    INT UNSIGNED NOT NULL,
  `monster_id`    INT UNSIGNED NOT NULL,
  `monster_name`  VARCHAR(100) NOT NULL COMMENT 'snapshot nom au moment du combat',
  `monster_level` TINYINT UNSIGNED NOT NULL,
  `outcome`       ENUM('victory','defeat','fled') NOT NULL,
  `xp_earned`     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `occurred_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pj_player`  FOREIGN KEY (`player_id`)  REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pj_session` FOREIGN KEY (`session_id`) REFERENCES `traque_combat_sessions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_achievements
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_achievements` (
  `id`              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug`            VARCHAR(60) NOT NULL UNIQUE,
  `title_fr`        VARCHAR(100) NOT NULL,
  `description_fr`  VARCHAR(255) NOT NULL,
  `icon_key`        VARCHAR(60) NOT NULL,
  `condition_type`  ENUM(
    'first_kill','kills_total','kills_biome','level_reached',
    'monsters_unique','nocturnal_kills','elusive_kills','flee_count'
  ) NOT NULL,
  `condition_value` INT UNSIGNED NOT NULL DEFAULT 1,
  `condition_meta`  VARCHAR(100) NULL COMMENT 'ex: biome=forest pour kills_biome'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_player_achievements
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_player_achievements` (
  `player_id`      INT(11) NOT NULL,
  `achievement_id` SMALLINT UNSIGNED NOT NULL,
  `unlocked_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`player_id`, `achievement_id`),
  CONSTRAINT `fk_pa_player`      FOREIGN KEY (`player_id`)      REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pa_achievement` FOREIGN KEY (`achievement_id`) REFERENCES `traque_achievements`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_players
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_players` (
  `player_id`              INT(11) NOT NULL PRIMARY KEY,
  `character_name`         VARCHAR(50) NOT NULL DEFAULT '',
  `class`                  ENUM('warrior','mage','ranger','cleric','rogue') NOT NULL,
  `race`                   ENUM('human','elf','dwarf','half_orc') NOT NULL,
  `level`                  TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `xp`                     INT UNSIGNED NOT NULL DEFAULT 0,
  `hp_max`                 SMALLINT UNSIGNED NOT NULL,
  `hp_current`             SMALLINT UNSIGNED NOT NULL,
  `stat_for`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `stat_dex`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `stat_con`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `stat_int`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `stat_sag`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `stat_cha`               TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `skill_points_available` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `gems`                   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `equipped_weapon_id`     INT UNSIGNED NULL,
  `equipped_armor_id`      INT UNSIGNED NULL,
  `location_visibility`    ENUM('all','group','friends') NOT NULL DEFAULT 'friends',
  `pvp_enabled`            TINYINT(1) NOT NULL DEFAULT 0,
  `gps_consent`            TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'consentement GPS explicite GDPR',
  `rest_available_at`      DATETIME NULL DEFAULT NULL COMMENT 'Cooldown repos actif — NULL = disponible maintenant',
  `last_combat_at`         DATETIME NULL DEFAULT NULL COMMENT 'Timestamp du dernier combat pour régén passive 1 HP/5 min',
  `created_at`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_traque_players_character_name` (`character_name`),
  CONSTRAINT `fk_tp_player` FOREIGN KEY (`player_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_player_bestiary
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_player_bestiary` (
  `player_id`     INT(11) NOT NULL,
  `monster_id`    INT UNSIGNED NOT NULL,
  `kills`         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `first_kill_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_kill_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`player_id`, `monster_id`),
  CONSTRAINT `fk_pb_player`  FOREIGN KEY (`player_id`)  REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pb_monster` FOREIGN KEY (`monster_id`) REFERENCES `monsters`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- traque_push_tokens
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traque_push_tokens` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `player_id`  INT(11) NOT NULL,
  `fcm_token`  VARCHAR(255) NOT NULL,
  `device_id`  VARCHAR(100) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_player_device` (`player_id`, `device_id`),
  CONSTRAINT `fk_pt_player` FOREIGN KEY (`player_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Seed — traque_achievements
-- ============================================================
INSERT IGNORE INTO `traque_achievements`
  (`slug`, `title_fr`, `description_fr`, `icon_key`, `condition_type`, `condition_value`, `condition_meta`)
VALUES
  ('first_blood',    'Premier sang',          'Vaincre votre premier monstre.',         'sword_red',    'first_kill',     1,  NULL),
  ('warrior_10',     'Guerrier aguerri',       'Vaincre 10 monstres.',                   'shield_gold',  'kills_total',    10, NULL),
  ('forest_hunter',  'Chasseur des bois',      'Vaincre 5 monstres dans la forêt.',      'bow_green',    'kills_biome',    5,  'biome=forest'),
  ('night_stalker',  'Rôdeur nocturne',        'Vaincre 3 monstres la nuit.',            'moon_silver',  'nocturnal_kills',3,  NULL),
  ('shadow_tracker', 'Traqueur de l''ombre',  'Vaincre un monstre élusif.',             'shadow_blade', 'elusive_kills',  1,  NULL),
  ('level_5',        'Aventurier',             'Atteindre le niveau 5.',                 'star_bronze',  'level_reached',  5,  NULL),
  ('level_10',       'Héros',                  'Atteindre le niveau 10.',                'star_gold',    'level_reached',  10, NULL);

-- ============================================================
-- Seed — monsters (zone Montréal ≈ 45.50, -73.60)
-- ============================================================
INSERT IGNORE INTO `monsters`
  (`id`, `name`, `asset_key`, `lore`, `level_base`, `lat`, `lng`, `hp_max`, `hp_current`, `ac`, `damage_dice`, `xp_reward`, `is_alive`, `behavior_type`, `move_radius_m`, `biome`, `special_attack`, `save_dc`, `save_stat`)
VALUES
  (1, 'Gobelin des rues', 'goblin',      'Une vermine urbaine au couteau rouillé.',                     1,  45.5012300, -73.6234500,   8,   8,  9, '1d6',    20, 1, 'static',  0,   'urban',     'none', 0,  'con'),
  (2, 'Loup-garou',       'werewolf',    'Créature nocturne issue des forêts maudites du nord.',        5,  45.5067800, -73.6189000,  52,  52, 13, '2d6+2', 150, 1, 'elusive', 300, 'forest',    'none', 0,  'con'),
  (3, 'Spectre',          'specter',     'Âme tourmentée condamnée à errer entre les tombes.',          3,  45.4998700, -73.6301200,  22,  22, 12, '1d8+1',  75, 1, 'patrol',  150, 'cemetery',  'none', 0,  'con'),
  (4, 'Golem de pierre',  'stone_golem', 'Automate de granit forgé dans les entrailles de l''usine.',  8,  45.5089400, -73.6145600,  88,  88, 16, '2d8+3', 280, 1, 'static',  0,   'industrial','none', 0,  'con'),
  (5, 'Dragon juvénile',  'young_dragon','Un dragon en pleine croissance, déjà redoutable.',            12, 45.4967300, -73.6267800, 144, 144, 18, '3d8+4', 600, 1, 'roam',    500, 'peak',      'none', 0,  'con'),
  (6, 'Naga',             'naga',        'Serpent immortel dont la morsure empoisonne le sang.',        4,  45.5031200, -73.6201000,  28,  28, 13, '1d8',   120, 1, 'patrol',  200, 'water',     'poison',12,'con'),
  (7, 'Ratman',           'ratman',      'Hybride vermine-humain porteur de fièvres mortelles.',        2,  45.5055000, -73.6245000,  14,  14, 10, '1d6',    40, 1, 'roam',    100, 'urban',     'poison',10,'con'),
  (8, 'Liche',            'liche',       'Nécromancien ascendé, maître des sorts de détresse mentale.', 7, 45.4985000, -73.6188000,  56,  56, 15, '1d10',  250, 1, 'static',  0,   'cemetery',  'spell', 14,'sag');

-- ============================================================
-- v2.8.0 — Tags pour quiz_questions
-- ============================================================
CREATE TABLE IF NOT EXISTS `quiz_question_tag_relations` (
  `quiz_question_id` int(11) NOT NULL,
  `tag_id`           int(11) NOT NULL,
  `created_at`       timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at`       timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at`       datetime DEFAULT NULL,
  PRIMARY KEY (`quiz_question_id`, `tag_id`),
  KEY `tag_id` (`tag_id`),
  CONSTRAINT `fk_qqtr_question` FOREIGN KEY (`quiz_question_id`) REFERENCES `quiz_questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_qqtr_tag`      FOREIGN KEY (`tag_id`)           REFERENCES `tags` (`id`)          ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- ============================================================
-- Migrations intégrées v2.10.0
-- ============================================================
-- ============================================================
SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- ------------------------------------------------------------
-- Plugin `projets` — gestion de projet + iCalendar
-- (docs/v-2-10-0/20260721_projets_taches.sql)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projects (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     INT(11) NOT NULL,
    calendar_id INT(11) NOT NULL COMMENT 'Calendrier caché 1:1, provisionné à la création du projet',
    name        VARCHAR(255) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at  TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_projects_calendar (calendar_id),
    INDEX idx_projects_user (user_id),
    CONSTRAINT fk_projects_user     FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE,
    CONSTRAINT fk_projects_calendar FOREIGN KEY (calendar_id) REFERENCES calendars(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE calendar_todos
    ADD COLUMN project_id INT UNSIGNED NULL AFTER calendar_id,
    ADD COLUMN parent_id  INT UNSIGNED NULL AFTER project_id,
    ADD COLUMN all_day    TINYINT(1) NOT NULL DEFAULT 0 AFTER due,
    ADD COLUMN assignee   VARCHAR(255) NULL AFTER organizer_name,
    ADD COLUMN notifications JSON NULL COMMENT 'Rappels de la tâche ; NULL = défaut task_due, [] = aucun (v2.22.0)' AFTER attendees;

ALTER TABLE calendar_todos
    ADD INDEX idx_calendar_todos_project_id (project_id),
    ADD INDEX idx_calendar_todos_parent_id  (parent_id),
    ADD CONSTRAINT fk_calendar_todos_project FOREIGN KEY (project_id) REFERENCES projects(id)      ON DELETE CASCADE,
    ADD CONSTRAINT fk_calendar_todos_parent  FOREIGN KEY (parent_id)  REFERENCES calendar_todos(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS task_dependencies (
    task_id       INT UNSIGNED NOT NULL,
    depends_on_id INT UNSIGNED NOT NULL,
    type          ENUM('FS','SS','FF','SF') NOT NULL DEFAULT 'FS',
    lag_days      INT NOT NULL DEFAULT 0,
    PRIMARY KEY (task_id, depends_on_id),
    CONSTRAINT fk_taskdeps_task FOREIGN KEY (task_id)       REFERENCES calendar_todos(id) ON DELETE CASCADE,
    CONSTRAINT fk_taskdeps_dep  FOREIGN KEY (depends_on_id) REFERENCES calendar_todos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Liens croisés polymorphes inter-entités `/links`
-- (docs/v-2-10-0/20260722_links.sql)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS links (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id     VARCHAR(64)  NOT NULL DEFAULT 'puzzle',
    owner_id   INT(11)      NOT NULL,
    src_type   ENUM('event','task','journal','project','project_task',
                    'file','contact','interaction','opportunite') NOT NULL,
    src_id     INT UNSIGNED NOT NULL,
    dst_type   ENUM('event','task','journal','project','project_task',
                    'file','contact','interaction','opportunite') NOT NULL,
    dst_id     INT UNSIGNED NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_links_logical (app_id, owner_id, src_type, src_id, dst_type, dst_id),
    INDEX idx_links_owner (owner_id),
    INDEX idx_links_src   (app_id, src_type, src_id),
    INDEX idx_links_dst   (app_id, dst_type, dst_id),
    CONSTRAINT fk_links_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pilier Contacts (vCard 4.0, cap max_contacts)
-- (docs/v-2-10-0/20260723_contacts.sql)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contacts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id        VARCHAR(64)  NOT NULL DEFAULT 'puzzle',
    user_id       INT(11)      NOT NULL,
    prenom        VARCHAR(190) NOT NULL DEFAULT '',
    nom           VARCHAR(190) NOT NULL DEFAULT '',
    organisation  VARCHAR(190) NULL,
    fonction      VARCHAR(190) NULL,
    courriels     JSON         NOT NULL,
    telephones    JSON         NOT NULL,
    adresses      JSON         NOT NULL,
    sites         JSON         NOT NULL,
    reseaux       JSON         NOT NULL,
    notes         TEXT         NULL,
    categories    JSON         NOT NULL,
    anniversaire  DATE         NULL,
    date_relance     DATE        NULL DEFAULT NULL COMMENT 'Date de la prochaine relance à faire sur cette fiche',
    motif_relance    VARCHAR(255) NULL DEFAULT NULL COMMENT 'Motif libre affiché sur la fiche ; jamais inclus dans le corps du push',
    relance_faite_le DATETIME    NULL DEFAULT NULL COMMENT 'Horodatage du traitement de la relance ; NULL = relance encore en cours',
    notifications    JSON        NULL COMMENT 'Rappels de la relance ; NULL = défaut contact_followup, [] = aucun (v2.22.0)',
    photo_file_id INT(11)      NULL,
    favori        TINYINT(1)   NOT NULL DEFAULT 0,
    optout_courriel TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'CASL/RGPD — réservé, non bloquant en v1',
    partage_scope ENUM('prive','groupe','utilisateurs') NOT NULL DEFAULT 'prive',
    enc_alg       VARCHAR(32)  DEFAULT NULL
                  COMMENT 'Algorithme de chiffrement client, ex. AES-GCM-256. NULL = contact en clair',
    enc_iv        VARCHAR(32)  DEFAULT NULL
                  COMMENT 'Vecteur d''initialisation base64. NULL = contact en clair',
    enc_payload   MEDIUMTEXT   DEFAULT NULL
                  COMMENT 'Base64 opaque : JSON chiffré des champs sensibles. Jamais lu ni normalisé par le serveur',
    cree_le       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    supprime_le   DATETIME     NULL,
    INDEX idx_contacts_owner    (app_id, user_id, supprime_le),
    INDEX idx_contacts_nom      (app_id, user_id, nom, prenom),
    INDEX idx_contacts_favori   (app_id, user_id, favori),
    INDEX idx_contacts_relance  (user_id, date_relance, relance_faite_le),
    CONSTRAINT fk_contacts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_contacts_file FOREIGN KEY (photo_file_id) REFERENCES files(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_shares (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    contact_id INT UNSIGNED NOT NULL,
    groupe_id  INT(11)      NULL,
    user_id    INT(11)      NULL,
    droit      ENUM('lecture','ecriture') NOT NULL DEFAULT 'lecture',
    cree_le    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_contact_shares (contact_id, groupe_id, user_id),
    INDEX idx_contact_shares_contact (contact_id),
    CONSTRAINT fk_contact_shares_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE,
    CONSTRAINT fk_contact_shares_group   FOREIGN KEY (groupe_id)  REFERENCES groups(id)   ON DELETE CASCADE,
    CONSTRAINT fk_contact_shares_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;
-- ============================================================
-- Fin migrations v2.10.0
-- ============================================================

-- ============================================================
-- Migrations v2.11.0
-- (docs/v-2-11-0/20260724_interactions.sql,
--  docs/v-2-11-0/20260724_interactions_crm.sql,
--  docs/v-2-11-0/20260724_links_ged.sql        → intégrée dans `links`
--  docs/v-2-11-0/20260724_opportunite.sql,
--  docs/v-2-11-0/20260726_contacts_relance.sql → intégrée dans `contacts`
--  docs/v-2-11-0/20260726_users_timezone.sql   → intégrée dans `users`
--  docs/v-2-11-0/20260726_web_push.sql)
-- ============================================================
SET foreign_key_checks = 0;

-- ------------------------------------------------------------
-- CRM — historique d'interactions par contact (Phases G-B et G-C)
-- Table générique : courriels envoyés depuis la fiche (type='email')
-- et saisies manuelles (appel, note, rdv, sms).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS interaction (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id       VARCHAR(64)  NOT NULL DEFAULT 'puzzle',
    user_id      INT(11)      NOT NULL,
    contact_id   INT UNSIGNED NOT NULL,
    type         ENUM('email','appel','sms','note','rencontre','rdv','autre') NOT NULL DEFAULT 'email',
    direction    ENUM('sortant','entrant') NOT NULL DEFAULT 'sortant',
    canal        VARCHAR(32)  NULL,
    destinataire VARCHAR(320) NULL,
    sujet        VARCHAR(255) NULL,
    corps        TEXT         NULL,
    resume       TEXT         NULL,
    date_interaction     DATETIME NULL,
    piece_jointe_file_id INT(11)  NULL,
    statut       ENUM('envoye','echec','brouillon') NULL DEFAULT NULL,
    meta         JSON         NULL,
    envoye_le    DATETIME     NULL,
    cree_le      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    supprime_le  DATETIME     NULL,
    INDEX idx_interaction_contact (app_id, contact_id, id),
    INDEX idx_interaction_owner   (app_id, user_id, id),
    CONSTRAINT fk_interaction_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    CONSTRAINT fk_interaction_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE,
    CONSTRAINT fk_interaction_piece_jointe
        FOREIGN KEY (piece_jointe_file_id) REFERENCES files(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- CRM — pipeline d'opportunités (Phase G-D)
-- Owner-strict, devise par défaut CAD, soft-delete `supprime_le`.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS opportunite (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id              VARCHAR(64)  NOT NULL DEFAULT 'puzzle',
    user_id             INT(11)      NOT NULL,
    contact_id          INT UNSIGNED NOT NULL,
    titre               VARCHAR(190) NOT NULL,
    etape               ENUM('prospect','qualifie','proposition','gagne','perdu')
                            NOT NULL DEFAULT 'prospect',
    montant             DECIMAL(12,2) NULL,
    devise              VARCHAR(8)   NOT NULL DEFAULT 'CAD',
    date_cloture_prevue DATE         NULL,
    notifications       JSON         NULL COMMENT 'Rappels de la clôture prévue ; NULL = défaut contact_followup (v2.22.0)',
    notes               TEXT         NULL,
    cree_le             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le              DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    supprime_le         DATETIME     NULL,
    INDEX idx_opportunite_owner   (app_id, user_id, supprime_le),
    INDEX idx_opportunite_contact (contact_id, supprime_le),
    INDEX idx_opportunite_etape   (app_id, user_id, etape, supprime_le),
    CONSTRAINT fk_opportunite_contact
        FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Notifications push web (VAPID) — Phase F
-- push_subscriptions    : un appareil abonné, unique par (owner_id, endpoint)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS push_subscriptions (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id       VARCHAR(64)  NOT NULL DEFAULT 'puzzle',
    owner_id     INT(11)      NOT NULL,
    endpoint     TEXT         NOT NULL,
    endpoint_hash CHAR(64)    NOT NULL COMMENT 'SHA-256 de endpoint — support de l''unicité (TEXT non indexable en entier)',
    p256dh       VARCHAR(255) NOT NULL,
    auth         VARCHAR(255) NOT NULL,
    device_label VARCHAR(190) NULL,
    kinds        JSON         NULL COMMENT 'Types acceptés par l''appareil ; NULL = les 4 types (v2.22.0)',
    quiet_from   TIME         NULL COMMENT 'Plage silencieuse propre à l''appareil (v2.22.0)',
    quiet_to     TIME         NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    last_seen_at DATETIME     NULL COMMENT 'Dernier envoi réussi vers cet endpoint',
    UNIQUE KEY uq_push_sub_owner_endpoint (owner_id, endpoint_hash),
    INDEX idx_push_sub_owner (app_id, owner_id),
    CONSTRAINT fk_push_sub_owner
        FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Rappels unifiés (v2.22.0, directive #487) : défauts par type, journal d'envoi
-- (notification_prefs, push_notification_log, email_notification_queue : supprimées en v2.26.0)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notification_defaults (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id             VARCHAR(64)  NOT NULL,
    owner_id           INT(11)      NOT NULL,
    kind               ENUM('event','recurring','task_due','contact_followup') NOT NULL,
    notifications      JSON         NOT NULL
                       COMMENT 'Liste [{type: EMAIL|DISPLAY, minutes_before}] ; délais dans 0,5,10,15,30,60,120,1440,2880',
    quiet_from         TIME         NULL COMMENT 'Plage silencieuse du type, fuseau de l''usager — vaut pour les deux canaux',
    quiet_to           TIME         NULL,
    show_entity_detail TINYINT(1)   NOT NULL DEFAULT 0
                       COMMENT 'Opt-in : titre réel (push et courriel) ; fiche chiffrée e2e toujours générique',
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_notif_defaults_owner_kind (owner_id, app_id, kind),
    CONSTRAINT fk_notif_defaults_owner
        FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reminder_log (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    app_id         VARCHAR(64)  NOT NULL,
    owner_id       INT(11)      NOT NULL,
    kind           ENUM('event','recurring','task_due','contact_followup') NOT NULL,
    entity_type    ENUM('event','todo','project_task','contact','opportunite') NOT NULL,
    entity_id      INT UNSIGNED NOT NULL,
    occurrence_key VARCHAR(64)  NOT NULL DEFAULT '-'
                   COMMENT 'Occurrence visée (date de récurrence, date de relance) ou ''-''',
    channel        ENUM('EMAIL','DISPLAY') NOT NULL,
    minutes_before INT UNSIGNED NOT NULL,
    device_id      INT UNSIGNED NOT NULL DEFAULT 0
                   COMMENT 'push_subscriptions.id ; 0 = courriel',
    due_at         DATETIME     NOT NULL COMMENT 'Échéance de l''élément, UTC',
    fire_at        DATETIME     NOT NULL COMMENT 'Moment prévu du rappel (due_at - minutes_before), UTC',
    sent_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status         ENUM('claimed','sent','failed','skipped') NOT NULL DEFAULT 'claimed',
    error          VARCHAR(255) NULL,
    UNIQUE KEY uq_reminder_log (owner_id, entity_type, entity_id, occurrence_key,
                                channel, minutes_before, device_id),
    INDEX idx_reminder_log_sent (app_id, owner_id, sent_at),
    INDEX idx_reminder_log_device (device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;
-- ============================================================
-- Fin migrations v2.11.0
-- ============================================================

-- ============================================================
-- Migrations v2.12.0
-- (docs/v-2-12-0/20260727_tenant_modules.sql,
--  docs/v-2-12-0/20260728_password_resets_attempts.sql    → intégrée dans `password_resets`
--  docs/v-2-12-0/20260729_email_verifications_attempts.sql → intégrée dans `email_verifications`
--  docs/v-2-12-0/20260802_suppression_compte_purge.sql)
-- ============================================================
SET foreign_key_checks = 0;

-- ------------------------------------------------------------
-- tenant_modules — registre des modules activables (gating par plan)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tenant_modules` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `app_id`          VARCHAR(64)     NOT NULL DEFAULT 'puzzle',
    `owner_id`        INT(11)         NULL,
    `group_id`        INT(11)         NULL,
    `module_key`      ENUM('projet','contacts','crm','ged','ia','caldav','booking','push_avance','assistant','mcp') NOT NULL,
    `enabled`         TINYINT(1)      NOT NULL DEFAULT 0,
    `quota_used`      INT(11)         NOT NULL DEFAULT 0,
    `quota_reset_at`  DATETIME        NULL,
    `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_owner_module` (`owner_id`, `module_key`),
    UNIQUE KEY `uq_group_module` (`group_id`, `module_key`),
    KEY `idx_app_owner` (`app_id`, `owner_id`),
    CONSTRAINT `fk_tenant_modules_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tenant_modules_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_tenant_modules_owner_xor_group`
        CHECK ((`owner_id` IS NULL) <> (`group_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- billing_archive — registres de facturation conservés ANONYMISÉS
-- après la purge physique d'un compte (Loi 25, obligation fiscale).
-- Aucune colonne identifiante : ni user_id, ni courriel, ni nom.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `billing_archive` (
    `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `app_id`                 VARCHAR(64)     NOT NULL,
    `stripe_customer_id`     VARCHAR(64)     NOT NULL,
    `stripe_subscription_id` VARCHAR(64)     NULL,
    `plan`                   VARCHAR(64)     NOT NULL,
    `status`                 ENUM('active','trialing','past_due','cancelled','expired') NOT NULL,
    `is_trial`               TINYINT(1)      NOT NULL DEFAULT 0,
    `trial_end`              DATETIME        NULL,
    `expires_at`             DATETIME        NULL,
    `cancel_at_period_end`   TINYINT(1)      NOT NULL DEFAULT 0,
    `subscribed_at`          DATETIME        NULL COMMENT 'stripe_subscriptions.created_at d''origine',
    `archived_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                             COMMENT 'Moment de la purge du compte',
    PRIMARY KEY (`id`),
    KEY `idx_ba_stripe_sub`  (`stripe_subscription_id`),
    KEY `idx_ba_stripe_cust` (`stripe_customer_id`),
    KEY `idx_ba_archived`    (`archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Registres de facturation anonymisés, conservés après purge de compte (obligation fiscale)';

SET foreign_key_checks = 1;
-- ============================================================
-- Fin migrations v2.12.0
-- ============================================================

-- ============================================================
-- Migrations v2.14.0 — chiffrement de bout en bout
-- ============================================================
-- Les colonnes enc_alg / enc_iv de calendar_journals et calendar_todos,
-- ainsi que enc_alg / enc_iv / enc_payload de contacts, sont intégrées
-- directement dans la définition de ces tables plus haut.
-- Seule la table user_e2e_keys est nouvelle.
--
-- Le chiffrement est fait entièrement côté client (PBKDF2-SHA256 pour la
-- dérivation, AES-GCM 256 pour le contenu). Le serveur stocke des octets
-- opaques : ni passphrase, ni code de secours, ni clé maîtresse en clair
-- ne transitent vers l'API.
--
-- ON DELETE CASCADE : la purge définitive d'un compte emporte la ligne.
-- AUCUNE autre opération serveur ne doit la supprimer — sans elle, tous les
-- contenus chiffrés de l'usager deviennent illisibles, définitivement.
-- ============================================================

CREATE TABLE IF NOT EXISTS user_e2e_keys (
    id                     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    owner_id               INT           NOT NULL
                           COMMENT 'Propriétaire de la clé — portée owner-strict',
    app_id                 VARCHAR(50)   NOT NULL
                           COMMENT "Application cliente, ex. 'cmemweb'. Toujours transmis, aucun défaut",
    kdf                    VARCHAR(32)   NOT NULL
                           COMMENT 'Fonction de dérivation, ex. PBKDF2-SHA256',
    kdf_salt               VARCHAR(64)   NOT NULL
                           COMMENT 'Sel base64 — public par conception, unique par usager',
    kdf_iterations         INT UNSIGNED  NOT NULL
                           COMMENT 'Nombre d''itérations, ex. 310000',
    wrapped_key_passphrase VARCHAR(4096) NOT NULL
                           COMMENT 'Clé maîtresse enveloppée par la passphrase, base64 opaque',
    wrapped_key_recovery   VARCHAR(4096) DEFAULT NULL
                           COMMENT 'Idem par le code de secours ; NULL si l''usager a refusé',
    verifier               VARCHAR(4096) NOT NULL
                           COMMENT 'Blob chiffré court, valide la passphrase sans toucher un journal',
    created_at             DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                           ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_user_e2e_keys_owner_app (owner_id, app_id),
    CONSTRAINT fk_user_e2e_keys_owner FOREIGN KEY (owner_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Métadonnées de clé e2e — blobs opaques, jamais déchiffrables par le serveur';

-- ============================================================
-- Fin migrations v2.14.0
-- ============================================================

-- ============================================================
-- Migrations v2.15.0 — rôles de jeu Traque + effacement occurrence
-- ============================================================
-- docs/v-2-15-0/20260804_traque_roles.sql : table orthogonale aux rôles
-- CMEM2 (ADMINISTRATEUR / UTILISATEUR) — un même users.id peut être joueur
-- (traque_players) et MJ ou admin du jeu. Toute vérification de rôle doit
-- filtrer revoked_at IS NULL.
--
-- docs/v-2-15-0/20260804_occurrence_modified_empty_to_null.sql : migration
-- de données uniquement (UPDATE), sans effet sur une installation neuve —
-- event_occurrences.modified_location / modified_description valent NULL
-- par défaut, donc non reproduite ici.
-- ============================================================

CREATE TABLE IF NOT EXISTS `traque_roles` (
  `id`         INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT(11) NOT NULL,
  `role`       ENUM('gm', 'traque_admin') NOT NULL,
  `granted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `granted_by` INT(11) NOT NULL,
  `revoked_at` DATETIME NULL,
  UNIQUE KEY `uq_user_role` (`user_id`, `role`),
  KEY `idx_traque_roles_granted_by` (`granted_by`),
  CONSTRAINT `fk_traque_roles_user`       FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_traque_roles_granted_by` FOREIGN KEY (`granted_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.15.0
-- ============================================================

-- ============================================================
-- Migrations v2.16.0 — module booking (facturation Stripe de groupe retirée en v2.21.0)
-- (docs/v-2-16-0/20260813_group_billing.sql, docs/v-2-16-0/20260813_booking_public.sql)
-- ============================================================

-- ------------------------------------------------------------
-- booking_pages / booking_slots — réservation publique par lien
-- Directive cmem_web 20260813_163000 (booking-public). tenant_modules.module_key
-- inclut déjà 'booking' depuis v2.12.0 — aucune migration d'ENUM nécessaire ici.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `booking_pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `owner_id` int(11) NOT NULL,
  `app_id` varchar(64) NOT NULL DEFAULT 'puzzle',
  `calendar_id` int(11) NOT NULL,
  `slug` varchar(128) NOT NULL,
  `duration_minutes` smallint(6) NOT NULL,
  `buffer_before_minutes` smallint(6) NOT NULL DEFAULT 0,
  `buffer_after_minutes` smallint(6) NOT NULL DEFAULT 0,
  `timezone` varchar(64) NOT NULL,
  `horizon_days` smallint(6) NOT NULL DEFAULT 30,
  `availability_windows` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL
    CHECK (json_valid(`availability_windows`)),
  `event_title_template` varchar(255) NOT NULL DEFAULT 'Rendez-vous : {guest_name}',
  `active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_pages_owner_app` (`owner_id`, `app_id`),
  UNIQUE KEY `uq_booking_pages_app_slug` (`app_id`, `slug`),
  KEY `idx_booking_pages_calendar` (`calendar_id`),
  CONSTRAINT `chk_booking_pages_horizon` CHECK (`horizon_days` <= 90),
  CONSTRAINT `fk_booking_pages_calendar` FOREIGN KEY (`calendar_id`)
    REFERENCES `calendars` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_slots` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_page_id` int(11) NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `reserved` tinyint(1) NOT NULL DEFAULT 0,
  `guest_name` varchar(255) DEFAULT NULL,
  `guest_email` varchar(255) DEFAULT NULL,
  `guest_timezone` varchar(64) DEFAULT NULL,
  `event_id` int(11) DEFAULT NULL,
  `cancel_token` varchar(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_slots_cancel_token` (`cancel_token`),
  KEY `idx_booking_slots_page_reserved_start` (`booking_page_id`, `reserved`, `start_datetime`),
  CONSTRAINT `fk_booking_slots_page` FOREIGN KEY (`booking_page_id`)
    REFERENCES `booking_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_booking_slots_event` FOREIGN KEY (`event_id`)
    REFERENCES `calendar_events` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.16.0
-- ============================================================

-- ============================================================
-- Migrations v2.17.0
-- ============================================================

-- ---------------------------------------------------------------------
-- Suivi du temps par tâche — sessions start/stop (D3)
-- Directive : 20260814_143000_cmem_web_vers_cmem2_API__time-tracking-sessions.md
-- Un seul minuteur actif à la fois par usager (contrainte posée en base via la
-- colonne générée active_user_id + index UNIQUE, pas seulement applicative).
-- `note` suit la convention e2e des VTODO : enc_alg/enc_iv nullable, opaque.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `time_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `todo_id` int(10) unsigned NOT NULL,
  `user_id` int(11) NOT NULL,
  `started_at` datetime NOT NULL,
  `ended_at` datetime DEFAULT NULL,
  `note` varchar(2000) DEFAULT NULL COMMENT 'Clair, ou base64 opaque si enc_alg renseigné',
  `enc_alg` varchar(32) DEFAULT NULL COMMENT 'Algorithme de chiffrement client, ex. AES-GCM-256. NULL = note en clair',
  `enc_iv` varchar(32) DEFAULT NULL COMMENT 'Vecteur d''initialisation base64. NULL = note en clair',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `active_user_id` int(11) GENERATED ALWAYS AS (if(`ended_at` is null,`user_id`,NULL)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_time_sessions_active_user` (`active_user_id`),
  KEY `idx_time_sessions_todo` (`todo_id`),
  KEY `idx_time_sessions_user` (`user_id`),
  CONSTRAINT `fk_time_sessions_todo` FOREIGN KEY (`todo_id`) REFERENCES `calendar_todos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_time_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.17.0
-- ============================================================

-- ============================================================
-- Migrations v2.18.0
-- ============================================================

-- ---------------------------------------------------------------------
-- Budget IA mensuel en dollars (plan accès sur approbation, Phase 1)
-- Une ligne par appel IA : réservée au coût maximal estimé avant l'appel,
-- ajustée au coût réel après. user_id en ON DELETE SET NULL : supprimer un
-- compte ne retire pas sa dépense du total global du mois.
-- users.ai_budget_usd_monthly est intégrée dans la définition de `users`.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_usage` (
  `id`            bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id`       int(11) DEFAULT NULL,
  `model`         varchar(64) NOT NULL,
  `feature`       varchar(32) NOT NULL DEFAULT 'summarize' COMMENT 'Usage IA : summarize | assistant',
  `input_tokens`  int(11) NOT NULL DEFAULT 0,
  `output_tokens` int(11) NOT NULL DEFAULT 0,
  `cost_usd`      decimal(12,6) NOT NULL DEFAULT 0.000000 COMMENT 'Coût en dollars US (estimé à la réservation, réel après l''appel)',
  `created_at`    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ai_usage_user_created` (`user_id`, `created_at`),
  KEY `idx_ai_usage_created` (`created_at`),
  CONSTRAINT `fk_ai_usage_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.18.0
-- ============================================================

-- ============================================================
-- Migrations v2.19.0
-- ============================================================

-- ---------------------------------------------------------------------
-- Accès sur approbation (plan #269, Phase 2)
-- users.access_status est intégrée dans la définition de `users`
-- (défaut 'pending' ; la migration a passé les comptes existants en 'approved').
-- access_invitations : liste blanche de courriels posée par un admin.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `access_invitations` (
  `id`            int(11) unsigned NOT NULL AUTO_INCREMENT,
  `email`         varchar(255) NOT NULL COMMENT 'Courriel invité, en minuscules',
  `invited_by`    int(11) DEFAULT NULL,
  `modules`       longtext DEFAULT NULL COMMENT 'JSON : codes de modules cochés à l''acceptation',
  `ai_budget_usd` decimal(10,2) DEFAULT NULL COMMENT 'Budget IA mensuel appliqué à l''acceptation (NULL = défaut)',
  `expires_at`    datetime NOT NULL,
  `accepted_at`   datetime DEFAULT NULL,
  `created_at`    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_access_invitations_email` (`email`),
  CONSTRAINT `fk_access_invitations_invited_by` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_access_invitations_modules` CHECK (`modules` IS NULL OR json_valid(`modules`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Modules cochés par personne (plan #269, Phase 3)
-- Un module « disponible » = une ligne ici (remplace le plan).
-- Les grants des comptes existants sont dérivés par la migration
-- 20261109_user_module_grants.sql (aucune donnée dans ce fichier DDL).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_module_grants` (
  `user_id`    int(11) NOT NULL,
  `module_key` enum('projet','contacts','crm','ged','ia','caldav','booking','push_avance','assistant','mcp') NOT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `granted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`, `module_key`),
  KEY `idx_umg_granted_by` (`granted_by`),
  CONSTRAINT `fk_umg_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_umg_granted_by` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.19.0
-- ============================================================

-- ============================================================
-- Migrations v2.20.0
-- ============================================================

-- ---------------------------------------------------------------------
-- Caps de ressources à trois niveaux (plan #269, Phase 3 bis, #293)
-- Défaut : src/access/Config/ResourceCaps.php ; surcharge par groupe
-- (max_group_members) puis par utilisateur (autres clés).
-- Présence d'une ligne = surcharge ; `value` NULL = illimité explicite.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_resource_caps` (
  `user_id`    int(11) NOT NULL,
  `cap_key`    varchar(64) NOT NULL,
  `value`      int(11) DEFAULT NULL,
  `set_by`     int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`, `cap_key`),
  KEY `idx_urc_set_by` (`set_by`),
  CONSTRAINT `fk_urc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_urc_set_by` FOREIGN KEY (`set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `group_resource_caps` (
  `group_id`   int(11) NOT NULL,
  `cap_key`    varchar(64) NOT NULL,
  `value`      int(11) DEFAULT NULL,
  `set_by`     int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`group_id`, `cap_key`),
  KEY `idx_grc_set_by` (`set_by`),
  CONSTRAINT `fk_grc_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_grc_set_by` FOREIGN KEY (`set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.20.0
-- ============================================================

-- ============================================================
-- Migrations v2.23.0
-- ============================================================

-- ---------------------------------------------------------------------
-- Module Assistant (tâche cmem #515) — 20261114_module_assistant.sql
-- La clé `assistant` des ENUM module_key et ai_usage.feature sont intégrées
-- dans les définitions de `tenant_modules`, `user_module_grants` et `ai_usage`.
-- ---------------------------------------------------------------------

-- Consentement explicite (Loi 25) avant tout envoi de données à Claude.
-- Une ligne par usager ; revoked_at non NULL = consentement retiré.
CREATE TABLE IF NOT EXISTS `assistant_consents` (
  `user_id`       int(11) NOT NULL,
  `version`       varchar(16) NOT NULL DEFAULT '1' COMMENT 'Version du texte de consentement acceptée',
  `consented_at`  datetime NOT NULL DEFAULT current_timestamp(),
  `revoked_at`    datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_assistant_consents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `assistant_conversations` (
  `id`          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id`     int(11) NOT NULL,
  `title`       varchar(255) DEFAULT NULL,
  `created_at`  datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at`  datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_assistant_conv_user_updated` (`user_id`, `updated_at`),
  CONSTRAINT `fk_assistant_conv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique affichable : texte de l'usager et réponse finale de l'assistant
-- (les blocs d'outils d'un tour ne sont pas rejoués ; les actions sont dans assistant_actions).
CREATE TABLE IF NOT EXISTS `assistant_messages` (
  `id`               bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id`  bigint(20) unsigned NOT NULL,
  `role`             enum('user','assistant') NOT NULL,
  `content`          mediumtext NOT NULL,
  `created_at`       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_assistant_msg_conv` (`conversation_id`, `id`),
  CONSTRAINT `fk_assistant_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `assistant_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des actions effectuées (ou proposées) par l'assistant.
-- PENDING = en attente de confirmation de l'usager (suppressions) ;
-- DONE = exécutée directement ; CONFIRMED / REJECTED = issue d'une PENDING ; FAILED = erreur.
CREATE TABLE IF NOT EXISTS `assistant_actions` (
  `id`               bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id`          int(11) NOT NULL,
  `conversation_id`  bigint(20) unsigned DEFAULT NULL,
  `tool`             varchar(64) NOT NULL,
  `input`            longtext DEFAULT NULL COMMENT 'JSON : entrée de l''outil',
  `result`           longtext DEFAULT NULL COMMENT 'JSON : résultat',
  `status`           enum('DONE','PENDING','CONFIRMED','REJECTED','FAILED') NOT NULL,
  `created_at`       datetime NOT NULL DEFAULT current_timestamp(),
  `resolved_at`      datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_assistant_actions_user_status` (`user_id`, `status`),
  KEY `idx_assistant_actions_conv` (`conversation_id`),
  CONSTRAINT `fk_assistant_actions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assistant_actions_conv` FOREIGN KEY (`conversation_id`) REFERENCES `assistant_conversations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_assistant_actions_input` CHECK (`input` IS NULL OR json_valid(`input`)),
  CONSTRAINT `chk_assistant_actions_result` CHECK (`result` IS NULL OR json_valid(`result`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.23.0
-- ============================================================

-- ============================================================
-- Migrations v2.24.0 — SMTP par usager (module Assistant, #252-#254)
-- Mot de passe chiffré sodium_crypto_secretbox (clé SMTP_ENCRYPTION_KEY), base64(nonce || chiffré).
-- ============================================================
CREATE TABLE IF NOT EXISTS `user_smtp_settings` (
  `user_id`      int(11) NOT NULL,
  `host`         varchar(255) NOT NULL,
  `port`         smallint(5) unsigned NOT NULL,
  `encryption`   enum('tls','ssl','none') NOT NULL DEFAULT 'tls' COMMENT 'tls = STARTTLS, ssl = TLS implicite',
  `username`     varchar(255) NOT NULL DEFAULT '',
  `password_enc` text NOT NULL COMMENT 'base64(nonce || secretbox) — clé SMTP_ENCRYPTION_KEY',
  `from_email`   varchar(255) NOT NULL,
  `from_name`    varchar(255) NOT NULL DEFAULT '',
  `verified_at`  datetime DEFAULT NULL COMMENT 'Dernier POST /assistant/smtp/test réussi sur ces paramètres',
  `created_at`   datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at`   datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_smtp_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.24.0
-- ============================================================

-- ============================================================
-- Migrations v2.25.0 — plugin jesaisquand (directives #524 et #526)
-- users.id / files.id sont INT(11) signés : colonnes de référence signées aussi.
-- ============================================================
CREATE TABLE IF NOT EXISTS `jsq_paquets` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `slug`        VARCHAR(64)  NOT NULL,
  `titre`       VARCHAR(255) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `source`      VARCHAR(255) DEFAULT NULL,
  `owner_id`    INT(11)      DEFAULT NULL,
  `public`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jsq_paquets_slug` (`slug`),
  KEY `idx_jsq_paquets_owner` (`owner_id`),
  CONSTRAINT `fk_jsq_paquets_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- uid = identifiant texte de la carte côté client (ex. « histoire-quebec-012 »)
CREATE TABLE IF NOT EXISTS `jsq_cartes` (
  `id`            INT(11)      NOT NULL AUTO_INCREMENT,
  `paquet_id`     INT(11)      NOT NULL,
  `uid`           VARCHAR(100) NOT NULL,
  `ordre`         INT(11)      NOT NULL DEFAULT 0,
  `titre`         VARCHAR(255) NOT NULL,
  `annee`         INT(11)      NOT NULL,
  `mois`          TINYINT(4)   DEFAULT NULL,
  `jour`          TINYINT(4)   DEFAULT NULL,
  `date_texte`    VARCHAR(100) DEFAULT NULL,
  `periode`       VARCHAR(100) DEFAULT NULL,
  `approx`        TINYINT(1)   NOT NULL DEFAULT 0,
  `essentiel`     TINYINT(1)   NOT NULL DEFAULT 0,
  `categorie`     VARCHAR(100) DEFAULT NULL,
  `description`   TEXT         DEFAULT NULL,
  `image_url`     VARCHAR(500) DEFAULT NULL,
  `image_file_id` INT(11)      DEFAULT NULL,
  `image_source`  VARCHAR(500) DEFAULT NULL,
  `credit`        VARCHAR(500) DEFAULT NULL,
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jsq_cartes_paquet_uid` (`paquet_id`, `uid`),
  KEY `idx_jsq_cartes_file` (`image_file_id`),
  CONSTRAINT `fk_jsq_cartes_paquet` FOREIGN KEY (`paquet_id`) REFERENCES `jsq_paquets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jsq_cartes_file` FOREIGN KEY (`image_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des modifications admin (#526) : qui, quand, ancienne et nouvelle valeur.
-- user_id sans clé étrangère : l'historique survit à la suppression du compte.
CREATE TABLE IF NOT EXISTS `jsq_cartes_journal` (
  `id`         INT(11)   NOT NULL AUTO_INCREMENT,
  `carte_id`   INT(11)   NOT NULL,
  `user_id`    INT(11)   DEFAULT NULL,
  `ancien`     JSON      NOT NULL,
  `nouveau`    JSON      NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_jsq_journal_carte` (`carte_id`),
  CONSTRAINT `fk_jsq_journal_carte` FOREIGN KEY (`carte_id`) REFERENCES `jsq_cartes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- frise / pioche : listes JSON d'ids jsq_cartes.id (frise triée, pioche mélangée)
CREATE TABLE IF NOT EXISTS `jsq_parties` (
  `id`             INT(11)    NOT NULL AUTO_INCREMENT,
  `code`           CHAR(6)    NOT NULL,
  `paquet_id`      INT(11)    NOT NULL,
  `statut`         ENUM('attente','en_cours','terminee','expiree') NOT NULL DEFAULT 'attente',
  `taille_main`    TINYINT(4) NOT NULL DEFAULT 4,
  `tour_joueur_id` INT(11)    DEFAULT NULL,
  `version`        INT(11)    NOT NULL DEFAULT 1,
  `frise`          JSON       DEFAULT NULL,
  `pioche`         JSON       DEFAULT NULL,
  `created_at`     TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jsq_parties_code` (`code`),
  KEY `idx_jsq_parties_maj` (`statut`, `updated_at`),
  CONSTRAINT `fk_jsq_parties_paquet` FOREIGN KEY (`paquet_id`) REFERENCES `jsq_paquets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- jeton_hash = SHA-256 du jeton joueur (le jeton clair n'est jamais stocké)
-- main = liste JSON d'ids jsq_cartes.id ; ordre 1 = créateur du salon
CREATE TABLE IF NOT EXISTS `jsq_joueurs` (
  `id`         INT(11)     NOT NULL AUTO_INCREMENT,
  `partie_id`  INT(11)     NOT NULL,
  `user_id`    INT(11)     DEFAULT NULL,
  `pseudo`     VARCHAR(40) NOT NULL,
  `jeton_hash` CHAR(64)    NOT NULL,
  `ordre`      TINYINT(4)  NOT NULL,
  `main`       JSON        DEFAULT NULL,
  `gagnant`    TINYINT(1)  NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jsq_joueurs_jeton` (`jeton_hash`),
  UNIQUE KEY `uq_jsq_joueurs_ordre` (`partie_id`, `ordre`),
  KEY `idx_jsq_joueurs_user` (`user_id`),
  CONSTRAINT `fk_jsq_joueurs_partie` FOREIGN KEY (`partie_id`) REFERENCES `jsq_parties` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jsq_joueurs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `jsq_coups` (
  `id`            INT(11)    NOT NULL AUTO_INCREMENT,
  `partie_id`     INT(11)    NOT NULL,
  `joueur_id`     INT(11)    NOT NULL,
  `carte_id`      INT(11)    NOT NULL,
  `index_demande` INT(11)    NOT NULL,
  `index_final`   INT(11)    NOT NULL,
  `correct`       TINYINT(1) NOT NULL,
  `penalite_carte_id` INT(11) DEFAULT NULL,
  `created_at`    TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_jsq_coups_partie` (`partie_id`, `id`),
  CONSTRAINT `fk_jsq_coups_partie` FOREIGN KEY (`partie_id`) REFERENCES `jsq_parties` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jsq_coups_joueur` FOREIGN KEY (`joueur_id`) REFERENCES `jsq_joueurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.25.0
-- ============================================================

-- ============================================================
-- Migrations v2.30.0 — résumé quotidien (#589), app_words (#600),
-- carte_ouverte (#595, #613, #625)
-- ============================================================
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

CREATE TABLE IF NOT EXISTS `app_words` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `app_id`             VARCHAR(32)  NOT NULL,
  `lang`               CHAR(2)      NOT NULL,
  `word`               VARCHAR(7)   NOT NULL,
  `added_by_device_id` CHAR(36)     NULL,
  `added_by_user_id`   INT          NULL,
  `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `removed_at`         DATETIME     NULL,
  `removed_by_user_id` INT          NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_app_words` (`app_id`, `lang`, `word`),
  KEY `idx_app_words_added_by_user` (`added_by_user_id`),
  CONSTRAINT `fk_app_words_added_by_user` FOREIGN KEY (`added_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_app_words_removed_by_user` FOREIGN KEY (`removed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_couches` (
  `id`             varchar(40)  NOT NULL,
  `titre`          varchar(255) NOT NULL,
  `producteur`     varchar(255) DEFAULT NULL,
  `source`         varchar(255) DEFAULT NULL,
  `licence`        varchar(80)  DEFAULT NULL,
  `licence_url`    varchar(500) DEFAULT NULL,
  `millesime`      smallint(6)  DEFAULT NULL,
  `date_donnee`    date         DEFAULT NULL,
  `date_ingestion` date         DEFAULT NULL,
  `lien_officiel`  varchar(500) DEFAULT NULL,
  `sources_liees`  longtext     CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`sources_liees`)),
  `ordre`          smallint(6)  NOT NULL DEFAULT 0 COMMENT 'Ordre dans couches.json',
  `updated_at`     datetime     NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_municipalites` (
  `code`          varchar(10) NOT NULL COMMENT 'Code géographique MAMH (ex. 64015)',
  `emprise`       geometry    NOT NULL,
  `emprise_type`  enum('limite','rectangle') NOT NULL DEFAULT 'rectangle'
                  COMMENT 'limite = polygone officiel fourni, rectangle = englobant des objets',
  `imported_at`   datetime    NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`code`),
  SPATIAL KEY `sp_carte_municipalites_emprise` (`emprise`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_couche_municipalite` (
  `couche_id`      varchar(40) NOT NULL,
  `municipalite`   varchar(10) NOT NULL,
  `nb_objets`      int(11)     DEFAULT NULL COMMENT 'NULL = couche non géographique (ex. rôle en PMTiles)',
  `date_ingestion` date        DEFAULT NULL,
  PRIMARY KEY (`couche_id`, `municipalite`),
  KEY `idx_carte_cm_municipalite` (`municipalite`),
  CONSTRAINT `fk_carte_cm_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_carte_cm_municipalite` FOREIGN KEY (`municipalite`) REFERENCES `carte_municipalites` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_objets` (
  `id`           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `couche_id`    varchar(40) NOT NULL,
  `municipalite` varchar(10) NOT NULL,
  `geom`         geometry    NOT NULL,
  `min_lon`      double      DEFAULT NULL COMMENT 'Rectangle englobant de geom (WGS84)',
  `min_lat`      double      DEFAULT NULL,
  `max_lon`      double      DEFAULT NULL,
  `max_lat`      double      DEFAULT NULL,
  `proprietes`   longtext    CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`proprietes`)),
  PRIMARY KEY (`id`),
  KEY `idx_carte_objets_bbox` (`couche_id`, `municipalite`, `min_lat`, `max_lat`, `min_lon`, `max_lon`),
  SPATIAL KEY `sp_carte_objets_geom` (`geom`),
  CONSTRAINT `fk_carte_objets_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_carte_objets_municipalite` FOREIGN KEY (`municipalite`) REFERENCES `carte_municipalites` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_services` (
  `id`        bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `couche_id` varchar(40)  NOT NULL COMMENT 'ecoles | sante | epiceries',
  `ext_id`    varchar(64)  DEFAULT NULL COMMENT 'Identifiant source (MEQ, MSSS, OSM)',
  `cat`       varchar(20)  NOT NULL COMMENT 'primaire, secondaire, urgence, clsc, epicerie',
  `langue`    char(2)      DEFAULT NULL COMMENT 'fr | en (écoles seulement)',
  `nom`       varchar(255) NOT NULL,
  `adresse`   varchar(500) DEFAULT NULL,
  `lon`       double       NOT NULL,
  `lat`       double       NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_carte_services_couche_lat` (`couche_id`, `lat`),
  CONSTRAINT `fk_carte_services_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.30.0
-- ============================================================

-- ============================================================
-- Migrations v2.31.0 — carte_ouverte : limites administratives (#652),
-- travaux routiers et projets du PQI (#670)
-- ============================================================
CREATE TABLE IF NOT EXISTS `carte_limites` (
  `id`        bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `couche_id` varchar(40)  NOT NULL COMMENT 'regions | mrc | municipalites | css_fr | css_en',
  `code`      varchar(20)  NOT NULL COMMENT 'Code officiel (RES_CO_REG, MRS_CO_MRC, MUS_CO_GEO, CD_CS_FRA/ANG/STA)',
  `nom`       varchar(255) NOT NULL,
  `geom`      geometry     NOT NULL COMMENT 'Un polygone, WGS84 (X = longitude)',
  `min_lon`   double       NOT NULL COMMENT 'Rectangle englobant de geom',
  `min_lat`   double       NOT NULL,
  `max_lon`   double       NOT NULL,
  `max_lat`   double       NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_carte_limites_bbox` (`couche_id`, `min_lat`, `max_lat`, `min_lon`, `max_lon`),
  KEY `idx_carte_limites_code` (`couche_id`, `code`),
  SPATIAL KEY `sp_carte_limites_geom` (`geom`),
  CONSTRAINT `fk_carte_limites_couche` FOREIGN KEY (`couche_id`) REFERENCES `carte_couches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_chantiers` (
  `id`           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `source`       varchar(30)  NOT NULL COMMENT 'mtmd | montreal | quebec | laval | saguenay | trois_rivieres',
  `source_id`    varchar(100) NOT NULL COMMENT 'Identifiant du producteur (Laval : empreinte stable)',
  `nature`       varchar(500) DEFAULT NULL,
  `entrave`      varchar(255) DEFAULT NULL,
  `localisation` varchar(500) DEFAULT NULL,
  `debut`        datetime     DEFAULT NULL COMMENT 'UTC',
  `fin`          datetime     DEFAULT NULL COMMENT 'UTC, NULL = indéterminée',
  `maj`          datetime     DEFAULT NULL COMMENT 'Date de la donnée du producteur, UTC',
  `geometrie`    longtext     CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'GeoJSON WGS84 simplifié' CHECK (json_valid(`geometrie`)),
  `min_lon`      double       NOT NULL COMMENT 'Rectangle englobant de geometrie',
  `min_lat`      double       NOT NULL,
  `max_lon`      double       NOT NULL,
  `max_lat`      double       NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_carte_chantiers_source` (`source`, `source_id`),
  KEY `idx_carte_chantiers_bbox` (`min_lat`, `max_lat`, `min_lon`, `max_lon`),
  KEY `idx_carte_chantiers_fin` (`fin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_pqi_projets` (
  `no`              varchar(20)   NOT NULL COMMENT 'no_projet du tableau de bord',
  `nom`             varchar(500)  NOT NULL,
  `etat`            varchar(50)   NOT NULL COMMENT 'En réalisation | En planification | À l''étude (En service exclu)',
  `secteur`         varchar(255)  DEFAULT NULL,
  `nature`          varchar(255)  DEFAULT NULL,
  `cout_total_m`    decimal(10,2) DEFAULT NULL COMMENT 'M$',
  `mise_en_service` varchar(50)   DEFAULT NULL COMMENT 'Texte du producteur, ex. « Septembre 2031 »',
  `organisme`       varchar(255)  DEFAULT NULL,
  `localisation`    varchar(255)  DEFAULT NULL COMMENT 'Texte du producteur',
  PRIMARY KEY (`no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_pqi_lieux` (
  `no`   varchar(20)  NOT NULL,
  `lieu` varchar(255) NOT NULL COMMENT 'Nom de municipalité normalisé (sans accents, minuscules), alias résolus',
  PRIMARY KEY (`no`, `lieu`),
  KEY `idx_carte_pqi_lieux_lieu` (`lieu`),
  CONSTRAINT `fk_carte_pqi_lieux_projet` FOREIGN KEY (`no`) REFERENCES `carte_pqi_projets` (`no`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carte_travaux_sources` (
  `source`             varchar(30)  NOT NULL COMMENT 'Identifiant de source (mtmd … pqi)',
  `derniere_reussite`  datetime     DEFAULT NULL COMMENT 'Dernière ingestion réussie, UTC',
  `derniere_tentative` datetime     DEFAULT NULL COMMENT 'UTC',
  `derniere_erreur`    varchar(500) DEFAULT NULL COMMENT 'NULL après une réussite',
  `date_donnee`        date         DEFAULT NULL COMMENT 'Date de la donnée (dernière réussite, PQI : date du tableau de bord)',
  `nb`                 int(11)      DEFAULT NULL COMMENT 'Éléments gardés à la dernière réussite',
  PRIMARY KEY (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.31.0
-- ============================================================

-- ============================================================
-- Migrations v2.32.0 — pomo : support et synchronisation de la PWA Pomodoro (#690)
-- ============================================================
CREATE TABLE IF NOT EXISTS `pomo_sessions` (
    `id`               CHAR(36)    NOT NULL COMMENT 'UUID v4 généré par le client',
    `user_id`          INT(11)     NOT NULL,
    `task_id`          CHAR(36)    NULL COMMENT 'UUID de pomo_tasks.id (sans FK : ordre de synchro libre)',
    `cmem_task_key`    VARCHAR(32) NULL DEFAULT NULL COMMENT 'Tache cmemweb liee : project:<id> ou todo:<id>. NULL = non liee',
    `planned_duration` INT         NOT NULL DEFAULT 0 COMMENT 'secondes',
    `actual_duration`  INT         NOT NULL DEFAULT 0 COMMENT 'secondes',
    `completed`        TINYINT(1)  NOT NULL DEFAULT 0,
    `interruptions`    INT         NOT NULL DEFAULT 0,
    `started_at`       DATETIME    NOT NULL,
    `ended_at`         DATETIME    NULL,
    `status`           VARCHAR(32) NOT NULL DEFAULT '',
    `updated_at`       DATETIME    NOT NULL,
    `deleted_at`       DATETIME    NULL COMMENT 'Tombstone (DELETE)',
    PRIMARY KEY (`id`),
    KEY `idx_pomo_sessions_delta` (`user_id`, `updated_at`),
    CONSTRAINT `fk_pomo_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pomo_tasks` (
    `id`                  CHAR(36)     NOT NULL COMMENT 'UUID v4 généré par le client',
    `user_id`             INT(11)      NOT NULL,
    `title`               VARCHAR(255) NOT NULL,
    `description`         TEXT         NULL,
    `priority`            TINYINT      NOT NULL DEFAULT 2 COMMENT '1-3',
    `estimated_pomodoros` INT          NOT NULL DEFAULT 1,
    `completed_pomodoros` INT          NOT NULL DEFAULT 0,
    `status`              ENUM('todo','in_progress','done') NOT NULL DEFAULT 'todo',
    `order_index`         INT          NOT NULL DEFAULT 0,
    `created_at`          DATETIME     NOT NULL COMMENT 'Date de création côté client',
    `completed_at`        DATETIME     NULL,
    `cmem_project_id`     INT UNSIGNED NULL DEFAULT NULL COMMENT 'projets.id cmemweb (sans FK)',
    `cmem_task_id`        INT UNSIGNED NULL DEFAULT NULL COMMENT 'projets tasks.id cmemweb (sans FK)',
    `cmem_calendar_id`    INT UNSIGNED NULL DEFAULT NULL COMMENT 'calendars.id cmemweb (sans FK)',
    `updated_at`          DATETIME     NOT NULL,
    `deleted_at`          DATETIME     NULL COMMENT 'Tombstone (DELETE)',
    PRIMARY KEY (`id`),
    KEY `idx_pomo_tasks_delta` (`user_id`, `updated_at`),
    CONSTRAINT `fk_pomo_tasks_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pomo_settings` (
    `user_id`    INT(11)  NOT NULL,
    `settings`   LONGTEXT NOT NULL COMMENT 'Document JSON opaque pour le serveur',
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `fk_pomo_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Fin migrations v2.32.0
-- ============================================================

-- ============================================================
-- Migrations v2.33.0 — support commun à toutes les applications JdB (#743)
-- (pomo_support_requests, créée en v2.32.0, est supprimée en v2.36.0 : directive #758)
-- ============================================================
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

-- ============================================================
-- Fin migrations v2.33.0
-- ============================================================

-- ============================================================
-- Migrations v2.34.0 — serveur MCP (OAuth 2.1, journal) (#718, #727)
-- et visibilité des calendriers par usager (#755)
-- ============================================================
CREATE TABLE IF NOT EXISTS `oauth_clients` (
  `id`                          int(10) unsigned NOT NULL AUTO_INCREMENT,
  `client_id`                   varchar(64) NOT NULL,
  `client_secret_hash`          char(64) DEFAULT NULL COMMENT 'SHA-256, NULL = client public (token_endpoint_auth_method none)',
  `client_name`                 varchar(255) DEFAULT NULL,
  `redirect_uris`               longtext NOT NULL COMMENT 'JSON : URL de retour acceptées (liste fermée)',
  `token_endpoint_auth_method`  varchar(32) NOT NULL DEFAULT 'none',
  `created_at`                  datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at`                datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_clients_client_id` (`client_id`),
  CONSTRAINT `chk_oauth_clients_redirect_uris` CHECK (json_valid(`redirect_uris`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oauth_auth_codes` (
  `code_hash`       char(64) NOT NULL,
  `client_id`       varchar(64) NOT NULL,
  `user_id`         int(11) NOT NULL,
  `redirect_uri`    varchar(2048) NOT NULL,
  `code_challenge`  varchar(128) NOT NULL,
  `scope`           varchar(255) NOT NULL,
  `resource`        varchar(2048) DEFAULT NULL,
  `family_id`       char(32) NOT NULL COMMENT 'Famille des jetons émis avec ce code',
  `expires_at`      datetime NOT NULL,
  `used_at`         datetime DEFAULT NULL,
  `created_at`      datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`code_hash`),
  KEY `idx_oauth_codes_expires` (`expires_at`),
  CONSTRAINT `fk_oauth_codes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oauth_codes_client` FOREIGN KEY (`client_id`) REFERENCES `oauth_clients` (`client_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oauth_tokens` (
  `id`            bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `token_hash`    char(64) NOT NULL,
  `kind`          enum('access','refresh') NOT NULL,
  `family_id`     char(32) NOT NULL,
  `client_id`     varchar(64) NOT NULL,
  `user_id`       int(11) NOT NULL,
  `scope`         varchar(255) NOT NULL,
  `resource`      varchar(2048) DEFAULT NULL,
  `expires_at`    datetime NOT NULL,
  `rotated_at`    datetime DEFAULT NULL COMMENT 'Rafraîchissement : déjà échangé (réutilisation = vol présumé)',
  `revoked_at`    datetime DEFAULT NULL,
  `created_at`    datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at`  datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_tokens_hash` (`token_hash`),
  KEY `idx_oauth_tokens_family` (`family_id`),
  KEY `idx_oauth_tokens_user_client` (`user_id`, `client_id`),
  KEY `idx_oauth_tokens_expires` (`expires_at`),
  CONSTRAINT `fk_oauth_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oauth_tokens_client` FOREIGN KEY (`client_id`) REFERENCES `oauth_clients` (`client_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mcp_audit` (
  `id`          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id`     int(11) NOT NULL,
  `client_id`   varchar(64) DEFAULT NULL COMMENT 'NULL = JWT de dev',
  `tool`        varchar(64) NOT NULL,
  `target_ids`  longtext DEFAULT NULL COMMENT 'JSON : identifiants touchés, jamais le contenu',
  `status`      enum('DONE','FAILED') NOT NULL,
  `created_at`  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mcp_audit_user_created` (`user_id`, `created_at`),
  CONSTRAINT `fk_mcp_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_mcp_audit_target_ids` CHECK (`target_ids` IS NULL OR json_valid(`target_ids`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- ============================================================
-- Fin migrations v2.34.0
-- ============================================================
