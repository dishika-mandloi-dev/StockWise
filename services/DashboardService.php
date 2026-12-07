<?php
/**
 * services/DashboardService.php
 *
 * Database-driven KPI, activity feed, and notification queries for Admin and Staff Dashboards.
 * Strictly enforces multi-tenant organization_id isolation and Admin vs Staff confidentiality.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/services/AlertService.php';

final class DashboardService
{
    /**
     * Fetch organization-wide KPIs, recent activity, and notifications for Admin.
     */
    public static function getAdminDashboard(int $orgId): array
    {
        $pdo = getDB();

        // Currency & alert thresholds from organization_settings
        $setStmt = $pdo->prepare(
            "SELECT currency_symbol, expiry_alert_days
             FROM organization_settings
             WHERE organization_id = :org_id
             LIMIT 1"
        );
        $setStmt->execute([':org_id' => $orgId]);
        $settings = $setStmt->fetch() ?: ['currency_symbol' => '₹', 'expiry_alert_days' => 30];
        $expiryDays = (int) ($settings['expiry_alert_days'] ?? 30);

        // Inventory KPIs
        $invStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_products,
                COALESCE(SUM(current_stock), 0) AS total_stock_units,
                COALESCE(SUM(current_stock * weighted_avg_cost), 0) AS total_inventory_value,
                SUM(CASE WHEN current_stock > 0 AND current_stock <= min_stock_threshold THEN 1 ELSE 0 END) AS low_stock_count,
                SUM(CASE WHEN current_stock = 0 THEN 1 ELSE 0 END) AS out_of_stock_count
             FROM products
             WHERE organization_id = :org_id AND status = 'active'"
        );
        $invStmt->execute([':org_id' => $orgId]);
        $inv = $invStmt->fetch() ?: [];

        // Expiring batches (compute cutoff date in PHP for strict native prepared-statement compatibility)
        $cutoffDate = (new DateTimeImmutable('+' . max(0, $expiryDays) . ' days'))->format('Y-m-d');
        $expStmt = $pdo->prepare(
            "SELECT COUNT(*) AS expiring_count
             FROM product_batches
             WHERE organization_id = :org_id
               AND status = 'active'
               AND quantity_remaining > 0
               AND expiry_date IS NOT NULL
               AND expiry_date <= :cutoff_date"
        );
        $expStmt->execute([
            ':org_id'      => $orgId,
            ':cutoff_date' => $cutoffDate,
        ]);
        $expCount = (int) ($expStmt->fetch()['expiring_count'] ?? 0);

        // Sales & Gross Profit KPIs (Confidential Admin-only)
        $salesStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN DATE(sale_date) = CURDATE() THEN total_amount ELSE 0 END), 0) AS today_sales,
                COALESCE(SUM(CASE WHEN YEAR(sale_date) = YEAR(CURDATE()) AND MONTH(sale_date) = MONTH(CURDATE()) THEN total_amount ELSE 0 END), 0) AS monthly_sales,
                COALESCE(SUM(CASE WHEN YEAR(sale_date) = YEAR(CURDATE()) AND MONTH(sale_date) = MONTH(CURDATE()) THEN gross_profit ELSE 0 END), 0) AS monthly_gross_profit
             FROM sales
             WHERE organization_id = :org_id AND status <> 'returned'"
        );
        $salesStmt->execute([':org_id' => $orgId]);
        $sales = $salesStmt->fetch() ?: [];

        // Assets & Maintenance KPIs
        $assetStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_assets,
                SUM(CASE WHEN status = 'under_maintenance' THEN 1 ELSE 0 END) AS assets_under_maintenance
             FROM assets
             WHERE organization_id = :org_id AND status <> 'retired'"
        );
        $assetStmt->execute([':org_id' => $orgId]);
        $assets = $assetStmt->fetch() ?: [];

        // Active Employees (Users)
        $empStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_users,
                SUM(CASE WHEN role = 'staff' AND status = 'active' THEN 1 ELSE 0 END) AS active_staff
             FROM users
             WHERE organization_id = :org_id"
        );
        $empStmt->execute([':org_id' => $orgId]);
        $emp = $empStmt->fetch() ?: [];

        // Purchases & Pending Supplier Dues (Admin-only)
        $purStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'confirmed' AND YEAR(purchase_date) = YEAR(CURDATE()) AND MONTH(purchase_date) = MONTH(CURDATE()) THEN total_amount ELSE 0 END), 0) AS monthly_purchases,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN (total_amount - paid_amount) ELSE 0 END), 0) AS pending_supplier_dues
             FROM purchases
             WHERE organization_id = :org_id"
        );
        $purStmt->execute([':org_id' => $orgId]);
        $pur = $purStmt->fetch() ?: [];

        // Recent Organization Activity (real activity_logs rows)
        $actStmt = $pdo->prepare(
            "SELECT al.id, al.action, al.entity_type, al.entity_id, al.created_at, u.full_name AS actor_name
             FROM activity_logs al
             LEFT JOIN users u ON u.id = al.user_id
             WHERE al.organization_id = :org_id
             ORDER BY al.created_at DESC, al.id DESC
             LIMIT 8"
        );
        $actStmt->execute([':org_id' => $orgId]);
        $activities = $actStmt->fetchAll();

        // Synchronize & fetch deduplicated Smart Alerts for Admin
        $syncRes       = AlertService::syncNotifications($orgId);
        $notifData     = AlertService::listNotifications($orgId, 0, 'admin', ['limit' => 8]);
        $notifications = $notifData['items'];

        return [
            'role'            => 'admin',
            'currency_symbol' => (string) ($settings['currency_symbol'] ?? '₹'),
            'kpis'            => [
                'total_products'           => (int) ($inv['total_products'] ?? 0),
                'total_stock_units'        => (float) ($inv['total_stock_units'] ?? 0),
                'total_inventory_value'    => (float) ($inv['total_inventory_value'] ?? 0),
                'low_stock_count'          => (int) ($inv['low_stock_count'] ?? 0),
                'out_of_stock_count'       => (int) ($inv['out_of_stock_count'] ?? 0),
                'expiring_count'           => $expCount,
                'today_sales'              => (float) ($sales['today_sales'] ?? 0),
                'monthly_sales'            => (float) ($sales['monthly_sales'] ?? 0),
                'monthly_gross_profit'     => (float) ($sales['monthly_gross_profit'] ?? 0),
                'total_assets'             => (int) ($assets['total_assets'] ?? 0),
                'assets_under_maintenance' => (int) ($assets['assets_under_maintenance'] ?? 0),
                'active_staff'             => (int) ($emp['active_staff'] ?? 0),
                'total_users'              => (int) ($emp['total_users'] ?? 0),
                'monthly_purchases'        => (float) ($pur['monthly_purchases'] ?? 0),
                'pending_supplier_dues'    => (float) ($pur['pending_supplier_dues'] ?? 0),
            ],
            'alert_summary'   => $syncRes['summary'] ?? [],
            'unread_alerts'   => $notifData['unread_count'] ?? 0,
            'recent_activity' => $activities,
            'notifications'   => $notifications,
        ];
    }

    /**
     * Fetch personal operational KPIs, assigned assets, and non-confidential alerts for Staff.
     * NEVER includes purchase_price, weighted_avg_cost, inventory_value, or gross_profit.
     */
    public static function getStaffDashboard(int $orgId, int $userId): array
    {
        $pdo = getDB();

        $setStmt = $pdo->prepare(
            "SELECT currency_symbol FROM organization_settings WHERE organization_id = :org_id LIMIT 1"
        );
        $setStmt->execute([':org_id' => $orgId]);
        $currencySymbol = (string) ($setStmt->fetch()['currency_symbol'] ?? '₹');

        // Staff personal today sales
        $saleStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS today_sales_count,
                COALESCE(SUM(total_amount), 0) AS today_sales_total
             FROM sales
             WHERE organization_id = :org_id
               AND created_by = :uid
               AND DATE(sale_date) = CURDATE()
               AND status <> 'returned'"
        );
        $saleStmt->execute([':org_id' => $orgId, ':uid' => $userId]);
        $sales = $saleStmt->fetch() ?: [];

        // Staff today stock movements
        $txStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN quantity_change > 0 THEN quantity_change ELSE 0 END), 0) AS stock_received_today,
                COALESCE(SUM(CASE WHEN quantity_change < 0 THEN ABS(quantity_change) ELSE 0 END), 0) AS stock_dispatched_today
             FROM stock_transactions
             WHERE organization_id = :org_id
               AND user_id = :uid
               AND DATE(created_at) = CURDATE()"
        );
        $txStmt->execute([':org_id' => $orgId, ':uid' => $userId]);
        $tx = $txStmt->fetch() ?: [];

        // Assigned assets (active assignments only)
        $assetStmt = $pdo->prepare(
            "SELECT a.asset_code, a.name, a.asset_condition, a.location, aa.assigned_at
             FROM asset_assignments aa
             INNER JOIN assets a ON a.id = aa.asset_id
             WHERE aa.organization_id = :org_id
               AND aa.assigned_to_user_id = :uid
               AND aa.returned_at IS NULL
             ORDER BY aa.assigned_at DESC"
        );
        $assetStmt->execute([':org_id' => $orgId, ':uid' => $userId]);
        $assignedAssets = $assetStmt->fetchAll();

        // Open reported asset issues by this staff user
        $issueStmt = $pdo->prepare(
            "SELECT COUNT(*) AS open_issues
             FROM asset_issues
             WHERE organization_id = :org_id
               AND reported_by_user_id = :uid
               AND status IN ('open', 'in_review')"
        );
        $issueStmt->execute([':org_id' => $orgId, ':uid' => $userId]);
        $openIssues = (int) ($issueStmt->fetch()['open_issues'] ?? 0);

        // Non-confidential inventory stock alerts (no cost/price fields!)
        $alertStmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN current_stock > 0 AND current_stock <= min_stock_threshold THEN 1 ELSE 0 END) AS low_stock_count,
                SUM(CASE WHEN current_stock = 0 THEN 1 ELSE 0 END) AS out_of_stock_count
             FROM products
             WHERE organization_id = :org_id AND status = 'active'"
        );
        $alertStmt->execute([':org_id' => $orgId]);
        $invAlerts = $alertStmt->fetch() ?: [];

        // Personal recent activity
        $actStmt = $pdo->prepare(
            "SELECT id, action, entity_type, entity_id, created_at
             FROM activity_logs
             WHERE organization_id = :org_id AND user_id = :uid
             ORDER BY created_at DESC, id DESC
             LIMIT 8"
        );
        $actStmt->execute([':org_id' => $orgId, ':uid' => $userId]);
        $activities = $actStmt->fetchAll();

        // Synchronize & fetch non-confidential Staff notifications
        AlertService::syncNotifications($orgId);
        $notifData     = AlertService::listNotifications($orgId, $userId, 'staff', ['limit' => 8]);
        $notifications = $notifData['items'];

        return [
            'role'            => 'staff',
            'currency_symbol' => $currencySymbol,
            'kpis'            => [
                'today_sales_count'      => (int) ($sales['today_sales_count'] ?? 0),
                'today_sales_total'      => (float) ($sales['today_sales_total'] ?? 0),
                'stock_received_today'   => (float) ($tx['stock_received_today'] ?? 0),
                'stock_dispatched_today' => (float) ($tx['stock_dispatched_today'] ?? 0),
                'assigned_assets_count'  => count($assignedAssets),
                'open_reported_issues'   => $openIssues,
                'low_stock_count'        => (int) ($invAlerts['low_stock_count'] ?? 0),
                'out_of_stock_count'     => (int) ($invAlerts['out_of_stock_count'] ?? 0),
            ],
            'unread_alerts'   => $notifData['unread_count'] ?? 0,
            'assigned_assets' => $assignedAssets,
            'recent_activity' => $activities,
            'notifications'   => $notifications,
        ];
    }
}
