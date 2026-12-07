<?php
/**
 * admin/suppliers.php
 * Admin-only Supplier Directory, Contact Management & Supplier Purchase History.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Suppliers';
$pageHeading  = 'Suppliers Directory';
$pageSubtitle = 'Manage vendor contacts, lead times, and pending supplier balances';
$activeNav    = 'suppliers';
$headerActionsHtml = '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/purchases.php')) . '">' . sw_icon('truck', 16) . ' Purchase Orders</a>';
$extraScripts = ['/assets/js/purchases.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="suppliersRoot"
     data-suppliers-api="<?= e(appUrl('/api/suppliers.php')) ?>"
     data-purchases-api="<?= e(appUrl('/api/purchases.php')) ?>">
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Registered Suppliers</h2>
      <button type="button" id="btnNewSupplier" class="btn btn-primary btn-sm">+ Add Supplier</button>
    </div>

    <div class="filter-toolbar" style="grid-template-columns: 2fr 1fr;">
      <div class="form-field">
        <label for="supSearch">Search Supplier, Contact Person or Phone</label>
        <input type="search" id="supSearch" placeholder="Type supplier name, contact, or phone...">
      </div>
      <div class="form-field">
        <label for="supStatusFilter">Status</label>
        <select id="supStatusFilter">
          <option value="active">Active Only</option>
          <option value="inactive">Inactive Only</option>
          <option value="all">All Suppliers</option>
        </select>
      </div>
    </div>

    <div id="suppliersTableContainer"></div>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
