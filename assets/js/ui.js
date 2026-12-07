/**
 * assets/js/ui.js
 * Reusable UI controller: sidebar collapse/drawer, dropdowns, theme toggle,
 * accessible modal dialogs, confirmation dialogs, toast notifications, and state templates.
 */

(function (global) {
  'use strict';

  const shell = document.getElementById('appShell');
  const mobileMenuBtn = document.getElementById('mobileMenuBtn');
  const desktopCollapseBtn = document.getElementById('desktopCollapseBtn');
  const sidebarBackdrop = document.getElementById('sidebarBackdrop');
  const themeToggleBtn = document.getElementById('themeToggleBtn');
  const notifToggleBtn = document.getElementById('notifToggleBtn');
  const notifPanel = document.getElementById('notifPanel');
  const profileToggleBtn = document.getElementById('profileToggleBtn');
  const profilePanel = document.getElementById('profilePanel');

  const modalBackdrop = document.getElementById('swModalBackdrop');
  const modalTitle = document.getElementById('swModalTitle');
  const modalBody = document.getElementById('swModalBody');
  const modalFooter = document.getElementById('swModalFooter');
  const modalCloseBtn = document.getElementById('swModalCloseBtn');
  const toastContainer = document.getElementById('swToastContainer');

  let lastFocusedElement = null;

  function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
  }

  // 1. Sidebar Collapse (Desktop) & Drawer (Mobile/Tablet)
  if (shell) {
    const savedCollapsed = localStorage.getItem('sw_sidebar_collapsed') === '1';
    if (savedCollapsed) {
      shell.classList.add('sidebar-collapsed');
      if (desktopCollapseBtn) desktopCollapseBtn.setAttribute('aria-expanded', 'false');
    }

    if (desktopCollapseBtn) {
      desktopCollapseBtn.addEventListener('click', () => {
        const collapsed = shell.classList.toggle('sidebar-collapsed');
        desktopCollapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        localStorage.setItem('sw_sidebar_collapsed', collapsed ? '1' : '0');
      });
    }

    function setMobileSidebar(open) {
      shell.classList.toggle('mobile-sidebar-open', open);
      if (mobileMenuBtn) mobileMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (mobileMenuBtn) {
      mobileMenuBtn.addEventListener('click', () => {
        setMobileSidebar(!shell.classList.contains('mobile-sidebar-open'));
      });
    }

    if (sidebarBackdrop) {
      sidebarBackdrop.addEventListener('click', () => setMobileSidebar(false));
    }
  }

  // 2. Light / Dark Theme Toggle (OS match + DB Persistence)
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('sw_theme', theme);
  }

  const storedTheme = localStorage.getItem('sw_theme');
  const serverThemePref = document.documentElement.getAttribute('data-theme-pref');
  if (serverThemePref === 'light' || serverThemePref === 'dark') {
    applyTheme(serverThemePref);
  } else if (serverThemePref === 'system') {
    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    applyTheme(prefersDark ? 'dark' : 'light');
  } else if (storedTheme === 'light' || storedTheme === 'dark') {
    applyTheme(storedTheme);
  }

  if (themeToggleBtn) {
    themeToggleBtn.addEventListener('click', () => {
      const current = document.documentElement.getAttribute('data-theme') || 'light';
      const next = current === 'dark' ? 'light' : 'dark';
      applyTheme(next);
      document.documentElement.setAttribute('data-theme-pref', next);
      toast('Switched to ' + next + ' theme', 'info');

      const themeApi = themeToggleBtn.dataset.themeApi;
      if (themeApi && global.StockWiseAPI) {
        global.StockWiseAPI.post(themeApi, { action: 'save_theme', theme: next }).catch(() => {});
      }
    });
  }

  // Global Topbar Search (filters visible table rows & feed items across all modules)
  const topbarSearchInput = document.getElementById('topbarSearchInput');
  if (topbarSearchInput) {
    let topbarTimer = null;
    topbarSearchInput.addEventListener('input', () => {
      clearTimeout(topbarTimer);
      topbarTimer = setTimeout(() => {
        const term = topbarSearchInput.value.trim().toLowerCase();
        document.querySelectorAll('.data-table tbody tr, [data-filter-item]').forEach((el) => {
          const match = term === '' || el.textContent.toLowerCase().includes(term);
          el.style.display = match ? '' : 'none';
        });
      }, 120);
    });
  }

  // 3. Accessible Dropdown Menus
  function closeAllDropdowns() {
    if (notifPanel) notifPanel.classList.remove('is-open');
    if (profilePanel) profilePanel.classList.remove('is-open');
    if (notifToggleBtn) notifToggleBtn.setAttribute('aria-expanded', 'false');
    if (profileToggleBtn) profileToggleBtn.setAttribute('aria-expanded', 'false');
  }

  function bindDropdown(btn, panel, otherBtn, otherPanel) {
    if (!btn || !panel) return;
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const willOpen = !panel.classList.contains('is-open');
      if (otherPanel) otherPanel.classList.remove('is-open');
      if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
      panel.classList.toggle('is-open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
  }

  bindDropdown(notifToggleBtn, notifPanel, profileToggleBtn, profilePanel);
  bindDropdown(profileToggleBtn, profilePanel, notifToggleBtn, notifPanel);

  document.addEventListener('click', (e) => {
    if (notifPanel && !notifPanel.contains(e.target) && e.target !== notifToggleBtn) {
      notifPanel.classList.remove('is-open');
      if (notifToggleBtn) notifToggleBtn.setAttribute('aria-expanded', 'false');
    }
    if (profilePanel && !profilePanel.contains(e.target) && e.target !== profileToggleBtn) {
      profilePanel.classList.remove('is-open');
      if (profileToggleBtn) profileToggleBtn.setAttribute('aria-expanded', 'false');
    }
  });

  // 4. Toast Notifications
  function toast(message, type) {
    if (!toastContainer) return;
    const item = document.createElement('div');
    item.className = 'toast ' + (type || 'info');
    item.setAttribute('role', 'status');

    const textSpan = document.createElement('span');
    textSpan.textContent = message;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-ghost btn-sm';
    closeBtn.setAttribute('aria-label', 'Dismiss notification');
    closeBtn.textContent = '×';
    closeBtn.style.padding = '0 6px';
    closeBtn.addEventListener('click', () => item.remove());

    item.appendChild(textSpan);
    item.appendChild(closeBtn);
    toastContainer.appendChild(item);

    setTimeout(() => {
      if (item.parentNode) item.remove();
    }, 4200);
  }

  // 5. Reusable Modal & Confirmation Dialog
  function closeModal() {
    if (!modalBackdrop) return;
    modalBackdrop.classList.remove('is-open');
    modalBackdrop.setAttribute('aria-hidden', 'true');
    if (modalBody) modalBody.innerHTML = '';
    if (modalFooter) modalFooter.innerHTML = '';
    if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
      lastFocusedElement.focus();
    }
  }

  function openModal(options) {
    if (!modalBackdrop) return;
    lastFocusedElement = document.activeElement;
    const dialogEl = modalBackdrop.querySelector('.modal-dialog');
    if (dialogEl) dialogEl.classList.toggle('modal-wide', Boolean(options.wide));
    modalTitle.textContent = options.title || 'Dialog';
    modalBody.innerHTML = options.bodyHtml || '';
    modalFooter.innerHTML = '';

    if (Array.isArray(options.actions)) {
      options.actions.forEach((act) => {
        const btn = document.createElement('button');
        btn.type = act.type || 'button';
        btn.className = act.className || 'btn btn-secondary';
        btn.textContent = act.label || 'OK';
        btn.addEventListener('click', () => {
          if (typeof act.onClick === 'function') act.onClick(closeModal);
        });
        modalFooter.appendChild(btn);
      });
    }

    modalBackdrop.classList.add('is-open');
    modalBackdrop.setAttribute('aria-hidden', 'false');
    if (modalCloseBtn) modalCloseBtn.focus();
  }

  function confirmDialog(options) {
    return new Promise((resolve) => {
      openModal({
        title: options.title || 'Confirm Action',
        bodyHtml: '<p style="margin:0;">' + escapeHtml(options.message || 'Are you sure?') + '</p>',
        actions: [
          {
            label: options.cancelText || 'Cancel',
            className: 'btn btn-secondary',
            onClick: (close) => {
              close();
              resolve(false);
            },
          },
          {
            label: options.confirmText || 'Confirm',
            className: options.danger ? 'btn btn-danger' : 'btn btn-primary',
            onClick: (close) => {
              close();
              resolve(true);
            },
          },
        ],
      });
    });
  }

  if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
  if (modalBackdrop) {
    modalBackdrop.addEventListener('click', (e) => {
      if (e.target === modalBackdrop) closeModal();
    });
  }

  // Global Escape Key Handler
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    closeAllDropdowns();
    closeModal();
    if (shell && shell.classList.contains('mobile-sidebar-open')) {
      shell.classList.remove('mobile-sidebar-open');
      if (mobileMenuBtn) mobileMenuBtn.setAttribute('aria-expanded', 'false');
    }
  });

  // 6. Reusable Loading / Empty / Error State Helper
  function renderState(container, cfg) {
    if (!container) return;
    const type = cfg.type || 'empty';
    const title = escapeHtml(cfg.title || '');
    const msg = escapeHtml(cfg.message || '');

    if (type === 'loading') {
      container.innerHTML =
        '<div class="ui-state"><div class="spinner" aria-hidden="true"></div>' +
        '<div>' + (msg || 'Loading data...') + '</div></div>';
      return;
    }

    const badge = type === 'error' ? 'badge-danger' : 'badge-neutral';
    const label = type === 'error' ? 'Error' : 'Empty';
    container.innerHTML =
      '<div class="ui-state">' +
      '<span class="badge ' + badge + '" style="margin-bottom:0.5rem;">' + label + '</span>' +
      (title ? '<h3 style="font-size:0.98rem; margin-bottom:0.25rem;">' + title + '</h3>' : '') +
      '<p style="margin:0; font-size:0.86rem;">' + msg + '</p>' +
      (cfg.actionHtml ? '<div style="margin-top:0.85rem;">' + cfg.actionHtml + '</div>' : '') +
      '</div>';
  }

  // 7. Global Header Notification Bell Sync & Mark Read
  function refreshTopbarNotifications(payload) {
    const listEl = document.getElementById('notifListBody');
    const countBadge = document.getElementById('notifCountBadge');
    const dot = document.getElementById('notifDot');
    if (!listEl || !payload) return;

    const rows = Array.isArray(payload.items) ? payload.items : [];
    const unreadCount = Number(payload.unread_count ?? rows.filter((n) => Number(n.is_read) === 0).length);

    if (countBadge) countBadge.textContent = String(unreadCount);
    if (dot) dot.classList.toggle('is-visible', unreadCount > 0);

    if (rows.length === 0) {
      renderState(listEl, {
        type: 'empty',
        title: 'All clear',
        message: 'No active rule-based alerts for your role.',
      });
      return;
    }

    listEl.innerHTML = rows
      .slice(0, 8)
      .map((n) => {
        const badgeCls =
          n.severity === 'critical' ? 'badge-danger' : n.severity === 'warning' ? 'badge-warn' : 'badge-info';
        const isRead = Number(n.is_read) === 1;
        return (
          '<div class="feed-item" style="padding:0.65rem 0.75rem;' + (isRead ? 'opacity:0.65;' : '') + '">' +
          '<div><strong style="display:block;">' + escapeHtml(n.title) + '</strong>' +
          '<span class="text-muted" style="font-size:0.78rem;">' + escapeHtml(n.message) + '</span></div>' +
          '<span class="badge ' + badgeCls + '">' + escapeHtml(n.severity) + '</span>' +
          '</div>'
        );
      })
      .join('');
  }

  const notifAnchor = document.getElementById('notifCenterAnchor');
  if (notifAnchor && global.StockWiseAPI) {
    const nApi = notifAnchor.dataset.notifApi;
    if (nApi) {
      global.StockWiseAPI.get(nApi + '?resource=notifications&sync=1&limit=12')
        .then((res) => {
          if (res.success && res.data) {
            refreshTopbarNotifications(res.data);
          } else {
            const listEl = document.getElementById('notifListBody');
            if (listEl && listEl.textContent.includes('Loading alerts')) {
              renderState(listEl, {
                type: 'error',
                title: 'Alerts unavailable',
                message: res.error || 'Could not load notifications right now.',
              });
            }
          }
        })
        .catch(() => {});
    }
  }

  global.StockWiseUI = {
    escapeHtml,
    toast,
    openModal,
    closeModal,
    confirmDialog,
    renderState,
    refreshTopbarNotifications,
  };
})(window);
