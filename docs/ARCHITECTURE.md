# ARCHITECTURE.md — StockWise System Architecture

## 1. High-Level Layered Architecture

StockWise follows a clean **4-Layer Modular Web Architecture** tailored for PHP 8.x + MySQL 8.0 + Vanilla JS without frameworks:

```text
+-------------------------------------------------------------------+
|  1. Presentation Layer (Browser)                                  |
|     - HTML5 semantic pages (public/, admin/, staff/, shared/)     |
|     - CSS3 Design System (variables, light/dark themes, print CSS)|
|     - Vanilla JS (Fetch API client, Canvas/SVG charts, UI modals) |
+---------------------------------+---------------------------------+
                                  | HTTPS / HTTP (JSON + Form POST)
                                  v
+---------------------------------+---------------------------------+
|  2. Controller / Entry Layer (PHP Pages & api/*.php)              |
|     - Session bootstrap & security headers                        |
|     - CSRF verification & RBAC middleware (requireAuth/requireRole)|
|     - Input sanitization & validation                             |
+---------------------------------+---------------------------------+
                                  | Function / Service Calls
                                  v
+---------------------------------+---------------------------------+
|  3. Business Logic Layer (services/*.php)                         |
|     - AuthService, InventoryService, PurchaseService, SaleService |
|     - AssetService, MaintenanceService, SmartAlertService,        |
|       AnalyticsService, AuditLogService                           |
|     - Atomic PDO transactions & row locking (SELECT ... FOR UPDATE)|
+---------------------------------+---------------------------------+
                                  | PDO Prepared Statements
                                  v
+---------------------------------+---------------------------------+
|  4. Data Layer (MySQL 8.0 — InnoDB, utf8mb4)                      |
|     - 23 Normalized Tables (3NF) scoped by organization_id        |
|     - CHECK constraints, UNIQUE composite keys, Foreign Keys      |
|     - SQL Views & Stored Procedures (reporting & alert generation)|
+-------------------------------------------------------------------+
```

---

## 2. Planned Directory Structure & Responsibilities

```text
StockWise/
├── AGENTS.md                        # Permanent project rules
├── README.md                        # Setup & overview
├── .gitignore                       # Excludes .env, logs, IDE junk
├── .env.example                     # Sample DB/app config (never real secrets)
│
├── config/
│   ├── app.php                      # App constants, timezone, session settings
│   └── database.php                 # Singleton PDO connection factory
│
├── includes/
│   ├── session.php                  # Secure session start & cookie parameters
│   ├── auth_guard.php               # requireAuth(), requireRole(), org isolation helpers
│   ├── csrf.php                     # generateCsrfToken(), verifyCsrfToken()
│   ├── helpers.php                  # e() XSS escape, jsonResponse(), validation helpers
│   ├── layout_header.php            # Shared app shell topbar + sidebar opener
│   ├── layout_sidebar.php           # Role-aware collapsible navigation menu
│   └── layout_footer.php            # Shared scripts, toast container, modal container
│
├── services/
│   ├── AuthService.php              # Registration, login, rate limit, password change
│   ├── StaffService.php             # Admin staff CRUD & password resets
│   ├── InventoryService.php         # Sole writer of stock quantities, WAC & ledger
│   ├── PurchaseService.php          # Suppliers, purchase orders, stock-in confirmation
│   ├── SaleService.php              # Customers, sales, billing, returns, profit snapshot
│   ├── AssetService.php             # Assets, assign/return/transfer/dispose lifecycle
│   ├── MaintenanceService.php       # Service schedules, repair logs, issue resolution
│   ├── SmartAlertService.php        # Low/out/expiry/dead/overstock & restock formula
│   ├── AnalyticsService.php         # Aggregated KPIs, chart datasets, CSV export
│   └── AuditLogService.php          # Immutable activity logging (before/after JSON)
│
├── api/
│   ├── auth.php                     # Login, register, logout, profile endpoints
│   ├── dashboard.php                # Admin & Staff KPIs + chart JSON
│   ├── products.php                 # Product & category CRUD + pagination
│   ├── inventory.php                # Stock-in/out, damaged/lost, adjustments, batches
│   ├── suppliers.php                # Supplier CRUD & purchase history
│   ├── purchases.php                # Create, confirm, record payment
│   ├── sales.php                    # Create sale, list invoices, process returns
│   ├── assets.php                   # Asset CRUD, assign, return, transfer, retire
│   ├── maintenance.php              # Maintenance records & asset issues
│   ├── notifications.php            # Refresh/list/mark-read smart alerts
│   ├── analytics.php                # Reports & CSV export endpoints
│   ├── staff.php                    # Admin-only staff management
│   └── settings.php                 # Org settings & theme preferences
│
├── public/
│   ├── index.php                    # Public SaaS landing page
│   ├── login.php                    # Common login page (Admin & Staff)
│   ├── register.php                 # Business + initial Admin registration
│   └── logout.php                   # Destroys session securely
│
├── admin/
│   ├── dashboard.php                # Admin overview & charts
│   ├── products.php                 # Products, categories & batches
│   ├── inventory.php                # Stock movements & adjustments
│   ├── suppliers.php                # Suppliers directory
│   ├── purchases.php                # Purchase orders & supplier payments
│   ├── sales.php                    # All org sales & returns
│   ├── assets.php                   # Asset registry & assignments
│   ├── maintenance.php              # Maintenance logs, warranties & issues
│   ├── alerts.php                   # Smart restock & notification center
│   ├── analytics.php                # Business analytics & CSV exports
│   ├── staff.php                    # Staff account management
│   ├── logs.php                     # Organization activity logs
│   └── settings.php                 # Organization profile & alert thresholds
│
├── staff/
│   ├── dashboard.php                # Staff personal dashboard
│   ├── inventory.php                # View stock (no cost) & stock-in/out/damage
│   ├── pos_sales.php                # Create bill / record sale & own sales list
│   ├── my_assets.php                # View assigned assets & report issues
│   └── my_activity.php              # Staff personal activity history
│
├── shared/
│   ├── profile.php                  # Profile edit & password change (Admin + Staff)
│   ├── invoice_print.php            # Print-ready HTML/CSS invoice (role-checked)
│   └── notifications.php            # Role-filtered notification view
│
├── assets/
│   ├── css/
│   │   ├── tokens.css               # CSS variables (teal/emerald, navy, light/dark)
│   │   ├── base.css                 # Reset, typography, buttons, forms, badges
│   │   ├── layout.css               # App shell, collapsible sidebar, topbar, responsive
│   │   ├── components.css           # Cards, tables, modals, toasts, charts, print
│   │   └── landing.css              # Public landing & auth pages styling
│   ├── js/
│   │   ├── api.js                   # Fetch wrapper with CSRF header & error handling
│   │   ├── ui.js                    # Modals, toasts, confirmations, theme toggle, sidebar
│   │   ├── charts.js                # Vanilla JS Canvas/SVG bar, line & donut charts
│   │   └── modules/                 # Page-specific JS controllers (inventory, sales, etc.)
│   └── img/                         # Inline-friendly SVGs & brand logo
│
├── database/
│   ├── schema.sql                   # Complete MySQL 8.0 DDL (tables, indexes, views, SP)
│   ├── migrations/                  # Versioned incremental SQL scripts (001_*.sql, etc.)
│   └── seed_demo.sql                # Optional, clearly labeled realistic demo dataset
│
├── tests/                           # PHP CLI/DB verification scripts & test checklists
└── docs/                            # Persistent context, phase docs & printable HTML
```

---

## 3. Request Lifecycle & Security Boundaries

### A. Page Request Flow (SSR Shell + Dynamic Data)
1. User navigates to `/admin/products.php` or `/staff/pos_sales.php`.
2. PHP executes `includes/session.php` -> `includes/auth_guard.php`.
3. `requireAuth()` verifies `$_SESSION['user_id']`, `$_SESSION['organization_id']`, and re-checks active status if needed.
4. `requireRole(['admin'])` (or `['staff', 'admin']`) verifies authorization; unauthorized users get HTTP `403` or clean redirect.
5. Shared `layout_header.php` + `layout_sidebar.php` render the consistent UI shell, embedding a per-session CSRF token in `<meta name="csrf-token">`.

### B. API Request Flow (Fetch API -> JSON)
1. Vanilla JS calls `api.post('/api/sales.php', payload)` which attaches `X-CSRF-Token` from the meta tag.
2. PHP API endpoint validates HTTP method, `requireAuth()`, `requireRole(...)`, and `verifyCsrfToken()`.
3. Endpoint reads `organization_id` and `user_id` **exclusively from `$_SESSION`** (ignoring any IDs in request body).
4. Endpoint calls the corresponding `Service` method inside `services/`.
5. Critical inventory/financial/asset writes open a `PDO` transaction, lock rows via `SELECT ... FOR UPDATE`, update balances, append immutable ledger/audit rows, and `commit()`.
6. JSON response returns `{ "success": true, "data": ..., "message": "..." }` or HTTP `4xx/5xx` `{ "success": false, "error": "..." }`.

---

## 4. Multi-Tenant Data Isolation Design

Every business entity belongs to an organization:
- **Rule 1:** Every tenant table has `organization_id BIGINT UNSIGNED NOT NULL`.
- **Rule 2:** Every foreign key relationship between tenant tables links records within the same organization (enforced by server queries and composite keys/checks).
- **Rule 3:** Every `SELECT`, `UPDATE`, and `DELETE` includes `WHERE organization_id = :org_id` bound to `$_SESSION['organization_id']`.
- **Rule 4:** Direct URL probing (e.g., `/shared/invoice_print.php?id=99` belonging to Org B while logged into Org A) returns `404 Not Found` / `403 Forbidden` because the query checks `id = :id AND organization_id = :org_id`.

---

## 5. UI/UX Design System Tokens

| Token | Light Theme | Dark Theme | Purpose |
| :--- | :--- | :--- | :--- |
| `--color-primary` | `#0D9488` (Teal 600) | `#14B8A6` (Teal 500) | Primary buttons, active highlights |
| `--color-primary-dark` | `#0F766E` | `#0D9488` | Hover states |
| `--color-sidebar-bg` | `#0F172A` (Dark Navy) | `#090D16` | Collapsible navigation sidebar |
| `--color-bg` | `#F8FAFC` | `#0B1120` | Main application canvas |
| `--color-surface` | `#FFFFFF` | `#111827` | Cards, tables, modals |
| `--color-text` | `#0F172A` | `#F1F5F9` | Primary readable text |
| `--color-muted` | `#64748B` | `#94A3B8` | Labels, metadata |
| `--color-border` | `#E2E8F0` | `#1F2937` | Subtle borders & dividers |
| `--color-success/warn/danger` | `#059669 / #D97706 / #DC2626` | `#10B981 / #F59E0B / #EF4444` | Status badges & alerts |
| `--font-sans` | `system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif` | Same | Fast, zero-dependency typography |
