<?php
/**
 * services/AlertService.php
 *
 * Rule-based Smart Business Features, Threshold Configuration, and
 * Centralized Notification Center with deduplication.
 *
 * IMPORTANT: All logic in this service is deterministic, rule-based SQL/PHP
 * mathematics (no artificial intelligence or machine learning).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/services/AuditLogService.php';

final class AlertService
{
    /**
     * Load alert settings for an organization, safely defaulting optional Phase 08 columns
     * even if migration 002 has not been executed yet.
     */
    public static function getAlertSettings(int $orgId): array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT * FROM organization_settings WHERE organization_id = :org_id LIMIT 1');
        $stmt->execute([':org_id' => $orgId]);
        $row = $stmt->fetch() ?: [];

        return [
            'currency_symbol'             => (string) ($row['currency_symbol'] ?? '₹'),
            'default_low_stock_threshold' => round((float) ($row['default_low_stock_threshold'] ?? 10.0), 2),
            'expiry_alert_days'           => max(0, (int) ($row['expiry_alert_days'] ?? 30)),
            'dead_stock_days'             => max(1, (int) ($row['dead_stock_days'] ?? 60)),
            'overstock_multiplier'        => max(1.0, round((float) ($row['overstock_multiplier'] ?? 4.0), 2)),
            'default_lead_time_days'      => max(1, (int) ($row['default_lead_time_days'] ?? 7)),
            'safety_stock_days'           => max(0, (int) ($row['safety_stock_days'] ?? 5)),
            'warranty_alert_days'         => max(0, (int) ($row['warranty_alert_days'] ?? 30)),
            'maintenance_alert_days'      => max(0, (int) ($row['maintenance_alert_days'] ?? 14)),
            'restock_lookback_days'       => min(180, max(7, (int) ($row['restock_lookback_days'] ?? 30))),
        ];
    }

    /**
     * Update organization-level alert thresholds (Admin-only).
     */
    public static function updateAlertSettings(int $orgId, int $adminId, array $input): array
    {
        $lowThresh   = round((float) ($input['default_low_stock_threshold'] ?? 10), 2);
        $expiryDays  = (int) ($input['expiry_alert_days'] ?? 30);
        $deadDays    = (int) ($input['dead_stock_days'] ?? 60);
        $overMult    = round((float) ($input['overstock_multiplier'] ?? 4.0), 2);
        $leadDays    = (int) ($input['default_lead_time_days'] ?? 7);
        $safetyDays  = (int) ($input['safety_stock_days'] ?? 5);
        $warDays     = (int) ($input['warranty_alert_days'] ?? 30);
        $maintDays   = (int) ($input['maintenance_alert_days'] ?? 14);
        $lookback    = (int) ($input['restock_lookback_days'] ?? 30);

        if ($lowThresh < 0 || $expiryDays < 0 || $deadDays < 1 || $overMult < 1.0 || $leadDays < 1 || $safetyDays < 0 || $warDays < 0 || $maintDays < 0 || $lookback < 7 || $lookback > 180) {
            return [
                'success' => false,
                'status'  => 422,
                'error'   => 'Invalid threshold bounds. Overstock multiplier must be >= 1, dead stock >= 1 day, lead time >= 1 day, and lookback between 7 and 180 days.',
            ];
        }

        $pdo = getDB();
        $oldSettings = self::getAlertSettings($orgId);

        // Ensure organization_settings row exists
        $pdo->prepare('INSERT IGNORE INTO organization_settings (organization_id) VALUES (:org_id)')
            ->execute([':org_id' => $orgId]);

        $upd = $pdo->prepare(
            'UPDATE organization_settings
             SET default_low_stock_threshold = :low_t,
                 expiry_alert_days = :exp_d,
                 dead_stock_days = :dead_d,
                 overstock_multiplier = :over_m,
                 default_lead_time_days = :lead_d,
                 safety_stock_days = :safe_d
             WHERE organization_id = :org_id'
        );
        $upd->execute([
            ':low_t'  => $lowThresh,
            ':exp_d'  => $expiryDays,
            ':dead_d' => $deadDays,
            ':over_m' => $overMult,
            ':lead_d' => $leadDays,
            ':safe_d' => $safetyDays,
            ':org_id' => $orgId,
        ]);

        // Update optional Phase 08 columns if migration 002 has been applied
        $colCheck = $pdo->query("SHOW COLUMNS FROM organization_settings LIKE 'warranty_alert_days'")->fetch();
        if ($colCheck) {
            $updExt = $pdo->prepare(
                'UPDATE organization_settings
                 SET warranty_alert_days = :war_d,
                     maintenance_alert_days = :mnt_d,
                     restock_lookback_days = :look_d
                 WHERE organization_id = :org_id'
            );
            $updExt->execute([
                ':war_d'  => $warDays,
                ':mnt_d'  => $maintDays,
                ':look_d' => $lookback,
                ':org_id' => $orgId,
            ]);
        }

        $newSettings = self::getAlertSettings($orgId);
        AuditLogService::record($orgId, $adminId, 'alert_thresholds_updated', 'organization_settings', $orgId, $oldSettings, $newSettings, $pdo);

        return [
            'success' => true,
            'status'  => 200,
            'message' => 'Alert thresholds updated successfully.',
            'data'    => $newSettings,
        ];
    }

    /**
     * Evaluate all deterministic smart alert rules for an organization.
     * Supports role filtering: Staff never receive cost/valuation/restock spend data.
     */
    public static function analyzeAllAlerts(int $orgId, string $role = 'admin'): array
    {
        $pdo      = getDB();
        $settings = self::getAlertSettings($orgId);
        $isAdmin  = ($role === 'admin');

        $expiryDays      = $settings['expiry_alert_days'];
        $deadStockDays   = $settings['dead_stock_days'];
        $overMult        = $settings['overstock_multiplier'];
        $defaultLeadDays = $settings['default_lead_time_days'];
        $warrantyDays    = $settings['warranty_alert_days'];
        $maintDays       = $settings['maintenance_alert_days'];
        $lookbackDays    = $settings['restock_lookback_days'];

        // ---------------------------------------------------------------------
        // 1 & 2. Out-of-Stock & Low-Stock Detection
        // ---------------------------------------------------------------------
        $stockStmt = $pdo->prepare(
            "SELECT p.id, p.sku, p.name, p.unit_of_measure, p.current_stock,
                    p.min_stock_threshold, p.weighted_avg_cost, c.name AS category_name
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.organization_id = :org_id
               AND p.status = 'active'
               AND (p.current_stock = 0 OR p.current_stock <= p.min_stock_threshold)
             ORDER BY p.current_stock ASC, p.name ASC"
        );
        $stockStmt->execute([':org_id' => $orgId]);

        $outOfStock = [];
        $lowStock   = [];
        foreach ($stockStmt->fetchAll() as $row) {
            $stock = (float) $row['current_stock'];
            $item = [
                'product_id'          => (int) $row['id'],
                'sku'                 => $row['sku'],
                'product_name'        => $row['name'],
                'category_name'       => $row['category_name'],
                'unit_of_measure'     => $row['unit_of_measure'],
                'current_stock'       => $stock,
                'min_stock_threshold' => (float) $row['min_stock_threshold'],
            ];
            if ($stock <= 0.0) {
                $outOfStock[] = $item;
            } else {
                $lowStock[] = $item;
            }
        }

        // ---------------------------------------------------------------------
        // 3. Expiring & Expired Batch Detection
        // ---------------------------------------------------------------------
        $cutoffExpiry = (new DateTimeImmutable('+' . $expiryDays . ' days'))->format('Y-m-d');
        $batchStmt = $pdo->prepare(
            "SELECT b.id AS batch_id, b.product_id, p.sku, p.name AS product_name,
                    b.batch_number, b.expiry_date, b.quantity_remaining,
                    DATEDIFF(b.expiry_date, CURDATE()) AS days_to_expiry
             FROM product_batches b
             INNER JOIN products p ON p.id = b.product_id
             WHERE b.organization_id = :org_id
               AND p.status = 'active'
               AND b.status = 'active'
               AND b.quantity_remaining > 0
               AND b.expiry_date IS NOT NULL
               AND b.expiry_date <= :cutoff
             ORDER BY b.expiry_date ASC, b.id ASC"
        );
        $batchStmt->execute([':org_id' => $orgId, ':cutoff' => $cutoffExpiry]);

        $expiredBatches  = [];
        $expiringBatches = [];
        foreach ($batchStmt->fetchAll() as $b) {
            $daysLeft = (int) $b['days_to_expiry'];
            $item = [
                'batch_id'           => (int) $b['batch_id'],
                'product_id'         => (int) $b['product_id'],
                'sku'                => $b['sku'],
                'product_name'       => $b['product_name'],
                'batch_number'       => $b['batch_number'],
                'expiry_date'        => $b['expiry_date'],
                'quantity_remaining' => (float) $b['quantity_remaining'],
                'days_to_expiry'     => $daysLeft,
            ];
            if ($daysLeft < 0) {
                $expiredBatches[] = $item;
            } else {
                $expiringBatches[] = $item;
            }
        }

        $deadStock             = [];
        $overstock             = [];
        $restockRecommendations = [];
        $warrantyAlerts        = [];
        $maintenanceAlerts     = [];

        // Confidential Admin-only business analytics & asset governance alerts
        if ($isAdmin) {
            // -----------------------------------------------------------------
            // 4. Configurable Dead-Stock Detection
            //    Flagged when current_stock > 0 AND zero non-returned sales in dead_stock_days
            //    AND product itself has existed at least dead_stock_days.
            // -----------------------------------------------------------------
            $deadStmt = $pdo->prepare(
                "SELECT p.id, p.sku, p.name, p.unit_of_measure, p.current_stock, p.weighted_avg_cost,
                        DATE(p.created_at) AS created_date,
                        MAX(CASE WHEN (si.quantity - si.returned_quantity) > 0 AND s.status <> 'returned' THEN DATE(s.sale_date) ELSE NULL END) AS last_sale_date
                 FROM products p
                 LEFT JOIN sale_items si ON si.product_id = p.id
                 LEFT JOIN sales s ON s.id = si.sale_id AND s.organization_id = p.organization_id
                 WHERE p.organization_id = :org_id
                   AND p.status = 'active'
                   AND p.current_stock > 0
                 GROUP BY p.id, p.sku, p.name, p.unit_of_measure, p.current_stock, p.weighted_avg_cost, p.created_at
                 HAVING DATEDIFF(CURDATE(), COALESCE(last_sale_date, DATE(p.created_at))) >= :dead_days
                 ORDER BY current_stock * weighted_avg_cost DESC, p.name ASC"
            );
            $deadStmt->execute([':org_id' => $orgId, ':dead_days' => $deadStockDays]);
            $todayDate = new DateTimeImmutable('today');

            foreach ($deadStmt->fetchAll() as $d) {
                $refDateStr = $d['last_sale_date'] ?: $d['created_date'];
                $daysIdle   = (int) $todayDate->diff(new DateTimeImmutable($refDateStr))->format('%a');
                $stockQty   = (float) $d['current_stock'];
                $wac        = (float) $d['weighted_avg_cost'];
                $deadStock[] = [
                    'product_id'      => (int) $d['id'],
                    'sku'             => $d['sku'],
                    'product_name'    => $d['name'],
                    'unit_of_measure' => $d['unit_of_measure'],
                    'current_stock'   => $stockQty,
                    'last_sale_date'  => $d['last_sale_date'],
                    'days_idle'       => $daysIdle,
                    'tied_up_capital' => round($stockQty * $wac, 2),
                ];
            }

            // -----------------------------------------------------------------
            // 5. Overstock Detection
            //    Flagged when min_stock_threshold > 0 AND current_stock > (min_stock_threshold * overstock_multiplier)
            // -----------------------------------------------------------------
            $overStmt = $pdo->prepare(
                "SELECT id, sku, name, unit_of_measure, current_stock, min_stock_threshold, weighted_avg_cost
                 FROM products
                 WHERE organization_id = :org_id
                   AND status = 'active'
                   AND min_stock_threshold > 0
                   AND current_stock > (min_stock_threshold * :mult)
                 ORDER BY (current_stock - (min_stock_threshold * :mult2)) DESC"
            );
            $overStmt->execute([
                ':org_id' => $orgId,
                ':mult'   => $overMult,
                ':mult2'  => $overMult,
            ]);
            foreach ($overStmt->fetchAll() as $o) {
                $cur   = (float) $o['current_stock'];
                $minT  = (float) $o['min_stock_threshold'];
                $limit = round($minT * $overMult, 2);
                $excess = round($cur - $limit, 2);
                $overstock[] = [
                    'product_id'          => (int) $o['id'],
                    'sku'                 => $o['sku'],
                    'product_name'        => $o['name'],
                    'unit_of_measure'     => $o['unit_of_measure'],
                    'current_stock'       => $cur,
                    'min_stock_threshold' => $minT,
                    'overstock_limit'     => $limit,
                    'excess_units'        => $excess,
                    'excess_value'        => round($excess * (float) $o['weighted_avg_cost'], 2),
                ];
            }

            // -----------------------------------------------------------------
            // 6. Rule-Based Restock Recommendations (Historical Sales Velocity + Safety Stock)
            // -----------------------------------------------------------------
            $lookbackCutoff = (new DateTimeImmutable("-{$lookbackDays} days"))->format('Y-m-d 00:00:00');
            $restockStmt = $pdo->prepare(
                "SELECT p.id, p.sku, p.name, p.unit_of_measure, p.current_stock,
                        p.min_stock_threshold, p.reorder_lead_time_days, p.safety_stock,
                        p.weighted_avg_cost, DATEDIFF(CURDATE(), DATE(p.created_at)) AS product_age_days,
                        COALESCE(sales_hist.units_sold, 0.00) AS units_sold,
                        COALESCE(sales_hist.sale_invoice_count, 0) AS sale_invoice_count,
                        COALESCE(pend.incoming_qty, 0.00) AS pending_incoming_stock
                 FROM products p
                 LEFT JOIN (
                    SELECT si.product_id,
                           SUM(si.quantity - si.returned_quantity) AS units_sold,
                           COUNT(DISTINCT s.id) AS sale_invoice_count
                    FROM sale_items si
                    INNER JOIN sales s ON s.id = si.sale_id
                    WHERE s.organization_id = :org_id_s
                      AND s.status <> 'returned'
                      AND s.sale_date >= :lookback_dt
                    GROUP BY si.product_id
                 ) sales_hist ON sales_hist.product_id = p.id
                 LEFT JOIN (
                    SELECT pi.product_id, SUM(pi.quantity) AS incoming_qty
                    FROM purchase_items pi
                    INNER JOIN purchases pu ON pu.id = pi.purchase_id
                    WHERE pu.organization_id = :org_id_p
                      AND pu.status = 'ordered'
                    GROUP BY pi.product_id
                 ) pend ON pend.product_id = p.id
                 WHERE p.organization_id = :org_id
                   AND p.status = 'active'
                 ORDER BY p.name ASC"
            );
            $restockStmt->execute([
                ':org_id_s'    => $orgId,
                ':lookback_dt' => $lookbackCutoff,
                ':org_id_p'    => $orgId,
                ':org_id'      => $orgId,
            ]);

            foreach ($restockStmt->fetchAll() as $r) {
                $curStock     = (float) $r['current_stock'];
                $pendingQty   = (float) $r['pending_incoming_stock'];
                $availablePos = $curStock + $pendingQty;
                $unitsSold    = max(0.0, (float) $r['units_sold']);
                $invoiceCount = (int) $r['sale_invoice_count'];
                $ageDays      = max(1, (int) $r['product_age_days']);
                $leadTime     = (int) ($r['reorder_lead_time_days'] ?? $defaultLeadDays);
                $safetyStock  = (float) $r['safety_stock'];
                $minThresh    = (float) $r['min_stock_threshold'];
                $wac          = (float) $r['weighted_avg_cost'];

                $ads               = round($unitsSold / $lookbackDays, 4);
                $leadTimeDemand    = round($ads * $leadTime, 2);
                $reorderReq        = round($leadTimeDemand + $safetyStock, 2);
                $suggestedQty      = max(0.0, round($reorderReq - $availablePos, 2));
                $method            = 'sales_velocity';
                $confidence        = 'normal';
                $reliabilityNote   = "Based on {$unitsSold} net units sold across {$invoiceCount} invoice(s) in the last {$lookbackDays} days.";

                // Graceful handling when zero or sparse sales history exists
                if ($unitsSold <= 0.0) {
                    $confidence = 'insufficient_history';
                    if ($curStock <= $minThresh) {
                        $method          = 'threshold_fallback';
                        $targetFloor     = round($minThresh + $safetyStock, 2);
                        $suggestedQty    = max(0.0, round($targetFloor - $availablePos, 2));
                        $reorderReq      = $targetFloor;
                        $reliabilityNote = "Zero sales history in last {$lookbackDays} days; fallback calculated from min_stock_threshold + safety_stock.";
                    } else {
                        $reliabilityNote = "Zero sales in last {$lookbackDays} days; no restock suggested while stock exceeds minimum threshold.";
                    }
                } elseif ($ageDays < 14 || $invoiceCount < 3) {
                    $confidence      = 'low_sample';
                    $reliabilityNote .= ' Limited sample size (<14 days age or <3 sales invoices); verify before ordering.';
                }

                if ($suggestedQty > 0.0) {
                    $restockRecommendations[] = [
                        'product_id'              => (int) $r['id'],
                        'sku'                     => $r['sku'],
                        'product_name'            => $r['name'],
                        'unit_of_measure'         => $r['unit_of_measure'],
                        'current_stock'           => $curStock,
                        'pending_incoming_stock'  => $pendingQty,
                        'available_position'      => round($availablePos, 2),
                        'units_sold_lookback'     => $unitsSold,
                        'lookback_days'           => $lookbackDays,
                        'avg_daily_sales'         => $ads,
                        'lead_time_days'          => $leadTime,
                        'safety_stock'            => $safetyStock,
                        'estimated_lead_demand'   => $leadTimeDemand,
                        'reorder_requirement'     => $reorderReq,
                        'suggested_purchase_qty'  => $suggestedQty,
                        'estimated_purchase_cost' => round($suggestedQty * $wac, 2),
                        'method'                  => $method,
                        'confidence'              => $confidence,
                        'reliability_note'        => $reliabilityNote,
                    ];
                }
            }

            usort($restockRecommendations, static function (array $a, array $b): int {
                return $b['suggested_purchase_qty'] <=> $a['suggested_purchase_qty'];
            });

            // -----------------------------------------------------------------
            // 7. Asset Warranty Expiry Alerts (Expired + Expiring within N days)
            // -----------------------------------------------------------------
            $warCutoff = (new DateTimeImmutable('+' . $warrantyDays . ' days'))->format('Y-m-d');
            $warStmt = $pdo->prepare(
                "SELECT id, asset_code, name, serial_number, status, warranty_expiry,
                        DATEDIFF(warranty_expiry, CURDATE()) AS days_left
                 FROM assets
                 WHERE organization_id = :org_id
                   AND status <> 'retired'
                   AND warranty_expiry IS NOT NULL
                   AND warranty_expiry <= :cutoff
                 ORDER BY warranty_expiry ASC, id ASC"
            );
            $warStmt->execute([':org_id' => $orgId, ':cutoff' => $warCutoff]);
            foreach ($warStmt->fetchAll() as $w) {
                $daysLeft = (int) $w['days_left'];
                $warrantyAlerts[] = [
                    'asset_id'        => (int) $w['id'],
                    'asset_code'      => $w['asset_code'],
                    'asset_name'      => $w['name'],
                    'serial_number'   => $w['serial_number'],
                    'status'          => $w['status'],
                    'warranty_expiry' => $w['warranty_expiry'],
                    'days_left'       => $daysLeft,
                    'state'           => $daysLeft < 0 ? 'expired' : 'expiring_soon',
                ];
            }

            // -----------------------------------------------------------------
            // 8. Upcoming & Overdue Maintenance Alerts
            // -----------------------------------------------------------------
            $maintCutoff = (new DateTimeImmutable('+' . $maintDays . ' days'))->format('Y-m-d');
            $mntStmt = $pdo->prepare(
                "SELECT m.id AS record_id, m.asset_id, a.asset_code, a.name AS asset_name,
                        m.maintenance_type, m.service_date, m.next_service_date, m.status,
                        COALESCE(m.next_service_date, m.service_date) AS due_date,
                        DATEDIFF(COALESCE(m.next_service_date, m.service_date), CURDATE()) AS days_until_due
                 FROM maintenance_records m
                 INNER JOIN assets a ON a.id = m.asset_id
                 WHERE m.organization_id = :org_id
                   AND a.status <> 'retired'
                   AND m.status <> 'cancelled'
                   AND (
                        (m.status IN ('scheduled', 'in_progress') AND COALESCE(m.next_service_date, m.service_date) <= :cutoff_a)
                        OR (m.status = 'completed' AND m.next_service_date IS NOT NULL AND m.next_service_date <= :cutoff_b)
                   )
                 ORDER BY due_date ASC, m.id ASC"
            );
            $mntStmt->execute([
                ':org_id'   => $orgId,
                ':cutoff_a' => $maintCutoff,
                ':cutoff_b' => $maintCutoff,
            ]);
            foreach ($mntStmt->fetchAll() as $m) {
                $daysDue = (int) $m['days_until_due'];
                $maintenanceAlerts[] = [
                    'record_id'        => (int) $m['record_id'],
                    'asset_id'         => (int) $m['asset_id'],
                    'asset_code'       => $m['asset_code'],
                    'asset_name'       => $m['asset_name'],
                    'maintenance_type' => $m['maintenance_type'],
                    'due_date'         => $m['due_date'],
                    'days_until_due'   => $daysDue,
                    'status'           => $m['status'],
                    'state'            => $daysDue < 0 ? 'overdue' : 'upcoming',
                ];
            }
        }

        return [
            'evaluated_at'            => date('Y-m-d H:i:s'),
            'evaluation_mode'         => 'On-demand / page-load rule scan (no background daemon)',
            'settings'                => $settings,
            'out_of_stock'            => $outOfStock,
            'low_stock'               => $lowStock,
            'expired_batches'         => $expiredBatches,
            'expiring_batches'        => $expiringBatches,
            'dead_stock'              => $deadStock,
            'overstock'               => $overstock,
            'restock_recommendations' => $restockRecommendations,
            'warranty_alerts'         => $warrantyAlerts,
            'maintenance_alerts'      => $maintenanceAlerts,
            'summary'                 => [
                'out_of_stock_count'    => count($outOfStock),
                'low_stock_count'       => count($lowStock),
                'expired_batch_count'   => count($expiredBatches),
                'expiring_batch_count'  => count($expiringBatches),
                'dead_stock_count'      => count($deadStock),
                'overstock_count'       => count($overstock),
                'restock_count'         => count($restockRecommendations),
                'warranty_alert_count'  => count($warrantyAlerts),
                'maintenance_due_count' => count($maintenanceAlerts),
            ],
        ];
    }

    /**
     * Convert current active rule alerts into deduplicated rows in `notifications`.
     * Prevents repeated notifications during page refreshes by checking existing
     * unread or same-day notifications with the same canonical `alert_key`.
     */
    public static function syncNotifications(int $orgId): array
    {
        $analysis = self::analyzeAllAlerts($orgId, 'admin');
        $candidates = [];

        foreach ($analysis['out_of_stock'] as $item) {
            $candidates[] = [
                'target_role'    => 'all',
                'alert_type'     => 'out_of_stock',
                'alert_key'      => 'out_of_stock:product:' . $item['product_id'],
                'title'          => "Out of Stock: {$item['product_name']}",
                'message'        => "SKU {$item['sku']} has 0 {$item['unit_of_measure']} remaining (threshold: {$item['min_stock_threshold']}).",
                'severity'       => 'critical',
                'reference_type' => 'product',
                'reference_id'   => $item['product_id'],
            ];
        }

        foreach ($analysis['low_stock'] as $item) {
            $candidates[] = [
                'target_role'    => 'all',
                'alert_type'     => 'low_stock',
                'alert_key'      => 'low_stock:product:' . $item['product_id'],
                'title'          => "Low Stock: {$item['product_name']}",
                'message'        => "SKU {$item['sku']} has {$item['current_stock']} {$item['unit_of_measure']} left (threshold: {$item['min_stock_threshold']}).",
                'severity'       => 'warning',
                'reference_type' => 'product',
                'reference_id'   => $item['product_id'],
            ];
        }

        foreach ($analysis['expired_batches'] as $b) {
            $candidates[] = [
                'target_role'    => 'all',
                'alert_type'     => 'batch_expired',
                'alert_key'      => 'batch_expired:batch:' . $b['batch_id'],
                'title'          => "Expired Batch: {$b['product_name']}",
                'message'        => "Batch {$b['batch_number']} ({$b['sku']}) expired on {$b['expiry_date']} with {$b['quantity_remaining']} units remaining.",
                'severity'       => 'critical',
                'reference_type' => 'product_batch',
                'reference_id'   => $b['batch_id'],
            ];
        }

        foreach ($analysis['expiring_batches'] as $b) {
            $candidates[] = [
                'target_role'    => 'all',
                'alert_type'     => 'batch_expiring',
                'alert_key'      => 'batch_expiring:batch:' . $b['batch_id'],
                'title'          => "Expiring Soon: {$b['product_name']}",
                'message'        => "Batch {$b['batch_number']} expires in {$b['days_to_expiry']} day(s) ({$b['expiry_date']}). Qty: {$b['quantity_remaining']}.",
                'severity'       => 'warning',
                'reference_type' => 'product_batch',
                'reference_id'   => $b['batch_id'],
            ];
        }

        foreach ($analysis['dead_stock'] as $d) {
            $candidates[] = [
                'target_role'    => 'admin',
                'alert_type'     => 'dead_stock',
                'alert_key'      => 'dead_stock:product:' . $d['product_id'],
                'title'          => "Dead Stock: {$d['product_name']}",
                'message'        => "SKU {$d['sku']} ({$d['current_stock']} units) had no sales for {$d['days_idle']} days.",
                'severity'       => 'warning',
                'reference_type' => 'product',
                'reference_id'   => $d['product_id'],
            ];
        }

        foreach ($analysis['overstock'] as $o) {
            $candidates[] = [
                'target_role'    => 'admin',
                'alert_type'     => 'overstock',
                'alert_key'      => 'overstock:product:' . $o['product_id'],
                'title'          => "Overstock: {$o['product_name']}",
                'message'        => "SKU {$o['sku']} stock ({$o['current_stock']}) exceeds overstock limit ({$o['overstock_limit']}).",
                'severity'       => 'info',
                'reference_type' => 'product',
                'reference_id'   => $o['product_id'],
            ];
        }

        foreach ($analysis['restock_recommendations'] as $r) {
            $candidates[] = [
                'target_role'    => 'admin',
                'alert_type'     => 'restock_recommended',
                'alert_key'      => 'restock:product:' . $r['product_id'],
                'title'          => "Restock Suggested: {$r['product_name']}",
                'message'        => "Suggested purchase: {$r['suggested_purchase_qty']} {$r['unit_of_measure']} (ADS: {$r['avg_daily_sales']}/day, method: {$r['method']}).",
                'severity'       => 'info',
                'reference_type' => 'product',
                'reference_id'   => $r['product_id'],
            ];
        }

        foreach ($analysis['warranty_alerts'] as $w) {
            $isExp = ($w['state'] === 'expired');
            $candidates[] = [
                'target_role'    => 'admin',
                'alert_type'     => $isExp ? 'warranty_expired' : 'warranty_expiring',
                'alert_key'      => ($isExp ? 'warranty_expired:asset:' : 'warranty_expiring:asset:') . $w['asset_id'],
                'title'          => ($isExp ? 'Warranty Expired: ' : 'Warranty Expiring: ') . $w['asset_code'],
                'message'        => "{$w['asset_name']} warranty " . ($isExp ? "expired on {$w['warranty_expiry']}." : "expires in {$w['days_left']} day(s) ({$w['warranty_expiry']})."),
                'severity'       => $isExp ? 'critical' : 'warning',
                'reference_type' => 'asset',
                'reference_id'   => $w['asset_id'],
            ];
        }

        foreach ($analysis['maintenance_alerts'] as $m) {
            $isOver = ($m['state'] === 'overdue');
            $candidates[] = [
                'target_role'    => 'admin',
                'alert_type'     => $isOver ? 'maintenance_overdue' : 'maintenance_upcoming',
                'alert_key'      => ($isOver ? 'maintenance_overdue:record:' : 'maintenance_upcoming:record:') . $m['record_id'],
                'title'          => ($isOver ? 'Overdue Maintenance: ' : 'Upcoming Maintenance: ') . $m['asset_code'],
                'message'        => "{$m['asset_name']} ({$m['maintenance_type']}) " . ($isOver ? "was due on {$m['due_date']}." : "is due on {$m['due_date']} ({$m['days_until_due']} day(s))."),
                'severity'       => $isOver ? 'critical' : 'warning',
                'reference_type' => 'maintenance_record',
                'reference_id'   => $m['record_id'],
            ];
        }

        $pdo       = getDB();
        $created   = 0;
        $skipped   = 0;

        $checkStmt = $pdo->prepare(
            "SELECT id, is_read, message, severity
             FROM notifications
             WHERE organization_id = :org_id
               AND alert_key = :akey
               AND (is_read = 0 OR DATE(created_at) = CURDATE())
             ORDER BY id DESC
             LIMIT 1"
        );

        $updMsgStmt = $pdo->prepare(
            "UPDATE notifications SET title = :title, message = :msg, severity = :sev WHERE id = :id AND organization_id = :org_id"
        );

        $insStmt = $pdo->prepare(
            "INSERT INTO notifications
                (organization_id, target_user_id, target_role, alert_type, alert_key, title, message, severity, reference_type, reference_id, is_read)
             VALUES
                (:org_id, NULL, :trole, :atype, :akey, :title, :msg, :sev, :rtype, :rid, 0)"
        );

        foreach ($candidates as $c) {
            $checkStmt->execute([':org_id' => $orgId, ':akey' => $c['alert_key']]);
            $existing = $checkStmt->fetch();

            if ($existing) {
                // Keep unread notification message fresh without inserting duplicate rows
                if ((int) $existing['is_read'] === 0 && ($existing['message'] !== $c['message'] || $existing['severity'] !== $c['severity'])) {
                    $updMsgStmt->execute([
                        ':title'  => $c['title'],
                        ':msg'    => $c['message'],
                        ':sev'    => $c['severity'],
                        ':id'     => (int) $existing['id'],
                        ':org_id' => $orgId,
                    ]);
                }
                $skipped++;
                continue;
            }

            $insStmt->execute([
                ':org_id' => $orgId,
                ':trole'  => $c['target_role'],
                ':atype'  => $c['alert_type'],
                ':akey'   => $c['alert_key'],
                ':title'  => $c['title'],
                ':msg'    => $c['message'],
                ':sev'    => $c['severity'],
                ':rtype'  => $c['reference_type'],
                ':rid'    => $c['reference_id'],
            ]);
            $created++;
        }

        return [
            'evaluated_at'       => $analysis['evaluated_at'],
            'total_candidates'   => count($candidates),
            'created'            => $created,
            'skipped_duplicates' => $skipped,
            'summary'            => $analysis['summary'],
        ];
    }

    /**
     * List centralized notifications visible to the current role/user.
     */
    public static function listNotifications(int $orgId, int $userId, string $role, array $filters = []): array
    {
        $pdo = getDB();
        $allowedRoles = ($role === 'admin') ? "('all', 'admin')" : "('all', 'staff')";

        $where = [
            'organization_id = :org_id',
            "target_role IN {$allowedRoles}",
            '(target_user_id IS NULL OR target_user_id = :uid)',
        ];
        $params = [':org_id' => $orgId, ':uid' => $userId];

        $readFilter = cleanString($filters['read_state'] ?? '', 20);
        if ($readFilter === 'unread') {
            $where[] = 'is_read = 0';
        } elseif ($readFilter === 'read') {
            $where[] = 'is_read = 1';
        }

        $severity = cleanString($filters['severity'] ?? '', 20);
        if (in_array($severity, ['info', 'warning', 'critical'], true)) {
            $where[] = 'severity = :sev';
            $params[':sev'] = $severity;
        }

        $limit = min(100, max(5, (int) ($filters['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $stmt = $pdo->prepare(
            "SELECT id, alert_type, alert_key, title, message, severity, reference_type, reference_id, is_read, created_at
             FROM notifications
             WHERE {$whereSql}
             ORDER BY is_read ASC, created_at DESC, id DESC
             LIMIT :lim"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $unreadStmt = $pdo->prepare(
            "SELECT COUNT(*) AS cnt
             FROM notifications
             WHERE organization_id = :org_id
               AND target_role IN {$allowedRoles}
               AND (target_user_id IS NULL OR target_user_id = :uid)
               AND is_read = 0"
        );
        $unreadStmt->execute([':org_id' => $orgId, ':uid' => $userId]);
        $unreadCount = (int) ($unreadStmt->fetch()['cnt'] ?? 0);

        return [
            'items'        => $stmt->fetchAll(),
            'unread_count' => $unreadCount,
        ];
    }

    /**
     * Mark one notification as read (or unread) within tenant & role scope.
     */
    public static function markNotificationRead(int $orgId, int $userId, string $role, int $notifId, int $isRead = 1): array
    {
        if ($notifId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid notification ID is required.'];
        }

        $pdo = getDB();
        $allowedRoles = ($role === 'admin') ? "('all', 'admin')" : "('all', 'staff')";
        $state = $isRead ? 1 : 0;

        $stmt = $pdo->prepare(
            "UPDATE notifications
             SET is_read = :state
             WHERE id = :id
               AND organization_id = :org_id
               AND target_role IN {$allowedRoles}
               AND (target_user_id IS NULL OR target_user_id = :uid)"
        );
        $stmt->execute([
            ':state'  => $state,
            ':id'     => $notifId,
            ':org_id' => $orgId,
            ':uid'    => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            // Confirm whether it exists in org+role scope already in requested state
            $chk = $pdo->prepare(
                "SELECT id FROM notifications
                 WHERE id = :id AND organization_id = :org_id AND target_role IN {$allowedRoles}
                   AND (target_user_id IS NULL OR target_user_id = :uid) LIMIT 1"
            );
            $chk->execute([':id' => $notifId, ':org_id' => $orgId, ':uid' => $userId]);
            if (!$chk->fetch()) {
                return ['success' => false, 'status' => 404, 'error' => 'Notification not found.'];
            }
        }

        return ['success' => true, 'status' => 200, 'message' => $state ? 'Notification marked as read.' : 'Notification marked as unread.'];
    }

    /**
     * Mark all visible notifications as read for current role & organization.
     */
    public static function markAllNotificationsRead(int $orgId, int $userId, string $role): array
    {
        $pdo = getDB();
        $allowedRoles = ($role === 'admin') ? "('all', 'admin')" : "('all', 'staff')";

        $stmt = $pdo->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE organization_id = :org_id
               AND target_role IN {$allowedRoles}
               AND (target_user_id IS NULL OR target_user_id = :uid)
               AND is_read = 0"
        );
        $stmt->execute([':org_id' => $orgId, ':uid' => $userId]);

        return [
            'success' => true,
            'status'  => 200,
            'message' => 'All notifications marked as read.',
            'updated' => $stmt->rowCount(),
        ];
    }
}
