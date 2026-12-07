/**
 * assets/js/analytics.js
 * Pure Vanilla JS + HTML5 <canvas> + inline <svg> interactive charts
 * and report controller for #analyticsRoot (Zero external chart libraries).
 */

(function () {
  'use strict';

  const root = document.getElementById('analyticsRoot');
  if (!root) return;

  const API = window.StockWiseAPI;
  const UI = window.StockWiseUI;
  const apiUrl = root.dataset.api;

  let currencySymbol = '₹';
  let lastReport = null;

  function money(v) {
    return currencySymbol + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function num(v) {
    return Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
  }

  function getCssVar(name, fallback) {
    const val = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return val || fallback;
  }

  // Reusable floating tooltip for Canvas hover
  const tooltip = document.createElement('div');
  tooltip.style.cssText =
    'position:fixed; z-index:9999; pointer-events:none; display:none; padding:6px 10px;' +
    'border-radius:6px; font-size:12px; line-height:1.4; background:#0f172a; color:#f8fafc;' +
    'box-shadow:0 4px 12px rgba(15,23,42,0.25); white-space:nowrap;';
  document.body.appendChild(tooltip);

  function setupCanvas(canvas, heightPx) {
    const dpr = Math.max(1, window.devicePixelRatio || 1);
    const width = Math.max(260, canvas.parentElement ? canvas.parentElement.clientWidth : 480);
    canvas.width = Math.floor(width * dpr);
    canvas.height = Math.floor(heightPx * dpr);
    canvas.style.width = width + 'px';
    canvas.style.height = heightPx + 'px';
    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, width, heightPx);
    return { ctx, width, height: heightPx };
  }

  function drawEmptyCanvas(canvas, heightPx, msg) {
    const { ctx, width, height } = setupCanvas(canvas, heightPx);
    ctx.fillStyle = getCssVar('--color-text-muted', '#64748b');
    ctx.font = '13px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(msg, width / 2, height / 2);
    canvas._hitRegions = [];
  }

  function bindCanvasTooltip(canvas) {
    if (canvas._tooltipBound) return;
    canvas._tooltipBound = true;

    canvas.addEventListener('mousemove', (e) => {
      const regions = canvas._hitRegions || [];
      const rect = canvas.getBoundingClientRect();
      const x = e.clientX - rect.left;
      const y = e.clientY - rect.top;
      const hit = regions.find((r) => x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h);

      if (hit) {
        tooltip.innerHTML = hit.html;
        tooltip.style.display = 'block';
        tooltip.style.left = Math.min(window.innerWidth - 220, e.clientX + 12) + 'px';
        tooltip.style.top = Math.max(8, e.clientY - 36) + 'px';
      } else {
        tooltip.style.display = 'none';
      }
    });

    canvas.addEventListener('mouseleave', () => {
      tooltip.style.display = 'none';
    });
  }

  /**
   * Dual-series grouped Canvas Bar Chart (used for Revenue vs Profit and Stock-In vs Stock-Out)
   */
  function drawGroupedBarChart(canvasId, rows, cfg) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    bindCanvasTooltip(canvas);

    if (!rows || rows.length === 0) {
      drawEmptyCanvas(canvas, 240, cfg.emptyMessage || 'No data in selected date range.');
      return;
    }

    const { ctx, width, height } = setupCanvas(canvas, 240);
    const pad = { top: 28, right: 16, bottom: 38, left: 58 };
    const plotW = width - pad.left - pad.right;
    const plotH = height - pad.top - pad.bottom;

    const maxVal = Math.max(
      1,
      ...rows.map((r) => Math.max(Number(r[cfg.keyA] || 0), Number(r[cfg.keyB] || 0), 0))
    );

    const textColor = getCssVar('--color-text-muted', '#64748b');
    const gridColor = getCssVar('--color-border', '#e2e8f0');

    // Legend
    ctx.font = '11px system-ui, sans-serif';
    ctx.textAlign = 'left';
    ctx.fillStyle = cfg.colorA;
    ctx.fillRect(pad.left, 6, 10, 10);
    ctx.fillStyle = textColor;
    ctx.fillText(cfg.labelA, pad.left + 15, 15);

    const offsetB = pad.left + 135;
    ctx.fillStyle = cfg.colorB;
    ctx.fillRect(offsetB, 6, 10, 10);
    ctx.fillStyle = textColor;
    ctx.fillText(cfg.labelB, offsetB + 15, 15);

    // Horizontal gridlines & Y-axis ticks
    ctx.strokeStyle = gridColor;
    ctx.lineWidth = 1;
    ctx.font = '11px system-ui, sans-serif';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';

    for (let i = 0; i <= 4; i++) {
      const y = pad.top + plotH - (plotH * i) / 4;
      const tickVal = (maxVal * i) / 4;
      ctx.beginPath();
      ctx.moveTo(pad.left, y);
      ctx.lineTo(width - pad.right, y);
      ctx.stroke();
      ctx.fillStyle = textColor;
      ctx.fillText(cfg.formatTick(tickVal), pad.left - 6, y);
    }

    // Bars
    const slotW = plotW / rows.length;
    const barW = Math.max(5, Math.min(24, (slotW - 10) / 2));
    const hitRegions = [];

    rows.forEach((r, idx) => {
      const vA = Math.max(0, Number(r[cfg.keyA] || 0));
      const vB = Math.max(0, Number(r[cfg.keyB] || 0));
      const hA = (vA / maxVal) * plotH;
      const hB = (vB / maxVal) * plotH;
      const cx = pad.left + idx * slotW + slotW / 2;

      const xA = cx - barW - 1;
      const yA = pad.top + plotH - hA;
      ctx.fillStyle = cfg.colorA;
      ctx.fillRect(xA, yA, barW, hA);

      const xB = cx + 1;
      const yB = pad.top + plotH - hB;
      ctx.fillStyle = cfg.colorB;
      ctx.fillRect(xB, yB, barW, hB);

      // X-axis label (throttle labels if many points)
      if (rows.length <= 12 || idx % Math.ceil(rows.length / 10) === 0) {
        ctx.fillStyle = textColor;
        ctx.font = '10.5px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        ctx.fillText(String(r.period_label), cx, pad.top + plotH + 8);
      }

      hitRegions.push({
        x: pad.left + idx * slotW,
        y: pad.top,
        w: slotW,
        h: plotH,
        html:
          '<strong>' + UI.escapeHtml(r.period_label) + '</strong><br>' +
          cfg.labelA + ': ' + UI.escapeHtml(cfg.formatValue(r[cfg.keyA])) + '<br>' +
          cfg.labelB + ': ' + UI.escapeHtml(cfg.formatValue(r[cfg.keyB])),
      });
    });

    canvas._hitRegions = hitRegions;
  }

  /**
   * Horizontal Bar Chart on Canvas for Category Valuation
   */
  function drawCategoryChart(categories) {
    const canvas = document.getElementById('canvasCategoryVal');
    if (!canvas) return;
    bindCanvasTooltip(canvas);

    const activeCats = (categories || []).filter((c) => Number(c.cost_value) > 0 || Number(c.product_count) > 0);
    if (activeCats.length === 0) {
      drawEmptyCanvas(canvas, 220, 'No active category stock to value.');
      return;
    }

    const slice = activeCats.slice(0, 7);
    const { ctx, width, height } = setupCanvas(canvas, 220);
    const pad = { top: 14, right: 24, bottom: 18, left: 120 };
    const plotW = Math.max(80, width - pad.left - pad.right);
    const plotH = height - pad.top - pad.bottom;
    const maxCost = Math.max(1, ...slice.map((c) => Number(c.cost_value || 0)));
    const rowH = plotH / slice.length;
    const barH = Math.max(12, Math.min(22, rowH * 0.58));
    const textColor = getCssVar('--color-text-muted', '#64748b');
    const hitRegions = [];

    slice.forEach((c, idx) => {
      const yCenter = pad.top + idx * rowH + rowH / 2;
      const w = (Number(c.cost_value || 0) / maxCost) * plotW;

      ctx.fillStyle = textColor;
      ctx.font = '11.5px system-ui, sans-serif';
      ctx.textAlign = 'right';
      ctx.textBaseline = 'middle';
      const label = String(c.category_name).slice(0, 16);
      ctx.fillText(label, pad.left - 8, yCenter);

      ctx.fillStyle = '#0d9488';
      ctx.fillRect(pad.left, yCenter - barH / 2, Math.max(2, w), barH);

      ctx.fillStyle = textColor;
      ctx.textAlign = 'left';
      ctx.fillText(c.share_pct + '%', pad.left + Math.max(2, w) + 6, yCenter);

      hitRegions.push({
        x: pad.left,
        y: yCenter - rowH / 2,
        w: plotW,
        h: rowH,
        html:
          '<strong>' + UI.escapeHtml(c.category_name) + '</strong><br>' +
          'Cost Value: ' + UI.escapeHtml(money(c.cost_value)) + '<br>' +
          'Retail Value: ' + UI.escapeHtml(money(c.retail_value)) + ' (' + c.share_pct + '%)',
      });
    });

    canvas._hitRegions = hitRegions;
  }

  /**
   * Inline SVG Donut Chart for Asset Status Distribution & Utilization
   */
  function renderAssetDonut(statusRows, summary) {
    const wrap = document.getElementById('svgAssetDonutWrap');
    if (!wrap) return;

    const total = (statusRows || []).reduce((acc, r) => acc + Number(r.asset_count || 0), 0);
    if (total === 0) {
      UI.renderState(wrap, { type: 'empty', title: 'No physical assets yet', message: 'Register assets in Phase 07 to view utilization analytics.' });
      return;
    }

    const palette = {
      assigned: '#0d9488',
      available: '#2563eb',
      under_maintenance: '#f59e0b',
      damaged: '#dc2626',
      lost: '#991b1b',
      retired: '#64748b',
    };

    const r = 56;
    const cx = 74;
    const cy = 74;
    const circumference = 2 * Math.PI * r;
    let offset = 0;

    const circles = statusRows
      .map((s) => {
        const count = Number(s.asset_count || 0);
        const seg = (count / total) * circumference;
        const color = palette[s.status] || '#475569';
        const dash = seg + ' ' + Math.max(0, circumference - seg);
        const svgCircle =
          '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="' + color + '" stroke-width="22" ' +
          'stroke-dasharray="' + dash + '" stroke-dashoffset="' + (-offset) + '"></circle>';
        offset += seg;
        return svgCircle;
      })
      .join('');

    const legend = statusRows
      .map((s) => {
        const color = palette[s.status] || '#475569';
        return (
          '<li style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; font-size:0.83rem; padding:0.2rem 0;">' +
          '<span style="display:flex; align-items:center; gap:0.4rem;">' +
          '<span style="width:10px; height:10px; border-radius:2px; background:' + color + '; display:inline-block;"></span>' +
          UI.escapeHtml(s.status) + '</span>' +
          '<strong>' + Number(s.asset_count) + ' (' + money(s.total_value) + ')</strong></li>'
        );
      })
      .join('');

    wrap.innerHTML =
      '<div style="display:flex; gap:1.25rem; align-items:center; flex-wrap:wrap;">' +
      '<svg width="148" height="148" viewBox="0 0 148 148" role="img" aria-label="Asset status distribution donut chart">' +
      '<g transform="rotate(-90 ' + cx + ' ' + cy + ')">' + circles + '</g>' +
      '<text x="' + cx + '" y="' + (cy - 4) + '" text-anchor="middle" font-size="16" font-weight="700" fill="currentColor">' +
      Number(summary.asset_utilization_pct || 0) + '%</text>' +
      '<text x="' + cx + '" y="' + (cy + 14) + '" text-anchor="middle" font-size="10" fill="#64748b">Utilized</text>' +
      '</svg>' +
      '<ul style="list-style:none; margin:0; padding:0; flex:1; min-width:190px;">' + legend + '</ul>' +
      '</div>';
  }

  function renderTables(d) {
    // Best Selling
    const bestEl = document.getElementById('bestSellingTable');
    if (bestEl) {
      const rows = d.best_selling || [];
      if (rows.length === 0) {
        UI.renderState(bestEl, { type: 'empty', title: 'No sales in range', message: 'Record completed sales in the selected dates to rank best-selling items.' });
      } else {
        bestEl.innerHTML =
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>Net Units Sold</th><th>Sales Revenue</th><th>Est. Gross Profit</th></tr></thead><tbody>' +
          rows
            .map(
              (r) =>
                '<tr><td><code>' + UI.escapeHtml(r.sku) + '</code></td><td><strong>' + UI.escapeHtml(r.product_name) + '</strong></td>' +
                '<td>' + num(r.units_sold) + ' ' + UI.escapeHtml(r.unit_of_measure) + '</td><td>' + money(r.sales_revenue) + '</td>' +
                '<td><strong>' + money(r.est_profit) + '</strong></td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }
    }

    // Slow-Moving & Dead Stock
    const slowEl = document.getElementById('slowDeadTable');
    if (slowEl) {
      const slow = d.slow_moving || [];
      const dead = d.dead_stock || [];
      let html = '<h3 style="font-size:0.95rem; margin-bottom:0.5rem;">Slow-Moving Products (In Stock, Lowest Sales in Period)</h3>';
      if (slow.length === 0) {
        html += '<p class="text-muted">No active stocked products found.</p>';
      } else {
        html +=
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>On Hand</th><th>Units Sold</th><th>Stock Cost Value</th></tr></thead><tbody>' +
          slow
            .map(
              (r) =>
                '<tr><td><code>' + UI.escapeHtml(r.sku) + '</code></td><td>' + UI.escapeHtml(r.product_name) + '</td>' +
                '<td>' + num(r.current_stock) + ' ' + UI.escapeHtml(r.unit_of_measure) + '</td><td>' + num(r.units_sold) + '</td><td>' + money(r.stock_value) + '</td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }

      html += '<h3 style="font-size:0.95rem; margin:1.25rem 0 0.5rem;">Dead-Stock Valuation (&ge; ' + d.filters.dead_stock_days + ' days idle)</h3>';
      if (dead.length === 0) {
        html += '<p class="text-muted">No dead stock detected.</p>';
      } else {
        html +=
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>Stock</th><th>Last Sale</th><th>Days Idle</th><th>Tied Capital</th></tr></thead><tbody>' +
          dead
            .map(
              (r) =>
                '<tr><td><code>' + UI.escapeHtml(r.sku) + '</code></td><td>' + UI.escapeHtml(r.product_name) + '</td>' +
                '<td>' + num(r.current_stock) + '</td><td>' + UI.escapeHtml(r.last_sale_date || 'Never Sold') + '</td>' +
                '<td>' + Number(r.days_idle) + 'd</td><td><strong>' + money(r.tied_up_capital) + '</strong></td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }
      slowEl.innerHTML = html;
    }

    // Supplier Purchases
    const supEl = document.getElementById('supplierReportTable');
    if (supEl) {
      const sups = d.supplier_summary || [];
      if (sups.length === 0) {
        UI.renderState(supEl, { type: 'empty', title: 'No supplier purchases in range', message: 'No non-cancelled purchase invoices fall within these dates.' });
      } else {
        supEl.innerHTML =
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>Supplier</th><th>Invoices</th><th>Total Spend</th><th>Paid</th><th>Pending Dues</th><th>Last Purchase</th></tr></thead><tbody>' +
          sups
            .map(
              (s) =>
                '<tr><td><strong>' + UI.escapeHtml(s.supplier_name) + '</strong></td><td>' + Number(s.purchase_count) + '</td>' +
                '<td>' + money(s.total_spend) + '</td><td>' + money(s.total_paid) + '</td>' +
                '<td>' + money(s.pending_dues) + '</td><td>' + UI.escapeHtml(s.last_purchase_date || '—') + '</td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }
    }

    // Maintenance Expenses
    const mntEl = document.getElementById('maintReportTable');
    if (mntEl) {
      const mList = d.maintenance_by_type || [];
      if (mList.length === 0) {
        UI.renderState(mntEl, { type: 'empty', title: 'No maintenance expenses in range', message: 'Maintenance service logs appear here separately from COGS & Inventory.' });
      } else {
        mntEl.innerHTML =
          '<div class="table-wrap"><table class="data-table"><thead><tr><th>Maintenance Type</th><th>Service Records</th><th>Total Expense</th></tr></thead><tbody>' +
          mList
            .map(
              (m) =>
                '<tr><td><strong>' + UI.escapeHtml(m.maintenance_type) + '</strong></td><td>' + Number(m.record_count) + '</td>' +
                '<td><strong>' + money(m.expense_total) + '</strong></td></tr>'
            )
            .join('') +
          '</tbody></table></div>';
      }
    }
  }

  function renderAllCharts(d) {
    drawGroupedBarChart('canvasSalesTrend', d.sales_trend, {
      keyA: 'revenue',
      keyB: 'gross_profit',
      labelA: 'Sales Revenue',
      labelB: 'Gross Profit',
      colorA: '#0f172a',
      colorB: '#0d9488',
      formatTick: (v) => currencySymbol + Math.round(v).toLocaleString('en-IN'),
      formatValue: (v) => money(v),
      emptyMessage: 'No non-returned sales in selected date range.',
    });

    drawGroupedBarChart('canvasStockTrend', d.stock_movement_trend, {
      keyA: 'stock_in_units',
      keyB: 'stock_out_units',
      labelA: 'Stock-In Units',
      labelB: 'Stock-Out Units',
      colorA: '#0d9488',
      colorB: '#f59e0b',
      formatTick: (v) => Math.round(v).toLocaleString('en-IN'),
      formatValue: (v) => num(v) + ' units',
      emptyMessage: 'No stock movements in selected date range.',
    });

    drawCategoryChart(d.category_distribution);
    renderAssetDonut(d.asset_status, d.summary || {});
  }

  async function loadAnalytics() {
    const from = document.getElementById('anFromDate').value;
    const to = document.getElementById('anToDate').value;
    const gran = document.getElementById('anGranularity').value;

    const qs = new URLSearchParams({ resource: 'report', from_date: from, to_date: to, granularity: gran });
    const res = await API.get(apiUrl + '?' + qs.toString());
    if (!res.success || !res.data) {
      UI.toast(res.error || 'Could not load analytics report.', 'error');
      return;
    }

    const d = res.data;
    lastReport = d;
    currencySymbol = d.currency_symbol || '₹';
    const s = d.summary || {};

    document.getElementById('anKpiRevenue').textContent = money(s.sales_revenue);
    document.getElementById('anKpiInvoices').textContent = (s.invoice_count || 0) + ' invoices · AOV ' + money(s.avg_order_value);
    document.getElementById('anKpiProfit').textContent = money(s.gross_profit);
    document.getElementById('anKpiMargin').textContent = 'Margin: ' + (s.gross_margin_pct || 0) + '% (COGS ' + money(s.sales_cogs) + ')';
    document.getElementById('anKpiInvCost').textContent = money(s.inventory_cost_value);
    document.getElementById('anKpiInvRetail').textContent = 'Retail potential: ' + money(s.inventory_retail_value) + ' (' + (s.active_sku_count || 0) + ' SKUs)';
    document.getElementById('anKpiMaintExp').textContent = money(s.maintenance_expense);
    document.getElementById('anKpiAssetUtil').textContent = 'Asset utilization: ' + (s.asset_utilization_pct || 0) + '% (' + (s.assigned_assets || 0) + '/' + (s.active_assets || 0) + ')';
    document.getElementById('anKpiPurSpend').textContent = money(s.purchase_spend);
    document.getElementById('anKpiPurDues').textContent = (s.purchase_count || 0) + ' purchases · Dues ' + money(s.pending_supplier_dues);
    document.getElementById('anKpiDeadVal').textContent = money(s.dead_stock_value);
    document.getElementById('anKpiDeadCnt').textContent = (s.dead_stock_count || 0) + ' idle product(s)';

    renderAllCharts(d);
    renderTables(d);
  }

  // Events
  document.getElementById('analyticsFilterForm')?.addEventListener('submit', (e) => {
    e.preventDefault();
    loadAnalytics();
  });

  root.querySelectorAll('.js-preset-range').forEach((btn) => {
    btn.addEventListener('click', () => {
      const days = Number(btn.dataset.days || 30);
      const to = new Date();
      const from = new Date(Date.now() - days * 86400000);
      document.getElementById('anToDate').value = to.toISOString().slice(0, 10);
      document.getElementById('anFromDate').value = from.toISOString().slice(0, 10);
      if (days >= 365) document.getElementById('anGranularity').value = 'monthly';
      loadAnalytics();
    });
  });

  // Tabs
  const tabMap = {
    best: 'tabPanelBest',
    slow: 'tabPanelSlowDead',
    suppliers: 'tabPanelSuppliers',
    maintenance: 'tabPanelMaintExp',
  };
  root.querySelectorAll('.tab-btn[data-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      root.querySelectorAll('.tab-btn[data-tab]').forEach((b) => b.classList.toggle('is-active', b === btn));
      Object.entries(tabMap).forEach(([k, id]) => {
        const el = document.getElementById(id);
        if (el) el.style.display = k === btn.dataset.tab ? '' : 'none';
      });
    });
  });

  // CSV Exports
  root.addEventListener('click', (e) => {
    const btn = e.target.closest('.js-export-csv');
    if (!btn) return;
    const qs = new URLSearchParams({
      resource: 'export_csv',
      report: btn.dataset.report || 'sales_trend',
      from_date: document.getElementById('anFromDate').value,
      to_date: document.getElementById('anToDate').value,
      granularity: document.getElementById('anGranularity').value,
    });
    window.location.href = apiUrl + '?' + qs.toString();
  });

  let resizeTimer = null;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      if (lastReport) renderAllCharts(lastReport);
    }, 150);
  });

  loadAnalytics();
})();
