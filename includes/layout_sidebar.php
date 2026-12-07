<?php
/**
 * includes/layout_sidebar.php
 * Role-aware collapsible navigation sidebar (Dark Navy theme).
 * Strictly separates Admin and Staff menus; upcoming phases are clearly labeled.
 */

declare(strict_types=1);

$role      = currentUserRole();
$activeNav = $activeNav ?? 'dashboard';
$orgName   = (string) ($_SESSION['org_name'] ?? 'Organization');

if ($role === 'admin') {
    $activeItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard',       'icon' => 'dashboard', 'href' => '/admin/dashboard.php'],
        ['key' => 'products',  'label' => 'Products',        'icon' => 'box',       'href' => '/admin/products.php'],
        ['key' => 'inventory', 'label' => 'Stock Movements', 'icon' => 'activity',  'href' => '/admin/inventory.php'],
        ['key' => 'suppliers', 'label' => 'Suppliers',       'icon' => 'users',     'href' => '/admin/suppliers.php'],
        ['key' => 'purchases', 'label' => 'Purchases',       'icon' => 'truck',     'href' => '/admin/purchases.php'],
        ['key' => 'sales',     'label' => 'Sales & Billing', 'icon' => 'cart',      'href' => '/admin/sales.php'],
        ['key' => 'assets',    'label' => 'Assets',          'icon' => 'monitor',   'href' => '/admin/assets.php'],
        ['key' => 'maintenance', 'label' => 'Maintenance',   'icon' => 'wrench',    'href' => '/admin/maintenance.php'],
        ['key' => 'alerts',    'label' => 'Smart Alerts',    'icon' => 'bell',      'href' => '/admin/alerts.php'],
        ['key' => 'reports',   'label' => 'Analytics & Reports', 'icon' => 'chart', 'href' => '/admin/reports.php'],
        ['key' => 'logs',      'label' => 'Activity Logs',   'icon' => 'activity',  'href' => '/admin/logs.php'],
        ['key' => 'settings',  'label' => 'Org Settings',    'icon' => 'settings',  'href' => '/admin/settings.php'],
        ['key' => 'staff',     'label' => 'Staff Accounts',  'icon' => 'users',     'href' => '/admin/staff.php'],
        ['key' => 'profile',   'label' => 'My Profile',      'icon' => 'user',      'href' => '/shared/profile.php'],
    ];
    $upcomingItems = [];
} else {
    $activeItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard',         'icon' => 'dashboard', 'href' => '/staff/dashboard.php'],
        ['key' => 'inventory', 'label' => 'Stock & Inventory', 'icon' => 'box',       'href' => '/staff/inventory.php'],
        ['key' => 'sales',     'label' => 'POS & My Sales',    'icon' => 'cart',      'href' => '/staff/pos_sales.php'],
        ['key' => 'assets',    'label' => 'My Assigned Assets','icon' => 'monitor',   'href' => '/staff/my_assets.php'],
        ['key' => 'alerts',    'label' => 'Alerts & Notices',  'icon' => 'bell',      'href' => '/staff/alerts.php'],
        ['key' => 'activity',  'label' => 'My Activity',       'icon' => 'activity',  'href' => '/staff/activity.php'],
        ['key' => 'profile',   'label' => 'My Profile',        'icon' => 'user',      'href' => '/shared/profile.php'],
    ];
    $upcomingItems = [];
}
?>
<div id="sidebarBackdrop" class="sidebar-backdrop" aria-hidden="true"></div>

<aside id="appSidebar" class="sidebar" aria-label="Primary Sidebar Navigation">
  <div class="sidebar-brand">
    <a class="sidebar-logo" href="<?= e(appUrl(dashboardPathForRole($role))) ?>">
      <span class="logo-mark"><?= sw_icon('box', 18) ?></span>
      <span class="sidebar-logo-text">StockWise</span>
    </a>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Workspace</div>
    <?php foreach ($activeItems as $item): ?>
      <?php $isActive = ($activeNav === $item['key']); ?>
      <a class="nav-item <?= $isActive ? 'is-active' : '' ?>"
         href="<?= e(appUrl($item['href'])) ?>"
         <?= $isActive ? 'aria-current="page"' : '' ?>
         title="<?= e($item['label']) ?>">
        <span class="nav-item-main">
          <?= sw_icon($item['icon'], 18) ?>
          <span class="nav-item-label"><?= e($item['label']) ?></span>
        </span>
      </a>
    <?php endforeach; ?>

    <?php if (!empty($upcomingItems)): ?>
      <div class="nav-section-label">Upcoming Modules</div>
      <?php foreach ($upcomingItems as $up): ?>
        <span class="nav-item is-disabled"
              aria-disabled="true"
              title="<?= e($up['label']) ?> — Scheduled in <?= e($up['phase']) ?>">
          <span class="nav-item-main">
            <?= sw_icon($up['icon'], 18) ?>
            <span class="nav-item-label"><?= e($up['label']) ?></span>
          </span>
          <span class="nav-soon-pill"><?= e($up['phase']) ?></span>
        </span>
      <?php endforeach; ?>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-footer-text">
      <strong style="color:#fff; display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
        <?= e($orgName) ?>
      </strong>
      <span>Role: <?= e(ucfirst($role)) ?></span>
    </div>
  </div>
</aside>
