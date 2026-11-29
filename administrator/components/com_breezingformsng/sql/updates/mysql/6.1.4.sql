CREATE TABLE IF NOT EXISTS `#__facileforms_migrations` (
  `migration_id` varchar(191) NOT NULL,
  `version` varchar(64) NOT NULL,
  `description` varchar(255) NOT NULL,
  `status` varchar(16) NOT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `error_class` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`migration_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__facileforms_migration_context` (
  `id` tinyint unsigned NOT NULL,
  `source_version` varchar(64) DEFAULT NULL,
  `target_version` varchar(64) NOT NULL,
  `install_type` varchar(16) NOT NULL,
  `status` varchar(16) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
