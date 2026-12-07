<?php
/**
 * shared/logs_view.php
 * Reusable Activity Audit Log UI (Admin: org-wide; Staff: strictly own activity).
 */

declare(strict_types=1);

if (!function_exists('currentUserRole')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isAdmin = (currentUserRole() === 'admin');
?>
<div id="logsRoot"
     data-api="<?= e(appUrl('/api/logs.php')) ?>"
     data-role="<?= e(currentUserRole()) ?>">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= $isAdmin ? 'Organization Audit Trail' : 'My Personal Activity History' ?></h2>
        <div class="text-muted" style="font-size:0.8rem;">Immutable record from <code>activity_logs</code> (credentials always redacted)</div>
      </div>
      <span class="badge badge-info">Immutable Log</span>
    </div>

    <div class="filter-toolbar" style="grid-template-columns: 2fr <?= $isAdmin ? 'repeat(4, minmax(120px, 1fr))' : 'repeat(3, minmax(120px, 1fr))' ?>;">
      <div class="form-field">
        <label for="logSearch">Search Action or Entity</label>
        <input type="search" id="logSearch" placeholder="e.g. sale_created, asset_assigned...">
      </div>
      <?php if ($isAdmin): ?>
        <div class="form-field">
          <label for="logUserFilter">User</label>
          <select id="logUserFilter"><option value="">All Users</option></select>
        </div>
      <?php endif; ?>
      <div class="form-field">
        <label for="logEntityFilter">Entity Type</label>
        <select id="logEntityFilter"><option value="">All Entities</option></select>
      </div>
      <div class="form-field">
        <label for="logFromDate">From Date</label>
        <input type="date" id="logFromDate">
      </div>
      <div class="form-field">
        <label for="logToDate">To Date</label>
        <input type="date" id="logToDate">
      </div>
    </div>

    <div id="logsTableContainer"></div>
  </section>
</div>
