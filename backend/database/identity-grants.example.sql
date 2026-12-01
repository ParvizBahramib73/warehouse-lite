-- Apply only to a separate, pre-existing identity account on the verified schema.
GRANT SELECT (`id`, `email`, `email_verified_at`, `disabled_at`, `password_hash`, `version`),
  INSERT (`id`, `email`, `password_hash`), UPDATE (`email_verified_at`, `password_hash`, `version`)
  ON `__ANBAR_DATABASE__`.`users` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`revoked_at`)
  ON `__ANBAR_DATABASE__`.`identity_sessions` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`last_seen_at`)
  ON `__ANBAR_DATABASE__`.`identity_session_activity` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`tenants` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`status`, `revoked_at`, `version`) ON `__ANBAR_DATABASE__`.`memberships` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`membership_roles` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`roles` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`permissions` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`role_permissions` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`revoked_at`) ON `__ANBAR_DATABASE__`.`sessions` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`revoked_at`, `version`) ON `__ANBAR_DATABASE__`.`devices` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`subscriptions` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenant_entitlement` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenant_cloud_state` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT INSERT ON `__ANBAR_DATABASE__`.`identity_profiles` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`consumed_at`, `credential_hash`, `display_name`)
  ON `__ANBAR_DATABASE__`.`identity_challenges` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`ciphertext`, `attempts`, `next_at`, `finished_at`, `outcome`)
  ON `__ANBAR_DATABASE__`.`identity_mail` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT INSERT ON `__ANBAR_DATABASE__`.`identity_security_events` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`identity_tenant_creations` TO '__ANBAR_IDENTITY_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`window_start`, `attempts`)
  ON `__ANBAR_DATABASE__`.`auth_rate_limits` TO '__ANBAR_IDENTITY_USER__'@'localhost';
