# StockWise — Viva Preparation Guide (80 Q&A) & Presentation Demo Script

---

## Part A: Concise 5-Minute College Presentation Demo Script

1. **Introduction (0:00–0:30):** Open `public/index.php`. Explain Topic No. 44 (*StockWise — Smart Stock & Asset Management System*), strict vanilla stack (HTML5, CSS3, Vanilla JS, PHP 8.x PDO, MySQL 8.0 InnoDB), and multi-tenant architecture.
2. **Registration & Multi-Tenancy (0:30–1:15):** Show `public/register.php` -> atomic transaction creates `organizations`, `organization_settings`, and initial `admin`. Log in via `public/login.php` -> role redirects to `admin/dashboard.php`.
3. **Inventory, Purchase & WAC (1:15–2:00):** Open `admin/purchases.php` -> confirm a supplier purchase -> show `admin/products.php` & `admin/inventory.php` (`stock_transactions` ledger) proving stock incremented once and Weighted Average Cost updated cleanly.
4. **POS Billing, Printable Invoice & Returns (2:00–2:45):** Log in as Staff in another browser/incognito window (`staff/pos_sales.php`) -> record a sale -> open `shared/invoice_print.php` -> point out Staff sees zero purchase cost or profit. Switch to Admin (`admin/sales.php`) -> show `Gross Profit` (`unit_cost_snapshot`) and process a partial return.
5. **Physical Asset Lifecycle (2:45–3:30):** On `admin/assets.php`, assign a laptop to Staff -> show Staff `staff/my_assets.php` reporting a hinge issue -> return damaged -> log & complete repair on `admin/maintenance.php` -> show `available` state & full audit history.
6. **Smart Alerts, Analytics & Audit Trail (3:30–4:30):** Open `admin/alerts.php` -> explain deterministic restock formula (no AI/ML) and `alert_key` deduplication. Open `admin/reports.php` -> hover over Vanilla `<canvas>` / `<svg>` charts and export CSV. Open `admin/logs.php` -> show `[REDACTED]` secrets & toggle Dark Mode.
7. **Conclusion & Limitations (4:30–5:00):** Highlight honest limitations (on-demand alerts without external cron, single warehouse) and open for viva questions.

---

## Part B: 80 Viva Questions & Simple Answers

### Section 1: DBMS, SQL & Normalization (Q1–Q18)
1. **Q1. What database engine does StockWise use and why?**  
   MySQL 8.0 with `InnoDB`, because `InnoDB` supports ACID transactions, foreign keys, and row-level locking (`SELECT ... FOR UPDATE`).
2. **Q2. Why `utf8mb4_unicode_ci` instead of `utf8`?**  
   MySQL's legacy `utf8` only supports up to 3-byte characters; `utf8mb4` supports full 4-byte Unicode symbols including currency signs (`₹`) and international text.
3. **Q3. How many tables, views, procedures, and triggers exist in StockWise?**  
   24 tables (`schema_migrations` + 23 domain tables), 8 read-only views (4 in `schema.sql` + 4 in `003_phase09_analytics_views.sql`), 1 stored procedure (`sp_get_restock_recommendations`), and 2 triggers.
4. **Q4. Why use `DECIMAL(12,2)` instead of `FLOAT` or `DOUBLE`?**  
   `FLOAT`/`DOUBLE` suffer binary floating-point rounding errors (e.g., `0.1 + 0.2 != 0.3`), whereas `DECIMAL(12,2)` stores exact decimal arithmetic for prices, costs, and stock.
5. **Q5. Explain 1NF in StockWise with an example.**  
   Multi-product invoices are not stored as comma-separated lists in `sales`; each line item is an atomic row in `sale_items`.
6. **Q6. Explain 2NF in StockWise.**  
   Header fields (`sale_date`, `customer_id`) depend only on `sales.id` and stay in `sales`, while line-item quantities/prices depend on `sale_items.id`—eliminating partial dependencies.
7. **Q7. Explain 3NF in StockWise.**  
   Non-key transitive dependencies like `category_name` and `supplier_phone` live in `categories` and `suppliers`, and config lives in `organization_settings` rather than inside `organizations`.
8. **Q8. Is `sale_items.unit_cost_snapshot` a 3NF violation? Why or why not?**  
   No. `products.weighted_avg_cost` is the *current* moving cost, whereas `unit_cost_snapshot` is an immutable historical fact at the exact moment of sale so past gross profit never mutates retroactively.
9. **Q9. What is a candidate key? Give two examples from StockWise.**  
   A minimal attribute set that uniquely identifies a row—for example, `(organization_id, sku)` in `products` and `(organization_id, invoice_number)` in `sales`.
10. **Q10. What does `ON DELETE RESTRICT` vs `ON DELETE CASCADE` do in your schema?**  
    `RESTRICT` blocks deleting core financial/audit parents like `organizations` or `products` if history exists; `CASCADE` cleans child records like `organization_settings` or `purchase_items` when appropriate.
11. **Q11. Why forbid `DELETE` on `stock_transactions` and `activity_logs` via triggers?**  
    `trg_stock_transactions_no_delete` and `trg_activity_logs_no_delete` raise `SQLSTATE '45000'` so no bug or query can silently erase financial or security audit history.
12. **Q12. Why avoid stock-updating triggers on `purchase_items` and `sale_items`?**  
    Because `InventoryService::applyStockMovement()` already updates `products.current_stock` inside PHP PDO transactions; adding triggers would double-count inventory.
13. **Q13. What is `active_asset_guard` in `asset_assignments`?**  
    A stored generated column `IF(returned_at IS NULL, asset_id, NULL)` with a `UNIQUE` index (`uq_one_active_assignment`) allowing unlimited past assignments (`NULL`) but at most one unreturned active assignment.
14. **Q14. Why use `LEFT JOIN` instead of `INNER JOIN` in `vw_category_inventory_valuation`?**  
    `LEFT JOIN` preserves active categories even when they currently have `0` products, avoiding missing rows in category summaries.
15. **Q15. What is the difference between `WHERE` and `HAVING` in your Dead Stock SQL?**  
    `WHERE` filters individual products before grouping; `HAVING` filters grouped rows after calculating `MAX(last_sale_date)`.
16. **Q16. Why create composite indexes starting with `organization_id` in migration `004`?**  
    Every multi-tenant query filters by `organization_id` first; leading with `organization_id` lets MySQL use the B-Tree index for that specific tenant's date range.
17. **Q17. What is a stored procedure and where did you use one?**  
    A named SQL routine stored in MySQL; `sp_get_restock_recommendations(p_org_id)` computes restock quantities deterministically from 30-day sales and pending purchases.
18. **Q18. How does `CHECK (current_stock >= 0)` protect data integrity?**  
    Even if application code had a bug, the MySQL 8.0 engine rejects any `UPDATE` or `INSERT` that would produce negative inventory.

### Section 2: PHP 8.x Backend & Architecture (Q19–Q32)
19. **Q19. Why use PHP `PDO` instead of `mysqli`?**  
    PDO provides clean named parameters (`:org_id`), unified exception handling (`ERRMODE_EXCEPTION`), and `ATTR_EMULATE_PREPARES => false` for native prepared statements.
20. **Q20. Why set `PDO::ATTR_EMULATE_PREPARES => false`?**  
    It forces MySQL itself to prepare the SQL template separately from bound values, providing true defense against SQL injection.
21. **Q21. Why does `Database::getConnection()` use the Singleton pattern?**  
    So multiple service calls inside one HTTP request share the same single PDO connection and transaction context instead of opening duplicate connections.
22. **Q22. Explain `strict_types=1` in your PHP files.**  
    It forces PHP to enforce declared parameter and return types strictly (`int`, `string`, `array`) rather than silently coercing mismatched types.
23. **Q23. How do `config/app.php` and `.env` work without Composer/vlucas/phpdotenv?**  
    `stockwise_load_env()` reads `.env` line by line with built-in `file()` and `explode('=', ..., 2)`, populating `$_ENV` safely.
24. **Q24. How does `appUrl()` work on both `localhost:8000` and `localhost/StockWise`?**  
    It compares `$_SERVER['DOCUMENT_ROOT']` against `dirname(__DIR__)` using `realpath()` to dynamically prepend any subfolder base path.
25. **Q25. Why separate `api/` JSON endpoints from `services/` PHP classes?**  
    `api/` handles HTTP method, auth, CSRF, and JSON output, while `services/` holds reusable transactional logic testable directly from PHP CLI scripts.
26. **Q26. How do you reuse UI between Admin and Staff without duplicating modules?**  
    `shared/inventory_view.php`, `shared/sales_view.php`, `shared/alerts_view.php`, and `shared/logs_view.php` render shared markup while toggling confidential sections via server-side `$isAdmin`.
27. **Q27. Why pass `$pdo` optionally into `InventoryService::applyStockMovement()`?**  
    So `PurchaseService` and `SaleService` can run multi-item operations inside **one parent ACID transaction** instead of committing partial nested transactions.
28. **Q28. What happens if `SaleService::createSale()` fails on the 2nd item of a 3-item bill?**  
    `rollBack()` cancels the entire transaction—neither the invoice header nor item 1's stock deduction is saved.
29. **Q29. Why use `ob_start()` in CLI test scripts?**  
    To capture or buffer any header output before session/helper calls when running outside Apache.
30. **Q30. How do you prevent duplicate sales when a user double-clicks "Complete Sale"?**  
    The frontend sends a unique `submit_token` per checkout attempt; `SaleService` checks `(organization_id, submit_token)` and returns `409 Conflict` on duplicates.
31. **Q31. How do you validate dates safely in `AnalyticsService`?**  
    Using `DateTimeImmutable::createFromFormat('Y-m-d', ...)` plus `getLastErrors()` so impossible calendar dates like `2026-02-30` return HTTP `422`.
32. **Q32. Why explicitly call `ini_set('display_errors', '0')` when `APP_DEBUG=false`?**  
    To prevent raw PHP warnings, file paths, or stack traces from leaking to end users in production.

### Section 3: Security, Multi-Tenancy & RBAC (Q33–Q48)
33. **Q33. How is multi-tenant organization isolation enforced?**  
    Every SQL query filters by `$_SESSION['organization_id']` on the server; any `organization_id` sent in request JSON/URLs is ignored.
34. **Q34. What is IDOR and how does StockWise prevent it?**  
    Insecure Direct Object Reference (changing `?id=5` to `?id=6`); prevented by always querying `WHERE id = :id AND organization_id = :org_id` (and `created_by = :uid` for Staff invoices).
35. **Q35. How are passwords stored and verified?**  
    Hashed using `password_hash($password, PASSWORD_DEFAULT)` (bcrypt/argon2id with random per-user salt) and checked with `password_verify()`.
36. **Q36. Why call `session_regenerate_id(true)` after login?**  
    To prevent **Session Fixation** attacks by replacing any pre-login session ID with a fresh cryptographically random ID.
37. **Q37. Explain `HttpOnly` and `SameSite=Lax` on `STOCKWISE_SESSID`.**  
    `HttpOnly` stops JavaScript (`document.cookie`) from reading the session cookie during XSS, and `SameSite=Lax` blocks cross-site POST cookie submission.
38. **Q38. How does `verifyCsrfToken()` work?**  
    Compares the submitted token (`_csrf_token` or `X-CSRF-Token` header) against `$_SESSION['_csrf_token']` using timing-attack-safe `hash_equals()`.
39. **Q39. Why does `requireAuth()` query MySQL on every protected page load?**  
    So if an Admin deactivates a Staff member (or an organization is suspended), their active session is terminated immediately instead of waiting 2 hours.
40. **Q40. What confidential fields are hidden from Staff?**  
    `purchase_price`, `weighted_avg_cost`, inventory cost valuation, `gross_profit`, supplier purchase analytics, org-wide audit JSON snapshots, threshold settings, and staff CRUD.
41. **Q41. How does login rate limiting work?**  
    Every login attempt logs `(email, ip_address, success, attempted_at)` into `login_attempts`; `AuthService` blocks login after repeated recent failures.
42. **Q42. How do you prevent XSS in PHP and JavaScript?**  
    PHP escapes output via `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), and JS escapes dynamic DOM text via `UI.escapeHtml()`.
43. **Q43. What is Spreadsheet Formula Injection (CSV Injection) and how did you stop it?**  
    Malicious strings starting with `=`, `+`, `-`, `@`, or `\t` can run formulas in Excel; `AnalyticsService::sanitizeCsvCell()` prepends `'` to turn them into literal text.
44. **Q44. Why add a `403` check to `shared/*_view.php` partials?**  
    Those files expect `$isAdmin` and `auth_guard.php` from parent pages; blocking direct HTTP access prevents unauthenticated direct execution or errors.
45. **Q45. What does `.htaccess` protect?**  
    It disables directory listings (`Options -Indexes`), blocks direct web access to `.env`, `.sql`, `.md`, `config/`, `includes/`, `services/`, `database/`, `tests/`, and adds security headers (`X-Frame-Options`, `X-Content-Type-Options`).
46. **Q46. How does `AuditLogService` avoid leaking passwords in `activity_logs`?**  
    `sanitizeValues()` recursively checks keys against `SENSITIVE_KEYS` (`password`, `_csrf_token`, `token`, etc.) and replaces them with `"[REDACTED]"`.
47. **Q47. Why not allow Staff to edit or delete products?**  
    Preventing Staff product deletion protects historical references and pricing integrity; deactivation (`status = 'inactive'`) is Admin-only.
48. **Q48. Why can't Staff report an issue for any random company asset?**  
    `MaintenanceService::reportIssue()` checks `asset_assignments` (`assigned_to_user_id = :uid AND returned_at IS NULL`) and returns `403` if the Staff member does not hold the asset.

### Section 4: Frontend — HTML5, CSS3 & Vanilla JS (Q49–Q62)
49. **Q49. Why use CSS Custom Properties (`tokens.css`) instead of hardcoded colors?**  
    Changing `--color-bg`, `--color-surface`, and `--color-text` under `[data-theme="dark"]` themes the entire app consistently without duplicating CSS rules.
50. **Q50. How are Light, Dark, and System themes persisted?**  
    `ui.js` resolves `'system'` via `prefers-color-scheme`, caches locally in `localStorage`, and `POST`s `save_theme` to `api/settings.php` to store in MySQL `users.theme_preference`.
51. **Q51. How did you build interactive charts without Chart.js?**  
    `assets/js/analytics.js` uses the HTML5 `<canvas>` 2D API with `devicePixelRatio` scaling, stores bar rectangles in `_hitRegions` for `mousemove` tooltips, and renders an inline `<svg>` `<circle>` donut via `stroke-dasharray`.
52. **Q52. Why multiply Canvas width/height by `window.devicePixelRatio`?**  
    On Retina/HiDPI screens, raw CSS pixel canvases look blurry; scaling internal pixel dimensions by `dpr` and transforming the context keeps text and bars sharp.
53. **Q53. How are printed bills formatted cleanly without extra print libraries?**  
    `shared/invoice_print.php` uses CSS `@media print` rules to hide action buttons and print a clean receipt layout via `window.print()`.
54. **Q54. Explain what `assets/js/api.js` does.**  
    It wraps `fetch()` to automatically include same-origin credentials, `Content-Type: application/json`, and `X-CSRF-Token`, and normalizes JSON error handling.
55. **Q55. How does the `Skip to main content` link improve accessibility?**  
    Hidden offscreen via `.skip-link`, it becomes visible on `:focus` so keyboard/screen-reader users can jump past the sidebar straight to `<main id="mainContent">`.
56. **Q56. What does `@media (prefers-reduced-motion: reduce)` do?**  
    Respects OS accessibility preferences by disabling CSS transitions and spinner animations for motion-sensitive users.
57. **Q57. Why debounce search inputs (`setTimeout(..., 250)`)?**  
    Waiting 250ms after typing stops prevents sending a redundant API query on every single keystroke.
58. **Q58. How does CSS Grid vs Flexbox help in `layout.css` and `components.css`?**  
    CSS Grid builds 2D layouts (`.kpi-grid`, `.dashboard-split`, `.form-grid-2`, `.form-grid-3`), while Flexbox aligns 1D headers, buttons, and topbar items.
59. **Q59. What happens if an API fails or returns empty records?**  
    `StockWiseUI.renderState()` renders uniform `loading` (spinner), `empty`, or `error` state containers across all modules.
60. **Q60. Why wrap tables inside `<div class="table-wrap">`?**  
    `overflow-x: auto` allows wide data tables to scroll horizontally on `375px` mobile screens without breaking page layout.
61. **Q61. How are SVG icons loaded without FontAwesome or external CDNs?**  
    `includes/icons.php` embeds clean inline `<svg>` paths directly in HTML, working 100% offline.
62. **Q62. How does the global topbar search (`#topbarSearchInput`) work?**  
    `assets/js/ui.js` listens with a 120ms debounce and toggles display on visible `.data-table tbody tr` and `[data-filter-item]` elements.

### Section 5: Implemented Business Logic & Smart Features (Q63–Q80)
63. **Q63. Explain the Weighted Average Cost (WAC) formula in StockWise.**  
    $\text{New WAC} = \frac{(\text{Before Qty} \times \text{Old WAC}) + (\text{Purchased Qty} \times \text{Unit Cost})}{\text{Before Qty} + \text{Purchased Qty}}$.
64. **Q64. When does WAC update?**  
    Only on positive `purchase_in` movements (confirmed supplier purchases), NOT on customer sales or returns.
65. **Q65. Why track `quantity_remaining` separately on `product_batches`?**  
    One product can have multiple batches arriving on different dates with different expiry dates; batch-level tracking detects soon-to-expire stock accurately.
66. **Q66. How does StockWise prevent excessive sales returns?**  
    `SaleService::processReturn()` locks the original `sale_items` row (`FOR UPDATE`) and ensures `return_qty <= (quantity - returned_quantity)`.
67. **Q67. Why keep `assets` separate from `products`?**  
    `products` represent bulk fungible goods bought and sold; `assets` represent individually serialized capital items tracked by custodian, location, warranty, and repairs.
68. **Q68. Why must `AssetService::transferAsset()` close the old assignment BEFORE inserting the new one?**  
    Closing (`returned_at = NOW()`) clears `active_asset_guard` to `NULL` so inserting the new active row inside the same transaction does not trigger `uq_one_active_assignment`.
69. **Q69. Why never permanently delete retired assets?**  
    Retiring sets `status = 'retired'`, `retired_at`, and `disposal_notes` so past assignments, repair costs, and reported issues stay intact for audits.
70. **Q70. How does `MaintenanceService` sync asset status automatically?**  
    Moving a maintenance ticket to `in_progress` sets the asset to `under_maintenance`; marking it `completed` restores an unassigned asset to `available`.
71. **Q71. Are StockWise's Smart Alerts powered by AI or Machine Learning?**  
    No—they use transparent, deterministic SQL queries, configurable thresholds, and moving historical sales averages.
72. **Q72. Explain the Restock Recommendation formula.**  
    $\text{ADS} = \frac{\text{Net Sold in Lookback}}{L}$, $\text{Reorder Req} = (\text{ADS} \times \text{Lead Time}) + \text{Safety Stock}$, $\text{Suggested Qty} = \max(0, \text{Reorder Req} - (\text{Current Stock} + \text{Pending Ordered}))$.
73. **Q73. What happens if a low-stock product has ZERO sales history?**  
    Instead of dividing by zero or suggesting `0`, `AlertService` switches to `threshold_fallback` (`min_stock_threshold + safety_stock - available_position`) and labels it `insufficient_history`.
74. **Q74. How does Dead-Stock detection avoid flagging newly created products?**  
    `HAVING DATEDIFF(CURDATE(), COALESCE(last_sale_date, DATE(p.created_at))) >= dead_stock_days` requires new unsold items to age past `dead_stock_days` before flagging.
75. **Q75. When are StockWise alerts evaluated?**  
    Synchronously on demand and on page loads (`DashboardService`, bell sync, `Scan Alerts Now`)—not continuously in the background unless an external Task Scheduler/cron is configured.
76. **Q76. How does StockWise avoid duplicate notifications on page refresh?**  
    `syncNotifications()` keys every alert with a canonical `alert_key` (e.g., `low_stock:product:14`) and skips inserting if an unread or same-day row already exists.
77. **Q77. Clearly distinguish Sales Revenue, Gross Profit, Inventory Value, and Maintenance Expense.**  
    Revenue = period customer sales total; Gross Profit = Revenue − COGS (`unit_cost_snapshot`); Inventory Value = unsold shelf stock (`current_stock * WAC`); Maintenance Expense = asset repair/servicing cost (`maintenance_records.cost`).
78. **Q78. How do you guard division by zero in Analytics?**  
    Every percentage/average (`gross_margin_pct`, `avg_order_value`, `share_pct`, `asset_utilization_pct`) checks `denominator > 0` in PHP before dividing.
79. **Q79. How do you back up a live InnoDB StockWise database safely?**  
    Using `mysqldump --single-transaction --routines --triggers --events stockwise_db` so reads stay consistent and stored procedures/triggers are preserved.
80. **Q80. What are the honest limitations of the current system?**  
    Single-location inventory (no multi-warehouse), English-only UI, synchronous on-demand alert evaluation without built-in SMTP/daemon, and local PHP/XAMPP `.env` setup required before running runtime tests.
