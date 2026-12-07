<?php
/**
 * includes/layout_header.php
 * Shared authenticated application shell header, sidebar, and top navigation bar.
 *
 * Expected optional variables from caller page:
 *  - $pageTitle (string)
 *  - $pageHeading (string)
 *  - $pageSubtitle (string)
 *  - $activeNav (string)
 *  - $headerActionsHtml (string, optional trusted HTML)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';

$pageTitle    = $pageTitle ?? 'StockWise';
$pageHeading  = $pageHeading ?? $pageTitle;
$pageSubtitle = $pageSubtitle ?? '';
$activeNav    = $activeNav ?? 'dashboard';
$userName     = (string) ($_SESSION['full_name'] ?? 'User');
$userRole     = currentUserRole();
$themePref    = (string) ($_SESSION['theme_preference'] ?? 'system');
$initialTheme = ($themePref === 'dark') ? 'dark' : 'light';
$initials     = strtoupper(mb_substr($userName, 0, 1, 'UTF-8'));
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($initialTheme) ?>" data-theme-pref="<?= e($themePref) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?= csrfMetaTag() ?>
  <title><?= e($pageTitle) ?> — StockWise</title>
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/tokens.css')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/base.css')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/layout.css')) ?>">
  <link rel="stylesheet" href="<?= e(appUrl('/assets/css/components.css')) ?>">
</head>
<body>
  <a href="#mainContent" class="skip-link">Skip to main content</a>
  <div id="appShell" class="app-shell">
    <?php require __DIR__ . '/layout_sidebar.php'; ?>

    <div class="main-wrapper">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" id="mobileMenuBtn" class="icon-btn mobile-menu-btn"
                  aria-label="Open navigation menu" aria-expanded="false" aria-controls="appSidebar">
            <?= sw_icon('menu', 18) ?>
          </button>

          <button type="button" id="desktopCollapseBtn" class="icon-btn desktop-collapse-btn"
                  aria-label="Toggle sidebar width" aria-expanded="true" aria-controls="appSidebar">
            <?= sw_icon('panel', 18) ?>
          </button>

          <div class="topbar-search">
            <label for="topbarSearchInput" class="sr-only">Quick filter dashboard</label>
            <span class="topbar-search-icon"><?= sw_icon('search', 15) ?></span>
            <input type="search" id="topbarSearchInput" placeholder="Filter visible items...">
          </div>
        </div>

        <div class="topbar-right">
          <button type="button" id="themeToggleBtn" class="icon-btn"
                  data-theme-api="<?= e(appUrl('/api/settings.php')) ?>"
                  aria-label="Toggle light or dark theme" title="Toggle theme">
            <?= sw_icon('sun', 18) ?>
          </button>

          <!-- Notification Center Dropdown -->
          <div class="dropdown-anchor" id="notifCenterAnchor"
               data-notif-api="<?= e(appUrl('/api/alerts.php')) ?>"
               data-alerts-url="<?= e(appUrl($userRole === 'admin' ? '/admin/alerts.php' : '/staff/alerts.php')) ?>">
            <button type="button" id="notifToggleBtn" class="icon-btn"
                    aria-label="Open notifications" aria-expanded="false" aria-controls="notifPanel">
              <?= sw_icon('bell', 18) ?>
              <span id="notifDot" class="notif-dot" aria-hidden="true"></span>
            </button>
            <div id="notifPanel" class="dropdown-panel" role="region" aria-label="Notifications">
              <div class="dropdown-header">
                <span>Notifications</span>
                <div style="display:flex; align-items:center; gap:0.4rem;">
                  <span id="notifCountBadge" class="badge badge-neutral">0</span>
                  <a href="<?= e(appUrl($userRole === 'admin' ? '/admin/alerts.php' : '/staff/alerts.php')) ?>"
                     style="font-size:0.75rem; font-weight:600;">View All</a>
                </div>
              </div>
              <div id="notifListBody" class="dropdown-body">
                <div class="ui-state" style="padding:1.25rem 0.75rem;">
                  <p style="margin:0; font-size:0.82rem;">Loading alerts...</p>
                </div>
              </div>
            </div>
          </div>

          <!-- User Profile Dropdown -->
          <div class="dropdown-anchor">
            <button type="button" id="profileToggleBtn" class="profile-trigger"
                    aria-expanded="false" aria-controls="profilePanel">
              <span class="avatar-circle" aria-hidden="true"><?= e($initials) ?></span>
              <span class="profile-meta">
                <span class="profile-meta-name"><?= e($userName) ?></span>
                <span class="profile-meta-role"><?= e($userRole) ?></span>
              </span>
            </button>
            <div id="profilePanel" class="dropdown-panel narrow" role="menu">
              <div class="dropdown-header">
                <span><?= e($userName) ?></span>
                <span class="badge badge-info"><?= e(ucfirst($userRole)) ?></span>
              </div>
              <div class="dropdown-body">
                <a class="dropdown-link" href="<?= e(appUrl('/shared/profile.php')) ?>" role="menuitem">
                  <?= sw_icon('user', 16) ?> My Profile &amp; Password
                </a>
                <?php if ($userRole === 'admin'): ?>
                  <a class="dropdown-link" href="<?= e(appUrl('/admin/staff.php')) ?>" role="menuitem">
                    <?= sw_icon('users', 16) ?> Manage Staff
                  </a>
                  <a class="dropdown-link" href="<?= e(appUrl('/admin/settings.php')) ?>" role="menuitem">
                    <?= sw_icon('settings', 16) ?> Org Settings
                  </a>
                <?php endif; ?>
                <form method="POST" action="<?= e(appUrl('/public/logout.php')) ?>">
                  <?= csrfField() ?>
                  <button type="submit" class="dropdown-link" role="menuitem" style="color:var(--color-danger);">
                    <?= sw_icon('logout', 16) ?> Sign Out
                  </button>
                </form>
              </div>
            </div>
          </div>
        </div>
      </header>

      <main id="mainContent" class="page-content" tabindex="-1">
        <div class="page-header">
          <div>
            <h1 class="page-title"><?= e($pageHeading) ?></h1>
            <?php if ($pageSubtitle !== ''): ?>
              <p class="page-subtitle"><?= e($pageSubtitle) ?></p>
            <?php endif; ?>
          </div>
          <?php if (!empty($headerActionsHtml)): ?>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
              <?= $headerActionsHtml ?>
            </div>
          <?php endif; ?>
        </div>
