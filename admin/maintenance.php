<?php
/**
 * admin/maintenance.php
 * Admin Maintenance Scheduling, Repair Expenses & Employee Issue Resolution.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Maintenance & Issues';
$pageHeading  = 'Asset Maintenance, Warranty & Issues';
$pageSubtitle = 'Schedule preventive services, track repair costs, and resolve employee-reported asset issues';
$activeNav    = 'maintenance';
$headerActionsHtml = '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/assets.php')) . '">' . sw_icon('monitor', 16) . ' Asset Registry</a>';
$extraScripts = ['/assets/js/assets.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="adminMaintRoot"
     data-assets-api="<?= e(appUrl('/api/assets.php')) ?>"
     data-maint-api="<?= e(appUrl('/api/maintenance.php')) ?>">

  <section class="kpi-grid" aria-label="Maintenance summary metrics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Total Maintenance Expense</div>
        <div id="mntSumCost" class="kpi-value">—</div>
        <div class="kpi-hint">Cumulative repair &amp; servicing</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('chart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Scheduled Services</div>
        <div id="mntSumSched" class="kpi-value">—</div>
        <div class="kpi-hint">Upcoming planned work</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('wrench', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">In Progress</div>
        <div id="mntSumProg" class="kpi-value">—</div>
        <div class="kpi-hint">Assets currently servicing</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('activity', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Overdue Next Service</div>
        <div id="mntSumOverdue" class="kpi-value">—</div>
        <div class="kpi-hint">Past scheduled service date</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>
  </section>

  <section class="card">
    <div class="card-header" style="margin-bottom:0.5rem;">
      <div class="tabs-bar" role="tablist" style="margin-bottom:0; border-bottom:none;">
        <button type="button" class="tab-btn is-active" role="tab" data-tab="records">Maintenance &amp; Repairs</button>
        <button type="button" class="tab-btn" role="tab" data-tab="issues">Reported Issues</button>
      </div>
      <button type="button" id="btnNewMaintRecord" class="btn btn-primary btn-sm">+ Log Maintenance / Repair</button>
    </div>

    <div id="tabPanelMaintRecords" class="tab-panel" style="margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: repeat(2, minmax(160px, 1fr));">
        <div class="form-field">
          <label for="mntTypeFilter">Type</label>
          <select id="mntTypeFilter">
            <option value="">All Types</option>
            <option value="preventive">Preventive</option>
            <option value="repair">Repair</option>
            <option value="inspection">Inspection</option>
            <option value="warranty_claim">Warranty Claim</option>
          </select>
        </div>
        <div class="form-field">
          <label for="mntStatusFilter">Status</label>
          <select id="mntStatusFilter">
            <option value="">All Statuses</option>
            <option value="scheduled">Scheduled</option>
            <option value="in_progress">In Progress</option>
            <option value="completed">Completed</option>
          </select>
        </div>
      </div>
      <div id="maintTableContainer"></div>
    </div>

    <div id="tabPanelMaintIssues" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: minmax(180px, 260px);">
        <div class="form-field">
          <label for="issStatusFilter">Issue Status</label>
          <select id="issStatusFilter">
            <option value="">All Issues</option>
            <option value="open">Open</option>
            <option value="in_review">In Review</option>
            <option value="resolved">Resolved</option>
            <option value="closed">Closed</option>
          </select>
        </div>
      </div>
      <div id="issuesTableContainer"></div>
    </div>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
