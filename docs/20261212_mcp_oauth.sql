-- =====================================================================
-- Serveur MCP — phase 2 : OAuth 2.1 pour Claude (tâche cmem #718, sous-tâche #719)
-- Plan docs/PLAN_mcp_cmemweb.md, § « Authentification OAuth », constats B8, B9, B13.
--
-- oauth_clients     clients enregistrés par DCR (RFC 7591), sans usager : une même
--                   instance de Claude sert plusieurs usagers.
-- oauth_auth_codes  codes d'autorisation à usage unique (10 min), PKCE S256.
-- oauth_tokens      jetons d'accès (1 h) et de rafraîchissement (30 j, rotatifs) ;
--                   family_id relie les jetons issus d'une même autorisation (réutilisation
--                   d'un ancien jeton de rafraîchissement → toute la famille révoquée).
-- mcp_audit         journal des appels d'outils en écriture (alimenté en phase 3).
--
-- Seules les empreintes SHA-256 des codes et jetons sont stockées.
-- FK : users.id est int(11) SIGNÉ — les colonnes user_id restent int(11) signées (errno 150 sinon).
-- Suppression du compte : cascade sur codes, jetons et audit (B8). Purge des expirés :
-- src/cron/cleanup.php (B9). Idempotent (IF NOT EXISTS).
-- =====================================================================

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
