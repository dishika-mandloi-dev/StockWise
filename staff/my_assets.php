<?php
/**
 * staff/my_assets.php
 * Staff Assigned Physical Assets view and Issue Reporting interface.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['staff']);

$pageTitle    = 'My Assigned Assets';
$pageHeading  = 'My Assigned Assets & Issues';
$pageSubtitle = 'View physical company equipment assigned to you and report maintenance or damage issues';
$activeNav    = 'assets';
$extraScripts = ['/assets/js/assets.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="staffAssetsRoot"
     data-assets-api="<?= e(appUrl('/api/assets.php')) ?>"
     data-maint-api="<?= e(appUrl('/api/maintenance.php')) ?>">
  <div class="stack-gap">
    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Currently Assigned to Me</h2>
        <span id="myActiveAssetsBadge" class="badge badge-info">0</span>
      </div>
      <div id="myActiveAssetsContainer"></div>
    </section>

    <section class="card">
      <div class="card-header">
        <h2 class="card-title">My Reported Issues</h2>
      </div>
      <div id="myIssuesContainer"></div>
    </section>

    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Past Returned Assets</h2>
      </div>
      <div id="myAssetHistoryContainer"></div>
    </section>
  </div>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
