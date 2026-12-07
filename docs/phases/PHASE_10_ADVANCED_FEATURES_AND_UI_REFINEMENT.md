# Phase 10: Advanced Features and UI Refinement

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Phase Status:** Completed (Static Code, RBAC, CSS & Accessibility Audit Passed; Runtime XAMPP PHP + `.env` Verification Pending)  
**Date:** 2026-12-05

---

## 1. What Was Built & Refined in Phase 10

Phase 10 completes the final functional modules (**Activity Audit Logs** and **Organization Settings**) and refines UI consistency, accessibility, persistent theming, and query performance across all 10 phases without adding out-of-scope features.

> **Simple Hinglish Overview:**  
> Phase 10 mein StockWise ke har business action ka **immutable audit log** (kisne kya change kiya, kab kiya, aur pehle/baad ki values kya thin — bina passwords leak kiye), **Organization Profile Settings**, database-saved **Light/Dark Theme**, **accessibility** (keyboard skip-link + reduced motion), aur **database composite indexes** add kiye gaye hain.

### Implemented Files
- **`services/AuditLogService.php` (`listLogs`, `getFilterOptions`)**: Extends existing `record()` secret-redaction with paginated, filterable querying. Admin inspects org-wide logs and JSON `old_values`/`new_values`; Staff sees **only own actions** (`user_id = $_SESSION['user_id']`) without confidential financial JSON snapshots.
- **`services/SettingsService.php`, `api/settings.php`, `admin/settings.php`**: Admin-only Organization Profile, Business Type, GST/Registration No., Currency Code/Symbol, and Default Theme configuration, plus `save_theme` endpoint for any authenticated user.
- **`api/logs.php`, `shared/logs_view.php`, `admin/logs.php`, `staff/activity.php`, `assets/js/logs_settings.js`**: Reusable Audit Trail UI + JSON diff modal.
- **`database/migrations/004_phase10_performance_indexes.sql`**: Adds composite indexes on `sales`, `purchases`, and `stock_transactions`.
- **UI, A11y & Theme Refinements**: `includes/layout_header.php`, `includes/layout_sidebar.php`, `assets/js/ui.js`, `assets/js/dashboard.js`, `assets/css/base.css`, `shared/alerts_view.php`, `admin/dashboard.php`.
- **`tests/phase10_refinement_test.php`**: Verifies secret redaction, Staff self-only log restriction, org isolation, settings validation, and DB theme persistence.

---

## 2. Activity Audit Logging & Privacy

1. **Immutability:** `trg_stock_transactions_no_delete` and `trg_activity_logs_no_delete` in `database/schema.sql` block `DELETE` on historical logs.
2. **Secret Redaction:** `AuditLogService::record()` recursively replaces keys such as `password`, `password_hash`, `current_password`, `new_password`, `_csrf_token`, and `token` with `"[REDACTED]"` before encoding JSON.
3. **RBAC Separation in `listLogs()`:**
   - **Admin:** Views `old_values` and `new_values` across all organization users and can filter by user, entity type, action, search text, and date range.
   - **Staff:** `user_id` is forced on the PHP server to `$_SESSION['user_id']` (ignoring any forged `user_id` query parameter), and `old_values` / `new_values` columns are omitted from the SQL `SELECT`.

---

## 3. Reusable Frontend Components & Deduplication Cleanup

- **Shared `StockWiseUI` (`assets/js/ui.js`) & `StockWiseAPI` (`assets/js/api.js`):**
  - Centralized `openModal`, `confirmDialog`, `toast`, `renderState` (`loading` / `empty` / `error`), topbar notification bell sync (`refreshTopbarNotifications`), and global `#topbarSearchInput` row filter (removed duplicated listener from `assets/js/dashboard.js`).
- **Shared PHP Views:** `shared/inventory_view.php`, `shared/sales_view.php`, `shared/alerts_view.php`, `shared/logs_view.php`, and `shared/profile.php` avoid duplicating HTML between Admin and Staff pages.
- **CSS Grid & Token Fixes Discovered During Review:**
  - Added missing `.form-grid-3` responsive CSS (`3 -> 2 -> 1` columns) in `assets/css/base.css`.
  - Replaced undefined `--color-bg-subtle` in `shared/alerts_view.php` with `--color-surface-alt` from `tokens.css`.
  - Guarded `includes/layout_sidebar.php` so the `Upcoming Modules` header hides automatically when `$upcomingItems` is empty.

---

## 4. Persistent Light, Dark, and System Themes

1. **Initial Render (`layout_header.php` + `ui.js`):**
   - `data-theme-pref` reflects `$_SESSION['theme_preference']` (`system`, `light`, or `dark`).
   - If `'system'`, `ui.js` evaluates `window.matchMedia('(prefers-color-scheme: dark)').matches` so the UI respects OS dark mode.
2. **Instant + Database Persistence (`#themeToggleBtn`):**
   - Clicking the topbar theme icon swaps `data-theme`, caches in `localStorage`, and immediately `POST`s `{ action: 'save_theme', theme: next }` (with CSRF header) to `api/settings.php`, updating `users.theme_preference` and `$_SESSION['theme_preference']`.

---

## 5. Accessibility & Lightweight Performance Improvements

### Accessibility (WCAG-Aligned Polish)
- **Keyboard Skip Link:** `<a href="#mainContent" class="skip-link">Skip to main content</a>` lets keyboard users bypass the sidebar and topbar in one `Tab` press.
- **Semantic Landmarks & Focus:** `<main id="mainContent" tabindex="-1">`, `:focus-visible` outlines (`2px solid var(--color-primary)`), `aria-expanded` / `aria-controls` on dropdowns and sidebar toggles, and `Escape` key dismissal on modals.
- **Reduced Motion:** `@media (prefers-reduced-motion: reduce)` in `base.css` disables CSS animations/transitions for motion-sensitive users.

### Lightweight Performance Improvements
- **Composite Indexes (`004_phase10_performance_indexes.sql`):**
  - `sales(organization_id, sale_date, status)` speeds up Phase 06 & 09 revenue/profit date-range aggregations.
  - `purchases(organization_id, purchase_date, status)` speeds up supplier spend reports.
  - `stock_transactions(organization_id, created_at)` accelerates stock-in/out trend queries.
- **Debounced Filtering:** `120ms–250ms` input debouncing prevents excessive DOM work and API calls while typing in search boxes.

---

## 6. Key Viva Questions & Answers

1. **Why redact credentials inside `AuditLogService` even though Admin can view logs?**  
   Defense in depth: even an Admin or DBA inspecting `activity_logs` must never see plaintext passwords or CSRF tokens.
2. **Why persist theme preference in MySQL instead of only `localStorage`?**  
   `localStorage` is browser-local and clears when site data is reset; storing `users.theme_preference` preserves a user's preference across devices and sessions.
3. **Why create composite index `(organization_id, sale_date, status)` instead of indexing `sale_date` alone?**  
   In a multi-tenant schema, every query filters by `organization_id` first; putting `organization_id` as the leftmost column lets MySQL jump directly to that tenant's date slice (`range` scan) instead of scanning every organization's rows.
