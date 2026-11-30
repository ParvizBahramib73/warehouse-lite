CREATE TABLE `users` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `email` VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `email_verified_at` DATETIME(6) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `disabled_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tenants` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `memberships` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `revoked_at` DATETIME(6) NULL,
  PRIMARY KEY (`tenant_id`,`user_id`),
  CONSTRAINT `fk_memberships_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_memberships_75deae75c` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `permissions` (
  `code` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `roles` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_roles_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_roles_name` (`tenant_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `role_permissions` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `role_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `permission_code` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`tenant_id`,`role_id`,`permission_code`),
  CONSTRAINT `fk_role_permissions_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_role_permissions_c3b974928` FOREIGN KEY (`tenant_id`,`role_id`) REFERENCES `roles` (`tenant_id`,`id`),
  CONSTRAINT `fk_role_permissions_4fa767b08` FOREIGN KEY (`permission_code`) REFERENCES `permissions` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `membership_roles` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `role_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`tenant_id`,`user_id`,`role_id`),
  CONSTRAINT `fk_membership_roles_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_membership_roles_9311eb8fa` FOREIGN KEY (`tenant_id`,`user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CONSTRAINT `fk_membership_roles_c3b974928` FOREIGN KEY (`tenant_id`,`role_id`) REFERENCES `roles` (`tenant_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `devices` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` VARCHAR(100) NOT NULL DEFAULT '',
  `trusted` BOOLEAN NOT NULL DEFAULT FALSE,
  `revoked_at` DATETIME(6) NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_devices_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_devices_owner` (`tenant_id`,`id`,`user_id`),
  CONSTRAINT `fk_devices_9311eb8fa` FOREIGN KEY (`tenant_id`,`user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sessions` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `device_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_digest` BINARY(32) NOT NULL,
  `csrf_digest` BINARY(32) NOT NULL,
  `expires_at` DATETIME(6) NOT NULL,
  `step_up_at` DATETIME(6) NULL,
  `revoked_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_sessions_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_session_token` (`token_digest`),
  KEY `ix_session_expiry` (`tenant_id`,`expires_at`),
  CONSTRAINT `fk_sessions_9311eb8fa` FOREIGN KEY (`tenant_id`,`user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CONSTRAINT `fk_sessions_59f94658c` FOREIGN KEY (`tenant_id`,`device_id`,`user_id`) REFERENCES `devices` (`tenant_id`,`id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `identity_sessions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_digest` BINARY(32) NOT NULL,
  `expires_at` DATETIME(6) NOT NULL,
  `revoked_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_identity_token` (`token_digest`),
  CONSTRAINT `fk_identity_sessions_75deae75c` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `platform_admins` (
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` ENUM('active','revoked') NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_platform_admins_75deae75c` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `owner_mfa` (
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `secret_ciphertext` VARBINARY(1024) NOT NULL,
  `last_totp_step` BIGINT NOT NULL DEFAULT -1,
  `recovery_hashes_json` JSON NOT NULL,
  `confirmed_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_owner_mfa_275289953` FOREIGN KEY (`user_id`) REFERENCES `platform_admins` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `platform_sessions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_digest` BINARY(32) NOT NULL,
  `csrf_digest` BINARY(32) NOT NULL,
  `mfa_verified_at` DATETIME(6) NULL,
  `expires_at` DATETIME(6) NOT NULL,
  `revoked_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_platform_token` (`token_digest`),
  CONSTRAINT `fk_platform_sessions_275289953` FOREIGN KEY (`user_id`) REFERENCES `platform_admins` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
