# Phase 03: Professional UI and Role-Based Dashboards — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 03 (SaaS Design System, Shared Layout & Live Dashboards)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 03 — Professional UI and Role-Based Dashboards
- **Purpose of This Phase:** Phase 02 gave us secure authentication, but the pages looked minimal. *Ab humein ek real SaaS business application jaisa look aur reusable layout banana hai* — without using Bootstrap, Tailwind, jQuery, or React! Phase 03 builds our pure CSS3 Design System, shared collapsible sidebar/topbar layout, Vanilla JS UI kit (modals, toasts, theme toggle, loading/empty/error states), and real MySQL-driven **Admin Dashboard** and **Staff Dashboard**.
- **Problems Solved:**
  1. **Zero UI Duplication:** Admin and Staff share `layout_header.php`, `layout_sidebar.php`, `layout_footer.php`, `tokens.css`, `base.css`, `layout.css`, `components.css`, `api.js`, and `ui.js`.
  2. **Honest Empty & Upcoming States:** Instead of faking dummy sales numbers or putting broken links in the sidebar, dashboards query real MySQL tables (`0` when empty) and clearly badge upcoming modules (`Ph 04`–`Ph 10`).
  3. **Better UX Without Native Browser Popups:** Replaced `window.prompt()` in Staff management with accessible HTML/CSS modal dialogs and confirmation modals (`StockWiseUI.openModal`, `confirmDialog`).
  4. **Mobile & Tablet Usability:** Sidebar converts smoothly into an off-canvas drawer below `960px` with keyboard `Escape` support.
- **Features Completed:**
  - Professional Public Landing Page (`public/index.php`) and refined `login.php` / `register.php`.
  - Complete CSS3 Design System with Light & Dark Theme CSS variables.
  - Inline SVG Icon System (`includes/icons.php`) with 20 crisp icons.
  - Reusable App Shell (Dark Navy collapsible sidebar, sticky Topbar, quick search filter, notification dropdown, profile dropdown, CSRF-protected logout).
  - Database-driven `DashboardService.php`, `api/dashboard.php`, and `assets/js/dashboard.js` enforcing strict Admin vs Staff confidentiality.

---

## B. Concepts Required to Understand This Phase

### 1. CSS Custom Properties (Design Tokens) & Dark Mode
- Instead of repeating `#0d9488` or `#0f172a` in 50 CSS rules, we define them once inside `:root { --color-primary: #0d9488; ... }` in `assets/css/tokens.css`.
- For Dark Mode, `[data-theme="dark"]` overrides those variables in one block! When JavaScript changes `document.documentElement.setAttribute('data-theme', 'dark')`, the entire application switches theme instantly.

### 2. Responsive CSS Grid & Flexbox
- **KPI Grid (`components.css`):** Uses `grid-template-columns: repeat(4, minmax(0, 1fr))` on desktop, switches to `2` columns at `<= 1120px` (tablet), and `1` column at `<= 560px` (mobile).
- **Collapsible Sidebar (`layout.css`):**
  - On desktop (`> 960px`), toggling `.sidebar-collapsed` shrinks sidebar width from `260px` to `76px` and hides text labels, keeping icons centered.
  - On mobile/tablet (`<= 960px`), `.sidebar` sits off-screen (`transform: translateX(-100%)`) and slides in smoothly when `.mobile-sidebar-open` is toggled.

### 3. Modular PHP Partials (`layout_header.php`, `layout_sidebar.php`, `layout_footer.php`)
- *Hinglish mein:* Har page par `<aside>` sidebar aur `<header>` topbar dubara copy-paste karne se maintenance mushkil ho jati hai. Isliye har authenticated page sirf `$pageTitle`, `$activeNav`, aur `$extraScripts` set karta hai aur `require 'layout_header.php'` + `require 'layout_footer.php'` call karta hai!

### 4. Accessibility (ARIA & Keyboard Navigation)
- Every form `<input>` has a matching `<label for="...">` (or `.sr-only` label for the topbar search input).
- Dropdown buttons carry `aria-expanded` and `aria-controls`.
- Modals use `role="dialog"`, `aria-modal="true"`, return focus on close, and close on `Escape` or backdrop click.

---

## C. Files Created or Modified

| File Path | Action | Purpose & Responsibility |
| :--- | :--- | :--- |
| `assets/css/tokens.css` | Created | Light & Dark theme CSS variables, Teal/Navy palette, spacing & shadows |
| `assets/css/base.css` | Created | Reset, typography, `.btn*`, `.form-field`, `.badge*`, `:focus-visible` |
| `assets/css/layout.css` | Created | App shell, collapsible navy sidebar, topbar, dropdowns, mobile drawer, print rules |
| `assets/css/components.css` | Created | `.kpi-grid`, `.card`, `.data-table`, modals, toasts, spinner/empty/error states |
| `assets/css/landing.css` | Created | Public SaaS landing hero, feature grid & refined auth card layout |
| `includes/icons.php` | Created | `sw_icon($name, $size)` returning 20 inline `<svg>` icons (zero external fonts) |
| `includes/layout_sidebar.php` | Created | Role-aware navigation (`admin` vs `staff`) + honest `Ph 04`–`Ph 10` upcoming items |
| `includes/layout_header.php` | Created | Shared head, sidebar include, sticky topbar, search, theme, notifications & profile menu |
| `includes/layout_footer.php` | Created | Shared modal dialog markup, toast container, `api.js` + `ui.js` + `$extraScripts` |
| `assets/js/api.js` | Created | Reusable `StockWiseAPI.get/post` Fetch wrapper attaching `X-CSRF-Token` |
| `assets/js/ui.js` | Created | Sidebar state, mobile drawer, dropdowns, theme toggle, modals, confirms, toasts, states |
| `assets/js/dashboard.js` | Created | Fetches `/api/dashboard.php`, updates KPI DOM, renders activity & notifications |
| `services/DashboardService.php` | Created | Real MySQL queries for Admin & Staff KPIs, `activity_logs`, and `notifications` |
| `api/dashboard.php` | Created | Protected JSON endpoint routing to `getAdminDashboard()` or `getStaffDashboard()` |
| `public/index.php`, `login.php`, `register.php` | Modified | Upgraded to new SaaS landing & auth design system |
| `admin/dashboard.php`, `staff/dashboard.php` | Modified | Upgraded from Phase 02 placeholders to full live DB-driven dashboards |
| `admin/staff.php`, `assets/js/staff.js` | Modified | Upgraded to shared shell + `StockWiseUI` modals, confirms, toasts & states |
| `shared/profile.php`, `assets/js/auth.js` | Modified | Upgraded to shared shell + `.alert-banner` + toast feedback |
| `tests/phase03_dashboard_test.php` | Created | Automated CLI verification of Admin vs Staff dashboard data & confidentiality |

---

## D. Feature-by-Feature Explanation

1. **Database-Driven Admin Dashboard (`admin/dashboard.php`, `DashboardService::getAdminDashboard`):**
   - Queries `organization_settings` (`currency_symbol`, `expiry_alert_days`), `products` (active count, total stock units, WAC inventory valuation `SUM(current_stock * weighted_avg_cost)`, low/out-of-stock counts), `product_batches` (expiring soon), `sales` (today & monthly sales, monthly gross profit), `assets` (total non-retired & under maintenance), `users` (active staff & total users), `activity_logs` (latest 8 org events), and `notifications`.
2. **Database-Driven Staff Dashboard (`staff/dashboard.php`, `DashboardService::getStaffDashboard`):**
   - Queries ONLY personal & non-confidential metrics: today's personal `sales` (`created_by = :uid`), today's `stock_transactions` (`user_id = :uid`), currently assigned `asset_assignments` (`returned_at IS NULL`), open `asset_issues` (`reported_by_user_id = :uid`), non-confidential low/out-of-stock counts (zero cost columns!), personal `activity_logs`, and Staff-targeted `notifications`.
3. **Notification Center & Profile Dropdown (`layout_header.php` + `ui.js` + `dashboard.js`):**
   - Clicking the Bell icon opens `#notifPanel`, showing unread indicator `#notifDot` and real rows from `notifications` (or an honest empty state until Phase 08 populates smart alerts).
   - Clicking the Profile trigger opens `#profilePanel` with links to `shared/profile.php`, Admin-only `admin/staff.php`, and a CSRF-protected `POST` Sign Out button.
4. **Topbar Quick Search Filter (`dashboard.js` & `staff.js`):**
   - Typing in `#topbarSearchInput` filters visible `[data-filter-item]` rows in real time on the client without making extra DB queries.

---

## E. Important Code Walkthrough

### 1. PHP Expiry Cutoff Binding (`services/DashboardService.php`, lines 47–61)
```php
$cutoffDate = (new DateTimeImmutable('+' . max(0, $expiryDays) . ' days'))->format('Y-m-d');
$expStmt = $pdo->prepare(
    "SELECT COUNT(*) AS expiring_count
     FROM product_batches
     WHERE organization_id = :org_id
       AND status = 'active'
       AND quantity_remaining > 0
       AND expiry_date IS NOT NULL
       AND expiry_date <= :cutoff_date"
);
$expStmt->execute([
    ':org_id'      => $orgId,
    ':cutoff_date' => $cutoffDate,
]);
```
- **Why this matters:** With `PDO::ATTR_EMULATE_PREPARES => false`, binding `:days` inside MySQL `INTERVAL :days DAY` can fail or behave inconsistently in native prepared statements. Computing `$cutoffDate` cleanly in PHP and binding `:cutoff_date` as a standard `DATE` parameter is 100% reliable!

### 2. Reusable Fetch API Client (`assets/js/api.js`)
- Automatically reads `<meta name="csrf-token">` and attaches `'X-CSRF-Token'` to every `GET`/`POST`, safely parsing JSON and returning `{ success: false, error: ... }` if an unexpected HTTP error occurs.

### 3. Role-Aware Sidebar (`includes/layout_sidebar.php`)
- Checks `$role = currentUserRole();` on the server before rendering any HTML. Staff users never even receive the HTML labels for Suppliers, Purchases, Financial Analytics, or Staff Accounts.

---

## F. Database Connectivity, Tables & SQL Queries Used

- **Connectivity:** `DashboardService` calls `getDB()` from `config/database.php` (Singleton PDO connected to MySQL 8.0 `stockwise_db`, `utf8mb4_unicode_ci`, `ATTR_EMULATE_PREPARES => false`).
- **Tables Queried (with `organization_id` isolation):**
  - `organization_settings` (1:1 with `organizations`) -> `currency_symbol`, `expiry_alert_days`
  - `products` -> active stock counts, `SUM(current_stock * weighted_avg_cost)`, threshold comparisons
  - `product_batches` -> expiring active batches (`quantity_remaining > 0`)
  - `sales` -> today & monthly totals (`status <> 'returned'`), Staff personal filter (`created_by = :uid`)
  - `stock_transactions` -> Staff today received (`> 0`) & dispatched (`< 0`)
  - `assets` & `asset_assignments` (`INNER JOIN assets`) -> non-retired assets, maintenance count, Staff active assignments (`returned_at IS NULL`)
  - `asset_issues` -> Staff open reported issues (`status IN ('open','in_review')`)
  - `users` -> active staff & total user counts
  - `activity_logs` (`LEFT JOIN users`) -> recent organization or personal audit events
  - `notifications` -> role-filtered alerts (`target_role IN ('all', 'admin'|'staff')`)

---

## G. Step-by-Step Data Flow (Dashboard Rendering)

```text
1. Browser opens /admin/dashboard.php (or /staff/dashboard.php)
     |
2. PHP runs requireRole(['admin']) / requireRole(['staff'])
     |-- Checks $_SESSION + DB active status -> Renders shared shell + empty KPI placeholders ("—")
     |
3. Browser loads api.js, ui.js, dashboard.js
     |
4. dashboard.js shows loading spinner in #recentActivityBody -> calls StockWiseAPI.get('/api/dashboard.php')
     |
5. api/dashboard.php runs requireAuth(true)
     |-- Reads $orgId = currentOrgId(), $userId = currentUserId(), $role = currentUserRole()
     |-- Calls DashboardService::getAdminDashboard($orgId) OR getStaffDashboard($orgId, $userId)
     |
6. MySQL 8.0 executes prepared SELECT aggregates filtered by organization_id = :org_id
     |
7. PHP returns JSON { success: true, data: { kpis, recent_activity, notifications } }
     |
8. dashboard.js safely inserts text via textContent / UI.escapeHtml() (XSS-safe) into KPI cards, activity list & notification bell
```

---

## H. Practical Example (Admin vs Staff Data Isolation on Dashboard)

Suppose **Apex Retail** (`organization_id = 1`) has `admin.apex` and `staff.apex`, and has 1 sale (`₹498.00`, cost `₹240.00`, gross profit `₹258.00`):
- When **Admin** loads `/admin/dashboard.php`, `api/dashboard.php` calls `getAdminDashboard(1)` and returns `monthly_sales: 498.00` and `monthly_gross_profit: 258.00`.
- When **Staff** loads `/staff/dashboard.php`, `api/dashboard.php` calls `getStaffDashboard(1, 2)` and returns ONLY `today_sales_total` for Staff #2's own bills (`created_by = 2`), **completely omitting** `monthly_gross_profit`, `total_inventory_value`, and other employees' sales from both the SQL query and JSON payload!

---

## I. Testing Procedures & Observed Results

### 1. Checks Actually Executed in Phase 03
| Check | Actual Observed Result | Status |
| :--- | :--- | :---: |
| XAMPP / PHP runtime scan | Neither `php` in `PATH` nor `C:\xampp\php\php.exe` found; `.env` not created yet | **BLOCKED (XAMPP/PHP + `.env` required)** |
| SVG Icon audit | 20 defined icons in `includes/icons.php`; **0 missing icon calls** across all pages | **PASS** |
| RBAC & CSRF guard audit | Confirmed `requireRole(['admin'])`, `requireRole(['staff'])`, `requireAuth()`, and `verifyCsrfToken()` on every protected page & API | **PASS** |
| Code review & fixes | Fixed `INTERVAL :days DAY` binding in `DashboardService.php` and `<code>0</code>` markup in `admin/dashboard.php` | **FIXED & PASS** |

### 2. Manual Testing Instructions (Run in XAMPP Once Configured)
1. **Configure XAMPP & `.env`:** Place/serve `StockWise` via XAMPP `htdocs` (or PHP built-in server), copy `.env.example` to `.env`, set DB credentials, and import `database/schema.sql` (+ optional `database/seed_demo.sql`).
2. **Run PHP Syntax & Automated Phase 03 Tests:**
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
   C:\xampp\php\php.exe tests\phase03_dashboard_test.php
   ```
3. **Browser Responsive & Functional Checks (`1280px` Desktop, `768px` Tablet, `375px` Mobile):**
   - Inspect `/public/index.php`, `/public/login.php`, `/public/register.php`.
   - Log in as **Admin**: verify sidebar collapse/expand persists across refresh, Light/Dark toggle works, Notification & Profile dropdowns open/close with click & `Escape`, and KPIs match MySQL rows.
   - Open `/admin/staff.php`: test Edit Modal, Reset Password Modal, Deactivate Confirmation Dialog, and Toast notifications.
   - Log in as **Staff**: verify Staff sidebar hides Admin modules, `/staff/dashboard.php` hides all profit/cost figures, and directly visiting `/admin/dashboard.php` or `/admin/staff.php` returns **403**.

---

## J. Security Explanation

- **No Financial Leaks in Network Tab:** Staff API responses (`DashboardService::getStaffDashboard`) never even select `weighted_avg_cost` or `gross_profit` from MySQL.
- **XSS-Safe Dynamic Rendering:** All JS DOM rendering uses `textContent` or `StockWiseUI.escapeHtml()` before inserting into `innerHTML`.
- **CSRF on Every Mutation:** `StockWiseAPI.post()` attaches `X-CSRF-Token` from `<meta name="csrf-token">`, and Logout inside the profile dropdown uses a `POST` form with `csrfField()`.

---

## K. Viva Preparation (12 Key Questions & Answers)

1. **Q: Why did you build a custom CSS token system instead of using Bootstrap or Tailwind?**  
   **A:** Project rules prohibit external CSS/JS frameworks. CSS Custom Properties (`--color-primary`, `--color-bg`) give us consistent theming, Dark Mode support, and small bundle size with zero external dependencies.
2. **Q: How does Light/Dark theme switching work technically?**  
   **A:** `:root` holds Light theme CSS variables and `[data-theme="dark"]` overrides them. Clicking `#themeToggleBtn` updates `data-theme` on `<html>` and saves the choice in `localStorage`.
3. **Q: How do you avoid duplicating HTML between Admin and Staff dashboards?**  
   **A:** Both roles share `layout_header.php`, `layout_sidebar.php`, `layout_footer.php`, `ui.js`, and `dashboard.js`; server-side `$role` decides which menu items and KPIs render.
4. **Q: Why does `DashboardService` compute `$cutoffDate` in PHP instead of binding `:days` inside `INTERVAL :days DAY`?**  
   **A:** With `PDO::ATTR_EMULATE_PREPARES => false`, native MySQL prepared statements handle standard `DATE` parameter bindings (`<= :cutoff_date`) cleanly without `INTERVAL` syntax restrictions.
5. **Q: How do you prevent XSS when `dashboard.js` renders activity logs from JSON?**  
   **A:** Every string (`actor_name`, `action`, `title`) passes through `StockWiseUI.escapeHtml()` (which uses `div.textContent` escaping) or direct `textContent` assignment.
6. **Q: Why are upcoming modules disabled (`aria-disabled="true"`) in the sidebar instead of linking to empty pages?**  
   **A:** To avoid misleading non-functional buttons or HTTP 404 errors while clearly showing the system roadmap.
7. **Q: How does the responsive sidebar adapt from desktop to mobile?**  
   **A:** Above `960px` it sits sticky in flex flow (`260px` or `76px` collapsed). At `<= 960px`, CSS switches it to `position: fixed` off-screen (`translateX(-100%)`) and slides it over a backdrop when `.mobile-sidebar-open` is active.
8. **Q: What happens if a Staff user calls `/api/dashboard.php` directly?**  
   **A:** `api/dashboard.php` checks `currentUserRole()` from `$_SESSION` and executes `getStaffDashboard()`, which excludes all confidential cost and gross profit queries.
9. **Q: Why replace `window.prompt()` with `StockWiseUI.openModal()`?**  
   **A:** Native `window.prompt()` looks dated, blocks browser threads, cannot style password fields (`type="password"`), and lacks accessibility labels. Custom modals support masked password inputs, validation, `Escape` key, and ARIA roles.
10. **Q: What SQL aggregate functions are used in `DashboardService`?**  
    **A:** `COUNT(*)`, `SUM(...)`, `COALESCE(...)`, and conditional `SUM(CASE WHEN ... THEN ... ELSE 0 END)` for single-pass KPI aggregation.
11. **Q: Why use `COALESCE(SUM(...), 0)` in SQL dashboard queries?**  
    **A:** In SQL, `SUM()` over 0 matching rows returns `NULL`, not `0`. `COALESCE(..., 0)` ensures clean numeric `0` values for KPI cards.
12. **Q: How does `api.js` protect Fetch POST requests against CSRF?**  
    **A:** It reads `<meta name="csrf-token">` and attaches it as the `X-CSRF-Token` request header on every call.

---

## L. Student Learning Checklist & Exercises

### Checklist Before Proceeding to Phase 04
- [ ] I understand how `tokens.css` + `[data-theme="dark"]` implement theming without frameworks.
- [ ] I can trace `/api/dashboard.php` -> `DashboardService` -> MySQL -> `dashboard.js` -> DOM.
- [ ] I understand why Staff KPIs exclude `weighted_avg_cost` and `gross_profit` at the SQL/PHP layer.
- [ ] I have verified desktop (`1280px`), tablet (`768px`), and mobile (`375px`) layouts in XAMPP.

### 3 Small Practical Exercises for You
1. **Theme Token Experiment:** Change `--color-primary` in `assets/css/tokens.css` temporarily (e.g., to `#059669` emerald) and refresh the browser to see how every button, active nav item, and badge updates from one variable!
2. **DevTools Network Inspection:** Log in as Staff, open `F12 -> Network`, reload `/staff/dashboard.php`, click `dashboard.php` XHR response, and confirm `monthly_gross_profit` does not exist in the JSON.
3. **Responsive Test:** Press `Ctrl + Shift + M` in Chrome/Edge DevTools, test `375px` mobile width, open the sidebar drawer, and press `Escape` to verify keyboard closing.

---

## M. Limitations and Next Phase

- **Current Environment Blockers:** XAMPP PHP 8.x and `.env` are not yet present in this local workspace environment, so live PHP CLI (`phase03_dashboard_test.php`) and browser tests could not be executed automatically and must be run by you in XAMPP.
- **Upcoming Modules:** Inventory, Suppliers/Purchases, Sales/Billing, Assets/Maintenance, Smart Alerts, and Charts/Reports intentionally show `0` / honest empty states until Phases 04–09.
- **Next Phase Objective (Phase 04 — Inventory Management):**
  - Build `services/InventoryService.php` (atomic transactions + `SELECT ... FOR UPDATE`), `api/products.php`, `api/inventory.php`, `admin/products.php`, `admin/inventory.php`, and `staff/inventory.php` (hiding purchase prices from Staff).
