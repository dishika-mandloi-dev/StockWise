# Phase 09: Business Analytics and Reports

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Phase Status:** Completed (Static Code, RBAC & Zero-Library Chart Audit Passed; Runtime XAMPP PHP + `.env` Verification Pending)  
**Date:** 2026-12-05

---

## 1. End-to-End Architecture: MySQL -> PHP -> Vanilla Canvas & SVG

Phase 09 builds an Admin-only financial and operational analytics engine using **zero external charting libraries** (no Chart.js, D3, or Bootstrap).

> **Simple Hinglish Data Flow:**  
> 1. **MySQL Layer:** `JOIN`, `SUM()`, `COUNT()`, `DATE_FORMAT()`, `GROUP BY`, `HAVING`, aur read-only views (`vw_*`) database ke andar hi data ko summarize kar dete hain.  
> 2. **PHP Layer (`AnalyticsService.php` & `api/analytics.php`):** Date ranges validate karta hai, division-by-zero se bachata hai, aur clean JSON ya formula-safe CSV bhejta hai.  
> 3. **Vanilla JS Layer (`assets/js/analytics.js`):** HTML5 `<canvas>` (HiDPI `devicePixelRatio` scaling + hover tooltips) aur inline `<svg>` donut charts directly browser mein draw karta hai!

### Implemented Files
- **`database/migrations/003_phase09_analytics_views.sql`**: Read-only views `vw_daily_sales_summary`, `vw_category_inventory_valuation`, `vw_supplier_purchase_summary`, and `vw_asset_status_distribution` (complementing `vw_monthly_sales_summary` in `database/schema.sql`).
- **`services/AnalyticsService.php`**: Date-range & granularity validation (`daily`, `monthly`, `yearly`), division-by-zero guards, 8 analytics queries, and formula-safe CSV generation (`sanitizeCsvCell`).
- **`api/analytics.php`**: Strictly Admin-only (`requireRole(['admin'], true)`) JSON report & CSV download endpoint.
- **`admin/reports.php`**: Interactive filter toolbar (`From`, `To`, `Granularity`, `30d`/`90d`/`1 Yr` presets), 6 distinct financial KPI cards, 4 Vanilla charts, tabbed tables, and 9 CSV download buttons.
- **`assets/js/analytics.js`**: Pure HTML5 `<canvas>` grouped bar charts, horizontal valuation chart, inline `<svg>` asset utilization donut, hover tooltips, empty-state handling, and responsive resize redraws.
- **`tests/phase09_analytics_test.php`**: Automated verification of empty datasets, invalid dates, financial math, CSV injection defense, and cross-org isolation.

---

## 2. Financial Distinction: Never Mix These Four Metrics

| Metric | Source Table / Column | Accounting Meaning |
| :--- | :--- | :--- |
| **Sales Revenue** | `SUM(sales.total_amount)` (`status <> 'returned'`) | Total customer billing in the period (selling price net of discount). |
| **Gross Profit** | `SUM(sales.gross_profit)` (`Revenue - SUM(unit_cost_snapshot * qty)`) | Realized trading profit after subtracting historical COGS. |
| **Inventory Valuation (WAC)** | `SUM(products.current_stock * products.weighted_avg_cost)` | Current balance-sheet cost of unsold stock on shelves today. |
| **Purchase Spend** | `SUM(purchases.total_amount)` (`status <> 'cancelled'`) | Cash/payable committed to suppliers during the period. |
| **Maintenance Expenses** | `SUM(maintenance_records.cost)` (`status <> 'cancelled'`) | Operating repair/service cost on physical company assets (separate from COGS!). |

---

## 3. SQL Aggregation Queries, Formulas & Edge-Case Guards

### A. Daily, Monthly, and Yearly Sales & Profit Trends
```sql
SELECT DATE_FORMAT(sale_date, '%Y-%m') AS period_label,
       COUNT(*) AS invoice_count,
       COALESCE(SUM(total_amount), 0.00) AS revenue,
       COALESCE(SUM(total_cost), 0.00) AS cogs,
       COALESCE(SUM(gross_profit), 0.00) AS gross_profit
FROM sales
WHERE organization_id = :org_id
  AND status <> 'returned'
  AND sale_date BETWEEN :from_dt AND :to_dt
GROUP BY period_label
ORDER BY period_label ASC;
```
- **Granularity Switch:** PHP whitelists `daily` (`%Y-%m-%d`), `monthly` (`%Y-%m`), or `yearly` (`%Y`) — never concatenating raw user input into SQL.
- **Formulas (Division-by-Zero Protected):**
  - $\text{Gross Margin \%} = \begin{cases} \frac{\text{Gross Profit}}{\text{Revenue}} \times 100 & \text{if Revenue} > 0 \\ 0 & \text{otherwise} \end{cases}$
  - $\text{Average Order Value (AOV)} = \begin{cases} \frac{\text{Revenue}}{\text{Invoices}} & \text{if Invoices} > 0 \\ 0 & \text{otherwise} \end{cases}$

### B. Category-Wise Inventory Valuation
Uses `LEFT JOIN` from `categories` to active `products` so zero-product categories still stay accurate without dropping data:
$$\text{Category Cost Value} = \sum (\text{current\_stock} \times \text{weighted\_avg\_cost})$$
$$\text{Cost Share \%} = \frac{\text{Category Cost Value}}{\text{Total Inventory Cost Value}} \times 100$$

### C. Best-Selling vs. Slow-Moving vs. Dead-Stock
- **Best-Selling:** `JOIN sale_items` + `sales`, aggregated by net sold units `SUM(quantity - returned_quantity)` with `HAVING units_sold > 0`, ordered descending.
- **Slow-Moving:** Active products with `current_stock > 0`, `LEFT JOIN` to `sale_items` within `[from_dt, to_dt]`, ordered by `units_sold ASC, stock_value DESC`.
- **Dead-Stock Valuation:** Reuses `AlertService` idle rule (`DATEDIFF(CURDATE(), COALESCE(last_sale_date, DATE(created_at))) >= dead_stock_days`) and sums `current_stock * weighted_avg_cost`.

### D. Stock-In vs. Stock-Out Trends (`stock_transactions`)
```sql
SELECT DATE_FORMAT(created_at, '%Y-%m') AS period_label,
       COALESCE(SUM(CASE WHEN quantity_change > 0 THEN quantity_change ELSE 0 END), 0.00) AS stock_in_units,
       COALESCE(SUM(CASE WHEN quantity_change < 0 THEN ABS(quantity_change) ELSE 0 END), 0.00) AS stock_out_units
FROM stock_transactions
WHERE organization_id = :org_id AND created_at BETWEEN :from_dt AND :to_dt
GROUP BY period_label;
```

### E. Asset Utilization & Maintenance Expenses
$$\text{Asset Utilization \%} = \begin{cases} \frac{\text{Assigned Assets}}{\text{Total Non-Retired Assets}} \times 100 & \text{if Active Assets} > 0 \\ 0 & \text{otherwise} \end{cases}$$

---

## 4. Practical Numerical Example (Verified in `tests/phase09_analytics_test.php`)

1. Purchase `10` units @ `₹100.00` (`total = ₹1,000.00`, `paid = ₹400.00` -> `pending_dues = ₹600.00`).
2. Sell `4` units @ `₹180.00`:
   - **Sales Revenue** = `4 × 180 = ₹720.00`
   - **COGS** = `4 × 100 = ₹400.00`
   - **Gross Profit** = `720 - 400 = ₹320.00`
   - **Gross Margin %** = `(320 / 720) × 100 = 44.44%`
3. Remaining Shelf Stock (`6` units):
   - **Inventory Cost Value (WAC)** = `6 × 100 = ₹600.00`
   - **Potential Retail Value** = `6 × 180 = ₹1,080.00`
4. Physical Assets (`2` active: `1` assigned, `1` available) + Maintenance Repair (`₹2,500.00`):
   - **Asset Utilization** = `(1 / 2) × 100 = 50.0%`
   - **Maintenance Expense** = `₹2,500.00` (tracked separately from COGS and Inventory!).

---

## 5. Vanilla `<canvas>` & `<svg>` Chart Rendering + CSV Security

### How Vanilla Canvas Charts Work
1. `setupCanvas(canvas, height)` multiplies canvas pixel dimensions by `window.devicePixelRatio` and calls `ctx.setTransform(dpr, 0, 0, dpr, 0, 0)` so bars and labels stay razor-sharp on Retina/HiDPI displays.
2. Empty datasets draw a clean centered message via `drawEmptyCanvas()` rather than dividing by zero.
3. Each bar stores its bounding rectangle and formatted HTML in `canvas._hitRegions`, enabling live hover tooltips via `mousemove` without any third-party library.
4. The Asset Status donut uses inline `<svg>` `<circle>` elements with `stroke-dasharray` and `stroke-dashoffset` proportional to each status count.

### Spreadsheet Formula Injection Protection (`sanitizeCsvCell`)
When exporting reports to CSV, malicious names such as `=SUM(1+1) Mechanical Keyboard`, `+cmd`, `-2+3`, `@SUM(A1)`, or `\t=evil` could execute formulas in Excel or LibreOffice Calc. `AnalyticsService::sanitizeCsvCell()` checks `preg_match('/^[\t ]*[=+\-@]/', $str)` and prepends a single quote `'`, turning it into harmless literal text (`'=SUM(1+1) Mechanical Keyboard`).

---

## 6. Key Viva Questions & Answers

1. **Why not calculate Gross Profit as `Revenue - Purchase Spend`?**  
   Because unsold stock bought this month sits in Inventory (`current_stock`), not COGS! Realized Gross Profit only subtracts the cost (`unit_cost_snapshot`) of the units actually sold.
2. **Why add `X-Content-Type-Options: nosniff` and formula prefixing (`'`) to CSV exports?**  
   `nosniff` stops browsers from MIME-sniffing CSV as HTML, and prefixing `=`, `+`, `-`, `@`, `\t` with `'` prevents CSV/Spreadsheet Formula Injection attacks.
3. **Why filter `sale_date BETWEEN :from AND :to` BEFORE `GROUP BY` instead of using `vw_monthly_sales_summary` for custom dates?**  
   Views pre-grouped by month lose exact day boundaries (`2026-11-15` to `2026-12-05`); filtering raw `sales` by exact timestamp BEFORE `GROUP BY` ensures partial-month date ranges stay mathematically exact.
