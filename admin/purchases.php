<?php
/**
 * admin/purchases.php
 * Admin-only Multi-Product Purchase Orders, Confirmation (Stock + WAC) & Payment Tracking.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Purchase Orders';
$pageHeading  = 'Purchases & Supplier Invoices';
$pageSubtitle = 'Record multi-product purchases, confirm stock receipt, update WAC, and track pending dues';
$activeNav    = 'purchases';
$headerActionsHtml = '<a class="btn btn-secondary btn-sm" href="' . e(appUrl('/admin/suppliers.php')) . '">' . sw_icon('users', 16) . ' Suppliers</a>';
$extraScripts = ['/assets/js/purchases.js'];

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="purchasesRoot"
     data-suppliers-api="<?= e(appUrl('/api/suppliers.php')) ?>"
     data-purchases-api="<?= e(appUrl('/api/purchases.php')) ?>"
     data-products-api="<?= e(appUrl('/api/products.php')) ?>">

  <section class="kpi-grid" aria-label="Purchase summary metrics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Confirmed Purchase Spend</div>
        <div id="purSumSpend" class="kpi-value">—</div>
        <div class="kpi-hint">Received &amp; stocked orders</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('chart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Pending Supplier Dues</div>
        <div id="purSumDues" class="kpi-value">—</div>
        <div class="kpi-hint">Unpaid / partial balances</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Confirmed Orders</div>
        <div id="purSumConfirmed" class="kpi-value">—</div>
        <div class="kpi-hint">Total non-cancelled: <span id="purSumTotal">—</span></div>
      </div>
      <div class="kpi-icon"><?= sw_icon('truck', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Awaiting Delivery</div>
        <div id="purSumOrdered" class="kpi-value">—</div>
        <div class="kpi-hint">Status = ordered (pending stock)</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>
  </section>

  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Purchase History &amp; Reports</h2>
      <button type="button" id="btnNewPurchase" class="btn btn-primary btn-sm">+ Record Purchase</button>
    </div>

    <div class="filter-toolbar" style="grid-template-columns: 1.5fr repeat(5, minmax(110px, 1fr));">
      <div class="form-field">
        <label for="purSearch">Search Invoice / Supplier</label>
        <input type="search" id="purSearch" placeholder="Invoice ref or supplier...">
      </div>
      <div class="form-field">
        <label for="purSupplierFilter">Supplier</label>
        <select id="purSupplierFilter">
          <option value="">All Suppliers</option>
        </select>
      </div>
      <div class="form-field">
        <label for="purStatusFilter">Order Status</label>
        <select id="purStatusFilter">
          <option value="">All Statuses</option>
          <option value="draft">Draft</option>
          <option value="ordered">Ordered</option>
          <option value="confirmed">Confirmed</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>
      <div class="form-field">
        <label for="purPayFilter">Payment</label>
        <select id="purPayFilter">
          <option value="">All Payments</option>
          <option value="pending">Pending</option>
          <option value="partial">Partial</option>
          <option value="paid">Paid</option>
        </select>
      </div>
      <div class="form-field">
        <label for="purFromDate">From Date</label>
        <input type="date" id="purFromDate">
      </div>
      <div class="form-field">
        <label for="purToDate">To Date</label>
        <input type="date" id="purToDate">
      </div>
    </div>

    <div id="purchasesTableContainer"></div>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
