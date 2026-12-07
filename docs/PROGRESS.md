# PROGRESS.md — StockWise Development Tracker

**Last Updated:** 2026-12-05  
**Current Phase:** Phase 12 (Completed — Project Complete)  
**Overall Progress:** 13 / 13 Phases Completed

---

## Phase Checklist

- [x] **Phase 00:** Project Planning and Architecture
- [x] **Phase 01:** Database Designing and Setup
- [x] **Phase 02:** Authentication and Authorization
- [x] **Phase 03:** Professional UI and Role-Based Dashboards
- [x] **Phase 04:** Inventory Management
- [x] **Phase 05:** Supplier and Purchase Management
- [x] **Phase 06:** Sales and Billing
  - [x] Customer management + optional walk-in customers (`SaleService`)
  - [x] Multi-product POS interface (`shared/sales_view.php`, `assets/js/sales.js`) with live preview & server-side calculation
  - [x] Sequential unique invoice numbering (`INV-YYYYMM-XXXX`), duplicate submission guard (`submit_token`), and atomic stock deduction (`InventoryService`)
  - [x] Historical `unit_cost_snapshot` & Gross Profit calculation (Admin-only)
  - [x] Printable HTML/CSS customer invoice (`shared/invoice_print.php`)
  - [x] Validated Sales Returns (`processReturn`, `RET-YYYYMM-XXXX`, restock option & over-return protection)
  - [x] Daily & monthly sales summaries and strict Admin vs Staff RBAC
  - [x] Automated Phase 06 test script (`tests/phase06_sale_test.php`) & Phase 06 docs/printable HTML
  - [ ] *Manual Student Step:* Run `tests/phase06_sale_test.php` and browser POS/print tests in XAMPP once `.env` & `schema.sql` are active
- [x] **Phase 07:** Asset Management, Maintenance and Warranty
  - [x] Asset categories & asset registry (`AssetService`: `asset_code`, `serial_number`, purchase date/value, condition, location, warranty expiry, status lifecycle)
  - [x] Transactional asset assignment, return, transfer (`transfer_from_assignment_id`), and retirement/disposal preserving historical records
  - [x] Single-active-assignment enforcement (`SELECT ... FOR UPDATE` + MySQL `active_asset_guard` unique constraint) & valid lifecycle transition guards
  - [x] Maintenance scheduling, vendor repair expenses, `next_service_date`, and automatic `under_maintenance` -> `available` transitions (`MaintenanceService`)
  - [x] Staff-reported asset issues (`api/maintenance.php`, `staff/my_assets.php`) & Admin resolution workflow (`admin/maintenance.php`)
  - [x] Admin Asset Registry (`admin/assets.php`), Maintenance & Issues console (`admin/maintenance.php`), Staff Assigned Assets (`staff/my_assets.php`), and `assets/js/assets.js`
  - [x] Automated Phase 07 test script (`tests/phase07_asset_test.php`) & Phase 07 docs/printable HTML
  - [ ] *Manual Student Step:* Run `tests/phase07_asset_test.php` and browser lifecycle/RBAC tests in XAMPP once `.env` & `schema.sql` are active
- [x] **Phase 08:** Smart Features and Notifications
  - [x] Rule-based stock & batch checks (`AlertService`: out-of-stock, low-stock, expired & expiring batches)
  - [x] Configurable dead-stock detection (`dead_stock_days`, age/idle guard) & overstock detection (`overstock_multiplier`)
  - [x] Deterministic restock recommendations from actual historical sales (`ADS`, lead time, safety stock, pending incoming stock, and zero-sales fallback)
  - [x] Asset warranty expiry alerts & upcoming/overdue maintenance schedule alerts
  - [x] Deduplicated Centralized Notification Center (`shared/alerts_view.php`, `admin/alerts.php`, `staff/alerts.php`, `api/alerts.php`, `assets/js/alerts.js`) & live topbar bell (`assets/js/ui.js`)
  - [x] Configurable thresholds (`organization_settings` + `database/migrations/002_phase08_alert_thresholds.sql`)
  - [x] Automated Phase 08 test script (`tests/phase08_alerts_test.php`) & Phase 08 docs/printable HTML
  - [ ] *Manual Student Step:* Apply migration `002_phase08_alert_thresholds.sql`, run `tests/phase08_alerts_test.php`, and verify alerts/bell in XAMPP
- [x] **Phase 09:** Business Analytics and Reports
  - [x] Read-only SQL analytics views (`database/migrations/003_phase09_analytics_views.sql`: daily sales, category valuation, supplier summary, asset status distribution)
  - [x] `AnalyticsService`: Daily/monthly/yearly revenue & gross profit trends, purchase & supplier summaries, WAC vs retail inventory valuation, best/slow/dead stock, stock-in/out trends, asset utilization, maintenance expenses, strict date validation, and division-by-zero guards
  - [x] Admin-only `api/analytics.php`, `admin/reports.php`, and Vanilla HTML5 `<canvas>` + inline `<svg>` interactive charts (`assets/js/analytics.js`, zero external libraries)
  - [x] Validated CSV report exports with spreadsheet formula injection sanitization (`=`, `+`, `-`, `@`, `\t`)
  - [x] Automated Phase 09 test script (`tests/phase09_analytics_test.php`) & Phase 09 docs/printable HTML
  - [ ] *Manual Student Step:* Apply migration `003_phase09_analytics_views.sql`, run `tests/phase09_analytics_test.php`, and test charts & CSV downloads in XAMPP
- [x] **Phase 10:** Advanced Features and UI Refinement
  - [x] Centralized immutable Activity Audit Logs (`AuditLogService::listLogs`, Admin org-wide viewer `admin/logs.php`, Staff self-only `staff/activity.php`, JSON diff modal, secret redaction)
  - [x] Organization Profile & Currency/Theme Settings (`SettingsService`, `api/settings.php`, `admin/settings.php`)
  - [x] Persistent Light/Dark/System theme toggle saving to `users.theme_preference` (`assets/js/ui.js`)
  - [x] Accessibility, layout & deduplication polish (`skip-link`, `prefers-reduced-motion`, `.form-grid-3`, universal `#topbarSearchInput`, `--color-surface-alt` fix, clean sidebar section guard)
  - [x] Composite DB performance indexes (`database/migrations/004_phase10_performance_indexes.sql`)
  - [x] Automated Phase 10 test script (`tests/phase10_refinement_test.php`) & Phase 10 docs/printable HTML
  - [ ] *Manual Student Step:* Apply migration `004_phase10_performance_indexes.sql`, run `tests/phase10_refinement_test.php`, and verify logs/settings/theme persistence in XAMPP
- [x] **Phase 11:** Testing, Security Audit and Deployment Preparation
  - [x] Codebase security audit across all `admin/`, `staff/`, `shared/`, `api/`, `services/`, and `assets/js/` files
  - [x] Fixed discovered gaps: added direct-access `403` guards to `shared/*_view.php`, explicit `display_errors` suppression in `config/app.php`, and hardened root `.htaccess`
  - [x] Verified actual MySQL binary (`MySQL Community Server 8.0.46 Win64`) and created `tests/phase11_security_and_regression_test.php` + `tests/run_all_tests.ps1`
  - [x] Created `docs/TEST_CASES.md`, `docs/BUG_REPORT_AND_RESOLUTION_LOG.md`, and `docs/DEPLOYMENT_AND_SETUP_GUIDE.md`
  - [x] Generated Phase 11 docs & printable HTML
  - [ ] *Manual Student Step:* Configure `.env` + XAMPP PHP 8.x and execute `tests\run_all_tests.ps1` for live runtime & browser verification
- [x] **Phase 12:** Final Documentation and Viva Preparation
  - [x] Final `README.md` with exact directory map, setup commands, and documentation index
  - [x] From-scratch `docs/MASTER_PROJECT_EXPLANATION.md` (folder-by-folder, file-by-file, request-by-request, study sequence, code excerpts)
  - [x] Complete `docs/FINAL_ACADEMIC_PROJECT_REPORT.md` (Items 2–33: Abstract, SRS, DFDs, ER, 24-table Data Dictionary, Normalization, User Manual, Limitations, Resume)
  - [x] `docs/VIVA_PREPARATION_AND_DEMO_SCRIPT.md` (5-minute Demo Script + 80 Viva Q&A)
  - [x] Phase 12 documentation & printable PDF-ready HTML handbook
  - [ ] *Final Student Action:* Run `tests\run_all_tests.ps1` in XAMPP and capture live screenshots per `FINAL_ACADEMIC_PROJECT_REPORT.md` Section 21
