-- Operator-reviewed example; no user creation, passwords, or production execution.
-- Replace __ANBAR_DATABASE__ and __ANBAR_RUNTIME_USER__ only after verifying staging.
-- These grants cover the limited G2-A internal services, not all future workflows.

-- Post-authentication business policy needs identity/status only, not email or credentials.
GRANT SELECT (`version`, `checksum`, `state`) ON `__ANBAR_DATABASE__`.`schema_migrations` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT (`id`, `email_verified_at`, `disabled_at`) ON `__ANBAR_DATABASE__`.`users` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenants` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT UPDATE (`version`) ON `__ANBAR_DATABASE__`.`tenants` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`memberships` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`permissions` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`roles` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`role_permissions` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`membership_roles` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`plans` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`subscriptions` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenant_entitlement` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenant_cloud_state` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`products` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT UPDATE (`last_buy_price_irr`, `replacement_price_irr`, `sale_price_irr`, `version`) ON `__ANBAR_DATABASE__`.`products` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`product_units` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`suppliers` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`customers` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT ON `__ANBAR_DATABASE__`.`tenant_settings` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`purchases` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`purchase_lines` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`invoices` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`invoice_lines` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`sale_lot_allocations` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`payments` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`invoice_payment_allocations` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`cheques` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`cheque_events` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`inventory_movements` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`customer_account_events` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`idempotency_keys` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`change_log` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT ON `__ANBAR_DATABASE__`.`audit_events` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`remaining_base`) ON `__ANBAR_DATABASE__`.`inventory_lots` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`on_hand_base`, `version`, `writes_frozen`) ON `__ANBAR_DATABASE__`.`inventory_balances` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`status`, `version`) ON `__ANBAR_DATABASE__`.`sales` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`last_value`) ON `__ANBAR_DATABASE__`.`invoice_sequences` TO '__ANBAR_RUNTIME_USER__'@'localhost';
GRANT SELECT, INSERT, UPDATE (`last_seq`) ON `__ANBAR_DATABASE__`.`tenant_change_counters` TO '__ANBAR_RUNTIME_USER__'@'localhost';
