# Phase 01: Database Designing and Setup — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 01 (Database Architecture, DDL & PDO Connectivity)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 01 — Database Designing and Setup
- **Purpose of This Phase:** A DBMS mini project stands on the quality of its relational database. *Agar database structure weak ho, toh poora application bugs se bhar jata hai.* In Phase 01, we convert our Phase 00 blueprint into an actual MySQL 8.0 DDL script (`database/schema.sql`), add optional demo seed data (`database/seed_demo.sql`), build a secure reusable PHP PDO connection (`config/database.php`), set up safe `.env` config templates, and prepare versioned migrations.
- **Problems Solved:**
  1. Prevents negative inventory (`CHECK (current_stock >= 0)`) even if PHP validation is bypassed.
  2. Prevents an asset from having two active employee assignments simultaneously (`uq_one_active_assignment`).
  3. Prevents SQL injection at the connection layer by disabling emulated prepares (`ATTR_EMULATE_PREPARES => false`).
  4. Protects financial & stock audit history (`trg_stock_transactions_no_delete`, `trg_activity_logs_no_delete`).
  5. Keeps real passwords out of Git using `.env.example` and `.gitignore`.
- **Features / Deliverables Completed:**
  - Verified local MySQL 8.0 (`8.0.46`, `MySQL80` Running) & checked PHP availability.
  - Updated `docs/DATABASE_DESIGN.md` with Mermaid ER Diagram, Cardinalities, and Functional Dependency (1NF–3NF) diagrams.
  - Authored `database/schema.sql` (24 InnoDB `utf8mb4` tables, 4 SQL Views, 1 Stored Procedure, 2 Audit Triggers).
  - Authored `database/seed_demo.sql`, `database/migrations/README.md`, `database/migrations/001_initial_schema.sql`.
  - Authored `config/app.php`, `config/database.php`, `.env.example`, `.gitignore`.
  - Authored verification scripts `tests/phase01_db_test.sql` and `tests/test_db_connection.php`.

---

## B. Concepts Required to Understand This Phase

### 1. Storage Engine: Why `InnoDB` and `utf8mb4`?
- **InnoDB:** Supports **ACID transactions** (`COMMIT`/`ROLLBACK`), **Foreign Keys** (`REFERENCES`), and **Row-Level Locking** (`SELECT ... FOR UPDATE`). Older `MyISAM` lacks transactions and foreign keys — never use MyISAM for financial or inventory systems!
- **`utf8mb4_unicode_ci`:** Full UTF-8 encoding supporting Hindi/regional text, special characters, and currency symbols like `₹` without corruption.

### 2. Keys in Relational DBMS
- **Primary Key (PK):** Uniquely identifies every row (`id BIGINT UNSIGNED AUTO_INCREMENT`).
- **Candidate Key:** Any minimal set of columns that can uniquely identify a row — e.g., `users.email` or `(organization_id, sku)` in `products`.
- **Foreign Key (FK):** Links a child row to a parent PK (`products.category_id -> categories.id`), enforcing **Referential Integrity**.
- **Composite Index:** An index on multiple columns like `KEY idx_products_org_status (organization_id, status)`. *Kyunki har query mein `organization_id` pehle aata hai, composite index `organization_id` ko leftmost column rakhta hai for fast lookups!*

### 3. Normalization (1NF -> 2NF -> 3NF)
- **1NF (First Normal Form):** Atomic columns, no repeating groups. Instead of storing `"Mouse x2, Keyboard x1"` in one `sales.items` column, each item gets its own row in `sale_items`.
- **2NF (Second Normal Form):** No partial dependency. Non-key columns in `sale_items` depend on the full line-item key, while invoice header fields (`sale_date`, `customer_id`) live in `sales`.
- **3NF (Third Normal Form):** No transitive dependency (`A -> B -> C`). Supplier name/phone depend on `supplier_id` (kept in `suppliers`), not repeated inside `purchases`. Organization settings depend on `organization_id` (kept in `organization_settings`).

### 4. PHP PDO (PHP Data Objects)
- PDO is PHP's built-in database abstraction layer. Instead of old insecure string-concatenated `mysqli` queries, PDO uses **Prepared Statements** where SQL structure and user data are sent separately — stopping SQL Injection completely.

---

## C. Files Created or Modified

| File Path | Purpose | Why Needed | Connects To |
| :--- | :--- | :--- | :--- |
| `.gitignore` | Ignores `.env`, `*.log`, IDE folders | Prevents leaking secrets to Git | `.env` (local only) |
| `.env.example` | Safe environment template | Documents required DB keys safely | `config/app.php` |
| `config/app.php` | Loads `.env`, defines constants & timezone | Zero-dependency configuration loader | `config/database.php` |
| `config/database.php` | Singleton `Database::getConnection()` / `getDB()` | One reusable secure PDO factory | All future `services/*.php` & `tests/` |
| `database/schema.sql` | Complete MySQL 8.0 DDL (24 tables, 4 views, 1 SP, 2 triggers) | Creates `stockwise_db` cleanly | MySQL 8.0 Server |
| `database/seed_demo.sql` | Optional 2-tenant demo dataset | Helps test views, SP & multi-tenancy | `database/schema.sql` |
| `database/migrations/README.md` | Migration naming & safety rules | Guides future incremental DB updates | `schema_migrations` |
| `database/migrations/001_initial_schema.sql` | Baseline migration marker | Records `001_initial_schema` version | `schema_migrations` |
| `tests/phase01_db_test.sql` | SQL verification & negative constraint tests | Validates tables, views, SP & checks | `stockwise_db` |
| `tests/test_db_connection.php` | PHP CLI PDO connection test | Confirms PHP connects cleanly to MySQL | `config/database.php` |
| `docs/DATABASE_DESIGN.md` | Updated with ER, FD & consistency strategy | Complete DB documentation | Viva & Phase 02+ |
| `docs/DECISIONS.md` | Added `ADR-007` (`ordered` vs `confirmed` PO) | Explains restock PO logic | `sp_get_restock_recommendations` |

---

## D. Feature-by-Feature Explanation

### 1. Complete 24-Table Relational Schema (`database/schema.sql`)
- **What it does:** Creates `stockwise_db` with `schema_migrations` plus 23 domain tables across Tenant/Auth, Inventory, Purchases, Sales/Returns, Assets/Maintenance, and Notifications/Audit.
- **Why needed:** Gives every StockWise module a normalized, constraint-protected home.
- **Error & Integrity Enforcement:** `STRICT_TRANS_TABLES`, `CHECK` constraints (`current_stock >= 0`, `returned_quantity <= quantity`), `ON DELETE RESTRICT` on historical references, and `UNIQUE` tenant-scoped candidate keys like `(organization_id, sku)` and `(organization_id, invoice_number)`.

### 2. Single Active Asset Assignment Guard (`asset_assignments`)
- **What it does:** Prevents assigning an asset to two employees at the same time at the MySQL level.
- **How it works:** Computed column `active_asset_guard` stores `asset_id` whenever `returned_at IS NULL`, and `NULL` once returned. Because MySQL `UNIQUE` indexes block duplicate non-NULL numbers while allowing unlimited `NULL`s, an asset can have 50 past returned records (`NULL`) and **at most 1** active assignment!

### 3. Views, Stored Procedure & Audit Triggers
- **4 Views:** `vw_inventory_alerts`, `vw_expiring_batches`, `vw_asset_warranty_maintenance`, `vw_monthly_sales_summary` simplify common dashboard & alert queries without duplicating logic.
- **1 Stored Procedure:** `sp_get_restock_recommendations(IN p_org_id)` computes 30-day Average Daily Sales, lead-time demand, safety stock, pending `'ordered'` POs, and `suggested_purchase_qty` cleanly in SQL.
- **2 Audit Triggers:** `trg_stock_transactions_no_delete` and `trg_activity_logs_no_delete` block `DELETE` statements on audit tables via `SIGNAL SQLSTATE '45000'`. **Crucially**, we put **zero** stock-updating triggers on `purchase_items` or `sale_items` so PHP `InventoryService` remains the single transactional stock writer.

### 4. Reusable PHP PDO Connection (`config/database.php`)
- **What it does:** Reads `.env` via `config/app.php`, creates one `PDO` instance per PHP request (Singleton pattern), sets `utf8mb4`, `STRICT_TRANS_TABLES`, `ERRMODE_EXCEPTION`, and `ATTR_EMULATE_PREPARES => false`.
- **Error Handling:** Catches `PDOException`, logs technical details privately with `error_log()`, and throws a clean generic `RuntimeException` so DB usernames/passwords never appear on screen.

---

## E. Important Code Walkthrough

### 1. Reusable PDO Connection (`config/database.php`, lines 40–77)
```php
$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
    $host, $port, $dbName, $charset
);

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_STRINGIFY_FETCHES  => false,
];
```
- **Line-by-line meaning:**
  - `ERRMODE_EXCEPTION`: Any SQL error throws a catchable exception (critical for rolling back `PDO` transactions!).
  - `FETCH_ASSOC`: Rows return as clean associative arrays (`$row['sku']`) instead of duplicated numeric + string keys.
  - `ATTR_EMULATE_PREPARES => false`: Forces MySQL 8.0 to parse SQL queries and bound parameters separately — the strongest defense against SQL Injection.

### 2. Built-in `.env` Loader (`config/app.php`, `stockwise_load_env()`)
- Uses PHP's native `file()`, `explode('=', $trimmed, 2)`, and `$_ENV` without installing Composer or external libraries. Comments (`#`) are skipped and quotes around values are stripped cleanly.

### 3. Single Active Assignment Constraint (`database/schema.sql`, `asset_assignments`)
```sql
`active_asset_guard` BIGINT UNSIGNED GENERATED ALWAYS AS (IF(`returned_at` IS NULL, `asset_id`, NULL)) STORED,
PRIMARY KEY (`id`),
UNIQUE KEY `uq_one_active_assignment` (`active_asset_guard`)
```
- *Hinglish mein:* Jab tak laptop wapas nahi hota (`returned_at IS NULL`), `active_asset_guard` mein laptop ka `asset_id` rehta hai — toh doosri active entry insert karte hi MySQL `Duplicate entry` error de deta hai. Jaise hi laptop return hota hai (`returned_at` fill hota hai), guard `NULL` ban jata hai, aur naya assignment allow ho jata hai!

### 4. Restock Stored Procedure (`database/schema.sql`, `sp_get_restock_recommendations`)
- Joins `products` + `organization_settings` + 30-day `sale_items` subquery + pending `'ordered'` `purchase_items` subquery for `p_org_id`, returning `GREATEST(0.00, ROUND((ADS * lead_time + safety_stock) - (current_stock + pending_incoming_stock), 2))`.

---

## F. Database Explanation (ER, Normalization & Costing)

### Complete Entity-Relationship Summary
- `organizations` (1) -> `organization_settings` (1)
- `organizations` (1) -> `users`, `categories`, `suppliers`, `customers`, `asset_categories`, `notifications`, `activity_logs` (N)
- `categories` (1) -> `products` (N) -> `product_batches` (N), `stock_transactions` (N)
- `purchases` (1) -> `purchase_items` (N) <- `products` (1) *(resolving M:N)*
- `sales` (1) -> `sale_items` (N) <- `products` (1) *(resolving M:N)*
- `sales` (1) -> `sales_returns` (N) -> `sales_return_items` (N)
- `assets` (1) -> `asset_assignments` (N, max 1 active), `maintenance_records` (N), `asset_issues` (N)

### Inventory Costing & Consistency Strategy
1. **Weighted Average Cost (WAC):** Updated only when a purchase transitions to `'confirmed'` inside a PHP transaction:
   $$\text{New WAC} = \frac{(\text{Old Stock} \times \text{Old WAC}) + (\text{Purchased Qty} \times \text{Unit Cost})}{\text{Old Stock} + \text{Purchased Qty}}$$
2. **Historical Snapshot:** At sale time, `sale_items.unit_cost_snapshot = products.weighted_avg_cost` and `line_profit = line_total - (quantity * unit_cost_snapshot)`.
3. **Row Locking (`FOR UPDATE`):** Inside `beginTransaction()`, PHP locks the product row (`SELECT ... FOR UPDATE`) before validating `current_stock >= qty`, deducting stock, and inserting `stock_transactions`.

---

## G. Workflow Diagram (PDO + Transaction Consistency)

```text
[PHP Service: SaleService]
   | 1. $pdo = getDB();
   | 2. $pdo->beginTransaction();
   | 3. SELECT current_stock, weighted_avg_cost FROM products
   |    WHERE id = :pid AND organization_id = :org FOR UPDATE;   <-- Row Locked!
   | 4. Check: current_stock >= qty ?
   |      |-- NO  --> $pdo->rollBack(); return "Insufficient stock"
   |      '-- YES --> UPDATE products SET current_stock = current_stock - :qty
   |                  INSERT INTO sales + sale_items (unit_cost_snapshot)
   |                  INSERT INTO stock_transactions (before, -qty, after)
   |                  $pdo->commit();                            <-- Atomic Save!
```

---

## H. Practical Example (Why `unit_cost_snapshot` & `ordered` PO Status Matter)

1. **Cost Snapshot Example:** Suppose Org #1 buys 10 USB cables at ₹100 (`WAC = ₹100`) and sells 2 cables at ₹249. `sale_items.unit_cost_snapshot` saves `100.00` (Profit = `₹298`). Next month, supplier cost rises to ₹140 and Org #1 buys 8 more cables (`New WAC = ₹120`). Because `unit_cost_snapshot` is stored on the old sale item, **last month's profit stays ₹298** instead of falsely shrinking!
2. **Restock Incoming Stock Example:** Org #1 has 4 WiFi Routers (`current_stock = 4`), `ADS = 1.0/day`, `lead_time = 7 days`, `safety_stock = 5`, so `Reorder Requirement = 12`. If an approved PO for 6 routers has `status = 'ordered'`, `sp_get_restock_recommendations(1)` sees `Available Position = 4 + 6 = 10` and recommends buying only `12 - 10 = 2` routers!

---

## I. Testing Instructions

### 1. Actual Checks Executed in Phase 01
| Check | Actual Observed Result | Status |
| :--- | :--- | :---: |
| PHP environment scan | `php` not found in `PATH` or standard folders | **Blocker (PHP needed for Phase 02+)** |
| MySQL service & binary | `MySQL80` is **Running**; `mysql.exe Ver 8.0.46` present | **PASS** |
| MySQL connection test | `ERROR 1045 (28000): Access denied for user 'root'@'localhost' (using password: NO)` | **Blocker (Requires your MySQL password)** |
| `schema.sql` object audit | Verified 24 tables, 4 views, 1 stored procedure, 2 triggers | **PASS** |

### 2. Step-by-Step Manual Testing Instructions for You
1. **Import `schema.sql` and optional `seed_demo.sql` into MySQL 8.0** (enter your MySQL `root` password when prompted):
   ```powershell
   & "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" -u root -p < database\schema.sql
   & "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" -u root -p < database\seed_demo.sql
   & "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" -u root -p < tests\phase01_db_test.sql
   ```
   *(Or open `database/schema.sql` in **MySQL Workbench 8.0** and click the lightning bolt Execute icon.)*
2. **Verify Negative Constraints (in MySQL Workbench or CLI):**
   - Run `UPDATE products SET current_stock = -5.00 WHERE id = 1;` -> Must fail with `ERROR 3819 (HY000): Check constraint 'chk_products_non_negative' is violated`.
   - Run `INSERT INTO asset_assignments (organization_id, asset_id, assigned_to_user_id, assigned_by_user_id) VALUES (1, 1, 1, 1);` -> Must fail with `ERROR 1062 (23000): Duplicate entry ... for key 'asset_assignments.uq_one_active_assignment'`.
   - Run `DELETE FROM stock_transactions WHERE organization_id = 1 LIMIT 1;` -> Must fail with `ERROR 1644 (45000): Deleting historical stock_transactions rows is prohibited...`.
3. **Verify PHP PDO Connection (after installing PHP 8.x):**
   - Copy `.env.example` to `.env` and fill in your local `DB_USER` and `DB_PASS`.
   - Run `php -l config\database.php` and `php tests\test_db_connection.php`. Expected output: `[PASS] Connected to MySQL: 8.0.46`, `ATTR_EMULATE_PREPARES = false (PASS)`, `[PASS] Base Tables Found: 24`.

---

## J. Security Explanation

1. **No Real Secrets in Git:** `.gitignore` excludes `.env`, while `.env.example` contains only placeholder values.
2. **Prepared Statements (`ATTR_EMULATE_PREPARES => false`):** Prevents attackers from breaking out of SQL quotes (`' OR '1'='1`).
3. **Safe Error Logging:** `config/database.php` logs internal connection messages via `error_log()` and never prints DB host/user/password to users.
4. **Database-Level Defense in Depth:** Even if a bug slips into PHP, `CHECK (current_stock >= 0)`, `uq_one_active_assignment`, and `BEFORE DELETE` triggers on audit tables protect data integrity.

---

## K. Viva Preparation (14 DBMS Questions & Answers)

1. **Q: How many tables are in `stockwise_db` and why?**  
   **A:** 24 tables total: 23 domain tables across auth/tenancy, inventory, purchases, sales/returns, assets/maintenance, and alerts/logs, plus `schema_migrations` for safe incremental upgrades.
2. **Q: What is the difference between `ON DELETE RESTRICT` and `ON DELETE CASCADE` in your schema?**  
   **A:** We use `ON DELETE RESTRICT` on historical references (like `products` in `sale_items` or `users` in `sales`) so financial history can never be wiped accidentally; we use `ON DELETE CASCADE` only on dependent settings/header details like `organization_settings` or `purchase_items` under a draft purchase.
3. **Q: Explain Functional Dependency with an example from StockWise.**  
   **A:** In `products`, `id -> {sku, name, selling_price, category_id}`, and in `categories`, `category_id -> category_name`. Moving `category_name` out of `products` eliminates the transitive dependency `id -> category_id -> category_name` (achieving 3NF).
4. **Q: What is a Composite Candidate Key in your schema?**  
   **A:** `(organization_id, sku)` in `products`, `(organization_id, invoice_number)` in `sales`, and `(organization_id, asset_code)` in `assets` — unique within each organization!
5. **Q: Explain ACID properties in the context of a StockWise sale.**  
   **A:** **Atomicity:** Sale + stock deduction + ledger insert all succeed or all roll back. **Consistency:** `current_stock` stays `>= 0`. **Isolation:** `SELECT ... FOR UPDATE` prevents two cashiers from selling the same last unit. **Durability:** Committed InnoDB data survives power/server restarts.
6. **Q: What is `SELECT ... FOR UPDATE` and why do we use it?**  
   **A:** It places an exclusive InnoDB row lock on the selected product row until the transaction commits/rolls back, preventing race conditions and negative stock.
7. **Q: Why did you create `vw_inventory_alerts` as a SQL View?**  
   **A:** A View stores a reusable `SELECT` query (`OUT_OF_STOCK` vs `LOW_STOCK` classification) without duplicating data, keeping dashboard/alert queries clean and readable.
8. **Q: Why use Triggers only for audit immutability and not for updating `products.current_stock`?**  
   **A:** Because PHP `InventoryService` already updates `products.current_stock` and writes `stock_transactions` inside one transaction. Adding stock triggers would create a hidden second mutation path and risk double-counting.
9. **Q: How does `uq_one_active_assignment` work without blocking past assignment history?**  
   **A:** The generated column `active_asset_guard` evaluates to `asset_id` when `returned_at IS NULL` and `NULL` when returned. MySQL `UNIQUE` constraints allow multiple `NULL`s, so history is unlimited while active assignment is restricted to one.
10. **Q: Why do `sale_items` and `stock_transactions` both store `unit_cost_snapshot`?**  
    **A:** To preserve exact point-in-time inventory cost for gross profit and stock valuation audits even after future purchase costs change.
11. **Q: What does `ATTR_EMULATE_PREPARES => false` do in PHP PDO?**  
    **A:** It forces MySQL itself to prepare and bind parameters natively instead of letting PHP simulate parameter substitution, protecting against edge-case SQL injection.
12. **Q: Why store `currency_symbol` and `dead_stock_days` in `organization_settings` instead of `organizations`?**  
    **A:** Separating core legal/profile identity (`organizations`) from operational thresholds (`organization_settings`) keeps tables cohesive, normalized (1:1), and easy to extend.
13. **Q: Why distinguish `purchases.status = 'ordered'` from `'confirmed'`?**  
    **A:** `'ordered'` goods are on the way and counted as `pending_incoming_stock` in `sp_get_restock_recommendations`, whereas `'confirmed'` goods are already received into `current_stock` — preventing double-counting!
14. **Q: What is `schema_migrations` used for?**  
    **A:** It tracks which incremental SQL migration scripts (`001_initial_schema.sql`, etc.) have been applied so later phases never wipe existing database data.

---

## L. Student Learning Checklist & Exercises

### Checklist Before Proceeding to Phase 02
- [ ] I can explain why InnoDB + `utf8mb4` + `DECIMAL(12,2)` are mandatory for StockWise.
- [ ] I understand every table's Primary Key, Foreign Keys, and `organization_id` tenant scoping.
- [ ] I can draw the ER diagram and explain 1NF, 2NF, 3NF, and `unit_cost_snapshot`.
- [ ] I have imported `database/schema.sql` into MySQL 8.0 and tested the negative constraints.
- [ ] I have installed PHP 8.x (with `pdo_mysql`) and tested `tests/test_db_connection.php`.

### 3 Small Practical Exercises for You
1. **Workbench Reverse-Engineer:** After importing `database/schema.sql` in MySQL Workbench 8.0, press `Ctrl + R` (*Database -> Reverse Engineer*) to auto-generate and inspect the visual ER diagram of all 24 tables!
2. **Procedure Test:** Run `CALL sp_get_restock_recommendations(1);` after loading `seed_demo.sql` and verify why product `#2` (`APX-RTR-002`) recommends a reorder quantity.
3. **Constraint Experiment:** Try inserting a `products` row with `selling_price = -10.00` and observe which named `CHECK` constraint catches it.

---

## M. Limitations and Next Phase

- **Current Blockers:**
  1. `MySQL80` requires your local root/user password to run `database/schema.sql`.
  2. PHP 8.x is not yet installed on this Windows machine (needed to execute `tests/test_db_connection.php` and all Phase 02+ code).
- **Incomplete / Deferred to Later Phases:** All authentication (`login.php`, `register.php`), sessions, CSRF, dashboards, and UI pages belong to Phases 02+.
- **Next Phase Objective (Phase 02 — Authentication and Authorization):**
  - Build secure session bootstrap, CSRF protection, RBAC guards (`admin` / `staff`), organization + admin registration, common login with rate limiting, staff management, and profile/password management.
