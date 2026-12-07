-- ============================================================================
-- Migration: 001_initial_schema.sql
-- Purpose:   Baseline version marker matching database/schema.sql.
--            For a clean installation, run database/schema.sql first.
-- ============================================================================

USE `stockwise_db`;

INSERT INTO `schema_migrations` (`version`, `description`)
VALUES ('001_initial_schema', 'Baseline 23-table 3NF schema, views, restock SP, and audit triggers')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);
