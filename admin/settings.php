<?php
/**
 * admin/settings.php
 * Admin-only Organization Profile, Currency, Default Theme & Alert Thresholds shortcut.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Organization Settings';
$pageHeading  = 'Organization Profile & Preferences';
$pageSubtitle = 'Configure company details, currency display, default theme, and business alert rules';
$activeNav    = 'settings';
$headerActionsHtml = '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/alerts.php')) . '">' . sw_icon('bell', 16) . ' Alert Thresholds</a>'
    . '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/shared/profile.php')) . '">' . sw_icon('user', 16) . ' My Profile</a>';
$extraScripts = ['/assets/js/logs_settings.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="orgSettingsRoot" data-api="<?= e(appUrl('/api/settings.php')) ?>" class="stack-gap">
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Business Profile &amp; Defaults</h2>
      <span class="badge badge-info">Admin Only</span>
    </div>

    <div id="orgSettingsAlert" class="alert-banner" role="alert"></div>

    <form id="orgSettingsForm" style="max-width:740px;">
      <div class="form-grid-2">
        <div class="form-field">
          <label for="orgName">Organization / Business Name *</label>
          <input type="text" id="orgName" name="name" required maxlength="150">
        </div>
        <div class="form-field">
          <label for="orgBtype">Business Type *</label>
          <input type="text" id="orgBtype" name="business_type" required maxlength="80" placeholder="e.g. Retail Shop, Pharmacy, IT Company">
        </div>
      </div>

      <div class="form-grid-2">
        <div class="form-field">
          <label for="orgEmail">Business Email *</label>
          <input type="email" id="orgEmail" name="email" required maxlength="150">
        </div>
        <div class="form-field">
          <label for="orgPhone">Phone Number</label>
          <input type="text" id="orgPhone" name="phone" maxlength="30">
        </div>
      </div>

      <div class="form-grid-2">
        <div class="form-field">
          <label for="orgRegNo">Registration / GSTIN No.</label>
          <input type="text" id="orgRegNo" name="registration_no" maxlength="80">
        </div>
        <div class="form-field">
          <label for="orgThemeDef">Default Organization Theme</label>
          <select id="orgThemeDef" name="theme_default">
            <option value="light">Light Theme</option>
            <option value="dark">Dark Theme</option>
          </select>
        </div>
      </div>

      <div class="form-grid-2">
        <div class="form-field">
          <label for="orgCurCode">Currency Code (3-letter ISO) *</label>
          <input type="text" id="orgCurCode" name="currency_code" required maxlength="3" placeholder="INR">
        </div>
        <div class="form-field">
          <label for="orgCurSym">Currency Symbol *</label>
          <input type="text" id="orgCurSym" name="currency_symbol" required maxlength="10" placeholder="₹">
        </div>
      </div>

      <div class="form-field">
        <label for="orgAddress">Business Address</label>
        <textarea id="orgAddress" name="address" rows="2" maxlength="500"></textarea>
      </div>

      <button type="submit" class="btn btn-primary">Save Organization Settings</button>
    </form>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
