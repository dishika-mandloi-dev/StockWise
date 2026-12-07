<?php
/**
 * shared/sales_view.php
 *
 * Reusable Sales & Billing UI shared by admin/sales.php and staff/pos_sales.php.
 * Prevents module duplication while enforcing strict Admin vs Staff visibility.
 */

declare(strict_types=1);

if (!function_exists('currentUserRole')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isAdmin = (currentUserRole() === 'admin');
?>
<div id="salesRoot"
     data-role="<?= e(currentUserRole()) ?>"
     data-sales-api="<?= e(appUrl('/api/sales.php')) ?>"
     data-products-api="<?= e(appUrl('/api/products.php')) ?>"
     data-inventory-api="<?= e(appUrl('/api/inventory.php')) ?>"
     data-print-url="<?= e(appUrl('/shared/invoice_print.php')) ?>">

  <!-- Summary Cards -->
  <section class="kpi-grid" aria-label="Sales summary metrics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label"><?= $isAdmin ? "Today's Org Sales" : "Today's My Sales" ?></div>
        <div id="salSumToday" class="kpi-value">—</div>
        <div id="salSumTodayCount" class="kpi-hint">0 invoices today</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('cart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label"><?= $isAdmin ? 'Monthly Revenue' : 'My Monthly Sales' ?></div>
        <div id="salSumMonth" class="kpi-value">—</div>
        <div id="salSumMonthCount" class="kpi-hint">0 invoices this month</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('chart', 20) ?></div>
    </article>

    <?php if ($isAdmin): ?>
      <article class="kpi-card">
        <div>
          <div class="kpi-label">Monthly Gross Profit</div>
          <div id="salSumProfit" class="kpi-value">—</div>
          <div class="kpi-hint">Using historical cost snapshots</div>
        </div>
        <div class="kpi-icon"><?= sw_icon('shield', 20) ?></div>
      </article>
    <?php endif; ?>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Quick Billing</div>
        <div style="display:flex; gap:0.45rem; flex-wrap:wrap; margin-top:0.35rem;">
          <button type="button" id="btnNewSaleQuick" class="btn btn-primary btn-sm">+ New Sale / Bill</button>
          <button type="button" id="btnNewCustomerQuick" class="btn btn-secondary btn-sm">+ Customer</button>
        </div>
        <div class="kpi-hint">Auto stock deduction &amp; invoice</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>
  </section>

  <!-- Main Card with Tabs -->
  <section class="card">
    <div class="card-header" style="margin-bottom:0.5rem;">
      <div class="tabs-bar" role="tablist" aria-label="Sales sections" style="margin-bottom:0; border-bottom:none;">
        <button type="button" class="tab-btn is-active" role="tab" data-tab="sales"><?= $isAdmin ? 'Sales History' : 'My Sales History' ?></button>
        <button type="button" class="tab-btn" role="tab" data-tab="customers">Customers</button>
      </div>
      <button type="button" id="btnNewSaleTop" class="btn btn-primary btn-sm">+ New Sale</button>
    </div>

    <!-- Tab 1: Sales History -->
    <div id="tabPanelSales" class="tab-panel" style="margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: 2fr repeat(3, minmax(130px, 1fr));">
        <div class="form-field">
          <label for="salSearch">Search Invoice # or Customer</label>
          <input type="search" id="salSearch" placeholder="e.g. INV- or customer name...">
        </div>
        <div class="form-field">
          <label for="salStatusFilter">Status</label>
          <select id="salStatusFilter">
            <option value="">All Statuses</option>
            <option value="completed">Completed</option>
            <option value="partially_returned">Partially Returned</option>
            <option value="returned">Returned</option>
          </select>
        </div>
        <div class="form-field">
          <label for="salFromDate">From Date</label>
          <input type="date" id="salFromDate">
        </div>
        <div class="form-field">
          <label for="salToDate">To Date</label>
          <input type="date" id="salToDate">
        </div>
      </div>

      <div id="salesTableContainer"></div>
    </div>

    <!-- Tab 2: Customers -->
    <div id="tabPanelCustomers" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: 2fr auto;">
        <div class="form-field">
          <label for="custSearch">Search Customers</label>
          <input type="search" id="custSearch" placeholder="Name, phone, or email...">
        </div>
        <div>
          <button type="button" id="btnAddCustomerTab" class="btn btn-primary btn-sm">+ Add Customer</button>
        </div>
      </div>
      <div id="customersTableContainer"></div>
    </div>
  </section>
</div>
