# CHANGELOG.md — StockWise

All notable project milestones and changes per phase are documented here.

---

## [Phase 12] — 2026-12-05 — Final Documentation and Viva Preparation
### Added
- Created `docs/MASTER_PROJECT_EXPLANATION.md`: Complete from-scratch architectural & file-by-file self-study guide.
- Created `docs/FINAL_ACADEMIC_PROJECT_REPORT.md`: Complete academic documentation (Abstract, SRS, Use Case, Level 0/1 DFDs, ER, 24-table Data Dictionary, 1NF–3NF, User Manual, Limitations, Presentation Outline, Resume Summary).
- Created `docs/VIVA_PREPARATION_AND_DEMO_SCRIPT.md`: 5-minute presentation script + 80 technical & DBMS viva questions with answers.
- Created `docs/phases/PHASE_12_FINAL_DOCUMENTATION_AND_VIVA_PREPARATION.md` and `docs/printable/PHASE_12_FINAL_DOCUMENTATION_AND_VIVA_PREPARATION.html`.

### Changed
- Updated root `README.md` and final project tracking records (`PROJECT_CONTEXT.md`, `PROGRESS.md`, `TESTING_LOG.md`, `HANDOFF.md`) to Phase 12 completion.

---

## [Phase 11] — 2026-12-05 — Testing, Security Audit, and Deployment Preparation
### Added
- Created `.htaccess`: Disables directory listings, blocks direct HTTP access to `.env`, `.sql`, `.md`, `config/`, `includes/`, `services/`, `database/`, `tests/`, and `docs/phases/`, and adds security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`).
- Created `tests/phase11_security_and_regression_test.php` and `tests/run_all_tests.ps1`.
- Created `docs/TEST_CASES.md`, `docs/BUG_REPORT_AND_RESOLUTION_LOG.md`, `docs/DEPLOYMENT_AND_SETUP_GUIDE.md`, `docs/phases/PHASE_11_TESTING_SECURITY_AND_DEPLOYMENT.md`, and `docs/printable/PHASE_11_TESTING_SECURITY_AND_DEPLOYMENT.html`.

### Changed / Fixed
- Hardened `config/app.php` to explicitly disable `display_errors` when `APP_DEBUG` is `false`.
- Added direct-access `403 Forbidden` guards to `shared/inventory_view.php`, `shared/sales_view.php`, `shared/alerts_view.php`, and `shared/logs_view.php`.

---

## [Phase 10] — 2026-12-05 — Advanced Features and UI Refinement
### Added
- Created `database/migrations/004_phase10_performance_indexes.sql`: Composite indexes on `sales`, `purchases`, and `stock_transactions`.
- Created `services/SettingsService.php`, `api/settings.php`, `api/logs.php`, `shared/logs_view.php`, `admin/logs.php`, `staff/activity.php`, `admin/settings.php`, and `assets/js/logs_settings.js`.
- Created `tests/phase10_refinement_test.php`, `docs/phases/PHASE_10_ADVANCED_FEATURES_AND_UI_REFINEMENT.md`, and `docs/printable/PHASE_10_ADVANCED_FEATURES_AND_UI_REFINEMENT.html`.

### Changed
- Extended `services/AuditLogService.php` with `listLogs()` and `getFilterOptions()` enforcing strict Admin org-wide vs Staff self-only history.
- Refined `includes/layout_header.php`, `includes/layout_sidebar.php`, `assets/js/ui.js`, `assets/js/dashboard.js`, `assets/css/base.css`, `shared/alerts_view.php`, and `admin/dashboard.php`: DB-persisted theme toggling, OS `system` preference detection, universal topbar search filter, `.form-grid-3`, `skip-link`, `prefers-reduced-motion`, and active Logs & Settings navigation.

---

## [Phase 09] — 2026-12-05 — Business Analytics and Reports
### Added
- Created `database/migrations/003_phase09_analytics_views.sql`: Added `vw_daily_sales_summary`, `vw_category_inventory_valuation`, `vw_supplier_purchase_summary`, and `vw_asset_status_distribution`.
- Created `services/AnalyticsService.php`: Strict date-range & granularity validation, division-by-zero guards, clear separation of Sales Revenue, Gross Profit (COGS), Inventory Valuation (WAC), Purchase Spend, Dead-Stock Capital, and Maintenance Expenses, plus spreadsheet-formula-safe CSV export (`sanitizeCsvCell`).
- Created Admin-only `api/analytics.php`, `admin/reports.php`, and Vanilla HTML5 `<canvas>` + `<svg>` chart controller `assets/js/analytics.js` (zero external libraries).
- Created `tests/phase09_analytics_test.php`, `docs/phases/PHASE_09_BUSINESS_ANALYTICS_AND_REPORTS.md`, and `docs/printable/PHASE_09_BUSINESS_ANALYTICS_AND_REPORTS.html`.

### Changed
- Activated `Analytics & Reports` links and `Active` tile in `includes/layout_sidebar.php` and `admin/dashboard.php`.

---

## [Phase 08] — 2026-12-05 — Smart Business Features and Notifications
### Added
- Created `database/migrations/002_phase08_alert_thresholds.sql`: Adds `warranty_alert_days`, `maintenance_alert_days`, and `restock_lookback_days` to `organization_settings`.
- Created `services/AlertService.php`: Deterministic rule engine for out-of-stock, low-stock, expired/expiring batches, configurable dead-stock, overstock, historical sales-velocity restock recommendations (with zero-sales threshold fallback), asset warranty expiry, upcoming/overdue maintenance, `alert_key` deduplicated `syncNotifications()`, read/unread controls, and configurable threshold updates.
- Created `api/alerts.php`, `shared/alerts_view.php`, `admin/alerts.php`, `staff/alerts.php`, and `assets/js/alerts.js`.
- Created `tests/phase08_alerts_test.php`, `docs/phases/PHASE_08_SMART_BUSINESS_FEATURES_AND_NOTIFICATIONS.md`, and `docs/printable/PHASE_08_SMART_BUSINESS_FEATURES_AND_NOTIFICATIONS.html`.

### Changed
- Upgraded `includes/layout_header.php` and `assets/js/ui.js` so the topbar notification bell loads live deduplicated alerts across all authenticated pages.
- Integrated `AlertService::syncNotifications()` into `services/DashboardService.php` and activated `Smart Alerts` / `Alerts & Notices` links in `includes/layout_sidebar.php`, `admin/dashboard.php`, `staff/dashboard.php`, and `assets/js/dashboard.js`.

---

## [Phase 07] — 2026-12-05 — Asset Management, Maintenance, and Warranty
### Added
- Created `services/AssetService.php`: Asset categories, asset registration with org-unique `asset_code` (`AST-YYYY-XXXX` generator), warranty tracking filters, paginated registry + KPI summary, transactional `assignAsset()`, `returnAsset()`, `transferAsset()`, `retireAsset()`, `changeAssetStatus()`, and Staff `listMyAssignedAssets()`.
- Created `services/MaintenanceService.php`: Maintenance record CRUD (`scheduled`, `in_progress`, `completed`, `cancelled`), repair cost & `next_service_date` tracking, automatic asset `under_maintenance` / `available` sync, Staff-assigned issue reporting, and Admin issue resolution.
- Created `api/assets.php` and `api/maintenance.php` with `requireAuth(true)`, `verifyCsrfToken()`, strict Admin-only enforcement for lifecycle/maintenance actions, and Staff-only self-assigned asset/issue access.
- Created `admin/assets.php`, `admin/maintenance.php`, `staff/my_assets.php`, and `assets/js/assets.js`.
- Created `tests/phase07_asset_test.php`, `docs/phases/PHASE_07_ASSET_MANAGEMENT_MAINTENANCE_AND_WARRANTY.md`, and `docs/printable/PHASE_07_ASSET_MANAGEMENT_MAINTENANCE_AND_WARRANTY.html`.

### Changed
- Activated `Assets` & `Maintenance` (Admin) and `My Assigned Assets` (Staff) links in `includes/layout_sidebar.php`, `admin/dashboard.php`, and `staff/dashboard.php`.

---

## [Phase 06] — 2026-12-05 — Sales and Billing
### Added
- Created `services/SaleService.php`: Customer CRUD + walk-in billing, multi-product POS sales with server-side prices/totals, sequential invoice numbers (`INV-YYYYMM-XXXX`), duplicate submission token guard (`409`), atomic stock deduction via `InventoryService::applyStockMovement('sale_out', ..., $pdo)`, historical `unit_cost_snapshot` + `gross_profit`, Admin-only `processReturn()` (`RET-YYYYMM-XXXX`), and strict RBAC filtering for Staff.
- Created `api/sales.php` with `requireAuth(true)`, `verifyCsrfToken()`, Staff profit/cost filtering, and `requireRole(['admin'], true)` for returns.
- Created reusable `shared/sales_view.php`, `admin/sales.php`, `staff/pos_sales.php`, `shared/invoice_print.php` (printable HTML/CSS bill), and `assets/js/sales.js`.
- Created `tests/phase06_sale_test.php`, `docs/phases/PHASE_06_SALES_AND_BILLING.md`, and `docs/printable/PHASE_06_SALES_AND_BILLING.html`.

### Changed
- Activated `Sales & Billing` / `POS & My Sales` navigation links in `includes/layout_sidebar.php`, `admin/dashboard.php`, and `staff/dashboard.php`.

---

## [Phase 05] — 2026-12-05 — Supplier and Purchase Management
- Added `PurchaseService`, `api/suppliers.php`, `api/purchases.php`, `admin/suppliers.php`, `admin/purchases.php`, `assets/js/purchases.js`, and Admin dashboard purchase KPIs.

## [Phase 04] — 2026-12-05 — Inventory Management
- Added `InventoryService`, `api/products.php`, `api/inventory.php`, `shared/inventory_view.php`, `admin/products.php`, `admin/inventory.php`, `staff/inventory.php`, and `assets/js/inventory.js`.

## [Phase 03], [Phase 02], [Phase 01], [Phase 00]
- Built SaaS UI shell & dashboards, Auth/RBAC, 3NF MySQL 8.0 schema, and planning architecture.
