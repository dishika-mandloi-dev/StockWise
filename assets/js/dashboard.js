/**
 * assets/js/dashboard.js
 * Fetches real MySQL metrics from api/dashboard.php and renders role-specific dashboards.
 * Displays honest empty states where later-phase modules have no records yet.
 */

(function () {
  'use strict';

  const root = document.getElementById('dashboardRoot');
  if (!root) return;

  const apiUrl = root.dataset.api;
  const UI = window.StockWiseUI;
  const API = window.StockWiseAPI;

  function formatMoney(symbol, amount) {
    const num = Number(amount || 0);
    return symbol + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function formatNumber(val) {
    return Number(val || 0).toLocaleString('en-IN');
  }

  function formatActionLabel(action) {
    return String(action || '')
      .replace(/_/g, ' ')
      .replace(/\b\w/g, (c) => c.toUpperCase());
  }

  function renderNotifications(notifications, unreadCount) {
    if (UI.refreshTopbarNotifications) {
      UI.refreshTopbarNotifications({
        items: Array.isArray(notifications) ? notifications : [],
        unread_count: unreadCount,
      });
      return;
    }
  }

  function renderActivity(listEl, activities, isAdmin) {
    if (!listEl) return;
    const rows = Array.isArray(activities) ? activities : [];
    if (rows.length === 0) {
      UI.renderState(listEl, {
        type: 'empty',
        title: 'No recorded activity yet',
        message: 'Actions such as login, registration, and staff updates appear here automatically.',
      });
      return;
    }

    listEl.innerHTML =
      '<ul class="feed-list">' +
      rows
        .map((a) => {
          const actor = isAdmin && a.actor_name ? ' by ' + UI.escapeHtml(a.actor_name) : '';
          return (
            '<li class="feed-item" data-filter-item>' +
            '<div>' +
            '<strong>' + UI.escapeHtml(formatActionLabel(a.action)) + '</strong>' +
            '<div class="text-muted" style="font-size:0.78rem;">' +
            UI.escapeHtml(a.entity_type) + (a.entity_id ? ' #' + Number(a.entity_id) : '') + actor +
            '</div>' +
            '</div>' +
            '<span class="text-muted" style="font-size:0.75rem; white-space:nowrap;">' +
            UI.escapeHtml(a.created_at) +
            '</span>' +
            '</li>'
          );
        })
        .join('') +
      '</ul>';
  }

  function setKpiText(id, text) {
    const el = document.getElementById(id);
    if (el) el.textContent = text;
  }

  function renderAssignedAssets(rows) {
    const el = document.getElementById('staffAssignedAssetsBody');
    if (!el) return;
    if (!rows || rows.length === 0) {
      UI.renderState(el, {
        type: 'empty',
        title: 'No assets assigned to you',
        message: 'When an Admin assigns physical assets to your account, they will appear here.',
      });
      return;
    }

    el.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Code</th><th>Asset Name</th><th>Condition</th><th>Location</th>' +
      '</tr></thead><tbody>' +
      rows
        .map(
          (r) =>
            '<tr data-filter-item><td><code>' + UI.escapeHtml(r.asset_code) + '</code></td>' +
            '<td>' + UI.escapeHtml(r.name) + '</td>' +
            '<td><span class="badge badge-info">' + UI.escapeHtml(r.asset_condition) + '</span></td>' +
            '<td>' + UI.escapeHtml(r.location || '—') + '</td></tr>'
        )
        .join('') +
      '</tbody></table></div>';
  }

  // Global #topbarSearchInput handling lives in assets/js/ui.js for all modules.

  let hasLoadedDashboard = false;

  async function loadDashboard() {
    const activityContainer = document.getElementById('recentActivityBody');
    if (activityContainer && !hasLoadedDashboard) {
      UI.renderState(activityContainer, { type: 'loading', message: 'Loading database metrics...' });
    }

    try {
      const res = await API.get(apiUrl);
      if (!res.success || !res.data) {
        if (activityContainer && !hasLoadedDashboard) {
          UI.renderState(activityContainer, {
            type: 'error',
            title: 'Could not load dashboard',
            message: res.error || 'Database metrics unavailable.',
          });
        }
        UI.toast(res.error || 'Failed to load dashboard data.', 'error');
        return;
      }

      hasLoadedDashboard = true;
      const d = res.data;
      const k = d.kpis || {};
      const cur = d.currency_symbol || '₹';

      if (d.role === 'admin') {
        setKpiText('kpiTotalProducts', formatNumber(k.total_products));
        setKpiText('kpiStockUnits', formatNumber(k.total_stock_units) + ' units');
        setKpiText('kpiInventoryValue', formatMoney(cur, k.total_inventory_value));
        setKpiText('kpiMonthlySales', formatMoney(cur, k.monthly_sales));
        setKpiText('kpiTodaySales', 'Today: ' + formatMoney(cur, k.today_sales));
        setKpiText('kpiGrossProfit', formatMoney(cur, k.monthly_gross_profit));
        setKpiText('kpiLowOutStock', formatNumber(k.low_stock_count) + ' / ' + formatNumber(k.out_of_stock_count));
        setKpiText('kpiExpiring', formatNumber(k.expiring_count) + ' expiring batches');
        setKpiText('kpiAssets', formatNumber(k.total_assets));
        setKpiText('kpiMaint', formatNumber(k.assets_under_maintenance) + ' in maintenance');
        setKpiText('kpiActiveStaff', formatNumber(k.active_staff));
        setKpiText('kpiTotalUsers', formatNumber(k.total_users) + ' total users');
        setKpiText('kpiPurchasesHint', 'Purchases: ' + formatMoney(cur, k.monthly_purchases) + ' · Dues: ' + formatMoney(cur, k.pending_supplier_dues));
        renderActivity(activityContainer, d.recent_activity, true);
      } else {
        setKpiText('kpiStaffTodaySales', formatMoney(cur, k.today_sales_total));
        setKpiText('kpiStaffSalesCount', formatNumber(k.today_sales_count) + ' invoices today');
        setKpiText('kpiStaffStockInOut', formatNumber(k.stock_received_today) + ' / ' + formatNumber(k.stock_dispatched_today));
        setKpiText('kpiStaffAssignedAssets', formatNumber(k.assigned_assets_count));
        setKpiText('kpiStaffOpenIssues', formatNumber(k.open_reported_issues) + ' open reported issues');
        setKpiText('kpiStaffStockAlerts', formatNumber(k.low_stock_count) + ' low · ' + formatNumber(k.out_of_stock_count) + ' out');
        renderAssignedAssets(d.assigned_assets);
        renderActivity(activityContainer, d.recent_activity, false);
      }

      renderNotifications(d.notifications, d.unread_alerts);
    } catch (err) {
      if (activityContainer) {
        UI.renderState(activityContainer, {
          type: 'error',
          title: 'Network Error',
          message: 'Unable to reach dashboard API.',
        });
      }
      UI.toast('Network error loading dashboard.', 'error');
    }
  }

  loadDashboard();
})();
