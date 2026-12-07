<?php
/**
 * public/login.php
 * Refined common login page for Organization Admins and Staff.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireGuest();

$notice = '';
if (!empty($_SESSION['auth_notice'])) {
    $notice = (string) $_SESSION['auth_notice'];
    unset($_SESSION['auth_notice']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?= csrfMetaTag() ?>
  <title>Sign In — StockWise</title>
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
        <a class="btn btn-primary btn-sm" href="<?= e(appUrl('/public/register.php')) ?>">Register Business</a>
      </nav>
    </div>
  </header>

  <main class="auth-page-wrap">
    <div class="auth-card">
      <h1>Sign In</h1>
      <p class="text-muted" style="margin-bottom:1.25rem;">
        Common workspace login for Organization Admins and Staff members.
      </p>

      <?php if ($notice !== ''): ?>
        <div class="alert-banner is-visible warn" role="alert"><?= e($notice) ?></div>
      <?php endif; ?>

      <div id="formAlert" class="alert-banner" role="alert"></div>

      <form id="loginForm" data-api="<?= e(appUrl('/api/auth.php')) ?>">
        <?= csrfField() ?>

        <div class="form-field">
          <label for="email">Email Address</label>
          <input type="email" id="email" name="email" required autocomplete="username" placeholder="you@company.com">
        </div>

        <div class="form-field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password">
        </div>

        <button type="submit" class="btn btn-primary btn-block">Sign In to Workspace</button>
      </form>

      <p class="text-muted" style="font-size:0.84rem; text-align:center; margin:1.15rem 0 0;">
        New organization? <a href="<?= e(appUrl('/public/register.php')) ?>">Register your business here</a>
      </p>
    </div>
  </main>

  <script src="<?= e(appUrl('/assets/js/auth.js')) ?>"></script>
</body>
</html>
