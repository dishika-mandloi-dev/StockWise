<?php
/**
 * admin/products.php
 * Admin-only Products, Categories, Batches & Stock Management entry page.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['admin']);

$pageTitle     = 'Products & Categories';
$pageHeading   = 'Inventory & Product Catalog';
$pageSubtitle  = 'Manage categories, SKUs, pricing, batches, and stock levels for ' . (string) ($_SESSION['org_name'] ?? '');
$activeNav     = 'products';
$inventoryMode = 'products';
$extraScripts  = ['/assets/js/inventory.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
require dirname(__DIR__) . '/shared/inventory_view.php';
require dirname(__DIR__) . '/includes/layout_footer.php';
