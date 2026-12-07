-- ============================================================================
-- StockWise - Safe Incremental Repair & Migration Script (Stage 2)
-- Purpose:   Completes a partially imported stockwise_db (19 tables -> 24 tables,
--            8 views, 1 SP, 2 triggers) WITHOUT dropping existing tables or data,
--            and safely applies migrations 002-004 only where not yet present.
-- ============================================================================

USE `stockwise_db`;

-- ----------------------------------------------------------------------------
-- 1. Create the 5 Missing Tables (with MySQL 8.0-compatible fk_assignments_asset)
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

-- ----------------------------------------------------------------------------
-- 2. Baseline Views (4 Views from schema.sql)
-- ----------------------------------------------------------------------------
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

-- ----------------------------------------------------------------------------
-- 3. Stored Procedure & Audit Immutability Triggers
-- ----------------------------------------------------------------------------
DELIMITER $$

DROP PROCEDURE IF EXISTS `sp_get_restock_recommendations`$$
CREATE PROCEDURE `sp_get_restock_recommendations`(IN `p_org_id` BIGINT UNSIGNED)
BEGIN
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

-- Record 001 ONLY after all 24 tables, 4 baseline views, 1 SP, and 2 triggers succeeded
INSERT INTO `schema_migrations` (`version`, `description`)
VALUES ('001_initial_schema', 'Baseline 23-table 3NF schema, views, restock SP, and audit triggers')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- 4. Safe Migration 002 (Check Existing Columns Before Altering)
-- ----------------------------------------------------------------------------
SET @sql_m2_c1 = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'organization_settings' AND COLUMN_NAME = 'warranty_alert_days') = 0,
  'ALTER TABLE `organization_settings` ADD COLUMN `warranty_alert_days` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `safety_stock_days`',
  'SELECT ''Column warranty_alert_days already exists'' AS info'
);
PREPARE stmt_m2_c1 FROM @sql_m2_c1; EXECUTE stmt_m2_c1; DEALLOCATE PREPARE stmt_m2_c1;

SET @sql_m2_c2 = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'organization_settings' AND COLUMN_NAME = 'maintenance_alert_days') = 0,
  'ALTER TABLE `organization_settings` ADD COLUMN `maintenance_alert_days` INT UNSIGNED NOT NULL DEFAULT 14 AFTER `warranty_alert_days`',
  'SELECT ''Column maintenance_alert_days already exists'' AS info'
);
PREPARE stmt_m2_c2 FROM @sql_m2_c2; EXECUTE stmt_m2_c2; DEALLOCATE PREPARE stmt_m2_c2;

SET @sql_m2_c3 = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'organization_settings' AND COLUMN_NAME = 'restock_lookback_days') = 0,
  'ALTER TABLE `organization_settings` ADD COLUMN `restock_lookback_days` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `maintenance_alert_days`',
  'SELECT ''Column restock_lookback_days already exists'' AS info'
);
PREPARE stmt_m2_c3 FROM @sql_m2_c3; EXECUTE stmt_m2_c3; DEALLOCATE PREPARE stmt_m2_c3;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('002_phase08_alert_thresholds', 'Add warranty_alert_days, maintenance_alert_days, and restock_lookback_days to organization_settings');

-- ----------------------------------------------------------------------------
-- 5. Safe Migration 003 (4 Analytics Read-Only Views)
-- ----------------------------------------------------------------------------
CREATE OR REPLACE VIEW `vw_daily_sales_summary` AS
SELECT
  s.`organization_id`,
  DATE(s.`sale_date`) AS `sales_day`,
  COUNT(*) AS `invoice_count`,
  COALESCE(SUM(s.`total_amount`), 0.00) AS `total_revenue`,
  COALESCE(SUM(s.`total_cost`), 0.00) AS `total_cost`,
  COALESCE(SUM(s.`gross_profit`), 0.00) AS `gross_profit`
FROM `sales` s
WHERE s.`status` <> 'returned'
GROUP BY s.`organization_id`, DATE(s.`sale_date`);

CREATE OR REPLACE VIEW `vw_category_inventory_valuation` AS
SELECT
  c.`organization_id`,
  c.`id` AS `category_id`,
  c.`name` AS `category_name`,
  COUNT(p.`id`) AS `product_count`,
  COALESCE(SUM(p.`current_stock`), 0.00) AS `total_units`,
  COALESCE(SUM(p.`current_stock` * p.`weighted_avg_cost`), 0.00) AS `cost_value`,
  COALESCE(SUM(p.`current_stock` * p.`selling_price`), 0.00) AS `retail_value`
FROM `categories` c
LEFT JOIN `products` p
  ON p.`category_id` = c.`id`
 AND p.`organization_id` = c.`organization_id`
 AND p.`status` = 'active'
WHERE c.`status` = 'active'
GROUP BY c.`organization_id`, c.`id`, c.`name`;

CREATE OR REPLACE VIEW `vw_supplier_purchase_summary` AS
SELECT
  sup.`organization_id`,
  sup.`id` AS `supplier_id`,
  sup.`name` AS `supplier_name`,
  COUNT(CASE WHEN pu.`status` <> 'cancelled' THEN pu.`id` END) AS `purchase_count`,
  COALESCE(SUM(CASE WHEN pu.`status` <> 'cancelled' THEN pu.`total_amount` ELSE 0.00 END), 0.00) AS `total_spend`,
  COALESCE(SUM(CASE WHEN pu.`status` <> 'cancelled' THEN pu.`paid_amount` ELSE 0.00 END), 0.00) AS `total_paid`,
  COALESCE(SUM(CASE WHEN pu.`status` <> 'cancelled' THEN (pu.`total_amount` - pu.`paid_amount`) ELSE 0.00 END), 0.00) AS `pending_dues`,
  MAX(CASE WHEN pu.`status` <> 'cancelled' THEN DATE(pu.`purchase_date`) END) AS `last_purchase_date`
FROM `suppliers` sup
LEFT JOIN `purchases` pu
  ON pu.`supplier_id` = sup.`id`
 AND pu.`organization_id` = sup.`organization_id`
GROUP BY sup.`organization_id`, sup.`id`, sup.`name`;

CREATE OR REPLACE VIEW `vw_asset_status_distribution` AS
SELECT
  a.`organization_id`,
  a.`status`,
  COUNT(*) AS `asset_count`,
  COALESCE(SUM(a.`purchase_value`), 0.00) AS `total_purchase_value`
FROM `assets` a
GROUP BY a.`organization_id`, a.`status`;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('003_phase09_analytics_views', 'Add daily sales, category valuation, supplier summary, and asset status distribution views');

-- ----------------------------------------------------------------------------
-- 6. Safe Migration 004 (Check Existing Indexes Before Adding)
-- ----------------------------------------------------------------------------
SET @sql_m4_i1 = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND INDEX_NAME = 'idx_sales_org_date_status') = 0,
  'ALTER TABLE `sales` ADD INDEX `idx_sales_org_date_status` (`organization_id`, `sale_date`, `status`)',
  'SELECT ''Index idx_sales_org_date_status already exists'' AS info'
);
PREPARE stmt_m4_i1 FROM @sql_m4_i1; EXECUTE stmt_m4_i1; DEALLOCATE PREPARE stmt_m4_i1;

SET @sql_m4_i2 = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchases' AND INDEX_NAME = 'idx_purchases_org_date_status') = 0,
  'ALTER TABLE `purchases` ADD INDEX `idx_purchases_org_date_status` (`organization_id`, `purchase_date`, `status`)',
  'SELECT ''Index idx_purchases_org_date_status already exists'' AS info'
);
PREPARE stmt_m4_i2 FROM @sql_m4_i2; EXECUTE stmt_m4_i2; DEALLOCATE PREPARE stmt_m4_i2;

SET @sql_m4_i3 = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transactions' AND INDEX_NAME = 'idx_stock_tx_org_date') = 0,
  'ALTER TABLE `stock_transactions` ADD INDEX `idx_stock_tx_org_date` (`organization_id`, `created_at`)',
  'SELECT ''Index idx_stock_tx_org_date already exists'' AS info'
);
PREPARE stmt_m4_i3 FROM @sql_m4_i3; EXECUTE stmt_m4_i3; DEALLOCATE PREPARE stmt_m4_i3;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('004_phase10_performance_indexes', 'Add composite indexes for analytics date filters and stock movement logs');
