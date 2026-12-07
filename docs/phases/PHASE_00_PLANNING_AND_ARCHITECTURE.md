# Phase 00: Project Planning and Architecture — Complete Student Guide

> **Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
> **Phase Number:** 00 (Foundation & Blueprint Phase)  
> **Language Style:** Simple English with helpful Hinglish explanations

---

## A. Phase Overview

- **Phase Name & Number:** Phase 00 — Project Planning and Architecture
- **Purpose of This Phase:** Before writing even a single line of PHP or SQL, real-world software engineers plan the architecture, security rules, database tables, and roadmap. *Seedha coding shuru karne se baad mein duplicate code, broken foreign keys, aur security bugs aate hain.* Phase 00 creates a rock-solid blueprint for our entire 12-phase build.
- **Problems Solved:**
  1. Prevents technology drift (ensures pure HTML5, CSS3, Vanilla JS, PHP, and MySQL 8.0 only).
  2. Separates **bulk saleable inventory** (`products`) from **individually tracked physical assets** (`assets`) right from day one.
  3. Designs strict **multi-tenant data isolation** (`organization_id`) so Company A can never see Company B's data.
  4. Prevents the classic DBMS mistake of updating stock in both PHP and MySQL triggers (double deduction bug).
  5. Audits the local Windows environment so we know what tools are ready (`MySQL 8.0`, `Git`) and what is missing (`PHP`).
- **Features / Deliverables Completed:**
  - Workspace & local tool audit (`MySQL Server 8.0`, `Git`, `PHP` check).
  - Permanent project rules (`AGENTS.md`).
  - Complete functional + RBAC requirements (`docs/REQUIREMENTS.md`).
  - 4-layer modular system architecture (`docs/ARCHITECTURE.md`).
  - 23-table 3NF MySQL database specification (`docs/DATABASE_DESIGN.md`).
  - Phase 00–12 roadmap (`docs/DEVELOPMENT_ROADMAP.md`), Decision Records (`docs/DECISIONS.md`), Progress, Changelog, Testing Log, and Handoff files.

---

## B. Concepts Required to Understand This Phase

### 1. Client–Server Web Architecture (HTML + CSS + JS + PHP + MySQL)
- **HTML5:** Structure of the page (forms, tables, headings).
- **CSS3:** Visual styling (colors, dark navy sidebar, teal buttons, responsive mobile layout, print invoice styles).
- **Vanilla JavaScript:** Runs inside the user's browser. Handles button clicks, sends background HTTP requests using the `Fetch API`, draws charts on `<canvas>`/`<svg>`, and shows modals/toasts without refreshing the whole page.
- **PHP (Server-Side):** Runs on the server (never visible in browser "View Source"). Checks login sessions, enforces Admin vs Staff permissions, runs business calculations, and talks to MySQL safely.
- **MySQL 8.0 (Database):** Stores all data permanently in structured relational tables using the **InnoDB** engine.

### 2. Multi-Tenancy (Shared Database, Isolated Organizations)
*Hinglish mein samjhein:* Imagine ek building mein 10 alag-alag shops hain. Building ek hi hai (`stockwise_db`), par har shop ka apna lock hai (`organization_id`). Har table mein `organization_id` column rakha gaya hai, aur PHP server har query mein `WHERE organization_id = $_SESSION['organization_id']` lagata hai. User browser se `organization_id` change bhi kare, tab bhi server usse ignore karta hai!

### 3. RBAC (Role-Based Access Control)
- **Authentication ("Who are you?"):** Verifying email + password at login.
- **Authorization ("What are you allowed to do?"):** Checking `role` (`admin` vs `staff`). Hiding a button in HTML is **NOT** security — a student/attacker can still call the PHP API directly. So every PHP page and API endpoint checks permissions on the server first.

### 4. Relational DBMS & Normalization (1NF, 2NF, 3NF)
- **1NF:** Every column contains one atomic value; no comma-separated product lists inside `sales`.
- **2NF:** No partial dependency on part of a composite key.
- **3NF:** No transitive dependency (non-key columns must depend *only* on the primary key, not on another non-key column). For example, `supplier_name` stays in `suppliers`, and `purchases` stores only `supplier_id`.

### 5. Inventory vs Physical Assets (Crucial Domain Concept)
- **Inventory (`products`):** Things you **buy and sell repeatedly** in quantities (e.g., 500 Paracetamol strips, 40 USB cables). Tracked by quantity, batches, and Weighted Average Cost.
- **Physical Assets (`assets`):** Individually identifiable items the business **owns and uses internally** (e.g., Dell Laptop `AST-001`, Barcode Printer `AST-002`). Tracked by serial number, condition, employee assignment, warranty, and maintenance — never sold at a billing counter!

---

## C. Files Created or Modified

| File Path | Purpose | Why Needed | Connects To |
| :--- | :--- | :--- | :--- |
| `AGENTS.md` | Permanent tech, security & phase rules | Keeps every future phase strictly compliant | All phases (`01`–`12`) |
| `README.md` | Project overview & doc index | Entry point for students, teammates & evaluators | All `docs/*.md` files |
| `docs/PROJECT_CONTEXT.md` | Concise living summary | Quick context reload at start of any phase | `HANDOFF.md`, `PROGRESS.md` |
| `docs/REQUIREMENTS.md` | Modules A–K & RBAC matrix | Defines exact scope & Admin vs Staff permissions | `ARCHITECTURE.md`, `DATABASE_DESIGN.md` |
| `docs/ARCHITECTURE.md` | 4-layer architecture, folder tree & UI tokens | Defines clean folder layout & request flow | Future `config/`, `includes/`, `services/`, `api/` |
| `docs/DATABASE_DESIGN.md` | 23-table 3NF schema, views, SP & keys | Blueprint before writing SQL DDL in Phase 01 | Phase 01 `database/schema.sql` |
| `docs/DEVELOPMENT_ROADMAP.md` | Phase 00–12 milestone plan | Keeps 2-student team aligned step by step | `PROGRESS.md` |
| `docs/DECISIONS.md` | Architecture Decision Records (ADRs) | Explains *why* key choices were made (great for viva!) | `DATABASE_DESIGN.md`, `ARCHITECTURE.md` |
| `docs/PROGRESS.md` | Checklist of completed & pending tasks | Tracks exact project completion percentage | `HANDOFF.md` |
| `docs/CHANGELOG.md` | Chronological log of phase deliverables | Tracks project evolution cleanly | Git commits |
| `docs/TESTING_LOG.md` | Observed CLI checks & manual QA steps | Ensures zero fake test claims | Phase verification |
| `docs/HANDOFF.md` | Next-phase context, blockers & instructions | Smooth handoff into Phase 01 | Next session / Phase 01 |
| `docs/phases/PHASE_00_PLANNING_AND_ARCHITECTURE.md` | Detailed student guide (this file) | Deep learning & viva prep | `docs/printable/PHASE_00_*.html` |
| `docs/printable/PHASE_00_PLANNING_AND_ARCHITECTURE.html` | Print-ready HTML version of this guide | Easy offline reading / A4 PDF print for submission | Same content, clean print CSS |

---

## D. Feature-by-Feature Architectural Design

1. **Unified Entry + Role-Separated Dashboards:**
   - Public pages (`public/index.php`, `public/login.php`, `public/register.php`) allow new businesses to register an organization + initial Admin account, and allow both Admin and Staff to sign in from one login page.
   - After `password_verify()`, PHP checks `$_SESSION['role']` and routes `admin` to `admin/dashboard.php` and `staff` to `staff/dashboard.php`.
2. **Strict Server-Side RBAC & Confidentiality:**
   - Staff API endpoints and SQL queries explicitly exclude `purchase_price`, `weighted_avg_cost`, `total_cost`, and `gross_profit` so confidential business margins are never leaked even in JSON network responses.
3. **Weighted Average Cost (WAC) & Historical Cost Snapshot:**
   - When a purchase is confirmed:  
     $$\text{New WAC} = \frac{(\text{Old Stock} \times \text{Old WAC}) + (\text{Purchased Qty} \times \text{Unit Cost})}{\text{Old Stock} + \text{Purchased Qty}}$$
   - When a sale is made, `products.weighted_avg_cost` is copied into `sale_items.unit_cost_snapshot`. *Iska fayda:* Agar agle mahine supplier price badh bhi jaye, toh pichle mahine ke bill ka Gross Profit galat nahi hoga!
4. **Transparent Rule-Based Restock Formula (Module I):**
   - $\text{Average Daily Sales (ADS)} = \frac{\text{Units Sold in Last 30 Days}}{30}$
   - $\text{Lead-Time Demand} = \text{ADS} \times \text{Supplier Lead Time (days)}$
   - $\text{Reorder Requirement} = \text{Lead-Time Demand} + \text{Safety Stock}$
   - $\text{Available Position} = \text{Current Stock} + \text{Pending Confirmed Incoming Stock}$
   - $\text{Suggested Purchase Qty} = \max(0,\; \text{Reorder Requirement} - \text{Available Position})$
5. **Single Active Asset Assignment Guard (Module G):**
   - An identifiable asset (like a laptop or projector) cannot be assigned to two employees at the same time. We designed a MySQL 8.0 generated column (`active_asset_guard`) with a `UNIQUE` constraint so even two simultaneous clicks cannot create duplicate active assignments!

---

## E. Important Specification Walkthrough

Since Phase 00 is planning-only (no PHP/SQL code written yet), let's examine two critical architectural specifications we documented in `docs/DATABASE_DESIGN.md` and `docs/ARCHITECTURE.md`:

### 1. Single Active Assignment Constraint Blueprint (`docs/DATABASE_DESIGN.md`)
```text
active_asset_guard BIGINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, asset_id, NULL)) STORED
UNIQUE KEY uq_one_active_assignment (active_asset_guard)
```
- **How it works:** Whenever an asset is currently assigned (`returned_at IS NULL`), `active_asset_guard` equals `asset_id`. Because of the `UNIQUE` index, MySQL immediately rejects a second unreturned row for the same `asset_id`. Once the asset is returned (`returned_at` gets a timestamp), `active_asset_guard` becomes `NULL`, and MySQL allows unlimited `NULL` entries — preserving complete historical assignment records!

### 2. Request Security Flow (`docs/ARCHITECTURE.md`)
- Every state-changing request from Vanilla JS goes through a single planned `api.js` wrapper that sends `X-CSRF-Token`.
- Every PHP endpoint runs `requireAuth()` -> `requireRole(...)` -> `verifyCsrfToken()` -> reads `$_SESSION['organization_id']` -> calls `services/*.php` -> commits inside a `PDO` transaction.

---

## F. Database Explanation (Planned 23-Table 3NF Schema)

- **Engine & Encoding:** `InnoDB` (supports ACID transactions, foreign keys, and `FOR UPDATE` row locks) + `utf8mb4_unicode_ci` (supports full Unicode & `₹` symbols).
- **Monetary Type:** `DECIMAL(12,2)` everywhere (never `FLOAT`/`DOUBLE`, which suffer binary rounding errors like `0.1 + 0.2 = 0.30000000000000004`).
- **23 Planned Tables Grouped by Domain:**
  - *Tenant & Security (4):* `organizations`, `organization_settings`, `users`, `login_attempts`
  - *Inventory (4):* `categories`, `products`, `product_batches`, `stock_transactions`
  - *Purchases (3):* `suppliers`, `purchases`, `purchase_items`
  - *Sales & Returns (5):* `customers`, `sales`, `sale_items`, `sales_returns`, `sales_return_items`
  - *Assets & Maintenance (5):* `asset_categories`, `assets`, `asset_assignments`, `maintenance_records`, `asset_issues`
  - *Alerts & Audit (2):* `notifications`, `activity_logs`
- **Single Stock Update Policy (ADR-004):** Only `InventoryService` in PHP updates `products.current_stock` inside a transaction (`SELECT ... FOR UPDATE`), preventing double-updates from triggers.

---

## G. Workflow Diagrams

### 1. 4-Layer Request & Data Isolation Flow
```text
[Browser: HTML5 + CSS3 + Vanilla JS]
       |  Fetch POST + X-CSRF-Token (No org_id trusted from client)
       v
[API Controller: api/sales.php]
       |  1. requireAuth() & requireRole(['admin','staff'])
       |  2. verifyCsrfToken()
       |  3. Read org_id = $_SESSION['organization_id']
       v
[Business Service: services/SaleService.php]
       |  1. PDO::beginTransaction()
       |  2. SELECT current_stock, weighted_avg_cost FROM products
       |     WHERE id = ? AND organization_id = ? FOR UPDATE
       |  3. Validate stock >= qty (prevent negative stock)
       |  4. Insert sales + sale_items (with unit_cost_snapshot)
       |  5. Call InventoryService to deduct stock & insert stock_transactions
       |  6. Insert activity_logs -> PDO::commit()
       v
[MySQL 8.0 InnoDB: stockwise_db]
```

### 2. Multi-Tenant Isolation Model
```text
Organization #1 (Sharma Medicals)  ---> $_SESSION['organization_id'] = 1 ---> Sees ONLY rows where organization_id = 1
Organization #2 (TechZone Store)   ---> $_SESSION['organization_id'] = 2 ---> Sees ONLY rows where organization_id = 2
```

---

## H. Practical Example (Planned Sale Flow Walkthrough)

Suppose **Rahul (Staff)** at *Sharma Medicals* (`organization_id = 1`) sells **5 strips** of *Paracetamol 500mg* (`selling_price = ₹30.00`, current `weighted_avg_cost = ₹18.50`, `current_stock = 20`):

1. Rahul opens `staff/pos_sales.php`, adds 5 units, and clicks **Complete Sale**.
2. Browser sends `POST /api/sales.php` with `{ items: [{ product_id: 12, qty: 5 }] }` and `X-CSRF-Token`.
3. PHP verifies Rahul's session (`user_id = 4`, `organization_id = 1`, `role = 'staff'`) and CSRF token.
4. `SaleService` starts a MySQL transaction (`beginTransaction()`) and locks product `#12` for Org `#1` (`SELECT ... FOR UPDATE`).
5. PHP verifies `20 >= 5` (if another counter simultaneously sold 18 units leaving only 2, the second request waits for the lock and cleanly fails with `"Insufficient stock"` instead of going to `-3`!).
6. PHP inserts `sales` (`total_amount = 150.00`, `total_cost = 92.50`, `gross_profit = 57.50`), inserts `sale_items` with `unit_cost_snapshot = 18.50`, deducts `products.current_stock` from `20` to `15`, and appends a `sale_out` row (`quantity_change = -5`, `quantity_before = 20`, `quantity_after = 15`) into `stock_transactions`.
7. Transaction commits atomically (`commit()`). Rahul gets the printable invoice — **without ever seeing the ₹18.50 cost or ₹57.50 gross profit!**

---

## I. Testing Instructions

### 1. Checks Actually Executed in Phase 00
| Test | Command | Actual Output | Result |
| :--- | :--- | :--- | :---: |
| Workspace check | `Get-ChildItem -Path "c:\Users\dell\Downloads\StockWise" -Force` | Empty workspace before Phase 00 | **PASS** |
| Git check | `git --version` | `git version 2.56.0.windows.2` | **PASS** |
| MySQL binary check | `Test-Path "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe"` | `True` (MySQL Server 8.0 present) | **PASS** |
| MySQL service check | `Get-Service -Name "*mysql*"` | Blocked by sandbox Service Control Manager permissions | **Manual check needed** |
| PHP check | `php -v` + folder scan (`xampp`, `php`, `wamp64`) | PHP not found in PATH or standard folders | **Required before Phase 02** |

### 2. Manual Checks You Should Perform Now
1. Open `docs/printable/PHASE_00_PLANNING_AND_ARCHITECTURE.html` in Chrome/Edge and press `Ctrl + P` to verify the printable document formatting.
2. Open Windows **Services** (`Win + R` -> type `services.msc`) and confirm `MySQL80` is **Running**, or open **MySQL Workbench 8.0** and test connecting to `localhost:3306`.
3. *(Before Phase 02)* Download/install **PHP 8.x** (e.g., from `windows.php.net` or XAMPP with Apache+PHP only, keeping MySQL Server 8.0 as your database).

---

## J. Security Explanation

1. **Why never trust `organization_id` from the browser?** An attacker can edit hidden HTML fields or Fetch JSON payloads in Chrome DevTools (`organization_id: 2`). Reading it strictly from PHP `$_SESSION['organization_id']` prevents cross-organization data leaks (IDOR).
2. **Why `password_hash()` and prepared statements?** Plaintext or MD5 passwords leak instantly on breach; `bcrypt`/`argon2` via `password_hash()` salts and slows brute-force attacks. PDO prepared statements (`?` / `:name`) separate SQL structure from user input, stopping SQL Injection.
3. **Why hide purchase prices on the server, not just CSS `display: none`?** Anyone can inspect network responses in DevTools (`F12 -> Network`). Staff API responses must never select or return `purchase_price`, `weighted_avg_cost`, or `gross_profit`.

---

## K. Viva Preparation (12 Questions & Answers)

1. **Q: Why did you choose InnoDB over MyISAM for StockWise?**  
   **A:** InnoDB supports **ACID transactions**, **foreign key constraints**, and **row-level locking** (`SELECT ... FOR UPDATE`), which are essential to prevent negative stock during concurrent sales. MyISAM lacks transactions and foreign keys.
2. **Q: How is your database normalized to 3NF?**  
   **A:** Repeating line items are moved to child tables (`sale_items`, `purchase_items`) for 1NF; every table has a single PK with no partial dependencies for 2NF; and transitive dependencies like organization settings, category names, and supplier details are separated into `organization_settings`, `categories`, and `suppliers` for 3NF.
3. **Q: Why do you store `unit_cost_snapshot` in `sale_items` if `products` already has `weighted_avg_cost`? Isn't that denormalization?**  
   **A:** It is an intentional **historical point-in-time snapshot**, not a transitive dependency. Because `products.weighted_avg_cost` changes with future purchases, storing the snapshot at sale time keeps historical gross profit permanently accurate.
4. **Q: Why use `DECIMAL(12,2)` instead of `FLOAT` for prices?**  
   **A:** `FLOAT` uses binary floating-point approximation and causes rounding inaccuracies in financial totals, whereas `DECIMAL` stores exact base-10 decimal digits.
5. **Q: How do you prevent an asset from being assigned to two employees simultaneously?**  
   **A:** At the PHP layer inside a transaction, and at the MySQL 8.0 layer using a stored generated column `active_asset_guard` (`IF(returned_at IS NULL, asset_id, NULL)`) with a `UNIQUE` constraint.
6. **Q: Why not use MySQL `AFTER INSERT` triggers on `sale_items` AND PHP code to update stock?**  
   **A:** Duplicating stock mutation logic between PHP and triggers risks double deduction and makes debugging harder. Keeping `InventoryService` as the single transactional writer guarantees consistency.
7. **Q: What is the difference between `products` and `assets` in your schema?**  
   **A:** `products` are bulk saleable goods bought from suppliers and sold to customers; `assets` are individually identifiable physical items owned for internal operations (laptops, tools, printers) tracked for assignment, warranty, and maintenance.
8. **Q: How do you isolate organizations in a single shared database?**  
   **A:** Every tenant table contains `organization_id` (foreign key to `organizations.id`), indexed for performance, and every server-side query binds `$_SESSION['organization_id']`.
9. **Q: What is Weighted Average Cost (WAC)?**  
   **A:** Whenever new stock is purchased, the unit cost is recalculated as `(existing_stock * old_wac + purchased_qty * new_cost) / (existing_stock + purchased_qty)`.
10. **Q: How does your restock recommendation work without AI/ML?**  
    **A:** It uses a transparent deterministic formula: `(Average Daily Sales × Supplier Lead Time) + Safety Stock - (Current Stock + Pending Confirmed Incoming Stock)`.
11. **Q: Why is `email` globally `UNIQUE` on `users`?**  
    **A:** So the application can provide a single unified login page where users sign in with just email and password without needing to type an organization ID.
12. **Q: What happens if someone tries to delete a product that already has past sales?**  
    **A:** Foreign key constraints (`ON DELETE RESTRICT`) and PHP business rules block hard deletion and instead perform soft deactivation (`status = 'inactive'`), preserving audit and financial history.

---

## L. Student Learning Checklist & Exercises

### Checklist Before Proceeding to Phase 01
- [ ] I understand the difference between Inventory (`products`) and Physical Assets (`assets`).
- [ ] I understand why `organization_id` must come from `$_SESSION` and never from the browser.
- [ ] I can explain 1NF, 2NF, 3NF, and why `unit_cost_snapshot` is stored in `sale_items`.
- [ ] I can explain why `InventoryService` is the single writer of stock (avoiding trigger double-updates).
- [ ] I know how the restock recommendation formula works.

### 3 Small Practical Exercises for You
1. **ER Sketch Exercise:** On paper, draw the relationship lines (`1:N` or `1:1`) between `organizations`, `users`, `categories`, `products`, `sales`, `sale_items`, `assets`, and `asset_assignments`.
2. **WAC Math Check:** A shop has 10 units of an item at WAC ₹100. They confirm a purchase of 10 more units at ₹120. Calculate the new WAC and the gross profit if 4 units are then sold at ₹150. *(Answer: New WAC = ₹110; Profit = 4 × (150 − 110) = ₹160.)*
3. **Environment Prep:** Verify your `MySQL80` service is running in Windows and check your `root` (or dedicated project user) MySQL password so we are ready for Phase 01!

---

## M. Limitations and Next Phase

- **Incomplete / Not Yet Built:** All SQL scripts, PHP files, HTML views, CSS, and JS belong to Phases 01–11 (intentionally not started in Phase 00).
- **Environment Blocker Noted:** PHP is not currently installed/detected on this machine (`mysql.exe` IS installed at `C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe`). PHP is needed before Phase 02.
- **Next Phase Objective (Phase 01 — Database Designing and Setup):**
  - Author `database/schema.sql` with all 23 InnoDB `utf8mb4` tables, constraints, indexes, SQL views, and `sp_get_restock_recommendations`.
  - Author optional `database/seed_demo.sql`.
  - Execute and verify all tables, constraints, and queries directly inside **MySQL 8.0**.
