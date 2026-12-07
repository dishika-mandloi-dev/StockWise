# Stage 4E: Alerts, Analytics, Audit Logs & Settings — Functional Testing & Guide

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Local Browser Test Tenant:** `Apex Retail & Electronics (Demo)`  
**Stage Status:** **Verified & Completed (CLI 20/20, 21/21, 10/10 & Apex Browser Tests Passed)**  
*(Note: Staff personal theme persistence was not separately verified in browser.)*

---

## 1. How Stage 4E Works (Simple Beginner-Friendly Explanation)

### A. Smart Alerts & Notification Center (`AlertService`, `api/alerts.php`, `admin/alerts.php`, `staff/alerts.php`)
- **Rule-Based Business Rules:** Evaluates low/out-of-stock thresholds, expiring/expired product batches, dead stock & overstock, sales-velocity restock recommendations, asset warranty expirations, and upcoming/overdue maintenance schedules.
- **Deduplication (`syncNotifications`):** Repeated page refreshes or manual **Scan Now** runs create new notifications only when an alert does not already exist unread/active, skipping duplicates cleanly.
- **RBAC Filtering:** Staff can view stock/batch alerts and mark their visible notifications read, **but** `api/alerts.php` strips `settings` (`unset($analysis['settings'])`) for non-admin users and restricts `resource = settings` and `action = update_settings` to `admin`.

### B. Admin Analytics, Reports & CSV Export (`AnalyticsService`, `api/analytics.php`, `admin/reports.php`)
- **Admin-Only Financial Intelligence:** Protected at the very top of both `admin/reports.php` (`requireRole(['admin'])`) and `api/analytics.php` (`requireRole(['admin'], true)`). Staff receive `403`.
- **Filter Validation & Division-by-Zero Guard:** Rejects invalid `granularity` (must be `daily`, `monthly`, or `yearly`), malformed dates, or `from_date > to_date` (`422`), and safely handles empty periods.
- **CSV Formula Injection Prevention (`sanitizeCsvCell`):** Any exported cell starting with `=`, `+`, `-`, `@`, or `\t` (even after spaces/tabs) is prefixed with `'` so Excel/LibreOffice will never execute injected formulas.

### C. Immutable Audit Logs (`AuditLogService`, `api/logs.php`, `admin/logs.php`, `staff/activity.php`)
- **Credential Redaction:** Before saving JSON snapshots to `activity_logs`, `AuditLogService::record()` recursively replaces sensitive keys (`password`, `password_hash`, `current_password`, `new_password`, `confirm_password`, `_csrf_token`, `token`) with `"[REDACTED]"`.
- **Immutability & RBAC:** `trg_activity_logs_no_delete` blocks deletes at MySQL level. Admin inspects organization-wide logs (`old_values` / `new_values` snapshots & filters); Staff (`staff/activity.php`) only sees their own activity history without sensitive snapshots.

### D. Organization Settings & User Theme Profile (`SettingsService`, `api/settings.php`, `admin/settings.php`, `shared/profile.php`)
- **Organization Settings (Admin-only):** Updates business profile, currency code (`3`-letter uppercase) / symbol, and default theme (`light` / `dark`), logging changes to `activity_logs` and updating `$_SESSION['org_name']`.
- **User Theme Preference (Any authenticated user):** `shared/profile.php` / `action = save_theme` persists `system`, `light`, or `dark` to `users.theme_preference` and `$_SESSION['theme_preference']`.

---

## 2. Stage 4E Functional Test Plan & Actual Observed Results

| Test ID | Scenario | Expected Result | Actual Status |
| :--- | :--- | :--- | :--- |
| **4E-01** | PHP 8.3.37 syntax lint (`php -l`) across all 20 Stage 4E PHP files (`AlertService`, `AnalyticsService`, `AuditLogService`, `SettingsService`, `api/*`, `admin/*`, `staff/*`, `shared/*`, `phase08–10` tests) | `0` syntax errors (`ALL_20_LINT_PASS`) | **PASS (Sandbox)** |
| **4E-02** | Pure-PHP validation & sanitization checks: `AlertService`, `AnalyticsService` (`validateFilters` including yearly/monthly/daily + `sanitizeCsvCell`), `SettingsService` | `15/15` + `6/6` `validateFilters()` regression checks passed (`yearly -> Jan 01 -2y`) | **PASS (Sandbox)** |
| **4E-03** | Code & RBAC inspection: `admin/alerts.php`, `admin/reports.php`, `admin/logs.php`, `admin/settings.php`, `api/analytics.php` (`requireRole(['admin'], true)`), `api/alerts.php` & `api/settings.php` (`admin` guards on settings), `api/logs.php` & `staff/*` | All Admin-only and Staff-scoped guards verified in source | **PASS (Inspected)** |
| **4E-04** | `tests\phase08_alerts_test.php` (initial failure after 6 checks fixed by passing associative `$params` array to `applyStockMovement`; retested locally) | Executed locally against `MySQL80`: **20/20** checks passed | **PASS (User Verified)** |
| **4E-05** | `tests\phase09_analytics_test.php` (after missing `invoice_reference` & PHP 8.3 `DateMalformedStringException` fixes; retested locally) | Executed locally against `MySQL80`: **21/21** checks passed | **PASS (User Verified)** |
| **4E-06** | `tests\phase10_refinement_test.php` (Audit logs redaction/isolation, org settings validation, user theme persistence) | Executed locally against `MySQL80`: **10/10** checks passed cleanly | **PASS (User Verified)** |
| **4E-07** | Live browser tests using `Apex Retail & Electronics (Demo)` Admin & Staff accounts (alerts, duplicate prevention, read/unread, threshold validation, analytics filters, CSV export, audit logs, currency validation, Admin theme settings, Staff activity isolation, restricted page access) | Reported successful by user *(Staff personal theme persistence was not separately verified)* | **PASS (User Reported — Partial)** |

---

## 3. Root Cause Analysis & Test Fixes Applied (Stage 4E CLI)

1. **`tests/phase08_alerts_test.php` (lines 133–160):**
   - **Root Cause:** `InventoryService::applyStockMovement(array $params, ?PDO $externalPdo = null)` (`services/InventoryService.php:657`) takes a single associative `$params` array. Lines 133, 136, and 139 of `tests/phase08_alerts_test.php` used an outdated 6-argument positional call `applyStockMovement($orgAId, $adminAId, $pNormId, 'stock_in', 5, [...])`, causing a fatal `TypeError` after 6 passing checks. Scan of all `tests/*.php` confirmed no other mismatched `applyStockMovement` calls exist.
   - **Fix Applied:** Updated lines 133–160 of `tests/phase08_alerts_test.php` to pass the single associative array (`organization_id`, `user_id`, `product_id`, `transaction_type`, `quantity`, `batch_number`, `expiry_date`) without altering `InventoryService`.
2. **`tests/phase09_analytics_test.php` & `services/AnalyticsService.php`:**
   - **Fix 1 (Test Payload):** Added `'invoice_reference' => 'AN-INV-' . $suffix` in `tests/phase09_analytics_test.php:102` so `PurchaseService::createPurchase()` receives the required invoice reference.
   - **Root Cause 2 (PHP 8.3.37 `DateMalformedStringException`):** During local retest, after passing the first 6 checks, `getAnalyticsReport($orgAId, ['granularity' => 'yearly'])` threw `DateMalformedStringException: Failed to parse time string (first day of January -2 years)` at `services/AnalyticsService.php:43` inside `validateFilters()`. PHP 8.3 rejects combining `first day of January` with `-2 years` in a single relative string. Other date calls in `AnalyticsService.php` (`-90 days`, `DateTimeImmutable::createFromFormat('Y-m-d', ...)`, SQL `DATE_FORMAT`) were inspected and confirmed clean.
   - **Fix 2 (`services/AnalyticsService.php:43` + Regression Check):** Replaced `'first day of January -2 years'` with `(new DateTimeImmutable('first day of January this year'))->modify('-2 years')->format('Y-m-d')` (preserving default timezone and Jan 1 two-years-ago range), and added a `validateFilters(['granularity' => 'yearly'])` regression assertion in `tests/phase09_analytics_test.php`.

---

## 4. Exact Local CLI & Browser Verification Instructions

### Step 1: Retest Phase 09 Automated CLI Suite (Local PowerShell)
Run in `C:\Users\dell\Downloads\StockWise` (`phase08_alerts_test.php` already passed `20/20` and `phase10_refinement_test.php` passed `10/10`):
```powershell
& 'C:\xampp\php\php.exe' tests\phase09_analytics_test.php
```

### Step 2: Live Browser Testing (`http://localhost/StockWise/`)

#### Part A — Apex Admin Account (`admin.apex@stockwise.local`)
1. **Alerts (`admin/alerts.php`):**
   - Click **Scan Now** twice -> verify the second scan reports duplicate alerts skipped (`skipped_duplicates`) rather than duplicating notifications.
   - Mark one notification as read and verify unread count updates; update alert thresholds (test invalid multiplier `< 1` -> rejected `422`).
2. **Reports & CSV Export (`admin/reports.php`):**
   - Switch granularity (`daily` / `monthly` / `yearly`) and filter dates (test `from_date > to_date` -> rejected `422`).
   - Export a CSV report and verify it downloads cleanly.
3. **Audit Logs (`admin/logs.php`):**
   - Filter by entity/action and verify recent actions appear with sanitized JSON diff snapshots (no plaintext passwords or CSRF tokens).
4. **Organization Settings & Theme (`admin/settings.php`, `shared/profile.php`):**
   - Verify invalid currency code (`US`) fails (`422`), test saving org details or theme preference (`light` / `dark` / `system`), and reload to confirm persistence.

#### Part B — Apex Staff Account (`staff.apex@stockwise.local`)
1. Open **Alerts** (`staff/alerts.php`) -> verify stock/batch alerts load **without** alert threshold settings controls.
2. Open **My Activity** (`staff/activity.php`) -> verify only Staff's own activity entries appear (no other users' records or confidential snapshots).
3. Attempt direct URLs `admin/reports.php`, `admin/settings.php`, and `admin/logs.php` -> confirm access is denied (`403` / redirect).
4. Open **Profile** (`shared/profile.php`) and switch theme (`dark`/`light`/`system`) -> reload to confirm persistent user theme preference.

---
*Stage 4E verified and finalized; proceeding to Stage 5 (Security, Regression Testing & Final Debugging).*
