/**
 * assets/js/logs_settings.js
 * Vanilla JS controller for Activity Logs (#logsRoot) and Organization Settings (#orgSettingsRoot).
 */

(function () {
  'use strict';

  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;

  // =========================================================================
  // 1. ACTIVITY LOGS (#logsRoot)
  // =========================================================================
  const logsRoot = document.getElementById('logsRoot');
  if (logsRoot) {
    const logsApi = logsRoot.dataset.api;
    const isAdmin = logsRoot.dataset.role === 'admin';
    let currentPage = 1;
    let searchTimer = null;

    function formatAction(a) {
      return String(a || '')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());
    }

    async function loadFilterOptions() {
      const res = await API.get(logsApi + '?resource=filters');
      if (!res.success || !res.data) return;

      const entSel = document.getElementById('logEntityFilter');
      if (entSel && Array.isArray(res.data.entity_types)) {
        entSel.innerHTML =
          '<option value="">All Entities</option>' +
          res.data.entity_types.map((t) => '<option value="' + UI.escapeHtml(t) + '">' + UI.escapeHtml(t) + '</option>').join('');
      }

      const usrSel = document.getElementById('logUserFilter');
      if (isAdmin && usrSel && Array.isArray(res.data.users)) {
        usrSel.innerHTML =
          '<option value="">All Users</option>' +
          res.data.users.map((u) => '<option value="' + Number(u.id) + '">' + UI.escapeHtml(u.full_name + ' (' + u.role + ')') + '</option>').join('');
      }
    }

    async function loadLogs() {
      const container = document.getElementById('logsTableContainer');
      if (!container) return;
      UI.renderState(container, { type: 'loading', message: 'Loading activity logs...' });

      const qs = new URLSearchParams({
        resource: 'list',
        search: document.getElementById('logSearch')?.value.trim() || '',
        entity_type: document.getElementById('logEntityFilter')?.value || '',
        from_date: document.getElementById('logFromDate')?.value || '',
        to_date: document.getElementById('logToDate')?.value || '',
        page: String(currentPage),
        per_page: '20',
      });
      if (isAdmin) {
        const uid = document.getElementById('logUserFilter')?.value || '';
        if (uid) qs.set('user_id', uid);
      }

      const res = await API.get(logsApi + '?' + qs.toString());
      if (!res.success || !res.data) {
        UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load activity logs.' });
        return;
      }

      const d = res.data;
      const rows = d.items || [];
      if (rows.length === 0) {
        UI.renderState(container, { type: 'empty', title: 'No matching activity records', message: 'Adjust search or date filters to inspect historical events.' });
        return;
      }

      container.innerHTML =
        '<div class="table-wrap"><table class="data-table"><thead><tr>' +
        '<th>Timestamp</th><th>Action</th><th>Entity</th>' +
        (isAdmin ? '<th>Actor</th><th>IP Address</th><th>Details</th>' : '<th>IP Address</th>') +
        '</tr></thead><tbody>' +
        rows
          .map((r) => {
            const payloadAttr = isAdmin
              ? UI.escapeHtml(JSON.stringify({ old: r.old_values, new: r.new_values, action: r.action }))
              : '';
            return (
              '<tr>' +
              '<td style="white-space:nowrap; font-size:0.8rem;">' + UI.escapeHtml(r.created_at) + '</td>' +
              '<td><strong>' + UI.escapeHtml(formatAction(r.action)) + '</strong></td>' +
              '<td><code>' + UI.escapeHtml(r.entity_type) + (r.entity_id ? ' #' + Number(r.entity_id) : '') + '</code></td>' +
              (isAdmin
                ? '<td>' + UI.escapeHtml(r.actor_name || 'System') + '</td>' +
                  '<td><code>' + UI.escapeHtml(r.ip_address || '—') + '</code></td>' +
                  '<td><button type="button" class="btn btn-secondary btn-sm js-log-diff" data-diff=\'' + payloadAttr + '\'>Inspect</button></td>'
                : '<td><code>' + UI.escapeHtml(r.ip_address || '—') + '</code></td>') +
              '</tr>'
            );
          })
          .join('') +
        '</tbody></table></div>' +
        '<div class="pagination-bar">' +
        '<span class="text-muted">Page ' + d.page + ' of ' + d.total_pages + ' (' + d.total + ' events)</span>' +
        '<div style="display:flex; gap:0.4rem;">' +
        '<button type="button" class="btn btn-secondary btn-sm js-log-page" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>Previous</button>' +
        '<button type="button" class="btn btn-secondary btn-sm js-log-page" data-page="' + (d.page + 1) + '"' + (d.page >= d.total_pages ? ' disabled' : '') + '>Next</button>' +
        '</div></div>';
    }

    document.getElementById('logSearch')?.addEventListener('input', () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        currentPage = 1;
        loadLogs();
      }, 250);
    });

    ['logUserFilter', 'logEntityFilter', 'logFromDate', 'logToDate'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', () => {
        currentPage = 1;
        loadLogs();
      });
    });

    logsRoot.addEventListener('click', (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      if (btn.classList.contains('js-log-page')) {
        currentPage = Math.max(1, Number(btn.dataset.page || 1));
        loadLogs();
      } else if (btn.classList.contains('js-log-diff')) {
        const info = JSON.parse(btn.dataset.diff || '{}');
        const fmt = (raw) => {
          if (!raw) return '—';
          try {
            const parsed = typeof raw === 'string' ? JSON.parse(raw) : raw;
            return JSON.stringify(parsed, null, 2);
          } catch (err) {
            return String(raw);
          }
        };
        UI.openModal({
          title: 'Audit Snapshot — ' + formatAction(info.action || ''),
          wide: true,
          bodyHtml:
            '<div class="form-grid-2">' +
            '<div><strong style="font-size:0.85rem;">Previous Values</strong><pre style="background:var(--color-surface-alt); padding:0.75rem; border-radius:6px; overflow:auto; font-size:0.78rem;">' +
            UI.escapeHtml(fmt(info.old)) + '</pre></div>' +
            '<div><strong style="font-size:0.85rem;">New Values</strong><pre style="background:var(--color-surface-alt); padding:0.75rem; border-radius:6px; overflow:auto; font-size:0.78rem;">' +
            UI.escapeHtml(fmt(info.new)) + '</pre></div></div>',
          actions: [{ label: 'Close', className: 'btn btn-secondary', onClick: (c) => c() }],
        });
      }
    });

    loadFilterOptions();
    loadLogs();
  }

  // =========================================================================
  // 2. ORGANIZATION PROFILE SETTINGS (#orgSettingsRoot)
  // =========================================================================
  const orgRoot = document.getElementById('orgSettingsRoot');
  if (orgRoot) {
    const settingsApi = orgRoot.dataset.api;
    const form = document.getElementById('orgSettingsForm');
    const alertBox = document.getElementById('orgSettingsAlert');

    async function loadOrgSettings() {
      const res = await API.get(settingsApi);
      if (!res.success || !res.data) {
        UI.toast(res.error || 'Could not load organization settings.', 'error');
        return;
      }
      const d = res.data;
      document.getElementById('orgName').value = d.name || '';
      document.getElementById('orgBtype').value = d.business_type || '';
      document.getElementById('orgEmail').value = d.email || '';
      document.getElementById('orgPhone').value = d.phone || '';
      document.getElementById('orgRegNo').value = d.registration_no || '';
      document.getElementById('orgThemeDef').value = d.theme_default || 'light';
      document.getElementById('orgCurCode').value = d.currency_code || 'INR';
      document.getElementById('orgCurSym').value = d.currency_symbol || '₹';
      document.getElementById('orgAddress').value = d.address || '';
    }

    form?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = form.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;

      try {
        const payload = {
          action: 'update_org',
          name: document.getElementById('orgName').value.trim(),
          business_type: document.getElementById('orgBtype').value.trim(),
          email: document.getElementById('orgEmail').value.trim(),
          phone: document.getElementById('orgPhone').value.trim(),
          registration_no: document.getElementById('orgRegNo').value.trim(),
          theme_default: document.getElementById('orgThemeDef').value,
          currency_code: document.getElementById('orgCurCode').value.trim().toUpperCase(),
          currency_symbol: document.getElementById('orgCurSym').value.trim(),
          address: document.getElementById('orgAddress').value.trim(),
        };
        const res = await API.post(settingsApi, payload);
        if (alertBox) {
          alertBox.textContent = res.success ? res.message : (res.error || 'Could not update settings.');
          alertBox.className = 'alert-banner is-visible ' + (res.success ? 'success' : 'error');
        }
        UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
      } finally {
        if (btn) btn.disabled = false;
      }
    });

    loadOrgSettings();
  }
})();
