# PROJECT_CONTEXT.md — StockWise Living Summary

**Last Updated:** 2026-12-05 (Phase 12 Completed — All Phases 00–12 Done)  
**Project:** StockWise – Smart Stock & Asset Management System (Topic No. 44)  
**Stack:** HTML5, CSS3, Vanilla JS, PHP 8.x (PDO), MySQL 8.0 (InnoDB, `utf8mb4`)

---

## 1. Core Identity & Constraints

- **Purpose:** Centralized multi-tenant web application for inventory management, supplier purchases, sales & billing, physical asset lifecycle, maintenance/warranty tracking, rule-based alerts, and analytics.
- **Zero Frameworks:** No React/Vue/Bootstrap/Tailwind/jQuery/Chart.js/Laravel/Node/Python. Pure HTML/CSS/JS + PHP + MySQL only.
- **Multi-Tenancy:** Every tenant record is scoped by `organization_id`. Data isolation is enforced on the PHP server via `$_SESSION['organization_id']`.
- **RBAC Roles:**
  - `admin`: Full organization control, financials, purchase prices, gross profit, staff CRUD, settings, asset lifecycle, reports.
  - `staff`: Operational tasks only (authorized stock-in/out, sales/billing, damaged/lost reporting, own assigned assets, issue reporting, own activity/profile). Strictly blocked from purchase prices, gross profit, financial reports, product deletion, employee management, and settings.

---

## 2. Planned Modules (A–K)

- **A. Auth & Users:** Org + Admin registration, unified login/logout, `password_hash`, session hardening, rate limiting, RBAC, staff management, profile/password change.
- **B. Admin Dashboard:** Live KPIs (products, stock units, inventory value, daily/monthly sales, gross profit, low/out/expiring stock, assets, maintenance, employees), recent activity, alerts, charts.
- **C. Staff Dashboard:** Personal daily sales, stock received/dispatched, assigned assets, reported issues, personal activity, non-confidential alerts.
- **D. Inventory:** Categories, products, unique SKU per org, WAC costing, batches/expiry, search/filter/sort/pagination, stock-in/out, damaged/lost, adjustments with mandatory reason, full stock ledger, no negative stock.
- **E. Suppliers & Purchases:** Supplier CRUD, purchase invoices, multi-product entry, payment status tracking, automatic stock + batch + WAC update on confirmation.
- **F. Sales & Billing:** Customers + walk-in, multi-product cart, discounts, unique invoice number, printable HTML/CSS invoice, stock deduction, sales returns, historical gross profit via `unit_cost_snapshot`.
- **G. Asset Management:** Asset codes, serial numbers, warranty, condition, location, statuses, single-active-assignment enforcement, return, transfer, retirement/disposal, allocation history.
- **H. Maintenance & Warranty:** Servicing schedules, repair records/expenses, next service date, warranty reminders, employee issue reporting & admin resolution.
- **I. Smart Features (Rule-Based):** Low stock, out of stock, expiry alerts, dead stock, overstock, transparent restock formula, warranty/maintenance reminders, in-app notification center.
- **J. Analytics & Reports:** Revenue, gross profit, inventory valuation, top/slow/dead stock, supplier summary, asset utilization/maintenance cost, Canvas/SVG charts, date filters, CSV export.
- **K. Logs & Settings:** Audit trail (before/after JSON without secrets), org/user settings, configurable alert thresholds, light/dark themes.

---

## 3. Current Implementation Status

| Phase | Name | Status |
| :--- | :--- | :--- |
| Phase 00 | Project Planning and Architecture | **Completed** |
| Phase 01 | Database Designing and Setup | **Completed** |
| Phase 02 | Authentication and Authorization | **Completed** |
| Phase 03 | Professional UI and Role-Based Dashboards | **Completed** |
| Phase 04 | Inventory Management | **Completed** |
| Phase 05 | Supplier and Purchase Management | **Completed** |
| Phase 06 | Sales and Billing | **Completed** *(Customers, Multi-Product POS, Printable Invoices, Historical Cost Snapshots, Gross Profit & Validated Returns ready; awaiting XAMPP PHP + `.env` for runtime tests)* |
| Phase 07 | Asset Management, Maintenance, and Warranty | **Completed** *(Asset Categories & Registry, Unique Asset Codes, Warranty Filters, Single-Active-Assignment DB+PDO Guard, Assign/Transfer/Return/Retire Lifecycle, Maintenance Expenses & Next Service Dates, Staff Assigned Assets & Issue Reporting ready; awaiting XAMPP PHP + `.env` for runtime tests)* |
| Phase 08 | Smart Business Features and Notifications | **Completed** *(Rule-based Low/Out-of-Stock, Batch Expiry, Dead-Stock, Overstock, Historical Sales-Velocity Restock with Zero-Sales Fallback, Warranty & Maintenance Alerts, Configurable Thresholds, Deduplicated Notification Center & Topbar Bell ready; awaiting XAMPP PHP + `.env` for runtime tests)* |
| Phase 09 | Business Analytics and Reports | **Completed** *(Daily/Monthly/Yearly Sales & Profit Trends, Purchase & Supplier Summaries, WAC Inventory Valuation, Category Distribution, Best/Slow/Dead Stock, Stock In/Out Trends, Asset Utilization & Maintenance Expenses, Vanilla Canvas/SVG Charts & Formula-Safe CSV Exports ready; awaiting XAMPP PHP + `.env` for runtime tests)* |
| Phase 10 | Advanced Features and UI Refinement | **Completed** *(Activity Audit Logs for Admin & Self-Only Staff History, Organization Profile Settings, DB-Persisted Light/Dark/System Theme Preferences, Universal Topbar Search, Skip-Link & Reduced-Motion A11y, `.form-grid-3` Responsive Grid, Composite Performance Indexes & Deduplication Cleanup ready; awaiting XAMPP PHP + `.env` for runtime tests)* |
| Phase 11 | Testing, Security Audit, and Deployment Prep | **Completed** *(Full Security & RBAC Audit, Partial-Include Direct-Access Fix, `display_errors=0` Hardening, Apache `.htaccess`, Phase 11 Security/Rollback Test Suite, `run_all_tests.ps1`, Master Test Cases, Bug Log & Setup/Backup/Deployment Guide ready; awaiting XAMPP PHP + `.env` to execute runtime suite)* |
| Phase 12 | Final Documentation and Viva Preparation | **Completed** *(Final `README.md`, `MASTER_PROJECT_EXPLANATION.md`, `FINAL_ACADEMIC_PROJECT_REPORT.md`, `VIVA_PREPARATION_AND_DEMO_SCRIPT.md` [80 Q&A + 5-min Demo Script], Phase 12 Doc & Printable PDF-ready HTML Handbook)* |

**Environment Findings (2026-12-05):**
- **MySQL Server 8.0** (`8.0.46`) service `MySQL80` is **Running**; requires local password authentication (`ERROR 1045` without password).
- **Git 2.56.0** installed and available in PATH.
- **PHP 8.x** not yet installed in PATH or standard directories — required before executing `php` in Phase 02 and running `tests/test_db_connection.php`.
