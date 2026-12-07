# StockWise – Smart Stock & Asset Management System

> **Academic Topic:** Stock / Asset Management System (Topic No. 44)  
> **Tech Stack:** HTML5 · CSS3 · Vanilla JavaScript · PHP `8.3.37` (PDO) · MySQL `8.0.46` (`InnoDB`, `utf8mb4`)  
> **Verification Status:** Verified locally on Windows + XAMPP Apache + MySQL `8.0.46` (`77/77` PHP lint pass · `11/11` master CLI test suites pass)

---

## 1. Project Overview

**StockWise** is a centralized, multi-tenant web application built to help small and mid-sized businesses (retail shops, electronics stores, pharmacies, warehouses, and offices) manage **saleable inventory & billing** alongside **internal physical assets & maintenance** in one isolated database (`stockwise_db`).

Each registered business (`organizations`) has strict server-side multi-tenant data isolation (`organization_id`) and role-based access control (**Admin** and **Staff**).

---

## 2. Problem Statement & Objectives

### Problem Statement
Disconnected spreadsheets and manual registers commonly cause:
- **Overselling and negative stock** when multiple staff bill simultaneously without row-level locking.
- **Retroactive profit distortion** when new purchase prices change costs on previously sold invoices.
- **Untracked or double-assigned company equipment** when physical assets are mixed with bulk inventory.
- **Confidential cost leaks** when billing clerks can inspect supplier purchase prices or organization-wide margins.

### Objectives
1. Enforce strict multi-tenant isolation (`organization_id`) and server-side RBAC (`admin` vs `staff`).
2. Guarantee atomic inventory updates using `PDO` transactions and `SELECT ... FOR UPDATE` row locking.
3. Preserve historical profit accuracy using Weighted Average Cost (WAC) and `sale_items.unit_cost_snapshot`.
4. Track individual physical equipment lifecycle with a database-level single active custodian rule (`active_asset_guard`).
5. Deliver rule-based smart alerts, business analytics, CSV exports, and immutable audit trails using zero external CSS/JS/PHP frameworks.

---

## 3. Technology Stack

| Layer | Technologies Used | Notes |
| :--- | :--- | :--- |
| **Frontend** | HTML5, CSS3 (CSS variables, Grid, Flexbox, `@media print`), Vanilla ES6+ JavaScript (`fetch()`, DOM APIs, HTML5 `<canvas>`, inline `<svg>`) | Zero Bootstrap, Tailwind, jQuery, React, Vue, Angular, or Chart.js |
| **Backend** | PHP `8.x` (tested on `8.3.37`), `PDO` (`pdo_mysql`), native sessions, `password_hash()` / `password_verify()` | Strict service layer + JSON REST-style APIs |
| **Database** | MySQL Community Server `8.0.x` (tested on `8.0.46`), `InnoDB`, `utf8mb4_unicode_ci`, `DECIMAL(12,2)` | 24 3NF tables, 8 views, 1 stored procedure, 2 triggers |
| **Web Server** | XAMPP Apache (`mpm_winnt`) + `.htaccess` hardening | Blocks `.env`, `.sql`, `.md`, `config/`, `includes/`, `services/`, `database/`, `tests/` |

---

## 4. Admin & Staff Roles

| Capability | Admin (`admin/`) | Staff (`staff/`) |
| :--- | :---: | :---: |
| Business & Financial KPIs / Gross Profit | Yes | Blocked (`403` / Hidden) |
| Manage Staff Accounts & Deactivate Users | Yes | Blocked (`403`) |
| Create/Deactivate Products & Adjust Stock | Yes | Stock In/Out/Damage/Loss only (No cost view) |
| Suppliers, Purchases, WAC & Payments | Yes | Blocked (`403`) |
| POS Billing & Printable Invoices | Yes (Org-wide + Cost/Profit) | Yes (Own sales only, no cost/profit) |
| Sales Returns (`RET-YYYYMM-XXXX`) | Yes | Blocked (`403`) |
| Physical Asset Registry, Assign, Transfer, Return, Retire | Yes | View Assigned Assets + Report Issues on own assets |
| Maintenance Schedules & Issue Resolution | Yes | Report Issues only (`403` on unassigned) |
| Smart Alerts & Restock Recommendations | Full + Threshold Settings | Operational stock/batch alerts only |
| Business Analytics, CSV Export & Org Audit Logs | Yes | Personal Activity Timeline only |

---

## 5. Major Project Features

- **Inventory & Batch Control:** Org-unique SKUs, batch numbers & expiry dates, `stock_in`/`stock_out`/`damaged`/`lost`/`adjustment_in`/`adjustment_out` with mandatory damage/loss/adjustment reasons, and an immutable `stock_transactions` ledger (`BEFORE DELETE` trigger).
- **Suppliers, Purchases & WAC:** Draft/Ordered/Confirmed multi-item POs, automatic stock + batch + Weighted Average Cost update on confirmation, partial/full payments with overpayment rejection.
- **POS Billing & Sales Returns:** Registered or walk-in customers, server-authoritative selling prices, `submit_token` duplicate-submission protection (`409`), printable HTML/CSS invoices (`shared/invoice_print.php`), `unit_cost_snapshot` gross profit preservation, and validated returns with optional restocking.
- **Physical Assets & Maintenance:** Asset categories, org-unique `asset_code`, transactional assign/transfer (`transfer_from_assignment_id`)/return/soft-retire, single active custodian enforcement, maintenance expense schedules, and employee issue tracking.
- **Smart Alerts & Analytics:** Rule-based stock, expiry, dead-stock, overstock, warranty, maintenance, and 30-day sales-velocity restock recommendations (`sp_get_restock_recommendations`), deduplicated notifications, daily/monthly/yearly trend charts, and formula-safe CSV exports (`sanitizeCsvCell()`).
- **Audit Trail & Themes:** Credential-redacting `activity_logs` (`[REDACTED]`), organization currency/profile settings, and Light/Dark/System themes.

---

## 6. Database Architecture (`stockwise_db`)

- **24 InnoDB Tables (`utf8mb4_unicode_ci`):** `schema_migrations`, `organizations`, `organization_settings`, `users`, `login_attempts`, `categories`, `products`, `product_batches`, `suppliers`, `customers`, `purchases`, `purchase_items`, `sales`, `sale_items`, `sales_returns`, `sales_return_items`, `stock_transactions`, `asset_categories`, `assets`, `asset_assignments`, `maintenance_records`, `asset_issues`, `notifications`, `activity_logs`.
- **8 Read-Only Views:** `vw_inventory_alerts`, `vw_expiring_batches`, `vw_asset_warranty_maintenance`, `vw_monthly_sales_summary`, `vw_daily_sales_summary`, `vw_category_inventory_valuation`, `vw_supplier_purchase_summary`, `vw_asset_status_distribution`.
- **1 Stored Procedure:** `sp_get_restock_recommendations(IN p_org_id BIGINT UNSIGNED)`.
- **2 Immutability Triggers:** `trg_stock_transactions_no_delete`, `trg_activity_logs_no_delete`.
- **Integrity Rules:** MySQL `CHECK` constraints (`current_stock >= 0`, `returned_quantity <= quantity`), generated column `active_asset_guard` (`UNIQUE KEY uq_one_active_assignment`) with `ON UPDATE RESTRICT` FK compatibility for MySQL 8.0, and composite multi-tenant indexes (`004_phase10_performance_indexes.sql`).

---

## 7. Project Folder Structure

```text
StockWise/
├── index.php                     # Role-based entry router
├── .env.example                  # Safe configuration template (copy locally to .env)
├── .gitignore                    # Excludes .env, .env.txt, logs, dumps, temp/OS files
├── .htaccess                     # Apache HTTP hardening & directory/file restrictions
├── AGENTS.md                     # Architecture & engineering constraints
├── config/                       # app.php (thread-safe .env loader) & database.php (PDO singleton)
├── includes/                     # session.php, auth_guard.php, csrf.php, helpers.php, icons.php, layout_*
├── public/                       # index.php, login.php, register.php, logout.php
├── admin/                        # 13 Admin workspace pages
├── staff/                        # 6 Staff operational pages
├── shared/                       # alerts_view.php, inventory_view.php, sales_view.php, logs_view.php, invoice_print.php, profile.php
├── api/                          # 14 CSRF/RBAC-guarded JSON & CSV API endpoints
├── services/                     # 12 transactional PHP service classes
├── assets/                       # 6 CSS stylesheets & 12 Vanilla JS controllers
├── database/                     # schema.sql, seed_demo.sql, and migrations/ (001–004 + repair script)
├── tests/                        # phase01_db_test.sql, test_db_connection.php, phase02–11 PHP tests, run_all_tests.ps1
└── docs/                         # Stage 1–6 reports (docs/stages/), printable HTMLs (docs/printable/), architecture & design docs
```

---

## 8. Local Installation, MySQL Setup & Environment Configuration (Windows XAMPP)

### Prerequisites
- Windows 10/11 with **XAMPP** (Apache + PHP `8.1+` with `pdo_mysql`, `mbstring`, `json`, `openssl`)
- **MySQL Community Server `8.0.x`** running on `127.0.0.1:3306`

### Step 1: Import Schema, Migrations & Optional Demo Seed
Run in Windows PowerShell inside the project root:
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root -p -e "SOURCE C:/Users/dell/Downloads/StockWise/database/schema.sql; SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/002_phase08_alert_thresholds.sql; SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/003_phase09_analytics_views.sql; SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/004_phase10_performance_indexes.sql;"
```
Optional demo dataset (`Apex Retail & Electronics (Demo)` and `CarePlus Pharmacy (Demo)`):
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root -p -e "SOURCE C:/Users/dell/Downloads/StockWise/database/seed_demo.sql;"
```

### Step 2: Create Least-Privilege MySQL User
```sql
CREATE USER IF NOT EXISTS 'stockwise_user'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME_STRONG_PASSWORD';
CREATE USER IF NOT EXISTS 'stockwise_user'@'localhost' IDENTIFIED BY 'CHANGE_ME_STRONG_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON stockwise_db.* TO 'stockwise_user'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON stockwise_db.* TO 'stockwise_user'@'localhost';
FLUSH PRIVILEGES;
```

### Step 3: Configure `.env`
Copy `.env.example` to `.env` (never commit `.env` to Git) and update `DB_PASS` locally:
```env
APP_NAME="StockWise"
APP_ENV="development"
APP_DEBUG="false"
APP_TIMEZONE="Asia/Kolkata"
APP_URL="http://localhost/StockWise"

DB_HOST="127.0.0.1"
DB_PORT="3306"
DB_NAME="stockwise_db"
DB_USER="stockwise_user"
DB_PASS="YOUR_STRONG_PASSWORD"
DB_CHARSET="utf8mb4"
```

### Step 4: Configure Apache & Launch
Map `/StockWise` to the project folder in XAMPP Apache (`Alias /StockWise "..."` with `AllowOverride All`), start Apache and MySQL80, and open:
`http://localhost/StockWise/`

---

## 9. Security Features

- **SQL Injection Defense:** `PDO::ATTR_EMULATE_PREPARES => false` with prepared statements, bound parameters, and strict sorting whitelists.
- **Authentication & Session Hardening:** `password_hash(..., PASSWORD_DEFAULT)` / `password_verify()`, `login_attempts` brute-force lockout (`5` failures / `15` minutes -> HTTP `429`), `session_regenerate_id(true)`, `STOCKWISE_SESSID` cookie (`HttpOnly`, `SameSite=Lax`, `7200s` idle timeout), live DB user/org active status checks, and thread-safe request-local `.env` config (`stockwise_config_store()`).
- **CSRF & XSS Defense:** 64-hex random CSRF token validated via `hash_equals()` on all POST API endpoints; HTML escaping via `e()` (PHP) and `UI.escapeHtml()` (JS); CSV formula injection neutralization (`sanitizeCsvCell()`).
- **Access & File Protection:** Server-session `organization_id` isolation, role-guarded pages & APIs, Staff cost/profit redaction, `AuditLogService` secret key redaction, and `.htaccess` blocking direct HTTP access to `.env`, `.sql`, `.md`, and internal directories (`403 Forbidden`).

---

## 10. Testing Instructions & Verified Results

Run all PHP syntax checks and automated CLI suites (`tests/test_db_connection.php` + Phases `02`–`11`):
```powershell
powershell -ExecutionPolicy Bypass -File tests\run_all_tests.ps1
```

**Locally Verified Results (Windows · PHP `8.3.37` · MySQL `8.0.46`):**
- **PHP Syntax Lint:** `77/77` files passed (`0` errors).
- **Master CLI Regression Suite (`run_all_tests.ps1`):** `11/11` suites passed (`ALL STOCKWISE CLI SUITES PASSED!`), including `phase04_inventory_test.php` (`22/22`), `phase05_purchase_test.php` (`21/21`), `phase06_sale_test.php` (`15/15`), `phase07_asset_test.php` (`25/25`), `phase08_alerts_test.php` (`20/20`), `phase09_analytics_test.php` (`21/21`), `phase10_refinement_test.php` (`10/10`), and `phase11_security_and_regression_test.php` (`12/12`).
- **Browser & Apache Verification:** Admin and Staff login, dashboards, inventory/purchase flows, POS billing/invoices/returns, asset lifecycle/issues, alerts/analytics/logs, and `403 Forbidden` blocks on `.env`, `config/database.php`, `database/schema.sql`, and `tests/` were verified locally. *(Note: Staff personal theme persistence in `shared/profile.php` was not separately verified in browser.)*

---

## 11. Screenshots

> Screenshots are intentionally omitted from the repository to avoid fabricated or stale captures. Capture live screenshots from your local deployment (`http://localhost/StockWise/`) for the Landing Page, Admin Dashboard, Staff POS Billing, Asset Registry, and Analytics Reports and place them under a `docs/screenshots/` folder if desired for presentation.

---

## 12. Future Enhancements

- Multi-warehouse stock balances and inter-branch stock transfer workflows
- Automated email/SMS digests for low-stock, expiring batch, and overdue maintenance alerts
- USB HID / camera barcode & QR scanning on POS and Asset lookup screens
- Configurable GST / tax-slab invoice breakdowns and native PDF export

---

## 13. Project Documentation Index

- **Final Stage 6 Report & Viva Guide:** [docs/stages/STAGE_06_FINAL_PROJECT_DOCUMENTATION.md](docs/stages/STAGE_06_FINAL_PROJECT_DOCUMENTATION.md) | [Printable HTML](docs/printable/STAGE_06_FINAL_PROJECT_DOCUMENTATION.html)
- **Stage 7 GitHub & Version Control Report:** [docs/stages/STAGE_07_GITHUB_VERSION_CONTROL.md](docs/stages/STAGE_07_GITHUB_VERSION_CONTROL.md) | [Printable HTML](docs/printable/STAGE_07_GITHUB_VERSION_CONTROL.html)
- **Stage-by-Stage Execution & Testing Logs:** `docs/stages/STAGE_01_PROJECT_AUDIT.md` through `STAGE_07_GITHUB_VERSION_CONTROL.md`
- **Academic Reference Docs:** [docs/FINAL_ACADEMIC_PROJECT_REPORT.md](docs/FINAL_ACADEMIC_PROJECT_REPORT.md), [docs/VIVA_PREPARATION_AND_DEMO_SCRIPT.md](docs/VIVA_PREPARATION_AND_DEMO_SCRIPT.md), [docs/DEPLOYMENT_AND_SETUP_GUIDE.md](docs/DEPLOYMENT_AND_SETUP_GUIDE.md)
