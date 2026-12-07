# Phase 07: Asset Management, Maintenance, and Warranty

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Phase Status:** Completed (Static Code & RBAC Audit Passed; Runtime XAMPP PHP + `.env` Verification Pending)  
**Date:** 2026-12-05

---

## 1. What Was Built in Phase 07

Phase 07 adds the complete **Physical Asset Lifecycle, Assignment, Warranty & Maintenance** system to StockWise, keeping physical company assets (`assets`) cleanly separated from bulk saleable stock (`products`).

> **Simple Hinglish Explanation:**  
> Inventory (`products`) wo saaman hai jo business bechta hai (jaise 50 keyboards stock mein). Lekin **Assets** wo physical cheezein hain jo business khud use karta hai ya employees ko allot karta hai — jaise company laptop, barcode printer, AC, ya office chair. Har ek asset ki apni unique ID (`asset_code`), serial number, warranty date, location, aur assignment history hoti hai!

### Implemented Files
- **`services/AssetService.php`**:
  - Asset Categories CRUD + unique organization `asset_code` generator (`AST-YYYY-XXXX`).
  - Asset Registry (`listAssets`, `getAssetDetail`, `createAsset`, `updateAsset`) with warranty filters (`valid`, `expiring_30`, `expired`), condition, location, and KPI summary.
  - Transactional lifecycle operations using `PDO::beginTransaction()` + `SELECT ... FOR UPDATE`:
    - `assignAsset()` — assigns an `available` asset to an active org employee.
    - `transferAsset()` — atomically closes the current active assignment and opens a linked new assignment (`transfer_from_assignment_id`).
    - `returnAsset()` — closes the active assignment, records `return_condition`, and updates asset status (`available`, `damaged`, or `under_maintenance`).
    - `retireAsset()` — permanently retires/disposes an unassigned asset (`status = 'retired'`) without deleting historical logs.
    - `changeAssetStatus()` — safe status transitions (`available`, `damaged`, `lost`, `under_maintenance`).
  - `listMyAssignedAssets()` — returns only assets currently held by the logged-in user (`returned_at IS NULL`).
- **`services/MaintenanceService.php`**:
  - `listMaintenanceRecords()`, `createMaintenanceRecord()`, `updateMaintenanceStatus()` — schedules preventive/repair maintenance, tracks vendor expenses (`DECIMAL(12,2)`), `next_service_date`, and syncs asset status (`in_progress` -> `under_maintenance`; `completed` -> restores `available`).
  - `listIssues()`, `reportIssue()` (enforces active assignment ownership for Staff), and `resolveIssue()` (Admin).
- **`api/assets.php` & `api/maintenance.php`**: CSRF-protected JSON endpoints with strict server-side RBAC.
- **`admin/assets.php` & `admin/maintenance.php`**: Admin Asset Registry, lifecycle modals, warranty & maintenance console, and Staff issue resolution.
- **`staff/my_assets.php`**: Staff-only view of currently assigned assets and issue reporting modal.
- **`assets/js/assets.js`**: Vanilla ES6+ client controller for Admin Assets, Admin Maintenance/Issues, and Staff Assigned Assets.
- **`includes/layout_sidebar.php`, `admin/dashboard.php`, `staff/dashboard.php`**: Activated Phase 07 navigation links and `Active` status tile.
- **`tests/phase07_asset_test.php`**: Automated CLI verification script covering all lifecycle rules, locks, RBAC, and tenant isolation.

---

## 2. Database Relationships & 1:N Cardinality

All 5 Phase 07 tables live in `database/schema.sql` with `InnoDB`, `utf8mb4_unicode_ci`, and strict `organization_id` scoping:

```
organizations (1) ────────< (N) asset_categories
organizations (1) ────────< (N) assets
asset_categories (1) ─────< (N) assets
assets (1) ───────────────< (N) asset_assignments >──── (1) users (assigned_to_user_id)
assets (1) ───────────────< (N) maintenance_records
assets (1) ───────────────< (N) asset_issues >───────── (1) users (reported_by_user_id)
```

### Cardinality Summary
1. **`asset_categories (1) -> (N) assets`**: One category (e.g., *Laptops*) groups many individual assets; `ON DELETE RESTRICT` prevents deleting a category that still owns assets.
2. **`assets (1) -> (N) asset_assignments`**: One laptop can be assigned many times over its 4-year life, creating an immutable assignment history.
   - **Self-referencing `transfer_from_assignment_id`**: Links a transferred assignment row directly back to the previous assignment row for audit traceability.
3. **`assets (1) -> (N) maintenance_records`**: One asset can undergo many preventive services or repairs over time, accumulating total maintenance cost.
4. **`assets (1) -> (N) asset_issues`**: Employees can report multiple breakdown/damage tickets against an asset over time.

### How Single Active Assignment Is Enforced at Both PHP & MySQL Levels
An asset cannot physically be with two employees at the same time. StockWise enforces this twice (Defense in Depth):
1. **Database Guard (`database/schema.sql`):**
   ```sql
   active_asset_guard BIGINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, asset_id, NULL)) STORED,
   CONSTRAINT uq_one_active_assignment UNIQUE (active_asset_guard)
   ```
   Because MySQL allows multiple `NULL` values in a `UNIQUE` index but rejects duplicate non-NULL values, an asset can have **unlimited historical rows** (`returned_at IS NOT NULL`, guard = `NULL`) and **at most ONE active row** (`returned_at IS NULL`, guard = `asset_id`).
2. **PHP Transaction Lock (`AssetService.php`):**
   Inside `$pdo->beginTransaction()`, `SELECT ... FROM assets WHERE id = ? AND organization_id = ? FOR UPDATE` locks the asset row so concurrent requests cannot double-assign the same asset simultaneously.

---

## 3. Asset Lifecycle Transitions & Historical Preservation

Allowed operational statuses in `assets.status`:
- **`available`** -> can be assigned, sent to `under_maintenance`, marked `damaged`/`lost`, or `retired`.
- **`assigned`** -> can be **transferred**, **returned** (`available` / `damaged` / `under_maintenance`), or moved to `under_maintenance`/`lost`; **cannot be retired or freshly assigned** until returned.
- **`under_maintenance`** -> automatically set when an `in_progress` maintenance record is created; automatically restored to **`available`** when maintenance is marked `completed` (if unassigned).
- **`damaged` / `lost`** -> can be repaired (`under_maintenance`), restored to `available`, or `retired`.
- **`retired`** -> **terminal state**. Historical records (`asset_assignments`, `maintenance_records`, `asset_issues`) remain intact for financial & audit reporting; new assignments, transfers, or maintenance are blocked (`400`).

> **Why never `DELETE` retired assets?**  
> Agar purane laptop ko `DELETE FROM assets` kar diya jaye, toh uska purchase value, kis employee ne kab use kiya, aur kitna repair kharch hua — sab audit history gayab ho jayegi. Isliye StockWise `status = 'retired'` aur `retired_at` + `disposal_notes` set karta hai.

---

## 4. Practical Walkthrough: Laptop Assignment, Damage Report, Repair & Return

Here is the exact end-to-end flow tested in `tests/phase07_asset_test.php`:

1. **Register Asset (Admin — `/admin/assets.php`):**
   - Admin creates category `Laptops` and registers **Dell Latitude 5440** (`AST-LTP-5440`, serial `SN-DL-001`, purchase value `78,000.00`, warranty `+18 months`).
   - Initial `status = 'available'`, `asset_condition = 'excellent'`.
2. **Assign to Employee (Admin -> `AssetService::assignAsset`):**
   - Admin assigns `AST-LTP-5440` to **Rohan** (`Engineering Desk 12`).
   - Inside a PDO transaction: locks asset row, verifies `status === 'available'`, inserts `asset_assignments` row (`returned_at = NULL`), updates `assets.status = 'assigned'`.
   - Trying to assign the same laptop to Priya right now fails with HTTP `409 Conflict`.
3. **Transfer to Another Employee (`AssetService::transferAsset`):**
   - Admin transfers `AST-LTP-5440` from Rohan to **Priya** (`QA Desk 4`).
   - Inside one transaction: sets Rohan's row `returned_at = NOW()` (freeing `active_asset_guard`!) -> inserts Priya's new row with `transfer_from_assignment_id = rohan_assignment_id` -> updates `assets.location`.
4. **Staff Reports Damage (`staff/my_assets.php` -> `MaintenanceService::reportIssue`):**
   - Priya logs in, opens **My Assigned Assets**, sees `AST-LTP-5440`, and submits issue *"Screen flicker & cracked hinge"* (`severity = high`).
   - Server checks `asset_assignments` where `asset_id = ? AND assigned_to_user_id = ? AND returned_at IS NULL`. (If Rohan tries to report an issue on it now, server rejects with `403 Forbidden`.)
5. **Return Damaged Laptop (`AssetService::returnAsset`):**
   - Priya hands the laptop back to IT. Admin clicks **Return** with `return_condition = 'damaged'` and `next_status = 'damaged'`.
   - Transaction closes Priya's assignment (`returned_at = NOW()`), sets `assets.asset_condition = 'damaged'`, `assets.status = 'damaged'`, and moves location to `IT Repair Bench`.
6. **Repair & Maintenance (`admin/maintenance.php` -> `MaintenanceService`):**
   - Admin logs a `repair` maintenance record (`vendor = Dell Authorized Care`, `cost = 4500.00`, `status = 'in_progress'`, `next_service_date = +180 days`). Asset automatically transitions to `under_maintenance`.
   - Once repaired, Admin marks maintenance `completed` and resolves Priya's issue (`status = 'resolved'`). Asset automatically transitions back to `available`, ready for the next employee!

---

## 5. Role-Based Access Control (RBAC) Matrix

| Action / Endpoint | Admin | Staff |
| :--- | :---: | :---: |
| Create / Edit / Retire Assets & Categories | Yes | No (`403`) |
| Assign / Transfer / Return / Change Asset Status | Yes | No (`403`) |
| View All Org Assets, Purchase Value, Maintenance Costs | Yes | No (`403`) |
| Schedule / Update Maintenance & Resolve Issues | Yes | No (`403`) |
| View Own Active Assigned Assets (`/staff/my_assets.php`) | Yes (via `my_assets`) | Yes (Own active only) |
| Report Issue (`POST /api/maintenance.php?action=report_issue`) | Any org asset | **Only currently assigned assets** |

---

## 6. Verification & Viva Readiness

### Checks Executed
- Verified all 9 Phase 07 files exist (`services/AssetService.php`, `services/MaintenanceService.php`, `api/assets.php`, `api/maintenance.php`, `admin/assets.php`, `admin/maintenance.php`, `staff/my_assets.php`, `assets/js/assets.js`, `tests/phase07_asset_test.php`).
- Audited `requireRole`, `requireAuth`, `verifyCsrfToken`, and `includes/icons.php` icon keys.
- Runtime execution in XAMPP (`php -l` and `C:\xampp\php\php.exe tests\phase07_asset_test.php`) remains pending until XAMPP PHP + `.env` are configured locally.

### Top Viva Questions & Answers
1. **Why keep `assets` separate from `products`?**  
   *Products* are fungible quantities bought and sold (`current_stock = 40`), whereas *assets* are individually tracked capital items with serial numbers, depreciation/purchase value, warranty dates, and custodian history.
2. **How does `active_asset_guard` prevent double assignment?**  
   It is a MySQL `STORED` generated column `IF(returned_at IS NULL, asset_id, NULL)` with a `UNIQUE` index. Multiple returned rows (`NULL`) are permitted, while two concurrent unreturned rows for the same `asset_id` violate the unique constraint at the engine level.
3. **Why must `transferAsset()` close the old assignment BEFORE inserting the new one?**  
   Because closing (`returned_at = NOW()`) clears `active_asset_guard` to `NULL` before the new active assignment inserts `asset_id` inside the same `InnoDB` transaction.
4. **How does StockWise preserve asset history on retirement?**  
   Retirement sets `status = 'retired'`, `retired_at`, and `disposal_notes` rather than deleting rows, so past assignments, repair costs, and reported issues stay intact for audits.
