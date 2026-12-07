# StockWise — Installation, Migration, Deployment & Troubleshooting Guide

**Supported Stack:**
- **PHP:** 8.1, 8.2, or 8.3 (with `pdo_mysql`, `mbstring`, `openssl`, `json`, `session` extensions enabled)
- **Database:** Actual **MySQL 8.0.x** (`InnoDB`, `utf8mb4_unicode_ci`) — *Verified locally: MySQL Community Server `8.0.46` Win64*
- **Web Server:** Apache 2.4+ (`mod_rewrite`, `mod_headers` enabled) or PHP built-in dev server for local testing

---

## 1. Windows Installation Guide (XAMPP)

1. Download and install **XAMPP (PHP 8.2+)** into `C:\xampp` (or ensure `php.exe` is in your system `PATH`).
2. Place the `StockWise` project folder at `C:\xampp\htdocs\StockWise` (or keep it at your workspace path and create an Apache VirtualHost / run PHP dev server).
3. Ensure **MySQL 8.0** is running (`MySQL80` Windows service or XAMPP MySQL — note: avoid running two MySQL instances on port `3306` simultaneously).
4. Open `C:\xampp\php\php.ini` and verify `extension=pdo_mysql` and `extension=mbstring` are uncommented (`;` removed).

---

## 2. Secure Configuration Instructions (`.env`)

1. Copy `.env.example` to `.env` in the project root (`StockWise/.env`). Never commit `.env` to Git (already listed in `.gitignore`).
2. Edit `.env` with your local/staging values:
   ```ini
   APP_NAME="StockWise"
   APP_ENV=production
   APP_DEBUG=false
   APP_TIMEZONE=Asia/Kolkata
   APP_URL=http://localhost/StockWise

   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=stockwise_db
   DB_USER=stockwise_app
   DB_PASS=USE_A_STRONG_PASSWORD_HERE
   DB_CHARSET=utf8mb4
   ```
3. **Least-Privilege DB User (Recommended for Production):** Create a dedicated MySQL user instead of `root`:
   ```sql
   CREATE USER 'stockwise_app'@'localhost' IDENTIFIED BY 'StrongRandomPass!2026';
   GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON stockwise_db.* TO 'stockwise_app'@'localhost';
   FLUSH PRIVILEGES;
   ```

---

## 3. Database Setup & Versioned Migration Guide

Run these scripts **in order** using MySQL CLI (`C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe -u root -p`):

```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -u root -p < database\schema.sql
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -u root -p < database\migrations\002_phase08_alert_thresholds.sql
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -u root -p < database\migrations\003_phase09_analytics_views.sql
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -u root -p < database\migrations\004_phase10_performance_indexes.sql
```
*(Optional demo seed data: `< database\seed_demo.sql` — never import demo seed data onto a live production database!)*

Verify applied migrations:
```sql
USE stockwise_db;
SELECT version, description, applied_at FROM schema_migrations ORDER BY id;
```

---

## 4. Local Execution & Automated Test Verification

### Option A: XAMPP Apache
1. Start **Apache** in XAMPP Control Panel.
2. Open `http://localhost/StockWise/public/index.php`.

### Option B: PHP Built-in Dev Server (Quick Local Testing)
```powershell
cd C:\Users\dell\Downloads\StockWise
C:\xampp\php\php.exe -S localhost:8000
```
Then open `http://localhost:8000/public/index.php`.

### Running All Syntax & Regression Suites
```powershell
powershell -ExecutionPolicy Bypass -File tests\run_all_tests.ps1
```

---

## 5. Deployment Preparation Guide (PHP / MySQL Hosting)

Before uploading to any PHP 8.1+ / MySQL 8.0 hosting provider (only when you decide to deploy):
1. Set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://yourdomain.com` in `.env`.
2. Ensure HTTPS is enabled on the domain so `includes/session.php` automatically marks `STOCKWISE_SESSID` cookies with `Secure`.
3. Verify `.htaccess` is active (`AllowOverride All` on Apache) so `.env`, `database/`, `config/`, `services/`, `includes/`, `tests/`, and `docs/phases/` return `403 Forbidden` to direct HTTP requests.
4. Remove or restrict `tests/` and `database/seed_demo.sql` from public web roots on live production servers.

---

## 6. Database Backup & Recovery

### Consistent Hot Backup (InnoDB)
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe' -u root -p --single-transaction --routines --triggers --events stockwise_db > stockwise_backup_$(Get-Date -Format 'yyyyMMdd_HHmm').sql
```
*(Note: `--single-transaction` ensures a consistent snapshot without locking InnoDB reads, and `--routines --triggers` preserves `sp_get_restock_recommendations` and audit triggers.)*

### Recovery / Restore
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -u root -p stockwise_db < stockwise_backup_YYYYMMDD_HHMM.sql
```

---

## 7. Troubleshooting Guide

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| `Unable to connect to the database` | Missing `.env`, wrong `DB_PASS`, or MySQL service stopped | Verify `.env` credentials and start `MySQL80` service |
| XAMPP MySQL fails to start on port `3306` | Standalone `MySQL80` already holds port `3306` | Use standalone `MySQL80` (`127.0.0.1:3306`) with Apache only, or change XAMPP MySQL port |
| `419` / `Invalid CSRF token` on POST | Stale browser tab after session expiry or `http`/`https` mismatch | Refresh the page to obtain a fresh `<meta name="csrf-token">` |
| Broken CSS / JS paths (`/assets/...`) | `APP_URL` mismatch or `mod_rewrite` disabled | Confirm `appBasePath()` in `includes/helpers.php` and Apache `DocumentRoot` |
| Missing `warranty_alert_days` column / analytics view | Migrations `002`–`004` not yet imported | Run migrations `002`, `003`, `004` in order |
