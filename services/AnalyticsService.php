<?php
/**
 * services/AnalyticsService.php
 *
 * Admin-only Business Analytics, Financial Reporting & Formula-Safe CSV Export.
 * Strictly separates Sales Revenue, Gross Profit (COGS snapshot), Inventory Valuation (WAC),
 * Purchase Spend, and Asset Maintenance Expenses.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/services/AlertService.php';

final class AnalyticsService
{
    public const GRANULARITIES = ['daily', 'monthly', 'yearly'];

    public const EXPORT_REPORTS = [
        'sales_trend',
        'category_valuation',
        'best_selling',
        'slow_moving',
        'dead_stock',
        'supplier_purchases',
        'stock_movements',
        'asset_status',
        'maintenance_expenses',
    ];

    /**
     * Validate and normalize date-range + granularity inputs.
     */
    public static function validateFilters(array $input): array
    {
        $granularity = cleanString($input['granularity'] ?? 'monthly', 20);
        if (!in_array($granularity, self::GRANULARITIES, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Granularity must be daily, monthly, or yearly.'];
        }

        $defaultFrom = ($granularity === 'yearly')
            ? (new DateTimeImmutable('first day of January this year'))->modify('-2 years')->format('Y-m-d')
            : (new DateTimeImmutable('-90 days'))->format('Y-m-d');
        $defaultTo = date('Y-m-d');

        $fromStr = cleanString($input['from_date'] ?? '', 20);
        $toStr   = cleanString($input['to_date'] ?? '', 20);

        $fromDate = $fromStr !== '' ? $fromStr : $defaultFrom;
        $toDate   = $toStr !== '' ? $toStr : $defaultTo;

        $fromObj = DateTimeImmutable::createFromFormat('Y-m-d', $fromDate);
        $fromErr = DateTimeImmutable::getLastErrors();
        if (!$fromObj || ($fromErr && ($fromErr['warning_count'] > 0 || $fromErr['error_count'] > 0))) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid from_date. Expected YYYY-MM-DD.'];
        }

        $toObj = DateTimeImmutable::createFromFormat('Y-m-d', $toDate);
        $toErr = DateTimeImmutable::getLastErrors();
        if (!$toObj || ($toErr && ($toErr['warning_count'] > 0 || $toErr['error_count'] > 0))) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid to_date. Expected YYYY-MM-DD.'];
        }

        if ($fromObj > $toObj) {
            return ['success' => false, 'status' => 422, 'error' => 'from_date cannot be after to_date.'];
        }

        return [
            'success'     => true,
            'from_date'   => $fromObj->format('Y-m-d'),
            'to_date'     => $toObj->format('Y-m-d'),
            'from_dt'     => $fromObj->format('Y-m-d 00:00:00'),
            'to_dt'       => $toObj->format('Y-m-d 23:59:59'),
            'granularity' => $granularity,
            'period_days' => max(1, (int) $fromObj->diff($toObj)->format('%a') + 1),
        ];
    }

    /**
     * Protect exported CSV cells against Spreadsheet Formula Injection (=, +, -, @, \t, \r).
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = str_replace(["\r\n", "\r"], "\n", (string) $value);
        if ($str === '') {
            return '';
        }

        // Neutralize leading formula triggers (including after leading tabs/spaces)
        if (preg_match('/^[\t ]*[=+\-@]/', $str) === 1 || $str[0] === "\t") {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Build complete Admin Business Analytics dataset using real MySQL aggregations.
     */
    public static function getAnalyticsReport(int $orgId, array $input = []): array
    {
        $filters = self::validateFilters($input);
        if (!$filters['success']) {
            return $filters;
        }

        $pdo         = getDB();
        $fromDate    = $filters['from_date'];
        $toDate      = $filters['to_date'];
        $fromDt      = $filters['from_dt'];
        $toDt        = $filters['to_dt'];
        $granularity = $filters['granularity'];

        $settings       = AlertService::getAlertSettings($orgId);
        $currencySymbol = $settings['currency_symbol'];
        $deadDays       = $settings['dead_stock_days'];

        // ---------------------------------------------------------------------
        // 1. Period Sales Revenue, COGS & Gross Profit
        // ---------------------------------------------------------------------
        $salesSumStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS invoice_count,
                COALESCE(SUM(total_amount), 0.00) AS total_revenue,
                COALESCE(SUM(total_cost), 0.00) AS total_cogs,
                COALESCE(SUM(gross_profit), 0.00) AS gross_profit
             FROM sales
             WHERE organization_id = :org_id
               AND status <> 'returned'
               AND sale_date BETWEEN :from_dt AND :to_dt"
        );
        $salesSumStmt->execute([':org_id' => $orgId, ':from_dt' => $fromDt, ':to_dt' => $toDt]);
        $salesSum = $salesSumStmt->fetch() ?: [];

        $invCount    = (int) ($salesSum['invoice_count'] ?? 0);
        $revenue     = round((float) ($salesSum['total_revenue'] ?? 0), 2);
        $cogs        = round((float) ($salesSum['total_cogs'] ?? 0), 2);
        $grossProfit = round((float) ($salesSum['gross_profit'] ?? 0), 2);
        $marginPct   = $revenue > 0.0 ? round(($grossProfit / $revenue) * 100, 2) : 0.0;
        $avgOrderVal = $invCount > 0 ? round($revenue / $invCount, 2) : 0.0;

        // ---------------------------------------------------------------------
        // 2. Daily / Monthly / Yearly Revenue & Gross Profit Trends
        // ---------------------------------------------------------------------
        $periodExpr = match ($granularity) {
            'daily'  => "DATE_FORMAT(sale_date, '%Y-%m-%d')",
            'yearly' => "DATE_FORMAT(sale_date, '%Y')",
            default  => "DATE_FORMAT(sale_date, '%Y-%m')",
        };

        $trendStmt = $pdo->prepare(
            "SELECT
                {$periodExpr} AS period_label,
                COUNT(*) AS invoice_count,
                COALESCE(SUM(total_amount), 0.00) AS revenue,
                COALESCE(SUM(total_cost), 0.00) AS cogs,
                COALESCE(SUM(gross_profit), 0.00) AS gross_profit
             FROM sales
             WHERE organization_id = :org_id
               AND status <> 'returned'
               AND sale_date BETWEEN :from_dt AND :to_dt
             GROUP BY {$periodExpr}
             ORDER BY period_label ASC"
        );
        $trendStmt->execute([':org_id' => $orgId, ':from_dt' => $fromDt, ':to_dt' => $toDt]);
        $salesTrend = [];
        foreach ($trendStmt->fetchAll() as $row) {
            $rev = round((float) $row['revenue'], 2);
            $gp  = round((float) $row['gross_profit'], 2);
            $salesTrend[] = [
                'period_label'  => (string) $row['period_label'],
                'invoice_count' => (int) $row['invoice_count'],
                'revenue'       => $rev,
                'cogs'          => round((float) $row['cogs'], 2),
                'gross_profit'  => $gp,
                'margin_pct'    => $rev > 0.0 ? round(($gp / $rev) * 100, 2) : 0.0,
            ];
        }

        // ---------------------------------------------------------------------
        // 3. Purchase Analysis & Supplier Purchase Summary (Date Filtered)
        // ---------------------------------------------------------------------
        $purSumStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS purchase_count,
                COALESCE(SUM(total_amount), 0.00) AS total_spend,
                COALESCE(SUM(paid_amount), 0.00) AS total_paid,
                COALESCE(SUM(total_amount - paid_amount), 0.00) AS pending_dues
             FROM purchases
             WHERE organization_id = :org_id
               AND status <> 'cancelled'
               AND purchase_date BETWEEN :from_d AND :to_d"
        );
        $purSumStmt->execute([':org_id' => $orgId, ':from_d' => $fromDate, ':to_d' => $toDate]);
        $purSum = $purSumStmt->fetch() ?: [];

        $purPeriodExpr = match ($granularity) {
            'daily'  => "DATE_FORMAT(purchase_date, '%Y-%m-%d')",
            'yearly' => "DATE_FORMAT(purchase_date, '%Y')",
            default  => "DATE_FORMAT(purchase_date, '%Y-%m')",
        };
        $purTrendStmt = $pdo->prepare(
            "SELECT
                {$purPeriodExpr} AS period_label,
                COUNT(*) AS purchase_count,
                COALESCE(SUM(total_amount), 0.00) AS total_spend
             FROM purchases
             WHERE organization_id = :org_id
               AND status <> 'cancelled'
               AND purchase_date BETWEEN :from_d AND :to_d
             GROUP BY {$purPeriodExpr}
             ORDER BY period_label ASC"
        );
        $purTrendStmt->execute([':org_id' => $orgId, ':from_d' => $fromDate, ':to_d' => $toDate]);
        $purchaseTrend = array_map(static fn(array $r): array => [
            'period_label'   => (string) $r['period_label'],
            'purchase_count' => (int) $r['purchase_count'],
            'total_spend'    => round((float) $r['total_spend'], 2),
        ], $purTrendStmt->fetchAll());

        $supStmt = $pdo->prepare(
            "SELECT
                sup.id AS supplier_id,
                sup.name AS supplier_name,
                COUNT(pu.id) AS purchase_count,
                COALESCE(SUM(pu.total_amount), 0.00) AS total_spend,
                COALESCE(SUM(pu.paid_amount), 0.00) AS total_paid,
                COALESCE(SUM(pu.total_amount - pu.paid_amount), 0.00) AS pending_dues,
                MAX(pu.purchase_date) AS last_purchase_date
             FROM suppliers sup
             INNER JOIN purchases pu
                ON pu.supplier_id = sup.id
               AND pu.organization_id = sup.organization_id
               AND pu.status <> 'cancelled'
               AND pu.purchase_date BETWEEN :from_d AND :to_d
             WHERE sup.organization_id = :org_id
             GROUP BY sup.id, sup.name
             ORDER BY total_spend DESC, sup.name ASC"
        );
        $supStmt->execute([':from_d' => $fromDate, ':to_d' => $toDate, ':org_id' => $orgId]);
        $supplierSummary = array_map(static fn(array $r): array => [
            'supplier_id'        => (int) $r['supplier_id'],
            'supplier_name'      => $r['supplier_name'],
            'purchase_count'     => (int) $r['purchase_count'],
            'total_spend'        => round((float) $r['total_spend'], 2),
            'total_paid'         => round((float) $r['total_paid'], 2),
            'pending_dues'       => round((float) $r['pending_dues'], 2),
            'last_purchase_date' => $r['last_purchase_date'],
        ], $supStmt->fetchAll());

        // ---------------------------------------------------------------------
        // 4. Current Inventory Valuation & Category-Wise Distribution
        // ---------------------------------------------------------------------
        $catStmt = $pdo->prepare(
            "SELECT
                c.id AS category_id,
                c.name AS category_name,
                COUNT(p.id) AS product_count,
                COALESCE(SUM(p.current_stock), 0.00) AS total_units,
                COALESCE(SUM(p.current_stock * p.weighted_avg_cost), 0.00) AS cost_value,
                COALESCE(SUM(p.current_stock * p.selling_price), 0.00) AS retail_value
             FROM categories c
             LEFT JOIN products p
                ON p.category_id = c.id
               AND p.organization_id = c.organization_id
               AND p.status = 'active'
             WHERE c.organization_id = :org_id AND c.status = 'active'
             GROUP BY c.id, c.name
             ORDER BY cost_value DESC, c.name ASC"
        );
        $catStmt->execute([':org_id' => $orgId]);
        $catRaw = $catStmt->fetchAll();

        $totalInvCost   = 0.0;
        $totalInvRetail = 0.0;
        $totalInvUnits  = 0.0;
        $totalActiveSku = 0;
        foreach ($catRaw as $cr) {
            $totalInvCost   += (float) $cr['cost_value'];
            $totalInvRetail += (float) $cr['retail_value'];
            $totalInvUnits  += (float) $cr['total_units'];
            $totalActiveSku += (int) $cr['product_count'];
        }

        $categoryDistribution = [];
        foreach ($catRaw as $cr) {
            $cv = round((float) $cr['cost_value'], 2);
            $rv = round((float) $cr['retail_value'], 2);
            $categoryDistribution[] = [
                'category_id'   => (int) $cr['category_id'],
                'category_name' => $cr['category_name'],
                'product_count' => (int) $cr['product_count'],
                'total_units'   => round((float) $cr['total_units'], 2),
                'cost_value'    => $cv,
                'retail_value'  => $rv,
                'share_pct'     => $totalInvCost > 0.0 ? round(($cv / $totalInvCost) * 100, 2) : 0.0,
            ];
        }

        // ---------------------------------------------------------------------
        // 5. Best-Selling & Slow-Moving Products (Date Filtered)
        // ---------------------------------------------------------------------
        $bestStmt = $pdo->prepare(
            "SELECT
                p.id AS product_id, p.sku, p.name AS product_name, p.unit_of_measure,
                SUM(si.quantity - si.returned_quantity) AS units_sold,
                COALESCE(SUM(si.line_total), 0.00) AS sales_revenue,
                COALESCE(SUM(si.line_total - ((si.quantity - si.returned_quantity) * si.unit_cost_snapshot)), 0.00) AS est_profit
             FROM sale_items si
             INNER JOIN sales s ON s.id = si.sale_id
             INNER JOIN products p ON p.id = si.product_id
             WHERE s.organization_id = :org_id
               AND s.status <> 'returned'
               AND s.sale_date BETWEEN :from_dt AND :to_dt
             GROUP BY p.id, p.sku, p.name, p.unit_of_measure
             HAVING units_sold > 0
             ORDER BY units_sold DESC, sales_revenue DESC
             LIMIT 10"
        );
        $bestStmt->execute([':org_id' => $orgId, ':from_dt' => $fromDt, ':to_dt' => $toDt]);
        $bestSelling = array_map(static fn(array $r): array => [
            'product_id'      => (int) $r['product_id'],
            'sku'             => $r['sku'],
            'product_name'    => $r['product_name'],
            'unit_of_measure' => $r['unit_of_measure'],
            'units_sold'      => round((float) $r['units_sold'], 2),
            'sales_revenue'   => round((float) $r['sales_revenue'], 2),
            'est_profit'      => round((float) $r['est_profit'], 2),
        ], $bestStmt->fetchAll());

        $slowStmt = $pdo->prepare(
            "SELECT
                p.id AS product_id, p.sku, p.name AS product_name, p.unit_of_measure,
                p.current_stock, p.weighted_avg_cost,
                COALESCE(SUM(CASE WHEN s.id IS NOT NULL THEN (si.quantity - si.returned_quantity) ELSE 0 END), 0.00) AS units_sold
             FROM products p
             LEFT JOIN sale_items si ON si.product_id = p.id
             LEFT JOIN sales s
                ON s.id = si.sale_id
               AND s.organization_id = p.organization_id
               AND s.status <> 'returned'
               AND s.sale_date BETWEEN :from_dt AND :to_dt
             WHERE p.organization_id = :org_id
               AND p.status = 'active'
               AND p.current_stock > 0
             GROUP BY p.id, p.sku, p.name, p.unit_of_measure, p.current_stock, p.weighted_avg_cost
             ORDER BY units_sold ASC, (p.current_stock * p.weighted_avg_cost) DESC
             LIMIT 10"
        );
        $slowStmt->execute([':from_dt' => $fromDt, ':to_dt' => $toDt, ':org_id' => $orgId]);
        $slowMoving = array_map(static fn(array $r): array => [
            'product_id'      => (int) $r['product_id'],
            'sku'             => $r['sku'],
            'product_name'    => $r['product_name'],
            'unit_of_measure' => $r['unit_of_measure'],
            'current_stock'   => round((float) $r['current_stock'], 2),
            'units_sold'      => round((float) $r['units_sold'], 2),
            'stock_value'     => round((float) $r['current_stock'] * (float) $r['weighted_avg_cost'], 2),
        ], $slowStmt->fetchAll());

        // ---------------------------------------------------------------------
        // 6. Dead-Stock Valuation (Reusing AlertService dead-stock rule)
        // ---------------------------------------------------------------------
        $alertSnapshot = AlertService::analyzeAllAlerts($orgId, 'admin');
        $deadStock     = $alertSnapshot['dead_stock'] ?? [];
        $deadStockVal  = 0.0;
        foreach ($deadStock as $ds) {
            $deadStockVal += (float) ($ds['tied_up_capital'] ?? 0);
        }

        // ---------------------------------------------------------------------
        // 7. Stock-In & Stock-Out Trends (stock_transactions)
        // ---------------------------------------------------------------------
        $txExpr = match ($granularity) {
            'daily'  => "DATE_FORMAT(created_at, '%Y-%m-%d')",
            'yearly' => "DATE_FORMAT(created_at, '%Y')",
            default  => "DATE_FORMAT(created_at, '%Y-%m')",
        };
        $txStmt = $pdo->prepare(
            "SELECT
                {$txExpr} AS period_label,
                COALESCE(SUM(CASE WHEN quantity_change > 0 THEN quantity_change ELSE 0 END), 0.00) AS stock_in_units,
                COALESCE(SUM(CASE WHEN quantity_change < 0 THEN ABS(quantity_change) ELSE 0 END), 0.00) AS stock_out_units,
                COUNT(*) AS tx_count
             FROM stock_transactions
             WHERE organization_id = :org_id
               AND created_at BETWEEN :from_dt AND :to_dt
             GROUP BY {$txExpr}
             ORDER BY period_label ASC"
        );
        $txStmt->execute([':org_id' => $orgId, ':from_dt' => $fromDt, ':to_dt' => $toDt]);
        $stockMovementTrend = array_map(static fn(array $r): array => [
            'period_label'    => (string) $r['period_label'],
            'stock_in_units'  => round((float) $r['stock_in_units'], 2),
            'stock_out_units' => round((float) $r['stock_out_units'], 2),
            'tx_count'        => (int) $r['tx_count'],
        ], $txStmt->fetchAll());

        // ---------------------------------------------------------------------
        // 8. Asset Status Distribution, Utilization & Maintenance Expenses
        // ---------------------------------------------------------------------
        $astStmt = $pdo->prepare(
            "SELECT status, COUNT(*) AS asset_count, COALESCE(SUM(purchase_value), 0.00) AS total_value
             FROM assets
             WHERE organization_id = :org_id
             GROUP BY status
             ORDER BY asset_count DESC"
        );
        $astStmt->execute([':org_id' => $orgId]);

        $assetStatusList   = [];
        $activeAssets      = 0;
        $assignedAssets    = 0;
        $activeAssetValue  = 0.0;
        $assignedValue     = 0.0;
        foreach ($astStmt->fetchAll() as $ar) {
            $cnt = (int) $ar['asset_count'];
            $val = round((float) $ar['total_value'], 2);
            $st  = (string) $ar['status'];
            $assetStatusList[] = ['status' => $st, 'asset_count' => $cnt, 'total_value' => $val];

            if ($st !== 'retired') {
                $activeAssets     += $cnt;
                $activeAssetValue += $val;
            }
            if ($st === 'assigned') {
                $assignedAssets += $cnt;
                $assignedValue  += $val;
            }
        }
        $utilizationPct = $activeAssets > 0 ? round(($assignedAssets / $activeAssets) * 100, 2) : 0.0;

        $mntExpr = match ($granularity) {
            'daily'  => "DATE_FORMAT(service_date, '%Y-%m-%d')",
            'yearly' => "DATE_FORMAT(service_date, '%Y')",
            default  => "DATE_FORMAT(service_date, '%Y-%m')",
        };
        $mntTrendStmt = $pdo->prepare(
            "SELECT
                {$mntExpr} AS period_label,
                COUNT(*) AS record_count,
                COALESCE(SUM(cost), 0.00) AS expense_total
             FROM maintenance_records
             WHERE organization_id = :org_id
               AND status <> 'cancelled'
               AND service_date BETWEEN :from_d AND :to_d
             GROUP BY {$mntExpr}
             ORDER BY period_label ASC"
        );
        $mntTrendStmt->execute([':org_id' => $orgId, ':from_d' => $fromDate, ':to_d' => $toDate]);
        $maintenanceTrend = array_map(static fn(array $r): array => [
            'period_label'  => (string) $r['period_label'],
            'record_count'  => (int) $r['record_count'],
            'expense_total' => round((float) $r['expense_total'], 2),
        ], $mntTrendStmt->fetchAll());

        $mntTypeStmt = $pdo->prepare(
            "SELECT maintenance_type, COUNT(*) AS record_count, COALESCE(SUM(cost), 0.00) AS expense_total
             FROM maintenance_records
             WHERE organization_id = :org_id
               AND status <> 'cancelled'
               AND service_date BETWEEN :from_d AND :to_d
             GROUP BY maintenance_type
             ORDER BY expense_total DESC"
        );
        $mntTypeStmt->execute([':org_id' => $orgId, ':from_d' => $fromDate, ':to_d' => $toDate]);
        $maintenanceByType = [];
        $totalMaintExpense = 0.0;
        $totalMaintTickets = 0;
        foreach ($mntTypeStmt->fetchAll() as $mt) {
            $exp = round((float) $mt['expense_total'], 2);
            $cnt = (int) $mt['record_count'];
            $totalMaintExpense += $exp;
            $totalMaintTickets += $cnt;
            $maintenanceByType[] = [
                'maintenance_type' => (string) $mt['maintenance_type'],
                'record_count'     => $cnt,
                'expense_total'    => $exp,
            ];
        }

        return [
            'success'         => true,
            'currency_symbol' => $currencySymbol,
            'filters'         => [
                'from_date'       => $fromDate,
                'to_date'         => $toDate,
                'granularity'     => $granularity,
                'dead_stock_days' => $deadDays,
            ],
            'summary' => [
                'invoice_count'          => $invCount,
                'sales_revenue'          => $revenue,
                'sales_cogs'             => $cogs,
                'gross_profit'           => $grossProfit,
                'gross_margin_pct'       => $marginPct,
                'avg_order_value'        => $avgOrderVal,
                'purchase_count'         => (int) ($purSum['purchase_count'] ?? 0),
                'purchase_spend'         => round((float) ($purSum['total_spend'] ?? 0), 2),
                'pending_supplier_dues'  => round((float) ($purSum['pending_dues'] ?? 0), 2),
                'active_sku_count'       => $totalActiveSku,
                'total_stock_units'      => round($totalInvUnits, 2),
                'inventory_cost_value'   => round($totalInvCost, 2),
                'inventory_retail_value' => round($totalInvRetail, 2),
                'dead_stock_count'       => count($deadStock),
                'dead_stock_value'       => round($deadStockVal, 2),
                'active_assets'          => $activeAssets,
                'assigned_assets'        => $assignedAssets,
                'asset_utilization_pct'  => $utilizationPct,
                'active_asset_value'     => round($activeAssetValue, 2),
                'assigned_asset_value'   => round($assignedValue, 2),
                'maintenance_tickets'    => $totalMaintTickets,
                'maintenance_expense'    => round($totalMaintExpense, 2),
            ],
            'sales_trend'            => $salesTrend,
            'purchase_trend'         => $purchaseTrend,
            'supplier_summary'       => $supplierSummary,
            'category_distribution'  => $categoryDistribution,
            'best_selling'           => $bestSelling,
            'slow_moving'            => $slowMoving,
            'dead_stock'             => $deadStock,
            'stock_movement_trend'   => $stockMovementTrend,
            'asset_status'           => $assetStatusList,
            'maintenance_trend'      => $maintenanceTrend,
            'maintenance_by_type'    => $maintenanceByType,
        ];
    }

    /**
     * Build headers + formula-safe rows for CSV export.
     */
    public static function getCsvExportData(int $orgId, string $reportKey, array $input = []): array
    {
        if (!in_array($reportKey, self::EXPORT_REPORTS, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid CSV report type requested.'];
        }

        $report = self::getAnalyticsReport($orgId, $input);
        if (empty($report['success'])) {
            return $report;
        }

        $headers = [];
        $rows    = [];

        switch ($reportKey) {
            case 'sales_trend':
                $headers = ['Period', 'Invoices', 'Sales Revenue', 'COGS', 'Gross Profit', 'Margin %'];
                foreach ($report['sales_trend'] as $r) {
                    $rows[] = [$r['period_label'], $r['invoice_count'], $r['revenue'], $r['cogs'], $r['gross_profit'], $r['margin_pct']];
                }
                break;

            case 'category_valuation':
                $headers = ['Category', 'Active Products', 'Total Units', 'Inventory Cost Value (WAC)', 'Retail Value', 'Cost Share %'];
                foreach ($report['category_distribution'] as $r) {
                    $rows[] = [$r['category_name'], $r['product_count'], $r['total_units'], $r['cost_value'], $r['retail_value'], $r['share_pct']];
                }
                break;

            case 'best_selling':
                $headers = ['SKU', 'Product Name', 'Unit', 'Net Units Sold', 'Sales Revenue', 'Estimated Gross Profit'];
                foreach ($report['best_selling'] as $r) {
                    $rows[] = [$r['sku'], $r['product_name'], $r['unit_of_measure'], $r['units_sold'], $r['sales_revenue'], $r['est_profit']];
                }
                break;

            case 'slow_moving':
                $headers = ['SKU', 'Product Name', 'Unit', 'Current Stock', 'Units Sold in Range', 'Stock Cost Value'];
                foreach ($report['slow_moving'] as $r) {
                    $rows[] = [$r['sku'], $r['product_name'], $r['unit_of_measure'], $r['current_stock'], $r['units_sold'], $r['stock_value']];
                }
                break;

            case 'dead_stock':
                $headers = ['SKU', 'Product Name', 'Current Stock', 'Last Sale Date', 'Days Idle', 'Tied-up Capital'];
                foreach ($report['dead_stock'] as $r) {
                    $rows[] = [$r['sku'], $r['product_name'], $r['current_stock'], $r['last_sale_date'] ?? 'Never Sold', $r['days_idle'], $r['tied_up_capital']];
                }
                break;

            case 'supplier_purchases':
                $headers = ['Supplier', 'Purchases', 'Total Spend', 'Total Paid', 'Pending Dues', 'Last Purchase Date'];
                foreach ($report['supplier_summary'] as $r) {
                    $rows[] = [$r['supplier_name'], $r['purchase_count'], $r['total_spend'], $r['total_paid'], $r['pending_dues'], $r['last_purchase_date']];
                }
                break;

            case 'stock_movements':
                $headers = ['Period', 'Stock-In Units', 'Stock-Out Units', 'Transaction Count'];
                foreach ($report['stock_movement_trend'] as $r) {
                    $rows[] = [$r['period_label'], $r['stock_in_units'], $r['stock_out_units'], $r['tx_count']];
                }
                break;

            case 'asset_status':
                $headers = ['Asset Status', 'Asset Count', 'Purchase Value'];
                foreach ($report['asset_status'] as $r) {
                    $rows[] = [$r['status'], $r['asset_count'], $r['total_value']];
                }
                break;

            case 'maintenance_expenses':
                $headers = ['Maintenance Type', 'Ticket Count', 'Total Expense'];
                foreach ($report['maintenance_by_type'] as $r) {
                    $rows[] = [$r['maintenance_type'], $r['record_count'], $r['expense_total']];
                }
                break;
        }

        $safeRows = [];
        foreach ($rows as $row) {
            $safeRows[] = array_map([self::class, 'sanitizeCsvCell'], $row);
        }

        return [
            'success'  => true,
            'filename' => "stockwise_{$reportKey}_{$report['filters']['from_date']}_to_{$report['filters']['to_date']}.csv",
            'headers'  => array_map([self::class, 'sanitizeCsvCell'], $headers),
            'rows'     => $safeRows,
        ];
    }
}
