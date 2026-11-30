CREATE TABLE `identity_session_activity` (
  `session_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_seen_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`session_id`),
  CONSTRAINT `fk_identity_session_activity_session` FOREIGN KEY (`session_id`) REFERENCES `identity_sessions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `auth_rate_limits` (
  `subject_digest` BINARY(32) NOT NULL,
  `window_start` BIGINT NOT NULL,
  `attempts` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`subject_digest`),
  KEY `ix_auth_rate_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
