# Phase 11: Testing, Security Audit, and Deployment Preparation

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Phase Status:** Completed (Static Security Audit, Bug Fixes, Engine Check & Deployment Guides Done; Live XAMPP Runtime Pending)  
**Date:** 2026-12-05

---

## 1. Security Concepts Explained Simply (English + Hinglish)

1. **SQL Injection (SQLi):**
   - *Concept:* When user input like `' OR '1'='1` is pasted directly into an SQL string, it changes the query's logic.
   - *StockWise Defense:* `config/database.php` sets `PDO::ATTR_EMULATE_PREPARES => false` so MySQL compiles the SQL structure separately from user parameters (`:email`, `:sku`).
2. **Cross-Site Scripting (XSS):**
   - *Concept:* If a user saves `<script>alert(1)</script>` as a product name and the browser renders it raw, malicious JavaScript runs.
   - *StockWise Defense:* Every PHP view uses `e($val)` (`htmlspecialchars`), and every JS template uses `UI.escapeHtml()`.
3. **Cross-Site Request Forgery (CSRF):**
   - *Concept:* Another malicious tab tricks a logged-in Admin browser into submitting a hidden POST request.
   - *StockWise Defense:* Every POST form and Fetch API call sends a random session-bound token (`csrfField()` / `X-CSRF-Token`), checked via timing-safe `hash_equals()` in `verifyCsrfToken()`.
4. **Insecure Direct Object Reference (IDOR) & Cross-Tenant Leakage:**
   - *Concept:* Changing `?id=10` to `?id=11` in the URL to inspect another business's invoice or another employee's record.
   - *StockWise Defense:* Every `WHERE` clause filters by `organization_id = $_SESSION['organization_id']` (never trusting client-supplied `organization_id` or `role`).
5. **Session Hijacking & Fixation:**
   - *StockWise Defense:* `session_regenerate_id(true)` creates a fresh cookie on login; `HttpOnly` blocks JS `document.cookie` theft; `SameSite=Lax` + `2-hour` idle timeout protect open tabs.
6. **Spreadsheet Formula Injection (CSV):**
   - *Concept:* Product names starting with `=`, `+`, `-`, `@`, or `\t` can execute macros/formulas when opened in Excel.
   - *StockWise Defense:* `AnalyticsService::sanitizeCsvCell()` prefixes dangerous values with `'`.
7. **Concurrent Inventory & Transaction Rollback:**
   - *StockWise Defense:* `InventoryService` and `SaleService` lock rows with `SELECT ... FOR UPDATE` inside `beginTransaction()` / `commit()` / `rollBack()`. If item 2 in a 2-item cart lacks stock, item 1's deduction automatically rolls back!

---

## 2. Testing Techniques Used in StockWise

- **Unit / Service Boundary Testing:** Checking exact limits (`current_stock = 0`, `min_stock_threshold = 10`, invalid calendar dates `2026-02-30`, division-by-zero on empty datasets).
- **Negative / Abuse Testing:** Trying duplicate SKUs (`409`), duplicate active asset assignments (`409`), over-returns (`422`), Staff accessing Admin pages (`403`), and cross-org IDOR (`404`).
- **Static Security Scanning:** Scanning every file in `admin/`, `staff/`, `shared/`, `api/`, `services/`, and `assets/js/` for missing `requireRole`, missing CSRF checks, `eval`/`exec`, unescaped superglobals, and missing Apache protections.

---

## 3. Real Issues Discovered & Fixed in Phase 11

1. **Direct Access to Partial Views (`BUG-05`):** `shared/inventory_view.php`, `shared/sales_view.php`, `shared/alerts_view.php`, and `shared/logs_view.php` previously lacked standalone guards if opened directly via HTTP. Added `if (!function_exists('currentUserRole')) { http_response_code(403); exit('Direct access forbidden.'); }`.
2. **Error Exposure & Apache Hardening (`BUG-06`):** Added explicit `ini_set('display_errors', APP_DEBUG ? '1' : '0')` in `config/app.php` and created root `.htaccess` disabling directory browsing (`Options -Indexes`) and blocking direct access to `.env`, `.sql`, `.md`, `config/`, `includes/`, `services/`, `database/`, `tests/`, and `docs/phases/`.

---

## 4. Actual Verification Status (Honest Reporting)

- **Verified Directly:**
  - `MySQL Community Server 8.0.46 (Win64 x86_64)` binary verified installed.
  - Static RBAC/CSRF/SQLi/Config audit passed across all `admin/`, `staff/`, `shared/`, `api/`, and `services/` files.
  - Created `tests/phase11_security_and_regression_test.php`, `tests/run_all_tests.ps1`, [TEST_CASES.md](file:///c:/Users/dell/Downloads/StockWise/docs/TEST_CASES.md), [BUG_REPORT_AND_RESOLUTION_LOG.md](file:///c:/Users/dell/Downloads/StockWise/docs/BUG_REPORT_AND_RESOLUTION_LOG.md), and [DEPLOYMENT_AND_SETUP_GUIDE.md](file:///c:/Users/dell/Downloads/StockWise/docs/DEPLOYMENT_AND_SETUP_GUIDE.md).
- **Not Yet Executed (Requires Student XAMPP + `.env`):**
  - `php.exe` and `.env` are absent in this environment, so runtime PHP & browser tests are **not** marked as executed and must be run locally via:
    ```powershell
    powershell -ExecutionPolicy Bypass -File tests\run_all_tests.ps1
    ```
