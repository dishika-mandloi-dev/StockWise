-- ============================================================================
-- StockWise Phase 01 Verification Script
-- Purpose: Verify tables, InnoDB engine, utf8mb4, CHECK constraints,
--          single-active-assignment guard, views, stored procedure & triggers.
-- Run AFTER database/schema.sql and database/seed_demo.sql
-- ============================================================================

USE `stockwise_db`;

-- 1. Verify all 24 tables exist with InnoDB engine & utf8mb4 collation
SELECT
  TABLE_NAME,
  ENGINE,
  TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'stockwise_db'
  AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

-- 2. Verify all 4 Views exist
SELECT TABLE_NAME AS view_name
FROM information_schema.VIEWS
WHERE TABLE_SCHEMA = 'stockwise_db'
ORDER BY TABLE_NAME;

-- 3. Verify Stored Procedure & Triggers exist
SHOW PROCEDURE STATUS WHERE Db = 'stockwise_db';
SHOW TRIGGERS FROM `stockwise_db`;

-- 4. Verify Multi-Tenant Isolation Query (Org 1 sees only Org 1 products)
SELECT id, organization_id, sku, name, current_stock
FROM `products`
WHERE `organization_id` = 1;

-- 5. Verify Views return valid data
SELECT * FROM `vw_inventory_alerts` WHERE `organization_id` = 1;
SELECT * FROM `vw_expiring_batches` WHERE `organization_id` = 2;
SELECT * FROM `vw_asset_warranty_maintenance` WHERE `organization_id` = 1;
SELECT * FROM `vw_monthly_sales_summary` WHERE `organization_id` = 1;

-- 6. Verify Restock Stored Procedure
CALL `sp_get_restock_recommendations`(1);

-- 7. Negative Test Examples (Run individually — expected to FAIL with constraint errors!)
-- [Test A] Negative stock CHECK constraint (Expected ERROR 3819):
-- UPDATE `products` SET `current_stock` = -5.00 WHERE `id` = 1;

-- [Test B] Duplicate active asset assignment guard (Expected ERROR 1062 Duplicate entry for uq_one_active_assignment):
-- INSERT INTO `asset_assignments` (`organization_id`, `asset_id`, `assigned_to_user_id`, `assigned_by_user_id`)
-- VALUES (1, 1, 1, 1);

-- [Test C] Immutable stock_transactions delete protection (Expected ERROR 1644 / SQLSTATE 45000):
-- DELETE FROM `stock_transactions` WHERE `organization_id` = 1 LIMIT 1;
