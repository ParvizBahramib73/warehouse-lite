CREATE TABLE `plans` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` VARCHAR(50) NOT NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `limits_json` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_plan_version` (`code`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `subscriptions` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `plan_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` ENUM('trial','paid','gift') NOT NULL,
  `starts_at` DATETIME(6) NOT NULL,
  `ends_at` DATETIME(6) NULL,
  `revoked_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_subscriptions_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_subscriptions_36d558f03` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`),
  CHECK (`ends_at` IS NULL OR `ends_at` > `starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tenant_entitlement` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `subscription_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` ENUM('active','expired','revoked') NOT NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `fk_tenant_entitlement_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_tenant_entitlement_f0600f0d5` FOREIGN KEY (`tenant_id`,`subscription_id`) REFERENCES `subscriptions` (`tenant_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `subscription_events` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `subscription_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_type` VARCHAR(50) NOT NULL,
  `provider` VARCHAR(60) NULL,
  `provider_event_id` VARCHAR(190) NULL,
  `details_json` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_subscription_events_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_subscription_events_f0600f0d5` FOREIGN KEY (`tenant_id`,`subscription_id`) REFERENCES `subscriptions` (`tenant_id`,`id`),
  CONSTRAINT `fk_subscription_events_fa373d8b2` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`),
  UNIQUE KEY `uq_provider_event` (`provider`,`provider_event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `trial_claims` (
  `verified_identity_digest` BINARY(32) NOT NULL,
  `trial_type` VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `claimed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`verified_identity_digest`,`trial_type`),
  CONSTRAINT `fk_trial_claims_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_trial_claims_fa373d8b2` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `cloud_service_events` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `state` ENUM('active','paused') NOT NULL,
  `notice_version` VARCHAR(60) NOT NULL,
  `version` BIGINT NOT NULL CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_cloud_service_events_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_cloud_version` (`tenant_id`,`version`),
  CONSTRAINT `fk_cloud_service_events_499d318c7` FOREIGN KEY (`tenant_id`,`actor_user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tenant_cloud_state` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `state` ENUM('active','paused') NOT NULL DEFAULT 'paused',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `fk_tenant_cloud_state_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_tenant_cloud_state_445c56467` FOREIGN KEY (`tenant_id`,`event_id`) REFERENCES `cloud_service_events` (`tenant_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `consent_events` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `subject_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category` ENUM('support_view','support_edit') NOT NULL,
  `purpose` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `granted` BOOLEAN NOT NULL,
  `version` BIGINT NOT NULL CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_consent_events_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_consent_version` (`tenant_id`,`category`,`purpose`,`version`),
  UNIQUE KEY `uq_consent_scope` (`tenant_id`,`id`,`category`,`purpose`,`version`),
  CONSTRAINT `fk_consent_events_52d54fbd2` FOREIGN KEY (`tenant_id`,`subject_user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CONSTRAINT `fk_consent_events_499d318c7` FOREIGN KEY (`tenant_id`,`actor_user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `consent_current` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category` ENUM('support_view','support_edit') NOT NULL,
  `purpose` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `version` BIGINT NOT NULL CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `granted` BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (`tenant_id`,`category`,`purpose`),
  CONSTRAINT `fk_consent_current_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_consent_current_c4a7d94e7` FOREIGN KEY (`tenant_id`,`event_id`,`category`,`purpose`,`version`) REFERENCES `consent_events` (`tenant_id`,`id`,`category`,`purpose`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `support_cases` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opened_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` VARCHAR(1000) NOT NULL,
  `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `closed_at` DATETIME(6) NULL,
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_support_cases_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_support_cases_47b586960` FOREIGN KEY (`opened_by`) REFERENCES `platform_admins` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `admin_access_grants` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `case_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `admin_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `consent_event_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category` ENUM('support_view','support_edit') NOT NULL,
  `purpose` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `consent_version` BIGINT NOT NULL CHECK (`consent_version` BETWEEN 1 AND 9007199254740991),
  `scope_json` JSON NOT NULL,
  `mfa_verified_at` DATETIME(6) NOT NULL,
  `expires_at` DATETIME(6) NOT NULL,
  `revoked_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_admin_access_grants_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_admin_access_grants_4fb60f9e6` FOREIGN KEY (`tenant_id`,`case_id`) REFERENCES `support_cases` (`tenant_id`,`id`),
  CONSTRAINT `fk_admin_access_grants_4f9379817` FOREIGN KEY (`admin_user_id`) REFERENCES `platform_admins` (`user_id`),
  CONSTRAINT `fk_admin_access_grants_cdf156509` FOREIGN KEY (`tenant_id`,`consent_event_id`,`category`,`purpose`,`consent_version`) REFERENCES `consent_events` (`tenant_id`,`id`,`category`,`purpose`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `notification_outbox` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recipient_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_type` VARCHAR(60) NOT NULL,
  `payload_json` JSON NOT NULL,
  `status` ENUM('pending','delivered','failed') NOT NULL DEFAULT 'pending',
  `attempts` BIGINT NOT NULL DEFAULT 0 CHECK (`attempts` BETWEEN 0 AND 9007199254740991),
  `available_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_notification_outbox_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_notification_outbox_fdf2f7b8d` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`),
  KEY `ix_notifications_due` (`tenant_id`,`status`,`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
