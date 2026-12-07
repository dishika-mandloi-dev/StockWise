<?php
/**
 * admin/inventory.php
 * Admin Stock Movements, Damaged/Lost, Adjustments & History view.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['admin']);

$pageTitle     = 'Stock Movements';
$pageHeading   = 'Stock Operations & Ledger';
$pageSubtitle  = 'Track stock-in, stock-out, damaged/lost items, adjustments, and full audit history';
$activeNav     = 'inventory';
$inventoryMode = 'movements';
$extraScripts  = ['/assets/js/inventory.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/inventory_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
