# StockWise – Smart Stock & Asset Management System
## Final Academic Project Report (DBMS Mini Project — Topic No. 44)

**Technologies:** HTML5 · CSS3 · Vanilla JavaScript · PHP 8.x (PDO) · MySQL 8.0 (`InnoDB`, `utf8mb4`)  
**Team Size:** 2 Students  
**Project Status:** Phases 00–12 Implemented & Statically Audited *(Runtime XAMPP PHP + `.env` Verification Pending)*

---

## 1. Project Abstract
**StockWise** is a centralized, multi-tenant, role-based web application engineered to help small and medium enterprises, retail outlets, medical stores, electronics shops, warehouses, and academic institutions manage both **saleable inventory** and **physical fixed assets** inside a single relational database (`stockwise_db`). Built strictly with core web standards (HTML5, CSS3, Vanilla JS, PHP 8.x PDO, and MySQL 8.0 InnoDB), the system enforces strict tenant isolation (`organization_id`), role-based confidentiality (`admin` vs. `staff`), row-locked atomic inventory mutations (`SELECT ... FOR UPDATE`), Weighted Average Cost (WAC) valuation, historical gross profit preservation (`unit_cost_snapshot`), single-custodian asset locking (`active_asset_guard`), deterministic rule-based operational alerts, interactive Canvas/SVG analytics, spreadsheet-formula-safe CSV exports, and immutable audit logging.

---

## 2. Introduction
Businesses commonly lose capital to unrecorded stock shrinkage, manual spreadsheet errors, untracked supplier dues, expired product batches, and missing office equipment. StockWise replaces disconnected registers with one normalized **Third Normal Form (3NF)** MySQL schema and a modular PHP service layer separating bulk salable inventory (`products`) from individually serialized physical assets (`assets`).

---

## 3. Problem Statement
1. Manual billing and stock registers suffer from negative-stock overselling, race conditions, and retroactive cost distortion when supplier purchase prices change.
2. Small businesses lack clear separation between **Sales Revenue**, **Gross Profit**, **Inventory Cost Value**, and **Asset Maintenance Expenses**.
3. Assigning office laptops/equipment without unique active-custodian constraints leads to lost hardware and missing repair histories.
4. Giving all staff full spreadsheet access exposes confidential purchase costs, supplier margins, and organization-wide profits.

---

## 4. Project Objectives
1. Design a normalized 3NF MySQL 8.0 database schema (`24` InnoDB tables, `8` read-only views, `1` stored procedure, `2` immutability triggers).
2. Enforce multi-tenant isolation (`organization_id`) and Role-Based Access Control (`admin` vs. `staff`) strictly on the server.
3. Prevent negative inventory and double-counting via single-path transactional locking (`InventoryService::applyStockMovement`).
4. Preserve historical COGS and gross profit via `unit_cost_snapshot` and track Weighted Average Cost on confirmed purchases.
5. Enforce full physical asset lifecycle accountability (register, assign, transfer, return, maintain, report issues, retire).
6. Deliver transparent deterministic alerts (zero AI/ML), interactive Vanilla Canvas/SVG reports, and formula-safe CSV exports.

---

## 5. Project Scope
- **Included (Implemented):** Business registration, Admin/Staff auth & rate limiting, Staff management, Product & Batch/Expiry management, Stock ledger, Suppliers & Purchases, Multi-item POS billing & Printable Invoices & Returns, Asset Registry & Lifecycle, Maintenance & Issue Reporting, Rule-Based Alerts & Notification Center, Financial Analytics & CSV Exports, Activity Audit Logs, Organization Settings, and Persistent Light/Dark/System Themes.
- **Excluded / Future Optional Modules (Not Implemented):** Multi-warehouse transfers, multi-language i18n, automated email/SMS gateways, external payment gateways, automated background OS daemons (alerts evaluate synchronously on-demand/page load).

---

## 6. Software & Hardware Requirements

### Software Requirements
- **OS:** Windows 10/11 (tested environment target), Linux, or macOS
- **Web Server & Runtime:** Apache 2.4+ (via XAMPP) with PHP 8.1, 8.2, or 8.3 (`pdo_mysql`, `mbstring`, `openssl`, `session`, `json`)
- **Database:** MySQL Community Server **8.0.x** (`8.0.46 Win64` verified installed)
- **Browser:** Modern Chrome, Edge, Firefox, or Safari (ES6+, HTML5 `<canvas>`, CSS Grid/Variables)

### Hardware Requirements (Minimum)
- **Processor:** Dual-core 2.0 GHz+ CPU
- **RAM:** 4 GB minimum (8 GB recommended for XAMPP + browser + MySQL 8.0)
- **Storage:** 500 MB free disk space

---

## 7. Feasibility Study
- **Technical Feasibility:** 100% feasible using native PHP 8.x PDO + MySQL 8.0 + Vanilla JS with zero dependency conflicts or build-tool fragility.
- **Economic Feasibility:** Zero licensing costs (open-source XAMPP, MySQL Community, and native web standards; zero paid external APIs).
- **Operational Feasibility:** Role-tailored dashboards keep Staff POS/stock tasks fast while giving Admin executive financial clarity and printable bills/reports.

---

## 8. Software Requirements Specification (SRS Summary)
- **Functional Requirements (FR):**
  - FR1: Multi-tenant onboarding (atomic organization + initial Admin registration).
  - FR2: RBAC separating confidential financial/cost/staff/audit/analytics operations (`admin`) from operational billing/stock/own-asset tasks (`staff`).
  - FR3: Atomic purchase confirmation (stock + batch + WAC), POS billing (`INV-YYYYMM-XXXX`), and validated sales returns (`RET-YYYYMM-XXXX`).
  - FR4: Single-active-assignment asset lifecycle + maintenance cost & warranty tracking.
  - FR5: Deterministic rule alerts with deduplication (`alert_key`) and date-filtered Analytics + CSV export.
- **Non-Functional Requirements (NFR):**
  - Security: `ATTR_EMULATE_PREPARES => false`, `htmlspecialchars()`, CSRF tokens, `password_hash()`, `HttpOnly`/`SameSite=Lax` cookies, `.htaccess` directory blocking.
  - Integrity: `InnoDB` ACID transactions, `DECIMAL(12,2)` monetary precision, `CHECK (>= 0)` constraints, immutable audit triggers.
  - Responsiveness & A11y: Mobile drawer navigation, `skip-link`, `prefers-reduced-motion`, Light/Dark modes.

---

## 9. System Architecture

```text
[ Browser: HTML5 / CSS3 / Vanilla JS ]
   |-- Public Pages (public/*.php)
   |-- Admin Pages  (admin/*.php)  ---> requireRole(['admin'])
   |-- Staff Pages  (staff/*.php)  ---> requireRole(['staff'])
   '-- Fetch + X-CSRF-Token ---------> [ api/*.php (14 JSON/CSV Gatekeepers) ]
                                              |
                                              v
                                     [ services/*.php (12 Domain Classes) ]
                                       (PDO Transactions + Row Locks + RBAC)
                                              |
                                              v
                                     [ MySQL 8.0 (stockwise_db, InnoDB) ]
```

---

## 10. Module Descriptions (A–K)
1. **A. Auth & Users (`AuthService`, `StaffService`):** Registration, login rate limiting, sessions, Staff CRUD/activation, profile & password changes.
2. **B. Admin Dashboard (`DashboardService`, `admin/dashboard.php`):** Org-wide KPIs (revenue, gross profit, inventory WAC value, dues, assets, staff, activity, alerts).
3. **C. Staff Dashboard (`DashboardService`, `staff/dashboard.php`):** Personal daily sales, stock received/dispatched, assigned assets, non-confidential stock alerts.
4. **D. Inventory (`InventoryService`, `admin/products.php`, `staff/inventory.php`):** Categories, org-unique SKUs, batches/expiry, stock movements, ledger.
5. **E. Suppliers & Purchases (`PurchaseService`, `admin/suppliers.php`, `admin/purchases.php`):** Supplier directory, multi-item purchases, dues, auto WAC update.
6. **F. Sales & Billing (`SaleService`, `admin/sales.php`, `staff/pos_sales.php`, `shared/invoice_print.php`):** Customers + walk-in POS, discounts, printable invoice, returns, gross profit.
7. **G & H. Assets & Maintenance (`AssetService`, `MaintenanceService`, `admin/assets.php`, `admin/maintenance.php`, `staff/my_assets.php`):** Codes, serials, warranties, assign/transfer/return/retire, servicing expenses, Staff issue reporting.
8. **I. Smart Alerts & Notifications (`AlertService`, `admin/alerts.php`, `staff/alerts.php`):** Low/out stock, expiry, dead stock, overstock, restock recommendations, warranty/maintenance reminders, deduplicated Notification Center.
9. **J. Analytics & Reports (`AnalyticsService`, `admin/reports.php`):** Daily/monthly/yearly trends, valuation, supplier spend, asset utilization, Vanilla Canvas/SVG charts, safe CSV exports.
10. **K. Audit Logs & Settings (`AuditLogService`, `SettingsService`, `admin/logs.php`, `staff/activity.php`, `admin/settings.php`):** Secret-redacted audit trail, org profile, DB-persisted theme preferences.

---

## 11. Use Case Diagram

```mermaid
flowchart LR
  Admin((Admin))
  Staff((Staff))
  UC1([Register Org & Manage Staff])
  UC2([Manage Products, Suppliers & Purchases])
  UC3([Process POS Sales, Invoices & Returns])
  UC4([Manage Physical Assets & Maintenance])
  UC5([View Analytics, Audit Logs & Export CSV])
  UC6([View Assigned Assets & Report Issues])
  UC7([View Operational Stock & Expiry Alerts])

  Admin --> UC1
  Admin --> UC2
  Admin --> UC3
  Admin --> UC4
  Admin --> UC5
  Staff --> UC3
  Staff --> UC6
  Staff --> UC7
```

---

## 12. Data Flow Diagrams (Level 0 & Level 1)

### Level 0 Context DFD
```mermaid
flowchart LR
  Admin[Admin User] -->|Auth, Inventory, Purchases, Assets, Settings| SW((StockWise System))
  Staff[Staff User] -->|Auth, POS Sales, Stock Ops, Issue Reports| SW
  SW -->|KPIs, Invoices, Charts, CSV, Alerts| Admin
  SW -->|POS Bills, Assigned Assets, Non-Confidential Alerts| Staff
  SW <-->|SQL Queries / ACID Transactions| DB[(MySQL stockwise_db)]
```

### Level 1 Core Processes DFD
```mermaid
flowchart TD
  U[Authenticated User] -->|1. Login / Session| P1((1.0 Auth & RBAC))
  P1 -->|Verified Org & Role| P2((2.0 Inventory & Purchase))
  P1 -->|Verified Org & Role| P3((3.0 POS Sales & Returns))
  P1 -->|Verified Org & Role| P4((4.0 Asset & Maintenance))
  P2 -->|Stock/Batch/WAC| DB[(MySQL 8.0)]
  P3 -->|Invoices & Snapshots| DB
  P4 -->|Assignments & Repairs| DB
  DB -->|Historical Sales & Thresholds| P5((5.0 Alerts & Analytics))
  P5 -->|Notifications, Charts, Safe CSV| U
```

---

## 13. Detailed ER Diagram
*(Complete Mermaid ER specification maintained in [docs/DATABASE_DESIGN.md](DATABASE_DESIGN.md) lines 14–49 covering all 23 domain entities and cardinalities: `1:1`, `1:N`, and `M:N` resolved via associative tables `purchase_items`, `sale_items`, and `sales_return_items`.)*

---

## 14. Functional Dependency Diagrams
- **Products:** `id -> {organization_id, category_id, sku, name, purchase_price, weighted_avg_cost, selling_price, current_stock, min_stock_threshold, safety_stock, status}`; `(organization_id, sku) -> id`.
- **Sales & Sale Items:** `sales.id -> {organization_id, customer_id, created_by, invoice_number, sale_date, subtotal, discount_amount, total_amount, total_cost, gross_profit, status}`; `sale_items.id -> {sale_id, product_id, quantity, returned_quantity, unit_selling_price, unit_cost_snapshot, line_total}`.
- **Organizations & Settings:** `organizations.id -> {name, business_type, email, phone, address, registration_no, status}`; `organization_settings.organization_id -> {currency_code, currency_symbol, default_low_stock_threshold, expiry_alert_days, dead_stock_days, overstock_multiplier, default_lead_time_days, safety_stock_days, warranty_alert_days, maintenance_alert_days, restock_lookback_days, theme_default}`.

---

## 15. Relational Database Schema & Table-Wise Data Dictionary (All 24 Tables)

1. `schema_migrations` (`id` PK, `version` UQ, `description`, `applied_at`) — tracks applied SQL migrations (`001`–`004`).
2. `organizations` (`id` PK, `name`, `business_type`, `email` UQ, `phone`, `address`, `registration_no`, `status`, timestamps) — root multi-tenant entity.
3. `organization_settings` (`organization_id` PK/FK, `currency_code`, `currency_symbol`, `default_low_stock_threshold`, `expiry_alert_days`, `dead_stock_days`, `overstock_multiplier`, `default_lead_time_days`, `safety_stock_days`, `warranty_alert_days`, `maintenance_alert_days`, `restock_lookback_days`, `theme_default`, `updated_at`) — 1:1 tenant configuration.
4. `users` (`id` PK, `organization_id` FK, `full_name`, `email` UQ, `phone`, `password_hash`, `role`, `status`, `theme_preference`, `last_login_at`, timestamps) — Admin and Staff accounts.
5. `login_attempts` (`id` PK, `email`, `ip_address`, `success`, `attempted_at`) — brute-force login rate limiting.
6. `categories` (`id` PK, `organization_id` FK, `name`, `description`, `status`, `created_at`; UQ `(organization_id, name)`) — product categories.
7. `products` (`id` PK, `organization_id` FK, `category_id` FK, `sku`, `name`, `description`, `unit_of_measure`, `purchase_price`, `weighted_avg_cost`, `selling_price`, `current_stock`, `min_stock_threshold`, `reorder_lead_time_days`, `safety_stock`, `track_batches`, `status`, timestamps; UQ `(organization_id, sku)`, `CHECK >= 0`) — saleable inventory items.
8. `product_batches` (`id` PK, `organization_id` FK, `product_id` FK, `batch_number`, `manufacture_date`, `expiry_date`, `quantity_received`, `quantity_remaining`, `unit_cost`, `status`, `created_at`; UQ `(organization_id, product_id, batch_number)`) — lot & expiry tracking.
9. `suppliers` (`id` PK, `organization_id` FK, `name`, `contact_person`, `phone`, `email`, `address`, `lead_time_days`, `status`, `created_at`) — vendor directory.
10. `customers` (`id` PK, `organization_id` FK, `name`, `phone`, `email`, `address`, `created_at`) — registered customer directory (sales also allow `customer_id = NULL` walk-ins).
11. `purchases` (`id` PK, `organization_id` FK, `supplier_id` FK, `created_by` FK, `invoice_reference`, `purchase_date`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `paid_amount`, `payment_status`, `status`, `notes`, `confirmed_at`, `created_at`) — supplier purchase headers.
12. `purchase_items` (`id` PK, `purchase_id` FK, `product_id` FK, `batch_number`, `expiry_date`, `quantity`, `unit_cost`, `line_total`) — purchase line items.
13. `sales` (`id` PK, `organization_id` FK, `customer_id` FK, `created_by` FK, `invoice_number`, `submit_token`, `sale_date`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `total_cost`, `gross_profit`, `payment_method`, `status`, `notes`, `created_at`; UQ `(organization_id, invoice_number)`) — customer invoice headers.
14. `sale_items` (`id` PK, `sale_id` FK, `product_id` FK, `batch_id` FK, `quantity`, `returned_quantity`, `unit_selling_price`, `unit_cost_snapshot`, `line_total`) — sale lines preserving historical COGS.
15. `sales_returns` (`id` PK, `organization_id` FK, `sale_id` FK, `processed_by` FK, `return_number`, `return_date`, `total_refund_amount`, `reason`, `created_at`) — sales return headers.
16. `sales_return_items` (`id` PK, `sales_return_id` FK, `sale_item_id` FK, `product_id` FK, `quantity`, `refund_amount`, `restock_inventory`) — returned item breakdown.
17. `stock_transactions` (`id` PK, `organization_id` FK, `product_id` FK, `batch_id` FK, `user_id` FK, `transaction_type`, `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost_snapshot`, `reference_type`, `reference_id`, `reason`, `created_at`) — immutable inventory movement ledger (`DELETE` blocked by trigger).
18. `asset_categories` (`id` PK, `organization_id` FK, `name`, `description`, `created_at`) — physical asset categories.
19. `assets` (`id` PK, `organization_id` FK, `category_id` FK, `asset_code`, `name`, `description`, `serial_number`, `purchase_date`, `purchase_value`, `warranty_expiry`, `asset_condition`, `location`, `status`, `retired_at`, `disposal_notes`, timestamps; UQ `(organization_id, asset_code)`) — serialized capital equipment.
20. `asset_assignments` (`id` PK, `organization_id` FK, `asset_id` FK, `assigned_to_user_id` FK, `assigned_by_user_id` FK, `transfer_from_assignment_id` FK, `assigned_at`, `expected_return_date`, `returned_at`, `return_condition`, `notes`, `active_asset_guard` UQ) — single active custodian enforcement + history.
21. `maintenance_records` (`id` PK, `organization_id` FK, `asset_id` FK, `logged_by_user_id` FK, `maintenance_type`, `service_date`, `next_service_date`, `vendor_name`, `cost`, `description`, `status`, `completed_at`, `created_at`) — asset servicing & repair log.
22. `asset_issues` (`id` PK, `organization_id` FK, `asset_id` FK, `reported_by_user_id` FK, `resolved_by_user_id` FK, `title`, `description`, `severity`, `status`, `resolution_notes`, `reported_at`, `resolved_at`) — employee-reported hardware issues.
23. `notifications` (`id` PK, `organization_id` FK, `target_user_id` FK, `target_role`, `alert_type`, `alert_key`, `title`, `message`, `severity`, `reference_type`, `reference_id`, `is_read`, `created_at`) — deduplicated smart alerts.
24. `activity_logs` (`id` PK, `organization_id` FK, `user_id` FK, `action`, `entity_type`, `entity_id`, `old_values` JSON, `new_values` JSON, `ip_address`, `created_at`) — immutable audit log (`DELETE` blocked by trigger).

---

## 16. Normalization Explanation (1NF -> 2NF -> 3NF)
- **1NF (Atomicity):** Multi-product invoices/purchases have zero comma-separated lists; each line item is stored atomically in `sale_items` / `purchase_items`.
- **2NF (No Partial Dependencies):** Header attributes (`sale_date`, `customer_id`, `supplier_id`) reside only in `sales` / `purchases`, while line attributes (`quantity`, `unit_selling_price`) reside in `sale_items` / `purchase_items`.
- **3NF (No Transitive Dependencies):** Category names (`categories`), supplier contact details (`suppliers`), and organization configuration (`organization_settings`) are isolated from `products` / `organizations`. Storing `sale_items.unit_cost_snapshot` is an intentional **historical point-in-time fact** (not a transitive dependency on `products.weighted_avg_cost`).

---

## 17. Important SQL Queries & PHP Functions Explained
- **Views (`8` Total):** `vw_inventory_alerts`, `vw_expiring_batches`, `vw_asset_warranty_maintenance`, `vw_monthly_sales_summary` (`schema.sql`), plus `vw_daily_sales_summary`, `vw_category_inventory_valuation`, `vw_supplier_purchase_summary`, `vw_asset_status_distribution` (`003_phase09_analytics_views.sql`).
- **Stored Procedure:** `sp_get_restock_recommendations(p_org_id)` computes deterministic `(ADS * lead_time + safety_stock) - (current_stock + pending_incoming)`.
- **Triggers (`2`):** `trg_stock_transactions_no_delete` and `trg_activity_logs_no_delete` raise `SQLSTATE '45000'` to prevent deleting audit trails.
- **Core PHP Functions:**
  - `InventoryService::applyStockMovement()` — single transactional stock-mutation method using `SELECT ... FOR UPDATE`, WAC updates, and ledger logging.
  - `SaleService::createSale()` & `processReturn()` — atomic POS billing, snapshot profit, duplicate `submit_token` guard, and validated restocked returns.
  - `AssetService::assignAsset()` & `transferAsset()` — transactional row locking respecting `active_asset_guard`.
  - `AlertService::analyzeAllAlerts()` & `syncNotifications()` — 8 deterministic rules + `alert_key` deduplication.
  - `AnalyticsService::getAnalyticsReport()` & `sanitizeCsvCell()` — multi-period financial reporting + CSV injection prevention.

---

## 18. Frontend-Backend Integration & Auth/RBAC Workflow
- Vanilla ES6+ scripts call JSON endpoints in `api/*.php` via `StockWiseAPI` (`assets/js/api.js`), which attaches `X-CSRF-Token` from `<meta name="csrf-token">`.
- `includes/auth_guard.php` validates session state against live MySQL `users.status` and `organizations.status` on every page/API request, returning `401` if deactivated or `403` if a Staff user calls an Admin endpoint.

---

## 19. Complete Inventory & Asset Lifecycle Workflows
- **Inventory Workflow:** Supplier Purchase (`PurchaseService`) -> `applyStockMovement('purchase_in')` increases `current_stock`, creates `product_batches`, recalculates `weighted_avg_cost` -> Customer Sale (`SaleService`) calls `applyStockMovement('sale_out')` locking row, snapshots `unit_cost_snapshot`, deducts stock -> Sales Return (`processReturn`) optionally restocks (`sale_return`) without exceeding net sold quantity.
- **Asset Workflow:** Register (`available`) -> Assign (`assigned`, `active_asset_guard = asset_id`) -> Transfer (closes old `returned_at = NOW()`, opens linked new row) -> Staff Report Issue (`asset_issues`, only if actively assigned) -> Return (`damaged`/`available`) -> Maintenance (`in_progress` sets `under_maintenance`; `completed` restores `available`) -> Retire (`retired`, preserving all history).

---

## 20. Security Implementation
*(Complete matrix documented in [docs/TEST_CASES.md](TEST_CASES.md) Section 2 and [docs/phases/PHASE_11_TESTING_SECURITY_AND_DEPLOYMENT.md](phases/PHASE_11_TESTING_SECURITY_AND_DEPLOYMENT.md): PDO native prepared statements, `htmlspecialchars` XSS output escaping, `hash_equals` CSRF verification, `password_hash` bcrypt/argon2id, `session_regenerate_id(true)` + `HttpOnly`/`SameSite=Lax`, direct partial `403` guards, `display_errors=0`, `.htaccess`, and CSV formula sanitization.)*

---

## 21. Actual Testing Results & Screenshot Capture Instructions
- **Static & Environment Checks Executed:** Full repo RBAC/CSRF/SQLi/file audit passed across all 13 Admin pages, 6 Staff pages, 4 shared partials, and 14 APIs; `BUG-01` through `BUG-06` resolved; `MySQL Community Server 8.0.46 (Win64)` binary verified installed.
- **Pending Runtime Execution:** Because `php.exe` (XAMPP) and `.env` are not installed in this environment, live automated tests (`tests/run_all_tests.ps1`) and browser tests were **not** executed here and must be run locally in XAMPP before final submission.
- **How to Capture Real Screenshots Manually (After Starting XAMPP):**
  1. Start Apache + MySQL 8.0, import `schema.sql` + `migrations/002..004` + optional `seed_demo.sql`, and open `http://localhost/StockWise/public/index.php`.
  2. Capture clean full-page screenshots (`Win + Shift + S` or Chrome DevTools Device/Full-Page Capture) of:
     - Public Landing, Login, and Register pages
     - Admin Dashboard (Light & Dark themes) and Staff Dashboard
     - Inventory Products & Stock Movements Ledger
     - Multi-item Purchase & Supplier Dues
     - POS Billing Screen & Printable Invoice (`Ctrl+P` preview)
     - Asset Registry, History Modal & Staff My Assets
     - Smart Alerts, Restock Recommendations & Topbar Notification Bell
     - Analytics Charts (`<canvas>` & `<svg>`) & Activity Audit Logs

---

## 22. Concise User Manual (Admin & Staff)
- **Admin:** Register business at `/public/register.php` -> Add categories, suppliers & products -> Record purchases (`confirmed`) to populate stock & WAC -> Monitor dashboard KPIs, Smart Alerts (`/admin/alerts.php`), Analytics (`/admin/reports.php`), Assets (`/admin/assets.php`), Maintenance (`/admin/maintenance.php`), Staff (`/admin/staff.php`), Audit Logs (`/admin/logs.php`), and Org Settings (`/admin/settings.php`).
- **Staff:** Log in at `/public/login.php` -> Record POS sales & print customer bills (`/staff/pos_sales.php`) -> Perform authorized stock-in/out & damaged reports (`/staff/inventory.php`) -> View assigned equipment & report issues (`/staff/my_assets.php`) -> View non-confidential alerts (`/staff/alerts.php`) and personal activity (`/staff/activity.php`).

---

## 23. Installation & Deployment Summary
*(Full step-by-step instructions, Windows XAMPP setup, migration scripts, `mysqldump` backup/restore, and troubleshooting live in [docs/DEPLOYMENT_AND_SETUP_GUIDE.md](DEPLOYMENT_AND_SETUP_GUIDE.md).)*

---

## 24. Project Limitations & Future Enhancements
- **Current Limitations:** Alert evaluation runs synchronously on demand/page load rather than continuously in the background unless an external Windows Task Scheduler/cron job is configured; single-location inventory (no multi-warehouse bin transfers); English UI only; no automated email/SMS SMTP integration; live XAMPP runtime verification pending local `.env` setup.
- **Future Enhancements:** Scheduled CLI alert cron/email digest, optional multi-warehouse branch transfers, barcode hardware scanner focus presets, and automated database backup scheduler.

---

## 25. Project Presentation Content & Resume Description

### Slide Outline (10 Slides)
1. Title & Team Intro (StockWise — Topic No. 44)
2. Problem Statement & Real-World Motivation
3. Objectives & Strict Vanilla Technology Stack
4. System Architecture & Multi-Tenant Security Model
5. 3NF Database Design (24 Tables, 8 Views, Stored Procedure, Triggers)
6. Inventory Integrity (`SELECT ... FOR UPDATE`, WAC, `unit_cost_snapshot`)
7. Asset Lifecycle (`active_asset_guard`, Transfer Chain, Maintenance Sync)
8. Deterministic Smart Alerts & Restock Velocity Formula (No AI/ML)
9. Business Analytics (Vanilla Canvas/SVG Charts & Safe CSV Exports)
10. Testing, Security Audit, Limitations & Live Demo

### Resume Project Description
> **StockWise — Smart Stock & Asset Management System** *(PHP 8, MySQL 8.0, Vanilla JS, HTML5, CSS3)*  
> Engineered a multi-tenant SaaS inventory, billing, and physical asset lifecycle web application featuring 24 3NF InnoDB tables, server-enforced RBAC, `SELECT ... FOR UPDATE` concurrency control, Weighted Average Costing, historical `unit_cost_snapshot` gross profit, single-custodian asset locking, rule-based operational alerts, interactive HTML5 `<canvas>`/`<svg>` analytics, immutable audit logs, and spreadsheet-formula-safe CSV exports.

---

## 26. Conclusion
StockWise demonstrates how core DBMS principles—Third Normal Form normalization, ACID transactions, row-level concurrency locking, point-in-time historical snapshots, generated unique constraints, views, stored procedures, and immutability triggers—combine with clean PHP 8.x and Vanilla JavaScript to solve real operational inventory, billing, asset, and analytics challenges securely without external framework overhead.
