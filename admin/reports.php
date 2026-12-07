<?php
/**
 * admin/reports.php
 * Admin-only Business Analytics, Interactive Canvas/SVG Charts & Formula-Safe CSV Exports.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/icons.php';

requireRole(['admin']);

$pageTitle    = 'Analytics & Reports';
$pageHeading  = 'Business Analytics & Financial Reports';
$pageSubtitle = 'Revenue, Gross Profit, Inventory Valuation, Supplier Spend, Asset Utilization & Maintenance Expenses';
$activeNav    = 'reports';
$extraScripts = ['/assets/js/analytics.js'];

$defaultFrom = (new DateTimeImmutable('-90 days'))->format('Y-m-d');
$defaultTo   = date('Y-m-d');

require dirname(__DIR__) . '/includes/layout_header.php';
?>
<div id="analyticsRoot" data-api="<?= e(appUrl('/api/analytics.php')) ?>">

  <!-- Date Range & Granularity Filter Bar -->
  <section class="card" style="margin-bottom:1.15rem;">
    <form id="analyticsFilterForm" class="filter-toolbar" style="grid-template-columns: repeat(4, minmax(150px, 1fr)); align-items:end;">
      <div class="form-field">
        <label for="anFromDate">From Date</label>
        <input type="date" id="anFromDate" value="<?= e($defaultFrom) ?>" required>
      </div>
      <div class="form-field">
        <label for="anToDate">To Date</label>
        <input type="date" id="anToDate" value="<?= e($defaultTo) ?>" required>
      </div>
      <div class="form-field">
        <label for="anGranularity">Trend Granularity</label>
        <select id="anGranularity">
          <option value="daily">Daily</option>
          <option value="monthly" selected>Monthly</option>
          <option value="yearly">Yearly</option>
        </select>
      </div>
      <div style="display:flex; gap:0.45rem; flex-wrap:wrap; padding-bottom:0.15rem;">
        <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
        <button type="button" class="btn btn-secondary btn-sm js-preset-range" data-days="30">30d</button>
        <button type="button" class="btn btn-secondary btn-sm js-preset-range" data-days="90">90d</button>
        <button type="button" class="btn btn-secondary btn-sm js-preset-range" data-days="365">1 Yr</button>
      </div>
    </form>
  </section>

  <!-- Clear Separation of Revenue, Gross Profit, Inventory Value, Purchases & Maintenance -->
  <section class="kpi-grid" aria-label="Financial & operational analytics summary">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Sales Revenue (Period)</div>
        <div id="anKpiRevenue" class="kpi-value">—</div>
        <div id="anKpiInvoices" class="kpi-hint">Invoices &amp; AOV loading...</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('cart', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Gross Profit (Period)</div>
        <div id="anKpiProfit" class="kpi-value">—</div>
        <div id="anKpiMargin" class="kpi-hint">Margin % vs COGS</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('shield', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Inventory Valuation (WAC)</div>
        <div id="anKpiInvCost" class="kpi-value">—</div>
        <div id="anKpiInvRetail" class="kpi-hint">Retail potential: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Maintenance Expenses</div>
        <div id="anKpiMaintExp" class="kpi-value">—</div>
        <div id="anKpiAssetUtil" class="kpi-hint">Asset utilization: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('wrench', 20) ?></div>
    </article>
  </section>

  <!-- Row 2: Purchase Spend & Dead Stock Valuation -->
  <section class="kpi-grid" aria-label="Procurement and capital health" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom:1.15rem;">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Purchase Spend (Period)</div>
        <div id="anKpiPurSpend" class="kpi-value">—</div>
        <div id="anKpiPurDues" class="kpi-hint">Pending supplier dues: —</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('truck', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Dead-Stock Tied Capital</div>
        <div id="anKpiDeadVal" class="kpi-value">—</div>
        <div id="anKpiDeadCnt" class="kpi-hint">Zero-sale aging inventory</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>
  </section>

  <!-- Interactive Vanilla Charts Grid -->
  <div class="dashboard-split" style="margin-bottom:1.15rem;">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Revenue vs. Gross Profit Trend</h2>
          <div class="text-muted" style="font-size:0.78rem;">Net Sales Revenue compared against Gross Profit (Revenue &minus; COGS)</div>
        </div>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="sales_trend">Export CSV</button>
      </div>
      <div id="chartSalesWrap" style="position:relative; min-height:240px;">
        <canvas id="canvasSalesTrend" style="width:100%; height:240px; display:block;"></canvas>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Stock-In vs. Stock-Out Trend</h2>
          <div class="text-muted" style="font-size:0.78rem;">Units added vs. units issued/sold from <code>stock_transactions</code></div>
        </div>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="stock_movements">Export CSV</button>
      </div>
      <div id="chartStockWrap" style="position:relative; min-height:240px;">
        <canvas id="canvasStockTrend" style="width:100%; height:240px; display:block;"></canvas>
      </div>
    </section>
  </div>

  <div class="dashboard-split" style="margin-bottom:1.15rem;">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Category-Wise Inventory Valuation</h2>
          <div class="text-muted" style="font-size:0.78rem;">Stock cost value (WAC) share per active category</div>
        </div>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="category_valuation">Export CSV</button>
      </div>
      <div id="chartCategoryWrap" style="position:relative; min-height:220px;">
        <canvas id="canvasCategoryVal" style="width:100%; height:220px; display:block;"></canvas>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Asset Status &amp; Utilization</h2>
          <div class="text-muted" style="font-size:0.78rem;">Assigned vs. available/maintenance/retired distribution</div>
        </div>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="asset_status">Export CSV</button>
      </div>
      <div id="svgAssetDonutWrap" style="min-height:220px;"></div>
    </section>
  </div>

  <!-- Detailed Tabbed Report Tables + CSV Downloads -->
  <section class="card">
    <div class="card-header" style="margin-bottom:0.5rem;">
      <div class="tabs-bar" role="tablist" style="margin-bottom:0; border-bottom:none; flex-wrap:wrap;">
        <button type="button" class="tab-btn is-active" role="tab" data-tab="best">Best-Selling</button>
        <button type="button" class="tab-btn" role="tab" data-tab="slow">Slow-Moving &amp; Dead Stock</button>
        <button type="button" class="tab-btn" role="tab" data-tab="suppliers">Suppliers &amp; Purchases</button>
        <button type="button" class="tab-btn" role="tab" data-tab="maintenance">Maintenance Expenses</button>
      </div>
      <div id="reportExportBtns" style="display:flex; gap:0.4rem; flex-wrap:wrap;">
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="best_selling">Best-Selling CSV</button>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="slow_moving">Slow-Moving CSV</button>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="dead_stock">Dead-Stock CSV</button>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="supplier_purchases">Suppliers CSV</button>
        <button type="button" class="btn btn-secondary btn-sm js-export-csv" data-report="maintenance_expenses">Maintenance CSV</button>
      </div>
    </div>

    <div id="tabPanelBest" class="tab-panel" style="margin-top:0.85rem;">
      <div id="bestSellingTable"></div>
    </div>

    <div id="tabPanelSlowDead" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div id="slowDeadTable"></div>
    </div>

    <div id="tabPanelSuppliers" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div id="supplierReportTable"></div>
    </div>

    <div id="tabPanelMaintExp" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div id="maintReportTable"></div>
    </div>
  </section>
</div>
<?php
require dirname(__DIR__) . '/includes/layout_footer.php';
