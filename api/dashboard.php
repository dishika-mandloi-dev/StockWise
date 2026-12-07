<?php
/**
 * api/dashboard.php
 *
 * Returns database-driven KPIs, recent activity, and notifications
 * tailored strictly to the authenticated user's role and organization.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/DashboardService.php';

requireAuth(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$orgId  = currentOrgId();
$userId = currentUserId();
$role   = currentUserRole();

try {
    if ($role === 'admin') {
        $data = DashboardService::getAdminDashboard($orgId);
    } else {
        $data = DashboardService::getStaffDashboard($orgId, $userId);
    }

    jsonResponse(['success' => true, 'data' => $data]);
} catch (Throwable $e) {
    error_log('[StockWise Dashboard API] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to load dashboard metrics.'], 500);
}
