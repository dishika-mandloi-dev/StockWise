<?php
/**
 * admin/dashboard.php
 * Database-driven Admin Dashboard built on the reusable StockWise SaaS shell.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Admin Dashboard';
$pageHeading  = 'Admin Overview';
$pageSubtitle = 'Live organization metrics for ' . (string) ($_SESSION['org_name'] ?? 'your business');
$activeNav    = 'dashboard';
$headerActionsHtml = '<a class="btn btn-primary btn-sm" href="' . e(appUrl('/admin/products.php')) . '">' . sw_icon('box', 16) . ' Products</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/alerts.php')) . '">' . sw_icon('bell', 16) . ' Smart Alerts</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/reports.php')) . '">' . sw_icon('chart', 16) . ' Reports</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/logs.php')) . '">' . sw_icon('activity', 16) . ' Logs</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/settings.php')) . '">' . sw_icon('settings', 16) . ' Settings</a>';
$extraScripts = ['/assets/js/dashboard.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="dashboardRoot" data-api="<?= e(appUrl('/api/dashboard.php')) ?>">
  <!-- Row 1: Core Financial & Inventory KPIs -->
  <section class="kpi-grid" aria-label="Primary business statistics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Active Products</div>
        <div id="kpiTotalProducts" class="kpi-value">—</div>
        <div id="kpiStockUnits" class="kpi-hint">Loading units...</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Inventory Cost Value</div>
        <div id="kpiInventoryValue" class="kpi-value">—</div>
        <div class="kpi-hint">Weighted Average Cost basis</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('chart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Monthly Sales</div>
        <div id="kpiMonthlySales" class="kpi-value">—</div>
        <div id="kpiTodaySales" class="kpi-hint">Today: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('cart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Monthly Gross Profit</div>
        <div id="kpiGrossProfit" class="kpi-value">—</div>
        <div class="kpi-hint">Admin confidential metric</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('shield', 20) ?></div>
    </article>
  </section>

  <!-- Row 2: Alerts, Assets & Staff KPIs -->
  <section class="kpi-grid" aria-label="Operational indicators">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Low / Out of Stock</div>
        <div id="kpiLowOutStock" class="kpi-value">—</div>
        <div id="kpiExpiring" class="kpi-hint">Expiring batches: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Physical Assets</div>
        <div id="kpiAssets" class="kpi-value">—</div>
        <div id="kpiMaint" class="kpi-hint">In maintenance: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('monitor', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Active Staff</div>
        <div id="kpiActiveStaff" class="kpi-value">—</div>
        <div id="kpiTotalUsers" class="kpi-hint">Total users: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('users', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Quick Actions</div>
        <div style="display:flex; gap:0.45rem; flex-wrap:wrap; margin-top:0.35rem;">
          <a class="btn btn-primary btn-sm" href="<?= e(appUrl('/admin/products.php')) ?>">Add Product</a>
          <a class="btn btn-secondary btn-sm" href="<?= e(appUrl('/admin/purchases.php')) ?>">New Purchase</a>
        </div>
        <div id="kpiPurchasesHint" class="kpi-hint">Monthly purchases &amp; dues loading...</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('activity', 20) ?></div>
    </article>
  </section>

  <!-- Row 3: Live Activity Feed & Honest Module Readiness -->
  <div class="dashboard-split">
    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Recent Organization Activity</h2>
        <span class="badge badge-info">Live MySQL</span>
      </div>
      <div id="recentActivityBody"></div>
    </section>

    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Module Rollout Status</h2>
        <span class="badge badge-success">Phase 10 Live</span>
      </div>
      <p class="text-muted" style="font-size:0.84rem;">
        Statistics above query real MySQL tables (<code>0</code> appears where modules are not yet populated).
      </p>
      <div class="module-status-grid">
        <div class="module-tile">
          <div><strong>Auth &amp; Staff</strong><div class="text-muted" style="font-size:0.78rem;">Org, RBAC, Staff CRUD</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Inventory</strong><div class="text-muted" style="font-size:0.78rem;">Products, Batches, Stock</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Purchases</strong><div class="text-muted" style="font-size:0.78rem;">Suppliers &amp; WAC</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Sales &amp; Billing</strong><div class="text-muted" style="font-size:0.78rem;">Invoices &amp; Returns</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Assets &amp; Maint.</strong><div class="text-muted" style="font-size:0.78rem;">Assignments &amp; Warranty</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Smart Alerts</strong><div class="text-muted" style="font-size:0.78rem;">Rules, Restock &amp; Notices</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Analytics &amp; Reports</strong><div class="text-muted" style="font-size:0.78rem;">Charts, Valuation &amp; CSV</div></div>
          <span class="badge badge-success">Active</span>
        </div>
        <div class="module-tile">
          <div><strong>Logs &amp; Settings</strong><div class="text-muted" style="font-size:0.78rem;">Audit Trail &amp; Org Config</div></div>
          <span class="badge badge-success">Active</span>
        </div>
      </div>
    </section>
  </div>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
