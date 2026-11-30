-- Apply only to a separate, pre-existing identity account on the verified schema.
GRANT SELECT (`id`, `email`, `email_verified_at`, `disabled_at`, `password_hash`)
  ON `__ANBAR_DATABASE__`.`users` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`revoked_at`)
  ON `__ANBAR_DATABASE__`.`identity_sessions` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`last_seen_at`)
  ON `__ANBAR_DATABASE__`.`identity_session_activity` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenants` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`memberships` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`membership_roles` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`roles` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`window_start`, `attempts`)
  ON `__ANBAR_DATABASE__`.`auth_rate_limits` TO '__ANBAR_IDENTITY_USER__'@'localhost';
