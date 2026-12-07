# Phase 08: Smart Business Features and Notifications

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Phase Status:** Completed (Static Code & RBAC Audit Passed; Runtime XAMPP PHP + `.env` Verification Pending)  
**Date:** 2026-12-05

---

## 1. Overview & Important Technical Honesty

Phase 08 adds **deterministic, rule-based business intelligence** and a **centralized Notification Center** to StockWise using only **PHP 8.x, MySQL 8.0, HTML5, CSS3, and Vanilla JavaScript**.

> **Zero AI / ML Claim:** StockWise does **not** use artificial intelligence, neural networks, or machine learning. Every "Smart Alert" and "Restock Recommendation" is computed transparently from **real SQL queries**, **historical sales averages**, and **configurable organization thresholds**.

> **When Alert Conditions Are Evaluated (Evaluation Timing):**  
> Because StockWise runs on a standard XAMPP Apache + PHP stack without an active background daemon, alerts are evaluated **synchronously on-demand and on page load** (`DashboardService`, topbar bell API `?resource=notifications&sync=1`, and the `Scan Alerts Now` button). Background alerts do **not** run continuously unless you explicitly schedule a CLI runner via Windows Task Scheduler or `cron`.

### Files Added / Modified
- **`database/migrations/002_phase08_alert_thresholds.sql`**: Adds `warranty_alert_days`, `maintenance_alert_days`, and `restock_lookback_days` to `organization_settings`.
- **`services/AlertService.php`**: All 8 deterministic rule checks, threshold configuration, `alert_key` deduplicated `syncNotifications()`, read/unread controls, and strict Admin vs Staff filtering.
- **`api/alerts.php`**: CSRF-protected JSON API (`overview`, `notifications`, `settings`, `scan_now`, `mark_read`, `mark_all_read`, `update_settings`).
- **`shared/alerts_view.php`, `admin/alerts.php`, `staff/alerts.php`, `assets/js/alerts.js`**: Notification Center, Stock & Expiry view, Dead Stock & Overstock, Restock Recommendations, Warranty & Maintenance alerts, and Threshold Settings form (Admin-only).
- **`includes/layout_header.php` & `assets/js/ui.js`**: Global topbar notification bell syncing across every authenticated page.
- **`services/DashboardService.php`, `includes/layout_sidebar.php`, `admin/dashboard.php`, `staff/dashboard.php`, `assets/js/dashboard.js`**: Integrated live alerts into dashboards and navigation.
- **`tests/phase08_alerts_test.php`**: Automated CLI suite verifying boundaries, expiry, dead stock, zero-sales fallback, warranty/maintenance, deduplication, RBAC, and cross-org isolation.

---

## 2. Smart Algorithms: SQL, PHP Logic, Formulas & Numerical Examples

### Algorithm 1 & 2: Out-of-Stock & Low-Stock Detection
- **Simple Hinglish:** Agar kisi product ka `current_stock = 0` ho jaye toh turant **Critical (Out of Stock)** alert banta hai; agar `0 < current_stock <= min_stock_threshold` ho toh **Warning (Low Stock)** alert banta hai.
- **SQL Query:**
  ```sql
  SELECT id, sku, name, current_stock, min_stock_threshold
  FROM products
  WHERE organization_id = :org_id AND status = 'active'
    AND (current_stock = 0 OR current_stock <= min_stock_threshold);
  ```
- **Formula:**
  - Out of Stock: $\text{current\_stock} = 0$
  - Low Stock: $0 < \text{current\_stock} \le \text{min\_stock\_threshold}$
- **Numerical Example:** Product `AL-LOW` has `min_stock_threshold = 10`. At `current_stock = 10` -> flagged **Low Stock**. At `0` -> flagged **Out of Stock**. At `11` -> **Normal**.

---

### Algorithm 3: Expired & Expiring Product Batch Detection
- **SQL Query:**
  ```sql
  SELECT b.id, b.batch_number, b.expiry_date, b.quantity_remaining,
         DATEDIFF(b.expiry_date, CURDATE()) AS days_to_expiry
  FROM product_batches b
  INNER JOIN products p ON p.id = b.product_id
  WHERE b.organization_id = :org_id AND p.status = 'active'
    AND b.status = 'active' AND b.quantity_remaining > 0
    AND b.expiry_date IS NOT NULL AND b.expiry_date <= :cutoff;
  ```
- **Formula:** $\text{days\_to\_expiry} = \text{expiry\_date} - \text{today}$
  - $\text{days\_to\_expiry} < 0$ -> **Expired** (`critical`)
  - $0 \le \text{days\_to\_expiry} \le \text{expiry\_alert\_days}$ (default `30`) -> **Expiring Soon** (`warning`)
- **Numerical Example:** With `expiry_alert_days = 30`, Batch `B-01` expiring in `+10` days triggers **Expiring Soon**; Batch `B-02` at `-2` days triggers **Expired**; Batch `B-03` at `+90` days is ignored.

---

### Algorithm 4: Configurable Dead-Stock Detection
- **SQL Query:**
  ```sql
  SELECT p.id, p.sku, p.name, p.current_stock, p.weighted_avg_cost,
         DATE(p.created_at) AS created_date,
         MAX(CASE WHEN (si.quantity - si.returned_quantity) > 0 AND s.status <> 'returned'
                  THEN DATE(s.sale_date) ELSE NULL END) AS last_sale_date
  FROM products p
  LEFT JOIN sale_items si ON si.product_id = p.id
  LEFT JOIN sales s ON s.id = si.sale_id AND s.organization_id = p.organization_id
  WHERE p.organization_id = :org_id AND p.status = 'active' AND p.current_stock > 0
  GROUP BY p.id, p.sku, p.name, p.current_stock, p.weighted_avg_cost, p.created_at
  HAVING DATEDIFF(CURDATE(), COALESCE(last_sale_date, DATE(p.created_at))) >= :dead_days;
  ```
- **Formula:**
  $$\text{days\_idle} = \text{today} - \text{COALESCE}(\text{last\_sale\_date},\; \text{product.created\_date})$$
  $$\text{Tied-Up Capital} = \text{current\_stock} \times \text{weighted\_avg\_cost} \quad (\text{Admin only})$$
- **Important Assumption:** Using `COALESCE(last_sale_date, created_date)` prevents brand-new products created today from being falsely flagged as dead stock!
- **Numerical Example:** Product `AL-DEAD` (`41` units, `WAC = ₹100.00`) created `70` days ago with `0` sales and `dead_stock_days = 60` -> `days_idle = 70 >= 60` -> Flagged as Dead Stock (`Tied-Up Capital = ₹4,100.00`).

---

### Algorithm 5: Overstock Detection
- **Formula:**
  - Applies when `min_stock_threshold > 0`:
    $$\text{Overstock Limit} = \text{min\_stock\_threshold} \times \text{overstock\_multiplier}$$
    $$\text{Excess Units} = \text{current\_stock} - \text{Overstock Limit}$$
- **Edge Case Handled:** Products with `min_stock_threshold = 0` are excluded so dividing or multiplying by `0` never creates false positives.
- **Numerical Example:** `min_stock_threshold = 10`, `overstock_multiplier = 4.0` -> `Overstock Limit = 40`. Stock `40` is NOT overstock; Stock `41` -> Overstock (`Excess Units = 1`).

---

### Algorithm 6: Rule-Based Restock Recommendations (Actual Sales History)
- **Lookback Period:** Configurable `restock_lookback_days` (`7` to `180` days, default `30`).
- **Mathematical Formulas (Matches `sp_get_restock_recommendations`):**
  1. $\text{Net Units Sold}_{L} = \sum (\text{quantity} - \text{returned\_quantity})$ in last $L$ days (excluding `status = 'returned'`).
  2. $\text{Average Daily Sales (ADS)} = \frac{\text{Net Units Sold}_{L}}{L}$
  3. $\text{Effective Lead Time } T = \text{COALESCE}(\text{product.reorder\_lead\_time\_days},\; \text{default\_lead\_time\_days})$
  4. $\text{Estimated Lead-Time Demand} = \text{ADS} \times T$
  5. $\text{Reorder Requirement} = (\text{ADS} \times T) + \text{safety\_stock}$
  6. $\text{Available Position} = \text{current\_stock} + \text{pending\_ordered\_qty}$
  7. $\text{Suggested Purchase Qty} = \max\bigl(0,\; \text{Reorder Requirement} - \text{Available Position}\bigr)$
- **Graceful Handling of Zero / Insufficient Sales History:**
  - If $\text{Net Units Sold}_L = 0$ and $\text{current\_stock} \le \text{min\_stock\_threshold}$, PHP switches to **`threshold_fallback`** (`confidence = 'insufficient_history'`):
    $$\text{Suggested Qty}_{\text{fallback}} = \max\bigl(0,\; (\text{min\_stock\_threshold} + \text{safety\_stock}) - \text{Available Position}\bigr)$$
  - If product age $< 14$ days or distinct sale invoices $< 3$, it flags `confidence = 'low_sample'` to warn the Admin.
- **Practical Numerical Examples:**
  - **Example A (Normal Sales Velocity):** `AL-VEL` sold `30` units in `30` days -> `ADS = 30 / 30 = 1.0/day`. With `lead_time = 7d`, `safety_stock = 5`, `current_stock = 4`, `pending = 0`:
    $$\text{Reorder Req} = (1.0 \times 7) + 5 = 12 \implies \text{Suggested Qty} = 12 - 4 = \mathbf{8\text{ units}}$$
  - **Example B (Zero Sales History Fallback):** `AL-OUT` has `0` sales, `current_stock = 0`, `min_stock_threshold = 10`, `safety_stock = 5`:
    $$\text{Suggested Qty}_{\text{fallback}} = (10 + 5) - 0 = \mathbf{15\text{ units}} \quad (\text{insufficient\_history})$$
- **When Recommendations May Be Unreliable:**
  1. Brand-new products with fewer than 14 days of trading history.
  2. Seasonal demand spikes (e.g., exam season stationery or festival retail) where past 30-day average under/over-estimates future demand.
  3. One-off bulk B2B orders skewing `ADS` upward.
  4. Unrecorded damaged/lost stock or supplier lead-time delays longer than configured `lead_time_days`.

---

### Algorithm 7 & 8: Asset Warranty Expiry & Maintenance Alerts
- **Warranty Expiry:** Active non-retired assets where `warranty_expiry IS NOT NULL`:
  - `DATEDIFF(warranty_expiry, CURDATE()) < 0` -> **Warranty Expired** (`critical`)
  - `0 <= DATEDIFF(...) <= warranty_alert_days` (default `30`) -> **Warranty Expiring Soon** (`warning`)
- **Maintenance Schedule:** Active non-retired assets with maintenance records where `due_date = COALESCE(next_service_date, service_date)`:
  - `due_date < CURDATE()` -> **Overdue Maintenance** (`critical`)
  - `0 <= DATEDIFF(due_date, CURDATE()) <= maintenance_alert_days` (default `14`) -> **Upcoming Maintenance** (`warning`)

---

## 3. Preventing Duplicate Notifications During Page Refreshes

Every condition maps to a deterministic `alert_key`, such as `low_stock:product:14`, `batch_expired:batch:9`, or `warranty_expiring:asset:3`.

In `AlertService::syncNotifications($orgId)`:
```sql
SELECT id, is_read, message, severity
FROM notifications
WHERE organization_id = :org_id
  AND alert_key = :akey
  AND (is_read = 0 OR DATE(created_at) = CURDATE())
ORDER BY id DESC LIMIT 1;
```
- If an **unread** alert or a **same-day** notification for that `alert_key` already exists, StockWise skips inserting a new row (and only refreshes the message text if quantities changed).
- Therefore, refreshing the dashboard 50 times in a row inserts **0 duplicate rows** (`created = 0`).

---

## 4. Role-Based Confidentiality (RBAC)

| Feature / Alert | Admin | Staff |
| :--- | :---: | :---: |
| Out-of-Stock, Low-Stock, Batch Expiry Alerts | Yes | Yes (Quantities only) |
| Dead Stock & Tied-up Capital | Yes | **Blocked** |
| Overstock & Excess Value | Yes | **Blocked** |
| Restock Recommendations & Estimated Cost | Yes | **Blocked** |
| Warranty & Maintenance Alerts | Yes | **Blocked** |
| Configure Alert Thresholds (`organization_settings`) | Yes | **Blocked (`403`)** |
| Mark Own/Role Notifications Read/Unread | Yes | Yes |
