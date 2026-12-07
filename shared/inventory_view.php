<?php
/**
 * shared/inventory_view.php
 *
 * Reusable Inventory UI shared by admin/products.php, admin/inventory.php, and staff/inventory.php.
 * Prevents module duplication while enforcing strict Admin vs Staff UI & server RBAC.
 */

declare(strict_types=1);

if (!function_exists('currentUserRole')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isAdmin       = (currentUserRole() === 'admin');
$inventoryMode = $inventoryMode ?? 'products';
$defaultTab    = ($inventoryMode === 'movements') ? 'history' : 'products';
?>
<div id="inventoryRoot"
     data-role="<?= e(currentUserRole()) ?>"
     data-default-tab="<?= e($defaultTab) ?>"
     data-products-api="<?= e(appUrl('/api/products.php')) ?>"
     data-inventory-api="<?= e(appUrl('/api/inventory.php')) ?>">

  <!-- Summary Cards -->
  <section class="kpi-grid" aria-label="Inventory summary statistics">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Active Products</div>
        <div id="invSumProducts" class="kpi-value">—</div>
        <div class="kpi-hint">Organization catalog</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Total Stock Units</div>
        <div id="invSumUnits" class="kpi-value">—</div>
        <div class="kpi-hint">Across active products</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('activity', 20) ?></div>
    </article>

    <?php if ($isAdmin): ?>
      <article class="kpi-card">
        <div>
          <div class="kpi-label">Inventory Valuation</div>
          <div id="invSumValue" class="kpi-value">—</div>
          <div class="kpi-hint">Weighted Average Cost</div>
        </div>
        <div class="kpi-icon"><?= sw_icon('chart', 20) ?></div>
      </article>
    <?php else: ?>
      <article class="kpi-card">
        <div>
          <div class="kpi-label">Out of Stock</div>
          <div id="invSumOut" class="kpi-value">—</div>
          <div class="kpi-hint">Items needing restock</div>
        </div>
        <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
      </article>
    <?php endif; ?>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Low / Out Alerts</div>
        <div id="invSumLowOut" class="kpi-value">—</div>
        <div class="kpi-hint">At or below min threshold</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>
  </section>

  <!-- Main Tabbed Workspace Card -->
  <section class="card">
    <div class="card-header" style="margin-bottom:0.5rem;">
      <div class="tabs-bar" role="tablist" aria-label="Inventory sections" style="margin-bottom:0; border-bottom:none;">
        <button type="button" class="tab-btn" role="tab" data-tab="products">Products</button>
        <button type="button" class="tab-btn" role="tab" data-tab="batches">Batches &amp; Expiry</button>
        <button type="button" class="tab-btn" role="tab" data-tab="history">Stock History</button>
        <?php if ($isAdmin): ?>
          <button type="button" class="tab-btn" role="tab" data-tab="categories">Categories</button>
        <?php endif; ?>
      </div>

      <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <button type="button" id="btnRecordMovement" class="btn btn-secondary btn-sm">Record Stock Movement</button>
        <?php if ($isAdmin): ?>
          <button type="button" id="btnNewCategory" class="btn btn-secondary btn-sm">+ Category</button>
          <button type="button" id="btnNewProduct" class="btn btn-primary btn-sm">+ Add Product</button>
        <?php endif; ?>
      </div>
    </div>

    <!-- Tab 1: Products Catalog -->
    <div id="tabPanelProducts" class="tab-panel" style="margin-top:0.85rem;">
      <div class="filter-toolbar">
        <div class="form-field">
          <label for="prodSearch">Search SKU or Product Name</label>
          <input type="search" id="prodSearch" placeholder="Type SKU or product name...">
        </div>
        <div class="form-field">
          <label for="prodCategoryFilter">Category</label>
          <select id="prodCategoryFilter">
            <option value="">All Categories</option>
          </select>
        </div>
        <div class="form-field">
          <label for="prodStockFilter">Stock State</label>
          <select id="prodStockFilter">
            <option value="all">All Levels</option>
            <option value="normal">In Stock (Normal)</option>
            <option value="low">Low Stock</option>
            <option value="out">Out of Stock</option>
          </select>
        </div>
        <div class="form-field">
          <label for="prodStatusFilter">Status</label>
          <select id="prodStatusFilter">
            <option value="active">Active Only</option>
            <option value="inactive">Inactive Only</option>
            <option value="all">All Statuses</option>
          </select>
        </div>
        <div class="form-field">
          <label for="prodSort">Sort By</label>
          <select id="prodSort">
            <option value="created_at:DESC">Newest First</option>
            <option value="name:ASC">Name (A–Z)</option>
            <option value="sku:ASC">SKU (A–Z)</option>
            <option value="current_stock:ASC">Lowest Stock</option>
            <option value="current_stock:DESC">Highest Stock</option>
            <option value="selling_price:DESC">Selling Price (High–Low)</option>
          </select>
        </div>
      </div>

      <div id="productsTableContainer"></div>
    </div>

    <!-- Tab 2: Batches & Expiry -->
    <div id="tabPanelBatches" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div id="batchesTableContainer"></div>
    </div>

    <!-- Tab 3: Stock Transaction History -->
    <div id="tabPanelHistory" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: repeat(3, minmax(160px, 1fr));">
        <div class="form-field">
          <label for="histTypeFilter">Movement Type</label>
          <select id="histTypeFilter">
            <option value="">All Types</option>
            <option value="stock_in">Stock In (+)</option>
            <option value="stock_out">Stock Out (-)</option>
            <option value="damaged">Damaged (-)</option>
            <option value="lost">Lost (-)</option>
            <option value="adjustment_in">Adjustment In (+)</option>
            <option value="adjustment_out">Adjustment Out (-)</option>
            <option value="purchase_in">Purchase In (+)</option>
            <option value="sale_out">Sale Out (-)</option>
            <option value="sale_return">Sale Return (+)</option>
          </select>
        </div>
        <div class="form-field">
          <label for="histProductFilter">Filter by Product</label>
          <select id="histProductFilter">
            <option value="">All Products</option>
          </select>
        </div>
        <div>
          <button type="button" id="btnRefreshHistory" class="btn btn-secondary">Refresh History</button>
        </div>
      </div>
      <div id="historyTableContainer"></div>
    </div>

    <!-- Tab 4: Categories (Admin Only) -->
    <?php if ($isAdmin): ?>
      <div id="tabPanelCategories" class="tab-panel" style="display:none; margin-top:0.85rem;">
        <div id="categoriesTableContainer"></div>
      </div>
    <?php endif; ?>
  </section>
</div>
