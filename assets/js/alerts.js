/**
 * assets/js/alerts.js
 * Vanilla JS controller for the Smart Alerts & Notification Center (#alertsRoot).
 */

(function () {
  'use strict';

  const root = document.getElementById('alertsRoot');
  if (!root) return;

  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;
  const alertsApi = root.dataset.api;
  const isAdmin = root.dataset.role === 'admin';

  let currencySymbol = '₹';
  let overviewData = null;

  function money(v) {
    return currencySymbol + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function sevBadge(sev) {
    const cls = sev === 'critical' ? 'badge-danger' : sev === 'warning' ? 'badge-warn' : 'badge-info';
    return '<span class="badge ' + cls + '">' + UI.escapeHtml(sev) + '</span>';
  }

  async function loadNotifications() {
    const container = document.getElementById('notifCenterContainer');
    if (!container) return;
    UI.renderState(container, { type: 'loading', message: 'Loading notifications...' });

    const qs = new URLSearchParams({
      resource: 'notifications',
      sync: '1',
      read_state: document.getElementById('notifReadFilter')?.value || '',
      severity: document.getElementById('notifSevFilter')?.value || '',
      limit: '60',
    });

    const res = await API.get(alertsApi + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.renderState(container, { type: 'error', title: 'Error', message: res.error || 'Could not load notifications.' });
      return;
    }

    const items = res.data.items || [];
    const unread = Number(res.data.unread_count || 0);
    document.getElementById('alUnreadCount').textContent = String(unread);
    if (UI.refreshTopbarNotifications) UI.refreshTopbarNotifications(res.data);

    if (items.length === 0) {
      UI.renderState(container, { type: 'empty', title: 'No matching notifications', message: 'All rule checks are clear or filtered out.' });
      return;
    }

    container.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Severity</th><th>Alert</th><th>Type</th><th>Time</th><th>State</th><th>Action</th>' +
      '</tr></thead><tbody>' +
      items
        .map((n) => {
          const isRead = Number(n.is_read) === 1;
          const toggleText = isRead ? 'Mark Unread' : 'Mark Read';
          const nextState = isRead ? 0 : 1;
          return (
            '<tr style="' + (isRead ? 'opacity:0.72;' : '') + '">' +
            '<td>' + sevBadge(n.severity) + '</td>' +
            '<td><strong>' + UI.escapeHtml(n.title) + '</strong><div class="text-muted" style="font-size:0.78rem;">' + UI.escapeHtml(n.message) + '</div></td>' +
            '<td><code>' + UI.escapeHtml(n.alert_type) + '</code></td>' +
            '<td style="white-space:nowrap; font-size:0.8rem;">' + UI.escapeHtml(n.created_at) + '</td>' +
            '<td>' + (isRead ? '<span class="badge badge-neutral">Read</span>' : '<span class="badge badge-info">Unread</span>') + '</td>' +
            '<td><button type="button" class="btn btn-secondary btn-sm js-notif-toggle" data-id="' + Number(n.id) + '" data-next="' + nextState + '">' + toggleText + '</button></td>' +
            '</tr>'
          );
        })
        .join('') +
      '</tbody></table></div>';
  }

  function renderStockAndExpiry(d) {
    const el = document.getElementById('stockAlertsContainer');
    if (!el) return;

    const out = d.out_of_stock || [];
    const low = d.low_stock || [];
    const expd = d.expired_batches || [];
    const expg = d.expiring_batches || [];

    let html = '<h3 style="font-size:0.95rem; margin-bottom:0.5rem;">Out of Stock &amp; Low Stock (' + (out.length + low.length) + ')</h3>';
    if (out.length === 0 && low.length === 0) {
      html += '<p class="text-muted">All active products are above their minimum stock threshold.</p>';
    } else {
      html +=
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>Current Stock</th><th>Min Threshold</th><th>Status</th></tr></thead><tbody>' +
        out
          .map(
            (x) =>
              '<tr><td><code>' + UI.escapeHtml(x.sku) + '</code></td><td><strong>' + UI.escapeHtml(x.product_name) + '</strong></td>' +
              '<td>0 ' + UI.escapeHtml(x.unit_of_measure) + '</td><td>' + x.min_stock_threshold + '</td><td><span class="badge badge-danger">Out of Stock</span></td></tr>'
          )
          .join('') +
        low
          .map(
            (x) =>
              '<tr><td><code>' + UI.escapeHtml(x.sku) + '</code></td><td><strong>' + UI.escapeHtml(x.product_name) + '</strong></td>' +
              '<td>' + x.current_stock + ' ' + UI.escapeHtml(x.unit_of_measure) + '</td><td>' + x.min_stock_threshold + '</td><td><span class="badge badge-warn">Low Stock</span></td></tr>'
          )
          .join('') +
        '</tbody></table></div>';
    }

    html += '<h3 style="font-size:0.95rem; margin:1.25rem 0 0.5rem;">Expired &amp; Expiring Batches (' + (expd.length + expg.length) + ')</h3>';
    if (expd.length === 0 && expg.length === 0) {
      html += '<p class="text-muted">No expired or near-expiry product batches within the configured window.</p>';
    } else {
      html +=
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>Batch</th><th>Product</th><th>Expiry Date</th><th>Qty Remaining</th><th>Status</th></tr></thead><tbody>' +
        expd
          .concat(expg)
          .map((b) => {
            const isExpired = Number(b.days_to_expiry) < 0;
            const badge = isExpired
              ? '<span class="badge badge-danger">Expired (' + Math.abs(b.days_to_expiry) + 'd ago)</span>'
              : '<span class="badge badge-warn">In ' + b.days_to_expiry + 'd</span>';
            return (
              '<tr><td><code>' + UI.escapeHtml(b.batch_number) + '</code></td><td>' + UI.escapeHtml(b.product_name) + ' (' + UI.escapeHtml(b.sku) + ')</td>' +
              '<td>' + UI.escapeHtml(b.expiry_date) + '</td><td>' + b.quantity_remaining + '</td><td>' + badge + '</td></tr>'
            );
          })
          .join('') +
        '</tbody></table></div>';
    }

    el.innerHTML = html;
  }

  function renderDeadAndOverstock(d) {
    const el = document.getElementById('deadOverContainer');
    if (!el) return;

    const dead = d.dead_stock || [];
    const over = d.overstock || [];

    let html = '<h3 style="font-size:0.95rem; margin-bottom:0.5rem;">Dead Stock (&ge; ' + d.settings.dead_stock_days + ' days idle)</h3>';
    if (dead.length === 0) {
      html += '<p class="text-muted">No dead stock detected.</p>';
    } else {
      html +=
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>Stock</th><th>Last Sale</th><th>Days Idle</th><th>Tied-up Capital</th></tr></thead><tbody>' +
        dead
          .map(
            (x) =>
              '<tr><td><code>' + UI.escapeHtml(x.sku) + '</code></td><td><strong>' + UI.escapeHtml(x.product_name) + '</strong></td>' +
              '<td>' + x.current_stock + ' ' + UI.escapeHtml(x.unit_of_measure) + '</td><td>' + UI.escapeHtml(x.last_sale_date || 'Never Sold') + '</td>' +
              '<td><span class="badge badge-warn">' + x.days_idle + 'd</span></td><td><strong>' + money(x.tied_up_capital) + '</strong></td></tr>'
          )
          .join('') +
        '</tbody></table></div>';
    }

    html += '<h3 style="font-size:0.95rem; margin:1.25rem 0 0.5rem;">Overstock (&gt; ' + d.settings.overstock_multiplier + '&times; Min Threshold)</h3>';
    if (over.length === 0) {
      html += '<p class="text-muted">No overstocked products detected.</p>';
    } else {
      html +=
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>Current</th><th>Overstock Limit</th><th>Excess Units</th><th>Excess Value</th></tr></thead><tbody>' +
        over
          .map(
            (x) =>
              '<tr><td><code>' + UI.escapeHtml(x.sku) + '</code></td><td><strong>' + UI.escapeHtml(x.product_name) + '</strong></td>' +
              '<td>' + x.current_stock + '</td><td>' + x.overstock_limit + '</td><td>' + x.excess_units + '</td><td>' + money(x.excess_value) + '</td></tr>'
          )
          .join('') +
        '</tbody></table></div>';
    }

    el.innerHTML = html;
  }

  function renderRestock(d) {
    const el = document.getElementById('restockContainer');
    if (!el) return;

    const list = d.restock_recommendations || [];
    if (list.length === 0) {
      UI.renderState(el, { type: 'empty', title: 'No restock orders recommended', message: 'Current stock + pending incoming purchases satisfy lead-time demand and safety stock.' });
      return;
    }

    el.innerHTML =
      '<div class="table-wrap"><table class="data-table"><thead><tr>' +
      '<th>Product</th><th>Available (On Hand + Incoming)</th><th>ADS / Lead / Safety</th><th>Suggested Qty</th><th>Est. Cost</th><th>Method &amp; Reliability</th>' +
      '</tr></thead><tbody>' +
      list
        .map((r) => {
          const confCls = r.confidence === 'normal' ? 'badge-success' : 'badge-warn';
          return (
            '<tr>' +
            '<td><code>' + UI.escapeHtml(r.sku) + '</code> <strong>' + UI.escapeHtml(r.product_name) + '</strong></td>' +
            '<td>' + r.available_position + ' (' + r.current_stock + ' + ' + r.pending_incoming_stock + ')</td>' +
            '<td>' + r.avg_daily_sales + '/day &bull; ' + r.lead_time_days + 'd &bull; ' + r.safety_stock + '</td>' +
            '<td><strong style="color:var(--color-primary);">' + r.suggested_purchase_qty + ' ' + UI.escapeHtml(r.unit_of_measure) + '</strong></td>' +
            '<td>' + money(r.estimated_purchase_cost) + '</td>' +
            '<td><span class="badge ' + confCls + '">' + UI.escapeHtml(r.method) + '</span><div class="text-muted" style="font-size:0.75rem;">' + UI.escapeHtml(r.reliability_note) + '</div></td>' +
            '</tr>'
          );
        })
        .join('') +
      '</tbody></table></div>';
  }

  function renderAssetAlerts(d) {
    const el = document.getElementById('assetAlertsContainer');
    if (!el) return;

    const war = d.warranty_alerts || [];
    const mnt = d.maintenance_alerts || [];

    let html = '<h3 style="font-size:0.95rem; margin-bottom:0.5rem;">Asset Warranty Expiry Alerts (' + war.length + ')</h3>';
    if (war.length === 0) {
      html += '<p class="text-muted">No active assets with expired or expiring warranties.</p>';
    } else {
      html +=
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>Code</th><th>Asset</th><th>Warranty Expiry</th><th>State</th></tr></thead><tbody>' +
        war
          .map((w) => {
            const badge = w.state === 'expired'
              ? '<span class="badge badge-danger">Expired (' + Math.abs(w.days_left) + 'd ago)</span>'
              : '<span class="badge badge-warn">Expires in ' + w.days_left + 'd</span>';
            return '<tr><td><code>' + UI.escapeHtml(w.asset_code) + '</code></td><td>' + UI.escapeHtml(w.asset_name) + '</td><td>' + UI.escapeHtml(w.warranty_expiry) + '</td><td>' + badge + '</td></tr>';
          })
          .join('') +
        '</tbody></table></div>';
    }

    html += '<h3 style="font-size:0.95rem; margin:1.25rem 0 0.5rem;">Upcoming &amp; Overdue Maintenance (' + mnt.length + ')</h3>';
    if (mnt.length === 0) {
      html += '<p class="text-muted">No upcoming or overdue maintenance schedules.</p>';
    } else {
      html +=
        '<div class="table-wrap"><table class="data-table"><thead><tr><th>Asset</th><th>Type</th><th>Due Date</th><th>Record Status</th><th>Alert</th></tr></thead><tbody>' +
        mnt
          .map((m) => {
            const badge = m.state === 'overdue'
              ? '<span class="badge badge-danger">Overdue (' + Math.abs(m.days_until_due) + 'd)</span>'
              : '<span class="badge badge-warn">Due in ' + m.days_until_due + 'd</span>';
            return '<tr><td><code>' + UI.escapeHtml(m.asset_code) + '</code> ' + UI.escapeHtml(m.asset_name) + '</td><td>' + UI.escapeHtml(m.maintenance_type) + '</td><td>' + UI.escapeHtml(m.due_date) + '</td><td>' + UI.escapeHtml(m.status) + '</td><td>' + badge + '</td></tr>';
          })
          .join('') +
        '</tbody></table></div>';
    }

    el.innerHTML = html;
  }

  function populateSettingsForm(s) {
    if (!s || !isAdmin) return;
    document.getElementById('cfgLowThresh').value = s.default_low_stock_threshold;
    document.getElementById('cfgExpiryDays').value = s.expiry_alert_days;
    document.getElementById('cfgDeadDays').value = s.dead_stock_days;
    document.getElementById('cfgOverMult').value = s.overstock_multiplier;
    document.getElementById('cfgLeadDays').value = s.default_lead_time_days;
    document.getElementById('cfgSafetyDays').value = s.safety_stock_days;
    document.getElementById('cfgWarrantyDays').value = s.warranty_alert_days;
    document.getElementById('cfgMaintDays').value = s.maintenance_alert_days;
    document.getElementById('cfgLookbackDays').value = s.restock_lookback_days;
  }

  async function loadOverview() {
    const res = await API.get(alertsApi + '?resource=overview');
    if (!res.success || !res.data) return;
    overviewData = res.data;
    const sum = overviewData.summary || {};

    if (overviewData.settings?.currency_symbol) {
      currencySymbol = overviewData.settings.currency_symbol;
    }

    document.getElementById('alLowOutCount').textContent = String((sum.out_of_stock_count || 0) + (sum.low_stock_count || 0));
    document.getElementById('alBatchExpCount').textContent = String((sum.expired_batch_count || 0) + (sum.expiring_batch_count || 0));

    if (isAdmin) {
      document.getElementById('alAdminSmartCount').textContent = String(
        (sum.restock_count || 0) + (sum.warranty_alert_count || 0) + (sum.maintenance_due_count || 0)
      );
      renderDeadAndOverstock(overviewData);
      renderRestock(overviewData);
      renderAssetAlerts(overviewData);
      populateSettingsForm(overviewData.settings);
    }

    renderStockAndExpiry(overviewData);
  }

  // Tab switching
  const tabMap = {
    inbox: 'tabPanelInbox',
    stock: 'tabPanelStockAlerts',
    deadover: 'tabPanelDeadOver',
    restock: 'tabPanelRestock',
    assets: 'tabPanelAssetAlerts',
    settings: 'tabPanelSettings',
  };

  root.querySelectorAll('.tab-btn[data-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      root.querySelectorAll('.tab-btn[data-tab]').forEach((b) => b.classList.toggle('is-active', b === btn));
      Object.entries(tabMap).forEach(([k, id]) => {
        const panel = document.getElementById(id);
        if (panel) panel.style.display = k === btn.dataset.tab ? '' : 'none';
      });
    });
  });

  document.getElementById('notifReadFilter')?.addEventListener('change', loadNotifications);
  document.getElementById('notifSevFilter')?.addEventListener('change', loadNotifications);

  document.getElementById('btnScanAlertsNow')?.addEventListener('click', async () => {
    const res = await API.post(alertsApi, { action: 'scan_now' });
    UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
    if (res.success) {
      await Promise.all([loadNotifications(), loadOverview()]);
    }
  });

  document.getElementById('btnMarkAllRead')?.addEventListener('click', async () => {
    const res = await API.post(alertsApi, { action: 'mark_all_read' });
    UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
    if (res.success) loadNotifications();
  });

  root.addEventListener('click', async (e) => {
    const btn = e.target.closest('.js-notif-toggle');
    if (!btn) return;
    const res = await API.post(alertsApi, {
      action: 'mark_read',
      notification_id: Number(btn.dataset.id),
      is_read: Number(btn.dataset.next),
    });
    if (res.success) loadNotifications();
    else UI.toast(res.error || 'Could not update notification.', 'error');
  });

  document.getElementById('alertSettingsForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await API.post(alertsApi, {
      action: 'update_settings',
      default_low_stock_threshold: document.getElementById('cfgLowThresh').value,
      expiry_alert_days: document.getElementById('cfgExpiryDays').value,
      dead_stock_days: document.getElementById('cfgDeadDays').value,
      overstock_multiplier: document.getElementById('cfgOverMult').value,
      default_lead_time_days: document.getElementById('cfgLeadDays').value,
      safety_stock_days: document.getElementById('cfgSafetyDays').value,
      warranty_alert_days: document.getElementById('cfgWarrantyDays').value,
      maintenance_alert_days: document.getElementById('cfgMaintDays').value,
      restock_lookback_days: document.getElementById('cfgLookbackDays').value,
    });
    UI.toast(res.success ? res.message : res.error, res.success ? 'success' : 'error');
    if (res.success) {
      await Promise.all([loadOverview(), loadNotifications()]);
    }
  });

  Promise.all([loadNotifications(), loadOverview()]);
})();
