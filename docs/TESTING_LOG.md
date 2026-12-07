# TESTING_LOG.md — StockWise Verification & QA Log

> **Rule:** Never fabricate test results. Every entry below records actual commands run, observed output, blockers, and manual checks required by the student.

---

## Phase 12 — Final Documentation & Deliverable Verification (2026-12-05)

| Check | Scope / Target | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Final Docs Inventory | `README.md`, `MASTER_PROJECT_EXPLANATION.md`, `FINAL_ACADEMIC_PROJECT_REPORT.md`, `VIVA_PREPARATION_AND_DEMO_SCRIPT.md`, Phase 12 MD + HTML | All final documentation files created, consistent with actual schema (`24` tables, `8` views) and exact file counts | **PASS** |
| Viva Q&A Count Check | `docs/VIVA_PREPARATION_AND_DEMO_SCRIPT.md` | Contains `80` Q&A (>= 75 required) + 5-min Demo Script | **PASS** |
| Runtime XAMPP Execution | `tests\run_all_tests.ps1` | Pending student local XAMPP PHP 8.x + `.env` setup (never fabricated) | **PENDING STUDENT RUN** |

---

## Phase 11 — Complete Security Audit, Engine Check & Deployment Prep (2026-12-05)

### 1. Actual Audit & Verification Results Executed
| Check | Command / Action | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Auth/RBAC/CSRF full-repo matrix | PowerShell scan across all files in `admin/`, `staff/`, `shared/`, `api/` | All 13 `admin/*` & 6 `staff/*` pages enforce `requireRole`; all 14 `api/*` endpoints enforce `requireAuth`/`requireRole` + `verifyCsrfToken` on POST | **PASS** |
| Partial include direct access | Audit of `shared/*_view.php` | Found missing direct-access guard (`BUG-05`); fixed with `403 Forbidden` guard on all 4 view partials | **FIXED & PASS** |
| Unsafe SQL / eval / exec scan | `Select-String` across `services/`, `api/`, `includes/` | Zero `eval`, `exec`, `shell_exec`, `mysqli_`, or interpolated SQL variables; only 1 static `SHOW COLUMNS` check in `AlertService` | **PASS** |
| Config & Apache protection | Inspected `.gitignore`, `config/app.php`, and root `.htaccess` | Added `ini_set('display_errors', '0')` when `APP_DEBUG=false` and created `.htaccess` blocking `.env`, `.sql`, `config/`, `services/`, `tests/` (`BUG-06`) | **FIXED & PASS** |
| MySQL binary version check | `mysql.exe --version` | `MySQL Community Server - GPL 8.0.46 (Win64 x86_64)` verified installed | **PASS** |
| Runtime PHP & DB execution | `Get-Command php`, `Test-Path C:\xampp\php\php.exe`, `Test-Path .env` | PHP executable and `.env` absent in this workspace; runtime PHP test execution **NOT run** | **BLOCKED (XAMPP/PHP + `.env` needed)** |

### 2. Student Execution Command (Once XAMPP + `.env` Are Configured)
```powershell
powershell -ExecutionPolicy Bypass -File tests\run_all_tests.ps1
```
Run the browser tests listed in `docs/TEST_CASES.md` before declaring production readiness.

---

## Phase 10 — Advanced Features & UI Refinement Audit (2026-12-05)

### 1. Checks Actually Executed
| Check | Command / Action | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Phase 10 file inventory | `Test-Path` across `database/migrations/`, `services/`, `api/`, `shared/`, `admin/`, `staff/`, `assets/js/`, `tests/` | All 11 Phase 10 files present | **PASS** |
| RBAC & CSRF guard audit | `Select-String` on `admin/logs.php`, `admin/settings.php`, `staff/activity.php`, `api/logs.php`, `api/settings.php` | Admin pages & endpoints enforce `requireRole(['admin'])`; Staff activity enforces `requireRole(['staff'])`; POST actions verify CSRF | **PASS** |
| CSS & Accessibility consistency | `Select-String` on `layout_header.php`, `base.css`, `ui.js`, `shared/*.php` | `skip-link`, `form-grid-3`, `prefers-reduced-motion`, DB `save_theme`, and zero undefined `--color-bg-subtle` references verified | **PASS** |
| XAMPP PHP / `.env` runtime | Inherited environment check (`php` & `.env` missing) | Runtime PHP/MySQL CLI execution not run here | **BLOCKED (XAMPP/PHP + `.env` needed)** |

### 2. Pending Runtime & Browser Tests (Student Action Required in XAMPP)
Once XAMPP Apache + PHP 8.x are running, `.env` is configured, and migrations through `004_phase10_performance_indexes.sql` are applied:

1. **PHP Syntax & Automated Phase 10 Suite:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
   C:\xampp\php\php.exe tests\phase10_refinement_test.php
   ```
   Verify all assertions pass: secret redaction (`[REDACTED]`), Staff self-only log isolation without JSON snapshots, cross-org log isolation, `422`/`409` org settings validation, and persistent user theme updates.

2. **End-to-End Browser Regression Walkthrough:**
   - **Theme & A11y:** Toggle Light/Dark theme in the topbar, refresh and re-login to confirm DB persistence; press `Tab` on page load to confirm `Skip to main content` appears; test mobile width (`375px`) for sidebar drawer, `.form-grid-3`, and table horizontal scroll.
   - **Logs & Settings:** Update business name/currency in `/admin/settings.php`, inspect `organization_settings_updated` JSON snapshot in `/admin/logs.php`, and verify Staff `/staff/activity.php` shows only Staff's own actions and returns `403` on `/admin/logs.php` and `/admin/settings.php`.

---

## Phase 09 — Business Analytics & Reports Audit (2026-12-05)

### 1. Checks Actually Executed
| Check | Command / Action | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Phase 09 file inventory | `Test-Path` across `database/migrations/`, `services/`, `api/`, `admin/`, `assets/js/`, `tests/` | All 6 Phase 09 files present | **PASS** |
| RBAC & Zero-Chart.js audit | `Select-String` on `admin/reports.php`, `api/analytics.php`, `assets/js/analytics.js` | Both PHP files enforce `requireRole(['admin'])`; zero `Chart.js` or external library references found | **PASS** |
| Sidebar & Dashboard links | `Select-String` on `includes/layout_sidebar.php`, `admin/dashboard.php` | `Analytics & Reports` link and `Active` tile verified | **PASS** |
| XAMPP PHP / `.env` runtime | Inherited environment check (`php` & `.env` missing) | Runtime PHP/MySQL CLI execution not run here | **BLOCKED (XAMPP/PHP + `.env` needed)** |

### 2. Pending Runtime & Browser Tests (Student Action Required in XAMPP)
Once XAMPP Apache + PHP 8.x are running, `.env` is configured, and `database/schema.sql` + `database/migrations/003_phase09_analytics_views.sql` are applied:

1. **PHP Syntax & Automated Phase 09 Suite:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
   C:\xampp\php\php.exe tests\phase09_analytics_test.php
   ```
   Verify all assertions pass: empty dataset div-by-zero safety, `422` invalid dates/granularity, exact financial ground truth (`Revenue = 720`, `COGS = 400`, `Gross Profit = 320`, `Margin = 44.44%`, `Inventory Cost = 600`, `Purchase Spend = 1000`, `Asset Utilization = 50%`, `Maintenance = 2500`), daily/monthly/yearly buckets, `=`, `+`, `-`, `@`, `\t` CSV formula injection neutralization, and cross-org isolation.

2. **Browser Charts & CSV Export Tests:**
   - **Admin (`/admin/reports.php`):** Test date presets (`30d`, `90d`, `1 Yr`), `Daily`/`Monthly`/`Yearly` dropdown, hover tooltips over Canvas bars and SVG asset donut, and download CSVs in Excel/LibreOffice Calc to confirm `=SUM(...)` product names open safely as literal text (`'=SUM(...)`).
   - **Staff:** Confirm `Analytics & Reports` does NOT appear in Staff sidebar and navigating directly to `/admin/reports.php` or `/api/analytics.php` returns `403`.

---

## Phase 08 — Smart Business Features & Notifications Audit (2026-12-05)

### 1. Checks Actually Executed
| Check | Command / Action | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Phase 08 file inventory | `Test-Path` across `database/migrations/`, `services/`, `api/`, `shared/`, `admin/`, `staff/`, `assets/js/`, `tests/` | All 8 Phase 08 files present | **PASS** |
| RBAC & CSRF guard audit | `Select-String` on `admin/alerts.php`, `staff/alerts.php`, `api/alerts.php` | `admin/alerts.php` enforces `requireRole(['admin'])`; `staff/alerts.php` enforces `requireRole(['staff'])`; `api/alerts.php` enforces `requireAuth(true)`, `verifyCsrfToken()`, and `requireRole(['admin'], true)` on settings | **PASS** |
| Sidebar & topbar integration | `Select-String` on `includes/layout_sidebar.php`, `includes/layout_header.php`, `admin/dashboard.php`, `staff/dashboard.php` | Links, `#notifCenterAnchor`, and Active badges verified present | **PASS** |
| XAMPP PHP / `.env` runtime | `Get-Command php`, `Test-Path C:\xampp\php\php.exe`, `Test-Path .env` | PHP & `.env` missing in workspace environment; runtime tests not run | **BLOCKED (XAMPP/PHP + `.env` needed)** |

### 2. Pending Runtime & Browser Tests (Student Action Required in XAMPP)
Once XAMPP Apache + PHP 8.x are running, `.env` is configured, and `database/schema.sql` + `database/migrations/002_phase08_alert_thresholds.sql` are applied:

1. **PHP Syntax & Automated Phase 08 Suite:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
   C:\xampp\php\php.exe tests\phase08_alerts_test.php
   ```
   Verify all assertions pass: `0` vs `<= min` vs `> min`, batch expiry boundaries (`-2d`, `+10d`, `+90d`), dead-stock age/idle exclusion for new products, overstock multiplier boundary (`40` vs `41`), sales-velocity restock math + zero-sales fallback, warranty & maintenance alerts, 3x repeated sync deduplication (`created === 0` on passes 2 & 3), Staff RBAC omission of confidential metrics, and cross-org isolation (`404`).

2. **Browser Notification Center & Threshold Tests:**
   - **Admin (`/admin/alerts.php`):** Click `Scan Alerts Now` repeatedly -> verify notification count stays deduplicated; edit `dead_stock_days` / `overstock_multiplier` / `restock_lookback_days` in **Alert Thresholds** and verify tabs recalculate immediately; mark notifications read/unread and confirm topbar bell badge updates across pages.
   - **Staff (`/staff/alerts.php`):** Verify only Stock & Expiry operational notifications appear (no Dead Stock, Restock Spend, Warranty, or Threshold Settings tabs) and `/admin/alerts.php` returns `403`.

---

## Phase 07 — Asset Management, Maintenance & Warranty Audit (2026-12-05)

### 1. Checks Actually Executed
| Check | Command / Action | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Phase 07 file inventory | `Test-Path` across `services/`, `api/`, `admin/`, `staff/`, `assets/js/`, `tests/` | All 9 Phase 07 implementation & test files present | **PASS** |
| RBAC & CSRF guard audit | `Select-String` on `admin/assets.php`, `admin/maintenance.php`, `staff/my_assets.php`, `api/assets.php`, `api/maintenance.php` | `admin/assets.php` & `admin/maintenance.php` enforce `requireRole(['admin'])`; `staff/my_assets.php` enforces `requireRole(['staff'])`; APIs enforce `requireAuth(true)`, `verifyCsrfToken()`, and `requireRole(['admin'], true)` on lifecycle/maintenance actions | **PASS** |
| Icon registry check | `Select-String` on `includes/icons.php` | `monitor`, `wrench`, `alert`, `box`, `cart`, `users`, `user`, `dashboard` verified present | **PASS** |
| XAMPP PHP / `.env` runtime | Inherited environment check (`php` & `.env` missing in workspace environment) | Runtime PHP/MySQL CLI execution not run here | **BLOCKED (XAMPP/PHP + `.env` needed)** |

### 2. Pending Runtime & Browser Tests (Student Action Required in XAMPP)
Once XAMPP Apache + PHP 8.x are running, `.env` is configured, and `database/schema.sql` is imported:

1. **PHP Syntax & Automated Phase 07 Suite:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
   C:\xampp\php\php.exe tests\phase07_asset_test.php
   ```
   Verify all assertions pass: duplicate `asset_code` rejection (`409`), duplicate active assignment block (`409`), atomic transfer chain, Staff issue reporting blocked on unassigned assets (`403`) and allowed on assigned assets, return -> repair maintenance (`in_progress` -> `completed` -> `available`), retirement blocked while assigned (`400`) & preserving history when retired, and cross-organization isolation (`404`).

2. **Browser Lifecycle & RBAC Tests:**
   - **Admin (`/admin/assets.php`, `/admin/maintenance.php`):** Register a laptop asset, assign it to a Staff member, transfer it to another Staff member, verify Assignment History shows both records, verify duplicate assignment/retire-while-assigned errors, schedule & complete a repair expense, and verify Dashboard KPIs (`Total Assets`, `Assigned Assets`, `Under Maintenance`, `Open Issues`).
   - **Staff (`/staff/my_assets.php`):** View only currently assigned assets, report an issue on that asset, and verify direct access to `/admin/assets.php` or `/admin/maintenance.php` returns `403 Forbidden`.

---

## Phase 06 — Sales & Billing Audit (2026-12-05)

### 1. Checks Actually Executed
| Check | Command / Action | Observed Result | Status |
| :--- | :--- | :--- | :---: |
| Phase 06 file inventory | `Get-ChildItem` across `services/`, `api/`, `shared/`, `admin/`, `staff/`, `assets/js/`, `tests/` | All 8 Phase 06 files created and non-empty | **PASS** |
| RBAC & CSRF guard audit | `Select-String` on `admin/sales.php`, `staff/pos_sales.php`, `shared/invoice_print.php`, `api/sales.php` | `admin/sales.php` enforces `requireRole(['admin'])`; `staff/pos_sales.php` enforces `requireRole(['staff'])`; `invoice_print.php` & `api/sales.php` enforce auth + CSRF + `requireRole(['admin'])` on returns | **PASS** |
| XAMPP PHP / `.env` runtime | Inherited environment check (`php` & `.env` missing in workspace environment) | Runtime PHP/MySQL CLI execution not run here | **BLOCKED (XAMPP/PHP + `.env` needed)** |

### 2. Pending Runtime & Browser Tests (Student Action Required in XAMPP)
Once XAMPP Apache + PHP 8.x are running, `.env` is configured, and `database/schema.sql` is imported:

1. **PHP Syntax & Automated Phase 06 Suite:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
   C:\xampp\php\php.exe tests\phase06_sale_test.php
   ```
   Verify all assertions pass: multi-product sale calculation & stock deduction, `409` duplicate submission block, insufficient stock rollback, historical `unit_cost_snapshot` preservation after WAC increase, excessive return rejection (`422`) & valid restocked return, Staff cost/profit omission, and cross-user / cross-org isolation.

2. **Browser POS & Print Tests:**
   - **Staff (`/staff/pos_sales.php`):** Add customer + record walk-in & customer multi-item sales -> Verify stock drops in `/staff/inventory.php`, invoice prints cleanly via `/shared/invoice_print.php?id=...` (`Ctrl + P`), and NO gross profit / unit cost / Return button appears. Verify Staff cannot open `/admin/sales.php` (`403`) or print another user's/org's invoice (`404`).
   - **Admin (`/admin/sales.php`):** View all org sales & `Gross Profit`, process a partial sales return with restock checked, and verify stock increases + status updates to `partially_returned`.

---

## Previous Phase Logs (Archived Summary)
- Phases 00–05 audited cleanly; CLI suites `test_db_connection.php`, `phase02_auth_test.php`, `phase03_dashboard_test.php`, `phase04_inventory_test.php`, and `phase05_purchase_test.php` await local XAMPP + `.env`.
