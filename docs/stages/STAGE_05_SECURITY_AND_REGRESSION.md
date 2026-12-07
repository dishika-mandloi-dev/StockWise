# Stage 5: Security, Regression Testing & Final Debugging

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Stage Status:** **Verified & Completed (77/77 Lint, Phase 11 12/12, 11/11 Master CLI Suites & Browser 403 Checks Passed)**  
*(Note: Security checks confirm implemented controls against tested vectors; no software system can claim absolute security against untested vectors.)*

---

## 1. Security Mechanisms Implemented (Beginner-Friendly Guide)

### A. SQL Injection Protection (`config/database.php`, `services/*.php`)
- **How it works:** Every database query uses **PDO Prepared Statements** (`$pdo->prepare(...)` + `$stmt->execute([':param' => $val])`) with `PDO::ATTR_EMULATE_PREPARES => false` and `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` configured in `config/database.php`.
- **Why it stops SQLi:** MySQL compiles the SQL structure first and treats user input strictly as literal data values, never as executable SQL commands. Even a login email like `' OR '1'='1` or a product name like `Item ' OR 1=1 --` is treated as harmless text.
- **Dynamic Clauses Safety:** Sorting columns (`InventoryService::listProducts` `$sortMap`) and directions (`ASC`/`DESC`) use strict hardcoded whitelists, never raw browser strings.

### B. Cross-Site Scripting (XSS) & CSV Formula Protection (`includes/helpers.php`, `assets/js/ui.js`, `services/AnalyticsService.php`)
- **HTML Escaping (`e()`):** All server-rendered HTML values pass through `e()` (`htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), turning `<script>` into harmless `&lt;script&gt;` text.
- **Client-Side Escaping (`UI.escapeHtml()`):** Dynamic DOM tables and modals in `assets/js/*.js` escape API text fields with `UI.escapeHtml(...)` before inserting HTML.
- **CSV Injection Defense (`AnalyticsService::sanitizeCsvCell()`):** Values starting with `=`, `+`, `-`, `@`, or `\t` (even after spaces) are prefixed with `'` during CSV export so spreadsheets cannot execute formulas.

### C. Cross-Site Request Forgery (CSRF) Protection (`includes/csrf.php`, `api/*.php`)
- **Synchronizer Token Pattern:** `generateCsrfToken()` creates a 64-hex-character random token (`bin2hex(random_bytes(32))`) stored in `$_SESSION['_csrf_token']` and injected into `<meta name="csrf-token">` (`csrfMetaTag()`).
- **Constant-Time Verification:** All 11 state-changing `api/*.php` endpoints call `verifyCsrfToken($body, true)` on `POST`, checking `X-CSRF-Token` or `_csrf_token` using `hash_equals()` and returning HTTP `403` on mismatch/absence. Read-only endpoints (`api/analytics.php`, `api/dashboard.php`, `api/logs.php`) reject non-`GET` requests with `405`.

### D. Authentication & Session Security (`services/AuthService.php`, `includes/session.php`, `includes/auth_guard.php`)
- **Password Hashing:** Uses `password_hash($password, PASSWORD_DEFAULT)` and `password_verify()`, plus `password_needs_rehash()`. Plaintext passwords are never stored or logged.
- **Brute-Force Rate Limiting:** `AuthService::login()` logs every attempt to `login_attempts` and locks out email/IP for `15` minutes (`HTTP 429`) after `5` failed attempts.
- **Hardened Session Cookie & Fixation Defense:** `startSecureSession()` names the session `STOCKWISE_SESSID`, enables `session.use_strict_mode` and `session.use_only_cookies`, sets `HttpOnly = true` and `SameSite = Lax`, enforces a `7200s` (2-hour) idle timeout, and calls `session_regenerate_id(true)` immediately on login.
- **Live Account Validation & Transient DB Guard:** `requireAuth()` verifies active `user_status` and `org_status` on every request; on transient DB outage, it returns `503` without destroying `$_SESSION` (preserving the Stage 3 bug fix).

### E. RBAC, Multi-Tenant Isolation & Sensitive Data Protection
- **Organization Isolation:** `currentOrgId()` comes strictly from server `$_SESSION['organization_id']`; client-supplied org IDs are never trusted.
- **Page & API Guards:** All `13` pages under `admin/` call `requireRole(['admin'])`; all `6` pages under `staff/` call `requireRole(['staff'])`; `shared/*_view.php` files return `403` on direct HTTP access.
- **Cost/Profit Redaction:** Staff never receive `purchase_price`, `weighted_avg_cost`, `unit_cost_snapshot`, `gross_profit`, `total_cost`, customer `total_spent`, alert thresholds, or confidential audit JSON snapshots.
- **Audit Log Sanitization & Apache `.htaccess`:** `AuditLogService` replaces `password`, `password_hash`, `current_password`, `new_password`, `confirm_password`, `_csrf_token`, and `token` with `'[REDACTED]'`. `.htaccess` disables directory listing (`Options -Indexes`), sets security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`), and denies HTTP access to `.env`, `.sql`, `.md`, `config/`, `includes/`, `services/`, `database/`, and `tests/`.

---

## 2. Stage 5 Security & Regression Audit Results

| Test ID | Verification Area | Observed Result | Actual Status |
| :--- | :--- | :--- | :--- |
| **5-01** | Full PHP 8.3.37 syntax lint across entire codebase (`Get-ChildItem -Recurse -Filter *.php`) | `77/77` PHP files passed `php -l` with `0` errors (`PHP_LINT_TOTAL=77 FAIL=0`) | **PASS (Sandbox)** |
| **5-02** | Pure-PHP security unit checks (`5/5`): XSS `e()`, `password_hash`/`password_verify`, 64-hex CSRF + `hash_equals()`, CSV formula neutralization, `AuditLogService` key redaction | `5/5` assertions passed | **PASS (Sandbox)** |
| **5-03** | Code security audit: all `api/*.php` CSRF & auth checks, all `admin/*.php` / `staff/*.php` / `shared/*.php` guards, PDO `ATTR_EMULATE_PREPARES = false`, SQL whitelist checks, `UI.escapeHtml` usage, `.htaccess` hardening | Zero unpatched vulnerabilities found; all guards verified in source | **PASS (Audited)** |
| **5-04** | Regression verification of previous bug fixes (`auth_guard.php` `503` fix, `initial_stock` in `phase08`/`09`/`11`, `applyStockMovement` array params in `phase08`, `invoice_reference` in `phase09`, PHP 8.3 `DateTimeImmutable` in `AnalyticsService.php:43`) | Code fixes verified intact; Stages 4A–4E passed locally earlier | **PASS (Preserved)** |
| **5-05** | `tests\phase11_security_and_regression_test.php` (after `ATTR_EMULATE_PREPARES` `int(0)`/`false` fix; retested locally) | Executed locally against `MySQL80`: **12/12** assertions passed *(automated CLI)* | **PASS (Automated CLI)** |
| **5-06** | Complete Master Regression Suite (`tests\run_all_tests.ps1`): 77-file `php -l` + `test_db_connection.php` + Phases `02`–`11` | Executed locally: **77/77** lint + **11/11** suites passed (`ALL STOCKWISE CLI SUITES PASSED!`) *(automated CLI)* | **PASS (Automated CLI)** |
| **5-07** | Browser direct-access protection spot checks (`.env`, `config/database.php`, `database/schema.sql`, `tests/`) | Reported blocked with **403 Forbidden** in browser *(user-reported manual check; CSRF/Staff RBAC browser tests were verified in Stages 4A–4E & code inspection)* | **PASS (User Reported)** |

---

## 3. Root Cause Analysis: Phase 11 vs `test_db_connection.php`

- **Contradiction Observed:** Locally, `tests/test_db_connection.php` reported `[INFO] ATTR_EMULATE_PREPARES = false (PASS)`, while `tests/phase11_security_and_regression_test.php` failed `[FAIL] PDO native prepared statements active (ATTR_EMULATE_PREPARES = false)` after passing MySQL `8.0.46` and `InnoDB` checks.
- **Confirmed Root Cause:** Both scripts call `getDB()` from `config/database.php`, where `PDO::ATTR_EMULATE_PREPARES => false` is explicitly configured (`config/database.php:84`). However, PHP's `pdo_mysql` driver returns integer `0` (disabled) or `1` (enabled) from `$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES)`.
  - `tests/test_db_connection.php:27-28` checks truthiness (`$emulate ? 'true (WARNING)' : 'false (PASS)'`), so `0` evaluates as falsy (`false (PASS)`).
  - `tests/phase11_security_and_regression_test.php:40` used strict `=== false`, so `0 === false` evaluated to `false`.
- **Fix Applied (`tests/phase11_security_and_regression_test.php:40-41`):** Changed assertion to `$emulatePrepares === false || $emulatePrepares === 0`, which accepts both `bool(false)` and `pdo_mysql`'s `int(0)` while still strictly rejecting `true`, `1`, `null`, and empty strings. Native prepared statements in `config/database.php` remain unchanged (`false`).

---

## 4. Exact Local PowerShell & Browser Security Verification Commands

### Step 1: Run Phase 11 Security & Transaction Integrity Suite (Local PowerShell)
Run in `C:\Users\dell\Downloads\StockWise`:
```powershell
& 'C:\xampp\php\php.exe' tests\phase11_security_and_regression_test.php
```

### Step 2: Run the Complete Regression Master Script (`php -l` + All Phases 02–11)
```powershell
powershell -ExecutionPolicy Bypass -File tests\run_all_tests.ps1
```

### Step 3: Quick Browser & Direct-URL Security Spot Checks (`http://localhost/StockWise/`)
1. **Direct Sensitive File & Folder Access (logged out):**
   - Open `http://localhost/StockWise/.env`, `http://localhost/StockWise/config/database.php`, `http://localhost/StockWise/database/schema.sql`, and `http://localhost/StockWise/shared/sales_view.php` -> all must return **403 Forbidden**.
2. **Unauthorized API & Staff RBAC Check:**
   - Log in as **Apex Staff** (`staff.apex@stockwise.local`), then try opening `http://localhost/StockWise/admin/reports.php`, `http://localhost/StockWise/admin/settings.php`, `http://localhost/StockWise/api/analytics.php`, and `http://localhost/StockWise/api/staff.php` -> pages must block/redirect (`403`) and APIs must return JSON `403` (`"Access denied"`).
   - Also check `shared/profile.php` Staff theme toggle persistence (`dark`/`light`) if desired, as that item was left unverified in Stage 4E.
3. **XSS & CSRF Spot Check:**
   - In Chrome DevTools Console while logged in, verify sending a `fetch('/StockWise/api/products.php', { method: 'POST', body: JSON.stringify({ action: 'create_category', name: 'NoCSRF' }) })` without `X-CSRF-Token` returns HTTP `403`.

---

## 5. Important Viva Questions & Answers (Beginner-Friendly)

1. **How does StockWise prevent SQL Injection?**
   > It disables emulated prepares (`PDO::ATTR_EMULATE_PREPARES => false`) and binds every user input using named parameters (`:org_id`, `:email`, etc.) in `PDO::prepare()`. User values are never concatenated directly into SQL queries.
2. **What is the difference between Authentication and Authorization (RBAC) in StockWise?**
   > **Authentication** (`AuthService::login()`, `requireAuth()`) proves *who you are* using `password_verify()` and `STOCKWISE_SESSID`. **Authorization** (`requireRole(['admin'])`) checks *what you are allowed to do* — e.g., blocking Staff from seeing purchase costs, gross profit, financial reports, or user management.
3. **How does StockWise isolate organizations (Multi-Tenancy)?**
   > Every tenant table has an `organization_id` foreign key, and every SQL query reads `$_SESSION['organization_id']` strictly from the server session rather than trusting any ID sent from the browser.
4. **How do you stop XSS and CSV Formula Injection?**
   > HTML outputs use `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`) in PHP and `UI.escapeHtml()` in JavaScript. CSV exports pass every cell through `AnalyticsService::sanitizeCsvCell()`, prefixing leading `=`, `+`, `-`, `@`, or tab characters with `'`.
5. **Why is CSRF protection needed if users are already logged in, and how does StockWise enforce it?**
   > Cookies are sent automatically by browsers on cross-site requests. StockWise blocks forged requests by requiring a secret session-bound random token (`X-CSRF-Token` verified via `hash_equals()`) on every `POST` API call, plus `SameSite=Lax` cookies.
6. **How does StockWise guarantee stock never goes negative under concurrent billing?**
   > All stock mutations run inside one `PDO` transaction (`beginTransaction()` -> `SELECT ... FOR UPDATE` row lock -> `commit()` / `rollBack()`), backed by MySQL `CHECK (current_stock >= 0)`.
7. **Why does StockWise freeze `unit_cost_snapshot` on `sale_items`?**
   > So historical gross profit stays accurate even if future purchase prices change the product's Weighted Average Cost (WAC).

---
*Stage 5 verified and approved; proceeding to Stage 6 (Final Project Documentation and Viva Preparation).*
