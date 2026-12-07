# DECISIONS.md — Architecture Decision Records (ADRs)

---

### ADR-001: Zero-Framework Vanilla Stack (HTML5 / CSS3 / Vanilla JS / PHP / MySQL 8.0)
- **Context:** Strict academic and project guidelines forbid React, Bootstrap, Tailwind, jQuery, Chart.js, Laravel, Python, Node.js, SQLite, or MariaDB substitutes.
- **Decision:** Build modular PHP 8.x (PDO) services + JSON API endpoints paired with Vanilla JS (`fetch`, ES modules/IIFEs, Canvas/SVG charts) and CSS custom properties.
- **Consequences:** Zero external package dependencies, faster local setup on Windows, complete transparency for college viva explanation.

### ADR-002: Multi-Tenant Row-Level Isolation via `organization_id`
- **Context:** Multiple organizations must share one centralized database while strictly isolating every tenant's data.
- **Decision:** Every organization-owned table includes `organization_id` (FK to `organizations.id`) and composite indexes leading with `organization_id`. PHP reads `organization_id` strictly from `$_SESSION` and binds it in every prepared query.
- **Consequences:** Simple to query, backup, and explain in 3NF DBMS viva compared to multi-database-per-tenant setups, while guaranteeing strict isolation when enforced in PHP.

### ADR-003: Globally Unique User Email for Unified Login
- **Context:** The system requires "one common login page" without forcing users to remember an Organization Code on every sign-in.
- **Decision:** Enforce `UNIQUE(email)` on the `users` table so `POST /api/auth.php` unambiguously resolves both the user and their `organization_id` from one email + password.
- **Consequences:** Clean UX on a single login screen; one email belongs to one organization account.

### ADR-004: Single Stock Mutation Path in PHP (`InventoryService`) Instead of MySQL Triggers
- **Context:** DBMS rules warn against duplicating stock-update logic between PHP and MySQL triggers, which causes double stock deductions/additions.
- **Decision:** `InventoryService` inside a `PDO` transaction (`SELECT ... FOR UPDATE`) is the **sole writer** of `products.current_stock`, `products.weighted_avg_cost`, `product_batches.quantity_remaining`, and `stock_transactions`. MySQL handles `CHECK (current_stock >= 0)`, views, and `sp_get_restock_recommendations`.
- **Consequences:** Zero risk of double-counted stock; clean atomic ACID transactions under concurrent sales.

### ADR-005: Weighted Average Cost (WAC) + `unit_cost_snapshot` for Historical Profit
- **Context:** Gross profit on past sales must never change retroactively when newer supplier purchases arrive at different prices.
- **Decision:** Update `products.weighted_avg_cost` upon purchase confirmation using:
  `new_wac = ((old_stock * old_wac) + (new_qty * new_unit_cost)) / (old_stock + new_qty)`.
  At sale time, copy `weighted_avg_cost` into `sale_items.unit_cost_snapshot` and `stock_transactions.unit_cost_snapshot`.
- **Consequences:** Accurate, audit-ready historical gross profit without complex FIFO lot-splitting overhead for non-batch products.

### ADR-006: Database-Enforced Single Active Asset Assignment via Generated Column
- **Context:** An identifiable asset must never have two active assignments (`returned_at IS NULL`) simultaneously.
- **Decision:** Add a stored generated column `active_asset_guard BIGINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, asset_id, NULL)) STORED` with `UNIQUE KEY uq_one_active_assignment (active_asset_guard)` on `asset_assignments` (MySQL 8.0), reinforced by PHP transaction checks.
- **Consequences:** Even under race conditions, MySQL guarantees one active holder per asset while allowing unlimited historical returned assignments (`returned_at IS NOT NULL` -> `NULL` guard).

### ADR-007: Purchase Status Distinction (`ordered` vs `confirmed`) & `schema_migrations`
- **Context:** Smart restock recommendations must include *pending confirmed incoming stock* without double-counting stock already received into `products.current_stock`.
- **Decision:** Define `purchases.status` as `ENUM('draft','ordered','confirmed','cancelled')`: `'ordered'` represents approved incoming POs awaiting delivery (counted in `pending_incoming_stock`), while `'confirmed'` marks received goods already added to `current_stock`. Also add `schema_migrations` to track versioned migrations in `database/migrations/`.
- **Consequences:** Prevents double-counting incoming stock in restock recommendations and protects existing data during future schema upgrades.
