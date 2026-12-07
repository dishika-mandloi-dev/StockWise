<?php
/**
 * api/logs.php
 *
 * JSON API for immutable Activity Audit Logs.
 * Admin: Organization-wide logs with actor/entity/date filtering and JSON diff snapshots.
 * Staff: Strictly own activity history only (no other users or financial snapshots).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/AuditLogService.php';

requireAuth(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$orgId    = currentOrgId();
$userId   = currentUserId();
$role     = currentUserRole();
$resource = cleanString($_GET['resource'] ?? 'list', 30);

try {
    if ($resource === 'filters') {
        jsonResponse(['success' => true, 'data' => AuditLogService::getFilterOptions($orgId, $userId, $role)]);
    }

    jsonResponse(['success' => true, 'data' => AuditLogService::listLogs($orgId, $userId, $role, $_GET)]);
} catch (Throwable $e) {
    error_log('[StockWise Logs API] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Failed to load activity logs.'], 500);
}
