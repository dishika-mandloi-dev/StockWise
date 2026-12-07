/**
 * assets/js/staff.js
 * Admin-only Staff directory controller using StockWiseAPI + StockWiseUI (modals, toasts, states).
 */

(function () {
  'use strict';

  const container = document.getElementById('staffDirectoryContainer');
  const createForm = document.getElementById('createStaffForm');
  const alertBox = document.getElementById('staffAlert');
  const totalBadge = document.getElementById('staffTotalBadge');
  if (!container || !createForm) return;

  const apiUrl = createForm.dataset.api;
  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;

  function showInlineAlert(msg, type) {
    if (!alertBox) return;
    alertBox.textContent = msg;
    alertBox.className = 'alert-banner is-visible ' + (type || 'error');
  }

  async function loadStaff() {
    UI.renderState(container, { type: 'loading', message: 'Loading staff accounts...' });

    try {
      const json = await API.get(apiUrl);
      if (!json.success) {
        UI.renderState(container, {
          type: 'error',
          title: 'Could not load staff',
          message: json.error || 'Error fetching staff directory.',
        });
        return;
      }

      const rows = json.data || [];
      if (totalBadge) totalBadge.textContent = String(rows.length);

      if (rows.length === 0) {
        UI.renderState(container, {
          type: 'empty',
          title: 'No staff accounts yet',
          message: 'Use the form above to add your first employee account.',
        });
        return;
      }

      container.innerHTML =
        '<div class="table-wrap"><table class="data-table"><thead><tr>' +
        '<th>Full Name</th><th>Email</th><th>Phone</th><th>Status</th><th>Last Login</th><th>Actions</th>' +
        '</tr></thead><tbody id="staffTableBody">' +
        rows
          .map((u) => {
            const isActive = u.status === 'active';
            const nextStatus = isActive ? 'inactive' : 'active';
            const toggleLabel = isActive ? 'Deactivate' : 'Activate';
            const badgeClass = isActive ? 'badge-success' : 'badge-danger';

            return (
              '<tr data-filter-item>' +
              '<td><strong>' + UI.escapeHtml(u.full_name) + '</strong></td>' +
              '<td>' + UI.escapeHtml(u.email) + '</td>' +
              '<td>' + UI.escapeHtml(u.phone || '—') + '</td>' +
              '<td><span class="badge ' + badgeClass + '">' + UI.escapeHtml(u.status) + '</span></td>' +
              '<td>' + UI.escapeHtml(u.last_login_at || 'Never') + '</td>' +
              '<td style="display:flex; gap:0.4rem; flex-wrap:wrap;">' +
              '<button type="button" class="btn btn-secondary btn-sm js-edit-staff" data-id="' + Number(u.id) + '" data-name="' + UI.escapeHtml(u.full_name) + '" data-phone="' + UI.escapeHtml(u.phone || '') + '">Edit</button>' +
              '<button type="button" class="btn btn-secondary btn-sm js-toggle-status" data-id="' + Number(u.id) + '" data-name="' + UI.escapeHtml(u.full_name) + '" data-status="' + nextStatus + '">' + toggleLabel + '</button>' +
              '<button type="button" class="btn btn-secondary btn-sm js-reset-pass" data-id="' + Number(u.id) + '" data-name="' + UI.escapeHtml(u.full_name) + '">Reset Password</button>' +
              '</td></tr>'
            );
          })
          .join('') +
        '</tbody></table></div>';
    } catch (err) {
      UI.renderState(container, {
        type: 'error',
        title: 'Network Error',
        message: 'Unable to reach staff endpoint.',
      });
    }
  }

  // Quick filter support
  const searchInput = document.getElementById('topbarSearchInput');
  if (searchInput) {
    searchInput.addEventListener('input', () => {
      const term = searchInput.value.trim().toLowerCase();
      container.querySelectorAll('[data-filter-item]').forEach((row) => {
        row.style.display = term === '' || row.textContent.toLowerCase().includes(term) ? '' : 'none';
      });
    });
  }

  createForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(createForm).entries());
    data.action = 'create';

    const res = await API.post(apiUrl, data);
    if (res.success) {
      showInlineAlert(res.message, 'success');
      UI.toast(res.message, 'success');
      createForm.reset();
      await loadStaff();
    } else {
      showInlineAlert(res.error || 'Could not create staff.', 'error');
      UI.toast(res.error || 'Could not create staff.', 'error');
    }
  });

  container.addEventListener('click', async (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;
    const staffId = Number(btn.dataset.id);
    const staffName = btn.dataset.name || 'Staff';

    if (btn.classList.contains('js-toggle-status')) {
      const status = btn.dataset.status;
      const ok = await UI.confirmDialog({
        title: (status === 'inactive' ? 'Deactivate' : 'Activate') + ' Staff Account',
        message: 'Are you sure you want to set ' + staffName + ' as ' + status + '?',
        confirmText: status === 'inactive' ? 'Deactivate' : 'Activate',
        danger: status === 'inactive',
      });
      if (!ok) return;

      const res = await API.post(apiUrl, { action: 'toggle_status', staff_id: staffId, status });
      UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
      if (res.success) await loadStaff();
    } else if (btn.classList.contains('js-edit-staff')) {
      UI.openModal({
        title: 'Edit Staff Details',
        bodyHtml:
          '<form id="modalEditStaffForm">' +
          '<div class="form-field"><label for="editStaffName">Full Name *</label>' +
          '<input type="text" id="editStaffName" required maxlength="120" value="' + UI.escapeHtml(btn.dataset.name || '') + '"></div>' +
          '<div class="form-field"><label for="editStaffPhone">Phone</label>' +
          '<input type="text" id="editStaffPhone" maxlength="30" value="' + UI.escapeHtml(btn.dataset.phone || '') + '"></div>' +
          '</form>',
        actions: [
          { label: 'Cancel', className: 'btn btn-secondary', onClick: (close) => close() },
          {
            label: 'Save Changes',
            className: 'btn btn-primary',
            onClick: async (close) => {
              const nameVal = document.getElementById('editStaffName').value.trim();
              const phoneVal = document.getElementById('editStaffPhone').value.trim();
              if (!nameVal) {
                UI.toast('Full name is required.', 'error');
                return;
              }
              const res = await API.post(apiUrl, {
                action: 'update',
                staff_id: staffId,
                full_name: nameVal,
                phone: phoneVal,
              });
              UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
              if (res.success) {
                close();
                await loadStaff();
              }
            },
          },
        ],
      });
    } else if (btn.classList.contains('js-reset-pass')) {
      UI.openModal({
        title: 'Reset Password — ' + staffName,
        bodyHtml:
          '<div class="form-field"><label for="resetStaffPass">New Password (min 8 chars) *</label>' +
          '<input type="password" id="resetStaffPass" minlength="8" autocomplete="new-password" placeholder="Enter new password"></div>',
        actions: [
          { label: 'Cancel', className: 'btn btn-secondary', onClick: (close) => close() },
          {
            label: 'Reset Password',
            className: 'btn btn-primary',
            onClick: async (close) => {
              const passVal = document.getElementById('resetStaffPass').value;
              if (passVal.length < 8) {
                UI.toast('Password must be at least 8 characters.', 'error');
                return;
              }
              const res = await API.post(apiUrl, {
                action: 'reset_password',
                staff_id: staffId,
                new_password: passVal,
              });
              UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
              if (res.success) close();
            },
          },
        ],
      });
    }
  });

  loadStaff();
})();
