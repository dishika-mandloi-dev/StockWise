# Stage 4B: Inventory, Suppliers & Purchases — Functional Testing & Guide

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Browser Test Tenant:** `NovaTech Electronics`  
**Stage Status:** **Verified & Completed (CLI 22/22 + 21/21 & Apex Browser Tests Passed)**  
*(Stage 4B approved; proceeding to Stage 4C: Sales, POS & Returns.)*

---

## 1. How Stage 4B Works (Beginner-Friendly Explanation)

### A. Product & Category Management (`admin/products.php` -> `api/products.php` -> `InventoryService`)
- **Admin:** Creates/edits categories, creates products with org-unique `sku` (`UQ (organization_id, sku)`), `purchase_price`, `selling_price`, `min_stock_threshold`, `safety_stock`, and optional `track_batches` + opening stock (`initial_stock`). Uses `status = 'inactive'` rather than deleting historical records.
- **Staff (`staff/inventory.php`):** Views products and stock counts, **but** `InventoryService` strictly omits `purchase_price`, `weighted_avg_cost`, `total_inventory_value`, `batch.unit_cost`, and `stock_transactions.unit_cost_snapshot`.

### B. Single-Path Atomic Stock Movements & Batches (`InventoryService::applyStockMovement`)
- Every stock change (manual `stock_in`, `stock_out`, `damaged`, `lost`, `adjustment_in`/`adjustment_out`, `purchase_in`, `sale_out`, `sale_return`) goes through **one** function inside a MySQL `PDO` transaction (`beginTransaction` -> `SELECT ... FROM products ... FOR UPDATE` -> `commit`).
- **Why `SELECT ... FOR UPDATE`?** Locks that product row so two concurrent users cannot oversell or create negative stock (`CHECK (current_stock >= 0)` also guards at MySQL level).
- **Mandatory Reason Rule:** `damaged`, `lost`, `adjustment_in`, and `adjustment_out` require a non-empty reason (`422`).
- **Immutability:** Every change appends a row to `stock_transactions` (`quantity_before`, `quantity_change`, `quantity_after`), protected from deletion by `trg_stock_transactions_no_delete`.

### C. Suppliers & Purchases + Weighted Average Cost (`admin/suppliers.php`, `admin/purchases.php` -> `PurchaseService`)
- Purchases can be saved as `ordered` (draft/pending — **stock does NOT increase yet**) or `confirmed`.
- On **Confirm Purchase**, `PurchaseService` starts one transaction, calls `InventoryService::applyStockMovement('purchase_in', ..., $pdo)` for each line item (creating `product_batches` if `batch_number` is given), increments stock **exactly once**, and updates **Weighted Average Cost (WAC)**:
  $$\text{New WAC} = \frac{(\text{Stock Before} \times \text{Old WAC}) + (\text{Purchased Qty} \times \text{Unit Cost})}{\text{Stock Before} + \text{Purchased Qty}}$$
- **Pending Payables:** `recordPayment()` tracks partial vs. paid supplier balances and blocks overpayment (`amount > total_amount - paid_amount`).

---

## 2. Stage 4B Functional Test Plan & Actual Results

| Test ID | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :---: |
| **4B-01** | PHP 8.3.37 syntax lint across all 14 Stage 4B files | `0` syntax errors | **PASS (Sandbox)** |
| **4B-02** | Pure-PHP validation (`createCategory` empty name `422`, negative price/initial_stock `422`, bad date `422`, Staff blocked from `adjustment_in` `403`, missing adjustment reason `422`, manual `purchase_in` `403`, empty supplier/items `422`) | 9/9 rejections triggered cleanly | **PASS (Sandbox)** |
| **4B-03** | Bug caught & fixed during inspection | `tests/phase08_alerts_test.php`, `phase09_analytics_test.php`, and `phase11_security_and_regression_test.php` passed `'current_stock'` instead of `'initial_stock'` to `createProduct()`; corrected to `'initial_stock'` | **FIXED** |
| **4B-04** | `tests/phase04_inventory_test.php` (`22/22`) & `tests/phase05_purchase_test.php` (`21/21`) — SKU `409`, negative stock block, single stock increase, different-price WAC (`100 -> 110`), blank damage reason, rollback, overpayment, cross-org `404` | Executed locally against `MySQL80`: **22/22** and **21/21** assertions passed | **PASS (User Verified)** |
| **4B-05** | Manual browser verification (Apex Admin & Staff accounts): Purchase confirmation, partial & complete payments, overpayment rejection, damaged stock (`11 -> 9`), insufficient stock rejection, and Staff RBAC *(different-price WAC & blank damage reason verified via CLI only)* | All tested flows passed in browser | **PASS (User Verified)** |

---

## 3. Local Commands & NovaTech Electronics Browser Test Steps

### Step 1: Run Automated Inventory & Purchase CLI Suites
```powershell
& 'C:\xampp\php\php.exe' tests\phase04_inventory_test.php
& 'C:\xampp\php\php.exe' tests\phase05_purchase_test.php
```

### Step 2: NovaTech Electronics Browser Testing (`http://localhost/StockWise/`)
Log in as **NovaTech Electronics Admin**:
1. **Categories & Products (`admin/products.php`):**
   - Create Category **`Smart Sensors`** (and test invalid empty name -> blocked).
   - Create Product **`NT-SENS-01` — Temp Sensor Module** (`track_batches = Yes`, `purchase_price = 100.00`, `selling_price = 180.00`, `initial_stock = 10`, `min_stock_threshold = 5`, `batch_number = NT-B1`, expiry next year).
   - Try creating another product with duplicate SKU **`NT-SENS-01`** -> verify `409` duplicate SKU error.
2. **Suppliers & Purchases + WAC (`admin/suppliers.php` -> `admin/purchases.php`):**
   - Add Supplier **`Nova Components Ltd`**.
   - Create Purchase Order for **`Nova Components Ltd`**: `10` units of `NT-SENS-01` @ `₹120.00` (Batch `NT-B2`), status **`Ordered`** (`paid_amount = 0`). Confirm stock stays `10`.
   - Click **Confirm Purchase** -> verify `NT-SENS-01` stock is now `20`, **WAC** updated to **`₹110.00`** (`(10*100 + 10*120)/20`), and both `NT-B1` & `NT-B2` appear in Batches.
   - Record partial payment `₹500.00` (`partial`, balance `₹700.00`) and verify trying to pay `₹900.00` (> remaining balance) is rejected.
3. **Stock Movements & Negative Stock (`admin/inventory.php`):**
   - Log **`damaged`** `2` units without reason -> verify mandatory reason error (`422`); add reason `"Damaged in testing"` -> stock drops `20 -> 18`.
   - Try **`stock_out`** `50` units -> verify insufficient stock (`400`) and stock stays `18`.
4. **Staff Cost Confidentiality (`staff/inventory.php`):**
   - Log in as NovaTech Staff -> open `/staff/inventory.php` -> confirm `NT-SENS-01` shows stock (`18`) and selling price (`₹180.00`), **NO purchase price or WAC**, and direct visit to `/admin/purchases.php` returns `403`.
5. **Verify DB Ledger (`MySQL80`):**
   ```powershell
   & 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p -e "SELECT sku, current_stock, weighted_avg_cost FROM stockwise_db.products WHERE sku='NT-SENS-01'; SELECT transaction_type, quantity_change, quantity_before, quantity_after FROM stockwise_db.stock_transactions ORDER BY id DESC LIMIT 5;"
   ```

Please share your Stage 4B CLI and NovaTech browser results when ready before we proceed to **Stage 4C**.
