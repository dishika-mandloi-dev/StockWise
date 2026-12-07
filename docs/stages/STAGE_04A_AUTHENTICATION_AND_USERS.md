# Stage 4A: Authentication & User Management — Functional Testing & Guide

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Stage Status:** **Verified & Completed (All CLI & Browser Tests Passed)**  
*(Stage 4A approved; proceeding to Stage 4B: Inventory, Suppliers & Purchases.)*

---

## 1. How Stage 4A Works (Beginner-Friendly Overview)

### A. Business + Admin Registration (`public/register.php` -> `api/auth.php` -> `AuthService::registerBusinessAndAdmin`)
- **Frontend:** Vanilla JS (`assets/js/auth.js`) sends JSON + `X-CSRF-Token` to `/api/auth.php` (`action: 'register'`).
- **Backend & SQL:** Inside one **ACID Transaction (`beginTransaction` / `commit`)**, PHP inserts into `organizations`, `organization_settings` (`1:1`), and `users` (`role = 'admin'`, `password_hash(..., PASSWORD_DEFAULT)`), then logs `business_registered` in `activity_logs`. If any insert fails, `rollBack()` guarantees zero orphan organizations.
- **DBMS Concept:** Atomicity + Unique Constraints (`uq_organizations_email`, `uq_users_email`).

### B. Unified Login, Rate Limiting & Sessions (`public/login.php` -> `AuthService::login` -> `includes/session.php`)
- Checks failed attempts in `login_attempts` over the last `15` minutes (`MAX_FAILED_ATTEMPTS = 5`; returns HTTP `429` if exceeded).
- Verifies password with `password_verify()`, updates `last_login_at`, calls `session_regenerate_id(true)` (stops **Session Fixation**), and stores `user_id`, `organization_id`, `role`, `full_name`, `org_name`, and `theme_preference` inside `STOCKWISE_SESSID` (`HttpOnly`, `SameSite=Lax`, 2-hour idle timeout).

### C. Role-Based Access Control & Multi-Tenancy (`includes/auth_guard.php`)
- Every protected page and API calls `requireAuth()` / `requireRole(['admin'])` or `requireRole(['staff'])`.
- `requireAuth()` re-queries `users` and `organizations` in MySQL on every request so deactivated staff or suspended orgs are kicked out immediately (`401`).
- Every tenant query filters by `$_SESSION['organization_id']` — never trusting browser-supplied IDs.

### D. Staff Account Management (`admin/staff.php` -> `api/staff.php` -> `StaffService`)
- Admin creates Staff (`role = 'staff'`), edits name/phone, toggles `active`/`inactive` (blocked from deactivating self), and resets Staff passwords—scoped strictly to `WHERE organization_id = :org_id AND role = 'staff'`.

---

## 2. Stage 4A Functional Test Plan & Actual Results

| Test ID | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :---: |
| **4A-01** | PHP 8.3.37 syntax lint across all 19 Stage 4A files | `0` syntax errors | **PASS (Sandbox)** |
| **4A-02** | `dashboardPathForRole()`, `isValidEmail()`, `e()` XSS escaping, `generateCsrfToken()` | Valid role routes, XSS escaped, 64-hex token generated | **PASS (Sandbox)** |
| **4A-03** | Invalid input validation (`register` empty name / password `< 8` / mismatch; `login` bad email; `createStaff` bad email; self-deactivation `400`; invalid status `422`) | Rejected before DB hit (`422` / `400`) | **PASS (Sandbox)** |
| **4A-04** | Bug spotted & fixed in `tests/phase11_security_and_regression_test.php` | Replaced undefined `getCsrfToken()` with `generateCsrfToken()` | **FIXED** |
| **4A-05** | `tests/phase02_auth_test.php` & `tests/phase03_dashboard_test.php` (Atomic registration, `409` duplicate, `401` bad login, `403` deactivated staff, cross-org `404`, password change, Dashboard KPIs) | All assertions executed locally against `MySQL80` | **PASS (User Verified)** |
| **4A-06** | Browser UI flows: Register new org, Login Admin/Staff, Logout (`POST` + CSRF), Staff CRUD, deactivation + existing session invalidation, reactivation, `403` RBAC | Verified cleanly in Chrome against `http://localhost/StockWise/` | **PASS (User Verified)** |

---

## 3. Manual Execution Instructions (Run Locally in Windows PowerShell & Chrome)

> **Safe Non-Destructive Rule:** The commands below create timestamped `*_test.local` records and leave your existing `seed_demo.sql` / live accounts untouched.

### Step 1: Run Automated Auth & Dashboard CLI Suites
```powershell
& 'C:\xampp\php\php.exe' tests\phase02_auth_test.php
& 'C:\xampp\php\php.exe' tests\phase03_dashboard_test.php
```
Confirm both print `[PASS]` on every line.

### Step 2: Run Browser Functional Tests (`http://localhost/StockWise/`)
1. **Registration (`public/register.php`):**
   - Test invalid input first: mismatched passwords -> verify inline error (`422`).
   - Register a test business (`Stage 4A Test Co`, `stage4a_org@test.local`, `stage4a_admin@test.local`, password `TestPass#123`) -> confirm redirect to login.
2. **Login & Admin Dashboard (`public/login.php` -> `admin/dashboard.php`):**
   - Try wrong password -> verify `Invalid email address or password.` (do not exceed 4 wrong attempts so you don't trigger the 15-minute IP rate limit!).
   - Log in with valid `stage4a_admin@test.local` -> verify redirect to `/admin/dashboard.php` and clean KPI cards.
3. **Staff Management (`admin/staff.php`):**
   - Create Staff (`stage4a_staff@test.local` / `StaffPass#123`) -> verify it appears in directory.
   - Edit phone number, toggle **Deactivate**, then confirm `stage4a_staff@test.local` cannot log in (`403` deactivated error).
   - Toggle back to **Activate** and log in as Staff in an Incognito window -> verify redirect to `/staff/dashboard.php` (zero cost/profit cards visible).
4. **Unauthorized Access & Logout:**
   - As Staff, open `http://localhost/StockWise/admin/staff.php` -> verify **403 — Access Denied**.
   - Click **Sign Out** (POST with CSRF) -> confirm direct access to `/staff/dashboard.php` redirects back to `/public/login.php`.
5. **Verify DB Records in MySQL (Optional Read Check):**
   ```powershell
   & 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p -e "SELECT id, organization_id, email, role, status FROM stockwise_db.users ORDER BY id DESC LIMIT 6;"
   ```

Please share your test outputs when done so I can record them and proceed to **Stage 4B**.
