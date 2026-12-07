-- ============================================================================
-- StockWise - Phase 10 Migration: Lightweight Query Performance Indexes
-- ============================================================================

USE `stockwise_db`;

ALTER TABLE `sales`
  ADD INDEX `idx_sales_org_date_status` (`organization_id`, `sale_date`, `status`);

ALTER TABLE `purchases`
  ADD INDEX `idx_purchases_org_date_status` (`organization_id`, `purchase_date`, `status`);

ALTER TABLE `stock_transactions`
  ADD INDEX `idx_stock_tx_org_date` (`organization_id`, `created_at`);

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('004_phase10_performance_indexes', 'Add composite indexes for analytics date filters and stock movement logs');
