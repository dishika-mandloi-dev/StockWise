<?php
/**
 * staff/alerts.php
 * Staff operational Notification Center & non-confidential Stock/Expiry Alerts.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['staff']);

$pageTitle    = 'Alerts & Notifications';
$pageHeading  = 'Operational Alerts & Notifications';
$pageSubtitle = 'Real-time stock level, batch expiry, and operational notifications (non-confidential)';
$activeNav    = 'alerts';
$extraScripts = ['/assets/js/alerts.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/alerts_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
