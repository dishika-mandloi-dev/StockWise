/**
 * assets/js/purchases.js
 * Vanilla JS controller for Admin Suppliers Directory and Multi-Product Purchase Orders.
 */

(function () {
  'use strict';

  const supRoot = document.getElementById('suppliersRoot');
  const purRoot = document.getElementById('purchasesRoot');
  if (!supRoot && !purRoot) return;

  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;

  const suppliersApi = (supRoot || purRoot).dataset.suppliersApi;
  const purchasesApi = (supRoot || purRoot).dataset.purchasesApi;
  const productsApi = purRoot ? purRoot.dataset.productsApi : '';

  let currencySymbol = '₹';
  let currentPurPage = 1;
  let searchTimer = null;
  let activeSuppliers = [];
  let activeProducts = [];

  function money(v) {
    return currencySymbol + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // =========================================================================
  // SUPPLIERS DIRECTORY LOGIC
  // =========================================================================

  async function loadSuppliersTable() {
    const container = document.getElementById('suppliersTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading suppliers...' });

    const search = document.getElementById('supSearch')?.value.trim() || '';
    const status = document.getElementById('supStatusFilter')?.value || 'active';
    const qs = new URLSearchParams({ search, status });

    const res = await API.get(suppliersApi + '?' + qs.toString());
    if (!res.success) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load suppliers.' });
      return;
    }

    const rows = res.data || [];
    if (rows.length === 0) {
      UI.renderState(container, {
        type: 'empty',
        title: 'No suppliers found',
        message: 'Click "+ Add Supplier" to register your first vendor.',
      });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Supplier</th><th>Contact</th><th>Lead Time</th><th>Orders</th><th>Purchased / Due</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((s) => {
          const isActive = s.status === 'active';
          const badgeCls = isActive ? 'badge-success' : 'badge-neutral';
          return (
            '<tr>' +
            '<td><strong>' + UI.escapeHtml(s.name) + '</strong><div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(s.address || '—') + '</div></td>' +
            '<td><div>' + UI.escapeHtml(s.contact_person || '—') + '</div><div class="text-muted" style="font-size:0.76rem;">' + UI.escapeHtml(s.phone || s.email || '—') + '</div></td>' +
            '<td>' + Number(s.lead_time_days) + ' days</td>' +
            '<td>' + Number(s.purchase_count) + '</td>' +
            '<td>' + money(s.total_purchased) + '<div class="text-muted" style="font-size:0.75rem;">Due: <strong>' + money(s.pending_dues) + '</strong></div></td>' +
            '<td><span class="badge ' + badgeCls + '">' + UI.escapeHtml(s.status) + '</span></td>' +
            '<td style="display:flex; gap:0.35rem; flex-wrap:wrap;">' +
            '<button type="button" class="btn btn-secondary btn-sm js-sup-history" data-id="' + Number(s.id) + '">History</button>' +
            '<button type="button" class="btn btn-secondary btn-sm js-sup-edit" data-sup=\'' + UI.escapeHtml(JSON.stringify(s)) + '\'>Edit</button>' +
            '<button type="button" class="btn btn-secondary btn-sm js-sup-toggle" data-id="' + Number(s.id) + '" data-status="' + (isActive ? 'inactive' : 'active') + '">' + (isActive ? 'Deactivate' : 'Activate') + '</button>' +
            '</td></tr>'
          );
        })
        .join('') +
      '</tbody></table></div>';
  }

  function openSupplierModal(existing) {
    const isEdit = Boolean(existing);
    UI.openModal({
      title: isEdit ? 'Edit Supplier' : 'Add New Supplier',
      bodyHtml:
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="sName">Supplier Name *</label><input type="text" id="sName" required maxlength="150" value="' + UI.escapeHtml(existing?.name || '') + '"></div>' +
        '<div class="form-field"><label for="sContact">Contact Person</label><input type="text" id="sContact" maxlength="120" value="' + UI.escapeHtml(existing?.contact_person || '') + '"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="sPhone">Phone</label><input type="text" id="sPhone" maxlength="30" value="' + UI.escapeHtml(existing?.phone || '') + '"></div>' +
        '<div class="form-field"><label for="sEmail">Email</label><input type="email" id="sEmail" maxlength="150" value="' + UI.escapeHtml(existing?.email || '') + '"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="sLead">Default Lead Time (Days)</label><input type="number" id="sLead" min="0" value="' + Number(existing?.lead_time_days ?? 7) + '"></div>' +
        '<div class="form-field"><label for="sTax">Tax / GST ID</label><input type="text" id="sTax" maxlength="60" value="' + UI.escapeHtml(existing?.tax_id || '') + '"></div>' +
        '</div>' +
        '<div class="form-field"><label for="sAddr">Address</label><input type="text" id="sAddr" maxlength="500" value="' + UI.escapeHtml(existing?.address || '') + '"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: isEdit ? 'Save Supplier' : 'Add Supplier',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const payload = {
              action: isEdit ? 'update' : 'create',
              name: document.getElementById('sName').value.trim(),
              contact_person: document.getElementById('sContact').value.trim(),
              phone: document.getElementById('sPhone').value.trim(),
              email: document.getElementById('sEmail').value.trim(),
              lead_time_days: Number(document.getElementById('sLead').value || 7),
              tax_id: document.getElementById('sTax').value.trim(),
              address: document.getElementById('sAddr').value.trim(),
            };
            if (isEdit) payload.supplier_id = Number(existing.id);

            const res = await API.post(suppliersApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadSuppliersTable();
            }
          },
        },
      ],
    });
  }

  async function openSupplierHistoryModal(supplierId) {
    const res = await API.get(suppliersApi + '?resource=detail&id=' + Number(supplierId));
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load supplier history.', 'error');
      return;
    }
    const sup = res.data.supplier;
    const rows = res.data.purchases || [];
    const listHtml =
      rows.length === 0
        ? '<p class="text-muted">No purchase orders recorded for this supplier yet.</p>'
        : '<div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice Ref</th><th>Date</th><th>Total</th><th>Balance Due</th><th>Status</th></tr></thead><tbody>' +
          rows
            .map(
              (p) =>
                '<tr><td><code>' + UI.escapeHtml(p.invoice_reference) + '</code></td>' +
                '<td>' + UI.escapeHtml(p.purchase_date) + '</td>' +
                '<td>' + money(p.total_amount) + '</td>' +
                '<td>' + money(p.balance_due) + '</td>' +
                '<td><span class="badge badge-info">' + UI.escapeHtml(p.status) + '</span></td></tr>'
            )
            .join('') +
          '</tbody></table></div>';

    UI.openModal({
      title: sup.name + ' — Purchase History',
      wide: true,
      bodyHtml:
        '<p class="text-muted" style="font-size:0.85rem; margin-bottom:0.85rem;">Contact: ' +
        UI.escapeHtml(sup.contact_person || '—') + ' · ' + UI.escapeHtml(sup.phone || '—') + ' · Lead Time: ' + Number(sup.lead_time_days) + ' days</p>' +
        listHtml,
      actions: [{ label: 'Close', className: 'btn btn-secondary', onClick: (c) => c() }],
    });
  }

  if (supRoot) {
    document.getElementById('btnNewSupplier')?.addEventListener('click', () => openSupplierModal(null));
    document.getElementById('supSearch')?.addEventListener('input', () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(loadSuppliersTable, 250);
    });
    document.getElementById('supStatusFilter')?.addEventListener('change', loadSuppliersTable);

    supRoot.addEventListener('click', async (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      if (btn.classList.contains('js-sup-history')) {
        openSupplierHistoryModal(Number(btn.dataset.id));
      } else if (btn.classList.contains('js-sup-edit')) {
        openSupplierModal(JSON.parse(btn.dataset.sup));
      } else if (btn.classList.contains('js-sup-toggle')) {
        const res = await API.post(suppliersApi, {
          action: 'toggle_status',
          supplier_id: Number(btn.dataset.id),
          status: btn.dataset.status,
        });
        UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
        if (res.success) loadSuppliersTable();
      }
    });

    loadSuppliersTable();
  }

  // =========================================================================
  // PURCHASE ORDERS & RECEIVING LOGIC
  // =========================================================================

  async function preloadPurchaseLookups() {
    const [supRes, prodRes] = await Promise.all([
      API.get(suppliersApi + '?status=active'),
      API.get(productsApi + '?resource=products&status=active&per_page=50&page=1'),
    ]);

    if (supRes.success && Array.isArray(supRes.data)) {
      activeSuppliers = supRes.data;
      const sel = document.getElementById('purSupplierFilter');
      if (sel) {
        const prev = sel.value;
        sel.innerHTML =
          '<option value="">All Suppliers</option>' +
          activeSuppliers.map((s) => '<option value="' + Number(s.id) + '">' + UI.escapeHtml(s.name) + '</option>').join('');
        sel.value = prev;
      }
    }

    if (prodRes.success && prodRes.data && Array.isArray(prodRes.data.items)) {
      activeProducts = prodRes.data.items;
    }
  }

  async function loadPurchasesTable() {
    const container = document.getElementById('purchasesTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading purchase orders...' });

    const qs = new URLSearchParams({
      search: document.getElementById('purSearch')?.value.trim() || '',
      supplier_id: document.getElementById('purSupplierFilter')?.value || '',
      status: document.getElementById('purStatusFilter')?.value || '',
      payment_status: document.getElementById('purPayFilter')?.value || '',
      from_date: document.getElementById('purFromDate')?.value || '',
      to_date: document.getElementById('purToDate')?.value || '',
      page: String(currentPurPage),
      per_page: '12',
    });

    const res = await API.get(purchasesApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load purchases.' });
      return;
    }

    const d = res.data;
    currencySymbol = d.currency_symbol || '₹';
    const sum = d.summary || {};

    document.getElementById('purSumSpend').textContent = money(sum.confirmed_spend || 0);
    document.getElementById('purSumDues').textContent = money(sum.pending_dues || 0);
    document.getElementById('purSumConfirmed').textContent = String(sum.confirmed_orders || 0);
    document.getElementById('purSumTotal').textContent = String(sum.active_orders || 0);
    document.getElementById('purSumOrdered').textContent = String(sum.awaiting_delivery || 0);

    const rows = d.items || [];
    if (rows.length === 0) {
      UI.renderState(container, {
        type: 'empty',
        title: 'No purchase orders found',
        message: 'Click "+ Record Purchase" to create your first supplier purchase.',
      });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Invoice Ref</th><th>Supplier</th><th>Date</th><th>Items</th><th>Total</th><th>Paid / Due</th><th>Payment</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((p) => {
          const stBadge =
            p.status === 'confirmed' ? 'badge-success' : p.status === 'cancelled' ? 'badge-danger' : p.status === 'ordered' ? 'badge-info' : 'badge-neutral';
          const payBadge =
            p.payment_status === 'paid' ? 'badge-success' : p.payment_status === 'partial' ? 'badge-warn' : 'badge-danger';
          const canConfirm = p.status === 'draft' || p.status === 'ordered';
          const canPay = p.status !== 'cancelled' && Number(p.balance_due) > 0;

          return (
            '<tr>' +
            '<td><code>' + UI.escapeHtml(p.invoice_reference) + '</code></td>' +
            '<td><strong>' + UI.escapeHtml(p.supplier_name) + '</strong></td>' +
            '<td>' + UI.escapeHtml(p.purchase_date) + '</td>' +
            '<td>' + Number(p.item_count) + '</td>' +
            '<td><strong>' + money(p.total_amount) + '</strong></td>' +
            '<td>' + money(p.paid_amount) + '<div class="text-muted" style="font-size:0.75rem;">Due: ' + money(p.balance_due) + '</div></td>' +
            '<td><span class="badge ' + payBadge + '">' + UI.escapeHtml(p.payment_status) + '</span></td>' +
            '<td><span class="badge ' + stBadge + '">' + UI.escapeHtml(p.status) + '</span></td>' +
            '<td style="display:flex; gap:0.35rem; flex-wrap:wrap;">' +
            '<button type="button" class="btn btn-secondary btn-sm js-pur-view" data-id="' + Number(p.id) + '">View</button>' +
            (canConfirm ? '<button type="button" class="btn btn-primary btn-sm js-pur-confirm" data-id="' + Number(p.id) + '" data-ref="' + UI.escapeHtml(p.invoice_reference) + '">Confirm</button>' : '') +
            (canPay ? '<button type="button" class="btn btn-secondary btn-sm js-pur-pay" data-id="' + Number(p.id) + '" data-due="' + Number(p.balance_due) + '" data-ref="' + UI.escapeHtml(p.invoice_reference) + '">Pay</button>' : '') +
            (canConfirm ? '<button type="button" class="btn btn-secondary btn-sm js-pur-cancel" data-id="' + Number(p.id) + '" data-ref="' + UI.escapeHtml(p.invoice_reference) + '">Cancel</button>' : '') +
            '</td></tr>'
          );
        })
        .join('') +
      '</tbody></table></div>' +
      '<div class="pagination-bar">' +
      '<span class="text-muted">Page ' + d.page + ' of ' + d.total_pages + ' (' + d.total + ' orders)</span>' +
      '<div style="display:flex; gap:0.4rem;">' +
      '<button type="button" class="btn btn-secondary btn-sm js-pur-page" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>Previous</button>' +
      '<button type="button" class="btn btn-secondary btn-sm js-pur-page" data-page="' + (d.page + 1) + '"' + (d.page >= d.total_pages ? ' disabled' : '') + '>Next</button>' +
      '</div></div>';
  }

  async function openCreatePurchaseModal() {
    await preloadPurchaseLookups();
    if (activeSuppliers.length === 0) {
      UI.toast('Please add at least one active supplier first.', 'warn');
      return;
    }
    if (activeProducts.length === 0) {
      UI.toast('Please create at least one active product first.', 'warn');
      return;
    }

    const supOpts = activeSuppliers.map((s) => '<option value="' + Number(s.id) + '">' + UI.escapeHtml(s.name) + '</option>').join('');
    const prodOpts = activeProducts
      .map(
        (p) =>
          '<option value="' + Number(p.id) + '" data-cost="' + Number(p.purchase_price || 0) + '">' +
          UI.escapeHtml(p.sku + ' — ' + p.name) + '</option>'
      )
      .join('');

    const today = new Date().toISOString().slice(0, 10);

    UI.openModal({
      title: 'Record Multi-Product Purchase',
      wide: true,
      bodyHtml:
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="npSupplier">Supplier *</label><select id="npSupplier">' + supOpts + '</select></div>' +
        '<div class="form-field"><label for="npRef">Supplier Invoice Reference *</label><input type="text" id="npRef" required maxlength="80" placeholder="e.g. SUP-INV-2026-01"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="npDate">Purchase Date *</label><input type="date" id="npDate" value="' + today + '"></div>' +
        '<div class="form-field"><label for="npStatus">Order Action *</label>' +
        '<select id="npStatus">' +
        '<option value="confirmed">Confirm &amp; Receive Stock Now (Updates Stock + WAC)</option>' +
        '<option value="ordered">Save as Ordered (Awaiting Delivery)</option>' +
        '<option value="draft">Save as Draft</option>' +
        '</select></div>' +
        '</div>' +
        '<div style="display:flex; justify-content:space-between; align-items:center; margin:0.5rem 0;">' +
        '<strong style="font-size:0.9rem;">Purchase Line Items</strong>' +
        '<button type="button" id="btnAddPurLine" class="btn btn-secondary btn-sm">+ Add Product Row</button>' +
        '</div>' +
        '<div class="table-wrap"><table class="data-table"><thead><tr>' +
        '<th>Product</th><th>Qty</th><th>Unit Cost</th><th>Batch #</th><th>Expiry</th><th>Line Total</th><th></th>' +
        '</tr></thead><tbody id="npItemsBody"></tbody></table></div>' +
        '<div class="form-grid-2" style="margin-top:1rem;">' +
        '<div class="form-field"><label for="npTax">Tax Amount</label><input type="number" id="npTax" min="0" step="0.01" value="0"></div>' +
        '<div class="form-field"><label for="npPaid">Amount Paid Now</label><input type="number" id="npPaid" min="0" step="0.01" value="0"></div>' +
        '</div>' +
        '<div style="display:flex; justify-content:space-between; align-items:center; background:var(--color-bg); padding:0.75rem 1rem; border-radius:var(--radius-sm); border:1px solid var(--color-border);">' +
        '<span>Subtotal: <strong id="npSubtotalView">' + money(0) + '</strong></span>' +
        '<span>Grand Total: <strong id="npTotalView" style="font-size:1.05rem;">' + money(0) + '</strong></span>' +
        '</div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Save Purchase',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const rows = Array.from(document.querySelectorAll('#npItemsBody tr'));
            const items = rows.map((tr) => ({
              product_id: Number(tr.querySelector('.js-line-prod').value),
              quantity: tr.querySelector('.js-line-qty').value,
              unit_cost: tr.querySelector('.js-line-cost').value,
              batch_number: tr.querySelector('.js-line-batch').value.trim(),
              expiry_date: tr.querySelector('.js-line-exp').value,
            }));

            const payload = {
              action: 'create',
              supplier_id: Number(document.getElementById('npSupplier').value),
              invoice_reference: document.getElementById('npRef').value.trim(),
              purchase_date: document.getElementById('npDate').value,
              status: document.getElementById('npStatus').value,
              tax_amount: document.getElementById('npTax').value,
              paid_amount: document.getElementById('npPaid').value,
              items,
            };

            const res = await API.post(purchasesApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadPurchasesTable();
            }
          },
        },
      ],
    });

    const tbody = document.getElementById('npItemsBody');

    function recalcTotals() {
      let sub = 0;
      tbody.querySelectorAll('tr').forEach((tr) => {
        const q = Number(tr.querySelector('.js-line-qty').value || 0);
        const c = Number(tr.querySelector('.js-line-cost').value || 0);
        const line = q * c;
        sub += line;
        tr.querySelector('.js-line-total').textContent = money(line);
      });
      const tax = Number(document.getElementById('npTax').value || 0);
      document.getElementById('npSubtotalView').textContent = money(sub);
      document.getElementById('npTotalView').textContent = money(sub + tax);
    }

    function addLineRow() {
      const tr = document.createElement('tr');
      tr.innerHTML =
        '<td><select class="js-line-prod" style="min-width:170px;">' + prodOpts + '</select></td>' +
        '<td><input type="number" class="js-line-qty" min="0.01" step="0.01" value="1" style="width:76px;"></td>' +
        '<td><input type="number" class="js-line-cost" min="0" step="0.01" value="0" style="width:90px;"></td>' +
        '<td><input type="text" class="js-line-batch" maxlength="80" placeholder="Optional" style="width:96px;"></td>' +
        '<td><input type="date" class="js-line-exp" style="width:130px;"></td>' +
        '<td class="js-line-total">' + money(0) + '</td>' +
        '<td><button type="button" class="btn btn-ghost btn-sm js-remove-line" aria-label="Remove line">&times;</button></td>';

      const sel = tr.querySelector('.js-line-prod');
      const costInput = tr.querySelector('.js-line-cost');
      costInput.value = Number(sel.selectedOptions[0]?.dataset.cost || 0);
      sel.addEventListener('change', () => {
        costInput.value = Number(sel.selectedOptions[0]?.dataset.cost || 0);
        recalcTotals();
      });

      tr.querySelector('.js-line-qty').addEventListener('input', recalcTotals);
      costInput.addEventListener('input', recalcTotals);
      tr.querySelector('.js-remove-line').addEventListener('click', () => {
        if (tbody.querySelectorAll('tr').length > 1) {
          tr.remove();
          recalcTotals();
        }
      });

      tbody.appendChild(tr);
      recalcTotals();
    }

    document.getElementById('btnAddPurLine').addEventListener('click', addLineRow);
    document.getElementById('npTax').addEventListener('input', recalcTotals);
    addLineRow();
  }

  async function openPurchaseDetailModal(purchaseId) {
    const res = await API.get(purchasesApi + '?resource=detail&id=' + Number(purchaseId));
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load purchase details.', 'error');
      return;
    }
    const p = res.data.purchase;
    const items = res.data.items || [];
    UI.openModal({
      title: 'Purchase ' + p.invoice_reference,
      wide: true,
      bodyHtml:
        '<div style="display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0.45rem; font-size:0.86rem; margin-bottom:1rem;">' +
        '<div><strong>Supplier:</strong> ' + UI.escapeHtml(p.supplier_name) + '</div>' +
        '<div><strong>Date:</strong> ' + UI.escapeHtml(p.purchase_date) + '</div>' +
        '<div><strong>Order Status:</strong> ' + UI.escapeHtml(p.status) + '</div>' +
        '<div><strong>Payment:</strong> ' + UI.escapeHtml(p.payment_status) + ' (Paid ' + money(p.paid_amount) + ' / Due ' + money(p.balance_due) + ')</div>' +
        '</div>' +
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>Product</th><th>Batch / Expiry</th><th>Qty</th><th>Unit Cost</th><th>Line Total</th></tr></thead><tbody>' +
        items
          .map(
            (i) =>
              '<tr><td><strong>' + UI.escapeHtml(i.product_name) + '</strong> (' + UI.escapeHtml(i.sku) + ')</td>' +
              '<td>' + UI.escapeHtml(i.batch_number || '—') + (i.expiry_date ? ' / ' + UI.escapeHtml(i.expiry_date) : '') + '</td>' +
              '<td>' + Number(i.quantity) + ' ' + UI.escapeHtml(i.unit_of_measure) + '</td>' +
              '<td>' + money(i.unit_cost) + '</td>' +
              '<td><strong>' + money(i.line_total) + '</strong></td></tr>'
          )
          .join('') +
        '</tbody></table></div>',
      actions: [{ label: 'Close', className: 'btn btn-secondary', onClick: (c) => c() }],
    });
  }

  if (purRoot) {
    document.getElementById('btnNewPurchase')?.addEventListener('click', openCreatePurchaseModal);
    document.getElementById('purSearch')?.addEventListener('input', () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        currentPurPage = 1;
        loadPurchasesTable();
      }, 250);
    });
    ['purSupplierFilter', 'purStatusFilter', 'purPayFilter', 'purFromDate', 'purToDate'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', () => {
        currentPurPage = 1;
        loadPurchasesTable();
      });
    });

    purRoot.addEventListener('click', async (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      const pid = Number(btn.dataset.id || 0);

      if (btn.classList.contains('js-pur-page')) {
        currentPurPage = Math.max(1, Number(btn.dataset.page || 1));
        loadPurchasesTable();
      } else if (btn.classList.contains('js-pur-view')) {
        openPurchaseDetailModal(pid);
      } else if (btn.classList.contains('js-pur-confirm')) {
        const ok = await UI.confirmDialog({
          title: 'Confirm Purchase Receipt',
          message: 'Confirm "' + btn.dataset.ref + '"? This will atomically increase inventory stock and recalculate Weighted Average Cost.',
          confirmText: 'Confirm & Receive Stock',
        });
        if (!ok) return;
        const res = await API.post(purchasesApi, { action: 'confirm', purchase_id: pid });
        UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
        if (res.success) loadPurchasesTable();
      } else if (btn.classList.contains('js-pur-cancel')) {
        const ok = await UI.confirmDialog({
          title: 'Cancel Purchase Order',
          message: 'Cancel "' + btn.dataset.ref + '"? Stock will not be changed.',
          confirmText: 'Cancel Order',
          danger: true,
        });
        if (!ok) return;
        const res = await API.post(purchasesApi, { action: 'cancel', purchase_id: pid });
        UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
        if (res.success) loadPurchasesTable();
      } else if (btn.classList.contains('js-pur-pay')) {
        const due = Number(btn.dataset.due || 0);
        UI.openModal({
          title: 'Record Payment — ' + btn.dataset.ref,
          bodyHtml:
            '<p class="text-muted" style="font-size:0.86rem;">Remaining balance due: <strong>' + money(due) + '</strong></p>' +
            '<div class="form-field"><label for="payAmt">Payment Amount *</label>' +
            '<input type="number" id="payAmt" min="0.01" max="' + due + '" step="0.01" value="' + due + '"></div>',
          actions: [
            { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
            {
              label: 'Save Payment',
              className: 'btn btn-primary',
              onClick: async (close) => {
                const amt = Number(document.getElementById('payAmt').value || 0);
                const res = await API.post(purchasesApi, { action: 'record_payment', purchase_id: pid, amount: amt });
                UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
                if (res.success) {
                  close();
                  loadPurchasesTable();
                }
              },
            },
          ],
        });
      }
    });

    (async function initPurchases() {
      await preloadPurchaseLookups();
      loadPurchasesTable();
    })();
  }
})();
