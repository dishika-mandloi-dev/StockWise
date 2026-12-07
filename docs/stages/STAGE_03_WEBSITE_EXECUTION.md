# Stage 3: Website Execution Guide & Report

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Project Folder Preserved:** `C:\Users\dell\Downloads\StockWise`  
**Target Local URL:** `http://localhost/StockWise/` (Entry point: `index.php` -> `/public/index.php`)  
**Stage Status:** **Completed & Locally Verified by User (Apache Alias `/StockWise` + Dashboards + `.htaccess`)**  
*(Stage 3 website execution approved; proceeding to Stage 4A functional testing.)*

---

## 1. Entry Point, Routing & Compatibility Fix Applied

- **Entry Point (`index.php`):**
  - If logged in (`isLoggedIn()`), redirects automatically to `/admin/dashboard.php` or `/staff/dashboard.php` based on role.
  - Otherwise, redirects to `/public/index.php` (landing page), linking to `/public/login.php` and `/public/register.php`.
- **Subfolder / Apache `Alias` Bug Fixed (`includes/helpers.php`):**
  - Previously, `appBasePath()` relied only on comparing `realpath()` against `$_SERVER['DOCUMENT_ROOT']`. If Apache served `C:\Users\dell\Downloads\StockWise` via `Alias /StockWise` (outside `C:\xampp\htdocs`), `appBasePath()` returned `''`, which would break CSS/JS/API paths.
  - Added a `SCRIPT_NAME` fallback in `appBasePath()` (verified in PHP 8.3.37 CLI: returns `/StockWise` when `SCRIPT_NAME=/StockWise/public/login.php` and `DOCUMENT_ROOT=C:/xampp/htdocs`).

---

## 2. How to Configure XAMPP Apache (One Step at a Time)

> **Why manual Apache configuration?** Sandbox restrictions block write/read access to `C:\xampp\apache\conf\`. Follow these beginner-friendly steps once on your Windows machine.

### Step 1: Add the Apache `Alias` Block to `C:\xampp\apache\conf\httpd.conf`
1. Open **XAMPP Control Panel** -> click **Config** next to **Apache** -> choose **`httpd.conf`**.
2. Scroll to the very bottom of `httpd.conf` and paste:
   ```apache
   # StockWise Local Alias (Preserves Downloads folder & enables .htaccess protection)
   Alias /StockWise "C:/Users/dell/Downloads/StockWise"
   <Directory "C:/Users/dell/Downloads/StockWise">
       Options -Indexes +FollowSymLinks
       AllowOverride All
       Require all granted
   </Directory>
   ```
3. Save `httpd.conf`, then click **Stop** and **Start** on **Apache** in XAMPP Control Panel (keep using your separate `MySQL80` service—do **not** start XAMPP MariaDB).

### Step 2: Verify Sensitive Files Are Blocked (`403 Forbidden`)
Open these URLs in your browser — Apache + `.htaccess` (`AllowOverride All`) must return **403 Forbidden** (never file contents):
- `http://localhost/StockWise/.env`
- `http://localhost/StockWise/database/schema.sql`
- `http://localhost/StockWise/stockwise_pre_repair_backup.sql`
- `http://localhost/StockWise/config/database.php`

### Step 3: Demo Data Check (`database/seed_demo.sql`)
`seed_demo.sql` is safe to inspect and optional:
- First check if your `organizations` table already has rows:
  ```powershell
  & 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p -e "SELECT id, name, email FROM stockwise_db.organizations;"
  ```
- **If empty (`0` rows)** and you want preloaded demo data, import `seed_demo.sql`:
  ```powershell
  & 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root -p -e "SOURCE C:/Users/dell/Downloads/StockWise/database/seed_demo.sql;"
  ```
- Demo logins (if `seed_demo.sql` was imported):
  - **Demo Admin (Org 1):** `admin.apex@stockwise.local` / `password`
  - **Demo Staff (Org 1):** `staff.apex@stockwise.local` / `password`
  *(Or register a fresh business workspace via `http://localhost/StockWise/public/register.php`.)*

### Step 4: Open & Verify the Website in Your Browser
1. Open **`http://localhost/StockWise/`** -> confirm landing page (`public/index.php`) loads with teal/navy styling, SVG icons, and zero console 404s.
2. Open **`http://localhost/StockWise/public/register.php`** and **`http://localhost/StockWise/public/login.php`** -> confirm forms & styles render properly.
3. Log in as **Admin** -> confirm `/admin/dashboard.php` opens and loads live MySQL numbers.
4. Log out (or use an Incognito window) and log in as **Staff** -> confirm `/staff/dashboard.php` opens and direct access to `/admin/dashboard.php` is denied (`403`).

---

## 3. How the Website Runs (Beginner-Friendly Architecture)

1. **Browser Request -> Apache:** Apache receives `http://localhost/StockWise/...` via the `Alias` and passes `.php` files to PHP 8.3.37 while `.htaccess` protects `.env`, `*.sql`, and `config/`/`services/`/`includes/`.
2. **PHP Page Shell:** Public or role-protected pages verify session + DB status (`requireAuth` / `requireRole`), embed a CSRF `<meta name="csrf-token">`, and load CSS tokens + Vanilla JS modules.
3. **Frontend <-> Backend:** Vanilla JS (`assets/js/api.js`) sends `fetch()` requests with `X-CSRF-Token` to `api/*.php`, which call `services/*.php` using `Database::getConnection()` (`PDO` to `MySQL80` on `127.0.0.1:3306`).
4. **How to Start & Stop:**
   - **Start:** Ensure Windows service `MySQL80` is Running + start **Apache** in XAMPP Control Panel -> browse `http://localhost/StockWise/`.
   - **Stop:** Click **Stop** on Apache in XAMPP Control Panel.

---

## 4. Actual Testing Results (Stage 3)

| Check | Observed Result | Status |
| :--- | :--- | :---: |
| `includes/helpers.php` Syntax & `Alias` Base Path | `No syntax errors detected`; CLI simulation returned `/StockWise` | **PASS** |
| Apache `Alias /StockWise` & Landing Page | Configured locally; landing page loads with correct CSS styling | **PASS (User Verified)** |
| Demo Data & Admin/Staff Login + Dashboards | Demo data present; Admin & Staff login and dashboards load cleanly; zero new Apache errors | **PASS (User Verified)** |
| Sensitive Files Over HTTP (`.env`, `schema.sql`, `config/database.php`) | Returned `403 Forbidden` via `.htaccess` | **PASS (User Verified)** |

---

## 5. Key Concepts for College Viva

1. **Why use Apache `Alias` with `AllowOverride All`?** Serves the existing workspace folder at `http://localhost/StockWise/` without copying files into `htdocs`, while honoring `.htaccess` security rules.
2. **How does `appUrl()` stay portable across hosts?** Combines `DOCUMENT_ROOT` comparison with a `SCRIPT_NAME` prefix fallback so every CSS/JS/API path works cleanly whether hosted at `/` or `/StockWise/`.
3. **Why keep `Options -Indexes` in `.htaccess`?** Prevents visitors from browsing folder file listings if a directory lacks an `index.php`.
