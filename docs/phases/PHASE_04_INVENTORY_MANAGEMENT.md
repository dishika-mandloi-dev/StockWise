# Phase 04: Inventory Management — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 04 (Categories, Products, Batches & Atomic Stock Engine)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 04 — Inventory Management
- **Purpose of This Phase:** *Inventory kisi bhi retail, medical, ya warehouse business ka heart hota hai.* Phase 04 builds the complete product catalog, batch/expiry tracker, and StockWise's **single transactional stock mutation engine** (`InventoryService::applyStockMovement()`). Every future module (Purchases in Phase 05, Sales in Phase 06) will reuse this exact engine so stock is never updated twice or corrupted under concurrent requests.
- **Problems Solved:**
  1. **Zero Negative Stock:** Both PHP row-locked validation (`SELECT ... FOR UPDATE`) and MySQL `CHECK (current_stock >= 0)` guarantee stock can never drop below `0`.
  2. **Single Stock Mutation Path:** Opening stock, Stock-In, Stock-Out, Damaged, Lost, and Adjustments ALL flow through `applyStockMovement()`, updating `products.current_stock` **once** and writing one immutable row to `stock_transactions`.
  3. **No Module Duplication:** Admin (`admin/products.php`, `admin/inventory.php`) and Staff (`staff/inventory.php`) share `shared/inventory_view.php`, `assets/js/inventory.js`, `api/products.php`, `api/inventory.php`, and `InventoryService.php` — with strict server-side RBAC hiding purchase prices, WAC, product editing, and manual adjustments from Staff.
  4. **Safe Deactivation:** Historical products are deactivated (`status = 'inactive'`) instead of permanently deleted, preserving past audit trails.
- **Features Completed:**
  - Product Categories CRUD & status toggle (`categories`)
  - Products CRUD, org-unique SKU generator, search/filter/sort/pagination & summary cards (`products`)
  - Product Batches & Expiry tracking (`product_batches`)
  - Stock-In, Stock-Out, Damaged/Lost (mandatory reason), Admin Adjustments (mandatory reason), and paginated Stock Transaction History (`stock_transactions`)
  - Real inventory KPIs reflected automatically on Admin & Staff Dashboards (`DashboardService`)

---

## B. Concepts Required to Understand This Phase

### 1. ACID Transactions & Concurrency Control (`SELECT ... FOR UPDATE`)
- **Atomicity:** In `applyStockMovement()`, updating `products.current_stock`, updating `product_batches.quantity_remaining`, inserting `stock_transactions`, and recording `activity_logs` all succeed together (`commit()`) or fail together (`rollBack()`).
- **Consistency:** `before + delta = after >= 0`, enforced by PHP checks AND MySQL `CHECK` constraints.
- **Isolation (Preventing Race Conditions):** *Hinglish mein samjhein:* Maan lijiye ek product ke sirf `3` pieces bache hain, aur do staff members ek hi second mein `2-2` pieces nikalte hain. Bina lock ke dono PHP requests `3` padh lete aur stock `-1` ho jata! `SELECT ... FOR UPDATE` pehli transaction ke `commit()` tak us product row ko **lock** kar deta hai, toh doosri transaction wait karti hai, phir `1` piece dekhti hai aur cleanly `"Insufficient stock"` error dikha deti hai!
- **Durability:** Once MySQL InnoDB executes `commit()`, the balance and ledger entry are permanently saved to disk.

### 2. Soft Deactivation vs Hard `DELETE`
- Once a product has stock transactions (or invoices in Phases 05–06), deleting it would break financial history or fail `ON DELETE RESTRICT` foreign keys. Setting `status = 'inactive'` hides it from active operations while preserving every historical ledger row.

### 3. SQL Allowlisting for Dynamic `ORDER BY`
- PDO prepared statements cannot bind column names (`ORDER BY :col` becomes a string literal, not a column!). So `InventoryService::listProducts()` maps user input (`sort_by`) through a strict PHP `$sortMap` allowlist (`'name' => 'p.name'`, `'current_stock' => 'p.current_stock'`, etc.) — making `ORDER BY` 100% immune to SQL Injection!

---

## C. Files Created or Modified

| File Path | Action | Purpose & Responsibility |
| :--- | :--- | :--- |
| `services/InventoryService.php` | Created | Categories CRUD, Products CRUD/search/sort/pagination, SKU generator, Batches, `applyStockMovement()`, History |
| `api/products.php` | Created | JSON API for categories, products, details & SKU generation (Admin-only writes; Staff cost-filtered reads) |
| `api/inventory.php` | Created | JSON API for batches, stock transaction history & `stock_movement` (Staff blocked from adjustments) |
| `shared/inventory_view.php` | Created | Reusable HTML shell content for Summary Cards, Tabs, Filters & Tables (Admin & Staff) |
| `admin/products.php` | Created | Admin Products & Categories entry page (`requireRole(['admin'])`) |
| `admin/inventory.php` | Created | Admin Stock Movements & Ledger entry page (`requireRole(['admin'])`) |
| `staff/inventory.php` | Created | Staff Inventory & Stock-In/Out/Damaged/Lost entry page (`requireRole(['staff'])`) |
| `assets/js/inventory.js` | Created | Vanilla JS Fetch controller for tabs, debounced search, pagination, modals & movements |
| `assets/css/components.css` | Modified | Added reusable `.tabs-bar`, `.filter-toolbar`, and `.pagination-bar` styles |
| `includes/layout_sidebar.php` | Modified | Activated Inventory links for Admin and Staff sidebars |
| `admin/dashboard.php` & `staff/dashboard.php` | Modified | Activated Inventory quick action buttons & module status badge |
| `tests/phase04_inventory_test.php` | Created | Automated CLI verification of CRUD, movements, rollbacks, RBAC & org isolation |

---

## D. Detailed Walkthrough: CRUD, Fetch API, PHP & MySQL

### 1. Product Creation with Opening Stock (`InventoryService::createProduct`)
1. **Browser (`assets/js/inventory.js`):** Admin clicks **+ Add Product**, fills the `StockWiseUI.openModal()` form (optionally clicking **Auto** to call `GET /api/products.php?resource=generate_sku&name=...`), and clicks **Create Product**.
2. **Fetch API:** `StockWiseAPI.post('/api/products.php', { action: 'create_product', ... })` attaches `X-CSRF-Token` header.
3. **API (`api/products.php`):** Enforces `requireRole(['admin'], true)` and `verifyCsrfToken()`.
4. **Service (`InventoryService::createProduct`):**
   - Verifies `$categoryId` belongs to `currentOrgId()` (`SELECT id FROM categories WHERE id = :cid AND organization_id = :org_id`).
   - Checks org-unique SKU (`uq_products_org_sku`).
   - Begins transaction, inserts the product with `current_stock = 0.00`.
   - If `initial_stock > 0`, calls `applyStockMovement(['transaction_type' => 'stock_in', ...], $pdo)` inside the **same** transaction so opening stock also creates a `product_batches` row (if batch # given) and a `stock_transactions` ledger entry!
   - Commits atomically!

### 2. Search, Filter, Sort & Pagination (`InventoryService::listProducts`)
- Builds `WHERE p.organization_id = :org_id` + optional `p.status`, `p.category_id`, `LIKE :search_name / :search_sku`, and `stock_state` (`out`, `low`, `normal`).
- Runs `COUNT(*)` for `total_pages`, then runs `INNER JOIN categories c ON c.id = p.category_id ... ORDER BY {$orderColumn} {$sortDir} LIMIT :limit OFFSET :offset`.
- Conditionally selects `p.purchase_price, p.weighted_avg_cost` and `SUM(current_stock * weighted_avg_cost)` **only** when `$role === 'admin'`.

### 3. Stock Movement Flow (`InventoryService::recordManualMovement` -> `applyStockMovement`)
1. Browser opens **Record Stock Movement** modal. Staff sees only `stock_in`, `stock_out`, `damaged`, `lost`; Admin also sees `adjustment_in`, `adjustment_out`.
2. When `damaged`, `lost`, `adjustment_in`, or `adjustment_out` is selected, `reason` becomes mandatory (`422` if blank).
3. `applyStockMovement()` locks the `products` row (`FOR UPDATE`), checks `status === 'active'`, validates `after = before + delta >= 0`, locks/updates `product_batches` if specified, updates `products.current_stock`, inserts `stock_transactions`, logs to `activity_logs`, and commits!

---

## E. Important Code Walkthrough

### 1. Shared Transaction Support (`services/InventoryService.php`, `applyStockMovement`)
```php
$pdo = $externalPdo ?? getDB();
$ownsTx = ($externalPdo === null);
if ($ownsTx) {
    $pdo->beginTransaction();
}
...
$lockStmt = $pdo->prepare(
    "SELECT id, name, current_stock, weighted_avg_cost, purchase_price, track_batches, status
     FROM products
     WHERE id = :id AND organization_id = :org_id
     FOR UPDATE"
);
```
- **Why `$externalPdo` is huge for Phases 05 & 06:** When a Purchase or Sale runs in Phases 05–06, `PurchaseService` or `SaleService` opens ONE transaction and passes its `$pdo` into `applyStockMovement($params, $pdo)`. If item #3 of a 5-item bill fails for insufficient stock, the entire sale AND items #1 and #2 roll back together cleanly!

### 2. RBAC Column Filtering (`InventoryService::listProducts`)
```php
$costCols = $isAdmin
    ? 'p.purchase_price, p.weighted_avg_cost,'
    : '';
```
- Staff queries literally never request `purchase_price` or `weighted_avg_cost` from MySQL.

---

## F. Database Explanation (Tables, Joins & Calculations)

- **Tables Used:**
  - `categories` (`UNIQUE(organization_id, name)`)
  - `products` (`UNIQUE(organization_id, sku)`, `CHECK(current_stock >= 0)`)
  - `product_batches` (`UNIQUE(organization_id, product_id, batch_number)`, `CHECK(quantity_remaining >= 0)`)
  - `stock_transactions` (`ENUM` types, `quantity_before`, `quantity_change`, `quantity_after`, `unit_cost_snapshot`, protected by `trg_stock_transactions_no_delete`)
  - `activity_logs` & `organization_settings` (`currency_symbol`)
- **Joins Used:**
  - `categories LEFT JOIN products` -> counts products per category even when a category has `0` products.
  - `products INNER JOIN categories` -> displays category name alongside every product row.
  - `stock_transactions INNER JOIN products INNER JOIN users LEFT JOIN product_batches` -> displays product SKU/name, employee/admin actor name, and optional batch number in the ledger.
- **Stock Calculation Rule:**
  $$\text{Quantity After} = \text{Quantity Before} + \Delta \quad (\text{where } \Delta > 0 \text{ for in, } \Delta < 0 \text{ for out, and } \text{Quantity After} \ge 0)$$

---

## G. Workflow Diagram (Stock-Out Concurrency & Rollback)

```text
[Browser Modal] --POST /api/inventory.php (X-CSRF-Token)--> [requireAuth + verifyCsrfToken]
   |
   v
[InventoryService::recordManualMovement] --checks $role allowed types & mandatory reason-->
   |
   v
[applyStockMovement] --> BEGIN TRANSACTION
   |--> SELECT ... FROM products WHERE id=? AND organization_id=? FOR UPDATE (Row Locked)
   |--> $after = $before + $delta
   |--> Is $after < 0 ?
   |      |-- YES --> ROLLBACK -> HTTP 400 "Insufficient stock" (Balance unchanged!)
   |      '-- NO  --> Update batch (if set) -> Update products.current_stock ONCE
   |                  -> INSERT stock_transactions -> INSERT activity_logs -> COMMIT
```

---

## H. Practical Example (Amoxicillin Batch & Damaged Stock)

1. Admin creates category **Antibiotics** and product **Amoxicillin 500mg** (`SKU: MED-AMOX-500`, Purchase: `₹45`, Selling: `₹80`, Min Threshold: `10`, Initial Stock: `20`, Batch: `B-2026-01`).
   - `products.current_stock` becomes `20.00`, `product_batches.quantity_remaining` = `20.00`, and `stock_transactions` records `stock_in: 0 -> 20 (+20)`.
2. Staff logs **Stock In (+5)** -> `20 -> 25`.
3. Staff notices 3 damaged strips and submits **Damaged (-3)** with empty reason -> rejected (`422 Mandatory reason required`). Staff submits again with `"Water damaged strip"` -> `25 -> 22`, ledger records `damaged: 25 -> 22 (-3)`.
4. Staff tries **Stock Out (-999)** -> rejected (`400 Insufficient stock`), balance stays `22`, no broken ledger row created.

---

## I. Testing Procedures & Observed Results

### 1. Checks Actually Executed in Phase 04
| Check | Actual Observed Result | Status |
| :--- | :--- | :---: |
| Phase 04 file inventory | All 9 new PHP/JS/test files present and non-empty | **PASS** |
| RBAC & CSRF guard audit | Confirmed `requireRole(['admin'])` on Admin pages & `POST api/products.php`; `requireRole(['staff'])` on `staff/inventory.php`; `verifyCsrfToken()` on all POST endpoints | **PASS** |
| XAMPP PHP / `.env` runtime | `php` and `C:\xampp\php\php.exe` not found in workspace environment; `.env` not created yet | **BLOCKED (Run in local XAMPP)** |

### 2. Automated & Browser Tests to Run in Your XAMPP
```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
C:\xampp\php\php.exe tests\phase04_inventory_test.php
```
Then open `/admin/products.php`, `/admin/inventory.php`, `/admin/dashboard.php`, `/staff/inventory.php`, and `/staff/dashboard.php` in your browser to test CRUD, search/filter/sort/pagination, stock operations, error toasts, and `403` Staff restrictions.

---

## J. Security Explanation

- **RBAC Write Protection:** Staff calling `POST /api/products.php` receive `403`; Staff calling `POST /api/inventory.php` with `adjustment_in`/`adjustment_out` receive `403`.
- **Cost Confidentiality:** `purchase_price`, `weighted_avg_cost`, `unit_cost`, and `unit_cost_snapshot` are omitted at the SQL level for Staff.
- **Cross-Org Isolation:** Category ownership, product locks, batch lookups, and history queries all bind `organization_id = $_SESSION['organization_id']`.

---

## K. Viva Preparation (12 Key Questions & Answers)

1. **Q: Why does `InventoryService::createProduct()` insert `current_stock = 0` and then call `applyStockMovement()`?**  
   **A:** So even opening stock passes through the single transactional stock writer and creates an auditable `stock_transactions` entry.
2. **Q: Why use `SELECT ... FOR UPDATE` inside `applyStockMovement()`?**  
   **A:** It locks the product row in InnoDB until commit, preventing two concurrent stock-outs from overselling into negative inventory.
3. **Q: How do you guarantee a stock operation updates the balance exactly once?**  
   **A:** There are zero stock-mutating MySQL triggers; PHP `InventoryService::applyStockMovement()` is the sole code path updating `products.current_stock`.
4. **Q: Why can't PDO bind column names in `ORDER BY`?**  
   **A:** Bound parameters represent SQL values (literals), not identifiers. We safely map `sort_by` through an explicit PHP allowlist array `$sortMap`.
5. **Q: Why do `damaged`, `lost`, and `adjustment_*` require a mandatory reason?**  
   **A:** To prevent unexplained stock shrinkage and keep an accountable audit trail for business owners.
6. **Q: How do you protect historical inventory data when a product is discontinued?**  
   **A:** We soft-deactivate it (`status = 'inactive'`) instead of running `DELETE`, preserving all linked `stock_transactions` and future invoices.
7. **Q: Why does `categories` use `LEFT JOIN products` in `listCategories()`?**  
   **A:** So newly created categories with `0` products still appear in the table instead of being hidden by an `INNER JOIN`.
8. **Q: What happens if a database error occurs mid-transaction after `products` updated but before `stock_transactions` inserted?**  
   **A:** `catch (Throwable $e)` calls `$pdo->rollBack()`, reverting the `products` update so balance and ledger never drift out of sync.
9. **Q: How are Staff blocked from seeing wholesale costs?**  
   **A:** Both the SQL `SELECT` lists in `InventoryService` and the HTML columns in `shared/inventory_view.php` / `inventory.js` check `$role === 'admin'`.
10. **Q: Why accept `?PDO $externalPdo` in `applyStockMovement()`?**  
    **A:** So upcoming multi-item Purchases (Phase 05) and Sales (Phase 06) can wrap all items + stock updates in one shared atomic transaction.
11. **Q: How is `sku` kept unique per business without blocking other businesses?**  
    **A:** Via composite unique constraint `UNIQUE KEY uq_products_org_sku (organization_id, sku)` in MySQL and pre-insert checks in PHP.
12. **Q: What is the difference between `stock_out` and `adjustment_out`?**  
    **A:** `stock_out` is operational dispatch allowed for Staff and Admin; `adjustment_out` is an audit/count correction restricted strictly to Admin.

---

## L. Student Learning Checklist & Exercises

- [ ] I can trace `POST /api/inventory.php` -> `applyStockMovement()` -> `FOR UPDATE` -> `stock_transactions`.
- [ ] I understand all 4 ACID properties in the context of an inventory deduction.
- [ ] I have run `tests/phase04_inventory_test.php` in XAMPP.
- **Exercises:**
  1. Inspect `stock_transactions` in MySQL Workbench after running `phase04_inventory_test.php` and verify `quantity_before + quantity_change = quantity_after` for every row.
  2. Test trying to set `current_stock = -1` directly in MySQL Workbench and observe `chk_products_non_negative`.

---

## M. Limitations and Next Phase

- **Environment Note:** Runtime PHP/MySQL execution awaits your local XAMPP + `.env` setup.
- **Boundaries Respected:** Purchase orders/supplier invoices (Phase 05) and customer sales invoices (Phase 06) are intentionally deferred.
- **Next Phase (Phase 05 — Supplier and Purchase Management):** Build Suppliers CRUD, multi-item Purchase Orders, supplier payment status tracking, and automatic stock + batch + Weighted Average Cost (WAC) updates upon purchase confirmation.
