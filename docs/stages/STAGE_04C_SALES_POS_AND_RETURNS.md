# Stage 4C: Sales, POS & Returns — Functional Testing & Guide

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Local Browser Test Tenant:** `Apex Retail & Electronics (Demo)`  
**Stage Status:** **Verified & Completed (CLI 15/15 & Apex Browser Tests Passed)**  
*(Stage 4C verified locally; proceeding to Stage 4D: Assets & Maintenance.)*

---

## 1. How Stage 4C Works (Simple Beginner-Friendly Explanation)

### A. Customer Management (`api/sales.php` -> `SaleService::createCustomer` & `listCustomers`)
- Both **Admin** and **Staff** can view and add customers (name, phone, email, address) or bill a quick **Walk-in Customer** without saving a customer record.
- **Validation:** Blank names and malformed email addresses are rejected with HTTP `422`.
- **RBAC Privacy:** In `api/sales.php` (`action = list_customers`), if the logged-in user is not `admin`, the `total_spent` financial figure is stripped (`unset($c['total_spent'])`) before sending JSON to the browser.

### B. Multi-Product POS Billing & Historical Cost Snapshot (`SaleService::createSale`)
- When Admin (`admin/sales.php`) or Staff (`staff/pos_sales.php`) creates a bill via `assets/js/sales.js`, the browser sends `action = create_sale`, a unique `submit_token`, optional `customer_id` / `walkin_customer_name`, line items (`product_id`, optional `batch_id`, `quantity`, optional item `discount_amount`), invoice `discount_amount`, and `tax_amount`.
- **Server-Side Authority:** The server looks up `selling_price` and `weighted_avg_cost` from `products` in MySQL — browser prices are never trusted.
- **Atomic Stock Deduction (`SELECT ... FOR UPDATE`):** Inside one `PDO` transaction (`beginTransaction` -> `commit`), each product calls `InventoryService::applyStockMovement('sale_out', ..., $pdo)`. If **any** line item has insufficient stock, the entire sale rolls back cleanly (`rollBack()`) so partial invoices are never saved.
- **Historical Profit Integrity (`unit_cost_snapshot`):** Each `sale_items` row freezes `unit_cost_snapshot` at the moment of sale, calculating:
  $$\text{Line Total} = (\text{Qty} \times \text{Selling Price}) - \text{Line Discount}, \quad \text{Gross Profit} = (\text{Subtotal} - \text{Invoice Discount}) - \text{Total Cost}$$
  Future purchase price changes never alter past invoice profits.
- **Duplicate Submit Guard (`submit_token`):** Re-sending an already processed `submit_token` returns HTTP `409` (`Duplicate sale submission detected`) instead of double-billing stock.

### C. Printable Invoices & Sales Returns (`shared/invoice_print.php`, `SaleService::processReturn`)
- **Printable Invoices:** `shared/invoice_print.php` requires login (`requireAuth()`), checks tenant & role ownership via `SaleService::getSaleDetail()`, and hides `unit_cost_snapshot`, `line_profit`, `total_cost`, and `gross_profit` from Staff.
- **Sales Returns (`RET-YYYYMM-XXXX`):** Strictly **Admin-only** (`requireRole(['admin'], true)` in `api/sales.php`). Locks the `sales` and `sale_items` rows (`FOR UPDATE`), prevents returning more than `quantity - returned_quantity`, optionally restores stock via `InventoryService::applyStockMovement('sale_return', ..., $pdo)`, and updates the invoice status to `partially_returned` or `returned`.

---

## 2. Stage 4C Functional Test Plan & Actual Observed Results

| Test ID | Scenario | Expected Result | Actual Status |
| :--- | :--- | :--- | :--- |
| **4C-01** | PHP 8.3.37 syntax lint (`php -l`) on `services\SaleService.php`, `api\sales.php`, `shared\sales_view.php`, `shared\invoice_print.php`, `admin\sales.php`, `staff\pos_sales.php`, `tests\phase06_sale_test.php` | `0` syntax errors (`ALL_7_LINT_PASS`) | **PASS (Sandbox)** |
| **4C-02** | Pure-PHP validation tests (`8/8`): `createCustomer` empty name (`422`) & invalid email (`422`); `createSale` empty items (`422`), negative discount (`422`), negative tax (`422`); `processReturn` missing `sale_id` (`422`), blank reason (`422`), empty items (`422`) | 8/8 validation rejections triggered cleanly | **PASS (Sandbox)** |
| **4C-03** | Code audit: `api/sales.php` RBAC (`process_return` -> `requireRole(['admin'], true)`, `list_customers` strips `total_spent` for non-admin), `shared/invoice_print.php` tenant/role check, `SaleService::createSale` / `processReturn` locking & `submit_token` idempotency | Verified in source inspection | **PASS (Inspected)** |
| **4C-04** | Full DB-backed automated suite `tests\phase06_sale_test.php` (customer creation, multi-item sale + WAC `unit_cost_snapshot` profit, `409` duplicate submit token, insufficient stock rollback, Admin return restock + over-return block, Staff RBAC) | Executed locally against `MySQL80`: **15/15** assertions passed | **PASS (User Verified)** |
| **4C-05** | Live browser tests using `Apex Retail & Electronics (Demo)` Admin & Staff accounts (customer creation, multi-product POS billing, invoice generation, and product return) | Reported successful in browser *(specific financial values and stock quantities not independently verified)* | **PASS (User Reported)** |

---

## 3. Exact Local CLI & Browser Verification Instructions

### Step 1: Run Automated Phase 06 Sales & Returns Test Suite (Local PowerShell)
Run in `C:\Users\dell\Downloads\StockWise` (creates isolated temporary test data and verifies all DB transactions, profit math, returns, and RBAC):
```powershell
& 'C:\xampp\php\php.exe' tests\phase06_sale_test.php
```

### Step 2: Live Browser Testing (`http://localhost/StockWise/`)

#### Part A — Apex Staff Account (`staff.apex@stockwise.local`)
1. Open `Staff POS & My Sales` (`staff/pos_sales.php`).
2. Verify **no purchase costs, unit cost snapshots, or gross profit** columns or KPI cards appear anywhere on the POS page, sales history table, or printable invoice (`shared/invoice_print.php`).
3. Create a customer (test invalid blank name / bad email first -> blocked `422`), then create a multi-product **POS bill** (with optional discount/tax) and submit.
4. Click **Print / View Invoice** and verify the invoice number (`INV-...`), customer name, line items, and totals render cleanly without profit/cost fields.
5. Verify **no Return button** is usable by Staff (server returns `403` on `process_return`), and confirm Staff only sees their own sales (and no `total_spent` on customer rows).
6. Attempt to sell more than available product stock -> verify clear error message and **zero partial stock deduction** in Inventory.

#### Part B — Apex Admin Account (`admin.apex@stockwise.local`)
1. Open `Admin Sales & Billing` (`admin/sales.php`).
2. Verify Admin sees organization-wide sales **plus** `total_cost` and `gross_profit` KPIs/details, and customer `total_spent`.
3. Open the invoice created above and click **Process Return**:
   - First try returning with a blank reason or quantity above purchased qty -> verify validation rejection (`422`).
   - Submit a valid partial or full return (`restocked = Yes`) -> verify stock increases back in Products/Inventory, return number (`RET-...`) is generated, and invoice status updates to `partially_returned` or `returned`.
   - Try returning more than the remaining quantity on the same invoice -> verify rejection (`422` / `400`).

### Step 3: Optional Read-Only MySQL Verification Query
```sql
SELECT invoice_number, subtotal, discount_amount, tax_amount, total_amount, total_cost, gross_profit, status
FROM sales
WHERE organization_id = (SELECT id FROM organizations WHERE name LIKE 'Apex%' LIMIT 1)
ORDER BY id DESC
LIMIT 5;
```

---
*Stage 4C verified and finalized; proceeding to Stage 4D (Assets & Maintenance).*
