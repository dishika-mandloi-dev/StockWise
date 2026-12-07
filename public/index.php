<?php
/**
 * public/index.php
 * Professional Public SaaS Landing Page for StockWise.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/icons.php';

startSecureSession();
$loggedIn = isLoggedIn();
$dashUrl  = $loggedIn ? appUrl(dashboardPathForRole(currentUserRole())) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>StockWise — Smart Stock &amp; Asset Management System</title>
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
      <nav class="public-nav" aria-label="Public navigation">
        <a class="nav-link" href="#features">Modules</a>
        <a class="nav-link" href="#security">Security</a>
        <?php if ($loggedIn): ?>
          <a class="btn btn-primary btn-sm" href="<?= e($dashUrl) ?>">Go to Dashboard</a>
        <?php else: ?>
          <a class="nav-link" href="<?= e(appUrl('/public/login.php')) ?>">Sign In</a>
          <a class="btn btn-primary btn-sm" href="<?= e(appUrl('/public/register.php')) ?>">Register Business</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main>
    <section class="landing-section">
      <div class="hero-grid">
        <div>
          <span class="hero-eyebrow">Multi-Tenant Inventory &amp; Asset Platform</span>
          <h1 class="hero-title">Control Every Product, Purchase, Sale &amp; Physical Asset in One Place.</h1>
          <p class="hero-desc">
            StockWise helps retail shops, pharmacies, electronics stores, warehouses, and institutions manage
            stock movements, supplier bills, invoices, and assigned company assets with strict role-based security.
          </p>
          <div class="hero-cta">
            <?php if ($loggedIn): ?>
              <a class="btn btn-primary" href="<?= e($dashUrl) ?>">Open My Dashboard</a>
            <?php else: ?>
              <a class="btn btn-primary" href="<?= e(appUrl('/public/register.php')) ?>">Create Business Workspace</a>
              <a class="btn btn-secondary" href="<?= e(appUrl('/public/login.php')) ?>">Sign In to Existing Account</a>
            <?php endif; ?>
          </div>
        </div>

        <div class="hero-preview-card" aria-label="Architecture highlights">
          <div class="card-header" style="margin-bottom:0.5rem;">
            <strong style="font-size:0.95rem;">Workspace Capabilities</strong>
            <span class="badge badge-success">MySQL 8.0 + PHP PDO</span>
          </div>
          <p class="text-muted" style="font-size:0.84rem;">
            Built with clean 3NF relational tables, atomic stock transactions, and strict organization isolation.
          </p>
          <div class="preview-mini-grid">
            <div class="preview-stat">
              <div class="kpi-label">Inventory Integrity</div>
              <strong>WAC &amp; No Negative Stock</strong>
            </div>
            <div class="preview-stat">
              <div class="kpi-label">Asset Lifecycle</div>
              <strong>Assign, Return &amp; Maintain</strong>
            </div>
            <div class="preview-stat">
              <div class="kpi-label">Access Control</div>
              <strong>Admin &amp; Staff RBAC</strong>
            </div>
            <div class="preview-stat">
              <div class="kpi-label">Smart Rules</div>
              <strong>Low, Expiry &amp; Restock</strong>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section id="features" class="landing-section" style="padding-top:1rem;">
      <h2>Core Business Modules</h2>
      <p class="text-muted">Designed cleanly for real-world daily operations without bloat.</p>
      <div class="features-grid">
        <article class="feature-card">
          <div class="feature-icon"><?= sw_icon('box', 18) ?></div>
          <h3>Inventory &amp; Batches</h3>
          <p class="text-muted" style="font-size:0.86rem; margin:0;">
            Track SKUs, categories, batch expiry dates, damaged/lost logs, and immutable stock movements.
          </p>
        </article>
        <article class="feature-card">
          <div class="feature-icon"><?= sw_icon('truck', 18) ?></div>
          <h3>Suppliers &amp; Purchases</h3>
          <p class="text-muted" style="font-size:0.86rem; margin:0;">
            Manage supplier invoices, pending dues, lead times, and automatic Weighted Average Cost updates.
          </p>
        </article>
        <article class="feature-card">
          <div class="feature-icon"><?= sw_icon('cart', 18) ?></div>
          <h3>Sales, Billing &amp; Returns</h3>
          <p class="text-muted" style="font-size:0.86rem; margin:0;">
            Multi-item invoices, printable HTML/CSS bills, validated returns, and historical gross profit snapshots.
          </p>
        </article>
        <article class="feature-card">
          <div class="feature-icon"><?= sw_icon('monitor', 18) ?></div>
          <h3>Physical Asset Registry</h3>
          <p class="text-muted" style="font-size:0.86rem; margin:0;">
            Separate identifiable assets from saleable goods with single-active-assignment guarantees.
          </p>
        </article>
        <article class="feature-card">
          <div class="feature-icon"><?= sw_icon('wrench', 18) ?></div>
          <h3>Maintenance &amp; Warranty</h3>
          <p class="text-muted" style="font-size:0.86rem; margin:0;">
            Track repair expenses, service schedules, warranty expiries, and employee issue reports.
          </p>
        </article>
        <article class="feature-card" id="security">
          <div class="feature-icon"><?= sw_icon('shield', 18) ?></div>
          <h3>Multi-Tenant Security</h3>
          <p class="text-muted" style="font-size:0.86rem; margin:0;">
            Organization-isolated queries, CSRF tokens, prepared statements, and strict Admin/Staff separation.
          </p>
        </article>
      </div>
    </section>
  </main>

  <footer class="public-footer">
    StockWise — Smart Stock &amp; Asset Management System (DBMS Academic Project Topic No. 44)
  </footer>
</body>
</html>
