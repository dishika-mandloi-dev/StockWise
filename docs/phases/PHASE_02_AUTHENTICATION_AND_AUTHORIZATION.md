# Phase 02: Authentication and Authorization — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 02 (Security, Multi-Tenant Auth & RBAC)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 02 — Authentication and Authorization
- **Purpose of This Phase:** *Bina strong tala (lock) aur chabhi (key) ke koi bhi business system unsafe hota hai.* Phase 02 builds the complete security backbone of StockWise: registering organizations with their initial Admin atomically, logging in both Admin and Staff through one common page, protecting sessions, blocking CSRF/XSS/SQLi, isolating every organization's data, and enforcing Role-Based Access Control (RBAC) on the server.
- **Problems Solved:**
  1. Ensures public registration creates ONLY a new organization + `admin` account (no outsider can self-register as Staff inside someone else's business).
  2. Prevents partial/broken registrations using an atomic MySQL transaction (`organizations` + `organization_settings` + `users`).
  3. Blocks brute-force guessing via `login_attempts` rate limiting (5 failed attempts -> 15-minute cooldown).
  4. Stops Session Fixation (`session_regenerate_id(true)`), CSRF (`hash_equals`), XSS (`htmlspecialchars`), and direct URL probing (`requireRole()`).
  5. Immediately kicks out deactivated users on their very next request because `requireAuth()` verifies `users.status` and `organizations.status` in MySQL.
- **Features Completed:**
  - Atomic Business + Admin Registration (`public/register.php`, `api/auth.php`, `AuthService::registerBusinessAndAdmin`)
  - Common Login + Role-Based Redirection (`public/login.php`, `AuthService::login`)
  - Secure POST Logout (`public/logout.php`)
  - Admin-Only Staff Management (`admin/staff.php`, `api/staff.php`, `StaffService`)
  - Shared Profile & Password Change (`shared/profile.php`, `AuthService::updateProfile`, `AuthService::changePassword`)
  - Minimal Protected Admin & Staff Dashboard Placeholders (`admin/dashboard.php`, `staff/dashboard.php`)

---

## B. Concepts Required to Understand This Phase

### 1. Password Hashing (`password_hash` vs Encryption)
- **Never store plaintext or MD5/SHA1 passwords!**
- `password_hash($password, PASSWORD_DEFAULT)` uses strong adaptive hashing (`bcrypt`) with an automatic random **salt** so even two users with the same password get completely different hashes.
- `password_verify($input, $storedHash)` safely checks a login password without ever "decrypting" the hash.

### 2. PHP Sessions & Session Fixation
- HTTP is **stateless** (har request naya hota hai). PHP creates a random cookie (`STOCKWISE_SESSID`) to remember `$_SESSION['user_id']`, `$_SESSION['organization_id']`, and `$_SESSION['role']` on the server.
- **Session Fixation Attack:** If an attacker tricks a user into using a known session ID before login, and PHP keeps that same ID after login, the attacker hijacks the session. Calling `session_regenerate_id(true)` right after login issues a brand-new ID and deletes the old one!

### 3. CSRF (Cross-Site Request Forgery)
- *Hinglish mein:* Agar aap StockWise mein logged in hain aur kisi malicious website par click karte hain, woh website secretly aapke browser se `POST /api/staff.php` bhej sakti hai (kyunki browser cookies automatically bhej deta hai).
- **Defense:** Our server puts a secret random `$_SESSION['_csrf_token']` inside `<meta name="csrf-token">` and hidden `<input name="_csrf_token">`. Every state-changing request must send it back, and `verifyCsrfToken()` compares it in constant time (`hash_equals`).

### 4. Authentication vs Authorization (RBAC)
- **Authentication (`requireAuth()`):** "Are you logged in, and is your account + organization still active?"
- **Authorization (`requireRole(['admin'])`):** "Are you allowed to open this Admin page or API?" Staff trying to open `admin/staff.php` or `api/staff.php` receive HTTP **403 Forbidden** directly from PHP!

### 5. Multi-Tenant Isolation
- Every query in `StaffService` and `AuthService` takes `$orgId = currentOrgId()` (which comes ONLY from `$_SESSION['organization_id']`). Even if an attacker sends `staff_id = 5` (belonging to Org A) while logged in as Admin B (`org_id = 2`), `WHERE id = 5 AND organization_id = 2` matches 0 rows and returns `404`.

---

## C. Files Created or Modified

| File Path | Purpose | Connects To |
| :--- | :--- | :--- |
| `includes/helpers.php` | `e()` XSS escape, `appUrl()`, `redirect()`, `jsonResponse()`, `getJsonInput()`, validation | All PHP files |
| `includes/session.php` | Hardened cookie flags (`HttpOnly`, `SameSite=Lax`), idle timeout, `destroySessionCompletely()` | `auth_guard.php`, `csrf.php` |
| `includes/csrf.php` | `generateCsrfToken()`, `csrfMetaTag()`, `csrfField()`, `verifyCsrfToken()` | Forms & `api/*.php` |
| `includes/auth_guard.php` | `requireAuth()`, `requireRole()`, `requireGuest()`, `dashboardPathForRole()` | All protected pages & APIs |
| `services/AuditLogService.php` | Inserts audit rows into `activity_logs` while redacting passwords/tokens | `AuthService`, `StaffService` |
| `services/AuthService.php` | Atomic org+admin registration, rate-limited login, profile & password change | `api/auth.php`, `shared/profile.php` |
| `services/StaffService.php` | Org-scoped Staff list, create, update, activate/deactivate & password reset | `api/staff.php` |
| `api/auth.php` | JSON endpoint for `register`, `login`, `logout`, `update_profile`, `change_password`, `me` | `assets/js/auth.js` |
| `api/staff.php` | Admin-only JSON endpoint for Staff CRUD & status management | `assets/js/staff.js` |
| `index.php` & `public/index.php` | Root redirect & minimal public landing page | `login.php`, `register.php` |
| `public/register.php` | Business & Admin registration UI | `api/auth.php` |
| `public/login.php` | Common login UI with flash notices | `api/auth.php` |
| `public/logout.php` | CSRF-protected `POST` logout handler | `destroySessionCompletely()` |
| `admin/dashboard.php` & `staff/dashboard.php` | Minimal protected role dashboard placeholders (full UI in Phase 03) | `requireRole()` |
| `admin/staff.php` | Admin-only Staff directory & creation UI | `assets/js/staff.js` -> `api/staff.php` |
| `shared/profile.php` | Shared Profile & Change Password UI for Admin & Staff | `assets/js/auth.js` -> `api/auth.php` |
| `assets/css/auth.css` | Clean Teal/Navy CSS design for auth & minimal shells | All Phase 02 HTML pages |
| `assets/js/auth.js` & `assets/js/staff.js` | Vanilla JS `Fetch API` handlers attaching `X-CSRF-Token` | `api/auth.php`, `api/staff.php` |
| `tests/phase02_auth_test.php` | Automated CLI test suite for auth, isolation & RBAC services | `AuthService`, `StaffService` |

---

## D. Complete Registration & Login Workflows (End-to-End)

### 1. Business & Admin Registration Flow
1. **Browser (`public/register.php`):** User fills Business Name, Business Type, Business Email, Admin Name, Admin Email, Password (`>= 8` chars), Confirm Password. Page embeds `<?= csrfMetaTag() ?>` and `<?= csrfField() ?>`.
2. **Vanilla JS (`assets/js/auth.js`):** Intercepts `submit`, reads `FormData`, sets `action = 'register'`, and calls `fetch('/api/auth.php', { method: 'POST', headers: { 'X-CSRF-Token': ... }, body: JSON.stringify(formData) })`.
3. **API (`api/auth.php`):** Calls `verifyCsrfToken($body, true)` -> routes to `AuthService::registerBusinessAndAdmin($body)`.
4. **Service (`services/AuthService.php`):**
   - Validates emails (`filter_var`) and password length/match.
   - Checks duplicates in `organizations` and `users`.
   - Hashes password with `password_hash($password, PASSWORD_DEFAULT)`.
   - Opens `$pdo->beginTransaction()`:
     1. `INSERT INTO organizations ...` -> gets `$orgId`
     2. `INSERT INTO organization_settings (organization_id) VALUES (:org_id)`
     3. `INSERT INTO users (organization_id, ..., role = 'admin', status = 'active')` -> gets `$adminId`
     4. `AuditLogService::record(..., 'business_registered', ...)`
   - Calls `$pdo->commit()`. (If any step fails, `$pdo->rollBack()` ensures zero orphan organizations!)
5. **Response & Redirect:** PHP returns HTTP `201` JSON `{ success: true, message: "..." }`. JS displays the green success banner and redirects to `public/login.php`.

### 2. Common Login & Role-Based Redirect Flow
1. **Browser (`public/login.php`):** User enters email + password.
2. **Vanilla JS (`assets/js/auth.js`):** Posts JSON `{ email, password, action: 'login' }` with `X-CSRF-Token` to `api/auth.php`.
3. **API -> `AuthService::login()`:**
   - Checks `login_attempts`: if `>= 5` failed attempts in last 15 minutes for that `email` or `ip_address`, returns HTTP `429 Too Many Requests`.
   - Executes prepared `SELECT ... FROM users u INNER JOIN organizations o ON o.id = u.organization_id WHERE u.email = :email LIMIT 1`.
   - Verifies password with `password_verify($password, $user['password_hash'])` and records the attempt (`1` or `0`) in `login_attempts`.
   - Checks `$user['org_status'] === 'active'` and `$user['user_status'] === 'active'` (returns HTTP `403` if deactivated!).
   - Updates `users.last_login_at = NOW()`.
   - Calls `session_regenerate_id(true)` and stores `user_id`, `organization_id`, `role`, `full_name`, `email`, `org_name` in `$_SESSION`.
   - Logs `user_login` in `activity_logs`.
4. **Role-Based Redirect:** Returns `{ success: true, data: { role, redirect_url } }` (`admin` -> `/admin/dashboard.php`, `staff` -> `/staff/dashboard.php`), and JS navigates to `res.data.redirect_url`.

---

## E. Important Code Walkthrough

### 1. Atomic Transaction in `AuthService::registerBusinessAndAdmin()` (`services/AuthService.php`)
```php
$pdo->beginTransaction();

$orgStmt = $pdo->prepare(
    "INSERT INTO organizations (name, business_type, email, phone, address, status)
     VALUES (:name, :type, :email, :phone, :address, 'active')"
);
...
$orgId = (int) $pdo->lastInsertId();

$settingsStmt = $pdo->prepare("INSERT INTO organization_settings (organization_id) VALUES (:org_id)");
$settingsStmt->execute([':org_id' => $orgId]);

$userStmt = $pdo->prepare(
    "INSERT INTO users (organization_id, full_name, email, phone, password_hash, role, status)
     VALUES (:org_id, :full_name, :email, :phone, :password_hash, 'admin', 'active')"
);
...
$pdo->commit();
```
- **Why it matters:** Either all three inserts (`organizations`, `organization_settings`, `users`) succeed together, or none are saved!

### 2. Live DB Status Check in `requireAuth()` (`includes/auth_guard.php`)
```php
$stmt = $pdo->prepare(
    "SELECT u.id, u.organization_id, u.full_name, u.email, u.role, u.status AS user_status,
            o.name AS org_name, o.status AS org_status
     FROM users u
     INNER JOIN organizations o ON o.id = u.organization_id
     WHERE u.id = :uid AND u.organization_id = :org_id
     LIMIT 1"
);
```
- **Why it matters:** *Agar Admin kisi Staff ko deactivate kar de jab woh already logged in ho, toh agle hi page click par `requireAuth()` session destroy karke usse login page par bhej deta hai!*

### 3. Cross-Org Protection in `StaffService::setStaffStatus()` (`services/StaffService.php`)
```php
$findStmt = $pdo->prepare(
    "SELECT id, status, full_name FROM users
     WHERE id = :id AND organization_id = :org_id AND role = 'staff'
     LIMIT 1"
);
$findStmt->execute([':id' => $staffId, ':org_id' => $orgId]);
```
- Notice `$orgId` comes from `currentOrgId()` (`$_SESSION['organization_id']`), NEVER from JSON `$_POST`.

---

## F. Database Explanation (Tables Used in Phase 02)

- **`organizations` & `organization_settings`:** Created together in registration (`1:1`).
- **`users`:** Stores `organization_id` (FK), unique `email`, `password_hash`, `role` (`admin`|`staff`), `status` (`active`|`inactive`), and `last_login_at`.
- **`login_attempts`:** Tracks `(email, ip_address, success, attempted_at)` using composite indexes `idx_login_attempts_email_time` and `idx_login_attempts_ip_time` for fast rate-limit checks.
- **`activity_logs`:** Records `business_registered`, `user_login`, `user_logout`, `profile_updated`, `password_changed`, `staff_created`, `staff_updated`, `staff_status_changed`, and `staff_password_reset` with sensitive keys redacted.

---

## G. Workflow Diagram (Auth & RBAC Request Gate)

```text
Browser Request (/admin/staff.php or POST /api/staff.php)
   |
   +--> startSecureSession()
   |      |-- Expired (>2h idle)? --> Destroy session --> Redirect /login.php (or 401)
   |
   +--> requireAuth()
   |      |-- Missing session OR DB status != 'active'? --> Destroy session --> Redirect / 401
   |
   +--> requireRole(['admin'])
   |      |-- role !== 'admin' (e.g., Staff)? --> HTTP 403 Access Denied!
   |
   +--> (For POST APIs) verifyCsrfToken()
   |      |-- Token mismatch? --> HTTP 403 CSRF Error!
   |
   '--> Execute Service using ONLY $_SESSION['organization_id'] & $_SESSION['user_id']
```

---

## H. Practical Example (Staff Deactivation & Cross-Org Blocking)

Suppose **Admin A** (Org #1) creates **Riya (Staff, `id = 2`)**. Riya logs in from her browser (`$_SESSION['user_id'] = 2`, `$_SESSION['organization_id'] = 1`, `$_SESSION['role'] = 'staff'`).
1. **Unauthorized Access:** Riya types `http://localhost:8000/admin/staff.php` in the URL bar. `requireRole(['admin'])` rejects her with **403 — Access Denied**.
2. **Cross-Org Attempt:** Another business's **Admin B** (Org #2) sends a crafted API request `{ action: "toggle_status", staff_id: 2, status: "inactive" }` to `api/staff.php`. Because `api/staff.php` passes `currentOrgId()` (`2`), `StaffService` checks `WHERE id = 2 AND organization_id = 2`, finds nothing, and returns **404**.
3. **Legitimate Deactivation:** Admin A clicks **Deactivate** next to Riya. Database sets `users.status = 'inactive'`. On Riya's very next click on `/staff/dashboard.php`, `requireAuth()` sees `user_status !== 'active'`, destroys her session, and redirects her to `/public/login.php` with *"Your account or organization has been deactivated."*

---

## I. Testing Instructions

### 1. Checks Actually Executed in Phase 02
| Check | Observed Result | Status |
| :--- | :--- | :---: |
| PHP runtime availability | `php` not installed on this Windows machine | **BLOCKED (PHP 8.x required)** |
| `.env` presence | `.env` not created yet (`.env.example` ready) | **BLOCKED (Student setup needed)** |
| Phase 02 file inventory | All 25 PHP/JS/CSS files present & verified | **PASS** |
| Guard & CSRF static audit | Verified `requireAuth`, `requireRole`, and `verifyCsrfToken` on all protected endpoints & pages | **PASS** |

### 2. Full Test Procedure Once PHP 8.x & MySQL `.env` Are Ready
1. **Run PHP syntax checks & automated Phase 02 CLI tests:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
   php tests\phase02_auth_test.php
   ```
2. **Run local server & browser test matrix (`php -S localhost:8000`):**
   - **Valid Registration:** Register Business A + Admin A at `/public/register.php` -> verify redirect to `/public/login.php`.
   - **Duplicate Registration:** Try registering the same email again -> confirm `409` error banner.
   - **Invalid Login & Rate Limit:** Enter wrong password -> confirm `401`; after 5 failures -> confirm `429` cooldown message.
   - **Valid Admin Login & Direct URL Test:** Log in as Admin A -> lands on `/admin/dashboard.php`. Try opening `/staff/dashboard.php` -> confirm `403`.
   - **Staff Creation, Login & RBAC:** In `/admin/staff.php`, create Staff A. Logout (`POST /public/logout.php`), log in as Staff A -> lands on `/staff/dashboard.php`. Try opening `/admin/dashboard.php` or `/admin/staff.php` -> confirm `403`.
   - **Deactivated Account:** Deactivate Staff A as Admin A -> confirm Staff A's login fails (`403`) and active session terminates immediately.
   - **Cross-Org Isolation:** Register Org B + Admin B and run `tests/phase02_auth_test.php` (or craft request) to confirm Admin B cannot access Org A staff.

---

## J. Security Explanation

- **Password Storage:** `password_hash(..., PASSWORD_DEFAULT)` + `password_needs_rehash()`.
- **SQL Injection:** 100% PDO prepared statements (`ATTR_EMULATE_PREPARES => false`).
- **XSS:** Every echoed string passes through `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), and JS uses `textContent` / `escapeHtml()`.
- **CSRF:** Per-session 256-bit `random_bytes(32)` token verified with timing-safe `hash_equals()`.
- **Logout Safety:** Logout requires `POST` + valid CSRF token (so an external `<img src="/public/logout.php">` cannot force-logout a user!).
- **Credential Hygiene:** `AuditLogService` redacts `password`, `password_hash`, and tokens before saving JSON logs.

---

## K. Viva Preparation (14 Key Questions)

1. **Q: Why use `password_hash()` instead of `MD5` or `SHA256`?**  
   **A:** MD5/SHA256 are fast unsalted hashes vulnerable to rainbow tables and GPU cracking. `password_hash()` uses slow adaptive `bcrypt` with a unique per-user random salt.
2. **Q: What is Session Fixation and how did you stop it?**  
   **A:** An attacker fixes a victim's session ID before login. Calling `session_regenerate_id(true)` after successful authentication issues a fresh ID and invalidates the old one.
3. **Q: Why does `public/logout.php` require `POST` + CSRF token instead of a plain `GET` link?**  
   **A:** A `GET` logout URL can be triggered silently by an external image tag (`<img src="...">`) — known as Logout CSRF. Requiring `POST` + CSRF blocks that.
4. **Q: Why does `requireAuth()` query `users.status` in MySQL on every protected request?**  
   **A:** Sessions live in PHP until they expire; checking MySQL ensures that if an Admin deactivates a Staff member, their active session is terminated immediately on the next request.
5. **Q: How does `AuthService::registerBusinessAndAdmin()` prevent half-created organizations?**  
   **A:** It wraps `organizations`, `organization_settings`, `users`, and `activity_logs` inserts inside `beginTransaction()` and `commit()`, calling `rollBack()` if any error occurs.
6. **Q: Why is `HttpOnly` set on the session cookie?**  
   **A:** It prevents client-side JavaScript (`document.cookie`) from reading the session cookie, mitigating session theft if an XSS bug ever occurred.
7. **Q: What does `SameSite=Lax` protect against?**  
   **A:** It instructs browsers not to send the session cookie on cross-site background `POST` requests, adding browser-level CSRF defense.
8. **Q: How does your login rate limiter work?**  
   **A:** `AuthService::login()` counts failed attempts (`success = 0`) in `login_attempts` over the last 15 minutes matching the email or client IP, returning HTTP `429` once `>= 5` failures occur.
9. **Q: Why must RBAC never rely only on hiding HTML buttons?**  
   **A:** Users can type URLs directly or send `fetch()`/`curl` requests to `api/staff.php`. Server-side `requireRole(['admin'])` enforces permissions before any logic runs.
10. **Q: How do you prevent Cross-Organization IDOR attacks?**  
    **A:** Every service method uses `$orgId = currentOrgId()` (from `$_SESSION`), never trusting client-provided `organization_id`, and includes `AND organization_id = :org_id` in every SQL `SELECT`/`UPDATE`.
11. **Q: Why does `AuditLogService` redact keys like `password` and `new_password`?**  
    **A:** Audit logs are viewable by Admins; storing raw or even temporary passwords in `activity_logs` would create a severe credential leak.
12. **Q: Why use `hash_equals()` instead of `===` when checking CSRF tokens?**  
    **A:** `hash_equals()` runs in constant time regardless of where strings differ, preventing timing side-channel attacks.
13. **Q: Why can Staff not self-register on `public/register.php`?**  
    **A:** Allowing public users to pick an organization and register as Staff would let strangers join any company's private workspace. Staff accounts must be provisioned by that organization's Admin.
14. **Q: How does `appBasePath()` make StockWise portable?**  
    **A:** It dynamically calculates whether StockWise sits at `/` (PHP built-in server) or `/StockWise/` (XAMPP `htdocs`), so links and redirects never break.

---

## L. Student Learning Checklist & Exercises

### Checklist Before Proceeding to Phase 03
- [ ] I understand `password_hash()`, `password_verify()`, and `session_regenerate_id(true)`.
- [ ] I can trace every step from `public/register.php` -> `assets/js/auth.js` -> `api/auth.php` -> `AuthService` -> MySQL -> `login.php`.
- [ ] I understand why `requireAuth()`, `requireRole()`, and `verifyCsrfToken()` must execute on the server.
- [ ] I have run `tests/phase02_auth_test.php` and browser tests once PHP 8.x and `.env` are configured.

### 3 Small Practical Exercises for You
1. **Hash Inspection:** After registering an organization, run `SELECT id, email, role, LEFT(password_hash, 15) FROM users;` in MySQL Workbench and observe how `$2y$10$...` looks.
2. **Audit Log Check:** Run `SELECT action, entity_type, new_values, created_at FROM activity_logs ORDER BY id DESC LIMIT 10;` after logging in and creating a Staff user.
3. **CSRF Test:** In browser DevTools, temporarily tamper with the `<meta name="csrf-token">` value and submit the Login form — observe HTTP `403` rejecting the forged token!

---

## M. Limitations and Next Phase

- **Current Environment Blockers:** PHP 8.x is not yet installed and `.env` is not yet configured locally, so runtime execution of `phase02_auth_test.php` and browser testing remain pending student setup.
- **Minimal UI Scope:** `public/index.php`, `admin/dashboard.php`, and `staff/dashboard.php` are intentionally minimal placeholders in Phase 02.
- **Next Phase Objective (Phase 03 — Professional UI and Role-Based Dashboards):**
  - Build the complete CSS design system (Teal + Dark Navy, Light/Dark themes), shared collapsible sidebar/topbar layout partials, Vanilla JS UI/Charts library, SaaS landing page, and live MySQL-driven Admin & Staff Dashboards!
