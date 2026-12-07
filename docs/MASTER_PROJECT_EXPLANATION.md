# MASTER_PROJECT_EXPLANATION.md — Learn StockWise From Scratch

This guide teaches you the entire **StockWise** codebase from the ground up — folder by folder, file by file, module by module, and request by request — so you can understand and defend every single line in your college viva.

---

## 1. Recommended Study Sequence (How to Read This Project)

Follow this exact 7-step order so concepts build naturally:
1. **Configuration & Database (`config/`, `database/`):** Learn how `.env` loads and how `Database::getConnection()` creates a hardened MySQL 8.0 PDO connection (`schema.sql`).
2. **Security Foundation (`includes/`):** Understand sessions, CSRF tokens, `e()` escaping, and `requireAuth()` / `requireRole()`.
3. **Authentication Flow (`public/`, `api/auth.php`, `services/AuthService.php`):** Trace registration, login, and role-based dashboard redirect.
4. **App Shell (`includes/layout_*.php`, `assets/css/`, `assets/js/api.js`, `assets/js/ui.js`):** See how every page shares one dark-navy sidebar, topbar bell, modal system, and Fetch wrapper.
5. **Core Operational Modules (`InventoryService` -> `PurchaseService` -> `SaleService`):** Follow how stock moves atomically with WAC and `unit_cost_snapshot`.
6. **Asset Lifecycle (`AssetService` -> `MaintenanceService`):** Trace single-custodian locking (`active_asset_guard`) and servicing sync.
7. **Intelligence, Analytics & Audit (`AlertService`, `AnalyticsService`, `AuditLogService`, `SettingsService`):** Understand deterministic alerts, Canvas/SVG charts, CSV sanitization, and audit logs.

---

## 2. Folder-by-Folder & File-by-File Breakdown

### `config/` — Environment & Database Bootstrap
- **`config/app.php`**: Parses `.env` into `$_ENV` using built-in `file()` + `explode()`, defines `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_TIMEZONE` (`Asia/Kolkata`), `APP_URL`, and disables raw browser error leaks (`ini_set('display_errors', APP_DEBUG ? '1' : '0')`).
- **`config/database.php`**: Singleton `Database::getConnection()` + `getDB()`. Sets `PDO::ATTR_EMULATE_PREPARES => false` (real MySQL prepared statements), `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `utf8mb4_unicode_ci`, and strict SQL mode (`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`).

### `includes/` — Shared Guards, Helpers & Layout Shell
- **`includes/session.php`**: Configures `STOCKWISE_SESSID` with `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `Secure` when HTTPS is active, and a `7200s` (2-hour) inactivity timeout.
- **`includes/csrf.php`**: Generates a 32-byte (`bin2hex(random_bytes(32))`) per-session token and validates `POST` bodies or `X-CSRF-Token` headers with timing-safe `hash_equals()`.
- **`includes/auth_guard.php`**: Provides `requireAuth()` (re-checks `users.status = 'active'` and `organizations.status = 'active'` in MySQL on every request so deactivated users are kicked immediately) and `requireRole(['admin'])` (`403` for unauthorized roles).
- **`includes/helpers.php`**: Provides `e()` (XSS escaping), `appUrl()` (dynamic subfolder path detection so `http://localhost/StockWise/` and `http://localhost:8000/` both work), `jsonResponse()`, `getJsonInput()`, `cleanString()`, and `isValidEmail()`.
- **`includes/icons.php`**: Zero-dependency inline `<svg>` icon registry (`sw_icon()`).
- **`includes/layout_header.php`, `layout_sidebar.php`, `layout_footer.php`**: Unified SaaS shell with skip-to-content accessibility link, collapsible navy sidebar, live notification bell (`#notifCenterAnchor`), profile dropdown, reusable modal/toast containers, and script injection.

### `services/` — All Business Logic & Database Transactions (12 Files)
- **`AuthService.php`**: Atomic registration (`organizations` + `organization_settings` + initial `admin` user), login rate limiting (`login_attempts`), `password_verify()`, `session_regenerate_id(true)`, profile/password updates.
- **`StaffService.php`**: Admin-only Staff CRUD + active/inactive toggling within `$_SESSION['organization_id']`.
- **`InventoryService.php`**: Categories, products, org-unique SKUs, batch/expiry tracking, and **single source of truth** `applyStockMovement()` using `SELECT ... FOR UPDATE` row locking + `CHECK (current_stock >= 0)`.
- **`PurchaseService.php`**: Supplier CRUD + multi-item purchases that call `InventoryService::applyStockMovement('purchase_in', ..., $pdo)` inside one shared PDO transaction to increment stock and update **Weighted Average Cost (WAC)** cleanly.
- **`SaleService.php`**: Customer CRUD + multi-item POS sales with server-side price/discount/tax math, duplicate `submit_token` protection, `unit_cost_snapshot` for immutable gross profit, sequential `INV-YYYYMM-XXXX`, and validated sales returns (`RET-YYYYMM-XXXX`).
- **`AssetService.php`**: Asset categories, unique `asset_code`, warranty filters, transactional `assignAsset()`, `transferAsset()`, `returnAsset()`, `retireAsset()`, and `listMyAssignedAssets()`.
- **`MaintenanceService.php`**: Preventive/repair tickets, vendor expenses, `next_service_date`, automatic `under_maintenance`/`available` asset state sync, and Staff issue reporting.
- **`AlertService.php`**: Deterministic rule engine for low/out-of-stock, batch expiry, dead-stock, overstock, sales-velocity restock recommendations (with zero-sales fallback), warranty/maintenance alerts, `alert_key` deduplication, and threshold updates.
- **`AnalyticsService.php`**: Admin-only daily/monthly/yearly revenue & profit trends, valuation, best/slow/dead stock, supplier spend, asset utilization, maintenance expenses, div-by-zero guards, and spreadsheet-formula-safe CSV exports (`sanitizeCsvCell()`).
- **`AuditLogService.php`**: Appends immutable `activity_logs` rows while replacing secrets (`password`, `_csrf_token`, etc.) with `[REDACTED]`; queries logs with Admin org-wide vs Staff self-only isolation.
- **`SettingsService.php`**: Organization profile, currency, default theme updates, and persistent user theme saving.
- **`DashboardService.php`**: Aggregates live KPIs, recent activity, and syncs deduplicated alerts for Admin & Staff dashboards.

### `api/`, `public/`, `admin/`, `staff/`, `shared/`, `assets/`
- **`public/` (`index.php`, `login.php`, `register.php`, `logout.php`)**: Public entry & authentication pages.
- **`admin/` (13 pages) & `staff/` (6 pages)**: Thin role-guarded controllers (`requireRole`) that render shared or role-specific views and pass API URLs via `data-*` attributes.
- **`shared/` (6 files)**: Reusable views (`inventory_view.php`, `sales_view.php`, `alerts_view.php`, `logs_view.php`, `profile.php`, `invoice_print.php`) protected against direct URL access when included partials.
- **`api/` (14 files)**: Stateless JSON/CSV endpoints calling `requireAuth`/`requireRole`, `verifyCsrfToken`, and delegating to `services/`.
- **`assets/css/` (6 files)**: Tokenized design system (`tokens.css` light/dark variables, `base.css`, `layout.css`, `components.css`, `landing.css`, `auth.css`).
- **`assets/js/` (12 files)**: `api.js` (Fetch wrapper auto-attaching `X-CSRF-Token`), `ui.js` (modals, toasts, theme persistence, bell sync, global search), and module controllers (`auth.js`, `dashboard.js`, `staff.js`, `inventory.js`, `purchases.js`, `sales.js`, `assets.js`, `alerts.js`, `analytics.js`, `logs_settings.js`).

---

## 3. Request-by-Request Lifecycle Walkthrough (Example: Recording a POS Sale)

1. **Page Load (`staff/pos_sales.php` -> `shared/sales_view.php`):**
   - `requireRole(['staff'])` checks session, DB active status, and role.
   - `layout_header.php` injects `<meta name="csrf-token" content="...">` and loads `api.js`, `ui.js`, and `sales.js`.
2. **User Clicks "Complete Sale" (`assets/js/sales.js` -> `assets/js/api.js`):**
   - `StockWiseAPI.post('/api/sales.php', { action: 'create_sale', submit_token, items: [...] })` automatically adds `'X-CSRF-Token'` from the `<meta>` tag.
3. **API Gatekeeper (`api/sales.php`):**
   - Calls `requireAuth(true)` and `verifyCsrfToken($body, true)`.
   - Reads `$orgId = currentOrgId()` and `$userId = currentUserId()` **from `$_SESSION`**, never from browser JSON!
4. **Transaction & Lock (`services/SaleService.php` -> `services/InventoryService.php`):**
   - Checks `submit_token` uniqueness (`409` on double-submit).
   - Starts `$pdo->beginTransaction()`.
   - Loops through items calling `InventoryService::applyStockMovement($orgId, $userId, $pid, 'sale_out', $qty, ..., $pdo)`.
   - Inside `applyStockMovement()`, `SELECT ... FROM products ... FOR UPDATE` locks the product row; if `current_stock - qty < 0`, throws/returns `400` and `SaleService` executes `$pdo->rollBack()` so partial cart deductions never persist!
   - Snapshots `weighted_avg_cost` into `sale_items.unit_cost_snapshot`, calculates `gross_profit` server-side, logs to `activity_logs`, commits transaction, and returns `201` JSON with invoice number.

---

## 4. Key Code Excerpts to Remember for Viva

1. **Multi-Tenant Prepared Statement (`services/InventoryService.php`):**
   - Always includes `WHERE organization_id = :org_id` using session `$orgId` and `PDO::ATTR_EMULATE_PREPARES => false`.
2. **Single Active Asset DB Guard (`database/schema.sql`, line 579):**
   ```sql
   active_asset_guard BIGINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, asset_id, NULL)) STORED,
   CONSTRAINT uq_one_active_assignment UNIQUE (active_asset_guard)
   ```
   Allows unlimited returned assignments (`NULL`) while blocking concurrent active assignments at the MySQL engine level.
3. **CSV Formula Injection Neutralizer (`services/AnalyticsService.php`):**
   ```php
   if (preg_match('/^[\t ]*[=+\-@]/', $str) === 1 || $str[0] === "\t") {
       return "'" . $str;
   }
   ```
   Neutralizes `=SUM(...)`, `+cmd`, `-2+3`, `@SUM`, and tab triggers before streaming CSV rows.
