<?php
/**
 * staff/activity.php
 * Staff-only Personal Activity History viewer.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['staff']);

$pageTitle    = 'My Activity';
$pageHeading  = 'My Personal Activity History';
$pageSubtitle = 'Audit timeline of logins, stock operations, sales invoices, and asset actions performed by you';
$activeNav    = 'activity';
$extraScripts = ['/assets/js/logs_settings.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/logs_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
