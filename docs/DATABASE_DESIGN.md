# DATABASE_DESIGN.md — StockWise MySQL 8.0 Schema Specification

**Database Name:** `stockwise_db`  
**Storage Engine:** `InnoDB` (ACID transactions, row-level locking, foreign keys)  
**Character Set:** `utf8mb4` (`utf8mb4_unicode_ci`)  
**Normalization Target:** Third Normal Form (3NF)

> **Phase 01 Update:** Executable DDL is implemented in [schema.sql](file:///c:/Users/dell/Downloads/StockWise/database/schema.sql) (24 tables: `schema_migrations` + 23 domain tables, 4 views, 1 stored procedure, 2 audit triggers). Optional demo dataset is in [seed_demo.sql](file:///c:/Users/dell/Downloads/StockWise/database/seed_demo.sql).

---

## 0. Entity-Relationship (ER) Diagram with Cardinalities

```mermaid
erDiagram
    ORGANIZATIONS ||--|| ORGANIZATION_SETTINGS : "1:1 has"
    ORGANIZATIONS ||--o{ USERS : "1:N employs"
    ORGANIZATIONS ||--o{ CATEGORIES : "1:N owns"
    ORGANIZATIONS ||--o{ SUPPLIERS : "1:N sources_from"
    ORGANIZATIONS ||--o{ CUSTOMERS : "1:N bills"
    ORGANIZATIONS ||--o{ ASSET_CATEGORIES : "1:N defines"
    ORGANIZATIONS ||--o{ NOTIFICATIONS : "1:N receives"
    ORGANIZATIONS ||--o{ ACTIVITY_LOGS : "1:N audits"

    CATEGORIES ||--o{ PRODUCTS : "1:N classifies"
    PRODUCTS ||--o{ PRODUCT_BATCHES : "1:N tracks_lots"
    PRODUCTS ||--o{ STOCK_TRANSACTIONS : "1:N records_ledger"
    USERS ||--o{ STOCK_TRANSACTIONS : "1:N performs"

    SUPPLIERS ||--o{ PURCHASES : "1:N supplies"
    USERS ||--o{ PURCHASES : "1:N creates"
    PURCHASES ||--|{ PURCHASE_ITEMS : "1:N contains"
    PRODUCTS ||--o{ PURCHASE_ITEMS : "1:N purchased_in"

    CUSTOMERS ||--o{ SALES : "1:N places_optional"
    USERS ||--o{ SALES : "1:N bills"
    SALES ||--|{ SALE_ITEMS : "1:N contains"
    PRODUCTS ||--o{ SALE_ITEMS : "1:N sold_in"
    SALES ||--o{ SALES_RETURNS : "1:N has_returns"
    SALES_RETURNS ||--|{ SALES_RETURN_ITEMS : "1:N details"
    SALE_ITEMS ||--o{ SALES_RETURN_ITEMS : "1:N returned_from"

    ASSET_CATEGORIES ||--o{ ASSETS : "1:N classifies"
    ASSETS ||--o{ ASSET_ASSIGNMENTS : "1:N allocated_via"
    USERS ||--o{ ASSET_ASSIGNMENTS : "1:N holds"
    ASSETS ||--o{ MAINTENANCE_RECORDS : "1:N serviced_by"
    ASSETS ||--o{ ASSET_ISSUES : "1:N reports"
    USERS ||--o{ ASSET_ISSUES : "1:N files"
```

### Cardinality & Key Summary Table
| Relationship | Cardinality | Foreign Key | Candidate Key(s) |
| :--- | :---: | :--- | :--- |
| `organizations` -> `organization_settings` | `1 : 1` | `organization_settings.organization_id` | `organizations.email` |
| `organizations` -> `users` | `1 : N` | `users.organization_id` | `users.email` (global unique) |
| `categories` -> `products` | `1 : N` | `products.category_id` | `(organization_id, sku)` |
| `products` -> `product_batches` | `1 : N` | `product_batches.product_id` | `(organization_id, product_id, batch_number)` |
| `purchases` <-> `products` (via `purchase_items`) | `M : N` | `purchase_id`, `product_id` | `(organization_id, supplier_id, invoice_reference)` |
| `sales` <-> `products` (via `sale_items`) | `M : N` | `sale_id`, `product_id` | `(organization_id, invoice_number)` |
| `assets` -> `asset_assignments` | `1 : N` (max 1 active) | `asset_assignments.asset_id` | `(organization_id, asset_code)` + `active_asset_guard` |

---

## 0.5 Functional Dependency Diagrams & Normalization (1NF -> 2NF -> 3NF)

```text
UNNORMALIZED (0NF) -> 1NF Violation Example:
  Sale(invoice_no, customer_name, product_list="Mouse x2, Keyboard x1")
  --> Multi-valued repeating group! Fix: Split into SALES + SALE_ITEMS (1NF).

2NF Check (Partial Dependency Removal):
  In SALE_ITEMS(id, sale_id, product_id, quantity, unit_selling_price, unit_cost_snapshot, line_total):
    id -> {sale_id, product_id, quantity, unit_selling_price, unit_cost_snapshot, line_total}
    Even with candidate key (sale_id, product_id), all non-key attributes depend on the full line item,
    while customer_id and sale_date depend ONLY on sale_id -> so they stay in SALES, not SALE_ITEMS!

3NF Check (Transitive Dependency Removal):
  Before 3NF:
    products(id) -> supplier_id -> supplier_name, supplier_phone  [Transitive!]
    products(id) -> category_id -> category_name                  [Transitive!]
    organizations(id) -> currency_symbol, dead_stock_days         [Mixed Identity + Config]
  After 3NF:
    products(id) -> {organization_id, category_id, sku, name, selling_price, weighted_avg_cost, ...}
    categories(id) -> {organization_id, name, description}
    suppliers(id) -> {organization_id, name, phone, lead_time_days}
    organization_settings(organization_id) -> {currency_symbol, dead_stock_days, ...}

Why sale_items.unit_cost_snapshot is NOT a 3NF Violation:
  products.weighted_avg_cost = CURRENT moving average cost (changes on future purchases).
  sale_items.unit_cost_snapshot = COST AT EXACT TIME OF SALE (historical fact).
  Because past sale_items.unit_cost_snapshot does NOT change when products.weighted_avg_cost updates,
  it depends functionally on sale_item.id (time-bound fact), NOT transitively on product_id!
```

---

## 0.8 Inventory Costing & Stock Transaction Consistency Strategy

1. **Single Stock Mutation Path (No Trigger Duplication):**
   - Only PHP `InventoryService` (called by `PurchaseService`, `SaleService`, and direct stock adjustments) updates `products.current_stock`, `products.weighted_avg_cost`, and `product_batches.quantity_remaining`.
   - Every mutation simultaneously inserts an immutable ledger row into `stock_transactions` with `quantity_before`, `quantity_change`, and `quantity_after`.
2. **ACID & Concurrency Control (`SELECT ... FOR UPDATE`):**
   - Every stock-changing operation runs inside `$pdo->beginTransaction()` ... `$pdo->commit()` (with `rollBack()` on any error).
   - Before reading/updating stock, PHP executes `SELECT id, current_stock, weighted_avg_cost FROM products WHERE id = ? AND organization_id = ? FOR UPDATE` to acquire an InnoDB row-level exclusive lock, preventing two simultaneous checkouts from overselling into negative stock.
3. **Weighted Average Cost (WAC) Formula on Confirmed Purchase:**
   - When `purchases.status` transitions to `'confirmed'`:
     `new_wac = ((old_stock * old_wac) + (received_qty * unit_cost)) / (old_stock + received_qty)`
   - At sale time, `sale_items.unit_cost_snapshot = products.weighted_avg_cost`, locking historical gross profit permanently.

---

## 1. Entity-Relationship Overview (23 Tables)

### Core Tenant & Auth Tables
1. **`organizations`** — Multi-tenant root entity.
   - `id` (BIGINT UNSIGNED PK AUTO_INCREMENT)
   - `name` (VARCHAR 150 NOT NULL), `business_type` (VARCHAR 80), `email` (VARCHAR 150 UNIQUE), `phone` (VARCHAR 30), `address` (TEXT), `registration_no` (VARCHAR 80 NULL), `status` (ENUM('active','suspended') DEFAULT 'active'), `created_at`, `updated_at`.
2. **`organization_settings`** — 1:1 configuration separated from org identity (3NF).
   - `organization_id` (BIGINT UNSIGNED PK, FK -> `organizations.id`)
   - `currency_code` (CHAR 3 DEFAULT 'INR'), `currency_symbol` (VARCHAR 10 DEFAULT '₹'), `default_low_stock_threshold` (DECIMAL(12,2) DEFAULT 10.00), `expiry_alert_days` (INT UNSIGNED DEFAULT 30), `dead_stock_days` (INT UNSIGNED DEFAULT 60), `overstock_multiplier` (DECIMAL(5,2) DEFAULT 4.00), `default_lead_time_days` (INT UNSIGNED DEFAULT 7), `safety_stock_days` (INT UNSIGNED DEFAULT 5), `theme_default` (ENUM('light','dark') DEFAULT 'light'), `updated_at`.
3. **`users`** — Admin and Staff accounts per organization.
   - `id` (BIGINT UNSIGNED PK AUTO_INCREMENT)
   - `organization_id` (BIGINT UNSIGNED FK -> `organizations.id`)
   - `full_name` (VARCHAR 120 NOT NULL), `email` (VARCHAR 150 NOT NULL UNIQUE — candidate key for unified login), `phone` (VARCHAR 30), `password_hash` (VARCHAR 255 NOT NULL), `role` (ENUM('admin','staff') NOT NULL), `status` (ENUM('active','inactive') DEFAULT 'active'), `theme_preference` (ENUM('system','light','dark') DEFAULT 'system'), `last_login_at` (DATETIME NULL), `created_at`, `updated_at`.
4. **`login_attempts`** — Security rate-limiting log.
   - `id` (BIGINT UNSIGNED PK), `email` (VARCHAR 150 NOT NULL), `ip_address` (VARCHAR 45 NOT NULL), `success` (TINYINT(1) DEFAULT 0), `attempted_at` (DATETIME DEFAULT CURRENT_TIMESTAMP). Index `(email, attempted_at)` and `(ip_address, attempted_at)`.

### Inventory Management Tables
5. **`categories`** — Product categories per organization.
   - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `name` (VARCHAR 100), `description` (VARCHAR 255), `status` (ENUM('active','inactive') DEFAULT 'active'), `created_at`. `UNIQUE(organization_id, name)`.
6. **`products`** — Saleable stock items.
   - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `category_id` (FK -> `categories.id`)
   - `sku` (VARCHAR 64 NOT NULL), `name` (VARCHAR 160 NOT NULL), `description` (TEXT), `unit_of_measure` (VARCHAR 30 DEFAULT 'pcs')
   - `purchase_price` (DECIMAL(12,2) NOT NULL DEFAULT 0.00 — latest purchase cost, confidential to Admin)
   - `weighted_avg_cost` (DECIMAL(12,2) NOT NULL DEFAULT 0.00 — WAC used for inventory valuation & profit snapshot)
   - `selling_price` (DECIMAL(12,2) NOT NULL DEFAULT 0.00)
   - `current_stock` (DECIMAL(12,2) NOT NULL DEFAULT 0.00)
   - `min_stock_threshold` (DECIMAL(12,2) NOT NULL DEFAULT 10.00)
   - `reorder_lead_time_days` (INT UNSIGNED NULL — overrides org default if set)
   - `safety_stock` (DECIMAL(12,2) NOT NULL DEFAULT 5.00)
   - `track_batches` (TINYINT(1) NOT NULL DEFAULT 0)
   - `status` (ENUM('active','inactive') DEFAULT 'active'), `created_at`, `updated_at`
   - Constraints: `UNIQUE(organization_id, sku)`, `CHECK (current_stock >= 0)`, `CHECK (selling_price >= 0)`, `CHECK (purchase_price >= 0)`.
7. **`product_batches`** — Lot & expiry tracking.
   - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `product_id` (FK -> `products.id`)
   - `batch_number` (VARCHAR 80 NOT NULL), `manufacture_date` (DATE NULL), `expiry_date` (DATE NULL)
   - `quantity_received` (DECIMAL(12,2) NOT NULL), `quantity_remaining` (DECIMAL(12,2) NOT NULL), `unit_cost` (DECIMAL(12,2) NOT NULL)
   - `status` (ENUM('active','depleted','expired') DEFAULT 'active'), `received_at` (DATETIME DEFAULT CURRENT_TIMESTAMP)
   - Constraints: `UNIQUE(organization_id, product_id, batch_number)`, `CHECK (quantity_remaining >= 0)`.
8. **`stock_transactions`** — Immutable inventory movement ledger.
   - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `product_id` (FK), `batch_id` (BIGINT UNSIGNED NULL FK -> `product_batches.id`), `user_id` (FK -> `users.id`)
   - `transaction_type` (ENUM('purchase_in','stock_in','sale_out','sale_return','stock_out','damaged','lost','adjustment_in','adjustment_out') NOT NULL)
   - `quantity_change` (DECIMAL(12,2) NOT NULL — signed delta), `quantity_before` (DECIMAL(12,2) NOT NULL), `quantity_after` (DECIMAL(12,2) NOT NULL)
   - `unit_cost_snapshot` (DECIMAL(12,2) NULL), `reference_type` (VARCHAR 40 NULL), `reference_id` (BIGINT UNSIGNED NULL), `reason` (VARCHAR 255 NULL), `created_at` (DATETIME DEFAULT CURRENT_TIMESTAMP).

### Suppliers & Purchases Tables
9. **`suppliers`** — Vendor directory.
   - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `name` (VARCHAR 150 NOT NULL), `contact_person` (VARCHAR 120), `email` (VARCHAR 150), `phone` (VARCHAR 30), `address` (TEXT), `tax_id` (VARCHAR 60), `lead_time_days` (INT UNSIGNED DEFAULT 7), `status` (ENUM('active','inactive') DEFAULT 'active'), `created_at`, `updated_at`.
10. **`purchases`** — Purchase order headers.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `supplier_id` (FK -> `suppliers.id`), `created_by` (FK -> `users.id`)
    - `invoice_reference` (VARCHAR 80 NOT NULL), `purchase_date` (DATE NOT NULL), `expected_delivery_date` (DATE NULL)
    - `subtotal` (DECIMAL(12,2) NOT NULL), `tax_amount` (DECIMAL(12,2) DEFAULT 0.00), `total_amount` (DECIMAL(12,2) NOT NULL), `paid_amount` (DECIMAL(12,2) DEFAULT 0.00)
    - `payment_status` (ENUM('pending','partial','paid') DEFAULT 'pending'), `status` (ENUM('draft','confirmed','cancelled') DEFAULT 'draft'), `notes` (TEXT), `created_at`, `updated_at`
    - Constraint: `UNIQUE(organization_id, supplier_id, invoice_reference)`.
11. **`purchase_items`** — Line items inside a purchase.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `purchase_id` (FK -> `purchases.id`), `product_id` (FK -> `products.id`), `batch_id` (BIGINT UNSIGNED NULL FK -> `product_batches.id`), `batch_number` (VARCHAR 80 NULL), `expiry_date` (DATE NULL), `quantity` (DECIMAL(12,2) NOT NULL), `unit_cost` (DECIMAL(12,2) NOT NULL), `line_total` (DECIMAL(12,2) NOT NULL).

### Sales, Billing & Returns Tables
12. **`customers`** — Registered customer directory.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `name` (VARCHAR 150 NOT NULL), `phone` (VARCHAR 30), `email` (VARCHAR 150), `address` (TEXT), `created_at`.
13. **`sales`** — Sales invoice headers.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `customer_id` (BIGINT UNSIGNED NULL FK -> `customers.id`), `walkin_customer_name` (VARCHAR 120 NULL), `created_by` (FK -> `users.id`)
    - `invoice_number` (VARCHAR 60 NOT NULL), `sale_date` (DATETIME NOT NULL)
    - `subtotal` (DECIMAL(12,2)), `discount_amount` (DECIMAL(12,2) DEFAULT 0.00), `tax_amount` (DECIMAL(12,2) DEFAULT 0.00), `total_amount` (DECIMAL(12,2)), `total_cost` (DECIMAL(12,2)), `gross_profit` (DECIMAL(12,2))
    - `payment_method` (ENUM('cash','card','upi','bank_transfer','credit') DEFAULT 'cash'), `status` (ENUM('completed','partially_returned','returned') DEFAULT 'completed'), `notes` (TEXT), `created_at`
    - Constraint: `UNIQUE(organization_id, invoice_number)`.
14. **`sale_items`** — Sold items with historical cost snapshot.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `sale_id` (FK -> `sales.id`), `product_id` (FK -> `products.id`), `batch_id` (BIGINT UNSIGNED NULL FK -> `product_batches.id`)
    - `quantity` (DECIMAL(12,2) NOT NULL), `returned_quantity` (DECIMAL(12,2) NOT NULL DEFAULT 0.00)
    - `unit_selling_price` (DECIMAL(12,2) NOT NULL), `unit_cost_snapshot` (DECIMAL(12,2) NOT NULL), `discount_amount` (DECIMAL(12,2) DEFAULT 0.00), `line_total` (DECIMAL(12,2) NOT NULL), `line_profit` (DECIMAL(12,2) NOT NULL).
15. **`sales_returns`** — Return header referencing a sale.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `sale_id` (FK -> `sales.id`), `processed_by` (FK -> `users.id`), `return_number` (VARCHAR 60 NOT NULL), `return_date` (DATETIME NOT NULL), `reason` (VARCHAR 255 NOT NULL), `total_refund` (DECIMAL(12,2) NOT NULL), `created_at`. `UNIQUE(organization_id, return_number)`.
16. **`sales_return_items`** — Returned quantities & restock flag.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `sales_return_id` (FK -> `sales_returns.id`), `sale_item_id` (FK -> `sale_items.id`), `product_id` (FK -> `products.id`), `batch_id` (BIGINT UNSIGNED NULL FK), `quantity` (DECIMAL(12,2) NOT NULL), `refund_amount` (DECIMAL(12,2) NOT NULL), `restocked` (TINYINT(1) NOT NULL DEFAULT 1).

### Asset Management, Maintenance & Issues Tables
17. **`asset_categories`** — Physical asset classification.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `name` (VARCHAR 100 NOT NULL), `description` (VARCHAR 255), `created_at`. `UNIQUE(organization_id, name)`.
18. **`assets`** — Individually tracked physical assets (never mixed with `products`).
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `category_id` (FK -> `asset_categories.id`)
    - `asset_code` (VARCHAR 64 NOT NULL), `name` (VARCHAR 160 NOT NULL), `description` (TEXT), `serial_number` (VARCHAR 120 NULL)
    - `purchase_date` (DATE NULL), `purchase_value` (DECIMAL(12,2) DEFAULT 0.00), `warranty_expiry` (DATE NULL)
    - `asset_condition` (ENUM('excellent','good','fair','poor','damaged') DEFAULT 'good'), `location` (VARCHAR 150)
    - `status` (ENUM('available','assigned','under_maintenance','damaged','lost','retired') DEFAULT 'available')
    - `retired_at` (DATE NULL), `disposal_notes` (TEXT NULL), `created_at`, `updated_at`
    - Constraint: `UNIQUE(organization_id, asset_code)`.
19. **`asset_assignments`** — Allocation, return & transfer history.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `asset_id` (FK -> `assets.id`), `assigned_to_user_id` (FK -> `users.id`), `assigned_by_user_id` (FK -> `users.id`)
    - `assigned_at` (DATETIME NOT NULL), `expected_return_date` (DATE NULL), `returned_at` (DATETIME NULL), `return_condition` (ENUM('excellent','good','fair','poor','damaged') NULL), `transfer_from_assignment_id` (BIGINT UNSIGNED NULL FK -> `asset_assignments.id`), `notes` (TEXT)
    - **Single Active Assignment Guard (Generated Column):**
      `active_asset_guard BIGINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, asset_id, NULL)) STORED` + `UNIQUE KEY uq_one_active_assignment (active_asset_guard)`.
      *(In MySQL 8.0, multiple NULLs are allowed in a UNIQUE index, so only one unreturned row can exist per `asset_id` at the database level!)*
20. **`maintenance_records`** — Preventive servicing & repair expenses.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `asset_id` (FK -> `assets.id`), `logged_by_user_id` (FK -> `users.id`)
    - `maintenance_type` (ENUM('preventive','repair','inspection','warranty_claim') NOT NULL), `service_date` (DATE NOT NULL), `next_service_date` (DATE NULL), `vendor_name` (VARCHAR 150), `cost` (DECIMAL(12,2) DEFAULT 0.00), `description` (TEXT), `status` (ENUM('scheduled','in_progress','completed') DEFAULT 'scheduled'), `completed_at` (DATETIME NULL), `created_at`.
21. **`asset_issues`** — Employee-reported problems & admin resolution.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `asset_id` (FK -> `assets.id`), `reported_by_user_id` (FK -> `users.id`), `resolved_by_user_id` (BIGINT UNSIGNED NULL FK -> `users.id`)
    - `title` (VARCHAR 160 NOT NULL), `description` (TEXT NOT NULL), `severity` (ENUM('low','medium','high','critical') DEFAULT 'medium'), `status` (ENUM('open','in_review','resolved','closed') DEFAULT 'open'), `resolution_notes` (TEXT NULL), `reported_at` (DATETIME DEFAULT CURRENT_TIMESTAMP), `resolved_at` (DATETIME NULL).

### Notifications & Audit Logs
22. **`notifications`** — Centralized smart alerts & reminders.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `target_user_id` (BIGINT UNSIGNED NULL FK -> `users.id`), `target_role` (ENUM('all','admin','staff') DEFAULT 'admin')
    - `alert_type` (VARCHAR 50 NOT NULL), `alert_key` (VARCHAR 120 NOT NULL — prevents duplicate active spam), `title` (VARCHAR 160 NOT NULL), `message` (TEXT NOT NULL), `severity` (ENUM('info','warning','critical') DEFAULT 'info'), `reference_type` (VARCHAR 40 NULL), `reference_id` (BIGINT UNSIGNED NULL), `is_read` (TINYINT(1) DEFAULT 0), `created_at`.
23. **`activity_logs`** — Immutable audit trail.
    - `id` (BIGINT UNSIGNED PK), `organization_id` (FK), `user_id` (BIGINT UNSIGNED NULL FK -> `users.id`), `action` (VARCHAR 80 NOT NULL), `entity_type` (VARCHAR 50 NOT NULL), `entity_id` (BIGINT UNSIGNED NULL), `old_values` (JSON NULL), `new_values` (JSON NULL), `ip_address` (VARCHAR 45), `created_at` (DATETIME DEFAULT CURRENT_TIMESTAMP).

---

## 2. Normalization Analysis (1NF -> 2NF -> 3NF)

- **1NF (Atomic Values, No Repeating Groups):** All columns hold single atomic values. Line items (`purchase_items`, `sale_items`, `sales_return_items`) are separated from headers (`purchases`, `sales`, `sales_returns`) rather than storing comma-separated product lists.
- **2NF (No Partial Dependencies):** Every table uses a single-column surrogate PK (`id`) or 1:1 PK (`organization_settings.organization_id`), and composite candidate keys like `(organization_id, sku)` or `(organization_id, invoice_number)` uniquely identify business entities with all non-key attributes depending on the full key.
- **3NF (No Transitive Dependencies):**
  - Organization settings live in `organization_settings`, not repeated on every `users` or `products` row.
  - Category names live in `categories` and `asset_categories`; `products` and `assets` store only `category_id`.
  - Supplier names/lead times live in `suppliers`; `purchases` stores only `supplier_id`.
  - **Intentional Denormalized Snapshots for Financial Correctness:** `sale_items.unit_cost_snapshot`, `sale_items.unit_selling_price`, and `stock_transactions.unit_cost_snapshot` are **historical point-in-time snapshots**, NOT transitive dependencies — because if a product's price or WAC changes next month, past invoices and gross profit MUST NOT change!

---

## 3. Planned Views, Procedures & Trigger Policy

- **SQL Views (Read-Only Reporting Simplification):**
  - `vw_inventory_alerts`: Joins `products` + `categories` to classify `OUT_OF_STOCK` and `LOW_STOCK`.
  - `vw_expiring_batches`: Joins `product_batches` + `products` for active batches with `quantity_remaining > 0`.
  - `vw_asset_warranty_maintenance`: Surfaces assets nearing `warranty_expiry` or overdue `next_service_date`.
  - `vw_monthly_sales_summary`: Aggregates monthly revenue, cost, and gross profit per organization.
- **Stored Procedure:**
  - `sp_get_restock_recommendations(IN p_org_id BIGINT UNSIGNED)`: Computes 30-day Average Daily Sales, lead-time demand, safety stock, pending confirmed purchase stock, and `suggested_purchase_qty` cleanly inside MySQL.
- **Trigger Policy (Avoid Double-Updates):**
  - We explicitly **DO NOT** put `AFTER INSERT` stock-update triggers on `purchase_items` or `sale_items` because PHP `InventoryService` executes atomic `PDO` transactions with `SELECT ... FOR UPDATE` row locking and writes `stock_transactions` simultaneously. Having both PHP and a MySQL trigger mutate `products.current_stock` would double-count inventory.
  - Triggers are reserved strictly for non-duplicative integrity/guardrail purposes if needed (e.g., preventing `DELETE` on `stock_transactions` or `activity_logs` to guarantee audit immutability).
