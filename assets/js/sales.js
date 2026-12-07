/**
 * assets/js/sales.js
 * Shared Vanilla JS controller for POS Multi-Product Billing, Sales History,
 * Customers, Printable Invoices & Admin Sales Returns.
 */

(function () {
  'use strict';

  const root = document.getElementById('salesRoot');
  if (!root) return;

  const isAdmin = root.dataset.role === 'admin';
  const salesApi = root.dataset.salesApi;
  const productsApi = root.dataset.productsApi;
  const printBaseUrl = root.dataset.printUrl;
  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;

  let currencySymbol = '₹';
  let currentPage = 1;
  let searchTimer = null;
  let customersCache = [];
  let activeProductsCache = [];

  function money(v) {
    return currencySymbol + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function makeSubmitToken() {
    if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
    return 'sale_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
  }

  // 1. Tabs
  const tabBtns = root.querySelectorAll('.tab-btn[data-tab]');
  const panels = {
    sales: document.getElementById('tabPanelSales'),
    customers: document.getElementById('tabPanelCustomers'),
  };

  function switchTab(name) {
    tabBtns.forEach((b) => {
      const act = b.dataset.tab === name;
      b.classList.toggle('is-active', act);
      b.setAttribute('aria-selected', act ? 'true' : 'false');
    });
    Object.keys(panels).forEach((k) => {
      if (panels[k]) panels[k].style.display = k === name ? '' : 'none';
    });
    if (name === 'customers') loadCustomers();
  }

  tabBtns.forEach((b) => b.addEventListener('click', () => switchTab(b.dataset.tab)));

  // 2. Lookups
  async function loadLookups() {
    const [custRes, prodRes] = await Promise.all([
      API.get(salesApi + '?resource=customers'),
      API.get(productsApi + '?resource=products&status=active&per_page=50&page=1'),
    ]);
    if (custRes.success && Array.isArray(custRes.data)) customersCache = custRes.data;
    if (prodRes.success && prodRes.data && Array.isArray(prodRes.data.items)) activeProductsCache = prodRes.data.items;
  }

  // 3. Load Sales History + Summary Cards
  async function loadSales() {
    const container = document.getElementById('salesTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading sales history...' });

    const qs = new URLSearchParams({
      resource: 'sales',
      search: document.getElementById('salSearch')?.value.trim() || '',
      status: document.getElementById('salStatusFilter')?.value || '',
      from_date: document.getElementById('salFromDate')?.value || '',
      to_date: document.getElementById('salToDate')?.value || '',
      page: String(currentPage),
      per_page: '12',
    });

    const res = await API.get(salesApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load sales.' });
      return;
    }

    const d = res.data;
    currencySymbol = d.currency_symbol || '₹';
    const sum = d.summary || {};

    document.getElementById('salSumToday').textContent = money(sum.today_sales || 0);
    document.getElementById('salSumTodayCount').textContent = Number(sum.today_count || 0) + ' invoices today';
    document.getElementById('salSumMonth').textContent = money(sum.monthly_sales || 0);
    document.getElementById('salSumMonthCount').textContent = Number(sum.monthly_count || 0) + ' invoices this month';
    if (isAdmin && document.getElementById('salSumProfit')) {
      document.getElementById('salSumProfit').textContent = money(sum.monthly_gross_profit || 0);
    }

    const rows = d.items || [];
    if (rows.length === 0) {
      UI.renderState(container, {
        type: 'empty',
        title: 'No sales recorded yet',
        message: 'Click "+ New Sale" to create your first customer bill.',
      });
      return;
    }

    const profitHead = isAdmin ? '<th>Gross Profit</th>' : '';
    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Invoice #</th><th>Customer</th><th>Date</th><th>Items</th><th>Total</th>' + profitHead + '<th>Payment</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((s) => {
          const stBadge = s.status === 'completed' ? 'badge-success' : s.status === 'partially_returned' ? 'badge-warn' : 'badge-danger';
          const profitCell = isAdmin ? '<td><strong>' + money(s.gross_profit) + '</strong></td>' : '';
          const returnBtn =
            isAdmin && s.status !== 'returned'
              ? '<button type="button" class="btn btn-secondary btn-sm js-sale-return" data-id="' + Number(s.id) + '">Return</button>'
              : '';
          return (
            '<tr>' +
            '<td><code>' + UI.escapeHtml(s.invoice_number) + '</code></td>' +
            '<td><strong>' + UI.escapeHtml(s.customer_display) + '</strong><div class="text-muted" style="font-size:0.74rem;">By ' + UI.escapeHtml(s.cashier_name) + '</div></td>' +
            '<td style="font-size:0.8rem; white-space:nowrap;">' + UI.escapeHtml(s.sale_date) + '</td>' +
            '<td>' + Number(s.item_count) + '</td>' +
            '<td><strong>' + money(s.total_amount) + '</strong></td>' +
            profitCell +
            '<td>' + UI.escapeHtml(String(s.payment_method).toUpperCase()) + '</td>' +
            '<td><span class="badge ' + stBadge + '">' + UI.escapeHtml(s.status) + '</span></td>' +
            '<td style="display:flex; gap:0.35rem; flex-wrap:wrap;">' +
            '<button type="button" class="btn btn-secondary btn-sm js-sale-view" data-id="' + Number(s.id) + '">View</button>' +
            '<a class="btn btn-secondary btn-sm" href="' + UI.escapeHtml(printBaseUrl + '?id=' + Number(s.id)) + '">Print</a>' +
            returnBtn +
            '</td></tr>'
          );
        })
        .join('') +
      '</tbody></table></div>' +
      '<div class="pagination-bar">' +
      '<span class="text-muted">Page ' + d.page + ' of ' + d.total_pages + ' (' + d.total + ' invoices)</span>' +
      '<div style="display:flex; gap:0.4rem;">' +
      '<button type="button" class="btn btn-secondary btn-sm js-sal-page" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>Previous</button>' +
      '<button type="button" class="btn btn-secondary btn-sm js-sal-page" data-page="' + (d.page + 1) + '"' + (d.page >= d.total_pages ? ' disabled' : '') + '>Next</button>' +
      '</div></div>';
  }

  // 4. Load Customers
  async function loadCustomers() {
    const container = document.getElementById('customersTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading customers...' });

    const q = document.getElementById('custSearch')?.value.trim() || '';
    const res = await API.get(salesApi + '?resource=customers&search=' + encodeURIComponent(q));
    if (!res.success) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load customers.' });
      return;
    }
    const rows = res.data || [];
    if (rows.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No registered customers yet', message: 'Walk-in customers work anytime, or add repeat customers here.' });
      return;
    }

    const spendHead = isAdmin ? '<th>Total Spent</th>' : '';
    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Name</th><th>Phone</th><th>Email</th><th>Invoices</th>' + spendHead + '<th>Actions</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((c) => {
          const spendCell = isAdmin ? '<td>' + money(c.total_spent) + '</td>' : '';
          return (
            '<tr><td><strong>' + UI.escapeHtml(c.name) + '</strong><div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(c.address || '—') + '</div></td>' +
            '<td>' + UI.escapeHtml(c.phone || '—') + '</td>' +
            '<td>' + UI.escapeHtml(c.email || '—') + '</td>' +
            '<td>' + Number(c.invoice_count) + '</td>' +
            spendCell +
            '<td><button type="button" class="btn btn-secondary btn-sm js-cust-edit" data-cust=\'' + UI.escapeHtml(JSON.stringify(c)) + '\'>Edit</button></td></tr>'
          );
        })
        .join('') +
      '</tbody></table></div>';
  }

  // 5. Modals: Add/Edit Customer, New Multi-Product Sale, Sale Detail, Admin Return
  function openCustomerModal(existing) {
    const isEdit = Boolean(existing);
    UI.openModal({
      title: isEdit ? 'Edit Customer' : 'Add Customer',
      bodyHtml:
        '<div class="form-field"><label for="cName">Customer Name *</label><input type="text" id="cName" required maxlength="150" value="' + UI.escapeHtml(existing?.name || '') + '"></div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="cPhone">Phone</label><input type="text" id="cPhone" maxlength="30" value="' + UI.escapeHtml(existing?.phone || '') + '"></div>' +
        '<div class="form-field"><label for="cEmail">Email</label><input type="email" id="cEmail" maxlength="150" value="' + UI.escapeHtml(existing?.email || '') + '"></div>' +
        '</div>' +
        '<div class="form-field"><label for="cAddr">Address</label><input type="text" id="cAddr" maxlength="500" value="' + UI.escapeHtml(existing?.address || '') + '"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: isEdit ? 'Save Customer' : 'Create Customer',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const payload = {
              action: isEdit ? 'update_customer' : 'create_customer',
              name: document.getElementById('cName').value.trim(),
              phone: document.getElementById('cPhone').value.trim(),
              email: document.getElementById('cEmail').value.trim(),
              address: document.getElementById('cAddr').value.trim(),
            };
            if (isEdit) payload.customer_id = Number(existing.id);

            const res = await API.post(salesApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              await loadLookups();
              if (panels.customers && panels.customers.style.display !== 'none') loadCustomers();
            }
          },
        },
      ],
    });
  }

  async function openNewSaleModal() {
    await loadLookups();
    const availableProds = activeProductsCache.filter((p) => Number(p.current_stock) > 0);
    if (availableProds.length === 0) {
      UI.toast('No products with stock > 0 available to sell.', 'warn');
      return;
    }

    const submitToken = makeSubmitToken();
    const custOpts =
      '<option value="">Walk-in Customer</option>' +
      customersCache.map((c) => '<option value="' + Number(c.id) + '">' + UI.escapeHtml(c.name + (c.phone ? ' (' + c.phone + ')' : '')) + '</option>').join('');

    const prodOpts = availableProds
      .map(
        (p) =>
          '<option value="' + Number(p.id) + '" data-price="' + Number(p.selling_price) + '" data-stock="' + Number(p.current_stock) + '">' +
          UI.escapeHtml(p.sku + ' — ' + p.name + ' (Avail: ' + Number(p.current_stock) + ')') + '</option>'
      )
      .join('');

    let submitting = false;

    UI.openModal({
      title: 'Create New Sale & Invoice',
      wide: true,
      bodyHtml:
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="nsCustomer">Customer</label><select id="nsCustomer">' + custOpts + '</select></div>' +
        '<div class="form-field" id="nsWalkinBox"><label for="nsWalkinName">Walk-in Name (Optional)</label><input type="text" id="nsWalkinName" maxlength="120" placeholder="Walk-in Customer"></div>' +
        '</div>' +
        '<div style="display:flex; justify-content:space-between; align-items:center; margin:0.4rem 0 0.6rem;">' +
        '<strong style="font-size:0.9rem;">Bill Items</strong>' +
        '<button type="button" id="btnAddSaleLine" class="btn btn-secondary btn-sm">+ Add Item</button>' +
        '</div>' +
        '<div class="table-wrap"><table class="data-table"><thead><tr>' +
        '<th>Product</th><th>Unit Price</th><th>Qty</th><th>Line Disc.</th><th>Line Total</th><th></th>' +
        '</tr></thead><tbody id="nsItemsBody"></tbody></table></div>' +
        '<div class="form-grid-2" style="margin-top:1rem;">' +
        '<div class="form-field"><label for="nsPayment">Payment Method</label>' +
        '<select id="nsPayment"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="bank_transfer">Bank Transfer</option><option value="credit">Credit</option></select></div>' +
        '<div class="form-field"><label for="nsInvDisc">Invoice Discount</label><input type="number" id="nsInvDisc" min="0" step="0.01" value="0"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="nsTax">Tax Amount</label><input type="number" id="nsTax" min="0" step="0.01" value="0"></div>' +
        '<div class="form-field"><label for="nsNotes">Notes</label><input type="text" id="nsNotes" maxlength="300" placeholder="Optional bill notes"></div>' +
        '</div>' +
        '<div style="display:flex; justify-content:space-between; align-items:center; background:var(--color-bg); padding:0.75rem 1rem; border-radius:var(--radius-sm); border:1px solid var(--color-border);">' +
        '<span>Subtotal: <strong id="nsSubView">' + money(0) + '</strong></span>' +
        '<span>Grand Total: <strong id="nsTotalView" style="font-size:1.1rem; color:var(--color-primary);">' + money(0) + '</strong></span>' +
        '</div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Complete Sale & Generate Invoice',
          className: 'btn btn-primary',
          onClick: async (close) => {
            if (submitting) return;
            submitting = true;

            const rows = Array.from(document.querySelectorAll('#nsItemsBody tr'));
            const items = rows.map((tr) => ({
              product_id: Number(tr.querySelector('.js-sl-prod').value),
              quantity: tr.querySelector('.js-sl-qty').value,
              discount_amount: tr.querySelector('.js-sl-disc').value,
            }));

            const payload = {
              action: 'create_sale',
              submit_token: submitToken,
              customer_id: document.getElementById('nsCustomer').value || null,
              walkin_customer_name: document.getElementById('nsWalkinName').value.trim(),
              payment_method: document.getElementById('nsPayment').value,
              discount_amount: document.getElementById('nsInvDisc').value,
              tax_amount: document.getElementById('nsTax').value,
              notes: document.getElementById('nsNotes').value.trim(),
              items,
            };

            const res = await API.post(salesApi, payload);
            submitting = false;
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              await loadLookups();
              loadSales();
            }
          },
        },
      ],
    });

    const custSel = document.getElementById('nsCustomer');
    const walkinBox = document.getElementById('nsWalkinBox');
    custSel.addEventListener('change', () => {
      walkinBox.style.display = custSel.value === '' ? '' : 'none';
    });

    const tbody = document.getElementById('nsItemsBody');

    function recalc() {
      let sub = 0;
      tbody.querySelectorAll('tr').forEach((tr) => {
        const opt = tr.querySelector('.js-sl-prod').selectedOptions[0];
        const price = Number(opt?.dataset.price || 0);
        const qty = Number(tr.querySelector('.js-sl-qty').value || 0);
        const disc = Number(tr.querySelector('.js-sl-disc').value || 0);
        const line = Math.max(0, price * qty - disc);
        sub += line;
        tr.querySelector('.js-sl-price').textContent = money(price);
        tr.querySelector('.js-sl-total').textContent = money(line);
      });
      const invDisc = Number(document.getElementById('nsInvDisc').value || 0);
      const tax = Number(document.getElementById('nsTax').value || 0);
      document.getElementById('nsSubView').textContent = money(sub);
      document.getElementById('nsTotalView').textContent = money(Math.max(0, sub - invDisc + tax));
    }

    function addRow() {
      const tr = document.createElement('tr');
      tr.innerHTML =
        '<td><select class="js-sl-prod" style="min-width:190px;">' + prodOpts + '</select></td>' +
        '<td class="js-sl-price">' + money(0) + '</td>' +
        '<td><input type="number" class="js-sl-qty" min="0.01" step="0.01" value="1" style="width:76px;"></td>' +
        '<td><input type="number" class="js-sl-disc" min="0" step="0.01" value="0" style="width:76px;"></td>' +
        '<td class="js-sl-total"><strong>' + money(0) + '</strong></td>' +
        '<td><button type="button" class="btn btn-ghost btn-sm js-sl-rm">&times;</button></td>';

      tr.querySelector('.js-sl-prod').addEventListener('change', recalc);
      tr.querySelector('.js-sl-qty').addEventListener('input', recalc);
      tr.querySelector('.js-sl-disc').addEventListener('input', recalc);
      tr.querySelector('.js-sl-rm').addEventListener('click', () => {
        if (tbody.querySelectorAll('tr').length > 1) {
          tr.remove();
          recalc();
        }
      });

      tbody.appendChild(tr);
      recalc();
    }

    document.getElementById('btnAddSaleLine').addEventListener('click', addRow);
    document.getElementById('nsInvDisc').addEventListener('input', recalc);
    document.getElementById('nsTax').addEventListener('input', recalc);
    addRow();
  }

  async function openSaleDetailModal(saleId) {
    const res = await API.get(salesApi + '?resource=detail&id=' + Number(saleId));
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load invoice details.', 'error');
      return;
    }
    const s = res.data.sale;
    const items = res.data.items || [];
    const returns = res.data.returns || [];

    const profitLine = isAdmin
      ? '<div><strong>Total Cost / Gross Profit:</strong> ' + money(s.total_cost) + ' / <strong style="color:var(--color-success);">' + money(s.gross_profit) + '</strong></div>'
      : '';
    const costHead = isAdmin ? '<th>Cost Snap.</th><th>Profit</th>' : '';

    const retHtml =
      returns.length === 0
        ? ''
        : '<h3 style="font-size:0.9rem; margin:0.9rem 0 0.35rem;">Processed Returns</h3><ul class="feed-list">' +
          returns
            .map(
              (r) =>
                '<li class="feed-item"><span><code>' + UI.escapeHtml(r.return_number) + '</code> — ' + UI.escapeHtml(r.reason) + '</span>' +
                '<strong>Refund: ' + money(r.total_refund) + '</strong></li>'
            )
            .join('') +
          '</ul>';

    UI.openModal({
      title: 'Invoice ' + s.invoice_number,
      wide: true,
      bodyHtml:
        '<div style="display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0.45rem; font-size:0.86rem; margin-bottom:0.9rem;">' +
        '<div><strong>Customer:</strong> ' + UI.escapeHtml(s.customer_display) + '</div>' +
        '<div><strong>Date:</strong> ' + UI.escapeHtml(s.sale_date) + '</div>' +
        '<div><strong>Cashier:</strong> ' + UI.escapeHtml(s.cashier_name) + '</div>' +
        '<div><strong>Grand Total:</strong> <strong>' + money(s.total_amount) + '</strong> (' + UI.escapeHtml(s.payment_method) + ')</div>' +
        profitLine +
        '</div>' +
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>Product</th><th>Qty (Ret.)</th><th>Price</th>' + costHead + '<th>Line Total</th></tr></thead><tbody>' +
        items
          .map((i) => {
            const cCols = isAdmin
              ? '<td>' + money(i.unit_cost_snapshot) + '</td><td>' + money(i.line_profit) + '</td>'
              : '';
            return (
              '<tr><td><strong>' + UI.escapeHtml(i.product_name) + '</strong></td>' +
              '<td>' + Number(i.quantity) + (Number(i.returned_quantity) > 0 ? ' (ret ' + Number(i.returned_quantity) + ')' : '') + '</td>' +
              '<td>' + money(i.unit_selling_price) + '</td>' +
              cCols +
              '<td><strong>' + money(i.line_total) + '</strong></td></tr>'
            );
          })
          .join('') +
        '</tbody></table></div>' +
        retHtml,
      actions: [
        {
          label: 'Open Printable Invoice',
          className: 'btn btn-primary',
          onClick: () => {
            window.location.href = printBaseUrl + '?id=' + Number(s.id);
          },
        },
        { label: 'Close', className: 'btn btn-secondary', onClick: (c) => c() },
      ],
    });
  }

  async function openReturnModal(saleId) {
    if (!isAdmin) return;
    const res = await API.get(salesApi + '?resource=detail&id=' + Number(saleId));
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load sale for return.', 'error');
      return;
    }
    const s = res.data.sale;
    const returnable = (res.data.items || []).filter((i) => Number(i.returnable_quantity) > 0);
    if (returnable.length === 0) {
      UI.toast('No returnable quantities remain on this invoice.', 'warn');
      return;
    }

    UI.openModal({
      title: 'Process Sales Return — ' + s.invoice_number,
      wide: true,
      bodyHtml:
        '<div class="form-field"><label for="retReason">Return Reason *</label><input type="text" id="retReason" required maxlength="255" placeholder="e.g. Defective item / Customer exchange"></div>' +
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>Product</th><th>Returnable</th><th>Return Qty</th><th>Restock?</th></tr></thead><tbody id="retItemsBody">' +
        returnable
          .map(
            (i) =>
              '<tr data-si-id="' + Number(i.id) + '">' +
              '<td><strong>' + UI.escapeHtml(i.product_name) + '</strong></td>' +
              '<td>' + Number(i.returnable_quantity) + '</td>' +
              '<td><input type="number" class="js-ret-qty" min="0" max="' + Number(i.returnable_quantity) + '" step="0.01" value="0" style="width:90px;"></td>' +
              '<td><input type="checkbox" class="js-ret-restock" checked style="width:auto;"></td></tr>'
          )
          .join('') +
        '</tbody></table></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Process Return',
          className: 'btn btn-danger',
          onClick: async (close) => {
            const reason = document.getElementById('retReason').value.trim();
            const items = Array.from(document.querySelectorAll('#retItemsBody tr')).map((tr) => ({
              sale_item_id: Number(tr.dataset.siId),
              quantity: Number(tr.querySelector('.js-ret-qty').value || 0),
              restocked: tr.querySelector('.js-ret-restock').checked ? 1 : 0,
            }));

            const retRes = await API.post(salesApi, {
              action: 'process_return',
              sale_id: Number(s.id),
              reason,
              items,
            });
            UI.toast(retRes.success ? retRes.message : retRes.error, retRes.success ? 'success' : 'error');
            if (retRes.success) {
              close();
              loadSales();
            }
          },
        },
      ],
    });
  }

  // 6. Listeners
  ['btnNewSaleQuick', 'btnNewSaleTop'].forEach((id) => {
    document.getElementById(id)?.addEventListener('click', openNewSaleModal);
  });
  ['btnNewCustomerQuick', 'btnAddCustomerTab'].forEach((id) => {
    document.getElementById(id)?.addEventListener('click', () => openCustomerModal(null));
  });

  document.getElementById('salSearch')?.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      currentPage = 1;
      loadSales();
    }, 250);
  });
  ['salStatusFilter', 'salFromDate', 'salToDate'].forEach((id) => {
    document.getElementById(id)?.addEventListener('change', () => {
      currentPage = 1;
      loadSales();
    });
  });

  document.getElementById('custSearch')?.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadCustomers, 250);
  });

  root.addEventListener('click', (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;
    if (btn.classList.contains('js-sal-page')) {
      currentPage = Math.max(1, Number(btn.dataset.page || 1));
      loadSales();
    } else if (btn.classList.contains('js-sale-view')) {
      openSaleDetailModal(Number(btn.dataset.id));
    } else if (btn.classList.contains('js-sale-return')) {
      openReturnModal(Number(btn.dataset.id));
    } else if (btn.classList.contains('js-cust-edit')) {
      openCustomerModal(JSON.parse(btn.dataset.cust));
    }
  });

  (async function init() {
    await loadLookups();
    loadSales();
  })();
})();
