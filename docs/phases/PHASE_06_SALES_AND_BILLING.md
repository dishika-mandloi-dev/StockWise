# Phase 06: Sales and Billing Management — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 06 (Customers, Multi-Product POS, Printable Bills, Cost Snapshots & Returns)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 06 — Sales and Billing Management
- **Purpose of This Phase:** *Business ki kamai sales se hoti hai, aur har bill ke saath inventory aur profit dono accurate rehne chahiye.* Phase 06 builds customer management (with instant Walk-in support), a multi-product POS billing interface, unique sequential invoice numbering (`INV-YYYYMM-XXXX`), printable HTML/CSS bills, automatic stock deduction, historical cost snapshots for true gross profit, and validated sales returns.
- **Problems Solved:**
  1. **Zero Client Price Tampering:** Even though JavaScript calculates a live preview on screen, PHP fetches authoritative `selling_price` and `weighted_avg_cost` directly from MySQL on the server.
  2. **Historical Profit Accuracy (`unit_cost_snapshot`):** Past invoices preserve the exact cost at the time of sale, so future supplier price increases never distort historical gross profit.
  3. **Duplicate Submission Protection:** Double-clicking "Complete Sale" is blocked both by disabling the button in JS and claiming a single-use `submit_token` (`409 Conflict`) on the PHP server.
  4. **Concurrent Overselling & Negative Stock Prevention:** Every item deducts stock through `InventoryService::applyStockMovement('sale_out', ..., $pdo)` with `SELECT ... FOR UPDATE`.
  5. **Over-Return Prevention:** `processReturn()` locks `sale_items` (`FOR UPDATE`) and checks `return_qty <= (quantity - returned_quantity)`.
- **Features Completed:**
  - Customer directory + walk-in billing (`customers`)
  - Multi-product POS billing modal (`shared/sales_view.php`, `assets/js/sales.js`)
  - Sequential invoice & return numbers (`INV-YYYYMM-XXXX`, `RET-YYYYMM-XXXX`)
  - Printable HTML/CSS customer invoice (`shared/invoice_print.php`)
  - Daily & monthly sales summaries + Sales History (`admin/sales.php`, `staff/pos_sales.php`)
  - Validated Sales Returns with optional restocking (`sales_returns`, `sales_return_items`)

---

## B. Concepts Required to Understand This Phase

### 1. Historical Cost Snapshot vs Latest Purchase Price
- Suppose you buy 10 Power Banks at `₹100` (`WAC = ₹100`) and sell 4 units today at `₹200`. Today's profit is `4 × (200 − 100) = ₹400`.
- Next week, supplier cost jumps to `₹200` and you buy 6 more units (`New WAC = ₹150`).
- *Agar aap purane bill ka profit calculate karne ke liye current WAC (`₹150`) use karte, toh pichle hafte ka profit ₹400 se ghat kar ₹200 dikhne lagta — jo bilkul galat hota!*
- Storing `sale_items.unit_cost_snapshot = 100.00` locks the true historical cost permanently.

### 2. Idempotency / Duplicate Submit Token
- On slow networks, users often click **Submit** twice. Attaching a unique `submit_token` (`crypto.randomUUID()`) per POS modal and recording processed tokens in PHP `$_SESSION['used_sale_tokens']` ensures the second request gets `409 Conflict` instead of charging the customer and deducting stock twice!

### 3. Client Preview vs Server Authority
- JavaScript computes `subtotal` and `grand total` immediately so the cashier sees the bill total before clicking Save.
- PHP **never** trusts those JS numbers; it recomputes every line item, discount, tax, `total_amount`, and `gross_profit` from MySQL `products` rows inside the transaction.

---

## C. Files Created or Modified

| File Path | Action | Purpose & Responsibility |
| :--- | :--- | :--- |
| `services/SaleService.php` | Created | Customers CRUD, `createSale` (atomic + snapshots + token guard), `listSales`, `getSaleDetail`, `processReturn` |
| `api/sales.php` | Created | JSON API enforcing `requireAuth(true)`, CSRF, Staff profit hiding, and Admin-only returns |
| `shared/sales_view.php` | Created | Shared KPI summary cards, Sales History filters & Customers tab |
| `admin/sales.php` | Created | Admin organization-wide Sales, Gross Profit & Returns page (`requireRole(['admin'])`) |
| `staff/pos_sales.php` | Created | Staff POS & Personal Sales page (`requireRole(['staff'])`) |
| `shared/invoice_print.php` | Created | Clean `@media print` HTML/CSS invoice (ownership checked; never prints costs) |
| `assets/js/sales.js` | Created | Dynamic POS cart, live totals, `submit_token`, detail modal, return modal & customers |
| `includes/layout_sidebar.php`, `admin/dashboard.php`, `staff/dashboard.php` | Modified | Activated Sales & POS navigation links and Quick Actions |
| `tests/phase06_sale_test.php` | Created | Automated CLI test for multi-item sales, duplicate block, rollback, WAC snapshot, returns & RBAC |

---

## D. Complete Sale Workflow (JS -> PHP -> MySQL -> Invoice -> Rollback)

1. **JS Calculations (`assets/js/sales.js`):**
   - When the POS modal opens, `makeSubmitToken()` generates a one-time `submit_token`.
   - As the cashier picks products, edits quantities, or enters line/invoice discounts or tax, `recalc()` calculates `line = max(0, price * qty - lineDisc)` and `grandTotal = max(0, subtotal - invDisc + tax)` live in the browser.
2. **PHP Validation & Transaction (`api/sales.php` -> `SaleService::createSale()`):**
   - Verifies session (`requireAuth(true)`), CSRF (`verifyCsrfToken()`), and claims `submit_token` (`409` if already used).
   - Opens `$pdo->beginTransaction()`.
   - Generates `INV-YYYYMM-XXXX` inside the transaction (`FOR UPDATE` on latest matching invoice number).
   - Inserts `sales` header row, then loops over each item:
     - Calls `InventoryService::applyStockMovement(['transaction_type' => 'sale_out', ...], $pdo)` — locks product row (`FOR UPDATE`), checks `current_stock >= qty`, deducts stock **once**, logs `sale_out` in `stock_transactions`, and returns `unit_cost_used` (`weighted_avg_cost`).
     - Fetches `selling_price` from `products` on server, computes `line_total`, `line_cost = qty * unit_cost_snapshot`, and `line_profit = line_total - line_cost`.
     - Inserts `sale_items`.
   - Updates `sales` with final `subtotal`, `total_amount`, `total_cost`, and `gross_profit = (subtotal - invoice_discount) - total_cost`.
   - Records `sale_created` in `activity_logs` and executes `$pdo->commit()`.
3. **Rollback Scenario:**
   - If Item #1 succeeds (`4 units` deducted) and Item #2 fails (`99 units > 5 available`), `applyStockMovement` returns failure and `createSale()` calls `$pdo->rollBack()`. Both Item #1's deduction, `stock_transactions`, and the `sales` header vanish cleanly — zero partial invoices!
4. **Printable Invoice (`shared/invoice_print.php`):**
   - Verifies `requireAuth()` and `getSaleDetail()` (which blocks Org B and blocks Staff from printing another user's bill). Renders an A4-ready invoice with `@media print` hiding the Back/Print buttons.

---

## E. Important Code Walkthrough

### 1. Server-Side Cost Snapshot & Profit (`services/SaleService.php`, `createSale`)
```php
$sellingPrice     = round((float) ($prodRow['selling_price'] ?? 0), 2);
$unitCostSnapshot = round((float) ($moveRes['data']['unit_cost_used'] ?? ($prodRow['weighted_avg_cost'] ?? 0)), 2);

$lineTotal  = round($grossLine - $lineDisc, 2);
$lineCost   = round($qty * $unitCostSnapshot, 2);
$lineProfit = round($lineTotal - $lineCost, 2);
```
- **Why it matters:** `selling_price` and `unit_cost_snapshot` both come from the database on the server, never from the browser!

### 2. Return Quantity Cap (`services/SaleService.php`, `processReturn`)
```php
$soldQty       = round((float) $si['quantity'], 2);
$alreadyRet    = round((float) $si['returned_quantity'], 2);
$maxReturnable = round($soldQty - $alreadyRet, 2);

if ($retQty > $maxReturnable) {
    $pdo->rollBack();
    return ['success' => false, 'status' => 422, 'error' => "Return quantity ({$retQty}) exceeds remaining returnable quantity ({$maxReturnable})."];
}
```
- Also reinforced in MySQL by `CHECK (returned_quantity <= quantity)` on `sale_items`!

---

## F. Database Explanation (Tables, Relationships & Joins)

- **`customers (1) -> sales (N)`** (`customer_id` nullable for walk-in buyers).
- **`sales (1) -> sale_items (N) <- products (1)`** (resolving `M:N`).
- **`sales (1) -> sales_returns (N) -> sales_return_items (N) <- sale_items (1)`**.
- **Joins:**
  - `sales LEFT JOIN customers INNER JOIN users` displays customer name (falling back via `COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer')`) and cashier name.
  - `sale_items INNER JOIN products LEFT JOIN product_batches` displays SKU, product name, unit, and batch number.

---

## G. Workflow Diagram (Sale + Atomic Rollback)

```text
POS Modal (JS Live Total + submit_token)
   |-- POST /api/sales.php (X-CSRF-Token)
   v
SaleService::createSale()
   |-- Claim submit_token (409 if duplicate!)
   |-- BEGIN TRANSACTION -> Generate INV-YYYYMM-XXXX
   |-- Loop items:
   |     InventoryService::applyStockMovement('sale_out', $pdo) [FOR UPDATE]
   |       |-- Insufficient stock? --> ROLLBACK EVERYTHING -> HTTP 400
   |       '-- Deduct once + insert stock_transactions + return WAC
   |     Insert sale_items (unit_cost_snapshot, line_profit)
   |-- Update sales totals & gross_profit -> COMMIT!
```

---

## H. Practical Example

1. `Power Bank` (`10` units, `WAC = ₹100`, `Selling = ₹200`) and `Phone Stand` (`5` units, `WAC = ₹50`, `Selling = ₹120`).
2. Staff sells `4 Power Banks` + `2 Phone Stands` -> Total = `₹1,040.00`, Cost = `₹500.00`, Gross Profit = `₹540.00`, Stock becomes `6` and `3`.
3. Later, Admin buys `6 Power Banks @ ₹200` -> `New WAC = ₹150.00`. Checking the earlier invoice still shows `unit_cost_snapshot = ₹100.00` and `gross_profit = ₹540.00`!
4. Admin processes a return of `1 Power Bank` (`restocked = 1`) -> Refund = `₹200.00`, `Power Bank` stock increases `+1` via `sale_return`, and `sales.status` becomes `'partially_returned'`.

---

## I. Testing Procedures & Observed Results

### 1. Checks Actually Executed in Phase 06
| Check | Actual Observed Result | Status |
| :--- | :--- | :---: |
| Phase 06 file inventory | All 8 new PHP/JS/test files present and non-empty | **PASS** |
| RBAC & CSRF guard audit | Confirmed `requireRole(['admin'])` on `admin/sales.php` & `process_return`, `requireRole(['staff'])` on `staff/pos_sales.php`, `requireAuth` on `invoice_print.php` & `api/sales.php`, and `verifyCsrfToken()` on POST | **PASS** |
| XAMPP PHP / `.env` runtime | `php` & `.env` not configured in workspace environment | **BLOCKED (Run in local XAMPP)** |

### 2. Automated & Browser Tests to Run in Your XAMPP
```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
C:\xampp\php\php.exe tests\phase06_sale_test.php
```
Also test `/staff/pos_sales.php`, `/admin/sales.php`, and `/shared/invoice_print.php?id=...` in your browser via XAMPP.

---

## J. Security Explanation

- **No Profit/Cost Exposure to Staff:** `listSales()` and `getSaleDetail()` omit `total_cost`, `gross_profit`, `unit_cost_snapshot`, and `line_profit` when `$role !== 'admin'`, and Staff only see rows where `s.created_by = $_SESSION['user_id']`.
- **Invoice IDOR Prevention:** `/shared/invoice_print.php?id=99` checks `organization_id` (and `created_by` for Staff) — returning `404` on unauthorized IDs.
- **Server Price Integrity:** Manipulating unit price in browser DevTools has zero effect because `SaleService` reads `selling_price` from MySQL.

---

## K. Viva Preparation (12 Key Questions & Answers)

1. **Q: Why must `sale_items` store `unit_cost_snapshot` instead of joining `products.weighted_avg_cost` later?**  
   **A:** Because `products.weighted_avg_cost` changes on future purchases; storing the snapshot at sale time guarantees historical gross profit never changes retroactively.
2. **Q: How does `SaleService` prevent a user from manipulating item prices in Chrome DevTools?**  
   **A:** It ignores client-sent prices and queries `selling_price` directly from the `products` table inside the PHP transaction.
3. **Q: How do you prevent duplicate sale submission on accidental double-click?**  
   **A:** By disabling the submit button in JS during the fetch call AND validating a single-use `submit_token` on the server (`409 Conflict` on replay).
4. **Q: How do you prevent two cashiers from selling the last remaining unit simultaneously?**  
   **A:** `InventoryService::applyStockMovement()` locks the product row with `SELECT ... FOR UPDATE`, forcing the second transaction to wait and then fail cleanly with `"Insufficient stock"`.
5. **Q: How are walk-in customers supported without polluting the `customers` table?**  
   **A:** `sales.customer_id` is nullable (`NULL` for walk-ins) and `walkin_customer_name` stores the optional walk-in label, defaulting to `'Walk-in Customer'`.
6. **Q: How do you guarantee `returned_quantity` can never exceed `quantity` sold?**  
   **A:** PHP locks `sale_items` (`FOR UPDATE`) and rejects `return_qty > (quantity - returned_quantity)`, backed by MySQL `CHECK (returned_quantity <= quantity)`.
7. **Q: Why does `invoice_print.php` hide its toolbar in `@media print`?**  
   **A:** So when printing or saving as PDF (`Ctrl + P`), navigation buttons do not appear on the customer's paper bill.
8. **Q: What happens if a customer returns a damaged item that should NOT go back into sellable stock?**  
   **A:** Unchecking `Restock?` sets `sales_return_items.restocked = 0`, recording the refund without calling `applyStockMovement('sale_return')`.
9. **Q: What is the difference between `Admin` and `Staff` access on Sales?**  
   **A:** Staff can bill customers and view/print their own sales without seeing `total_cost`, `gross_profit`, or `unit_cost_snapshot`; Admin sees all organization sales, profit, and can process returns.
10. **Q: How is sequential invoice numbering (`INV-YYYYMM-XXXX`) kept collision-free?**  
    **A:** `generateSequentialNumber()` queries the latest matching invoice inside the active transaction with `FOR UPDATE`, reinforced by `UNIQUE(organization_id, invoice_number)`.
11. **Q: Why is `gross_profit` calculated as `(subtotal - invoice_discount) - total_cost` excluding `tax_amount`?**  
    **A:** Tax collected on invoices is a tax liability owed to the government, not business profit.
12. **Q: Which SQL function displays customer name cleanly for both registered and walk-in sales?**  
    **A:** `COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer')` after a `LEFT JOIN customers`.

---

## L. Student Learning Checklist & Exercises

- [ ] I can trace every step of `createSale()` from POS click to `sales`, `sale_items`, `stock_transactions`, and `invoice_print.php`.
- [ ] I understand why `unit_cost_snapshot` preserves historical profit.
- [ ] I have run `tests/phase06_sale_test.php` in XAMPP.
- **Exercises:**
  1. Create a sale, then print it using `Ctrl + P` from `shared/invoice_print.php` and verify no internal cost fields appear.
  2. Log in as Staff and inspect the JSON response of `/api/sales.php` in DevTools Network tab to confirm `gross_profit` is absent.

---

## M. Limitations and Next Phase

- **Environment Note:** Runtime tests await local XAMPP + `.env` setup.
- **Next Phase (Phase 07 — Asset Management, Maintenance and Warranty):** Implement Asset Categories, Physical Asset Registry (`assets`), single-active-assignment enforcement (`asset_assignments`), Assign/Return/Transfer/Retire workflows, Staff "My Assets" + Issue Reporting, and Admin Maintenance/Warranty tracking.
