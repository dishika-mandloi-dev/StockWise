<?php
/**
 * staff/pos_sales.php
 * Staff POS Billing & Personal Sales History (zero purchase costs or gross profit exposed).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['staff']);

$pageTitle    = 'POS & My Sales';
$pageHeading  = 'Billing & My Sales';
$pageSubtitle = 'Create customer bills, print invoices, and review your sales transactions';
$activeNav    = 'sales';
$extraScripts = ['/assets/js/sales.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/sales_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
