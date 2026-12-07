<?php
/**
 * admin/sales.php
 * Admin-only organization-wide Sales History, Billing, Gross Profit & Sales Returns.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Sales & Billing';
$pageHeading  = 'Sales, Invoices & Returns';
$pageSubtitle = 'Create customer bills, track gross profit snapshots, print invoices, and process returns';
$activeNav    = 'sales';
$extraScripts = ['/assets/js/sales.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/sales_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
