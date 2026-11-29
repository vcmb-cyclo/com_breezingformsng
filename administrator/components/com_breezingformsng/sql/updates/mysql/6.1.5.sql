-- Persistent integration outbox. These tables are additive and deliberately
-- have no foreign keys: actions and historical form/submission records can be
-- removed independently while execution history remains auditable.

CREATE TABLE IF NOT EXISTS `#__facileforms_integration_actions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `connector_id` varchar(191) NOT NULL,
  `event_name` varchar(64) NOT NULL,
  `published` tinyint unsigned NOT NULL DEFAULT 0,
  `ordering` int NOT NULL DEFAULT 0,
  `conditions_json` longtext NOT NULL,
  `configuration_json` longtext NOT NULL,
  `created_at` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified_at` datetime DEFAULT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  `checked_out` int unsigned DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_form_event_published_ordering` (`form_id`, `event_name`, `published`, `ordering`),
  KEY `idx_checkout` (`checked_out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__facileforms_integration_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` char(36) NOT NULL,
  `event_name` varchar(64) NOT NULL,
  `schema_version` varchar(32) NOT NULL,
  `form_id` int unsigned NOT NULL,
  `submission_id` int unsigned NOT NULL,
  `payload_json` longtext NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` datetime NOT NULL,
  `locked_until` datetime DEFAULT NULL,
  `lock_token` char(36) DEFAULT NULL,
  `last_error_code` varchar(64) NOT NULL DEFAULT '',
  `last_error_message` varchar(1024) NOT NULL DEFAULT '',
  `occurred_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_event_uuid` (`event_id`),
  UNIQUE KEY `uniq_idempotency` (`event_name`, `form_id`, `submission_id`, `schema_version`),
  KEY `idx_worker_claim` (`status`, `next_attempt_at`, `locked_until`, `id`),
  KEY `idx_submission` (`submission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__facileforms_integration_executions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` bigint unsigned NOT NULL,
  `action_id` int unsigned NOT NULL,
  `attempt` int unsigned NOT NULL,
  `status` varchar(16) NOT NULL,
  `started_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `http_status` smallint unsigned DEFAULT NULL,
  `error_category` varchar(64) NOT NULL DEFAULT '',
  `error_code` varchar(64) NOT NULL DEFAULT '',
  `error_message` varchar(1024) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_event_action_attempt` (`event_id`, `action_id`, `attempt`),
  KEY `idx_action_started` (`action_id`, `started_at`),
  KEY `idx_status_started` (`status`, `started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
