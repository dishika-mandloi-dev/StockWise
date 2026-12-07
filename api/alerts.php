<?php
/**
 * api/alerts.php
 *
 * JSON API for Rule-Based Smart Business Features, Alert Thresholds,
 * and Centralized Notification Center (with strict deduplication & RBAC).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/AlertService.php';

requireAuth(true);

$orgId  = currentOrgId();
$userId = currentUserId();
$role   = currentUserRole();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $resource = cleanString($_GET['resource'] ?? 'notifications', 30);

    try {
        if ($resource === 'notifications') {
            $sync = ($_GET['sync'] ?? '1') !== '0';
            if ($sync) {
                AlertService::syncNotifications($orgId);
            }
            $data = AlertService::listNotifications($orgId, $userId, $role, $_GET);
            jsonResponse(['success' => true, 'data' => $data]);
        }

        if ($resource === 'overview') {
            // Staff receives ONLY non-confidential stock & batch expiry alerts
            $analysis = AlertService::analyzeAllAlerts($orgId, $role);
            if ($role !== 'admin') {
                unset($analysis['settings']);
            }
            jsonResponse(['success' => true, 'data' => $analysis]);
        }

        if ($resource === 'settings') {
            requireRole(['admin'], true);
            jsonResponse(['success' => true, 'data' => AlertService::getAlertSettings($orgId)]);
        }

        jsonResponse(['success' => false, 'error' => 'Unknown alerts resource.'], 400);
    } catch (Throwable $e) {
        error_log('[StockWise Alerts API GET] ' . $e->getMessage());
        jsonResponse(['success' => false, 'error' => 'Failed to evaluate alerts.'], 500);
    }
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'scan_now':
        $syncRes = AlertService::syncNotifications($orgId);
        $listRes = AlertService::listNotifications($orgId, $userId, $role, ['limit' => 50]);
        $res = [
            'success' => true,
            'status'  => 200,
            'message' => "Alert scan complete: {$syncRes['created']} new alert(s), {$syncRes['skipped_duplicates']} duplicate(s) skipped.",
            'data'    => array_merge($syncRes, $listRes),
        ];
        break;

    case 'mark_read':
        $isRead = isset($body['is_read']) ? ((int) $body['is_read'] ? 1 : 0) : 1;
        $res = AlertService::markNotificationRead($orgId, $userId, $role, (int) ($body['notification_id'] ?? 0), $isRead);
        break;

    case 'mark_all_read':
        $res = AlertService::markAllNotificationsRead($orgId, $userId, $role);
        break;

    case 'update_settings':
        requireRole(['admin'], true);
        $res = AlertService::updateAlertSettings($orgId, $userId, $body);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown alerts action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
