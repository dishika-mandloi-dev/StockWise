/**
 * assets/js/inventory.js
 * Shared Vanilla JS controller for Products, Categories, Batches, Stock Movements & History.
 */

(function () {
  'use strict';

  const root = document.getElementById('inventoryRoot');
  if (!root) return;

  const isAdmin = root.dataset.role === 'admin';
  const productsApi = root.dataset.productsApi;
  const inventoryApi = root.dataset.inventoryApi;
  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;

  let categoriesCache = [];
  let activeProductsCache = [];
  let currencySymbol = '₹';
  let currentProdPage = 1;
  let currentHistPage = 1;
  let searchTimer = null;

  function money(val) {
    return currencySymbol + Number(val || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function qtyText(val) {
    return Number(val || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
  }

  // 1. Tabs Management
  const tabBtns = root.querySelectorAll('.tab-btn[data-tab]');
  const tabPanels = {
    products: document.getElementById('tabPanelProducts'),
    batches: document.getElementById('tabPanelBatches'),
    history: document.getElementById('tabPanelHistory'),
    categories: document.getElementById('tabPanelCategories'),
  };

  function switchTab(tabName) {
    tabBtns.forEach((btn) => {
      const active = btn.dataset.tab === tabName;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    Object.keys(tabPanels).forEach((key) => {
      if (tabPanels[key]) {
        tabPanels[key].style.display = key === tabName ? '' : 'none';
      }
    });

    if (tabName === 'batches') loadBatches();
    if (tabName === 'history') loadHistory();
    if (tabName === 'categories' && isAdmin) loadCategories();
  }

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => switchTab(btn.dataset.tab));
  });

  // 2. Load Categories for Filters & Modals
  async function fetchCategories() {
    const res = await API.get(productsApi + '?resource=categories');
    if (res.success && Array.isArray(res.data)) {
      categoriesCache = res.data;
      const filterEl = document.getElementById('prodCategoryFilter');
      if (filterEl) {
        const current = filterEl.value;
        filterEl.innerHTML =
          '<option value="">All Categories</option>' +
          categoriesCache
            .map((c) => '<option value="' + Number(c.id) + '">' + UI.escapeHtml(c.name) + '</option>')
            .join('');
        filterEl.value = current;
      }
    }
  }

  async function fetchAllActiveProductsForSelect() {
    const res = await API.get(productsApi + '?resource=products&status=active&per_page=50&page=1');
    if (res.success && res.data && Array.isArray(res.data.items)) {
      activeProductsCache = res.data.items;
      const histProdEl = document.getElementById('histProductFilter');
      if (histProdEl) {
        const prev = histProdEl.value;
        histProdEl.innerHTML =
          '<option value="">All Products</option>' +
          activeProductsCache
            .map((p) => '<option value="' + Number(p.id) + '">' + UI.escapeHtml(p.sku + ' — ' + p.name) + '</option>')
            .join('');
        histProdEl.value = prev;
      }
    }
  }

  // 3. Load Products Catalog + Summary Cards
  async function loadProducts() {
    const container = document.getElementById('productsTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading inventory catalog...' });

    const search = document.getElementById('prodSearch')?.value.trim() || '';
    const catId = document.getElementById('prodCategoryFilter')?.value || '';
    const stockState = document.getElementById('prodStockFilter')?.value || 'all';
    const status = document.getElementById('prodStatusFilter')?.value || 'active';
    const sortVal = (document.getElementById('prodSort')?.value || 'created_at:DESC').split(':');

    const qs = new URLSearchParams({
      resource: 'products',
      search,
      category_id: catId,
      stock_state: stockState,
      status,
      sort_by: sortVal[0] || 'created_at',
      sort_dir: sortVal[1] || 'DESC',
      page: String(currentProdPage),
      per_page: '10',
    });

    const res = await API.get(productsApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load products.' });
      return;
    }

    const d = res.data;
    currencySymbol = d.currency_symbol || '₹';
    const sum = d.summary || {};

    document.getElementById('invSumProducts').textContent = qtyText(sum.active_products || 0);
    document.getElementById('invSumUnits').textContent = qtyText(sum.total_units || 0);
    if (isAdmin && document.getElementById('invSumValue')) {
      document.getElementById('invSumValue').textContent = money(sum.total_inventory_value || 0);
    } else if (document.getElementById('invSumOut')) {
      document.getElementById('invSumOut').textContent = qtyText(sum.out_of_stock_count || 0);
    }
    document.getElementById('invSumLowOut').textContent =
      qtyText(sum.low_stock_count || 0) + ' / ' + qtyText(sum.out_of_stock_count || 0);

    const items = d.items || [];
    if (items.length === 0) {
      UI.renderState(container, {
        type: 'empty',
        title: 'No matching products',
        message: isAdmin
          ? 'Create a category and add your first product using "+ Add Product".'
          : 'No products match the selected search or filter.',
      });
      return;
    }

    const costHeader = isAdmin ? '<th>Purchase / WAC</th>' : '';
    const rowsHtml = items
      .map((p) => {
        const stock = Number(p.current_stock);
        const min = Number(p.min_stock_threshold);
        let stockBadge = '<span class="badge badge-success">In Stock</span>';
        if (stock === 0) stockBadge = '<span class="badge badge-danger">Out of Stock</span>';
        else if (stock <= min) stockBadge = '<span class="badge badge-warn">Low Stock</span>';

        const statusBadge =
          p.status === 'active'
            ? '<span class="badge badge-success">active</span>'
            : '<span class="badge badge-neutral">inactive</span>';

        const costCell = isAdmin
          ? '<td>' + money(p.purchase_price) + ' <span class="text-muted" style="font-size:0.75rem;">(WAC ' + money(p.weighted_avg_cost) + ')</span></td>'
          : '';

        const adminBtns = isAdmin
          ? '<button type="button" class="btn btn-secondary btn-sm js-prod-edit" data-id="' + Number(p.id) + '">Edit</button>' +
            '<button type="button" class="btn btn-secondary btn-sm js-prod-toggle" data-id="' + Number(p.id) + '" data-name="' + UI.escapeHtml(p.name) + '" data-status="' + (p.status === 'active' ? 'inactive' : 'active') + '">' +
            (p.status === 'active' ? 'Deactivate' : 'Activate') + '</button>'
          : '';

        return (
          '<tr>' +
          '<td><code>' + UI.escapeHtml(p.sku) + '</code></td>' +
          '<td><strong>' + UI.escapeHtml(p.name) + '</strong><div class="text-muted" style="font-size:0.76rem;">' + UI.escapeHtml(p.category_name) + '</div></td>' +
          costCell +
          '<td>' + money(p.selling_price) + '</td>' +
          '<td><strong>' + qtyText(p.current_stock) + '</strong> ' + UI.escapeHtml(p.unit_of_measure) + '<div>' + stockBadge + '</div></td>' +
          '<td>' + statusBadge + '</td>' +
          '<td style="display:flex; gap:0.35rem; flex-wrap:wrap;">' +
          '<button type="button" class="btn btn-secondary btn-sm js-prod-view" data-id="' + Number(p.id) + '">View</button>' +
          (p.status === 'active'
            ? '<button type="button" class="btn btn-primary btn-sm js-prod-move" data-id="' + Number(p.id) + '">Stock +/-</button>'
            : '') +
          adminBtns +
          '</td></tr>'
        );
      })
      .join('');

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>SKU</th><th>Product</th>' + costHeader + '<th>Selling Price</th><th>Stock</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' + rowsHtml + '</tbody></table></div>' +
      '<div class="pagination-bar">' +
      '<span class="text-muted">Showing page ' + d.page + ' of ' + d.total_pages + ' (' + d.total + ' total products)</span>' +
      '<div style="display:flex; gap:0.4rem;">' +
      '<button type="button" class="btn btn-secondary btn-sm js-prod-page" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>Previous</button>' +
      '<button type="button" class="btn btn-secondary btn-sm js-prod-page" data-page="' + (d.page + 1) + '"' + (d.page >= d.total_pages ? ' disabled' : '') + '>Next</button>' +
      '</div></div>';
  }

  // 4. Load Batches Tab
  async function loadBatches() {
    const container = document.getElementById('batchesTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading product batches...' });

    const res = await API.get(inventoryApi + '?resource=batches');
    if (!res.success) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load batches.' });
      return;
    }

    const rows = res.data || [];
    if (rows.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No batches recorded', message: 'Batches appear here when batch-tracked stock is received.' });
      return;
    }

    const costHeader = isAdmin ? '<th>Unit Cost</th>' : '';
    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Product</th><th>Batch #</th><th>Expiry Date</th><th>Remaining / Received</th>' + costHeader + '<th>Status</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((b) => {
          let expHtml = UI.escapeHtml(b.expiry_date || 'No expiry');
          if (b.days_to_expiry !== null && Number(b.quantity_remaining) > 0) {
            const days = Number(b.days_to_expiry);
            if (days < 0) expHtml += ' <span class="badge badge-danger">Expired</span>';
            else if (days <= 30) expHtml += ' <span class="badge badge-warn">' + days + 'd left</span>';
          }
          const costCell = isAdmin ? '<td>' + money(b.unit_cost) + '</td>' : '';
          return (
            '<tr><td><strong>' + UI.escapeHtml(b.product_name) + '</strong> <span class="text-muted">(' + UI.escapeHtml(b.sku) + ')</span></td>' +
            '<td><code>' + UI.escapeHtml(b.batch_number) + '</code></td>' +
            '<td>' + expHtml + '</td>' +
            '<td><strong>' + qtyText(b.quantity_remaining) + '</strong> / ' + qtyText(b.quantity_received) + '</td>' +
            costCell +
            '<td><span class="badge badge-info">' + UI.escapeHtml(b.status) + '</span></td></tr>'
          );
        })
        .join('') +
      '</tbody></table></div>';
  }

  // 5. Load Stock History Tab
  async function loadHistory() {
    const container = document.getElementById('historyTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading stock transaction ledger...' });

    const type = document.getElementById('histTypeFilter')?.value || '';
    const pid = document.getElementById('histProductFilter')?.value || '';
    const qs = new URLSearchParams({
      resource: 'transactions',
      transaction_type: type,
      product_id: pid,
      page: String(currentHistPage),
      per_page: '15',
    });

    const res = await API.get(inventoryApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load stock history.' });
      return;
    }

    const d = res.data;
    const rows = d.items || [];
    if (rows.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No stock transactions yet', message: 'Every stock-in, stock-out, damaged, lost, or adjustment operation is recorded here.' });
      return;
    }

    const costHead = isAdmin ? '<th>Cost Snapshot</th>' : '';
    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Date</th><th>Product</th><th>Type</th><th>Change</th><th>Before &rarr; After</th>' + costHead + '<th>Reason / By</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((t) => {
          const chg = Number(t.quantity_change);
          const badgeCls = chg >= 0 ? 'badge-success' : 'badge-danger';
          const sign = chg >= 0 ? '+' : '';
          const costCol = isAdmin ? '<td>' + (t.unit_cost_snapshot !== null ? money(t.unit_cost_snapshot) : '—') + '</td>' : '';
          return (
            '<tr>' +
            '<td style="white-space:nowrap; font-size:0.8rem;">' + UI.escapeHtml(t.created_at) + '</td>' +
            '<td><strong>' + UI.escapeHtml(t.product_name) + '</strong><div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(t.sku) + (t.batch_number ? ' · Batch ' + UI.escapeHtml(t.batch_number) : '') + '</div></td>' +
            '<td><span class="badge ' + badgeCls + '">' + UI.escapeHtml(t.transaction_type) + '</span></td>' +
            '<td><strong>' + sign + qtyText(chg) + '</strong> ' + UI.escapeHtml(t.unit_of_measure) + '</td>' +
            '<td>' + qtyText(t.quantity_before) + ' &rarr; <strong>' + qtyText(t.quantity_after) + '</strong></td>' +
            costCol +
            '<td><div>' + UI.escapeHtml(t.reason || '—') + '</div><div class="text-muted" style="font-size:0.75rem;">By ' + UI.escapeHtml(t.actor_name) + '</div></td>' +
            '</tr>'
          );
        })
        .join('') +
      '</tbody></table></div>' +
      '<div class="pagination-bar">' +
      '<span class="text-muted">Page ' + d.page + ' of ' + d.total_pages + ' (' + d.total + ' movements)</span>' +
      '<div style="display:flex; gap:0.4rem;">' +
      '<button type="button" class="btn btn-secondary btn-sm js-hist-page" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>Previous</button>' +
      '<button type="button" class="btn btn-secondary btn-sm js-hist-page" data-page="' + (d.page + 1) + '"' + (d.page >= d.total_pages ? ' disabled' : '') + '>Next</button>' +
      '</div></div>';
  }

  // 6. Load Categories Tab (Admin Only)
  async function loadCategories() {
    const container = document.getElementById('categoriesTableContainer');
    if (!container || !isAdmin) return;
    UI.renderState(container, { type: 'loading', message: 'Loading categories...' });
    await fetchCategories();

    if (categoriesCache.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No categories yet', message: 'Click "+ Category" to add your first product category.' });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Name</th><th>Description</th><th>Products</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' +
      categoriesCache
        .map(
          (c) =>
            '<tr><td><strong>' + UI.escapeHtml(c.name) + '</strong></td>' +
            '<td>' + UI.escapeHtml(c.description || '—') + '</td>' +
            '<td>' + Number(c.product_count) + '</td>' +
            '<td><span class="badge ' + (c.status === 'active' ? 'badge-success' : 'badge-neutral') + '">' + UI.escapeHtml(c.status) + '</span></td>' +
            '<td style="display:flex; gap:0.35rem;">' +
            '<button type="button" class="btn btn-secondary btn-sm js-cat-edit" data-id="' + Number(c.id) + '" data-name="' + UI.escapeHtml(c.name) + '" data-desc="' + UI.escapeHtml(c.description || '') + '">Edit</button>' +
            '<button type="button" class="btn btn-secondary btn-sm js-cat-toggle" data-id="' + Number(c.id) + '" data-status="' + (c.status === 'active' ? 'inactive' : 'active') + '">' + (c.status === 'active' ? 'Deactivate' : 'Activate') + '</button>' +
            '</td></tr>'
        )
        .join('') +
      '</tbody></table></div>';
  }

  // 7. Modals: Category, Product, Product View, Stock Movement
  function openCategoryModal(existing) {
    if (!isAdmin) return;
    const isEdit = Boolean(existing);
    UI.openModal({
      title: isEdit ? 'Edit Category' : 'Add Product Category',
      bodyHtml:
        '<div class="form-field"><label for="catName">Category Name *</label>' +
        '<input type="text" id="catName" required maxlength="100" value="' + UI.escapeHtml(existing?.name || '') + '"></div>' +
        '<div class="form-field"><label for="catDesc">Description</label>' +
        '<input type="text" id="catDesc" maxlength="255" value="' + UI.escapeHtml(existing?.description || '') + '"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: isEdit ? 'Update Category' : 'Create Category',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const name = document.getElementById('catName').value.trim();
            const description = document.getElementById('catDesc').value.trim();
            if (!name) {
              UI.toast('Category name is required.', 'error');
              return;
            }
            const payload = isEdit
              ? { action: 'update_category', category_id: existing.id, name, description }
              : { action: 'create_category', name, description };
            const res = await API.post(productsApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              await fetchCategories();
              loadCategories();
            }
          },
        },
      ],
    });
  }

  async function openProductModal(existingProduct) {
    if (!isAdmin) return;
    if (categoriesCache.length === 0) await fetchCategories();
    const activeCats = categoriesCache.filter((c) => c.status === 'active' || (existingProduct && Number(c.id) === Number(existingProduct.category_id)));
    if (activeCats.length === 0) {
      UI.toast('Please create at least one category first.', 'warn');
      openCategoryModal(null);
      return;
    }

    const isEdit = Boolean(existingProduct);
    const catOpts = activeCats
      .map(
        (c) =>
          '<option value="' + Number(c.id) + '"' + (existingProduct && Number(existingProduct.category_id) === Number(c.id) ? ' selected' : '') + '>' +
          UI.escapeHtml(c.name) + '</option>'
      )
      .join('');

    const openingSection = isEdit
      ? ''
      : '<div class="form-grid-2">' +
        '<div class="form-field"><label for="pInitStock">Opening Stock Qty</label><input type="number" id="pInitStock" min="0" step="0.01" value="0"></div>' +
        '<div class="form-field"><label for="pInitBatch">Opening Batch # (Optional)</label><input type="text" id="pInitBatch" maxlength="80" placeholder="e.g. BATCH-01"></div>' +
        '</div>' +
        '<div class="form-field"><label for="pInitExp">Opening Batch Expiry (Optional)</label><input type="date" id="pInitExp"></div>';

    UI.openModal({
      title: isEdit ? 'Edit Product' : 'Add New Product',
      bodyHtml:
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="pName">Product Name *</label><input type="text" id="pName" required maxlength="160" value="' + UI.escapeHtml(existingProduct?.name || '') + '"></div>' +
        '<div class="form-field"><label for="pCat">Category *</label><select id="pCat">' + catOpts + '</select></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="pSku">SKU (Unique per Org) *</label>' +
        '<div style="display:flex; gap:0.4rem;"><input type="text" id="pSku" maxlength="64" placeholder="Auto or custom" value="' + UI.escapeHtml(existingProduct?.sku || '') + '">' +
        '<button type="button" id="btnGenSku" class="btn btn-secondary btn-sm">Auto</button></div></div>' +
        '<div class="form-field"><label for="pUom">Unit of Measure</label><input type="text" id="pUom" maxlength="30" value="' + UI.escapeHtml(existingProduct?.unit_of_measure || 'pcs') + '"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="pBuy">Purchase Price</label><input type="number" id="pBuy" min="0" step="0.01" value="' + Number(existingProduct?.purchase_price ?? 0) + '"></div>' +
        '<div class="form-field"><label for="pSell">Selling Price</label><input type="number" id="pSell" min="0" step="0.01" value="' + Number(existingProduct?.selling_price ?? 0) + '"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="pMin">Min Stock Threshold</label><input type="number" id="pMin" min="0" step="0.01" value="' + Number(existingProduct?.min_stock_threshold ?? 10) + '"></div>' +
        '<div class="form-field"><label for="pSafety">Safety Stock</label><input type="number" id="pSafety" min="0" step="0.01" value="' + Number(existingProduct?.safety_stock ?? 5) + '"></div>' +
        '</div>' +
        openingSection +
        '<div class="form-field"><label style="display:inline-flex; align-items:center; gap:0.5rem; cursor:pointer;">' +
        '<input type="checkbox" id="pBatchTrack" style="width:auto;"' + (Number(existingProduct?.track_batches || 0) === 1 ? ' checked' : '') + '> Enable Batch &amp; Expiry Tracking</label></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: isEdit ? 'Save Product' : 'Create Product',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const payload = {
              action: isEdit ? 'update_product' : 'create_product',
              category_id: Number(document.getElementById('pCat').value),
              name: document.getElementById('pName').value.trim(),
              sku: document.getElementById('pSku').value.trim(),
              unit_of_measure: document.getElementById('pUom').value.trim() || 'pcs',
              purchase_price: document.getElementById('pBuy').value,
              selling_price: document.getElementById('pSell').value,
              min_stock_threshold: document.getElementById('pMin').value,
              safety_stock: document.getElementById('pSafety').value,
              track_batches: document.getElementById('pBatchTrack').checked ? 1 : 0,
            };
            if (isEdit) {
              payload.product_id = Number(existingProduct.id);
            } else {
              payload.initial_stock = document.getElementById('pInitStock').value;
              payload.batch_number = document.getElementById('pInitBatch').value.trim();
              payload.expiry_date = document.getElementById('pInitExp').value;
            }
            const res = await API.post(productsApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              await fetchAllActiveProductsForSelect();
              loadProducts();
            }
          },
        },
      ],
    });

    const genBtn = document.getElementById('btnGenSku');
    if (genBtn) {
      genBtn.addEventListener('click', async () => {
        const nameVal = document.getElementById('pName').value.trim();
        const skuRes = await API.get(productsApi + '?resource=generate_sku&name=' + encodeURIComponent(nameVal));
        if (skuRes.success && skuRes.data) {
          document.getElementById('pSku').value = skuRes.data.sku;
        }
      });
    }
  }

  async function openProductDetailModal(productId) {
    const res = await API.get(productsApi + '?resource=detail&id=' + Number(productId));
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load product details.', 'error');
      return;
    }
    const p = res.data.product;
    const batches = res.data.batches || [];
    const txs = res.data.transactions || [];

    const costLine = isAdmin
      ? '<div><strong>Purchase / WAC:</strong> ' + money(p.purchase_price) + ' / ' + money(p.weighted_avg_cost) + '</div>'
      : '';

    const batchHtml =
      batches.length === 0
        ? '<p class="text-muted" style="font-size:0.84rem;">No batches recorded.</p>'
        : '<ul class="feed-list">' +
          batches
            .map(
              (b) =>
                '<li class="feed-item"><span><code>' + UI.escapeHtml(b.batch_number) + '</code> (Exp: ' + UI.escapeHtml(b.expiry_date || 'N/A') + ')</span>' +
                '<strong>' + qtyText(b.quantity_remaining) + ' left</strong></li>'
            )
            .join('') +
          '</ul>';

    const txHtml =
      txs.length === 0
        ? '<p class="text-muted" style="font-size:0.84rem;">No movements yet.</p>'
        : '<ul class="feed-list">' +
          txs
            .slice(0, 6)
            .map(
              (t) =>
                '<li class="feed-item"><span>' + UI.escapeHtml(t.transaction_type) + ' (' + UI.escapeHtml(t.reason || '—') + ')</span>' +
                '<strong>' + (Number(t.quantity_change) >= 0 ? '+' : '') + qtyText(t.quantity_change) + ' &rarr; ' + qtyText(t.quantity_after) + '</strong></li>'
            )
            .join('') +
          '</ul>';

    UI.openModal({
      title: p.name + ' (' + p.sku + ')',
      bodyHtml:
        '<div style="display:grid; gap:0.45rem; font-size:0.88rem; margin-bottom:1rem;">' +
        '<div><strong>Category:</strong> ' + UI.escapeHtml(p.category_name) + '</div>' +
        '<div><strong>Current Stock:</strong> ' + qtyText(p.current_stock) + ' ' + UI.escapeHtml(p.unit_of_measure) + ' (Min threshold: ' + qtyText(p.min_stock_threshold) + ')</div>' +
        '<div><strong>Selling Price:</strong> ' + money(p.selling_price) + '</div>' +
        costLine +
        '</div>' +
        '<h3 style="font-size:0.9rem; margin-bottom:0.35rem;">Batches</h3>' + batchHtml +
        '<h3 style="font-size:0.9rem; margin:0.85rem 0 0.35rem;">Recent Movements</h3>' + txHtml,
      actions: [{ label: 'Close', className: 'btn btn-secondary', onClick: (c) => c() }],
    });
  }

  async function openStockMovementModal(preselectedProductId) {
    if (activeProductsCache.length === 0) await fetchAllActiveProductsForSelect();
    if (activeProductsCache.length === 0) {
      UI.toast('No active products available for stock movement.', 'warn');
      return;
    }

    const prodOpts = activeProductsCache
      .map(
        (p) =>
          '<option value="' + Number(p.id) + '"' + (Number(preselectedProductId) === Number(p.id) ? ' selected' : '') + '>' +
          UI.escapeHtml(p.sku + ' — ' + p.name + ' (Stock: ' + qtyText(p.current_stock) + ')') + '</option>'
      )
      .join('');

    const typeOpts = isAdmin
      ? '<option value="stock_in">Stock In (+)</option>' +
        '<option value="stock_out">Stock Out (-)</option>' +
        '<option value="damaged">Damaged Stock (-)</option>' +
        '<option value="lost">Lost Stock (-)</option>' +
        '<option value="adjustment_in">Adjustment In (+)</option>' +
        '<option value="adjustment_out">Adjustment Out (-)</option>'
      : '<option value="stock_in">Stock In (+)</option>' +
        '<option value="stock_out">Stock Out (-)</option>' +
        '<option value="damaged">Report Damaged (-)</option>' +
        '<option value="lost">Report Lost (-)</option>';

    UI.openModal({
      title: 'Record Stock Movement',
      bodyHtml:
        '<div class="form-field"><label for="mvProduct">Product *</label><select id="mvProduct">' + prodOpts + '</select></div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="mvType">Operation Type *</label><select id="mvType">' + typeOpts + '</select></div>' +
        '<div class="form-field"><label for="mvQty">Quantity *</label><input type="number" id="mvQty" min="0.01" step="0.01" required placeholder="e.g. 5"></div>' +
        '</div>' +
        '<div id="mvIncomingBatchBox" class="form-grid-2">' +
        '<div class="form-field"><label for="mvBatchNum">Batch # (Optional for Stock In)</label><input type="text" id="mvBatchNum" maxlength="80" placeholder="e.g. B-2026"></div>' +
        '<div class="form-field"><label for="mvExpiry">Expiry Date (Optional)</label><input type="date" id="mvExpiry"></div>' +
        '</div>' +
        '<div id="mvOutgoingBatchBox" class="form-field" style="display:none;">' +
        '<label for="mvBatchId">Deduct from Batch (Optional)</label><select id="mvBatchId"><option value="">No specific batch</option></select></div>' +
        '<div class="form-field"><label id="mvReasonLabel" for="mvReason">Reason / Notes</label>' +
        '<input type="text" id="mvReason" maxlength="255" placeholder="Reason for stock movement"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Submit Movement',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const payload = {
              action: 'stock_movement',
              product_id: Number(document.getElementById('mvProduct').value),
              transaction_type: document.getElementById('mvType').value,
              quantity: document.getElementById('mvQty').value,
              batch_number: document.getElementById('mvBatchNum').value.trim(),
              expiry_date: document.getElementById('mvExpiry').value,
              batch_id: document.getElementById('mvBatchId').value || null,
              reason: document.getElementById('mvReason').value.trim(),
            };
            const res = await API.post(inventoryApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              await fetchAllActiveProductsForSelect();
              loadProducts();
              if (tabPanels.history && tabPanels.history.style.display !== 'none') loadHistory();
              if (tabPanels.batches && tabPanels.batches.style.display !== 'none') loadBatches();
            }
          },
        },
      ],
    });

    const mvType = document.getElementById('mvType');
    const mvProd = document.getElementById('mvProduct');
    const inBox = document.getElementById('mvIncomingBatchBox');
    const outBox = document.getElementById('mvOutgoingBatchBox');
    const reasonLbl = document.getElementById('mvReasonLabel');

    async function syncMovementFields() {
      const t = mvType.value;
      const isIn = t === 'stock_in' || t === 'adjustment_in';
      const needsReason = t === 'damaged' || t === 'lost' || t === 'adjustment_in' || t === 'adjustment_out';

      inBox.style.display = isIn ? '' : 'none';
      outBox.style.display = isIn ? 'none' : '';
      reasonLbl.textContent = needsReason ? 'Reason (Mandatory) *' : 'Reason / Notes (Optional)';

      if (!isIn) {
        const bRes = await API.get(inventoryApi + '?resource=batches&product_id=' + Number(mvProd.value));
        const sel = document.getElementById('mvBatchId');
        const activeBatches = (bRes.data || []).filter((b) => Number(b.quantity_remaining) > 0);
        sel.innerHTML =
          '<option value="">No specific batch</option>' +
          activeBatches
            .map(
              (b) =>
                '<option value="' + Number(b.id) + '">' +
                UI.escapeHtml(b.batch_number + ' (' + qtyText(b.quantity_remaining) + ' left)') + '</option>'
            )
            .join('');
      }
    }

    mvType.addEventListener('change', syncMovementFields);
    mvProd.addEventListener('change', syncMovementFields);
    syncMovementFields();
  }

  // 8. Event Listeners
  document.getElementById('prodSearch')?.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      currentProdPage = 1;
      loadProducts();
    }, 250);
  });

  ['prodCategoryFilter', 'prodStockFilter', 'prodStatusFilter', 'prodSort'].forEach((id) => {
    document.getElementById(id)?.addEventListener('change', () => {
      currentProdPage = 1;
      loadProducts();
    });
  });

  document.getElementById('histTypeFilter')?.addEventListener('change', () => {
    currentHistPage = 1;
    loadHistory();
  });
  document.getElementById('histProductFilter')?.addEventListener('change', () => {
    currentHistPage = 1;
    loadHistory();
  });
  document.getElementById('btnRefreshHistory')?.addEventListener('click', loadHistory);
  document.getElementById('btnNewCategory')?.addEventListener('click', () => openCategoryModal(null));
  document.getElementById('btnNewProduct')?.addEventListener('click', () => openProductModal(null));
  document.getElementById('btnRecordMovement')?.addEventListener('click', () => openStockMovementModal(0));

  root.addEventListener('click', async (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;

    if (btn.classList.contains('js-prod-page')) {
      currentProdPage = Math.max(1, Number(btn.dataset.page || 1));
      loadProducts();
    } else if (btn.classList.contains('js-hist-page')) {
      currentHistPage = Math.max(1, Number(btn.dataset.page || 1));
      loadHistory();
    } else if (btn.classList.contains('js-prod-view')) {
      openProductDetailModal(Number(btn.dataset.id));
    } else if (btn.classList.contains('js-prod-move')) {
      openStockMovementModal(Number(btn.dataset.id));
    } else if (btn.classList.contains('js-prod-edit')) {
      const res = await API.get(productsApi + '?resource=detail&id=' + Number(btn.dataset.id));
      if (res.success && res.data) openProductModal(res.data.product);
    } else if (btn.classList.contains('js-prod-toggle')) {
      const nextStatus = btn.dataset.status;
      const ok = await UI.confirmDialog({
        title: (nextStatus === 'inactive' ? 'Deactivate' : 'Activate') + ' Product',
        message: 'Set "' + (btn.dataset.name || 'product') + '" as ' + nextStatus + '? Historical records are preserved.',
        confirmText: nextStatus === 'inactive' ? 'Deactivate' : 'Activate',
        danger: nextStatus === 'inactive',
      });
      if (!ok) return;
      const res = await API.post(productsApi, { action: 'toggle_product', product_id: Number(btn.dataset.id), status: nextStatus });
      UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
      if (res.success) {
        await fetchAllActiveProductsForSelect();
        loadProducts();
      }
    } else if (btn.classList.contains('js-cat-edit')) {
      openCategoryModal({ id: Number(btn.dataset.id), name: btn.dataset.name, description: btn.dataset.desc });
    } else if (btn.classList.contains('js-cat-toggle')) {
      const res = await API.post(productsApi, {
        action: 'toggle_category',
        category_id: Number(btn.dataset.id),
        status: btn.dataset.status,
      });
      UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
      if (res.success) loadCategories();
    }
  });

  // Initial Bootstrap
  (async function init() {
    await Promise.all([fetchCategories(), fetchAllActiveProductsForSelect()]);
    switchTab(root.dataset.defaultTab || 'products');
    loadProducts();
  })();
})();
