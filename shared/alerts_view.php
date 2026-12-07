<?php
/**
 * shared/alerts_view.php
 *
 * Reusable Smart Business Alerts & Centralized Notification Center UI.
 * Admin: All stock, expiry, dead-stock, overstock, restock, warranty, maintenance & threshold settings.
 * Staff: Non-confidential stock & batch expiry alerts + operational notifications only.
 */

declare(strict_types=1);

if (!function_exists('currentUserRole')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isAdmin = (currentUserRole() === 'admin');
$alertsApiUrl = appUrl('/api/alerts.php');
?>
<div id="alertsRoot"
     data-api="<?= e($alertsApiUrl) ?>"
     data-role="<?= e(currentUserRole()) ?>">

  <section class="kpi-grid" aria-label="Smart alert counters">
    <article class="kpi-card">
      <div>
        <div class="kpi-label">Unread Notifications</div>
        <div id="alUnreadCount" class="kpi-value">—</div>
        <div class="kpi-hint">Active deduplicated alerts</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('bell', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Low / Out of Stock</div>
        <div id="alLowOutCount" class="kpi-value">—</div>
        <div class="kpi-hint">Products needing attention</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('alert', 20) ?></div>
    </article>

    <article class="kpi-card">
      <div>
        <div class="kpi-label">Expired / Expiring Batches</div>
        <div id="alBatchExpCount" class="kpi-value">—</div>
        <div class="kpi-hint">Active lot shelf-life alerts</div>
      </div>
      <div class="kpi-icon"><?= sw_icon('box', 20) ?></div>
    </article>

    <?php if ($isAdmin): ?>
      <article class="kpi-card">
        <div>
          <div class="kpi-label">Restock / Asset Alerts</div>
          <div id="alAdminSmartCount" class="kpi-value">—</div>
          <div class="kpi-hint">Restock, warranty &amp; servicing</div>
        </div>
        <div class="kpi-icon"><?= sw_icon('chart', 20) ?></div>
      </article>
    <?php else: ?>
      <article class="kpi-card">
        <div>
          <div class="kpi-label">Evaluation Mode</div>
          <div class="kpi-value" style="font-size:1.05rem;">On-Demand</div>
          <div class="kpi-hint">Evaluated on page load &amp; scan</div>
        </div>
        <div class="kpi-icon"><?= sw_icon('activity', 20) ?></div>
      </article>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header" style="margin-bottom:0.5rem;">
      <div class="tabs-bar" role="tablist" style="margin-bottom:0; border-bottom:none; flex-wrap:wrap;">
        <button type="button" class="tab-btn is-active" role="tab" data-tab="inbox">Notification Center</button>
        <button type="button" class="tab-btn" role="tab" data-tab="stock">Stock &amp; Expiry</button>
        <?php if ($isAdmin): ?>
          <button type="button" class="tab-btn" role="tab" data-tab="deadover">Dead Stock &amp; Overstock</button>
          <button type="button" class="tab-btn" role="tab" data-tab="restock">Restock Recommendations</button>
          <button type="button" class="tab-btn" role="tab" data-tab="assets">Warranty &amp; Maintenance</button>
          <button type="button" class="tab-btn" role="tab" data-tab="settings">Alert Thresholds</button>
        <?php endif; ?>
      </div>
      <div style="display:flex; gap:0.45rem; flex-wrap:wrap;">
        <button type="button" id="btnScanAlertsNow" class="btn btn-secondary btn-sm">Scan Alerts Now</button>
        <button type="button" id="btnMarkAllRead" class="btn btn-primary btn-sm">Mark All Read</button>
      </div>
    </div>

    <!-- Tab 1: Centralized Notification Center -->
    <div id="tabPanelInbox" class="tab-panel" style="margin-top:0.85rem;">
      <div class="filter-toolbar" style="grid-template-columns: repeat(2, minmax(160px, 220px));">
        <div class="form-field">
          <label for="notifReadFilter">Read State</label>
          <select id="notifReadFilter">
            <option value="">All Notifications</option>
            <option value="unread">Unread Only</option>
            <option value="read">Read Only</option>
          </select>
        </div>
        <div class="form-field">
          <label for="notifSevFilter">Severity</label>
          <select id="notifSevFilter">
            <option value="">All Severities</option>
            <option value="critical">Critical</option>
            <option value="warning">Warning</option>
            <option value="info">Info</option>
          </select>
        </div>
      </div>
      <p class="text-muted" style="font-size:0.8rem; margin-bottom:0.75rem;">
        Alerts are evaluated synchronously on demand and upon page loads (no continuous background daemon runs automatically unless scheduled externally). Duplicate alerts sharing the same <code>alert_key</code> are deduplicated.
      </p>
      <div id="notifCenterContainer"></div>
    </div>

    <!-- Tab 2: Out-of-Stock, Low-Stock & Expiring Batches -->
    <div id="tabPanelStockAlerts" class="tab-panel" style="display:none; margin-top:0.85rem;">
      <div id="stockAlertsContainer"></div>
    </div>

    <?php if ($isAdmin): ?>
      <!-- Tab 3: Dead Stock & Overstock -->
      <div id="tabPanelDeadOver" class="tab-panel" style="display:none; margin-top:0.85rem;">
        <div id="deadOverContainer"></div>
      </div>

      <!-- Tab 4: Rule-Based Restock Recommendations -->
      <div id="tabPanelRestock" class="tab-panel" style="display:none; margin-top:0.85rem;">
        <div class="card" style="background:var(--color-surface-alt); padding:0.85rem 1rem; margin-bottom:0.85rem;">
          <strong style="font-size:0.88rem;">Deterministic Restock Formula (Historical Sales Velocity — Not AI/ML):</strong>
          <div class="text-muted" style="font-size:0.81rem; margin-top:0.25rem;">
            <code>ADS = Net_Units_Sold_in_Lookback / Lookback_Days</code> &nbsp;&bull;&nbsp;
            <code>Reorder_Req = (ADS &times; Lead_Time_Days) + Safety_Stock</code> &nbsp;&bull;&nbsp;
            <code>Suggested_Qty = max(0, Reorder_Req - (Current_Stock + Pending_Ordered_Qty))</code>.
            When 30-day sales history is 0 and stock &le; min threshold, a threshold fallback applies (marked <em>Low Confidence</em>).
          </div>
        </div>
        <div id="restockContainer"></div>
      </div>

      <!-- Tab 5: Warranty & Maintenance Alerts -->
      <div id="tabPanelAssetAlerts" class="tab-panel" style="display:none; margin-top:0.85rem;">
        <div id="assetAlertsContainer"></div>
      </div>

      <!-- Tab 6: Configurable Alert Thresholds -->
      <div id="tabPanelSettings" class="tab-panel" style="display:none; margin-top:0.85rem;">
        <form id="alertSettingsForm" style="max-width:680px;">
          <div class="form-grid-2">
            <div class="form-field">
              <label for="cfgLowThresh">Default Low-Stock Threshold (Units)</label>
              <input type="number" id="cfgLowThresh" min="0" step="0.01" required>
            </div>
            <div class="form-field">
              <label for="cfgExpiryDays">Batch Expiry Alert Window (Days)</label>
              <input type="number" id="cfgExpiryDays" min="0" step="1" required>
            </div>
          </div>
          <div class="form-grid-2">
            <div class="form-field">
              <label for="cfgDeadDays">Dead-Stock Idle Window (Days)</label>
              <input type="number" id="cfgDeadDays" min="1" step="1" required>
            </div>
            <div class="form-field">
              <label for="cfgOverMult">Overstock Multiplier (&ge; 1.0 &times; Min Threshold)</label>
              <input type="number" id="cfgOverMult" min="1" step="0.1" required>
            </div>
          </div>
          <div class="form-grid-2">
            <div class="form-field">
              <label for="cfgLeadDays">Default Supplier Lead Time (Days)</label>
              <input type="number" id="cfgLeadDays" min="1" step="1" required>
            </div>
            <div class="form-field">
              <label for="cfgSafetyDays">Safety Stock Buffer (Days)</label>
              <input type="number" id="cfgSafetyDays" min="0" step="1" required>
            </div>
          </div>
          <div class="form-grid-3">
            <div class="form-field">
              <label for="cfgWarrantyDays">Warranty Alert Window (Days)</label>
              <input type="number" id="cfgWarrantyDays" min="0" step="1" required>
            </div>
            <div class="form-field">
              <label for="cfgMaintDays">Maintenance Alert Window (Days)</label>
              <input type="number" id="cfgMaintDays" min="0" step="1" required>
            </div>
            <div class="form-field">
              <label for="cfgLookbackDays">Sales Lookback Period (7–180 Days)</label>
              <input type="number" id="cfgLookbackDays" min="7" max="180" step="1" required>
            </div>
          </div>
          <div style="margin-top:0.85rem;">
            <button type="submit" class="btn btn-primary">Save Alert Thresholds</button>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </section>
</div>
