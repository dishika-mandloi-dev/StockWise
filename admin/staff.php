<?php
/**
 * admin/staff.php
 * Admin-only Staff account management page using the reusable SaaS layout & modals.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['admin']);

$pageTitle    = 'Manage Staff';
$pageHeading  = 'Staff Accounts';
$pageSubtitle = 'Create, edit, activate/deactivate, and reset passwords for staff in ' . (string) ($_SESSION['org_name'] ?? '');
$activeNav    = 'staff';
$extraScripts = ['/assets/js/staff.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div class="stack-gap">
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Add New Staff Member</h2>
      <span class="badge badge-info">Admin Only</span>
    </div>

    <div id="staffAlert" class="alert-banner" role="alert"></div>

    <form id="createStaffForm" data-api="<?= e(appUrl('/api/staff.php')) ?>">
      <div class="form-grid-2">
        <div class="form-field">
          <label for="staff_name">Full Name *</label>
          <input type="text" id="staff_name" name="full_name" required maxlength="120" placeholder="Employee full name">
        </div>
        <div class="form-field">
          <label for="staff_email">Email Address *</label>
          <input type="email" id="staff_email" name="email" required maxlength="150" placeholder="staff@business.com">
        </div>
      </div>
      <div class="form-grid-2">
        <div class="form-field">
          <label for="staff_phone">Phone</label>
          <input type="text" id="staff_phone" name="phone" maxlength="30" placeholder="Mobile number">
        </div>
        <div class="form-field">
          <label for="staff_password">Initial Password (min 8 chars) *</label>
          <input type="password" id="staff_password" name="password" required minlength="8" autocomplete="new-password">
        </div>
      </div>
      <button type="submit" class="btn btn-primary">Create Staff Account</button>
    </form>
  </section>

  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Organization Staff Directory</h2>
      <span id="staffTotalBadge" class="badge badge-neutral">0</span>
    </div>
    <div id="staffDirectoryContainer"></div>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
