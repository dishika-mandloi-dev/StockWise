# Stage 4D: Assets & Maintenance — Functional Testing & Guide

**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Local Browser Test Tenant:** `Apex Retail & Electronics (Demo)`  
**Stage Status:** **Verified & Completed (CLI 25/25 & Apex Browser Tests Passed)**  
*(Stage 4D verified locally; proceeding to Stage 4E.)*

---

## 1. How Stage 4D Works (Simple Beginner-Friendly Explanation)

### A. Physical Asset Registry (`admin/assets.php` -> `api/assets.php` -> `AssetService`)
- Physical company equipment (laptops, scanners, printers, furniture) is tracked in **`assets`** and **`asset_categories`**, completely separate from saleable `products`.
- **Unique Asset Code:** `createAsset()` supports custom codes (`UQ (organization_id, asset_code)`, returning HTTP `409` on duplicates) or auto-generates an org-unique code via `generateUniqueAssetCode()`.
- **Admin-Only Registry:** All `GET` resources on `api/assets.php` (except `resource = my_assets`) and all `POST` asset lifecycle actions are protected by `requireRole(['admin'], true)`.

### B. One Active Assignment Rule & Lifecycle (`assign`, `transfer`, `return_asset`, `retire`)
- **Assign (`assignAsset`):** Locks the asset row (`FOR UPDATE`), confirms `status = 'available'` (returns `409` if already `assigned`), verifies the target employee is `active` in the same `organization_id`, inserts a row in `asset_assignments`, and sets asset `status = 'assigned'`. MySQL also enforces the single active assignment rule via `active_asset_guard`.
- **Transfer (`transferAsset`):** Atomically closes the current assignment and opens a linked replacement assignment (`transfer_from_assignment_id` chain) inside one `PDO` transaction.
- **Return (`returnAsset`):** Closes `returned_at`, stores `return_condition`, and updates asset `status` (`available`, `damaged`, `under_maintenance`, or `lost`).
- **Retire (`retireAsset`):** Soft-retires (`status = 'retired'`, recording `retired_at` and `disposal_notes`) so historical assignments and repair records are never deleted. Retiring an `assigned` asset is blocked (`400`) until returned first.

### C. Maintenance Records & Staff Issue Reporting (`admin/maintenance.php`, `staff/my_assets.php` -> `MaintenanceService`)
- **Maintenance Scheduling & Expenses (`createMaintenanceRecord`, `updateMaintenanceStatus`):** Strictly Admin-only. Rejects retired assets and prevents placing an actively `assigned` asset into `in_progress` maintenance before return (`400`). Completing an `in_progress` maintenance record restores the asset to `available`.
- **Staff Issue Reporting (`reportIssue`, `resolveIssue`):** Staff (`staff/my_assets.php`) can view `my_assets` and submit issue reports (`action = report_issue`) **only** for assets currently assigned to them (`returned_at IS NULL` check -> `403` if unassigned). Only Admin (`requireRole(['admin'], true)`) can resolve issues (`resolve_issue`) or create/update maintenance records.

---

## 2. Stage 4D Functional Test Plan & Actual Observed Results

| Test ID | Scenario | Expected Result | Actual Status |
| :--- | :--- | :--- | :--- |
| **4D-01** | PHP 8.3.37 syntax lint (`php -l`) on `services\AssetService.php`, `services\MaintenanceService.php`, `api\assets.php`, `api\maintenance.php`, `admin\assets.php`, `admin\maintenance.php`, `staff\my_assets.php`, `tests\phase07_asset_test.php` | `0` syntax errors (`ALL_8_LINT_PASS`) | **PASS (Sandbox)** |
| **4D-02** | Pure-PHP validation checks (`14/14`): empty category name (`422`), missing asset category/name (`422`), negative purchase value (`422`), invalid purchase/warranty/return dates (`422`), invalid post-return status (`422`), missing assign/transfer user (`422`), blank retire notes (`422`), direct status transition to `assigned` (`422`), invalid maintenance status / negative cost (`422`), blank issue title/description (`422`) | 14/14 validation rejections returned HTTP `422` | **PASS (Sandbox)** |
| **4D-03** | Code inspection of `api/assets.php`, `api/maintenance.php`, `assets/js/assets.js`, `AssetService.php`, `MaintenanceService.php` | Admin RBAC guards, `FOR UPDATE` locking, Staff assigned-only issue check (`403`), and JS action names aligned | **PASS (Inspected)** |
| **4D-04** | Full DB-backed automated suite `tests\phase07_asset_test.php` (category & asset creation, `409` duplicate `asset_code`, assign + `409` double-assign block, atomic transfer, Staff issue `403` on unassigned vs allowed on assigned, Admin resolve + damaged return + retire block while assigned, maintenance `in_progress -> completed`, retirement + cross-org `404`) | Executed locally against `MySQL80`: **25/25** assertions passed *(automated CLI verification)* | **PASS (Automated CLI)** |
| **4D-05** | Live browser tests using `Apex Retail & Electronics (Demo)` Admin & Staff accounts (asset registration, assignment, Staff issue reporting, access restrictions, asset return, maintenance completion, issue resolution, and retirement) | Reported successful by user in manual browser testing *(distinguished from automated CLI checks)* | **PASS (User Reported)** |

---

## 3. Exact Local CLI & Browser Verification Instructions

### Step 1: Run Automated Phase 07 Asset & Maintenance Test Suite (Local PowerShell)
Run in `C:\Users\dell\Downloads\StockWise`:
```powershell
& 'C:\xampp\php\php.exe' tests\phase07_asset_test.php
```

### Step 2: Live Browser Testing (`http://localhost/StockWise/`)

#### Part A — Apex Admin Account (`admin.apex@stockwise.local`)
1. Open **Asset Registry** (`admin/assets.php`):
   - Create an Asset Category (test blank name -> rejected `422`), then register a physical asset (test duplicate `asset_code` -> rejected `409` and negative purchase value -> rejected `422`).
   - Assign an available asset to **Apex Staff** (`staff.apex@stockwise.local`) and verify its status becomes **`assigned`**.
   - Try assigning the already-assigned asset again or retiring it while assigned -> verify blocked.
2. **Switch to Apex Staff Account (`staff.apex@stockwise.local`)** -> open **My Assigned Assets** (`staff/my_assets.php`):
   - Confirm the assigned asset appears under **Currently Assigned to Me**.
   - Report an issue on that assigned asset (test blank title/description first -> blocked), and verify it appears under **My Reported Issues**.
   - Confirm Staff cannot access `admin/assets.php` or `admin/maintenance.php`.
3. **Return to Apex Admin Account (`admin.apex@stockwise.local`)**:
   - Open **Maintenance & Issues** (`admin/maintenance.php`) and **resolve** the Staff-reported issue (`resolve_issue`).
   - Return the asset in `admin/assets.php` (e.g., condition `good` or `damaged`) and optionally schedule/complete a maintenance record (`in_progress -> completed` -> asset returns to `available`).
   - Test **Retire Asset** on an unassigned/available or damaged asset with non-empty `disposal_notes` -> confirm status becomes `retired` while keeping history intact.

### Step 3: Optional Read-Only MySQL Verification Query
```sql
SELECT a.asset_code, a.name, a.status, a.asset_condition, a.retired_at
FROM assets a
WHERE a.organization_id = (SELECT id FROM organizations WHERE name LIKE 'Apex%' LIMIT 1)
ORDER BY a.id DESC
LIMIT 10;
```

---
*Stage 4D verified and finalized; proceeding to Stage 4E.*
