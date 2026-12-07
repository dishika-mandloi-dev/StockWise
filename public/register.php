<?php
/**
 * public/register.php
 * Refined Business & initial Admin registration page.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireGuest();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?= csrfMetaTag() ?>
  <title>Register Business — StockWise</title>
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/tokens.css')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/base.css')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/landing.css')) ?>">
</head>
<body>
  <header class="public-header">
    <div class="public-header-inner">
      <a class="public-brand" href="<?= e(appUrl('/public/index.php')) ?>">
        <span class="logo-mark"><?= sw_icon('box', 18) ?></span>
        <span>StockWise</span>
      </a>
      <nav class="public-nav">
        <a class="nav-link" href="<?= e(appUrl('/public/index.php')) ?>">Home</a>
        <a class="btn btn-secondary btn-sm" href="<?= e(appUrl('/public/login.php')) ?>">Sign In</a>
      </nav>
    </div>
  </header>

  <main class="auth-page-wrap wide">
    <div class="auth-card">
      <h1>Register Your Business</h1>
      <p class="text-muted">
        Creates an isolated organization workspace and its initial Admin account inside one atomic transaction.
      </p>

      <div id="formAlert" class="alert-banner" role="alert"></div>

      <form id="registerForm"
            data-api="<?= e(appUrl('/api/auth.php')) ?>"
            data-login-url="<?= e(appUrl('/public/login.php')) ?>">
        <?= csrfField() ?>

        <div class="auth-section-divider">1. Organization Details</div>
        <div class="form-grid-2">
          <div class="form-field">
            <label for="org_name">Business / Organization Name *</label>
            <input type="text" id="org_name" name="org_name" required maxlength="150" placeholder="e.g., Apex Retail Store">
          </div>
          <div class="form-field">
            <label for="business_type">Business Type</label>
            <select id="business_type" name="business_type">
              <option value="Retail Shop">Retail Shop</option>
              <option value="Medical Store">Medical Store</option>
              <option value="Electronics Store">Electronics Store</option>
              <option value="Warehouse">Warehouse</option>
              <option value="School / College">School / College</option>
              <option value="Company / Organization">Company / Organization</option>
            </select>
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-field">
            <label for="org_email">Business Email *</label>
            <input type="email" id="org_email" name="org_email" required maxlength="150" placeholder="contact@business.com">
          </div>
          <div class="form-field">
            <label for="org_phone">Business Phone</label>
            <input type="text" id="org_phone" name="org_phone" maxlength="30" placeholder="+91-9876543210">
          </div>
        </div>

        <div class="form-field">
          <label for="org_address">Business Address</label>
          <input type="text" id="org_address" name="org_address" maxlength="500" placeholder="Street, City, State">
        </div>

        <div class="auth-section-divider">2. Initial Admin Account</div>
        <div class="form-grid-2">
          <div class="form-field">
            <label for="admin_name">Admin Full Name *</label>
            <input type="text" id="admin_name" name="admin_name" required maxlength="120" placeholder="Full name">
          </div>
          <div class="form-field">
            <label for="admin_phone">Admin Phone</label>
            <input type="text" id="admin_phone" name="admin_phone" maxlength="30" placeholder="Mobile number">
          </div>
        </div>

        <div class="form-field">
          <label for="admin_email">Admin Login Email *</label>
          <input type="email" id="admin_email" name="admin_email" required maxlength="150" placeholder="admin@business.com">
        </div>

        <div class="form-grid-2">
          <div class="form-field">
            <label for="password">Password (min 8 chars) *</label>
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
          </div>
          <div class="form-field">
            <label for="confirm_password">Confirm Password *</label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Create Business Workspace</button>
      </form>
    </div>
  </main>

  <script src="<?= e(appUrl('/assets/js/auth.js')) ?>"></script>
</body>
</html>
