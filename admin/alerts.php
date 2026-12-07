<?php
/**
 * admin/alerts.php
 * Admin-only Smart Business Alerts, Restock Recommendations, Thresholds & Notification Center.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Smart Alerts & Notifications';
$pageHeading  = 'Smart Business Alerts & Notifications';
$pageSubtitle = 'Rule-based inventory, batch expiry, dead-stock, restock, warranty, and maintenance intelligence';
$activeNav    = 'alerts';
$extraScripts = ['/assets/js/alerts.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/alerts_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
