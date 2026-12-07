<?php
/**
 * admin/logs.php
 * Admin-only Organization Audit Trail & Activity Logs viewer.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Activity Logs';
$pageHeading  = 'Organization Activity & Audit Logs';
$pageSubtitle = 'Trace business transactions, inventory adjustments, asset transfers, and settings changes';
$activeNav    = 'logs';
$extraScripts = ['/assets/js/logs_settings.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/logs_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
