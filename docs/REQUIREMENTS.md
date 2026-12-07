# REQUIREMENTS.md — StockWise Functional & Non-Functional Requirements

## 1. Target Users & Business Scenarios

StockWise serves small-to-medium retail shops, medical stores (batch & expiry tracking), electronics stores (serial-numbered assets & warranty), warehouses, schools/colleges (lab/IT asset assignments), and general organizations.

---

## 2. User Roles & Permission Matrix (RBAC)

| Capability | Admin | Staff | Enforcement Layer |
| :--- | :---: | :---: | :--- |
| Register new Organization + initial Admin | Public | Public | Public registration only creates `admin` + `organization` |
| Login / Logout / Change own password / Profile | Yes | Yes | Auth session + ownership check |
| View Admin Dashboard & Financial KPIs | Yes | **No** | `requireRole('admin')` |
| View Staff Dashboard | Optional | Yes | `requireRole('staff')` (or role-routed) |
| View Products (SKU, Selling Price, Stock Qty) | Yes | Yes | Scoped to `organization_id` |
| View Purchase Price, WAC & Gross Profit | Yes | **No** | Omitted from Staff SQL/JSON & UI |
| Create / Edit / Deactivate Products & Categories | Yes | **No** | `requireRole('admin')` |
| Perform Authorized Stock-In / Stock-Out | Yes | Yes | Server validates permissions & stock >= 0 |
| Report Damaged / Lost Stock | Yes | Yes | Mandatory reason + audit log |
| Stock Adjustment (manual correction) | Yes | **No** (or Admin-approved) | `requireRole('admin')` |
| Manage Suppliers & Record Purchases | Yes | **No** | `requireRole('admin')` |
| Record Sales, Print Invoice, View Own Sales | Yes | Yes | Staff sees own sales; Admin sees all org sales |
| Process Sales Returns | Yes | Configurable/Admin | Server-validated against original `sale_items` |
| Manage Assets (CRUD, Assign, Transfer, Return, Retire) | Yes | **No** | `requireRole('admin')` |
| View Assigned Assets & Report Asset Issues | Yes | Yes | Staff filtered to `assigned_to_user_id = $_SESSION['user_id']` |
| Manage Maintenance & Resolve Asset Issues | Yes | **No** | `requireRole('admin')` |
| Manage Staff Accounts (Create/Update/Reset/Deactivate) | Yes | **No** | `requireRole('admin')` |
| View Organization-wide Activity Logs | Yes | **No** | Admin: all org logs; Staff: own logs only |
| View Analytics, Smart Recommendations & CSV Exports | Yes | **No** | `requireRole('admin')` |
| Manage Organization Settings & Alert Thresholds | Yes | **No** | `requireRole('admin')` |

---

## 3. Functional Requirements by Module

### Module A: Authentication & User Management
- FR-A1: Public business registration creates an `organizations` row, default `organization_settings` row, and one `users` row with `role = 'admin'`.
- FR-A2: Unified login validates email + password (`password_verify`), enforces active user and active organization status, regenerates session ID, and redirects by role (`/admin/dashboard.php` or `/staff/dashboard.php`).
- FR-A3: Admin creates, updates, activates/deactivates, and resets passwords for Staff within the same organization.
- FR-A4: Users can update personal profile fields (name, phone) and change password after verifying current password.

### Module B & C: Role-Based Dashboards
- FR-B1: Admin Dashboard shows live DB counts & sums: total active products, total stock units, total inventory cost value, daily & monthly sales, monthly gross profit, low-stock count, out-of-stock count, expiring-soon count, total assets, assets under maintenance, total active employees, recent transactions, recent notifications, and interactive Canvas/SVG performance charts.
- FR-C1: Staff Dashboard shows today's personal sales total/count, stock received/dispatched today, currently assigned assets, open reported asset issues, personal recent activity, and non-confidential inventory alerts (low/out-of-stock without purchase prices).

### Module D: Inventory Management
- FR-D1: Product CRUD with soft deactivation (`status = 'inactive'`); hard deletion blocked if referenced in transactions.
- FR-D2: Unique SKU per organization (`UNIQUE(organization_id, sku)`), auto-generation helper + manual override.
- FR-D3: Batch management (`product_batches`) with `batch_number` and `expiry_date` for medical/perishable goods.
- FR-D4: Stock movements (`stock_transactions`) capture `quantity_before`, `quantity_change`, `quantity_after`, `user_id`, `reason`, and reference link.
- FR-D5: Strict negative stock prevention (`current_stock >= 0`) via row locking (`FOR UPDATE`) and MySQL `CHECK` constraint.

### Module E: Supplier & Purchase Management
- FR-E1: Supplier directory with contact info and configurable `lead_time_days`.
- FR-E2: Multi-item purchase orders with invoice reference, unit cost, payment status (`pending`, `partial`, `paid`), and `paid_amount`.
- FR-E3: Confirming a purchase atomically increases `products.current_stock`, creates/updates `product_batches`, updates `products.weighted_avg_cost`, and logs `purchase_in` in `stock_transactions`.

### Module F: Sales & Billing
- FR-F1: Customer management + optional walk-in customer entry.
- FR-F2: Multi-product billing with real-time total, discount, tax, and server-side stock validation.
- FR-F3: Unique sequential/formatted invoice number per organization (`INV-YYYYMM-XXXX`) and print-ready HTML/CSS invoice.
- FR-F4: Captures `unit_cost_snapshot` (from `products.weighted_avg_cost`) on every `sale_items` row to compute accurate historical `gross_profit`.
- FR-F5: Sales returns validate returned quantity `<= (quantity - returned_quantity)`, optionally restock non-damaged items, and adjust financial/return records.

### Module G & H: Asset Management, Maintenance & Warranty
- FR-G1: Assets are distinct from saleable inventory, identified by `UNIQUE(organization_id, asset_code)` and optional `serial_number`.
- FR-G2: Track condition (`excellent`, `good`, `fair`, `poor`, `damaged`), location, purchase date/value, warranty expiry, and status (`available`, `assigned`, `under_maintenance`, `damaged`, `lost`, `retired`).
- FR-G3: Enforce at most ONE active assignment (`returned_at IS NULL`) per asset at any time.
- FR-G4: Support assign, return, transfer (atomic return + new assignment), and retirement/disposal.
- FR-H1: Maintenance records capture service type, date, next service date, vendor, expense, and completion status.
- FR-H2: Staff can report asset issues (`asset_issues`); Admin reviews, schedules maintenance if needed, and resolves.

### Module I: Smart Business Features (Rule-Based)
- FR-I1: Low-stock (`0 < current_stock <= min_stock_threshold`) & Out-of-stock (`current_stock = 0`).
- FR-I2: Expiry alerts (batches expiring within configured `expiry_alert_days` or already expired with `quantity_remaining > 0`).
- FR-I3: Dead-stock detection (active products with `current_stock > 0` and no `sale_out` in `dead_stock_days`, e.g., 60 days).
- FR-I4: Overstock detection (`current_stock > min_stock_threshold * overstock_multiplier` when sales velocity is low).
- FR-I5: Transparent Restock Recommendation Formula:
  - `Average Daily Sales (ADS)` = Total units sold in last 30 days / 30
  - `Estimated Lead-Time Demand` = `ADS * Supplier Lead Time (days)`
  - `Safety Stock` = Product `safety_stock` (or `ADS * safety_stock_days`)
  - `Reorder Requirement` = `Estimated Lead-Time Demand + Safety Stock`
  - `Available Inventory Position` = `current_stock + Pending Confirmed Incoming Stock`
  - `Suggested Purchase Qty` = `max(0, Reorder Requirement - Available Inventory Position)`
- FR-I6: Warranty expiry alerts & overdue maintenance reminders surfaced in the centralized Notification Center.

### Module J & K: Analytics, Reports, Logs & Settings
- FR-J1: Date-range filtered reports for sales, revenue, gross profit, purchases, inventory valuation, top/slow/dead stock, category stock, supplier summary, asset utilization, and maintenance cost.
- FR-J2: Interactive charts rendered cleanly using HTML5 `<canvas>` / `<svg>` + Vanilla JS, plus CSV export with proper CSV formula-injection escaping.
- FR-K1: Immutable `activity_logs` recording user, action, entity, before/after JSON (sanitized of passwords/tokens), IP, and timestamp.
- FR-K2: Organization settings (thresholds, currency symbol, default theme) and user light/dark theme toggle persisted cleanly.

---

## 4. Non-Functional Requirements

- **Security:** OWASP fundamentals (SQLi, XSS, CSRF, Session Fixation, Broken Access Control / IDOR, Rate Limiting).
- **Responsiveness:** Desktop (>=1024px), Tablet (768–1023px), Mobile (<768px) with collapsible sidebar.
- **Accessibility:** Semantic HTML5 landmarks, `<label for>`, keyboard focus outlines, sufficient contrast in light/dark themes.
- **Maintainability:** Modular separation (Views vs API vs Services vs Config) understandable by 2 college students for viva defense.
