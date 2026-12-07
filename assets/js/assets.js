/**
 * assets/js/assets.js
 * Vanilla JS controller for Admin Asset Registry, Maintenance/Issues, and Staff My Assets.
 */

(function () {
  'use strict';

  const adminAstRoot = document.getElementById('adminAssetsRoot');
  const adminMntRoot = document.getElementById('adminMaintRoot');
  const staffAstRoot = document.getElementById('staffAssetsRoot');
  if (!adminAstRoot && !adminMntRoot && !staffAstRoot) return;

  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;
  const activeRoot = adminAstRoot || adminMntRoot || staffAstRoot;
  const assetsApi = activeRoot.dataset.assetsApi;
  const maintApi = activeRoot.dataset.maintApi;

  let currencySymbol = '₹';
  let currentAstPage = 1;
  let searchTimer = null;
  let assetCategories = [];
  let orgUsers = [];
  let assetsCache = [];

  function money(v) {
    return currencySymbol + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function statusBadge(st) {
    const map = {
      available: 'badge-success',
      assigned: 'badge-info',
      under_maintenance: 'badge-warn',
      damaged: 'badge-danger',
      lost: 'badge-danger',
      retired: 'badge-neutral',
      scheduled: 'badge-info',
      in_progress: 'badge-warn',
      completed: 'badge-success',
      open: 'badge-danger',
      in_review: 'badge-warn',
      resolved: 'badge-success',
      closed: 'badge-neutral',
    };
    return '<span class="badge ' + (map[st] || 'badge-neutral') + '">' + UI.escapeHtml(st) + '</span>';
  }

  // =========================================================================
  // ADMIN ASSET REGISTRY (#adminAssetsRoot)
  // =========================================================================

  async function loadAdminLookups() {
    const [catRes, usrRes] = await Promise.all([
      API.get(assetsApi + '?resource=categories'),
      API.get(assetsApi + '?resource=users'),
    ]);
    if (catRes.success && Array.isArray(catRes.data)) {
      assetCategories = catRes.data;
      const sel = document.getElementById('astCatFilter');
      if (sel) {
        const prev = sel.value;
        sel.innerHTML =
          '<option value="">All Categories</option>' +
          assetCategories.map((c) => '<option value="' + Number(c.id) + '">' + UI.escapeHtml(c.name) + '</option>').join('');
        sel.value = prev;
      }
    }
    if (usrRes.success && Array.isArray(usrRes.data)) orgUsers = usrRes.data;
  }

  async function loadAssetsTable() {
    const container = document.getElementById('assetsTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading assets...' });

    const qs = new URLSearchParams({
      resource: 'list',
      search: document.getElementById('astSearch')?.value.trim() || '',
      category_id: document.getElementById('astCatFilter')?.value || '',
      status: document.getElementById('astStatusFilter')?.value || '',
      warranty_state: document.getElementById('astWarrantyFilter')?.value || '',
      page: String(currentAstPage),
      per_page: '12',
    });

    const res = await API.get(assetsApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load assets.' });
      return;
    }

    const d = res.data;
    currencySymbol = d.currency_symbol || '₹';
    const sum = d.summary || {};

    document.getElementById('astSumActive').textContent = String(sum.total_active_assets || 0);
    document.getElementById('astSumRetired').textContent = 'Retired: ' + (sum.retired_count || 0);
    document.getElementById('astSumAvailAssign').textContent = (sum.available_count || 0) + ' / ' + (sum.assigned_count || 0);
    document.getElementById('astSumMaintDmg').textContent = (sum.maintenance_count || 0) + ' / ' + (sum.damaged_lost_count || 0);
    document.getElementById('astSumWarranty').textContent = String(sum.warranty_alert_count || 0);

    const rows = d.items || [];
    if (rows.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No assets found', message: 'Click "+ Register Asset" to track your first physical asset.' });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Code</th><th>Asset &amp; Serial</th><th>Condition / Location</th><th>Warranty</th><th>Assigned To</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((a) => {
          let wText = UI.escapeHtml(a.warranty_expiry || '—');
          if (a.warranty_days_left !== null && a.status !== 'retired') {
            const left = Number(a.warranty_days_left);
            if (left < 0) wText += ' <span class="badge badge-danger">Expired</span>';
            else if (left <= 30) wText += ' <span class="badge badge-warn">' + left + 'd</span>';
          }

          const assigneeHtml = a.assigned_to_name
            ? '<strong>' + UI.escapeHtml(a.assigned_to_name) + '</strong>'
            : '<span class="text-muted">—</span>';

          let actionBtns = '<button type="button" class="btn btn-secondary btn-sm js-ast-view" data-id="' + Number(a.id) + '">History</button>';
          if (a.status !== 'retired') {
            actionBtns += ' <button type="button" class="btn btn-secondary btn-sm js-ast-edit" data-ast=\'' + UI.escapeHtml(JSON.stringify(a)) + '\'>Edit</button>';
            if (a.status === 'available') {
              actionBtns += ' <button type="button" class="btn btn-primary btn-sm js-ast-assign" data-id="' + Number(a.id) + '" data-code="' + UI.escapeHtml(a.asset_code) + '">Assign</button>';
            } else if (a.status === 'assigned') {
              actionBtns += ' <button type="button" class="btn btn-primary btn-sm js-ast-return" data-id="' + Number(a.id) + '" data-code="' + UI.escapeHtml(a.asset_code) + '">Return</button>';
              actionBtns += ' <button type="button" class="btn btn-secondary btn-sm js-ast-transfer" data-id="' + Number(a.id) + '" data-code="' + UI.escapeHtml(a.asset_code) + '">Transfer</button>';
            }
            if (a.status !== 'assigned') {
              actionBtns += ' <button type="button" class="btn btn-secondary btn-sm js-ast-retire" data-id="' + Number(a.id) + '" data-code="' + UI.escapeHtml(a.asset_code) + '">Retire</button>';
            }
          }

          return (
            '<tr>' +
            '<td><code>' + UI.escapeHtml(a.asset_code) + '</code></td>' +
            '<td><strong>' + UI.escapeHtml(a.name) + '</strong><div class="text-muted" style="font-size:0.75rem;">' +
            UI.escapeHtml(a.category_name) + (a.serial_number ? ' · SN: ' + UI.escapeHtml(a.serial_number) : '') + '</div></td>' +
            '<td>' + UI.escapeHtml(a.asset_condition) + '<div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(a.location || '—') + '</div></td>' +
            '<td>' + wText + '</td>' +
            '<td>' + assigneeHtml + '</td>' +
            '<td>' + statusBadge(a.status) + '</td>' +
            '<td style="display:flex; gap:0.35rem; flex-wrap:wrap;">' + actionBtns + '</td>' +
            '</tr>'
          );
        })
        .join('') +
      '</tbody></table></div>' +
      '<div class="pagination-bar">' +
      '<span class="text-muted">Page ' + d.page + ' of ' + d.total_pages + ' (' + d.total + ' assets)</span>' +
      '<div style="display:flex; gap:0.4rem;">' +
      '<button type="button" class="btn btn-secondary btn-sm js-ast-page" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>Previous</button>' +
      '<button type="button" class="btn btn-secondary btn-sm js-ast-page" data-page="' + (d.page + 1) + '"' + (d.page >= d.total_pages ? ' disabled' : '') + '>Next</button>' +
      '</div></div>';
  }

  async function loadAssetCategoriesTable() {
    const container = document.getElementById('assetCatsTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading categories...' });
    await loadAdminLookups();

    if (assetCategories.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No asset categories yet', message: 'Click "+ Asset Category" to add your first category.' });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr><th>Name</th><th>Description</th><th>Assets</th></tr></thead><tbody>' +
      assetCategories
        .map(
          (c) =>
            '<tr><td><strong>' + UI.escapeHtml(c.name) + '</strong></td>' +
            '<td>' + UI.escapeHtml(c.description || '—') + '</td>' +
            '<td>' + Number(c.asset_count) + '</td></tr>'
        )
        .join('') +
      '</tbody></table></div>';
  }

  function openAssetCategoryModal() {
    UI.openModal({
      title: 'Add Asset Category',
      bodyHtml:
        '<div class="form-field"><label for="acName">Category Name *</label><input type="text" id="acName" required maxlength="100" placeholder="e.g. IT Equipment"></div>' +
        '<div class="form-field"><label for="acDesc">Description</label><input type="text" id="acDesc" maxlength="255"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Create Category',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const name = document.getElementById('acName').value.trim();
            const description = document.getElementById('acDesc').value.trim();
            const res = await API.post(assetsApi, { action: 'create_category', name, description });
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              await loadAdminLookups();
              loadAssetCategoriesTable();
            }
          },
        },
      ],
    });
  }

  async function openAssetModal(existing) {
    if (assetCategories.length === 0) await loadAdminLookups();
    if (assetCategories.length === 0) {
      UI.toast('Please create an asset category first.', 'warn');
      openAssetCategoryModal();
      return;
    }

    const isEdit = Boolean(existing);
    const catOpts = assetCategories
      .map(
        (c) =>
          '<option value="' + Number(c.id) + '"' + (existing && Number(existing.category_id) === Number(c.id) ? ' selected' : '') + '>' +
          UI.escapeHtml(c.name) + '</option>'
      )
      .join('');

    UI.openModal({
      title: isEdit ? 'Edit Asset — ' + existing.asset_code : 'Register Physical Asset',
      wide: true,
      bodyHtml:
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="aName">Asset Name *</label><input type="text" id="aName" required maxlength="160" value="' + UI.escapeHtml(existing?.name || '') + '"></div>' +
        '<div class="form-field"><label for="aCat">Category *</label><select id="aCat">' + catOpts + '</select></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="aCode">Asset Code (Unique) *</label>' +
        '<div style="display:flex; gap:0.4rem;"><input type="text" id="aCode" maxlength="64" placeholder="Auto or custom" value="' + UI.escapeHtml(existing?.asset_code || '') + '">' +
        '<button type="button" id="btnGenAstCode" class="btn btn-secondary btn-sm">Auto</button></div></div>' +
        '<div class="form-field"><label for="aSerial">Serial Number</label><input type="text" id="aSerial" maxlength="120" value="' + UI.escapeHtml(existing?.serial_number || '') + '"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="aPurDate">Purchase Date</label><input type="date" id="aPurDate" value="' + UI.escapeHtml(existing?.purchase_date || '') + '"></div>' +
        '<div class="form-field"><label for="aPurVal">Purchase Value</label><input type="number" id="aPurVal" min="0" step="0.01" value="' + Number(existing?.purchase_value ?? 0) + '"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="aWarranty">Warranty Expiry</label><input type="date" id="aWarranty" value="' + UI.escapeHtml(existing?.warranty_expiry || '') + '"></div>' +
        '<div class="form-field"><label for="aCond">Condition</label><select id="aCond">' +
        ['excellent', 'good', 'fair', 'poor', 'damaged']
          .map((c) => '<option value="' + c + '"' + ((existing?.asset_condition || 'good') === c ? ' selected' : '') + '>' + c + '</option>')
          .join('') +
        '</select></div>' +
        '</div>' +
        '<div class="form-field"><label for="aLoc">Location</label><input type="text" id="aLoc" maxlength="150" placeholder="e.g. Billing Counter 1" value="' + UI.escapeHtml(existing?.location || '') + '"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: isEdit ? 'Save Asset' : 'Register Asset',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const payload = {
              action: isEdit ? 'update_asset' : 'create_asset',
              category_id: Number(document.getElementById('aCat').value),
              name: document.getElementById('aName').value.trim(),
              asset_code: document.getElementById('aCode').value.trim(),
              serial_number: document.getElementById('aSerial').value.trim(),
              purchase_date: document.getElementById('aPurDate').value,
              purchase_value: document.getElementById('aPurVal').value,
              warranty_expiry: document.getElementById('aWarranty').value,
              asset_condition: document.getElementById('aCond').value,
              location: document.getElementById('aLoc').value.trim(),
            };
            if (isEdit) payload.asset_id = Number(existing.id);

            const res = await API.post(assetsApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadAssetsTable();
            }
          },
        },
      ],
    });

    document.getElementById('btnGenAstCode')?.addEventListener('click', async () => {
      const n = document.getElementById('aName').value.trim();
      const g = await API.get(assetsApi + '?resource=generate_code&name=' + encodeURIComponent(n));
      if (g.success && g.data) document.getElementById('aCode').value = g.data.asset_code;
    });
  }

  async function openAssignOrTransferModal(assetId, code, isTransfer) {
    if (orgUsers.length === 0) await loadAdminLookups();
    const userOpts = orgUsers
      .map((u) => '<option value="' + Number(u.id) + '">' + UI.escapeHtml(u.full_name + ' (' + u.role + ')') + '</option>')
      .join('');

    UI.openModal({
      title: (isTransfer ? 'Transfer Asset — ' : 'Assign Asset — ') + code,
      bodyHtml:
        '<div class="form-field"><label for="asgUser">Employee *</label><select id="asgUser">' + userOpts + '</select></div>' +
        (!isTransfer
          ? '<div class="form-field"><label for="asgExpRet">Expected Return Date (Optional)</label><input type="date" id="asgExpRet"></div>'
          : '') +
        '<div class="form-field"><label for="asgLoc">New Location (Optional)</label><input type="text" id="asgLoc" maxlength="150"></div>' +
        '<div class="form-field"><label for="asgNotes">Notes</label><input type="text" id="asgNotes" maxlength="500"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: isTransfer ? 'Transfer Asset' : 'Assign Asset',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const payload = {
              action: isTransfer ? 'transfer' : 'assign',
              asset_id: assetId,
              assigned_to_user_id: Number(document.getElementById('asgUser').value),
              location: document.getElementById('asgLoc').value.trim(),
              notes: document.getElementById('asgNotes').value.trim(),
            };
            if (!isTransfer) payload.expected_return_date = document.getElementById('asgExpRet').value;
            const res = await API.post(assetsApi, payload);
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadAssetsTable();
            }
          },
        },
      ],
    });
  }

  function openReturnAssetModal(assetId, code) {
    UI.openModal({
      title: 'Return Asset — ' + code,
      bodyHtml:
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="retCond">Return Condition *</label><select id="retCond">' +
        ['good', 'excellent', 'fair', 'poor', 'damaged'].map((c) => '<option value="' + c + '">' + c + '</option>').join('') +
        '</select></div>' +
        '<div class="form-field"><label for="retNextSt">Post-Return Status *</label><select id="retNextSt">' +
        '<option value="available">Available</option><option value="under_maintenance">Send to Maintenance</option><option value="damaged">Damaged</option><option value="lost">Lost</option>' +
        '</select></div></div>' +
        '<div class="form-field"><label for="retLoc">Storage Location</label><input type="text" id="retLoc" maxlength="150"></div>' +
        '<div class="form-field"><label for="retNotes">Return Notes</label><input type="text" id="retNotes" maxlength="500"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Confirm Return',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const res = await API.post(assetsApi, {
              action: 'return_asset',
              asset_id: assetId,
              return_condition: document.getElementById('retCond').value,
              next_status: document.getElementById('retNextSt').value,
              location: document.getElementById('retLoc').value.trim(),
              notes: document.getElementById('retNotes').value.trim(),
            });
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadAssetsTable();
            }
          },
        },
      ],
    });
  }

  function openRetireAssetModal(assetId, code) {
    UI.openModal({
      title: 'Retire / Dispose Asset — ' + code,
      bodyHtml:
        '<p class="text-muted" style="font-size:0.86rem;">Retired assets remain in historical records permanently and cannot be assigned again.</p>' +
        '<div class="form-field"><label for="retireNotes">Disposal / Retirement Reason *</label><input type="text" id="retireNotes" required maxlength="500" placeholder="e.g. Obsolete hardware / Sold scrap"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Retire Asset',
          className: 'btn btn-danger',
          onClick: async (close) => {
            const res = await API.post(assetsApi, {
              action: 'retire',
              asset_id: assetId,
              disposal_notes: document.getElementById('retireNotes').value.trim(),
            });
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadAssetsTable();
            }
          },
        },
      ],
    });
  }

  async function openAssetHistoryModal(assetId) {
    const res = await API.get(assetsApi + '?resource=detail&id=' + Number(assetId));
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load asset history.', 'error');
      return;
    }
    const a = res.data.asset;
    const assigns = res.data.assignments || [];
    const maints = res.data.maintenance || [];
    const issues = res.data.issues || [];

    const asgHtml =
      assigns.length === 0
        ? '<p class="text-muted">No assignment history yet.</p>'
        : '<ul class="feed-list">' +
          assigns
            .map(
              (x) =>
                '<li class="feed-item"><span><strong>' + UI.escapeHtml(x.assignee_name) + '</strong> (' + UI.escapeHtml(x.assigned_at) + ')</span>' +
                '<span>' + (x.returned_at ? 'Returned ' + UI.escapeHtml(x.returned_at) + ' (' + UI.escapeHtml(x.return_condition || '—') + ')' : '<span class="badge badge-info">Active</span>') + '</span></li>'
            )
            .join('') +
          '</ul>';

    const mntHtml =
      maints.length === 0
        ? '<p class="text-muted">No maintenance logs yet.</p>'
        : '<ul class="feed-list">' +
          maints
            .map((m) => '<li class="feed-item"><span>' + UI.escapeHtml(m.maintenance_type) + ' on ' + UI.escapeHtml(m.service_date) + '</span><strong>' + money(m.cost) + ' (' + UI.escapeHtml(m.status) + ')</strong></li>')
            .join('') +
          '</ul>';

    const issHtml =
      issues.length === 0
        ? '<p class="text-muted">No reported issues.</p>'
        : '<ul class="feed-list">' +
          issues
            .map((i) => '<li class="feed-item"><span><strong>' + UI.escapeHtml(i.title) + '</strong> by ' + UI.escapeHtml(i.reporter_name) + '</span>' + statusBadge(i.status) + '</li>')
            .join('') +
          '</ul>';

    UI.openModal({
      title: a.asset_code + ' — ' + a.name,
      wide: true,
      bodyHtml:
        '<div style="display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0.4rem; font-size:0.86rem; margin-bottom:1rem;">' +
        '<div><strong>Status:</strong> ' + statusBadge(a.status) + '</div>' +
        '<div><strong>Purchase Value:</strong> ' + money(a.purchase_value) + '</div>' +
        '<div><strong>Serial #:</strong> ' + UI.escapeHtml(a.serial_number || '—') + '</div>' +
        '<div><strong>Warranty Expiry:</strong> ' + UI.escapeHtml(a.warranty_expiry || '—') + '</div>' +
        '</div>' +
        '<h3 style="font-size:0.9rem;">Assignment Lifecycle</h3>' + asgHtml +
        '<h3 style="font-size:0.9rem; margin-top:0.85rem;">Maintenance &amp; Repairs</h3>' + mntHtml +
        '<h3 style="font-size:0.9rem; margin-top:0.85rem;">Reported Issues</h3>' + issHtml,
      actions: [{ label: 'Close', className: 'btn btn-secondary', onClick: (c) => c() }],
    });
  }

  if (adminAstRoot) {
    const tabBtns = adminAstRoot.querySelectorAll('.tab-btn[data-tab]');
    const tabAst = document.getElementById('tabPanelAssets');
    const tabCat = document.getElementById('tabPanelAssetCats');

    tabBtns.forEach((b) =>
      b.addEventListener('click', () => {
        tabBtns.forEach((x) => x.classList.toggle('is-active', x === b));
        const isAst = b.dataset.tab === 'assets';
        tabAst.style.display = isAst ? '' : 'none';
        tabCat.style.display = isAst ? 'none' : '';
        if (!isAst) loadAssetCategoriesTable();
      })
    );

    document.getElementById('btnNewAssetCat')?.addEventListener('click', openAssetCategoryModal);
    document.getElementById('btnNewAsset')?.addEventListener('click', () => openAssetModal(null));
    document.getElementById('astSearch')?.addEventListener('input', () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        currentAstPage = 1;
        loadAssetsTable();
      }, 250);
    });
    ['astCatFilter', 'astStatusFilter', 'astWarrantyFilter'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', () => {
        currentAstPage = 1;
        loadAssetsTable();
      });
    });

    adminAstRoot.addEventListener('click', (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      const id = Number(btn.dataset.id || 0);
      if (btn.classList.contains('js-ast-page')) {
        currentAstPage = Math.max(1, Number(btn.dataset.page || 1));
        loadAssetsTable();
      } else if (btn.classList.contains('js-ast-view')) {
        openAssetHistoryModal(id);
      } else if (btn.classList.contains('js-ast-edit')) {
        openAssetModal(JSON.parse(btn.dataset.ast));
      } else if (btn.classList.contains('js-ast-assign')) {
        openAssignOrTransferModal(id, btn.dataset.code, false);
      } else if (btn.classList.contains('js-ast-transfer')) {
        openAssignOrTransferModal(id, btn.dataset.code, true);
      } else if (btn.classList.contains('js-ast-return')) {
        openReturnAssetModal(id, btn.dataset.code);
      } else if (btn.classList.contains('js-ast-retire')) {
        openRetireAssetModal(id, btn.dataset.code);
      }
    });

    (async function initAst() {
      await loadAdminLookups();
      loadAssetsTable();
    })();
  }

  // =========================================================================
  // ADMIN MAINTENANCE & ISSUES (#adminMaintRoot)
  // =========================================================================

  async function loadMaintRecords() {
    const container = document.getElementById('maintTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading maintenance records...' });

    const qs = new URLSearchParams({
      resource: 'records',
      maintenance_type: document.getElementById('mntTypeFilter')?.value || '',
      status: document.getElementById('mntStatusFilter')?.value || '',
    });

    const res = await API.get(maintApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load maintenance records.' });
      return;
    }

    const d = res.data;
    currencySymbol = d.currency_symbol || '₹';
    const sum = d.summary || {};

    document.getElementById('mntSumCost').textContent = money(sum.total_expense || 0);
    document.getElementById('mntSumSched').textContent = String(sum.scheduled_count || 0);
    document.getElementById('mntSumProg').textContent = String(sum.in_progress_count || 0);
    document.getElementById('mntSumOverdue').textContent = String(sum.overdue_count || 0);

    const rows = d.items || [];
    if (rows.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No maintenance records yet', message: 'Click "+ Log Maintenance / Repair" to schedule or record servicing.' });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Asset</th><th>Type</th><th>Service / Next Date</th><th>Vendor</th><th>Cost</th><th>Status</th><th>Actions</th>' +
      '</tr></thead><tbody>' +
      rows
        .map((r) => {
          let btns = '';
          if (r.status === 'scheduled') {
            btns += '<button type="button" class="btn btn-secondary btn-sm js-mnt-upd" data-id="' + Number(r.id) + '" data-status="in_progress">Start</button> ';
          }
          if (r.status !== 'completed') {
            btns += '<button type="button" class="btn btn-primary btn-sm js-mnt-upd" data-id="' + Number(r.id) + '" data-status="completed">Complete</button>';
          }
          return (
            '<tr>' +
            '<td><code>' + UI.escapeHtml(r.asset_code) + '</code> <strong>' + UI.escapeHtml(r.asset_name) + '</strong></td>' +
            '<td>' + UI.escapeHtml(r.maintenance_type) + '</td>' +
            '<td>' + UI.escapeHtml(r.service_date) + '<div class="text-muted" style="font-size:0.75rem;">Next: ' + UI.escapeHtml(r.next_service_date || '—') + '</div></td>' +
            '<td>' + UI.escapeHtml(r.vendor_name || '—') + '</td>' +
            '<td><strong>' + money(r.cost) + '</strong></td>' +
            '<td>' + statusBadge(r.status) + '</td>' +
            '<td>' + (btns || '<span class="text-muted">Done</span>') + '</td>' +
            '</tr>'
          );
        })
        .join('') +
      '</tbody></table></div>';
  }

  async function loadAdminIssues() {
    const container = document.getElementById('issuesTableContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading reported issues...' });

    const st = document.getElementById('issStatusFilter')?.value || '';
    const res = await API.get(maintApi + '?resource=issues&status=' + encodeURIComponent(st));
    if (!res.success) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load issues.' });
      return;
    }

    const rows = res.data || [];
    if (rows.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No asset issues reported', message: 'Employee-reported asset problems appear here for resolution.' });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Asset</th><th>Issue</th><th>Severity</th><th>Reported By</th><th>Status</th><th>Action</th>' +
      '</tr></thead><tbody>' +
      rows
        .map(
          (i) =>
            '<tr>' +
            '<td><code>' + UI.escapeHtml(i.asset_code) + '</code> ' + UI.escapeHtml(i.asset_name) + '</td>' +
            '<td><strong>' + UI.escapeHtml(i.title) + '</strong><div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(i.description) + '</div></td>' +
            '<td>' + UI.escapeHtml(i.severity) + '</td>' +
            '<td>' + UI.escapeHtml(i.reporter_name) + '</td>' +
            '<td>' + statusBadge(i.status) + '</td>' +
            '<td><button type="button" class="btn btn-secondary btn-sm js-iss-resolve" data-id="' + Number(i.id) + '" data-title="' + UI.escapeHtml(i.title) + '">Update</button></td>' +
            '</tr>'
        )
        .join('') +
      '</tbody></table></div>';
  }

  async function openCreateMaintModal() {
    const astRes = await API.get(assetsApi + '?resource=list&per_page=50&page=1');
    assetsCache = (astRes.data?.items || []).filter((a) => a.status !== 'retired');
    if (assetsCache.length === 0) {
      UI.toast('Register at least one active asset first.', 'warn');
      return;
    }

    const astOpts = assetsCache
      .map((a) => '<option value="' + Number(a.id) + '">' + UI.escapeHtml(a.asset_code + ' — ' + a.name + ' (' + a.status + ')') + '</option>')
      .join('');
    const today = new Date().toISOString().slice(0, 10);

    UI.openModal({
      title: 'Log Maintenance / Repair',
      bodyHtml:
        '<div class="form-field"><label for="mAsset">Asset *</label><select id="mAsset">' + astOpts + '</select></div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="mType">Type</label><select id="mType"><option value="preventive">Preventive</option><option value="repair">Repair</option><option value="inspection">Inspection</option><option value="warranty_claim">Warranty Claim</option></select></div>' +
        '<div class="form-field"><label for="mStatus">Status</label><select id="mStatus"><option value="scheduled">Scheduled</option><option value="in_progress">In Progress (Marks Asset Under Maintenance)</option><option value="completed">Completed</option></select></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="mDate">Service Date *</label><input type="date" id="mDate" value="' + today + '"></div>' +
        '<div class="form-field"><label for="mNext">Next Service Date</label><input type="date" id="mNext"></div>' +
        '</div>' +
        '<div class="form-grid-2">' +
        '<div class="form-field"><label for="mVendor">Vendor / Technician</label><input type="text" id="mVendor" maxlength="150"></div>' +
        '<div class="form-field"><label for="mCost">Expense Cost</label><input type="number" id="mCost" min="0" step="0.01" value="0"></div>' +
        '</div>' +
        '<div class="form-field"><label for="mDesc">Description</label><input type="text" id="mDesc" maxlength="500"></div>',
      actions: [
        { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
        {
          label: 'Save Record',
          className: 'btn btn-primary',
          onClick: async (close) => {
            const res = await API.post(maintApi, {
              action: 'create_record',
              asset_id: Number(document.getElementById('mAsset').value),
              maintenance_type: document.getElementById('mType').value,
              status: document.getElementById('mStatus').value,
              service_date: document.getElementById('mDate').value,
              next_service_date: document.getElementById('mNext').value,
              vendor_name: document.getElementById('mVendor').value.trim(),
              cost: document.getElementById('mCost').value,
              description: document.getElementById('mDesc').value.trim(),
            });
            UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
            if (res.success) {
              close();
              loadMaintRecords();
            }
          },
        },
      ],
    });
  }

  if (adminMntRoot) {
    const tabBtns = adminMntRoot.querySelectorAll('.tab-btn[data-tab]');
    const recPanel = document.getElementById('tabPanelMaintRecords');
    const issPanel = document.getElementById('tabPanelMaintIssues');

    tabBtns.forEach((b) =>
      b.addEventListener('click', () => {
        tabBtns.forEach((x) => x.classList.toggle('is-active', x === b));
        const isRec = b.dataset.tab === 'records';
        recPanel.style.display = isRec ? '' : 'none';
        issPanel.style.display = isRec ? 'none' : '';
        if (!isRec) loadAdminIssues();
      })
    );

    document.getElementById('btnNewMaintRecord')?.addEventListener('click', openCreateMaintModal);
    ['mntTypeFilter', 'mntStatusFilter'].forEach((id) => document.getElementById(id)?.addEventListener('change', loadMaintRecords));
    document.getElementById('issStatusFilter')?.addEventListener('change', loadAdminIssues);

    adminMntRoot.addEventListener('click', async (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      if (btn.classList.contains('js-mnt-upd')) {
        const res = await API.post(maintApi, {
          action: 'update_record',
          record_id: Number(btn.dataset.id),
          status: btn.dataset.status,
        });
        UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
        if (res.success) loadMaintRecords();
      } else if (btn.classList.contains('js-iss-resolve')) {
        UI.openModal({
          title: 'Update Issue — ' + btn.dataset.title,
          bodyHtml:
            '<div class="form-field"><label for="issNewSt">Status</label><select id="issNewSt">' +
            '<option value="in_review">In Review</option><option value="resolved">Resolved</option><option value="closed">Closed</option>' +
            '</select></div>' +
            '<div class="form-field"><label for="issNotes">Resolution Notes</label><input type="text" id="issNotes" maxlength="500"></div>',
          actions: [
            { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
            {
              label: 'Save Status',
              className: 'btn btn-primary',
              onClick: async (close) => {
                const res = await API.post(maintApi, {
                  action: 'resolve_issue',
                  issue_id: Number(btn.dataset.id),
                  status: document.getElementById('issNewSt').value,
                  resolution_notes: document.getElementById('issNotes').value.trim(),
                });
                UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
                if (res.success) {
                  close();
                  loadAdminIssues();
                }
              },
            },
          ],
        });
      }
    });

    loadMaintRecords();
  }

  // =========================================================================
  // STAFF MY ASSETS & ISSUE REPORTING (#staffAssetsRoot)
  // =========================================================================

  async function loadStaffAssetsView() {
    const activeEl = document.getElementById('myActiveAssetsContainer');
    const histEl = document.getElementById('myAssetHistoryContainer');
    const issuesEl = document.getElementById('myIssuesContainer');
    if (!activeEl) return;

    UI.renderState(activeEl, { type: 'loading', message: 'Loading assigned assets...' });

    const [astRes, issRes] = await Promise.all([
      API.get(assetsApi + '?resource=my_assets'),
      API.get(maintApi + '?resource=issues'),
    ]);

    if (astRes.success && astRes.data) {
      const active = astRes.data.active || [];
      const hist = astRes.data.history || [];
      document.getElementById('myActiveAssetsBadge').textContent = String(active.length);

      if (active.length === 0) {
        UI.renderState(activeEl, { type: 'empty', title: 'No assets currently assigned', message: 'Assets assigned to you by an Admin will appear here.' });
      } else {
        activeEl.innerHTML =
          '<div class="table-wrap"><table class="data-table"><thead><tr>' +
          '<th>Code</th><th>Asset</th><th>Condition</th><th>Location</th><th>Assigned On</th><th>Action</th>' +
          '</tr></thead><tbody>' +
          active
            .map(
              (a) =>
                '<tr><td><code>' + UI.escapeHtml(a.asset_code) + '</code></td>' +
                '<td><strong>' + UI.escapeHtml(a.name) + '</strong><div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(a.category_name) + (a.serial_number ? ' · SN: ' + UI.escapeHtml(a.serial_number) : '') + '</div></td>' +
                '<td>' + UI.escapeHtml(a.asset_condition) + '</td>' +
                '<td>' + UI.escapeHtml(a.location || '—') + '</td>' +
                '<td>' + UI.escapeHtml(a.assigned_at) + '</td>' +
                '<td><button type="button" class="btn btn-secondary btn-sm js-staff-report" data-id="' + Number(a.asset_id) + '" data-name="' + UI.escapeHtml(a.asset_code + ' — ' + a.name) + '">Report Issue</button></td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }

      if (hist.length === 0) {
        UI.renderState(histEl, { type: 'empty', title: 'No returned asset history', message: 'Previously returned equipment appears here.' });
      } else {
        histEl.innerHTML =
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>Code</th><th>Asset</th><th>Assigned</th><th>Returned</th><th>Condition</th></tr></thead><tbody>' +
          hist
            .map(
              (h) =>
                '<tr><td><code>' + UI.escapeHtml(h.asset_code) + '</code></td>' +
                '<td>' + UI.escapeHtml(h.name) + '</td>' +
                '<td>' + UI.escapeHtml(h.assigned_at) + '</td>' +
                '<td>' + UI.escapeHtml(h.returned_at) + '</td>' +
                '<td>' + UI.escapeHtml(h.return_condition || '—') + '</td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }
    }

    if (issRes.success) {
      const issues = issRes.data || [];
      if (issues.length === 0) {
        UI.renderState(issuesEl, { type: 'empty', title: 'No issues reported by you', message: 'Use "Report Issue" on an assigned asset if it needs repair.' });
      } else {
        issuesEl.innerHTML =
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>Asset</th><th>Title</th><th>Severity</th><th>Status</th><th>Resolution</th></tr></thead><tbody>' +
          issues
            .map(
              (i) =>
                '<tr><td><code>' + UI.escapeHtml(i.asset_code) + '</code> ' + UI.escapeHtml(i.asset_name) + '</td>' +
                '<td><strong>' + UI.escapeHtml(i.title) + '</strong></td>' +
                '<td>' + UI.escapeHtml(i.severity) + '</td>' +
                '<td>' + statusBadge(i.status) + '</td>' +
                '<td>' + UI.escapeHtml(i.resolution_notes || 'Pending review') + '</td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }
    }
  }

  if (staffAstRoot) {
    staffAstRoot.addEventListener('click', (e) => {
      const btn = e.target.closest('.js-staff-report');
      if (!btn) return;
      UI.openModal({
        title: 'Report Asset Issue — ' + btn.dataset.name,
        bodyHtml:
          '<div class="form-field"><label for="stIssTitle">Issue Title *</label><input type="text" id="stIssTitle" required maxlength="160" placeholder="e.g. Battery swelling / Hinge damaged"></div>' +
          '<div class="form-field"><label for="stIssSev">Severity</label><select id="stIssSev"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option><option value="critical">Critical</option></select></div>' +
          '<div class="form-field"><label for="stIssDesc">Description *</label><textarea id="stIssDesc" rows="3" required placeholder="Describe what happened..."></textarea></div>',
        actions: [
          { label: 'Cancel', className: 'btn btn-secondary', onClick: (c) => c() },
          {
            label: 'Submit Issue',
            className: 'btn btn-primary',
            onClick: async (close) => {
              const res = await API.post(maintApi, {
                action: 'report_issue',
                asset_id: Number(btn.dataset.id),
                title: document.getElementById('stIssTitle').value.trim(),
                severity: document.getElementById('stIssSev').value,
                description: document.getElementById('stIssDesc').value.trim(),
              });
              UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
              if (res.success) {
                close();
                loadStaffAssetsView();
              }
            },
          },
        ],
      });
    });

    loadStaffAssetsView();
  }
})();
