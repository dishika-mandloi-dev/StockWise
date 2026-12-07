# StockWise — Master Test Case Specification

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Supported Versions:** PHP 8.1+ (PDO `pdo_mysql`), MySQL 8.0.x (`InnoDB`, `utf8mb4`)  
**Status Note:** Static code & guard audits executed; runtime execution in XAMPP PHP + `.env` marked **Pending Student Execution** (never fabricated).

---

## 1. Functional Test Cases (End-to-End Coverage)

| ID | Module | Test Scenario | Expected Result | Automated Script / Manual |
| :--- | :--- | :--- | :--- | :--- |
| **TC-01** | Registration | Register new Business + initial Admin | Atomic `organizations`, `organization_settings`, and active `admin` user created (`201`) | `tests/phase02_auth_test.php` |
| **TC-02** | Login & Rate Limit | Login with valid credentials vs 5+ invalid passwords | Valid redirects by role; repeated bad logins trigger lockout/rate limit | `tests/phase02_auth_test.php` |
| **TC-03** | RBAC Guards | Staff navigates to `/admin/products.php`, `/admin/reports.php`, `/admin/logs.php`, `/admin/settings.php` | HTTP `403 Forbidden`; confidential purchase prices & profits never returned in API | `api/*.php` & `admin/*.php` |
| **TC-04** | Multi-Tenancy | Org B user requests Org A product, sale, asset, notification, or audit log ID | HTTP `404` / empty result; zero cross-tenant leakage | Phases `04–11` test scripts |
| **TC-05** | Products & SKU | Create duplicate SKU in same org vs same SKU in Org B | Same org blocked (`409`); Org B allowed | `tests/phase04_inventory_test.php` |
| **TC-06** | Inventory Concurrency | Stock-out exceeding `current_stock`; multi-item sale failure | Transaction rolled back (`400`); `current_stock >= 0` enforced in PHP + SQL `CHECK` | `phase04`, `phase06`, `phase11` |
| **TC-07** | Suppliers & Purchases | Confirm multi-item purchase; verify stock + WAC update + dues | Stock increments **once**; WAC recalculated accurately; partial payment balance tracked | `tests/phase05_purchase_test.php` |
| **TC-08** | Sales & Billing | Walk-in & customer POS sale; duplicate `submit_token` | Sequential `INV-YYYYMM-XXXX`; historical `unit_cost_snapshot` saved; duplicate blocked (`409`) | `tests/phase06_sale_test.php` |
| **TC-09** | Sales Returns | Over-return (`qty > sold - returned`) vs valid restocked return | Over-return rejected (`422`); valid return creates `RET-YYYYMM-XXXX` and restores stock | `tests/phase06_sale_test.php` |
| **TC-10** | Asset Lifecycle | Assign -> duplicate assign -> transfer -> Staff report issue -> return damaged -> repair -> retire | `409` duplicate assign prevented (`active_asset_guard`); `400` retire while assigned; history preserved | `tests/phase07_asset_test.php` |
| **TC-11** | Maintenance | Start & complete maintenance ticket (`in_progress` -> `completed`) | Asset automatically moves `under_maintenance` -> `available`; expense recorded | `tests/phase07_asset_test.php` |
| **TC-12** | Smart Alerts & Deduplication | Evaluate low/out stock, batch expiry, dead stock, overstock, restock + 3x sync | Exact boundaries flagged; zero-sales fallback works; passes 2 & 3 insert `0` duplicates | `tests/phase08_alerts_test.php` |
| **TC-13** | Analytics & CSV | Empty dataset, bad dates (`2026-02-30`), revenue/profit/inventory/maint separation, CSV `=SUM(1+1)` | Div-by-zero avoided; `422` bad dates; `sanitizeCsvCell()` prefixes `'` (`'=SUM(1+1)`) | `tests/phase09_analytics_test.php` |
| **TC-14** | Activity Logs & Themes | Secret key redaction, Staff self-only logs, Admin org settings, user theme persistence | Secrets become `[REDACTED]`; Staff omits JSON snapshots; theme saved in MySQL `users` | `tests/phase10_refinement_test.php` |
| **TC-15** | Mobile Responsiveness | Resize browser to `375x812` across Dashboard, POS, Assets, Alerts, Reports | Sidebar collapses into mobile drawer, `.form-grid-3` stacks cleanly, tables scroll horizontally | Manual Browser Check |

---

## 2. Security Audit Checklist

| Attack Vector | Defense Implemented | Verification Status |
| :--- | :--- | :--- |
| **SQL Injection** | `PDO::ATTR_EMULATE_PREPARES => false` + named prepared statements across all services | Static scan + `phase11_security_and_regression_test.php` |
| **Stored/Reflected XSS** | `e()` (`htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`) in PHP + `UI.escapeHtml()` in JS | Static scan + `phase11_security_and_regression_test.php` |
| **CSRF** | `csrfField()` / `X-CSRF-Token` verified via `hash_equals` in `verifyCsrfToken()` on all state-changing POSTs | Verified across `public/logout.php` & all POST `api/*.php` |
| **Session Hijacking / Fixation** | `session_regenerate_id(true)` on login, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, 2h idle timeout | Verified in `includes/session.php` & `services/AuthService.php` |
| **Unauthorized Direct Access** | `requireAuth()` / `requireRole()` on all Admin/Staff/API pages + `403` guard on `shared/*_view.php` | Verified via PowerShell audit |
| **IDOR & Cross-Org Access** | Every query scopes by `$_SESSION['organization_id']`; client `organization_id` ignored | Verified across `services/*.php` |
| **Weak Passwords** | `password_hash(..., PASSWORD_DEFAULT)` + `password_verify()` + min 8 chars validation | Verified in `AuthService.php` & `phase11` test |
| **Config & File Exposure** | `.gitignore` excludes `.env`; `.htaccess` blocks `.env`, `.sql`, `.md`, `config/`, `services/`, `includes/`, `tests/` | Verified in `.gitignore` & `.htaccess` |
| **CSV Formula Injection** | `AnalyticsService::sanitizeCsvCell()` neutralizes `=`, `+`, `-`, `@`, `\t` triggers | Verified in `tests/phase09_analytics_test.php` |
| **Duplicate / Concurrent Ops** | `submit_token` guard on sales, `active_asset_guard` unique constraint, `SELECT ... FOR UPDATE` row locks | Verified in `InventoryService`, `SaleService`, `AssetService` |
