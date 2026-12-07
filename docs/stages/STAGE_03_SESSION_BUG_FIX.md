# Stage 3 Bug Fix Report: Intermittent DB Connection & "Unable to verify session"

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Environment:** Windows · XAMPP Apache (`mpm_winnt`) · PHP `8.3.37 (ZTS)` · MySQL `8.0.46`  
**Date:** 2026-12-05  
**Status:** **Fix Implemented & Verified in Live Browser Testing (Apache ZTS Error Resolved)**

---

## 1. Confirmed Root Cause (Beginner-Friendly Explanation)

On Windows, XAMPP Apache runs PHP in **ZTS (Zend Thread Safety)** mode inside **one multithreaded process** (`httpd.exe`), where dozens of worker threads serve concurrent requests at the same time (for example, `assets/js/dashboard.js` calling `/api/dashboard.php` at the exact same millisecond as `assets/js/ui.js` calling `/api/alerts.php?resource=notifications`).

1. **Process-Wide `putenv()` / `getenv()` Race Condition (`config/app.php`):**
   - **Before:** `stockwise_load_env()` wrote `.env` values using `putenv("{$key}={$value}")` and checked `if ($key !== '' && getenv($key) === false && !array_key_exists($key, $_ENV))`.
   - `putenv()` and `getenv()` modify **process-global C-runtime memory** shared by *all* Apache worker threads—they are **not thread-safe**.
   - Concurrent threads raced on `putenv()` / `getenv()`, or Thread B saw `getenv($key) !== false` and skipped populating `$_ENV`, then read an inconsistent/missing value from `getenv()`.
2. **Unsafe Silent Fallback to `'root'` (`config/database.php`):**
   - **Before:** When `env_value('DB_USER', 'root')` and `env_value('DB_PASS', '')` failed to find the key, PHP silently fell back to username `'root'` with an empty password, causing MySQL `8.0.46` to reject the connection:
     `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost' (using password: NO)`.
3. **Misleading `"Unable to verify session."` Error (`includes/auth_guard.php`):**
   - **Before:** `requireAuth()` caught the database exception and returned HTTP `500` `"Unable to verify session."`, making a database thread race look like a broken login session.

---

## 2. Before-and-After Code Changes

### A. Thread-Safe Request-Local Config Loader (`config/app.php`)
- **Before:** Loaded `.env` into global `putenv()` + `$_ENV` and read via `getenv()`.
- **After:** Replaced with `stockwise_config_store()`, which loads `STOCKWISE_ROOT . DIRECTORY_SEPARATOR . '.env'` (absolute project-relative path) into a **PHP request-local `static $store` array** (100% isolated per thread/request by Zend TSRM). Zero `putenv()` or `getenv()` calls remain anywhere in PHP code. Added `if (!defined(...))` guards around all constants.

### B. Fail-Closed Database Config (`config/database.php`)
- **Before:** `$user = env_value('DB_USER', 'root'); $pass = env_value('DB_PASS', '');`
- **After:** Validates `$store['loaded'] === true` and checks that `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` all exist and are non-empty. Never falls back to `'root'` or `''`; throws a sanitized `RuntimeException` if configuration is missing.

### C. Clear DB vs. Session Error Separation (`includes/auth_guard.php`)
- **Before:** Returned HTTP `500` `"Unable to verify session."`.
- **After:** Returns HTTP `503` `"Database service temporarily unavailable. Please retry."` without destroying `$_SESSION`, reserving `401` strictly for genuine unauthenticated/deactivated/expired sessions.

### D. Resilient Dashboard & Bell UI (`assets/js/dashboard.js`, `assets/js/ui.js`)
- Tracks `hasLoadedDashboard` so temporary subsequent API errors show a toast without erasing already-loaded KPI cards or replacing valid dashboard state with null/error placeholders.
- `ui.js` handles failed topbar notification fetches gracefully with a `.catch()` and clean fallback message instead of staying stuck on `"Loading alerts..."`.

---

## 3. Actual Verification Results (Observed vs. Pending)

| Check | Observed Output | Status |
| :--- | :--- | :---: |
| PHP 8.3.37 Syntax Lint (`config/app.php`, `config/database.php`, `includes/auth_guard.php`) | `No syntax errors detected` on all 3 files | **PASS** |
| Global Codebase Scan for `getenv(`, `putenv(`, `'root'` fallback | `0` runtime calls remain (only 2 comments in `config/app.php`) | **PASS** |
| Fail-Closed Missing-Config Test (sandboxed `.env` hidden) | `php tests\test_db_connection.php` failed safely with `Database configuration is missing or unreadable` (did **not** attempt `'root'@'localhost'`) | **PASS** |
| Live Browser Testing (Admin & Staff Dashboards) | Reported by user: Intermittent `"Unable to verify session"` and null dashboard data resolved; zero new Apache errors in error log | **PASS (User Verified)** |
| Standalone 20-Request CLI Stress Script | Additional synthetic PowerShell loop not reported as executed | **NOT EXECUTED** |

---

## 4. Local Regression Steps for You to Run

1. **Verify CLI PDO connection:**
   ```powershell
   & 'C:\xampp\php\php.exe' tests\test_db_connection.php
   ```
2. **Test Concurrent HTTP Requests Against Apache (PowerShell):**
   *(Verifies repeated hits across Apache ZTS threads do not trigger `1045 root` errors in `C:\xampp\apache\logs\error.log`)*
   ```powershell
   1..20 | ForEach-Object -Parallel {
     try {
       $r = Invoke-WebRequest -Uri "http://localhost/StockWise/api/dashboard.php" -UseBasicParsing
       "$($_): $($r.StatusCode)"
     } catch {
       "$($_): $($_.Exception.Response.StatusCode.value__)"
     }
   }
   ```
   *(If your PowerShell 5.1 lacks `-Parallel`, run a fast 20-request loop + check `Select-String` on Apache `error.log`:)*
   ```powershell
   1..20 | ForEach-Object {
     try { (Invoke-WebRequest -Uri "http://localhost/StockWise/api/dashboard.php" -UseBasicParsing).StatusCode }
     catch { $_.Exception.Response.StatusCode.value__ }
   }
   ```
   Every unauthenticated probe must return `401` (NEVER `500` or `503`!).
3. **Browser Regression:**
   - Open `http://localhost/StockWise/public/login.php`, log in as **Admin**, wait/navigate across `Products`, `Inventory`, `Sales`, `Assets`, `Maintenance`, `Alerts`, `Reports`, `Logs`, and refresh repeatedly across two tabs -> confirm zero `HTTP 500` responses in DevTools (`F12 -> Network`) and zero `Access denied for user 'root'` entries in Apache `error.log`.
   - Test **Staff** login across `Dashboard`, `Stock & Inventory`, `POS & My Sales`, `My Assigned Assets`, `Alerts`, `My Activity`.
   - Confirm `http://localhost/StockWise/.env` and `http://localhost/StockWise/database/schema.sql` still return `403 Forbidden`.

---

## 5. Remaining Limitations & Viva Key Takeaways
- **Why `putenv()`/`getenv()` fails on Windows Apache:** Windows Apache uses threads inside one process (`ZTS`), so C-runtime `putenv()` mutates global memory shared across all requests; pure PHP static arrays per request are isolated by Zend TSRM.
- **Note on Existing Session Files:** StockWise uses PHP's default file-based sessions; concurrent requests sharing one session cookie still queue briefly on the session file lock (normal PHP behavior), without corrupting `.env` configuration.
