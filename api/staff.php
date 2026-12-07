<?php
/**
 * api/staff.php
 *
 * Admin-only JSON API for managing Staff accounts within the Admin's organization.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/StaffService.php';

// Strict RBAC: Admin role only
requireRole(['admin'], true);

$orgId   = currentOrgId();
$adminId = currentUserId();
$method  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $staff = StaffService::listStaff($orgId);
    jsonResponse(['success' => true, 'data' => $staff]);
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'create':
        $res = StaffService::createStaff($orgId, $adminId, $body);
        break;

    case 'update':
        $staffId = (int) ($body['staff_id'] ?? 0);
        $res = StaffService::updateStaff($orgId, $adminId, $staffId, $body);
        break;

    case 'toggle_status':
        $staffId = (int) ($body['staff_id'] ?? 0);
        $newStatus = cleanString($body['status'] ?? '', 20);
        $res = StaffService::setStaffStatus($orgId, $adminId, $staffId, $newStatus);
        break;

    case 'reset_password':
        $staffId = (int) ($body['staff_id'] ?? 0);
        $newPass = (string) ($body['new_password'] ?? '');
        $res = StaffService::resetStaffPassword($orgId, $adminId, $staffId, $newPass);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown staff action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
