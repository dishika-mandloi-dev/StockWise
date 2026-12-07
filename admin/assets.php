<?php
/**
 * admin/assets.php
 * Admin-only Physical Asset Registry, Categories, Assignments, Transfers, Returns & Retirement.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Asset Registry';
$pageHeading  = 'Physical Assets & Assignments';
$pageSubtitle = 'Track company equipment, serial numbers, warranties, assignments, transfers, and disposals';
$activeNav    = 'assets';
$headerActionsHtml = '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/maintenance.php')) . '">' . sw_icon('wrench', 16) . ' Maintenance &amp; Issues</a>';
$extraScripts = ['/assets/js/assets.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="adminAssetsRoot"
     data-assets-api="<?= e(appUrl('/api/assets.php')) ?>"
     data-maint-api="<?= e(appUrl('/api/maintenance.php')) ?>">

  <section class="kpi-grid" aria-label="Asset summary statistics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Active Physical Assets</div>
        <div id="astSumActive" class="kpi-value">—</div>
        <div id="astSumRetired" class="kpi-hint">Retired: 0</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('monitor', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Available / Assigned</div>
        <div id="astSumAvailAssign" class="kpi-value">—</div>
        <div class="kpi-hint">Ready vs In Use</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('users', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Maintenance / Damaged</div>
        <div id="astSumMaintDmg" class="kpi-value">—</div>
        <div class="kpi-hint">Servicing or Damaged/Lost</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('wrench', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Warranty Alerts (30d)</div>
        <div id="astSumWarranty" class="kpi-value">—</div>
        <div class="kpi-hint">Expiring soon or expired</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>
  </section>

  <section class="card">
    <div class="card-header" style="margin-bottom:0.5rem;">
      <div class="tabs-bar" role="tablist" style="margin-bottom:0; border-bottom:none;">
        <button type="button" class="tab-btn is-active" role="tab" data-tab="assets">Asset Registry</button>
        <button type="button" class="tab-btn" role="tab" data-tab="categories">Asset Categories</button>
      </div>
      <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <button type="button" id="btnNewAssetCat" class="btn btn-secondary btn-sm">+ Asset Category</button>
        <button type="button" id="btnNewAsset" class="btn btn-primary btn-sm">+ Register Asset</button>
      </div>
    </div>

    <div id="tabPanelAssets" class="tab-panel" style="margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: 2fr repeat(3, minmax(130px, 1fr));">
        <div class="form-field">
          <label for="astSearch">Search Code, Name, Serial # or Location</label>
          <input type="search" id="astSearch" placeholder="e.g. AST- or Dell Laptop...">
        </div>
        <div class="form-field">
          <label for="astCatFilter">Category</label>
          <select id="astCatFilter"><option value="">All Categories</option></select>
        </div>
        <div class="form-field">
          <label for="astStatusFilter">Lifecycle Status</label>
          <select id="astStatusFilter">
            <option value="">All Statuses</option>
            <option value="available">Available</option>
            <option value="assigned">Assigned</option>
            <option value="under_maintenance">Under Maintenance</option>
            <option value="damaged">Damaged</option>
            <option value="lost">Lost</option>
            <option value="retired">Retired</option>
          </select>
        </div>
        <div class="form-field">
          <label for="astWarrantyFilter">Warranty</label>
          <select id="astWarrantyFilter">
            <option value="">All Warranties</option>
            <option value="expiring">Expiring in 30 days</option>
            <option value="expired">Expired</option>
          </select>
        </div>
      </div>
      <div id="assetsTableContainer"></div>
    </div>

    <div id="tabPanelAssetCats" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div id="assetCatsTableContainer"></div>
    </div>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
