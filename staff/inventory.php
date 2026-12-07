<?php
/**
 * staff/inventory.php
 * Staff Inventory view: browse available stock and perform authorized stock-in/out & damage/lost logs.
 * Purchase prices, WAC, product deletion, and manual adjustments are strictly blocked.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['staff']);

$pageTitle     = 'Stock & Inventory';
$pageHeading   = 'Inventory & Stock Operations';
$pageSubtitle  = 'Check stock availability and record stock-in, stock-out, damaged, or lost movements';
$activeNav     = 'inventory';
$inventoryMode = 'staff';
$extraScripts  = ['/assets/js/inventory.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/inventory_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
