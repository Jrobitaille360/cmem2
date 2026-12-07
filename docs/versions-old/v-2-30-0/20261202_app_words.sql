-- Migration 2026-12-02 — plugin app_words : liste partagée des mots validés (directive XMGame #600)
--
-- Une ligne par (application, langue, mot). Le mot est stocké normalisé : A-Z sans accents,
-- 5 à 7 lettres. removed_at non nul = mot retiré par un admin (bloqué : un nouvel ajout est
-- refusé en WORD_REMOVED) ; l'effacement définitif (DELETE ?purge=1) supprime la ligne.
--
-- added_by_user_id / removed_by_user_id : users.id est INT signé (FK errno 150 sinon).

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
