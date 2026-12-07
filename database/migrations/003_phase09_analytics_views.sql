-- ============================================================================
-- StockWise - Phase 09 Migration: Read-Only Business Analytics SQL Views
-- ============================================================================

USE `stockwise_db`;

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
