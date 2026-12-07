<?php
/**
 * staff/dashboard.php
 * Database-driven Staff Dashboard built on the reusable StockWise SaaS shell.
 * Never exposes purchase prices, inventory cost value, gross profit, or staff management.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['staff']);

$pageTitle    = 'Staff Dashboard';
$pageHeading  = 'My Workspace';
$pageSubtitle = 'Personal daily operations & assigned assets at ' . (string) ($_SESSION['org_name'] ?? '');
$activeNav    = 'dashboard';
$headerActionsHtml = '<a class="btn btn-primary btn-sm" href="' . e(appUrl('/staff/pos_sales.php')) . '">' . sw_icon('cart', 16) . ' New Sale</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/staff/inventory.php')) . '">' . sw_icon('box', 16) . ' Stock &amp; Inventory</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/staff/my_assets.php')) . '">' . sw_icon('monitor', 16) . ' My Assets</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/staff/alerts.php')) . '">' . sw_icon('bell', 16) . ' Alerts</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/shared/profile.php')) . '">' . sw_icon('user', 16) . ' My Profile</a>';
$extraScripts = ['/assets/js/dashboard.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="dashboardRoot" data-api="<?= e(appUrl('/api/dashboard.php')) ?>">
  <section class="kpi-grid" aria-label="Staff personal statistics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Today's My Sales</div>
        <div id="kpiStaffTodaySales" class="kpi-value">—</div>
        <div id="kpiStaffSalesCount" class="kpi-hint">Loading invoices...</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('cart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Today Stock In / Out</div>
        <div id="kpiStaffStockInOut" class="kpi-value">—</div>
        <div class="kpi-hint">Received / Dispatched units</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">My Assigned Assets</div>
        <div id="kpiStaffAssignedAssets" class="kpi-value">—</div>
        <div id="kpiStaffOpenIssues" class="kpi-hint">Open reported issues: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('monitor', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Stock Alerts</div>
        <div id="kpiStaffStockAlerts" class="kpi-value">—</div>
        <div class="kpi-hint">Non-confidential stock quantities</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>
  </section>

  <div class="dashboard-split">
    <section class="card">
      <div class="card-header">
        <h2 class="card-title">My Assigned Physical Assets</h2>
        <span class="badge badge-success">Active</span>
      </div>
      <div id="staffAssignedAssetsBody"></div>
    </section>

    <section class="card">
      <div class="card-header">
        <h2 class="card-title">My Recent Activity</h2>
        <span class="badge badge-info">Live MySQL</span>
      </div>
      <div id="recentActivityBody"></div>
    </section>
  </div>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
