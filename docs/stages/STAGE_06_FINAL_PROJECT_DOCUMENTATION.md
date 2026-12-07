# Stage 6: StockWise — Final Project Documentation & Viva Preparation Guide

**Project Title:** StockWise – Smart Stock & Asset Management System (Academic Topic No. 44)  
**Environment Verified:** Windows · XAMPP Apache (`mpm_winnt`) · PHP `8.3.37 (ZTS)` · MySQL Community Server `8.0.46` (`MySQL80`)  
**Database:** `stockwise_db` (`24` Base Tables · `8` Views · `1` Stored Procedure · `2` Triggers · `InnoDB` · `utf8mb4_unicode_ci`)  
**Documentation Status:** **Finalized from Actual Source Code, Database Schema & Verified Stage 1–5 Results**

---

## Quick Navigation (20 Sections)

1. [Project Introduction, Objectives, Scope & Problem Statement](#1-project-introduction-objectives-scope--problem-statement)
2. [Technology Stack & System Architecture](#2-technology-stack--system-architecture)
3. [Complete Admin & Staff Feature Explanations](#3-complete-admin--staff-feature-explanations)
4. [Project Folder Structure & File Responsibilities](#4-project-folder-structure--file-responsibilities)
5. [Complete ER Diagram (Actual Database Schema)](#5-complete-er-diagram-actual-database-schema)
6. [Data Dictionary for All 24 Database Tables](#6-data-dictionary-for-all-24-database-tables)
7. [Primary Keys, Foreign Keys, Relationships, Constraints & Indexes](#7-primary-keys-foreign-keys-relationships-constraints--indexes)
8. [Database Normalization (1NF, 2NF, 3NF) with Project Examples](#8-database-normalization-1nf-2nf-3nf-with-project-examples)
9. [All 8 Views, 1 Stored Procedure & 2 Triggers](#9-all-8-views-1-stored-procedure--2-triggers)
10. [Important SQL Queries with Explanations](#10-important-sql-queries-with-explanations)
11. [ACID Properties, Transactions & Rollback](#11-acid-properties-transactions--rollback)
12. [Authentication, Session Management, RBAC & Security](#12-authentication-session-management-rbac--security)
13. [Inventory Valuation, WAC, COGS & Gross Profit Calculations](#13-inventory-valuation-wac-cogs--gross-profit-calculations)
14. [Complete Frontend-to-Backend-to-Database Workflows](#14-complete-frontend-to-backend-to-database-workflows)
15. [Phase-Wise Development & Verified Testing Results](#15-phase-wise-development--verified-testing-results)
16. [All Encountered Bugs, Root Causes & Fixes](#16-all-encountered-bugs-root-causes--fixes)
17. [Windows Installation & Execution Guide](#17-windows-installation--execution-guide)
18. [College Project Demonstration Sequence](#18-college-project-demonstration-sequence)
19. [Important DBMS & Project Viva Questions with Simple Answers](#19-important-dbms--project-viva-questions-with-simple-answers)
20. [Limitations & Future Enhancements](#20-limitations--future-enhancements)

---

## 1. Project Introduction, Objectives, Scope & Problem Statement

### Introduction
**StockWise** is a centralized, multi-tenant web application built for small and mid-sized businesses (such as electronics retailers and pharmacies) to manage **two distinct operational domains** inside a single platform:
1. **Saleable Inventory & Billing:** Product catalog, batch/expiry tracking, supplier purchases, Weighted Average Cost (WAC), Point-of-Sale (POS) billing, printable invoices, and sales returns.
2. **Internal Physical Assets & Maintenance:** Equipment registry (laptops, barcode scanners, printers), one-custodian-at-a-time employee assignments, transfers, returns, preventive/repair maintenance logs, and employee issue reporting.

### Problem Statement
Growing businesses commonly rely on disconnected spreadsheets or manual registers for stock, billing, and company equipment. That creates:
- **Overselling & negative stock** when multiple staff bill simultaneously without row-level locking.
- **Inaccurate historical profits** when purchase costs fluctuate later without freezing sale-time unit cost (`unit_cost_snapshot`).
- **Missing or double-assigned equipment** because physical assets are mixed with bulk inventory quantities or lack custodian tracking.
- **Confidentiality leaks** when billing staff can see supplier purchase prices, profit margins, or organization-wide analytics.
- **Silent stock shrinkage & expired batches** due to lack of rule-based alerts and immutable audit logs.

### Project Objectives
- Build a strict **multi-tenant MySQL 8.0 (`stockwise_db`) + PHP 8.x PDO + Vanilla JS** application with zero external frameworks.
- Separate **Admin** (full business/financial/employee control) and **Staff** (POS billing, stock operations, personal assigned assets, non-confidential alerts) using server-side RBAC.
- Guarantee inventory and financial accuracy through **atomic PDO transactions** (`SELECT ... FOR UPDATE`), MySQL `CHECK` constraints, WAC updates, and immutable ledgers (`stock_transactions`, `activity_logs`).
- Track physical assets with a database-enforced **single active assignment constraint** (`active_asset_guard`).

### Project Scope
- **Included:** Public landing page, organization + initial Admin registration, unified rate-limited login, Admin & Staff dashboards, Categories/Products/Batches, Suppliers & Purchases with partial/full payments, POS Billing/Invoices/Returns, Asset Registry/Lifecycle/Maintenance/Issues, Smart Rule-Based Alerts & Restock Recommendations, Business Analytics & CSV Export, Immutable Audit Logs, Organization Settings & User Theme Preferences.
- **Excluded (Current Scope):** External payment gateways, multi-warehouse transfers, automated email/SMS gateways, barcode hardware driver integration.

---

## 2. Technology Stack & System Architecture

### Allowed Technology Stack (Strictly Enforced)
| Layer | Technologies Used | Purpose |
| :--- | :--- | :--- |
| **Frontend Markup & CSS** | HTML5, CSS3 (CSS variables in `tokens.css`, Grid, Flexbox, `@media print`) | Responsive dark/light UI and clean printable invoices (`shared/invoice_print.php`) |
| **Frontend Scripting** | Vanilla JavaScript (ES6+, `fetch()` API via `assets/js/api.js`, DOM APIs, inline SVG/Canvas charts) | Dynamic SPA-like tables, modals, POS cart, charts without React/jQuery/Chart.js |
| **Backend** | PHP `8.3.37` (`PDO`, `pdo_mysql`, native sessions, `password_hash()` / `password_verify()`) | Auth/RBAC guards, atomic business services, REST-style JSON APIs |
| **Database** | MySQL Community Server `8.0.46` (`InnoDB`, `utf8mb4_unicode_ci`, `DECIMAL(12,2)`) | 3NF relational storage, `CHECK` constraints, generated column guard, Views, SP, Triggers |
| **Web Server** | XAMPP Apache (`mpm_winnt`) + `.htaccess` hardening | Request routing, security headers, blocking `.env`, `.sql`, and internal folders |

### System Architecture Diagram
```mermaid
flowchart LR
  Browser["Browser UI<br/>(HTML5 + CSS3 + Vanilla JS)"] -->|GET Page Render| Pages["Page Entry Points<br/>public/ · admin/ · staff/ · shared/"]
  Browser -->|JSON fetch + X-CSRF-Token| API["JSON API Layer<br/>api/*.php"]
  Pages --> Guards["Auth & RBAC Guards<br/>session.php · auth_guard.php · csrf.php"]
  API --> Guards
  Guards --> Services["Business Service Layer<br/>services/*Service.php"]
  Services -->|Prepared Statements + PDO Transactions| DB[("MySQL 8.0.46<br/>stockwise_db (InnoDB)<br/>24 Tables · 8 Views · 1 SP · 2 Triggers")]
```

---

## 3. Complete Admin & Staff Feature Explanations

### Admin Features (`admin/` — Protected by `requireRole(['admin'])`)
1. **Dashboard (`admin/dashboard.php`):** Today's/Monthly Revenue, Gross Profit, Inventory Cost & Retail Value, Pending Supplier Dues, Active Assets, Low/Out-of-Stock/Expiry/Warranty/Maintenance summaries, Revenue vs Profit chart, and recent activity feed.
2. **Staff Management (`admin/staff.php`):** Create Staff accounts, edit contact info, reset passwords, and **deactivate/reactivate** Staff (deactivated Staff are immediately blocked on next request by `requireAuth()`).
3. **Products & Categories (`admin/products.php`):** Create/update categories and products with `SKU`, `purchase_price`, `selling_price`, `min_stock_threshold`, `safety_stock`, `reorder_lead_time_days`, `track_batches`, and soft deactivation (`status = 'inactive'`).
4. **Stock Movements & Batches (`admin/inventory.php`):** Perform manual `stock_in`, `stock_out`, `damaged`, `lost`, `adjustment_in`, `adjustment_out` (with mandatory reasons on adjustments/damage/loss), inspect active/expiring batches, and view full `stock_transactions` ledger including `unit_cost_snapshot`.
5. **Suppliers & Purchases (`admin/suppliers.php`, `admin/purchases.php`):** Manage suppliers and lead times, create `draft`/`ordered`/`confirmed` multi-item purchases, confirm deliveries (updating stock & WAC atomically once), and record partial/full supplier payments while blocking overpayments.
6. **Sales, Billing & Returns (`admin/sales.php`):** Manage customers (including `total_spent`), run POS billing, view `total_cost` and `gross_profit` per invoice, print invoices (`shared/invoice_print.php`), and process partial/full **Sales Returns** (`RET-YYYYMM-XXXX`, Admin-only) with optional restock.
7. **Physical Assets & Maintenance (`admin/assets.php`, `admin/maintenance.php`):** Manage asset categories and physical assets (`asset_code`, serial number, purchase value, warranty expiry), assign to active employees, transfer between employees (`transfer_from_assignment_id`), process returns, retire assets softly (`status = 'retired'`), schedule/complete maintenance records, and resolve employee-reported issues.
8. **Smart Alerts & Thresholds (`admin/alerts.php`):** Scan and deduplicate notifications across all alert rules, mark read/all read, view sales-velocity restock recommendations, and configure organization alert thresholds.
9. **Business Analytics & CSV Export (`admin/reports.php`):** View daily/monthly/yearly Sales vs Gross Profit trends, Category Inventory Valuation, Best-Selling & Slow-Moving products, Supplier Summary, Stock Movement breakdown, Asset Utilization & Maintenance expenses, and export formula-safe CSV files.
10. **Audit Logs & Settings (`admin/logs.php`, `admin/settings.php`):** Filter organization-wide `activity_logs` with redacted before/after JSON snapshots; update organization profile, 3-letter currency code/symbol, and default theme.

### Staff Features (`staff/` — Protected by `requireRole(['staff'])`)
1. **Staff Dashboard (`staff/dashboard.php`):** Shows personal today/monthly sales revenue, assigned assets count, active low-stock operational cues, and personal quick actions (**zero** org profits or purchase costs shown).
2. **POS & My Sales (`staff/pos_sales.php`):** Add customers (without `total_spent`), create multi-item bills using server-side selling prices, print own invoices, and review **only personal sales** (`created_by = currentUserId()`, without `total_cost` or `gross_profit`). Cannot process returns.
3. **Operational Inventory (`staff/inventory.php`):** View stock levels, add `stock_in`/`stock_out`/`damaged`/`lost` movements (with mandatory reasons for damage/loss), **strictly blocked** from viewing `purchase_price`, `weighted_avg_cost`, `unit_cost_snapshot`, `adjustment_in`/`adjustment_out`, or deleting products.
4. **My Assigned Assets (`staff/my_assets.php`):** View equipment currently assigned to self, view past returned equipment, and submit **Asset Issue Reports** (`report_issue`) strictly for assets actively assigned to self (`403` on unassigned assets).
5. **Operational Alerts & Personal Activity (`staff/alerts.php`, `staff/activity.php`):** View stock/batch notifications without confidential financial alerts or threshold controls; view own activity timeline without confidential JSON diff snapshots.
6. **Profile & Theme (`shared/profile.php`):** Update name/phone, change password (`change_password`), and save personal theme (`system`/`light`/`dark`).

---

## 4. Project Folder Structure & File Responsibilities

```text
StockWise/
├── index.php                     # Root router (redirects logged-in users by role, else public/index.php)
├── .htaccess                     # Blocks .env/.sql/.md/internal dirs; disables directory listing; security headers
├── .env / .env.example           # Local DB & app environment config (excluded from Git & HTTP)
├── config/
│   ├── app.php                   # Thread-safe request-local .env loader (stockwise_config_store) & constants
│   └── database.php              # Strict PDO MySQL 8.0 singleton (ATTR_EMULATE_PREPARES=false, strict sql_mode)
├── includes/
│   ├── session.php               # Hardened STOCKWISE_SESSID cookie (HttpOnly, SameSite=Lax, 7200s idle timeout)
│   ├── helpers.php               # e() XSS escaping, appUrl(), redirect(), cleanString(), jsonResponse()
│   ├── csrf.php                  # 64-hex random token generation & hash_equals() verification
│   ├── auth_guard.php            # requireAuth(), requireRole(), DB-backed active status re-check, 503 DB guard
│   ├── icons.php                 # Inline SVG icon helper (sw_icon)
│   ├── layout_header.php         # Shared app shell, CSRF meta tag, topbar notification bell & theme hook
│   ├── layout_sidebar.php        # Role-aware Admin / Staff navigation sidebar
│   └── layout_footer.php         # Shared footer & page-specific JS loader
├── public/                       # index.php (landing), login.php, register.php, logout.php
├── admin/                        # 13 Admin-only pages (dashboard, staff, products, inventory, suppliers, purchases, sales, assets, maintenance, alerts, reports, logs, settings)
├── staff/                        # 6 Staff-only pages (dashboard, inventory, pos_sales, my_assets, alerts, activity)
├── shared/                       # alerts_view.php, inventory_view.php, sales_view.php, logs_view.php, invoice_print.php, profile.php
├── api/                          # 14 JSON API endpoints (auth, dashboard, staff, products, inventory, suppliers, purchases, sales, assets, maintenance, alerts, analytics, logs, settings)
├── services/                     # 12 Business Service classes (AuthService, DashboardService, StaffService, InventoryService, PurchaseService, SaleService, AssetService, MaintenanceService, AlertService, AnalyticsService, AuditLogService, SettingsService)
├── assets/
│   ├── css/                      # tokens.css, base.css, layout.css, components.css, auth.css, landing.css
│   └── js/                       # api.js, ui.js, auth.js, dashboard.js, staff.js, inventory.js, purchases.js, sales.js, assets.js, alerts.js, analytics.js, logs_settings.js
├── database/
│   ├── schema.sql                # Complete MySQL 8.0 schema (24 tables, 4 base views, 1 SP, 2 triggers)
│   ├── seed_demo.sql             # Optional demo data (Apex Retail & Electronics, CarePlus Pharmacy)
│   └── migrations/               # 001_initial_schema.sql, 002_phase08_alert_thresholds.sql, 003_phase09_analytics_views.sql, 004_phase10_performance_indexes.sql, repair_stage2_partial_import.sql
├── tests/                        # phase01_db_test.sql, test_db_connection.php, phase02..phase11 PHP tests, run_all_tests.ps1
└── docs/                         # stages/ (STAGE_01..06 .md), printable/ (STAGE_01..06 & PHASE_00..12 .html), phases/, architecture & design docs
```

---

## 5. Complete ER Diagram (Actual Database Schema)

*(Note: `schema_migrations` and `login_attempts` are standalone system/security tables; the 22 organization-scoped domain tables connect cleanly under `organizations` as shown below.)*

```mermaid
erDiagram
  organizations ||--|| organization_settings : "has_settings"
  organizations ||--o{ users : "employs"
  organizations ||--o{ categories : "defines"
  organizations ||--o{ products : "owns"
  organizations ||--o{ product_batches : "tracks"
  organizations ||--o{ suppliers : "buys_from"
  organizations ||--o{ customers : "sells_to"
  organizations ||--o{ purchases : "records"
  organizations ||--o{ sales : "issues"
  organizations ||--o{ sales_returns : "processes"
  organizations ||--o{ stock_transactions : "audits"
  organizations ||--o{ asset_categories : "classifies"
  organizations ||--o{ assets : "owns"
  organizations ||--o{ asset_assignments : "tracks"
  organizations ||--o{ maintenance_records : "services"
  organizations ||--o{ asset_issues : "logs"
  organizations ||--o{ notifications : "alerts"
  organizations ||--o{ activity_logs : "records"

  categories ||--o{ products : "groups"
  products ||--o{ product_batches : "split_into"
  products ||--o{ purchase_items : "ordered_in"
  products ||--o{ sale_items : "sold_in"
  products ||--o{ sales_return_items : "returned_in"
  products ||--o{ stock_transactions : "moves"

  suppliers ||--o{ purchases : "supplies"
  users ||--o{ purchases : "created_by"
  purchases ||--o{ purchase_items : "contains"
  product_batches ||--o{ purchase_items : "received_as"

  customers ||--o{ sales : "billed_to"
  users ||--o{ sales : "cashier"
  sales ||--o{ sale_items : "contains"
  product_batches ||--o{ sale_items : "drawn_from"
  sales ||--o{ sales_returns : "reversed_by"
  users ||--o{ sales_returns : "processed_by"
  sales_returns ||--o{ sales_return_items : "contains"
  sale_items ||--o{ sales_return_items : "references"

  asset_categories ||--o{ assets : "groups"
  assets ||--o{ asset_assignments : "assigned_via"
  users ||--o{ asset_assignments : "assigned_to_or_by"
  asset_assignments ||--o{ asset_assignments : "transferred_from"
  assets ||--o{ maintenance_records : "maintained_by"
  users ||--o{ maintenance_records : "logged_by"
  assets ||--o{ asset_issues : "has_issues"
  users ||--o{ asset_issues : "reported_or_resolved_by"
  users ||--o{ notifications : "targeted_to"
  users ||--o{ activity_logs : "actor"
```

---

## 6. Data Dictionary for All 24 Database Tables

*(Derived directly from [schema.sql](file:///c:/Users/dell/Downloads/StockWise/database/schema.sql) and [002_phase08_alert_thresholds.sql](file:///c:/Users/dell/Downloads/StockWise/database/migrations/002_phase08_alert_thresholds.sql) / [004_phase10_performance_indexes.sql](file:///c:/Users/dell/Downloads/StockWise/database/migrations/004_phase10_performance_indexes.sql).)*

| # | Table Name | Purpose | Key Columns & Types | Primary Key & Unique / Check / Key Indexes |
| :---: | :--- | :--- | :--- | :--- |
| 1 | `schema_migrations` | Tracks applied SQL migrations | `id` (`BIGINT UNSIGNED`), `version` (`VARCHAR(64)`), `description` (`VARCHAR(255)`), `applied_at` (`DATETIME`) | PK `id`; UQ `uq_schema_migrations_version` (`version`) |
| 2 | `organizations` | Multi-tenant root company entity | `id` (`BIGINT UNSIGNED`), `name` (`VARCHAR(150)`), `business_type` (`VARCHAR(80)`), `email` (`VARCHAR(150)`), `phone` (`VARCHAR(30)`), `address` (`TEXT`), `registration_no` (`VARCHAR(80)`), `status` (`ENUM('active','suspended')`), `created_at`, `updated_at` | PK `id`; UQ `uq_organizations_email` (`email`); IDX `idx_organizations_status` (`status`) |
| 3 | `organization_settings` | 1:1 organization defaults, alert thresholds & theme | `organization_id` (`BIGINT UNSIGNED`), `currency_code` (`CHAR(3)`), `currency_symbol` (`VARCHAR(10)`), `default_low_stock_threshold` (`DECIMAL(12,2)`), `expiry_alert_days`, `dead_stock_days`, `overstock_multiplier` (`DECIMAL(5,2)`), `default_lead_time_days`, `safety_stock_days`, `warranty_alert_days`, `maintenance_alert_days`, `restock_lookback_days`, `theme_default` (`ENUM('light','dark')`) | PK `organization_id` (FK `organizations.id` `ON DELETE CASCADE`); CHECK `default_low_stock_threshold >= 0 AND overstock_multiplier >= 1.00` |
| 4 | `users` | Admin & Staff login accounts | `id` (`BIGINT UNSIGNED`), `organization_id`, `full_name` (`VARCHAR(120)`), `email` (`VARCHAR(150)`), `phone`, `password_hash` (`VARCHAR(255)`), `role` (`ENUM('admin','staff')`), `status` (`ENUM('active','inactive')`), `theme_preference` (`ENUM('system','light','dark')`), `last_login_at`, `created_at`, `updated_at` | PK `id`; UQ `uq_users_email` (`email`); IDX `idx_users_org_role` (`organization_id`, `role`, `status`) |
| 5 | `login_attempts` | Brute-force lockout log (5 fails / 15 mins) | `id` (`BIGINT UNSIGNED`), `email` (`VARCHAR(150)`), `ip_address` (`VARCHAR(45)`), `success` (`TINYINT(1)`), `attempted_at` (`DATETIME`) | PK `id`; IDX `idx_login_attempts_email_time`, `idx_login_attempts_ip_time` |
| 6 | `categories` | Saleable product categories per org | `id`, `organization_id`, `name` (`VARCHAR(100)`), `description` (`VARCHAR(255)`), `status` (`ENUM('active','inactive')`), `created_at` | PK `id`; UQ `uq_categories_org_name` (`organization_id`, `name`) |
| 7 | `products` | Saleable SKU catalog, stock & WAC | `id`, `organization_id`, `category_id`, `sku` (`VARCHAR(64)`), `name` (`VARCHAR(160)`), `description`, `unit_of_measure` (`VARCHAR(30)`), `purchase_price`, `weighted_avg_cost`, `selling_price`, `current_stock`, `min_stock_threshold`, `safety_stock` (`DECIMAL(12,2)`), `reorder_lead_time_days` (`INT UNSIGNED`), `track_batches` (`TINYINT(1)`), `status` (`ENUM('active','inactive')`), `created_at`, `updated_at` | PK `id`; UQ `uq_products_org_sku` (`organization_id`, `sku`); CHECK all prices, WAC, stock & thresholds `>= 0`; IDX `idx_products_org_status`, `idx_products_org_category`, `idx_products_org_name` |
| 8 | `product_batches` | Lot numbers & expiry tracking | `id`, `organization_id`, `product_id`, `batch_number` (`VARCHAR(80)`), `manufacture_date` (`DATE`), `expiry_date` (`DATE`), `quantity_received`, `quantity_remaining`, `unit_cost` (`DECIMAL(12,2)`), `status` (`ENUM('active','depleted','expired')`), `received_at` | PK `id`; UQ `uq_batches_org_prod_num` (`organization_id`, `product_id`, `batch_number`); CHECK `quantity_received > 0 AND quantity_remaining >= 0 AND unit_cost >= 0`; IDX `idx_batches_org_expiry` |
| 9 | `suppliers` | Vendor directory & lead times | `id`, `organization_id`, `name` (`VARCHAR(150)`), `contact_person`, `email`, `phone`, `address`, `tax_id` (`VARCHAR(60)`), `lead_time_days` (`INT UNSIGNED`), `status` (`ENUM('active','inactive')`), `created_at`, `updated_at` | PK `id`; IDX `idx_suppliers_org_status`, `idx_suppliers_org_name` |
| 10 | `customers` | Customer directory per org | `id`, `organization_id`, `name` (`VARCHAR(150)`), `phone`, `email`, `address`, `created_at` | PK `id`; IDX `idx_customers_org_name`, `idx_customers_org_phone` |
| 11 | `purchases` | Supplier purchase orders & payables | `id`, `organization_id`, `supplier_id`, `created_by`, `invoice_reference` (`VARCHAR(80)`), `purchase_date` (`DATE`), `expected_delivery_date`, `subtotal`, `tax_amount`, `total_amount`, `paid_amount` (`DECIMAL(12,2)`), `payment_status` (`ENUM('pending','partial','paid')`), `status` (`ENUM('draft','ordered','confirmed','cancelled')`), `notes`, `created_at`, `updated_at` | PK `id`; UQ `uq_purchases_org_sup_ref` (`organization_id`, `supplier_id`, `invoice_reference`); CHECK amounts `>= 0`; IDX `idx_purchases_org_status_date`, `idx_purchases_org_date_status` |
| 12 | `purchase_items` | Line items inside a purchase | `id`, `organization_id`, `purchase_id`, `product_id`, `batch_id`, `batch_number`, `expiry_date`, `quantity`, `unit_cost`, `line_total` (`DECIMAL(12,2)`) | PK `id`; CHECK `quantity > 0 AND unit_cost >= 0 AND line_total >= 0`; IDX `idx_purchase_items_purchase`, `idx_purchase_items_org_prod` |
| 13 | `sales` | Customer invoices & profit totals | `id`, `organization_id`, `customer_id`, `walkin_customer_name`, `created_by`, `invoice_number` (`VARCHAR(60)`), `sale_date` (`DATETIME`), `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `total_cost`, `gross_profit` (`DECIMAL(12,2)`), `payment_method` (`ENUM('cash','card','upi','bank_transfer','credit')`), `status` (`ENUM('completed','partially_returned','returned')`), `notes`, `created_at` | PK `id`; UQ `uq_sales_org_invoice` (`organization_id`, `invoice_number`); CHECK subtotal/discount/tax/total/cost `>= 0`; IDX `idx_sales_org_date`, `idx_sales_org_user`, `idx_sales_org_date_status` |
| 14 | `sale_items` | Sold items with frozen cost snapshot | `id`, `organization_id`, `sale_id`, `product_id`, `batch_id`, `quantity`, `returned_quantity`, `unit_selling_price`, `unit_cost_snapshot`, `discount_amount`, `line_total`, `line_profit` (`DECIMAL(12,2)`) | PK `id`; CHECK `quantity > 0 AND returned_quantity >= 0 AND returned_quantity <= quantity` and prices/costs `>= 0`; IDX `idx_sale_items_sale`, `idx_sale_items_org_prod` |
| 15 | `sales_returns` | Return headers (`RET-YYYYMM-XXXX`) | `id`, `organization_id`, `sale_id`, `processed_by`, `return_number` (`VARCHAR(60)`), `return_date` (`DATETIME`), `reason` (`VARCHAR(255)`), `total_refund` (`DECIMAL(12,2)`), `created_at` | PK `id`; UQ `uq_sales_returns_org_num` (`organization_id`, `return_number`); CHECK `total_refund >= 0`; IDX `idx_sales_returns_sale` |
| 16 | `sales_return_items` | Returned line quantities & restock flag | `id`, `organization_id`, `sales_return_id`, `sale_item_id`, `product_id`, `batch_id`, `quantity`, `refund_amount` (`DECIMAL(12,2)`), `restocked` (`TINYINT(1)`) | PK `id`; CHECK `quantity > 0 AND refund_amount >= 0`; IDX `idx_return_items_return`, `idx_return_items_sale_item` |
| 17 | `stock_transactions` | Immutable stock movement ledger | `id`, `organization_id`, `product_id`, `batch_id`, `user_id`, `transaction_type` (`ENUM(9 types)`), `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost_snapshot` (`DECIMAL(12,2)`), `reference_type`, `reference_id`, `reason`, `created_at` | PK `id`; CHECK `quantity_before >= 0 AND quantity_after >= 0`; IDX `idx_stock_tx_org_prod_date`, `idx_stock_tx_org_type_date`, `idx_stock_tx_org_date`; Delete blocked by trigger |
| 18 | `asset_categories` | Physical asset categories per org | `id`, `organization_id`, `name` (`VARCHAR(100)`), `description`, `created_at` | PK `id`; UQ `uq_asset_categories_org_name` (`organization_id`, `name`) |
| 19 | `assets` | Individually tracked company equipment | `id`, `organization_id`, `category_id`, `asset_code` (`VARCHAR(64)`), `name` (`VARCHAR(160)`), `description`, `serial_number`, `purchase_date`, `purchase_value` (`DECIMAL(12,2)`), `warranty_expiry`, `asset_condition` (`ENUM`), `location`, `status` (`ENUM('available','assigned','under_maintenance','damaged','lost','retired')`), `retired_at`, `disposal_notes`, `created_at`, `updated_at` | PK `id`; UQ `uq_assets_org_code` (`organization_id`, `asset_code`); CHECK `purchase_value >= 0`; IDX `idx_assets_org_status`, `idx_assets_org_warranty` |
| 20 | `asset_assignments` | Custodian history & single-active guard | `id`, `organization_id`, `asset_id`, `assigned_to_user_id`, `assigned_by_user_id`, `assigned_at`, `expected_return_date`, `returned_at`, `return_condition`, `transfer_from_assignment_id`, `notes`, `active_asset_guard` (`GENERATED ALWAYS AS (IF(returned_at IS NULL, asset_id, NULL)) STORED`) | PK `id`; UQ `uq_one_active_assignment` (`active_asset_guard`); FK `fk_assignments_asset` (`ON DELETE RESTRICT ON UPDATE RESTRICT`); IDX `idx_assignments_org_asset`, `idx_assignments_org_assignee` |
| 21 | `maintenance_records` | Servicing schedules & repair expenses | `id`, `organization_id`, `asset_id`, `logged_by_user_id`, `maintenance_type` (`ENUM`), `service_date`, `next_service_date`, `vendor_name`, `cost` (`DECIMAL(12,2)`), `description`, `status` (`ENUM('scheduled','in_progress','completed')`), `completed_at`, `created_at` | PK `id`; CHECK `cost >= 0`; IDX `idx_maint_org_asset`, `idx_maint_org_next_date` |
| 22 | `asset_issues` | Employee issue reports & resolutions | `id`, `organization_id`, `asset_id`, `reported_by_user_id`, `resolved_by_user_id`, `title` (`VARCHAR(160)`), `description`, `severity` (`ENUM`), `status` (`ENUM('open','in_review','resolved','closed')`), `resolution_notes`, `reported_at`, `resolved_at` | PK `id`; IDX `idx_issues_org_status`, `idx_issues_asset` |
| 23 | `notifications` | Deduplicated rule-based alerts | `id`, `organization_id`, `target_user_id`, `target_role` (`ENUM('all','admin','staff')`), `alert_type`, `alert_key` (`VARCHAR(120)`), `title`, `message`, `severity` (`ENUM('info','warning','critical')`), `reference_type`, `reference_id`, `is_read`, `created_at` | PK `id`; IDX `idx_notif_org_read`, `idx_notif_org_key` |
| 24 | `activity_logs` | Immutable JSON audit trail | `id`, `organization_id`, `user_id`, `action` (`VARCHAR(80)`), `entity_type` (`VARCHAR(50)`), `entity_id`, `old_values` (`JSON`), `new_values` (`JSON`), `ip_address` (`VARCHAR(45)`), `created_at` | PK `id`; IDX `idx_logs_org_date`, `idx_logs_org_user`, `idx_logs_entity`; Delete blocked by trigger |

---

## 7. Primary Keys, Foreign Keys, Relationships, Constraints & Indexes

- **Referential Integrity Rules:**
  - Every tenant-scoped table references `organizations(id)` with `ON DELETE RESTRICT` (except `organization_settings` and `notifications` with `ON DELETE CASCADE`), preventing accidental deletion of organizations with business history.
  - Header/child transactional items (`purchase_items -> purchases`, `sales_return_items -> sales_returns`) cascade only on draft/header deletion, whereas `sale_items -> sales`, `stock_transactions -> products`, and `asset_assignments -> assets` use `ON DELETE RESTRICT` so historical financial/inventory/asset history is never wiped.
  - Optional references (`sales.customer_id`, `purchase_items.batch_id`, `sale_items.batch_id`, `asset_issues.resolved_by_user_id`, `activity_logs.user_id`) use `ON DELETE SET NULL`.
  - **MySQL 8.0 Generated-Column Constraint (`ERROR 3104` Lesson):** `fk_assignments_asset` uses `ON DELETE RESTRICT ON UPDATE RESTRICT` because `asset_assignments.active_asset_guard` is a `STORED` generated column referencing `asset_id`.
- **Business Rule Constraints:**
  - `uq_one_active_assignment`: Because `active_asset_guard` becomes `asset_id` when `returned_at IS NULL` and `NULL` once returned (and MySQL `UNIQUE` allows multiple `NULL`s), a physical asset can have **multiple historical assignments** (`returned_at IS NOT NULL`) but **at most ONE active assignment** (`returned_at IS NULL`) at the database level!
  - `chk_sale_items_vals`: Enforces `returned_quantity <= quantity` directly in MySQL in addition to PHP checks.
  - `chk_products_non_negative` & `chk_stock_tx_balances`: Prevent negative stock even if an unexpected bug hits the DB layer.
- **Composite Multi-Tenant Indexes:** All major query tables index `organization_id` first (e.g., `idx_sales_org_date_status`, `idx_purchases_org_date_status`, `idx_stock_tx_org_date`, `idx_products_org_status`, `idx_batches_org_expiry`), keeping organization-filtered queries fast without cross-tenant scans.

---

## 8. Database Normalization (1NF, 2NF, 3NF) with Project Examples

1. **First Normal Form (1NF — Atomic Values & Repeating Groups Removed):**
   - No comma-separated product lists inside a single invoice row. Multi-item invoices split cleanly into `sales` (header) + `sale_items` (one row per sold item), and multi-item POs split into `purchases` + `purchase_items`.
2. **Second Normal Form (2NF — No Partial Dependency on Composite Keys):**
   - All 24 tables use single-column surrogate primary keys (`id`) or single-column natural PK (`organization_settings.organization_id`), eliminating partial dependencies. In `sale_items`, `quantity`, `unit_selling_price`, and `line_total` depend strictly on the line item's own `id`.
3. **Third Normal Form (3NF — No Transitive Dependencies):**
   - **Organization Profile vs Settings:** Thresholds and currency settings (`currency_code`, `default_low_stock_threshold`, `expiry_alert_days`) live in `organization_settings` (`1:1`), keeping `organizations` focused purely on identity.
   - **Product vs Category:** Category name/description live in `categories`, referenced by `products.category_id` rather than duplicating category text across products.
   - **Asset vs Custodian:** Employee details (`full_name`, `email`) stay in `users`; `asset_assignments` stores `assigned_to_user_id` and `assigned_by_user_id`.
   - **Intentional Accounting Exception (`unit_cost_snapshot`, `unit_selling_price`, `line_total`):** Storing `unit_cost_snapshot` on `sale_items` and `stock_transactions` is a **deliberate accounting design choice**, not an accidental 3NF violation: `products.weighted_avg_cost` changes over time with new purchases, whereas historical COGS and gross profit on past invoices must stay immutable forever.

---

## 9. All 8 Views, 1 Stored Procedure & 2 Triggers

### 8 Read-Only Views
1. **`vw_inventory_alerts`** (`schema.sql`): Classifies active products as `OUT_OF_STOCK` (`0`), `LOW_STOCK` (`<= min_stock_threshold`), or `NORMAL`.
2. **`vw_expiring_batches`** (`schema.sql`): Lists active batches with remaining stock and expiry date, classifying `EXPIRED`, `EXPIRING_SOON` (`<= expiry_alert_days`), or `OK`.
3. **`vw_asset_warranty_maintenance`** (`schema.sql`): Shows non-retired assets, `warranty_days_left`, and earliest `upcoming_service_date` from uncompleted maintenance records.
4. **`vw_monthly_sales_summary`** (`schema.sql`): Aggregates non-returned sales by `(organization_id, YYYY-MM)` (`invoice_count`, `total_revenue`, `total_cost`, `gross_profit`).
5. **`vw_daily_sales_summary`** (`003_phase09_analytics_views.sql`): Daily aggregates of non-returned sales per org.
6. **`vw_category_inventory_valuation`** (`003_phase09_analytics_views.sql`): Active categories joined to active products showing `product_count`, `total_units`, `cost_value` (`SUM(current_stock * weighted_avg_cost)`), and `retail_value`.
7. **`vw_supplier_purchase_summary`** (`003_phase09_analytics_views.sql`): Suppliers joined to non-cancelled purchases showing `purchase_count`, `total_spend`, `total_paid`, `pending_dues`, and `last_purchase_date`.
8. **`vw_asset_status_distribution`** (`003_phase09_analytics_views.sql`): Asset count and `total_purchase_value` grouped by `(organization_id, status)`.

### 1 Stored Procedure
- **`sp_get_restock_recommendations(IN p_org_id BIGINT UNSIGNED)`** (`schema.sql`):
  - Computes 30-day net units sold (`SUM(quantity - returned_quantity)`), Average Daily Sales (`ADS = units_sold_30d / 30.0`), Lead-Time Demand (`ADS * lead_time_days`), Reorder Requirement (`Lead-Time Demand + safety_stock`), and Suggested Purchase Qty (`GREATEST(0, ROUND(Reorder Requirement - (current_stock + pending_incoming_stock), 2))`).

### 2 Audit Immutability Triggers
- **`trg_stock_transactions_no_delete`** (`BEFORE DELETE ON stock_transactions`): Raises `SQLSTATE '45000'` blocking deletion of inventory audit history.
- **`trg_activity_logs_no_delete`** (`BEFORE DELETE ON activity_logs`): Raises `SQLSTATE '45000'` blocking deletion of user/system audit logs.
*(Note: No triggers update `products.current_stock`, preventing double-counting alongside PHP `InventoryService`.)*

---

## 10. Important SQL Queries with Explanations

1. **Row-Locked Stock Check (`InventoryService::applyStockMovement`):**
   ```sql
   SELECT id, name, current_stock, weighted_avg_cost, purchase_price, track_batches, status
   FROM products
   WHERE id = :id AND organization_id = :org_id
   FOR UPDATE;
   ```
   *Locks the exact product row inside the active transaction so concurrent cashiers serialize cleanly and never oversell.*

2. **Multi-Tenant Invoice History with Optional Walk-In Fallback (`SaleService::listSales`):**
   ```sql
   SELECT s.id, s.invoice_number, s.sale_date,
          COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer') AS customer_display,
          s.total_amount, s.payment_method, s.status, u.full_name AS cashier_name
   FROM sales s
   LEFT JOIN customers c ON c.id = s.customer_id
   INNER JOIN users u ON u.id = s.created_by
   WHERE s.organization_id = :org_id
   ORDER BY s.sale_date DESC, s.id DESC;
   ```
   *Uses `LEFT JOIN customers` so walk-in bills without a `customer_id` still display cleanly via `COALESCE`.*

3. **Staff Owned-Asset Check (`MaintenanceService::reportIssue`):**
   ```sql
   SELECT id
   FROM asset_assignments
   WHERE asset_id = :aid AND organization_id = :org_id
     AND assigned_to_user_id = :uid AND returned_at IS NULL
   LIMIT 1;
   ```
   *Verifies that a Staff member currently holds that physical asset before permitting an issue report (`403` otherwise).*

---

## 11. ACID Properties, Transactions & Rollback

- **Atomicity:** Multi-item sales (`SaleService::createSale`), purchase confirmations (`PurchaseService::confirmPurchaseInternal`), sales returns (`SaleService::processReturn`), and asset transfers (`AssetService::transferAsset`) wrap all inserts/updates inside `$pdo->beginTransaction()` ... `$pdo->commit()`. If item #2 fails due to insufficient stock, `$pdo->rollBack()` undoes item #1's stock deduction and deletes the invoice header automatically.
- **Consistency:** Enforced jointly by PHP validation (`422`/`400`), MySQL `FOREIGN KEY`, `UNIQUE`, `CHECK (>= 0)`, and `active_asset_guard`.
- **Isolation:** `InnoDB` row-level locks (`FOR UPDATE`) isolate concurrent stock mutations and asset assignments on the same row.
- **Durability:** Committed records reside in `InnoDB` tables, and `stock_transactions` + `activity_logs` are protected against deletion by `BEFORE DELETE` triggers.

---

## 12. Authentication, Session Management, RBAC & Security

- **Password Security:** `AuthService` hashes with `password_hash($password, PASSWORD_DEFAULT)` (`bcrypt`), checks `password_verify()`, and upgrades hashes via `password_needs_rehash()`.
- **Rate Limiting:** `login_attempts` tracks failed attempts by `email` or `ip_address`; `>= 5` failures within `15` minutes return `HTTP 429`.
- **Session Hardening (`includes/session.php`, `includes/auth_guard.php`):** Uses `STOCKWISE_SESSID`, `use_strict_mode=1`, `use_only_cookies=1`, `HttpOnly`, `SameSite=Lax`, `7200s` idle timeout, `session_regenerate_id(true)` on login, and live DB check in `requireAuth()` (immediately blocking deactivated users/orgs while returning `503` without erasing sessions on transient DB outages).
- **CSRF (`includes/csrf.php`):** Random 64-hex token verified with `hash_equals()` across all 11 POST `api/*.php` endpoints (`403` if invalid).
- **SQLi, XSS, CSV & File Protection:** `PDO::ATTR_EMULATE_PREPARES => false`, `e()` + `UI.escapeHtml()`, `AnalyticsService::sanitizeCsvCell()`, `AuditLogService` key redaction (`'[REDACTED]'`), and `.htaccess` blocking `.env`, `.sql`, `.md`, `config/`, `includes/`, `services/`, `database/`, `tests/`, and `docs/phases/`.

---

## 13. Inventory Valuation, WAC, COGS & Gross Profit Calculations

1. **Weighted Average Cost (WAC) on Confirmed Purchase (`InventoryService::applyStockMovement`):**
   $$\text{New WAC} = \frac{(\text{Stock Before} \times \text{Old WAC}) + (\text{Purchased Qty} \times \text{Unit Cost})}{\text{Stock Before} + \text{Purchased Qty}}$$
   *Example (Verified in Phase 05 & Phase 06):* `6` units @ `₹100.00` + `6` purchased @ `₹200.00` = `(600 + 1200) / 12` = **`₹150.00`**.
2. **Sale Snapshot, COGS & Gross Profit (`SaleService::createSale`):**
   - At sale time, `sale_items.unit_cost_snapshot` freezes `weighted_avg_cost` (or batch `unit_cost`).
   - $\text{Line Total} = (\text{Qty} \times \text{Selling Price}) - \text{Line Discount}$
   - $\text{COGS} = \sum (\text{Qty} \times \text{unit\_cost\_snapshot})$
   - $\text{Gross Profit} = (\text{Subtotal} - \text{Invoice Discount}) - \text{Total Cost}$
   - Because `unit_cost_snapshot` is frozen, future WAC increases do **not** alter historical invoice profits.
3. **Inventory Valuation (`AnalyticsService` / `vw_category_inventory_valuation`):**
   - Cost Valuation = $\sum (\text{current\_stock} \times \text{weighted\_avg\_cost})$
   - Retail Valuation = $\sum (\text{current\_stock} \times \text{selling\_price})$

---

## 14. Complete Frontend-to-Backend-to-Database Workflows

1. **User clicks "Create Sale" (`shared/sales_view.php` + `assets/js/sales.js`):**
   - `sales.js` collects customer, line items (`product_id`, `quantity`, item discount), invoice discount, tax, and unique `submit_token`.
   - `api.js` calls `fetch('/StockWise/api/sales.php', { method: 'POST', headers: { 'X-CSRF-Token': metaToken }, body: JSON })`.
2. **`api/sales.php` Security Gate:**
   - Runs `requireAuth(true)` (verifies session + active user/org in DB), reads `currentOrgId()` & `currentUserId()` from `$_SESSION`, and runs `verifyCsrfToken($body, true)`.
3. **`SaleService::createSale()` Transaction:**
   - Claims `submit_token` (or returns `409` duplicate submit), starts `$pdo->beginTransaction()`, generates `INV-YYYYMM-XXXX`, inserts `sales` header, loops items calling `InventoryService::applyStockMovement('sale_out', ..., $pdo)` (which locks `products`, deducts stock, appends `stock_transactions`), inserts `sale_items` with `unit_cost_snapshot`, updates `sales` totals, writes `activity_logs`, commits, and marks `submit_token` used.
4. **Browser Response:** `sales.js` updates the table, refreshes KPIs, and offers a direct link to `shared/invoice_print.php?id=...`.

---

## 15. Phase-Wise Development & Verified Testing Results

*(Only directly verified local CLI results, user-reported browser checks, and sandbox checks are recorded below.)*

| Stage | Scope | Automated CLI & Verification Results | Manual Browser / Server Checks |
| :---: | :--- | :--- | :--- |
| **Stage 1** | Project Audit | `77` PHP files linted (`0` errors); PHP `8.3.37` & MySQL `8.0.46` (`MySQL80`) verified | Missing `.env` identified cleanly |
| **Stage 2** | Database Configuration & Repair | `24/24` tables (`InnoDB`, `utf8mb4_unicode_ci`), `8/8` views, `1/1` SP, `2/2` triggers, `4/4` migrations, `tests/phase01_db_test.sql` & `test_db_connection.php` **PASS** | `stockwise_user` + `.env` configured locally |
| **Stage 3** | Website Execution & ZTS Session Bug Fix | `php -l` & zero-`getenv`/`putenv` scan **PASS** | Apache `/StockWise` alias, dashboards without `"Unable to verify session"`, `.env`/`schema.sql`/`database.php` `403` **PASS** *(20-req stress script not run)* |
| **Stage 4A** | Auth, Users & Dashboards | `phase02_auth_test.php` & `phase03_dashboard_test.php` **PASS** | Registration, login, dashboards, staff deactivation/reactivation, session invalidation, RBAC, logout **PASS** |
| **Stage 4B** | Inventory, Suppliers & Purchases | `phase04_inventory_test.php` (**22/22 PASS**), `phase05_purchase_test.php` (**21/21 PASS**) | Apex Admin & Staff purchase confirm, partial/full payments, overpayment rejection, damage stock (`11 -> 9`), insufficient stock block, RBAC **PASS** *(diff-price WAC & blank damage reason CLI-only)* |
| **Stage 4C** | Sales, POS & Returns | `phase06_sale_test.php` (**15/15 PASS**) | Apex Staff & Admin customer creation, POS billing, invoice generation, product return reported **PASS** |
| **Stage 4D** | Assets & Maintenance | `phase07_asset_test.php` (**25/25 PASS**) | Apex Admin & Staff asset registration, assignment, issue reporting, access restrictions, return, maintenance completion, issue resolve, retirement reported **PASS** |
| **Stage 4E** | Alerts, Analytics, Logs & Settings | `phase08_alerts_test.php` (**20/20 PASS**), `phase09_analytics_test.php` (**21/21 PASS**), `phase10_refinement_test.php` (**10/10 PASS**) | Apex Admin & Staff alerts, dedup, read/unread, thresholds, analytics filters, CSV export, audit logs, currency validation, Admin theme, Staff isolation/restrictions **PASS** *(Staff personal theme persistence not separately verified)* |
| **Stage 5** | Security & Master Regression | `77/77` PHP lint **PASS**; `phase11_security_and_regression_test.php` (**12/12 PASS**); Master `run_all_tests.ps1` (**11/11 suites PASS**, `ALL STOCKWISE CLI SUITES PASSED!`) | `.env`, `config/database.php`, `database/schema.sql`, `tests/` blocked with `403 Forbidden` **PASS** *(tests verified controls do not guarantee absolute security against untested vectors)* |

---

## 16. All Encountered Bugs, Root Causes & Fixes

| Stage | Issue / Error | Confirmed Root Cause | Fix Implemented |
| :---: | :--- | :--- | :--- |
| **Stage 2** | Schema stopped at 19 tables (`ERROR 3104`) | `asset_assignments.active_asset_guard` (`STORED` generated column on `asset_id`) conflicted with `fk_assignments_asset` `ON UPDATE CASCADE` in MySQL 8.0 | Changed `fk_assignments_asset` to `ON UPDATE RESTRICT` (since `assets.id` never changes) and created `repair_stage2_partial_import.sql` |
| **Stage 3** | Intermittent `"Unable to verify session"` & null dashboard KPIs | `putenv()`/`getenv()` race across Apache Windows ZTS threads in `config/app.php` + silent `'root'` fallback in `config/database.php` + `HTTP 500` in `auth_guard.php` | Replaced `putenv`/`getenv` with thread-safe `stockwise_config_store()`, removed `'root'` fallback, returned `HTTP 503` without clearing session, added `dashboard.js`/`ui.js` resilience |
| **Stage 4B** | `phase08`, `phase09`, `phase11` setup passed wrong stock key | Test scripts passed `'current_stock'` instead of `'initial_stock'` to `InventoryService::createProduct()` | Updated those 3 test scripts to `'initial_stock'` |
| **Stage 4E** | `phase08_alerts_test.php` fatal `TypeError` at line 133 | Test called outdated 6-argument `InventoryService::applyStockMovement(...)` instead of associative `array $params` (`InventoryService.php:657`) | Updated lines 133–160 of `phase08_alerts_test.php` to pass `$params` array |
| **Stage 4E** | `phase09_analytics_test.php` failed purchase confirmation | Test payload omitted required `invoice_reference` (`PurchaseService.php:393-395` returned `422`) | Added `'invoice_reference' => 'AN-INV-' . $suffix` in `phase09_analytics_test.php` |
| **Stage 4E** | `AnalyticsService.php:43` threw PHP 8.3 `DateMalformedStringException` | Relative string `'first day of January -2 years'` is rejected in PHP 8.3.37 | Changed to `(new DateTimeImmutable('first day of January this year'))->modify('-2 years')->format('Y-m-d')` + added regression assertion |
| **Stage 5** | `phase11_security_and_regression_test.php:40` failed `ATTR_EMULATE_PREPARES` | `pdo_mysql` returns integer `0` (not boolean `false`) from `getAttribute(PDO::ATTR_EMULATE_PREPARES)`, failing strict `=== false` | Updated assertion to `$emulatePrepares === false \|\| $emulatePrepares === 0` (rejecting `1`/`true`/`null`), leaving `config/database.php` (`false`) untouched |

---

## 17. Windows Installation & Execution Guide

1. **Prerequisites:** Windows 10/11, XAMPP (Apache + PHP 8.3+ with `pdo_mysql`, `mbstring`, `json`, `openssl`), MySQL Community Server `8.0.x` (`MySQL80` service running on `127.0.0.1:3306`).
2. **Import Schema & Optional Demo Data:**
   ```powershell
   & 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root -p -e "SOURCE C:/Users/dell/Downloads/StockWise/database/schema.sql; SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/002_phase08_alert_thresholds.sql; SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/003_phase09_analytics_views.sql; SOURCE C:/Users/dell/Downloads/StockWise/database/migrations/004_phase10_performance_indexes.sql;"
   ```
   *(Optional demo data: `SOURCE C:/Users/dell/Downloads/StockWise/database/seed_demo.sql;`)*
3. **Create Least-Privilege DB User & Configure `.env`:**
   - Copy `.env.example` to `.env` and set `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_NAME=stockwise_db`, `DB_USER=stockwise_user`, and your strong `DB_PASS`.
4. **Configure Apache Alias:** Map `/StockWise` in XAMPP `httpd.conf` / `httpd-vhosts.conf` to `C:/Users/dell/Downloads/StockWise` with `AllowOverride All`, then restart Apache.
5. **Open Application & Run Verification:**
   - Browser: `http://localhost/StockWise/`
   - Master CLI Suite:
     ```powershell
     powershell -ExecutionPolicy Bypass -File tests\run_all_tests.ps1
     ```

---

## 18. College Project Demonstration Sequence

1. **Landing & Multi-Tenant Registration (`public/index.php` -> `register.php`):** Show clean custom CSS UI and explain that registration creates a new Organization + Admin (`staff` can only be added by an Admin).
2. **Apex Admin Login (`admin.apex@stockwise.local`):** Show Admin KPIs, charts, and topbar notification bell.
3. **Inventory & Purchases (`admin/products.php` -> `admin/purchases.php`):** Create/confirm a purchase at a different unit cost and show **WAC recalculation** + immutable `stock_transactions` entry.
4. **POS Billing & Printable Invoice (`admin/sales.php`):** Create a multi-product bill, print `shared/invoice_print.php`, and show `unit_cost_snapshot` + `gross_profit`. Also demo an over-stock bill failing cleanly (rollback).
5. **Sales Return (`admin/sales.php`):** Process a return (`RET-...`) and show stock restoration.
6. **Physical Assets & Maintenance (`admin/assets.php` -> `admin/maintenance.php`):** Assign an asset to `staff.apex@stockwise.local`, try double-assigning (blocked by `active_asset_guard`), then switch to **Apex Staff**.
7. **Staff Portal & RBAC (`staff/dashboard.php`, `staff/pos_sales.php`, `staff/my_assets.php`):** Show Staff cannot see purchase costs, gross profit, financial reports (`admin/reports.php` blocked), or settings; submit an issue on the assigned asset in `staff/my_assets.php`.
8. **Smart Alerts, Analytics CSV & Audit Logs (back as Admin):** Resolve the Staff issue, run Alerts Scan (dedup), export CSV from `admin/reports.php`, and inspect redacted JSON snapshots in `admin/logs.php`.

---

## 19. Important DBMS & Project Viva Questions with Simple Answers

1. **Why did you separate `products` and `assets` into two tables?**
   > `products` are bulk quantities bought and sold (`current_stock` increases/decreases), whereas `assets` are individual company items (`laptop`, `printer`) with serial numbers, custodians (`asset_assignments`), warranties, and maintenance histories.
2. **How does MySQL guarantee an asset cannot be assigned to two employees at the same time?**
   > Using a `STORED` generated column `active_asset_guard = IF(returned_at IS NULL, asset_id, NULL)` with a `UNIQUE KEY uq_one_active_assignment`. Once returned (`returned_at` set), the column becomes `NULL`, so historical rows never collide.
3. **Why did `fk_assignments_asset` require `ON UPDATE RESTRICT` in MySQL 8.0?**
   > MySQL 8.0 forbids `ON UPDATE CASCADE` on a foreign key column (`asset_id`) used by a `STORED` generated column (`ERROR 3104`). Because `assets.id` is an immutable `AUTO_INCREMENT` surrogate PK, `ON UPDATE RESTRICT` is completely safe.
4. **Why do you NOT use database triggers to add/subtract `products.current_stock`?**
   > Stock updates happen inside PHP `InventoryService::applyStockMovement()` using a `PDO` transaction + `SELECT ... FOR UPDATE`. Adding stock-updating triggers on `purchase_items`/`sale_items` would double-count inventory. Instead, we use triggers strictly to block `DELETE` on `stock_transactions` and `activity_logs`.
5. **What is `unit_cost_snapshot` and why is it stored in `sale_items`?**
   > It saves the product's cost at the exact moment of sale so future purchases changing `weighted_avg_cost` never rewrite historical `gross_profit`.
6. **How do you prevent race conditions and negative stock during simultaneous billing?**
   > Inside `beginTransaction()`, `SELECT ... FOR UPDATE` locks the product row until `commit()` or `rollBack()`, and MySQL also enforces `CHECK (current_stock >= 0)`.
7. **How is multi-tenancy isolated so Org A never sees Org B's data?**
   > Every tenant table includes `organization_id`, and all PHP services filter every query by `$_SESSION['organization_id']` (re-verified in DB by `requireAuth()`), ignoring any organization ID from browser payloads.
8. **How did you solve the Apache Windows ZTS `"Unable to verify session"` bug?**
   > Replaced process-global `putenv()`/`getenv()` `.env` reads with a request-local PHP array (`stockwise_config_store()`), removed the unsafe `'root'` DB fallback, and separated transient DB errors (`503`) from invalid sessions (`401`).
9. **What is CSV Formula Injection and how does StockWise prevent it?**
   > Malicious values starting with `=`, `+`, `-`, `@`, or `\t` can run commands when opened in Excel. `AnalyticsService::sanitizeCsvCell()` prepends `'` to neutralize them.
10. **What happens if a Staff account is deactivated while logged in?**
    > On their very next page load or API call, `requireAuth()` re-queries `users.status` and `organizations.status`, destroys the session, and blocks access immediately.

---

## 20. Limitations & Future Enhancements

### Current Limitations
- Single-branch/single-warehouse stock balance per product (no inter-branch stock transfers).
- Notifications appear inside the StockWise UI bell and alerts page (no external SMTP email, SMS, or WhatsApp push delivery).
- Payments are recorded manually (no live Razorpay/Stripe gateway integration).
- Demo users must still be tested manually for optional edge cases like Staff personal theme persistence (`shared/profile.php`), which was not separately tested in Stage 4E browser verification.

### Future Enhancements
1. **Multi-Warehouse / Multi-Branch Support:** Add a `warehouses` table and branch-level stock transfers.
2. **Email / Webhook Alert Delivery:** Background cron job sending critical low-stock, expiry, and overdue-maintenance digests via SMTP.
3. **Barcode / QR Scanner Integration:** Camera or USB HID barcode lookup in `pos_sales.php` and `assets.php`.
4. **PDF Invoice Generation & GST/Tax Slabs:** Dedicated tax-rate breakup per product category.
