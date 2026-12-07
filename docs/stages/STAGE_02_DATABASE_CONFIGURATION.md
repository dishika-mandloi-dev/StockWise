# Stage 2: Database Configuration, Compatibility Fix & Verification Guide

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Database Name:** `stockwise_db` (`MySQL80`, `8.0.46`, `127.0.0.1:3306`)  
**Stage Status:** **Verified & Completed (User-Verified on Local MySQL80 `8.0.46`)**  
*(Database structure & PDO connectivity verified; Stage 4 functional/application feature testing remains pending.)*

---

## 1. Root Cause & Compatibility Fix

### What Happened During the Initial Import
`stockwise_db` stopped at **19 tables, 0 views, 0 stored procedures, 0 triggers, and an empty `schema_migrations` table** right at Table #20 (`asset_assignments`).
- **Root Cause (`ERROR 3104`):** In `database/schema.sql`, `asset_assignments.active_asset_guard` is a `STORED` generated column referencing `asset_id` (`IF(returned_at IS NULL, asset_id, NULL)`), while `fk_assignments_asset` used `ON UPDATE CASCADE`. MySQL 8.0 prohibits `ON UPDATE CASCADE` on a base column of a `STORED` generated column.
- **Verification:** Audited all files in `services/` and `api/` — `assets.id` is an immutable `AUTO_INCREMENT` surrogate PK and is **never** updated in application code.
- **Solution Applied:**
  1. Updated `fk_assignments_asset` in `database/schema.sql` to `ON DELETE RESTRICT ON UPDATE RESTRICT`, preserving `active_asset_guard` (`STORED`) and `UNIQUE KEY uq_one_active_assignment` (enforcing max 1 active custodian per asset).
  2. Verified no other `GENERATED ALWAYS` columns or MariaDB-only `IF NOT EXISTS` clauses exist across `schema.sql` or `migrations/001`–`004`.
  3. Created `database/migrations/repair_stage2_partial_import.sql` to safely add the **5 missing tables**, **8 views**, **1 stored procedure**, **2 triggers**, conditional `002` columns & `004` indexes (checked via `information_schema`), and `schema_migrations` entries **only after** each step succeeds — without dropping `stockwise_db` or disabling foreign keys.

---

## 2. Step-by-Step Local Execution Guide (One Step at a Time)

> **Security Rule:** Run these in your own Windows PowerShell inside `C:\Users\dell\Downloads\StockWise`. Never paste your MySQL passwords into chat.

### Step 1: Take a Safe Backup of Your Existing 19-Table Database
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe' -h 127.0.0.1 -P 3306 -u root -p --single-transaction stockwise_db > stockwise_pre_repair_backup.sql
```

### Step 2: Run the Safe Incremental Repair Script
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root -p -e "SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/repair_stage2_partial_import.sql;"
```

### Step 3: Verify All 24 Tables, 8 Views, 1 SP, 2 Triggers & 4 Migrations
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p -e "USE stockwise_db; SELECT version, applied_at FROM schema_migrations ORDER BY id; SELECT COUNT(*) AS base_tables FROM information_schema.TABLES WHERE TABLE_SCHEMA='stockwise_db' AND TABLE_TYPE='BASE TABLE'; SELECT COUNT(*) AS views_cnt FROM information_schema.VIEWS WHERE TABLE_SCHEMA='stockwise_db'; SHOW PROCEDURE STATUS WHERE Db='stockwise_db'; SHOW TRIGGERS FROM stockwise_db;"
```

### Step 4: Create Dedicated Least-Privilege User (`stockwise_user`)
Replace `[YOUR_STRONG_PASSWORD]` locally when running:
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p -e "CREATE USER IF NOT EXISTS 'stockwise_user'@'127.0.0.1' IDENTIFIED BY '[YOUR_STRONG_PASSWORD]'; CREATE USER IF NOT EXISTS 'stockwise_user'@'localhost' IDENTIFIED BY '[YOUR_STRONG_PASSWORD]'; GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON stockwise_db.* TO 'stockwise_user'@'127.0.0.1'; GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON stockwise_db.* TO 'stockwise_user'@'localhost'; FLUSH PRIVILEGES;"
```

### Step 5: Update `.env` Password Locally
Open `C:\Users\dell\Downloads\StockWise\.env` (protected by `.gitignore` and `.htaccess`) and set `DB_PASS="[YOUR_STRONG_PASSWORD]"` matching Step 4.

### Step 6: Import Demo Seed Data (Only If `organizations` Is Empty)
First check if organizations already exist:
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p -e "SELECT COUNT(*) AS org_count FROM stockwise_db.organizations;"
```
If `org_count` is `0`, import demo data (and re-run `phase01_db_test.sql`):
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root -p -e "SOURCE C:/Users/dell/Downloads/StockWise/database/seed_demo.sql; SOURCE C:/Users/dell/Downloads/StockWise/tests/phase01_db_test.sql;"
```

### Step 7: Test PHP PDO Connectivity
```powershell
& 'C:\xampp\php\php.exe' tests\test_db_connection.php
```
Confirm it outputs `[PASS]` for MySQL `8.0.46`, `stockwise_db`, `InnoDB`, `ATTR_EMULATE_PREPARES = false`, and `24` tables.

---

## 3. Actual Test & Audit Results (Stage 2)

| Check | Observed Result | Status |
| :--- | :--- | :---: |
| Asset PK Immutability Check | Verified `assets.id` is never updated in `services/*.php` or `api/*.php` | **PASS** |
| MySQL 8.0 SQL Compatibility Audit | Fixed `fk_assignments_asset` (`ON UPDATE RESTRICT`); verified zero other `STORED`+FK conflicts or MariaDB-only `IF NOT EXISTS` clauses | **FIXED & PASS** |
| `.env` & Protection Check | `.env` exists locally; excluded by `.gitignore` and blocked by `.htaccess` | **PASS** |
| Sandbox `php tests/test_db_connection.php` | Failed with `SQLSTATE[HY000] [2002]` (sandbox blocks TCP `127.0.0.1:3306`) | **BLOCKED IN SANDBOX** |
| Local `repair_stage2_partial_import.sql` & `migrations 001–004` | Executed locally by user: **24/24** InnoDB (`utf8mb4_unicode_ci`) tables, **8/8** views, **1/1** SP (`sp_get_restock_recommendations`), **2/2** triggers, **4/4** `schema_migrations` records (`001`–`004`) | **PASS (Structure Verified)** |
| Dedicated `stockwise_user` & `.env` | Created & verified locally without exposing credentials | **PASS** |
| Local `tests/phase01_db_test.sql` & `tests/test_db_connection.php` | Executed locally by user: MySQL `8.0.46`, `stockwise_db`, `InnoDB`, `ATTR_EMULATE_PREPARES = false`, `Base Tables Found: 24` | **PASS (PDO & Structure Verified)** |
| Stage 4 Functional & App CRUD Testing | Multi-tenant app workflows (Auth, Inventory, Sales, Assets, Alerts, Analytics) | **PENDING (Stage 4)** |

---

## 4. Key DBMS Concepts for Viva

- **Referential Integrity & `STORED` Generated Columns:** MySQL 8.0 forbids cascade actions (`ON UPDATE CASCADE`) on columns feeding a `STORED` generated column because cascade updates could desynchronize stored index state; using `ON UPDATE RESTRICT` keeps surrogate PKs immutable and preserves `UNIQUE (active_asset_guard)`.
- **Idempotent Migrations:** Checking `information_schema.COLUMNS` and `information_schema.STATISTICS` before running `ALTER TABLE` prevents duplicate-column (`1060`) or duplicate-index (`1061`) failures on partially initialized databases.
- **Least-Privilege DB User:** `stockwise_user` receives only `SELECT, INSERT, UPDATE, DELETE, EXECUTE` on `stockwise_db.*` — protecting unrelated MySQL schemas and blocking unintended DDL.
