CREATE TABLE `inventory_movements` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` ENUM('opening','purchase','sale','return','adjustment') NOT NULL,
  `delta_base` BIGINT NOT NULL CHECK (`delta_base` BETWEEN -9007199254740991 AND 9007199254740991),
  `purchase_line_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `sale_allocation_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `return_allocation_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `adjustment_line_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_inventory_movements_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_movement_purchase` (`tenant_id`,`purchase_line_id`),
  UNIQUE KEY `uq_movement_sale` (`tenant_id`,`sale_allocation_id`),
  UNIQUE KEY `uq_movement_return` (`tenant_id`,`return_allocation_id`),
  UNIQUE KEY `uq_movement_adjustment` (`tenant_id`,`adjustment_line_id`),
  KEY `ix_movement_lot` (`tenant_id`,`lot_id`,`created_at`),
  CONSTRAINT `fk_inventory_movements_f8d347401` FOREIGN KEY (`tenant_id`,`lot_id`,`product_id`) REFERENCES `inventory_lots` (`tenant_id`,`id`,`product_id`),
  CONSTRAINT `fk_inventory_movements_af6291061` FOREIGN KEY (`tenant_id`,`lot_id`,`purchase_line_id`,`product_id`) REFERENCES `inventory_lots` (`tenant_id`,`id`,`purchase_line_id`,`product_id`),
  CONSTRAINT `fk_inventory_movements_93b32566d` FOREIGN KEY (`tenant_id`,`sale_allocation_id`,`product_id`,`lot_id`) REFERENCES `sale_lot_allocations` (`tenant_id`,`id`,`product_id`,`lot_id`),
  CONSTRAINT `fk_inventory_movements_38008723e` FOREIGN KEY (`tenant_id`,`return_allocation_id`,`product_id`,`lot_id`) REFERENCES `return_lot_allocations` (`tenant_id`,`id`,`product_id`,`lot_id`),
  CONSTRAINT `fk_inventory_movements_b09118556` FOREIGN KEY (`tenant_id`,`adjustment_line_id`,`product_id`,`lot_id`) REFERENCES `financial_adjustment_lines` (`tenant_id`,`id`,`product_id`,`lot_id`),
  CONSTRAINT `fk_inventory_movements_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CHECK ((`purchase_line_id` IS NOT NULL) + (`sale_allocation_id` IS NOT NULL) + (`return_allocation_id` IS NOT NULL) + (`adjustment_line_id` IS NOT NULL) = 1),
  CHECK ((`kind` IN ('opening','purchase') AND `purchase_line_id` IS NOT NULL AND `delta_base` > 0) OR (`kind` = 'sale' AND `sale_allocation_id` IS NOT NULL AND `delta_base` < 0) OR (`kind` = 'return' AND `return_allocation_id` IS NOT NULL AND `delta_base` > 0) OR (`kind` = 'adjustment' AND `adjustment_line_id` IS NOT NULL AND `delta_base` <> 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `customer_account_events` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` ENUM('invoice','payment','return','adjustment') NOT NULL,
  `delta_irr` BIGINT NOT NULL CHECK (`delta_irr` BETWEEN -9007199254740991 AND 9007199254740991),
  `invoice_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `payment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `return_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `adjustment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_customer_account_events_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_account_invoice` (`tenant_id`,`invoice_id`),
  UNIQUE KEY `uq_account_payment` (`tenant_id`,`payment_id`),
  UNIQUE KEY `uq_account_return` (`tenant_id`,`return_id`),
  UNIQUE KEY `uq_account_adjustment` (`tenant_id`,`adjustment_id`),
  CONSTRAINT `fk_customer_account_events_2546e6c49` FOREIGN KEY (`tenant_id`,`invoice_id`,`customer_id`) REFERENCES `invoices` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_customer_account_events_fb43a7469` FOREIGN KEY (`tenant_id`,`payment_id`,`customer_id`) REFERENCES `payments` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_customer_account_events_3ca26d5a3` FOREIGN KEY (`tenant_id`,`return_id`,`customer_id`) REFERENCES `returns` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_customer_account_events_7e395d27a` FOREIGN KEY (`tenant_id`,`adjustment_id`,`customer_id`) REFERENCES `financial_adjustments` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_customer_account_events_62af98b4d` FOREIGN KEY (`tenant_id`,`customer_id`) REFERENCES `customers` (`tenant_id`,`id`),
  CHECK ((`invoice_id` IS NOT NULL) + (`payment_id` IS NOT NULL) + (`return_id` IS NOT NULL) + (`adjustment_id` IS NOT NULL) = 1),
  CHECK ((`kind` = 'invoice' AND `invoice_id` IS NOT NULL AND `delta_irr` >= 0) OR (`kind` = 'payment' AND `payment_id` IS NOT NULL AND `delta_irr` < 0) OR (`kind` = 'return' AND `return_id` IS NOT NULL AND `delta_irr` <= 0) OR (`kind` = 'adjustment' AND `adjustment_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `idempotency_keys` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `operation_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `scope` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_digest` BINARY(32) NOT NULL,
  `response_json` JSON NOT NULL,
  `http_status` SMALLINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`operation_id`),
  CONSTRAINT `fk_idempotency_keys_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_idempotency_keys_499d318c7` FOREIGN KEY (`tenant_id`,`actor_user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CHECK (`http_status` BETWEEN 200 AND 599)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tenant_change_counters` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_seq` BIGINT NOT NULL DEFAULT 0 CHECK (`last_seq` BETWEEN 0 AND 9007199254740991),
  `retention_floor` BIGINT NOT NULL DEFAULT 0 CHECK (`retention_floor` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `fk_tenant_change_counters_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CHECK (`retention_floor` <= `last_seq`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `change_log` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `seq` BIGINT NOT NULL CHECK (`seq` BETWEEN 1 AND 9007199254740991),
  `entity_type` VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `entity_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_type` VARCHAR(60) NOT NULL,
  `entity_version` BIGINT NOT NULL CHECK (`entity_version` BETWEEN 1 AND 9007199254740991),
  `operation_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_json` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`seq`),
  CONSTRAINT `fk_change_log_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_change_log_daeaa9c33` FOREIGN KEY (`tenant_id`,`operation_id`) REFERENCES `idempotency_keys` (`tenant_id`,`operation_id`),
  KEY `ix_change_created` (`tenant_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tombstones` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `entity_type` VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `entity_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `seq` BIGINT NOT NULL CHECK (`seq` BETWEEN 1 AND 9007199254740991),
  `deleted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`entity_type`,`entity_id`),
  CONSTRAINT `fk_tombstones_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_tombstones_67ae47dab` FOREIGN KEY (`tenant_id`,`seq`) REFERENCES `change_log` (`tenant_id`,`seq`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `audit_events` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_realm` ENUM('tenant','platform','system') NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `target_type` VARCHAR(60) NOT NULL,
  `target_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `request_id` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` VARCHAR(1000) NOT NULL DEFAULT '',
  `metadata_json` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_audit_events_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_audit_events_fa373d8b2` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`),
  KEY `ix_audit_time` (`tenant_id`,`created_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
