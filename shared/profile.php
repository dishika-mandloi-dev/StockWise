<?php
/**
 * shared/profile.php
 * Authenticated user profile and password change page using the shared SaaS shell.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/services/AuthService.php';

requireAuth();

$profile = AuthService::getProfile(currentUserId(), currentOrgId());
if (!$profile) {
    redirect('/public/login.php');
}

$pageTitle    = 'My Profile';
$pageHeading  = 'My Profile & Security';
$pageSubtitle = (string) $profile['organization_name'] . ' · ' . (string) $profile['email'];
$activeNav    = 'profile';
$extraScripts = ['/assets/js/auth.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div class="stack-gap">
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Personal Details</h2>
      <span class="badge badge-info"><?= e(ucfirst($profile['role'])) ?></span>
    </div>

    <div id="profileAlert" class="alert-banner" role="alert"></div>

    <form id="profileForm" data-api="<?= e(appUrl('/api/auth.php')) ?>">
      <div class="form-grid-2">
        <div class="form-field">
          <label for="full_name">Full Name *</label>
          <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($profile['full_name']) ?>">
        </div>
        <div class="form-field">
          <label for="phone">Phone</label>
          <input type="text" id="phone" name="phone" maxlength="30" value="<?= e($profile['phone'] ?? '') ?>">
        </div>
      </div>

      <div class="form-field">
        <label for="theme_preference">Theme Preference</label>
        <select id="theme_preference" name="theme_preference">
          <option value="system" <?= $profile['theme_preference'] === 'system' ? 'selected' : '' ?>>System Default</option>
          <option value="light" <?= $profile['theme_preference'] === 'light' ? 'selected' : '' ?>>Light Theme</option>
          <option value="dark" <?= $profile['theme_preference'] === 'dark' ? 'selected' : '' ?>>Dark Theme</option>
        </select>
      </div>

      <button type="submit" class="btn btn-primary">Save Profile Changes</button>
    </form>
  </section>

  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Change Password</h2>
    </div>

    <div id="passwordAlert" class="alert-banner" role="alert"></div>

    <form id="passwordForm" data-api="<?= e(appUrl('/api/auth.php')) ?>">
      <div class="form-field">
        <label for="current_password">Current Password *</label>
        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
      </div>
      <div class="form-grid-2">
        <div class="form-field">
          <label for="new_password">New Password (min 8 chars) *</label>
          <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="form-field">
          <label for="confirm_password">Confirm New Password *</label>
          <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
        </div>
      </div>
      <button type="submit" class="btn btn-primary">Update Password</button>
    </form>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
