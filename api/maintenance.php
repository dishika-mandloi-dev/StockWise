<?php
/**
 * api/maintenance.php
 *
 * JSON API for Asset Maintenance Schedules/Expenses (Admin-only)
 * and Asset Issue Reporting (Staff & Admin) + Issue Resolution (Admin-only).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/MaintenanceService.php';

requireAuth(true);

$orgId  = currentOrgId();
$userId = currentUserId();
$role   = currentUserRole();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $resource = cleanString($_GET['resource'] ?? 'records', 30);

    if ($resource === 'issues') {
        jsonResponse([
            'success' => true,
            'data'    => MaintenanceService::listIssues($orgId, $userId, $role, $_GET),
        ]);
    }

    requireRole(['admin'], true);
    jsonResponse([
        'success' => true,
        'data'    => MaintenanceService::listMaintenanceRecords($orgId, $_GET),
    ]);
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'report_issue':
        $res = MaintenanceService::reportIssue($orgId, $userId, $role, $body);
        break;

    case 'resolve_issue':
        requireRole(['admin'], true);
        $res = MaintenanceService::resolveIssue($orgId, $userId, (int) ($body['issue_id'] ?? 0), $body);
        break;

    case 'create_record':
        requireRole(['admin'], true);
        $res = MaintenanceService::createMaintenanceRecord($orgId, $userId, $body);
        break;

    case 'update_record':
        requireRole(['admin'], true);
        $res = MaintenanceService::updateMaintenanceStatus($orgId, $userId, (int) ($body['record_id'] ?? 0), $body);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown maintenance action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
