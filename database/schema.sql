-- ============================================================================
-- StockWise - Smart Stock & Asset Management System (Topic No. 44)
-- Phase 01: Complete MySQL 8.0 Relational Database Schema
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Normalization: 3NF (with intentional historical cost snapshots)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `stockwise_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `stockwise_db`;

-- ----------------------------------------------------------------------------
-- 0. Versioned Migration Tracking Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version` VARCHAR(64) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_schema_migrations_version` (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 1. Organizations (Multi-Tenant Root Entity)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `organizations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `business_type` VARCHAR(80) NOT NULL DEFAULT 'General Business',
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `registration_no` VARCHAR(80) DEFAULT NULL,
  `status` ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_organizations_email` (`email`),
  KEY `idx_organizations_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Organization Settings (1:1 Extension of Organizations for 3NF)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `organization_settings` (
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `currency_code` CHAR(3) NOT NULL DEFAULT 'INR',
  `currency_symbol` VARCHAR(10) NOT NULL DEFAULT '₹',
  `default_low_stock_threshold` DECIMAL(12,2) NOT NULL DEFAULT 10.00,
  `expiry_alert_days` INT UNSIGNED NOT NULL DEFAULT 30,
  `dead_stock_days` INT UNSIGNED NOT NULL DEFAULT 60,
  `overstock_multiplier` DECIMAL(5,2) NOT NULL DEFAULT 4.00,
  `default_lead_time_days` INT UNSIGNED NOT NULL DEFAULT 7,
  `safety_stock_days` INT UNSIGNED NOT NULL DEFAULT 5,
  `theme_default` ENUM('light', 'dark') NOT NULL DEFAULT 'light',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`organization_id`),
  CONSTRAINT `fk_org_settings_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_org_settings_thresholds`
    CHECK (`default_low_stock_threshold` >= 0 AND `overstock_multiplier` >= 1.00)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Users (Admin & Staff Accounts Scoped to Organizations)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'staff') NOT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `theme_preference` ENUM('system', 'light', 'dark') NOT NULL DEFAULT 'system',
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_org_role` (`organization_id`, `role`, `status`),
  CONSTRAINT `fk_users_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Login Attempts (Brute-Force Rate Limiting)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(150) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_email_time` (`email`, `attempted_at`),
  KEY `idx_login_attempts_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Product Categories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_org_name` (`organization_id`, `name`),
  CONSTRAINT `fk_categories_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Products (Saleable Inventory)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `category_id` BIGINT UNSIGNED NOT NULL,
  `sku` VARCHAR(64) NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `unit_of_measure` VARCHAR(30) NOT NULL DEFAULT 'pcs',
  `purchase_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `weighted_avg_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `current_stock` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `min_stock_threshold` DECIMAL(12,2) NOT NULL DEFAULT 10.00,
  `reorder_lead_time_days` INT UNSIGNED DEFAULT NULL,
  `safety_stock` DECIMAL(12,2) NOT NULL DEFAULT 5.00,
  `track_batches` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_org_sku` (`organization_id`, `sku`),
  KEY `idx_products_org_status` (`organization_id`, `status`),
  KEY `idx_products_org_category` (`organization_id`, `category_id`),
  KEY `idx_products_org_name` (`organization_id`, `name`),
  CONSTRAINT `fk_products_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_products_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_products_non_negative`
    CHECK (
      `current_stock` >= 0
      AND `purchase_price` >= 0
      AND `weighted_avg_cost` >= 0
      AND `selling_price` >= 0
      AND `min_stock_threshold` >= 0
      AND `safety_stock` >= 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Product Batches (Lot & Expiry Management)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_batches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `batch_number` VARCHAR(80) NOT NULL,
  `manufacture_date` DATE DEFAULT NULL,
  `expiry_date` DATE DEFAULT NULL,
  `quantity_received` DECIMAL(12,2) NOT NULL,
  `quantity_remaining` DECIMAL(12,2) NOT NULL,
  `unit_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active', 'depleted', 'expired') NOT NULL DEFAULT 'active',
  `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_batches_org_prod_num` (`organization_id`, `product_id`, `batch_number`),
  KEY `idx_batches_org_expiry` (`organization_id`, `expiry_date`, `status`),
  KEY `idx_batches_product` (`product_id`),
  CONSTRAINT `fk_batches_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_batches_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_batches_quantities`
    CHECK (`quantity_received` > 0 AND `quantity_remaining` >= 0 AND `unit_cost` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Suppliers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(120) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `tax_id` VARCHAR(60) DEFAULT NULL,
  `lead_time_days` INT UNSIGNED NOT NULL DEFAULT 7,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_suppliers_org_status` (`organization_id`, `status`),
  KEY `idx_suppliers_org_name` (`organization_id`, `name`),
  CONSTRAINT `fk_suppliers_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Customers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_customers_org_name` (`organization_id`, `name`),
  KEY `idx_customers_org_phone` (`organization_id`, `phone`),
  CONSTRAINT `fk_customers_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Purchases (Supplier Purchase Order Headers)
-- Note on status:
--   draft     = saved, not yet ordered/received
--   ordered   = approved PO awaiting delivery (counts as pending incoming stock)
--   confirmed = goods received; InventoryService updated stock + WAC
--   cancelled = voided PO
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `purchases` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `supplier_id` BIGINT UNSIGNED NOT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `invoice_reference` VARCHAR(80) NOT NULL,
  `purchase_date` DATE NOT NULL,
  `expected_delivery_date` DATE DEFAULT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_status` ENUM('pending', 'partial', 'paid') NOT NULL DEFAULT 'pending',
  `status` ENUM('draft', 'ordered', 'confirmed', 'cancelled') NOT NULL DEFAULT 'draft',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_purchases_org_sup_ref` (`organization_id`, `supplier_id`, `invoice_reference`),
  KEY `idx_purchases_org_status_date` (`organization_id`, `status`, `purchase_date`),
  KEY `idx_purchases_supplier` (`supplier_id`),
  KEY `idx_purchases_created_by` (`created_by`),
  CONSTRAINT `fk_purchases_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_purchases_supplier`
    FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_purchases_user`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_purchases_amounts`
    CHECK (`subtotal` >= 0 AND `tax_amount` >= 0 AND `total_amount` >= 0 AND `paid_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Purchase Items (Line Items in a Purchase)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `purchase_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `purchase_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED DEFAULT NULL,
  `batch_number` VARCHAR(80) DEFAULT NULL,
  `expiry_date` DATE DEFAULT NULL,
  `quantity` DECIMAL(12,2) NOT NULL,
  `unit_cost` DECIMAL(12,2) NOT NULL,
  `line_total` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_purchase_items_purchase` (`purchase_id`),
  KEY `idx_purchase_items_org_prod` (`organization_id`, `product_id`),
  KEY `idx_purchase_items_batch` (`batch_id`),
  CONSTRAINT `fk_purchase_items_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_purchase_items_purchase`
    FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_purchase_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_purchase_items_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_purchase_items_vals`
    CHECK (`quantity` > 0 AND `unit_cost` >= 0 AND `line_total` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. Sales (Customer Invoice Headers)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sales` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `customer_id` BIGINT UNSIGNED DEFAULT NULL,
  `walkin_customer_name` VARCHAR(120) DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `invoice_number` VARCHAR(60) NOT NULL,
  `sale_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `gross_profit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash', 'card', 'upi', 'bank_transfer', 'credit') NOT NULL DEFAULT 'cash',
  `status` ENUM('completed', 'partially_returned', 'returned') NOT NULL DEFAULT 'completed',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sales_org_invoice` (`organization_id`, `invoice_number`),
  KEY `idx_sales_org_date` (`organization_id`, `sale_date`),
  KEY `idx_sales_org_user` (`organization_id`, `created_by`),
  KEY `idx_sales_customer` (`customer_id`),
  CONSTRAINT `fk_sales_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sales_customer`
    FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_sales_user`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_sales_amounts`
    CHECK (`subtotal` >= 0 AND `discount_amount` >= 0 AND `tax_amount` >= 0 AND `total_amount` >= 0 AND `total_cost` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. Sale Items (Line Items with Historical Cost Snapshot)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sale_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `sale_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED DEFAULT NULL,
  `quantity` DECIMAL(12,2) NOT NULL,
  `returned_quantity` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `unit_selling_price` DECIMAL(12,2) NOT NULL,
  `unit_cost_snapshot` DECIMAL(12,2) NOT NULL,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(12,2) NOT NULL,
  `line_profit` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sale_items_sale` (`sale_id`),
  KEY `idx_sale_items_org_prod` (`organization_id`, `product_id`),
  KEY `idx_sale_items_batch` (`batch_id`),
  CONSTRAINT `fk_sale_items_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sale_items_sale`
    FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sale_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sale_items_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_sale_items_vals`
    CHECK (
      `quantity` > 0
      AND `returned_quantity` >= 0
      AND `returned_quantity` <= `quantity`
      AND `unit_selling_price` >= 0
      AND `unit_cost_snapshot` >= 0
      AND `discount_amount` >= 0
      AND `line_total` >= 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. Sales Returns
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sales_returns` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `sale_id` BIGINT UNSIGNED NOT NULL,
  `processed_by` BIGINT UNSIGNED NOT NULL,
  `return_number` VARCHAR(60) NOT NULL,
  `return_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reason` VARCHAR(255) NOT NULL,
  `total_refund` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sales_returns_org_num` (`organization_id`, `return_number`),
  KEY `idx_sales_returns_sale` (`sale_id`),
  CONSTRAINT `fk_sales_returns_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sales_returns_sale`
    FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sales_returns_user`
    FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_sales_returns_refund`
    CHECK (`total_refund` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. Sales Return Items
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sales_return_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `sales_return_id` BIGINT UNSIGNED NOT NULL,
  `sale_item_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED DEFAULT NULL,
  `quantity` DECIMAL(12,2) NOT NULL,
  `refund_amount` DECIMAL(12,2) NOT NULL,
  `restocked` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_return_items_return` (`sales_return_id`),
  KEY `idx_return_items_sale_item` (`sale_item_id`),
  CONSTRAINT `fk_return_items_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_return_items_return`
    FOREIGN KEY (`sales_return_id`) REFERENCES `sales_returns` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_return_items_sale_item`
    FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_return_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_return_items_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_return_items_vals`
    CHECK (`quantity` > 0 AND `refund_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. Stock Transactions (Immutable Inventory Movement Ledger)
-- Written exclusively by PHP InventoryService inside a PDO transaction.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED DEFAULT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `transaction_type` ENUM(
    'purchase_in',
    'stock_in',
    'sale_out',
    'sale_return',
    'stock_out',
    'damaged',
    'lost',
    'adjustment_in',
    'adjustment_out'
  ) NOT NULL,
  `quantity_change` DECIMAL(12,2) NOT NULL,
  `quantity_before` DECIMAL(12,2) NOT NULL,
  `quantity_after` DECIMAL(12,2) NOT NULL,
  `unit_cost_snapshot` DECIMAL(12,2) DEFAULT NULL,
  `reference_type` VARCHAR(40) DEFAULT NULL,
  `reference_id` BIGINT UNSIGNED DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_stock_tx_org_prod_date` (`organization_id`, `product_id`, `created_at`),
  KEY `idx_stock_tx_org_type_date` (`organization_id`, `transaction_type`, `created_at`),
  KEY `idx_stock_tx_user` (`user_id`),
  CONSTRAINT `fk_stock_tx_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_stock_tx_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_stock_tx_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_stock_tx_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_stock_tx_balances`
    CHECK (`quantity_before` >= 0 AND `quantity_after` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. Asset Categories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `asset_categories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asset_categories_org_name` (`organization_id`, `name`),
  CONSTRAINT `fk_asset_categories_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. Assets (Individually Tracked Physical Assets)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `category_id` BIGINT UNSIGNED NOT NULL,
  `asset_code` VARCHAR(64) NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `serial_number` VARCHAR(120) DEFAULT NULL,
  `purchase_date` DATE DEFAULT NULL,
  `purchase_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `warranty_expiry` DATE DEFAULT NULL,
  `asset_condition` ENUM('excellent', 'good', 'fair', 'poor', 'damaged') NOT NULL DEFAULT 'good',
  `location` VARCHAR(150) DEFAULT NULL,
  `status` ENUM('available', 'assigned', 'under_maintenance', 'damaged', 'lost', 'retired') NOT NULL DEFAULT 'available',
  `retired_at` DATE DEFAULT NULL,
  `disposal_notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assets_org_code` (`organization_id`, `asset_code`),
  KEY `idx_assets_org_status` (`organization_id`, `status`),
  KEY `idx_assets_org_warranty` (`organization_id`, `warranty_expiry`),
  KEY `idx_assets_category` (`category_id`),
  CONSTRAINT `fk_assets_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_assets_category`
    FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_assets_value`
    CHECK (`purchase_value` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. Asset Assignments (Lifecycle History + Single Active Assignment Guard)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `asset_assignments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `asset_id` BIGINT UNSIGNED NOT NULL,
  `assigned_to_user_id` BIGINT UNSIGNED NOT NULL,
  `assigned_by_user_id` BIGINT UNSIGNED NOT NULL,
  `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expected_return_date` DATE DEFAULT NULL,
  `returned_at` DATETIME DEFAULT NULL,
  `return_condition` ENUM('excellent', 'good', 'fair', 'poor', 'damaged') DEFAULT NULL,
  `transfer_from_assignment_id` BIGINT UNSIGNED DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `active_asset_guard` BIGINT UNSIGNED GENERATED ALWAYS AS (IF(`returned_at` IS NULL, `asset_id`, NULL)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_one_active_assignment` (`active_asset_guard`),
  KEY `idx_assignments_org_asset` (`organization_id`, `asset_id`, `assigned_at`),
  KEY `idx_assignments_org_assignee` (`organization_id`, `assigned_to_user_id`, `returned_at`),
  CONSTRAINT `fk_assignments_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_assignments_asset`
    FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_assignments_to_user`
    FOREIGN KEY (`assigned_to_user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_assignments_by_user`
    FOREIGN KEY (`assigned_by_user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_assignments_transfer`
    FOREIGN KEY (`transfer_from_assignment_id`) REFERENCES `asset_assignments` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. Maintenance Records (Servicing Schedules & Repair Expenses)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `maintenance_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `asset_id` BIGINT UNSIGNED NOT NULL,
  `logged_by_user_id` BIGINT UNSIGNED NOT NULL,
  `maintenance_type` ENUM('preventive', 'repair', 'inspection', 'warranty_claim') NOT NULL,
  `service_date` DATE NOT NULL,
  `next_service_date` DATE DEFAULT NULL,
  `vendor_name` VARCHAR(150) DEFAULT NULL,
  `cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `description` TEXT DEFAULT NULL,
  `status` ENUM('scheduled', 'in_progress', 'completed') NOT NULL DEFAULT 'scheduled',
  `completed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_maint_org_asset` (`organization_id`, `asset_id`),
  KEY `idx_maint_org_next_date` (`organization_id`, `next_service_date`, `status`),
  CONSTRAINT `fk_maint_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_asset`
    FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_maint_user`
    FOREIGN KEY (`logged_by_user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_maint_cost`
    CHECK (`cost` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 21. Asset Issues (Employee Issue Reporting & Admin Resolution)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `asset_issues` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `asset_id` BIGINT UNSIGNED NOT NULL,
  `reported_by_user_id` BIGINT UNSIGNED NOT NULL,
  `resolved_by_user_id` BIGINT UNSIGNED DEFAULT NULL,
  `title` VARCHAR(160) NOT NULL,
  `description` TEXT NOT NULL,
  `severity` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
  `status` ENUM('open', 'in_review', 'resolved', 'closed') NOT NULL DEFAULT 'open',
  `resolution_notes` TEXT DEFAULT NULL,
  `reported_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_issues_org_status` (`organization_id`, `status`),
  KEY `idx_issues_asset` (`asset_id`),
  CONSTRAINT `fk_issues_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_issues_asset`
    FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_issues_reporter`
    FOREIGN KEY (`reported_by_user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_issues_resolver`
    FOREIGN KEY (`resolved_by_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. Notifications (Centralized Smart Alerts & Reminders)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `target_user_id` BIGINT UNSIGNED DEFAULT NULL,
  `target_role` ENUM('all', 'admin', 'staff') NOT NULL DEFAULT 'admin',
  `alert_type` VARCHAR(50) NOT NULL,
  `alert_key` VARCHAR(120) NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `message` TEXT NOT NULL,
  `severity` ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info',
  `reference_type` VARCHAR(40) DEFAULT NULL,
  `reference_id` BIGINT UNSIGNED DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_org_read` (`organization_id`, `is_read`, `created_at`),
  KEY `idx_notif_org_key` (`organization_id`, `alert_key`),
  CONSTRAINT `fk_notif_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_notif_user`
    FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 23. Activity Logs (Immutable Audit Trail)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(50) NOT NULL,
  `entity_id` BIGINT UNSIGNED DEFAULT NULL,
  `old_values` JSON DEFAULT NULL,
  `new_values` JSON DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_org_date` (`organization_id`, `created_at`),
  KEY `idx_logs_org_user` (`organization_id`, `user_id`, `created_at`),
  KEY `idx_logs_entity` (`entity_type`, `entity_id`),
  CONSTRAINT `fk_logs_org`
    FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_logs_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- VIEWS (Read-Only Analytical Simplification)
-- ============================================================================

CREATE OR REPLACE VIEW `vw_inventory_alerts` AS
SELECT
  p.`id` AS `product_id`,
  p.`organization_id`,
  c.`name` AS `category_name`,
  p.`sku`,
  p.`name` AS `product_name`,
  p.`current_stock`,
  p.`min_stock_threshold`,
  p.`unit_of_measure`,
  CASE
    WHEN p.`current_stock` = 0 THEN 'OUT_OF_STOCK'
    WHEN p.`current_stock` <= p.`min_stock_threshold` THEN 'LOW_STOCK'
    ELSE 'NORMAL'
  END AS `stock_alert_status`
FROM `products` p
INNER JOIN `categories` c ON c.`id` = p.`category_id`
WHERE p.`status` = 'active';

CREATE OR REPLACE VIEW `vw_expiring_batches` AS
SELECT
  b.`id` AS `batch_id`,
  b.`organization_id`,
  b.`product_id`,
  p.`sku`,
  p.`name` AS `product_name`,
  b.`batch_number`,
  b.`expiry_date`,
  b.`quantity_remaining`,
  DATEDIFF(b.`expiry_date`, CURDATE()) AS `days_to_expiry`,
  CASE
    WHEN b.`expiry_date` < CURDATE() THEN 'EXPIRED'
    WHEN DATEDIFF(b.`expiry_date`, CURDATE()) <= os.`expiry_alert_days` THEN 'EXPIRING_SOON'
    ELSE 'OK'
  END AS `expiry_status`
FROM `product_batches` b
INNER JOIN `products` p ON p.`id` = b.`product_id`
INNER JOIN `organization_settings` os ON os.`organization_id` = b.`organization_id`
WHERE b.`status` = 'active'
  AND b.`quantity_remaining` > 0
  AND b.`expiry_date` IS NOT NULL;

CREATE OR REPLACE VIEW `vw_asset_warranty_maintenance` AS
SELECT
  a.`id` AS `asset_id`,
  a.`organization_id`,
  a.`asset_code`,
  a.`name` AS `asset_name`,
  a.`status`,
  a.`asset_condition`,
  a.`warranty_expiry`,
  DATEDIFF(a.`warranty_expiry`, CURDATE()) AS `warranty_days_left`,
  (
    SELECT MIN(m.`next_service_date`)
    FROM `maintenance_records` m
    WHERE m.`asset_id` = a.`id`
      AND m.`next_service_date` IS NOT NULL
      AND m.`status` <> 'completed'
  ) AS `upcoming_service_date`
FROM `assets` a
WHERE a.`status` <> 'retired';

CREATE OR REPLACE VIEW `vw_monthly_sales_summary` AS
SELECT
  s.`organization_id`,
  DATE_FORMAT(s.`sale_date`, '%Y-%m') AS `sales_month`,
  COUNT(*) AS `invoice_count`,
  COALESCE(SUM(s.`total_amount`), 0.00) AS `total_revenue`,
  COALESCE(SUM(s.`total_cost`), 0.00) AS `total_cost`,
  COALESCE(SUM(s.`gross_profit`), 0.00) AS `gross_profit`
FROM `sales` s
WHERE s.`status` <> 'returned'
GROUP BY s.`organization_id`, DATE_FORMAT(s.`sale_date`, '%Y-%m');

-- ============================================================================
-- STORED PROCEDURE (Transparent Deterministic Restock Recommendations)
-- ============================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS `sp_get_restock_recommendations`$$
CREATE PROCEDURE `sp_get_restock_recommendations`(IN `p_org_id` BIGINT UNSIGNED)
BEGIN
  /*
    Formula:
      ADS = Units sold in last 30 days / 30.0
      Estimated Lead-Time Demand = ADS * Lead Time (days)
      Reorder Requirement = Estimated Lead-Time Demand + Safety Stock
      Available Inventory Position = current_stock + Pending Ordered Incoming Stock
      Suggested Purchase Qty = GREATEST(0, ROUND(Reorder Requirement - Available Position, 2))
  */
  SELECT
    p.`id` AS `product_id`,
    p.`sku`,
    p.`name` AS `product_name`,
    p.`current_stock`,
    COALESCE(pending.`incoming_qty`, 0.00) AS `pending_incoming_stock`,
    ROUND(COALESCE(sales30.`units_sold_30d`, 0.00) / 30.0, 4) AS `avg_daily_sales`,
    COALESCE(p.`reorder_lead_time_days`, os.`default_lead_time_days`, 7) AS `lead_time_days`,
    p.`safety_stock`,
    ROUND(
      (COALESCE(sales30.`units_sold_30d`, 0.00) / 30.0)
      * COALESCE(p.`reorder_lead_time_days`, os.`default_lead_time_days`, 7),
      2
    ) AS `estimated_lead_time_demand`,
    ROUND(
      (
        (COALESCE(sales30.`units_sold_30d`, 0.00) / 30.0)
        * COALESCE(p.`reorder_lead_time_days`, os.`default_lead_time_days`, 7)
      ) + p.`safety_stock`,
      2
    ) AS `reorder_requirement`,
    GREATEST(
      0.00,
      ROUND(
        (
          (
            (COALESCE(sales30.`units_sold_30d`, 0.00) / 30.0)
            * COALESCE(p.`reorder_lead_time_days`, os.`default_lead_time_days`, 7)
          ) + p.`safety_stock`
        ) - (p.`current_stock` + COALESCE(pending.`incoming_qty`, 0.00)),
        2
      )
    ) AS `suggested_purchase_qty`
  FROM `products` p
  INNER JOIN `organization_settings` os
    ON os.`organization_id` = p.`organization_id`
  LEFT JOIN (
    SELECT
      si.`product_id`,
      SUM(si.`quantity` - si.`returned_quantity`) AS `units_sold_30d`
    FROM `sale_items` si
    INNER JOIN `sales` s ON s.`id` = si.`sale_id`
    WHERE s.`organization_id` = `p_org_id`
      AND s.`sale_date` >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      AND s.`status` <> 'returned'
    GROUP BY si.`product_id`
  ) sales30 ON sales30.`product_id` = p.`id`
  LEFT JOIN (
    SELECT
      pi.`product_id`,
      SUM(pi.`quantity`) AS `incoming_qty`
    FROM `purchase_items` pi
    INNER JOIN `purchases` pur ON pur.`id` = pi.`purchase_id`
    WHERE pur.`organization_id` = `p_org_id`
      AND pur.`status` = 'ordered'
    GROUP BY pi.`product_id`
  ) pending ON pending.`product_id` = p.`id`
  WHERE p.`organization_id` = `p_org_id`
    AND p.`status` = 'active'
  ORDER BY `suggested_purchase_qty` DESC, p.`current_stock` ASC;
END$$

-- ============================================================================
-- AUDIT IMMUTABILITY TRIGGERS (No Duplicate Stock-Mutation Triggers!)
-- ============================================================================
DROP TRIGGER IF EXISTS `trg_stock_transactions_no_delete`$$
CREATE TRIGGER `trg_stock_transactions_no_delete`
BEFORE DELETE ON `stock_transactions`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Deleting historical stock_transactions rows is prohibited for audit integrity.';
END$$

DROP TRIGGER IF EXISTS `trg_activity_logs_no_delete`$$
CREATE TRIGGER `trg_activity_logs_no_delete`
BEFORE DELETE ON `activity_logs`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Deleting historical activity_logs rows is prohibited for audit integrity.';
END$$

DELIMITER ;

-- Record baseline migration version
INSERT INTO `schema_migrations` (`version`, `description`)
VALUES ('001_initial_schema', 'Baseline 23-table 3NF schema, views, restock SP, and audit triggers')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);
