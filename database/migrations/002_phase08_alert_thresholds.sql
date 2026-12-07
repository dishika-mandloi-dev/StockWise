-- ============================================================================
-- StockWise - Phase 08 Migration: Configurable Warranty, Maintenance & Lookback Thresholds
-- ============================================================================

USE `stockwise_db`;

ALTER TABLE `organization_settings`
  ADD COLUMN `warranty_alert_days` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `safety_stock_days`,
  ADD COLUMN `maintenance_alert_days` INT UNSIGNED NOT NULL DEFAULT 14 AFTER `warranty_alert_days`,
  ADD COLUMN `restock_lookback_days` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `maintenance_alert_days`;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('002_phase08_alert_thresholds', 'Add warranty_alert_days, maintenance_alert_days, and restock_lookback_days to organization_settings');
