CREATE TABLE `suppliers` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `phone` VARCHAR(64) NOT NULL DEFAULT '',
  `address` VARCHAR(1000) NOT NULL DEFAULT '',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `archived_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_suppliers_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `customers` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `phone` VARCHAR(64) NOT NULL DEFAULT '',
  `address` VARCHAR(1000) NOT NULL DEFAULT '',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `archived_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_customers_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `media_objects` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `owner_user_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `storage_key` VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `sha256` BINARY(32) NOT NULL,
  `size_bytes` BIGINT NOT NULL CHECK (`size_bytes` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_media_objects_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_media_key` (`tenant_id`,`storage_key`),
  CONSTRAINT `fk_media_objects_9a65220a0` FOREIGN KEY (`tenant_id`,`owner_user_id`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `products` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `sku` VARCHAR(100) NULL,
  `base_kind` ENUM('gram','piece') NOT NULL,
  `last_buy_price_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`last_buy_price_irr` BETWEEN 0 AND 9007199254740991),
  `replacement_price_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`replacement_price_irr` BETWEEN 0 AND 9007199254740991),
  `sale_price_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`sale_price_irr` BETWEEN 0 AND 9007199254740991),
  `low_stock_base` BIGINT NOT NULL DEFAULT 0 CHECK (`low_stock_base` BETWEEN 0 AND 9007199254740991),
  `media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `archived_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_products_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  KEY `ix_products_name` (`tenant_id`,`name`),
  KEY `ix_products_sku` (`tenant_id`,`sku`),
  CONSTRAINT `fk_products_d6b4369b8` FOREIGN KEY (`tenant_id`,`media_id`) REFERENCES `media_objects` (`tenant_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `product_units` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `unit_code` VARCHAR(30) NOT NULL,
  `unit_label` VARCHAR(60) NOT NULL,
  `factor_base` BIGINT NOT NULL CHECK (`factor_base` BETWEEN 1 AND 9007199254740991),
  `is_default` BOOLEAN NOT NULL DEFAULT FALSE,
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_product_units_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_product_unit` (`tenant_id`,`product_id`,`unit_code`),
  CONSTRAINT `fk_product_units_c019eefb3` FOREIGN KEY (`tenant_id`,`product_id`) REFERENCES `products` (`tenant_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `product_price_history` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `old_replacement_price_irr` BIGINT NOT NULL CHECK (`old_replacement_price_irr` BETWEEN 0 AND 9007199254740991),
  `new_replacement_price_irr` BIGINT NOT NULL CHECK (`new_replacement_price_irr` BETWEEN 0 AND 9007199254740991),
  `old_sale_price_irr` BIGINT NOT NULL CHECK (`old_sale_price_irr` BETWEEN 0 AND 9007199254740991),
  `new_sale_price_irr` BIGINT NOT NULL CHECK (`new_sale_price_irr` BETWEEN 0 AND 9007199254740991),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_product_price_history_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_product_price_history_c019eefb3` FOREIGN KEY (`tenant_id`,`product_id`) REFERENCES `products` (`tenant_id`,`id`),
  CONSTRAINT `fk_product_price_history_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  KEY `ix_price_history` (`tenant_id`,`product_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tenant_settings` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `margin_bps` BIGINT NOT NULL DEFAULT 1000 CHECK (`margin_bps` BETWEEN 0 AND 9007199254740991),
  `expiry_warning_days` BIGINT NOT NULL DEFAULT 30 CHECK (`expiry_warning_days` BETWEEN 0 AND 9007199254740991),
  `business_name` VARCHAR(200) NOT NULL DEFAULT '',
  `business_phone` VARCHAR(64) NOT NULL DEFAULT '',
  `invoice_note` VARCHAR(1000) NOT NULL DEFAULT '',
  `invoice_size` ENUM('a4','a5') NOT NULL DEFAULT 'a5',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `fk_tenant_settings_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CHECK (`margin_bps` <= 50000),
  CHECK (`expiry_warning_days` <= 3650)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `purchases` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `supplier_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `kind` ENUM('purchase','opening') NOT NULL,
  `payment_method` ENUM('cash','transfer','credit','check') NOT NULL,
  `total_irr` BIGINT NOT NULL CHECK (`total_irr` BETWEEN 0 AND 9007199254740991),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_purchases_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_purchase_supplier` (`tenant_id`,`id`,`supplier_id`),
  CONSTRAINT `fk_purchases_f8f11849a` FOREIGN KEY (`tenant_id`,`supplier_id`) REFERENCES `suppliers` (`tenant_id`,`id`),
  CONSTRAINT `fk_purchases_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CHECK ((`kind` = 'opening' AND `supplier_id` IS NULL) OR (`kind` = 'purchase' AND `supplier_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `purchase_lines` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` SMALLINT UNSIGNED NOT NULL,
  `unit_code` VARCHAR(30) NOT NULL,
  `unit_label` VARCHAR(60) NOT NULL,
  `base_kind` ENUM('gram','piece') NOT NULL,
  `factor_base` BIGINT NOT NULL CHECK (`factor_base` BETWEEN 1 AND 9007199254740991),
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `input_thousandths` BIGINT NOT NULL CHECK (`input_thousandths` BETWEEN 1 AND 9007199254740991),
  `unit_price_irr` BIGINT NOT NULL CHECK (`unit_price_irr` BETWEEN 0 AND 9007199254740991),
  `total_irr` BIGINT NOT NULL CHECK (`total_irr` BETWEEN 0 AND 9007199254740991),
  `expires_on` DATE NULL,
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_purchase_lines_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_purchase_line` (`tenant_id`,`purchase_id`,`line_no`),
  UNIQUE KEY `uq_purchase_product` (`tenant_id`,`id`,`product_id`),
  CONSTRAINT `fk_purchase_lines_85035f55d` FOREIGN KEY (`tenant_id`,`purchase_id`) REFERENCES `purchases` (`tenant_id`,`id`),
  CONSTRAINT `fk_purchase_lines_c019eefb3` FOREIGN KEY (`tenant_id`,`product_id`) REFERENCES `products` (`tenant_id`,`id`),
  CHECK (`line_no` BETWEEN 1 AND 300)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `inventory_lots` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_line_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `remaining_base` BIGINT NOT NULL CHECK (`remaining_base` BETWEEN 0 AND 9007199254740991),
  `total_cost_irr` BIGINT NOT NULL CHECK (`total_cost_irr` BETWEEN 0 AND 9007199254740991),
  `expires_on` DATE NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_inventory_lots_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_lot_line` (`tenant_id`,`purchase_line_id`),
  UNIQUE KEY `uq_lot_product` (`tenant_id`,`id`,`product_id`),
  UNIQUE KEY `uq_lot_source` (`tenant_id`,`id`,`purchase_line_id`,`product_id`),
  KEY `ix_lots_fefo` (`tenant_id`,`product_id`,`expires_on`,`created_at`,`id`),
  CONSTRAINT `fk_inventory_lots_b62e9d683` FOREIGN KEY (`tenant_id`,`purchase_line_id`,`product_id`) REFERENCES `purchase_lines` (`tenant_id`,`id`,`product_id`),
  CHECK (`remaining_base` <= `quantity_base`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `inventory_balances` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `on_hand_base` BIGINT NOT NULL DEFAULT 0 CHECK (`on_hand_base` BETWEEN 0 AND 9007199254740991),
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `writes_frozen` BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (`tenant_id`,`product_id`),
  CONSTRAINT `fk_inventory_balances_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `fk_inventory_balances_c019eefb3` FOREIGN KEY (`tenant_id`,`product_id`) REFERENCES `products` (`tenant_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sales` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'draft',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_sales_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_sale_customer` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_sales_62af98b4d` FOREIGN KEY (`tenant_id`,`customer_id`) REFERENCES `customers` (`tenant_id`,`id`),
  CONSTRAINT `fk_sales_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sale_draft_lines` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` SMALLINT UNSIGNED NOT NULL,
  `unit_code` VARCHAR(30) NOT NULL,
  `unit_label` VARCHAR(60) NOT NULL,
  `base_kind` ENUM('gram','piece') NOT NULL,
  `factor_base` BIGINT NOT NULL CHECK (`factor_base` BETWEEN 1 AND 9007199254740991),
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `input_thousandths` BIGINT NOT NULL CHECK (`input_thousandths` BETWEEN 1 AND 9007199254740991),
  `unit_price_irr` BIGINT NOT NULL CHECK (`unit_price_irr` BETWEEN 0 AND 9007199254740991),
  `total_irr` BIGINT NOT NULL CHECK (`total_irr` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_sale_draft_lines_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_draft_line` (`tenant_id`,`sale_id`,`line_no`),
  CONSTRAINT `fk_sale_draft_lines_d7aaf2ae4` FOREIGN KEY (`tenant_id`,`sale_id`) REFERENCES `sales` (`tenant_id`,`id`),
  CONSTRAINT `fk_sale_draft_lines_c019eefb3` FOREIGN KEY (`tenant_id`,`product_id`) REFERENCES `products` (`tenant_id`,`id`),
  CHECK (`line_no` BETWEEN 1 AND 50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `invoice_sequences` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_date` DATE NOT NULL,
  `document_type` VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_value` BIGINT NOT NULL DEFAULT 0 CHECK (`last_value` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`business_date`,`document_type`),
  CONSTRAINT `fk_invoice_sequences_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `invoices` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `number` VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_date` DATE NOT NULL,
  `total_irr` BIGINT NOT NULL CHECK (`total_irr` BETWEEN 0 AND 9007199254740991),
  `historical_cost_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`historical_cost_irr` BETWEEN 0 AND 9007199254740991),
  `replacement_cost_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`replacement_cost_irr` BETWEEN 0 AND 9007199254740991),
  `customer_name_snapshot` VARCHAR(200) NOT NULL,
  `customer_phone_snapshot` VARCHAR(64) NOT NULL DEFAULT '',
  `customer_address_snapshot` VARCHAR(1000) NOT NULL DEFAULT '',
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_invoices_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_invoice_number` (`tenant_id`,`number`),
  UNIQUE KEY `uq_invoice_sale` (`tenant_id`,`sale_id`),
  UNIQUE KEY `uq_invoice_customer` (`tenant_id`,`id`,`customer_id`),
  UNIQUE KEY `uq_invoice_original` (`tenant_id`,`id`,`sale_id`,`customer_id`),
  UNIQUE KEY `uq_invoice_sale_id` (`tenant_id`,`id`,`sale_id`),
  CONSTRAINT `fk_invoices_d41931b94` FOREIGN KEY (`tenant_id`,`sale_id`,`customer_id`) REFERENCES `sales` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_invoices_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `invoice_lines` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `invoice_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` SMALLINT UNSIGNED NOT NULL,
  `product_name_snapshot` VARCHAR(200) NOT NULL,
  `unit_code` VARCHAR(30) NOT NULL,
  `unit_label` VARCHAR(60) NOT NULL,
  `base_kind` ENUM('gram','piece') NOT NULL,
  `factor_base` BIGINT NOT NULL CHECK (`factor_base` BETWEEN 1 AND 9007199254740991),
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `input_thousandths` BIGINT NOT NULL CHECK (`input_thousandths` BETWEEN 1 AND 9007199254740991),
  `unit_price_irr` BIGINT NOT NULL CHECK (`unit_price_irr` BETWEEN 0 AND 9007199254740991),
  `total_irr` BIGINT NOT NULL CHECK (`total_irr` BETWEEN 0 AND 9007199254740991),
  `replacement_cost_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`replacement_cost_irr` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_invoice_lines_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_invoice_line` (`tenant_id`,`invoice_id`,`line_no`),
  UNIQUE KEY `uq_invoice_line_product` (`tenant_id`,`id`,`invoice_id`,`product_id`),
  CONSTRAINT `fk_invoice_lines_12038c7b0` FOREIGN KEY (`tenant_id`,`invoice_id`) REFERENCES `invoices` (`tenant_id`,`id`),
  CONSTRAINT `fk_invoice_lines_c019eefb3` FOREIGN KEY (`tenant_id`,`product_id`) REFERENCES `products` (`tenant_id`,`id`),
  CHECK (`line_no` BETWEEN 1 AND 50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sale_lot_allocations` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `allocation_order` INT UNSIGNED NOT NULL,
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `cost_irr` BIGINT NOT NULL CHECK (`cost_irr` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_sale_lot_allocations_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_sale_allocation` (`tenant_id`,`sale_id`,`product_id`,`lot_id`),
  UNIQUE KEY `uq_sale_order` (`tenant_id`,`sale_id`,`product_id`,`allocation_order`),
  UNIQUE KEY `uq_sale_allocation_source` (`tenant_id`,`id`,`product_id`,`lot_id`),
  UNIQUE KEY `uq_sale_allocation_original` (`tenant_id`,`id`,`sale_id`,`product_id`,`lot_id`),
  CONSTRAINT `fk_sale_lot_allocations_600dd279e` FOREIGN KEY (`tenant_id`,`sale_id`) REFERENCES `invoices` (`tenant_id`,`sale_id`),
  CONSTRAINT `fk_sale_lot_allocations_f8d347401` FOREIGN KEY (`tenant_id`,`lot_id`,`product_id`) REFERENCES `inventory_lots` (`tenant_id`,`id`,`product_id`),
  CHECK (`allocation_order` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `payments` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount_irr` BIGINT NOT NULL CHECK (`amount_irr` BETWEEN 1 AND 9007199254740991),
  `method` ENUM('cash','transfer') NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_payments_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_payment_customer` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_payments_62af98b4d` FOREIGN KEY (`tenant_id`,`customer_id`) REFERENCES `customers` (`tenant_id`,`id`),
  CONSTRAINT `fk_payments_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `invoice_payment_allocations` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `invoice_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount_irr` BIGINT NOT NULL CHECK (`amount_irr` BETWEEN 1 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_invoice_payment_allocations_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_payment_allocation` (`tenant_id`,`payment_id`),
  CONSTRAINT `fk_invoice_payment_allocations_fb43a7469` FOREIGN KEY (`tenant_id`,`payment_id`,`customer_id`) REFERENCES `payments` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_invoice_payment_allocations_2546e6c49` FOREIGN KEY (`tenant_id`,`invoice_id`,`customer_id`) REFERENCES `invoices` (`tenant_id`,`id`,`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `cheques` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `supplier_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `number` VARCHAR(100) NOT NULL,
  `issue_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `amount_irr` BIGINT NOT NULL CHECK (`amount_irr` BETWEEN 1 AND 9007199254740991),
  `status` ENUM('pending','paid','returned','cancelled') NOT NULL DEFAULT 'pending',
  `version` BIGINT NOT NULL DEFAULT 1 CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_cheques_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_purchase_cheque` (`tenant_id`,`purchase_id`),
  CONSTRAINT `fk_cheques_f8f11849a` FOREIGN KEY (`tenant_id`,`supplier_id`) REFERENCES `suppliers` (`tenant_id`,`id`),
  CONSTRAINT `fk_cheques_3d2b29886` FOREIGN KEY (`tenant_id`,`purchase_id`,`supplier_id`) REFERENCES `purchases` (`tenant_id`,`id`,`supplier_id`),
  CONSTRAINT `fk_cheques_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `cheque_events` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cheque_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `from_status` ENUM('pending','paid','returned','cancelled') NULL,
  `to_status` ENUM('pending','paid','returned','cancelled') NOT NULL,
  `version` BIGINT NOT NULL CHECK (`version` BETWEEN 1 AND 9007199254740991),
  `reason` VARCHAR(250) NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_cheque_events_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_cheque_version` (`tenant_id`,`cheque_id`,`version`),
  CONSTRAINT `fk_cheque_events_0b2ff764e` FOREIGN KEY (`tenant_id`,`cheque_id`) REFERENCES `cheques` (`tenant_id`,`id`),
  CONSTRAINT `fk_cheque_events_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CHECK (`from_status` IS NULL OR `from_status` <> 'paid' OR `to_status` = 'paid')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `returns` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `invoice_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `credit_irr` BIGINT NOT NULL CHECK (`credit_irr` BETWEEN 0 AND 9007199254740991),
  `restock` BOOLEAN NOT NULL,
  `reason` VARCHAR(250) NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_returns_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_return_invoice` (`tenant_id`,`id`,`invoice_id`,`sale_id`),
  UNIQUE KEY `uq_return_customer` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_returns_6e167c226` FOREIGN KEY (`tenant_id`,`invoice_id`,`sale_id`,`customer_id`) REFERENCES `invoices` (`tenant_id`,`id`,`sale_id`,`customer_id`),
  CONSTRAINT `fk_returns_254c29756` FOREIGN KEY (`tenant_id`,`created_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CHECK (CHAR_LENGTH(TRIM(`reason`)) BETWEEN 1 AND 250)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `return_lines` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `return_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `invoice_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `invoice_line_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `credit_irr` BIGINT NOT NULL CHECK (`credit_irr` BETWEEN 0 AND 9007199254740991),
  `historical_cost_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`historical_cost_irr` BETWEEN 0 AND 9007199254740991),
  `replacement_cost_irr` BIGINT NOT NULL DEFAULT 0 CHECK (`replacement_cost_irr` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_return_lines_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_return_line` (`tenant_id`,`return_id`,`invoice_line_id`),
  UNIQUE KEY `uq_return_line_original` (`tenant_id`,`id`,`sale_id`,`product_id`),
  CONSTRAINT `fk_return_lines_20da79a19` FOREIGN KEY (`tenant_id`,`return_id`,`invoice_id`,`sale_id`) REFERENCES `returns` (`tenant_id`,`id`,`invoice_id`,`sale_id`),
  CONSTRAINT `fk_return_lines_300957a90` FOREIGN KEY (`tenant_id`,`invoice_line_id`,`invoice_id`,`product_id`) REFERENCES `invoice_lines` (`tenant_id`,`id`,`invoice_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `return_lot_allocations` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `return_line_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_allocation_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `quantity_base` BIGINT NOT NULL CHECK (`quantity_base` BETWEEN 1 AND 9007199254740991),
  `cost_irr` BIGINT NOT NULL CHECK (`cost_irr` BETWEEN 0 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_return_lot_allocations_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_return_allocation` (`tenant_id`,`return_line_id`,`sale_allocation_id`),
  UNIQUE KEY `uq_return_allocation_source` (`tenant_id`,`id`,`product_id`,`lot_id`),
  CONSTRAINT `fk_return_lot_allocations_e3386d2f7` FOREIGN KEY (`tenant_id`,`return_line_id`,`sale_id`,`product_id`) REFERENCES `return_lines` (`tenant_id`,`id`,`sale_id`,`product_id`),
  CONSTRAINT `fk_return_lot_allocations_37a1388a6` FOREIGN KEY (`tenant_id`,`sale_allocation_id`,`sale_id`,`product_id`,`lot_id`) REFERENCES `sale_lot_allocations` (`tenant_id`,`id`,`sale_id`,`product_id`,`lot_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `financial_adjustments` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `invoice_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` VARCHAR(1000) NOT NULL,
  `requested_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `delta_irr` BIGINT NOT NULL CHECK (`delta_irr` BETWEEN -9007199254740991 AND 9007199254740991),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_financial_adjustments_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_adjustment_customer` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_financial_adjustments_2546e6c49` FOREIGN KEY (`tenant_id`,`invoice_id`,`customer_id`) REFERENCES `invoices` (`tenant_id`,`id`,`customer_id`),
  CONSTRAINT `fk_financial_adjustments_8cad5df23` FOREIGN KEY (`tenant_id`,`requested_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CONSTRAINT `fk_financial_adjustments_44413a3ac` FOREIGN KEY (`tenant_id`,`approved_by`) REFERENCES `memberships` (`tenant_id`,`user_id`),
  CHECK (`requested_by` <> `approved_by`),
  CHECK (CHAR_LENGTH(TRIM(`reason`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `financial_adjustment_lines` (
  `tenant_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `adjustment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `delta_base` BIGINT NOT NULL CHECK (`delta_base` BETWEEN -9007199254740991 AND 9007199254740991),
  `delta_irr` BIGINT NOT NULL CHECK (`delta_irr` BETWEEN -9007199254740991 AND 9007199254740991),
  PRIMARY KEY (`tenant_id`,`id`),
  CONSTRAINT `fk_financial_adjustment_lines_831e8cf29` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  UNIQUE KEY `uq_adjustment_line_source` (`tenant_id`,`id`,`product_id`,`lot_id`),
  CONSTRAINT `fk_financial_adjustment_lines_a4ae65be9` FOREIGN KEY (`tenant_id`,`adjustment_id`) REFERENCES `financial_adjustments` (`tenant_id`,`id`),
  CONSTRAINT `fk_financial_adjustment_lines_f8d347401` FOREIGN KEY (`tenant_id`,`lot_id`,`product_id`) REFERENCES `inventory_lots` (`tenant_id`,`id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
