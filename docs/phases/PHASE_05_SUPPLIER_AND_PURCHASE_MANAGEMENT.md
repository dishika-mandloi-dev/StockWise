# Phase 05: Supplier and Purchase Management — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 05 (Vendors, Multi-Product Purchase Orders & WAC Costing)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 05 — Supplier and Purchase Management
- **Purpose of This Phase:** *Business mein stock aane ka sabse main source supplier purchases hote hain.* Phase 05 lets Admins manage suppliers, create multi-product purchase orders (`draft`, `ordered`, or `confirmed`), track pending supplier payments (`pending`, `partial`, `paid`), and atomically increase stock, create batches, and recalculate **Weighted Average Cost (WAC)** when a purchase is confirmed — **without ever double-counting inventory**.
- **Problems Solved:**
  1. **Zero Duplicate Stock Increase:** `confirmPurchaseInternal()` locks the `purchases` row (`SELECT ... FOR UPDATE`) and rejects `status === 'confirmed'` with HTTP `409 Conflict`, preventing double stock addition even on double-clicks.
  2. **Single Stock Mechanism Reused:** Instead of writing duplicate SQL updates in `PurchaseService`, confirming a purchase calls `InventoryService::applyStockMovement(..., $pdo)` inside the exact same transaction.
  3. **Accurate Weighted Average Cost (WAC):** Automatically blends existing inventory cost with new supplier unit costs.
  4. **Strict Cost Confidentiality:** Suppliers & Purchases endpoints/pages enforce `requireRole(['admin'])` (`403` for Staff), ensuring Staff never see wholesale purchase costs or vendor balances while still performing non-cost stock-in via Phase 04's `staff/inventory.php`.
- **Features Completed:**
  - Supplier CRUD, search, lead-time configuration & supplier purchase history (`admin/suppliers.php`, `api/suppliers.php`)
  - Multi-product Purchase Entry with invoice reference, date, tax, paid amount, batch # & expiry (`admin/purchases.php`, `api/purchases.php`)
  - Payment status & pending supplier dues tracking (`recordPayment`)
  - Atomic purchase confirmation (`confirmPurchase`) + cancellation (`cancelPurchase`)
  - Admin Dashboard live `monthly_purchases` & `pending_supplier_dues` KPIs

---

## B. Concepts Required to Understand This Phase

### 1. One-to-Many (`1:N`) Relationships in Purchases
- `organizations (1) -> suppliers (N)`
- `suppliers (1) -> purchases (N)`: One supplier sends many purchase invoices.
- `purchases (1) -> purchase_items (N)`: One purchase invoice contains many product line items (`line_total = quantity * unit_cost`).
- `products (1) -> purchase_items (N)`: Together with `purchases -> purchase_items`, this resolves the **Many-to-Many (`M:N`)** relationship between `purchases` and `products`!

### 2. Order Status Lifecycle (`draft` vs `ordered` vs `confirmed` vs `cancelled`)
- **`draft`:** Saved locally; stock unchanged.
- **`ordered`:** Approved PO awaiting delivery from supplier; stock unchanged, **and** counted as `pending_incoming_stock` by `sp_get_restock_recommendations`!
- **`confirmed`:** Goods physically received! Stock increases, batches are created/topped up, WAC recalculates, and `stock_transactions` logs `purchase_in`.
- **`cancelled`:** Voided `draft`/`ordered` PO (`confirmed` purchases cannot be cancelled silently).

### 3. Weighted Average Cost (WAC) Strategy
*Hinglish mein samjhein:* Agar aapke paas pehle se `10` mouse hain ₹100 wale (total value ₹1,000), aur aapne `10` aur mouse ₹120 ke rate se kharide (₹1,200), toh total `20` mouse ki average cost:
$$\text{New WAC} = \frac{(\text{Old Stock} \times \text{Old WAC}) + (\text{Purchased Qty} \times \text{Unit Cost})}{\text{Old Stock} + \text{Purchased Qty}} = \frac{(10 \times 100) + (10 \times 120)}{10 + 10} = ₹110.00$$
Additionally, `purchase_items.unit_cost` preserves the exact historical cost of each invoice forever!

---

## C. Files Created or Modified

| File Path | Action | Purpose & Responsibility |
| :--- | :--- | :--- |
| `services/PurchaseService.php` | Created | Supplier CRUD/history, multi-item POs, atomic confirm, cancel & payment tracking |
| `api/suppliers.php` | Created | Admin-only JSON API for suppliers & vendor purchase history (`403` for Staff) |
| `api/purchases.php` | Created | Admin-only JSON API for purchase list/detail/create/confirm/cancel/payment |
| `admin/suppliers.php` | Created | Admin Suppliers Directory page (`requireRole(['admin'])`) |
| `admin/purchases.php` | Created | Admin Purchases & Supplier Invoices page with KPIs, filters & history |
| `assets/js/purchases.js` | Created | Dynamic multi-line purchase builder, live totals, confirm/pay modals & filters |
| `assets/css/components.css` & `assets/js/ui.js` | Modified | Added `.modal-dialog.modal-wide` support for multi-line purchase modals |
| `includes/layout_sidebar.php` | Modified | Activated `Suppliers` & `Purchases` in Admin sidebar (hidden from Staff) |
| `services/DashboardService.php`, `admin/dashboard.php`, `assets/js/dashboard.js` | Modified | Added real `monthly_purchases` & `pending_supplier_dues` Admin KPIs |
| `tests/phase05_purchase_test.php` | Created | Automated CLI test for multi-item POs, WAC math, duplicate confirm, rollback & org isolation |

---

## D. Purchase-to-Stock Workflow (Step-by-Step)

1. **Browser (`admin/purchases.php` + `assets/js/purchases.js`):** Admin clicks **+ Record Purchase**, selects a Supplier, enters `invoice_reference` (e.g., `SUP-2026-101`), adds multiple product rows (Qty, Unit Cost, optional Batch # & Expiry), chooses `Ordered` or `Confirm & Receive Stock Now`, and clicks **Save Purchase**.
2. **Fetch API -> `api/purchases.php`:** Enforces `requireRole(['admin'], true)` and `verifyCsrfToken()`.
3. **`PurchaseService::createPurchase()`:**
   - Validates supplier belongs to `currentOrgId()` and is active.
   - Checks duplicate `(organization_id, supplier_id, invoice_reference)`.
   - Validates every product line item belongs to `currentOrgId()` and calculates `subtotal`, `total_amount = subtotal + tax_amount`, and `payment_status` (`pending`/`partial`/`paid`) **on the server** (never trusting browser totals!).
   - Opens `$pdo->beginTransaction()`, inserts `purchases` + all `purchase_items`.
   - If `initialStatus === 'confirmed'`, calls `confirmPurchaseInternal($orgId, $adminId, $purchaseId, $pdo)` inside the **exact same transaction**.
   - Commits (or rolls back everything if any line fails!).
4. **`PurchaseService::confirmPurchaseInternal()`:**
   - Locks `purchases` row via `SELECT ... FOR UPDATE` and rejects if already `'confirmed'` (`409`) or `'cancelled'` (`400`).
   - Loops through `purchase_items`, calling `InventoryService::applyStockMovement([... 'transaction_type' => 'purchase_in', 'recalculate_wac' => true, 'unit_cost' => $item['unit_cost'], 'reference_type' => 'purchase', 'reference_id' => $purchaseId], $pdo)`.
   - Links any created/updated `batch_id` back onto `purchase_items.batch_id`.
   - Sets `purchases.status = 'confirmed'` and logs `purchase_confirmed` in `activity_logs`.

---

## E. Important Code Walkthrough

### 1. Duplicate Confirmation Prevention (`services/PurchaseService.php`, `confirmPurchaseInternal`)
```php
$lockStmt = $pdo->prepare(
    "SELECT id, invoice_reference, status
     FROM purchases
     WHERE id = :id AND organization_id = :org_id
     FOR UPDATE"
);
$lockStmt->execute([':id' => $purchaseId, ':org_id' => $orgId]);
$purchase = $lockStmt->fetch();

if ($purchase['status'] === 'confirmed') {
    return ['success' => false, 'status' => 409, 'error' => 'Purchase is already confirmed. Duplicate confirmation blocked.'];
}
```
- **Why this works:** Even if two requests hit Confirm at the exact same millisecond, the second waits for the InnoDB lock, sees `status === 'confirmed'`, and aborts safely without touching stock!

### 2. WAC Recalculation Inside `InventoryService::applyStockMovement()`
```php
if ($updateWac && $isPositive && $unitCostIn !== null && $after > 0) {
    $newWac = round((($before * $oldWac) + ($qty * $unitCostIn)) / $after, 2);
    $newPurchasePrice = $unitCostIn;
}
```

---

## F. Database Explanation (Tables, Foreign Keys & SQL Joins)

- **`suppliers`:** `id` (PK), `organization_id` (FK -> `organizations.id`), `lead_time_days`, `status`.
- **`purchases`:** `id` (PK), `organization_id` (FK), `supplier_id` (FK -> `suppliers.id` `ON DELETE RESTRICT`), `created_by` (FK -> `users.id`), `UNIQUE(organization_id, supplier_id, invoice_reference)`.
- **`purchase_items`:** `id` (PK), `organization_id` (FK), `purchase_id` (FK -> `purchases.id` `ON DELETE CASCADE`), `product_id` (FK -> `products.id` `ON DELETE RESTRICT`), `batch_id` (FK -> `product_batches.id` `ON DELETE SET NULL`).
- **Key Joins:**
  - `suppliers LEFT JOIN purchases` in `listSuppliers()` computes `purchase_count`, `total_purchased`, `total_paid`, and `pending_dues = SUM(total_amount - paid_amount)` per vendor.
  - `purchases INNER JOIN suppliers INNER JOIN users` in `listPurchases()` + `getPurchaseDetail()` displays supplier & creator names cleanly.
  - `purchase_items INNER JOIN products` retrieves SKU, name, and unit of measure alongside historical `unit_cost`.

---

## G. Workflow Diagram (Purchase Confirmation & Rollback)

```text
Admin clicks "Confirm" -> POST /api/purchases.php (requireRole(['admin']) + CSRF)
   |
   v
BEGIN TRANSACTION -> SELECT ... FROM purchases WHERE id=? AND organization_id=? FOR UPDATE
   |-- status == 'confirmed' --> ROLLBACK -> HTTP 409 Duplicate confirmation blocked!
   '-- status == 'draft'/'ordered' -->
         For each line in purchase_items:
           InventoryService::applyStockMovement('purchase_in', recalculate_wac=true, $pdo)
             |-- locks product row (FOR UPDATE)
             |-- creates/updates product_batches
             |-- updates current_stock ONCE + recalculates weighted_avg_cost
             '-- inserts stock_transactions ('purchase_in')
           Update purchase_items.batch_id
         Update purchases.status = 'confirmed'
         Insert activity_logs -> COMMIT!
```

---

## H. Practical Example

1. `Wireless Mouse` (`EL-MOUSE-01`) has `10` units at `WAC = ₹100.00`.
2. Admin creates Purchase `SUP-2026-101` (`status = 'ordered'`, `paid_amount = ₹1,000`) with 2 lines: `10 × Wireless Mouse @ ₹120` (`₹1,200`) + `5 × Mechanical Keyboard @ ₹850` (`₹4,250`). Total = `₹5,450`, `payment_status = 'partial'`.
3. While `'ordered'`, `Wireless Mouse` stock stays `10`.
4. Admin clicks **Confirm**:
   - `Wireless Mouse` stock becomes `20` and `WAC = (10*100 + 10*120) / 20 = ₹110.00`. Lot `LOT-M1` is created in `product_batches`.
   - `Mechanical Keyboard` stock becomes `5` and `WAC = ₹850.00`.
   - Clicking **Confirm** a second time returns `409` and leaves stock at `20` and `5`.
5. Admin records remaining payment `₹4,450` -> `payment_status` becomes `'paid'` and `balance_due = ₹0.00`.

---

## I. Testing Procedures & Observed Results

### 1. Checks Actually Executed in Phase 05
| Check | Actual Observed Result | Status |
| :--- | :--- | :---: |
| Phase 05 file inventory | All 7 new files present and non-empty | **PASS** |
| RBAC & CSRF audit | `admin/suppliers.php`, `admin/purchases.php`, `api/suppliers.php`, `api/purchases.php` all enforce `requireRole(['admin'])` + `verifyCsrfToken()` | **PASS** |
| XAMPP PHP / `.env` runtime | `php` & `.env` not configured in workspace environment | **BLOCKED (Run in local XAMPP)** |

### 2. Automated & Browser Tests to Run in Your XAMPP
```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
C:\xampp\php\php.exe tests\phase05_purchase_test.php
```
Also test in browser via XAMPP: create supplier, create multi-product PO (`Ordered`), verify stock unchanged, click `Confirm`, verify stock + WAC + `Stock History`, try duplicate confirm, record partial/full payment, and verify Staff receives `403` on `/admin/suppliers.php` and `/admin/purchases.php`.

---

## J. Security Explanation

- **Server-Side Totals:** `PurchaseService` ignores any client-calculated `subtotal` or `total_amount` and computes `SUM(quantity * unit_cost) + tax_amount` on the server.
- **Admin-Only Cost Protection:** Staff cannot open `api/suppliers.php`, `api/purchases.php`, `admin/suppliers.php`, or `admin/purchases.php` (`403 Forbidden`).
- **Tenant Validation:** Both `supplier_id` and every `product_id` are verified to belong to `currentOrgId()` before inserting.

---

## K. Viva Preparation (12 Key Questions & Answers)

1. **Q: How is the Many-to-Many relationship between `purchases` and `products` modeled?**  
   **A:** Through the associative line-item table `purchase_items`, giving `purchases (1:N) purchase_items` and `products (1:N) purchase_items`.
2. **Q: Why store `unit_cost` in `purchase_items` if `products` has `purchase_price`?**  
   **A:** Because supplier prices change over time; `purchase_items.unit_cost` preserves the exact historical price paid on that specific invoice.
3. **Q: Why does confirming a purchase never update `products.current_stock` with triggers?**  
   **A:** Because `PurchaseService` delegates to `InventoryService::applyStockMovement(..., $pdo)` inside one transaction, keeping a single stock mutation path and avoiding double-counting.
4. **Q: How do you prevent a user from confirming the same purchase order twice?**  
   **A:** `confirmPurchaseInternal()` runs `SELECT ... FROM purchases WHERE id=? AND organization_id=? FOR UPDATE` and returns `409 Conflict` if `status === 'confirmed'`.
5. **Q: Explain Weighted Average Cost (WAC) with a numerical example.**  
   **A:** If 10 units exist at ₹100 and 10 more are bought at ₹120, `New WAC = (10*100 + 10*120) / 20 = ₹110`.
6. **Q: What is the difference between `draft`, `ordered`, and `confirmed` purchase statuses?**  
   **A:** `draft` is unsubmitted, `ordered` is awaiting supplier delivery (counted as incoming stock in restock recommendations), and `confirmed` means goods were received into inventory.
7. **Q: What happens if line #2 of a 3-line purchase fails validation?**  
   **A:** `$pdo->rollBack()` cancels the entire transaction so neither the `purchases` header nor line #1's stock update is saved.
8. **Q: How are pending supplier payments tracked?**  
   **A:** `purchases` stores `total_amount`, `paid_amount`, and `payment_status` (`pending`, `partial`, `paid`); `recordPayment()` locks the row, blocks overpayments, and updates status.
9. **Q: Why can't Staff view `admin/purchases.php` or `admin/suppliers.php`?**  
   **A:** Purchase records contain confidential wholesale `unit_cost` and vendor balances; RBAC rules restrict supplier/purchase management strictly to `admin`.
10. **Q: What does `UNIQUE(organization_id, supplier_id, invoice_reference)` enforce?**  
    **A:** It prevents recording the same supplier's invoice twice inside the same organization while allowing different suppliers or organizations to reuse numbers.
11. **Q: Why use `LEFT JOIN purchases` in `listSuppliers()`?**  
    **A:** So newly added suppliers with zero purchases still appear with `purchase_count = 0` and `pending_dues = 0.00`.
12. **Q: Why does `purchase_items.purchase_id` use `ON DELETE CASCADE` while `product_id` uses `ON DELETE RESTRICT`?**  
    **A:** If an unconfirmed draft purchase is ever removed at DB level, its orphan lines shouldn't stay, whereas a `product` referenced in purchase history must never be hard-deleted.

---

## L. Student Learning Checklist & Exercises

- [ ] I can calculate Weighted Average Cost (WAC) after a confirmed purchase.
- [ ] I understand how `confirmPurchaseInternal()` shares `$pdo` with `InventoryService::applyStockMovement()`.
- [ ] I have run `tests/phase05_purchase_test.php` in XAMPP.
- **Exercises:**
  1. Confirm a 2-item purchase in the UI and verify both `products.weighted_avg_cost` and `stock_transactions` (`transaction_type = 'purchase_in'`) in MySQL Workbench.
  2. Call `CALL sp_get_restock_recommendations(1);` while a purchase is `'ordered'` vs `'confirmed'` and observe how `pending_incoming_stock` updates!

---

## M. Limitations and Next Phase

- **Environment Note:** Runtime tests await local XAMPP + `.env` setup.
- **Next Phase (Phase 06 — Sales and Billing):** Implement Customers + walk-in billing, multi-product POS sales, unique invoice numbers, printable HTML/CSS invoices, `unit_cost_snapshot` historical gross profit, and validated Sales Returns.
