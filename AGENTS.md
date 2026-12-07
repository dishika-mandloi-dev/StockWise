# AGENTS.md — StockWise Permanent Development Rules

This file defines the non-negotiable rules, architecture constraints, technology boundaries, security standards, and phase-gated workflow for **StockWise – Smart Stock & Asset Management System** (Academic Topic No. 44).

---

## 1. Strict Technology Restrictions

**Allowed Technologies ONLY:**
- **Frontend Markup & Styling:** HTML5, CSS3 (native CSS variables, Grid, Flexbox, print media queries).
- **Frontend Scripting:** Vanilla JavaScript (ES6+, Fetch API, DOM APIs, HTML5 `<canvas>`, inline `<svg>`).
- **Backend:** PHP 8.x (built-in functions, PDO with `pdo_mysql`, native PHP sessions, `password_hash()` / `password_verify()`).
- **Database:** Actual **MySQL 8.x** (InnoDB storage engine, `utf8mb4` character set, `DECIMAL` for currency/quantities). Do NOT use SQLite or MariaDB as silent substitutes.

**Strictly Forbidden:**
- Python, Node.js, Express.js, Laravel, React, Angular, Vue.js.
- Bootstrap, Tailwind CSS, jQuery, Chart.js, or any external CSS/JS frameworks or runtime libraries.
- External AI/ML libraries or paid APIs, Firebase, MongoDB.
- Modifying system `PATH`, disabling OS/browser security settings, installing global software, or altering unrelated files without explicit user permission.

---

## 2. Architecture & Multi-Tenancy Rules

1. **Centralized Single Application:**
   - One public landing page (`public/index.php` or `index.php` router).
   - One common login page (`public/login.php`).
   - One business registration page (`public/register.php`) — creates a new organization and its initial `admin` user only.
   - One Admin Dashboard (`admin/`).
   - One Staff Dashboard (`staff/`).
   - One shared PHP backend (`config/`, `includes/`, `services/`, `api/`).
   - One centralized MySQL database (`stockwise_db`).
2. **Organization Isolation (Strict Multi-Tenancy):**
   - Every organization-scoped table MUST include `organization_id` with a foreign key to `organizations(id)`.
   - Every SQL query on tenant data MUST filter by `$_SESSION['organization_id']` on the server.
   - NEVER trust `organization_id`, `user_id`, `role`, prices, or permissions passed from browser requests.
3. **Role-Based Access Control (RBAC):**
   - Roles: `admin` and `staff`.
   - Enforce permissions server-side in PHP middleware/guards before executing any page render or API action.
   - Staff MUST NEVER view purchase prices (`purchase_price`, `weighted_avg_cost`), gross profit, organization-wide financial reports, employee management, business settings, other users' confidential records, or delete products.
4. **Code Reuse:**
   - Do not duplicate entire modules for Admin and Staff. Reuse shared UI components, CSS design tokens, JS utilities, and PHP service classes.

---

## 3. Database & Inventory Integrity Rules

1. **Normalization & Engine:** InnoDB, `utf8mb4_unicode_ci`, 3NF design, proper PK/FK/UNIQUE/CHECK constraints and composite indexes.
2. **Monetary Precision:** Always use `DECIMAL(12,2)` (never `FLOAT` or `DOUBLE`) for prices, costs, totals, and profits.
3. **Single Stock Mutation Mechanism:**
   - All stock changes MUST occur inside a single PHP `PDO` transaction (`beginTransaction()` / `commit()` / `rollBack()`) using `SELECT ... FOR UPDATE` row-level locking inside `InventoryService`.
   - Do NOT put stock-updating triggers on `purchase_items` or `sale_items` that would duplicate PHP updates and double-count inventory.
4. **Historical Costing Integrity:**
   - Use **Weighted Average Cost (WAC)** updated on confirmed purchases.
   - Store `unit_cost_snapshot` on `sale_items` and `stock_transactions` at the time of sale so historical gross profit never changes retroactively when future purchase prices change.
5. **No Negative Stock & Soft Deactivation:**
   - Enforce `current_stock >= 0` in both PHP validation and MySQL `CHECK` constraints.
   - Never permanently delete historical financial, stock, or asset lifecycle records; use `status = 'inactive'` or `'retired'`.
6. **Asset Integrity:**
   - Individually identifiable physical assets are tracked in `assets`, separate from bulk saleable inventory (`products`).
   - Enforce one active assignment per asset (`returned_at IS NULL`) at both PHP and MySQL level.

---

## 4. Security Requirements

- `password_hash($password, PASSWORD_DEFAULT)` and `password_verify()`.
- `PDO` prepared statements for every query (`ATTR_EMULATE_PREPARES => false`).
- `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')` on all HTML output.
- CSRF tokens on every state-changing form and API request (`POST`, `PUT`, `PATCH`, `DELETE`).
- `session_regenerate_id(true)` after login; `HttpOnly`, `SameSite=Lax` session cookies.
- Server-side input validation and type casting on all IDs, quantities, and amounts.
- Login rate limiting via `login_attempts` table.
- Safe error handling (log detailed errors internally, show generic safe messages to users).
- Never commit `.env`, real DB credentials, passwords, or session secrets to Git.

---

## 5. Strict Phase-Based Workflow

Development is strictly divided into Phases `00` through `12`:
- Complete **ONLY** the phase explicitly requested by the user.
- Do **NOT** start the next phase automatically.
- At the end of every phase:
  1. Run syntax, query, constraint, and permission tests applicable to that phase.
  2. Fix any errors found in that phase.
  3. Update persistent context docs (`PROJECT_CONTEXT.md`, `PROGRESS.md`, `DECISIONS.md`, `CHANGELOG.md`, `TESTING_LOG.md`, `HANDOFF.md`).
  4. Generate the student-friendly phase document `docs/phases/PHASE_XX_NAME.md` (with simple English + helpful Hinglish explanations) and its printable HTML version `docs/printable/PHASE_XX_NAME.html`.
  5. Clearly report completed items, test results (never fabricate results), blockers, manual testing steps, and stop for user approval.
- For database changes in later phases, create versioned SQL migration scripts (`database/migrations/`) instead of resetting/destroying existing data without permission.
