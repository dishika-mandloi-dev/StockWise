<?php
/**
 * api/purchases.php
 *
 * Admin-only JSON API for multi-product Purchase Orders, Confirmation,
 * Cancellation, Payment Recording, and Purchase Reports.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/PurchaseService.php';

requireRole(['admin'], true);

$orgId   = currentOrgId();
$adminId = currentUserId();
$method  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $resource = cleanString($_GET['resource'] ?? 'list', 30);
    if ($resource === 'detail') {
        $purId = (int) ($_GET['id'] ?? 0);
        if ($purId <= 0) {
            jsonResponse(['success' => false, 'error' => 'Valid purchase ID is required.'], 422);
        }
        $detail = PurchaseService::getPurchaseDetail($orgId, $purId);
        if (!$detail) {
            jsonResponse(['success' => false, 'error' => 'Purchase order not found.'], 404);
        }
        jsonResponse(['success' => true, 'data' => $detail]);
    }

    jsonResponse([
        'success' => true,
        'data'    => PurchaseService::listPurchases($orgId, $_GET),
    ]);
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'create':
        $res = PurchaseService::createPurchase($orgId, $adminId, $body);
        break;

    case 'confirm':
        $res = PurchaseService::confirmPurchase($orgId, $adminId, (int) ($body['purchase_id'] ?? 0));
        break;

    case 'cancel':
        $res = PurchaseService::cancelPurchase($orgId, $adminId, (int) ($body['purchase_id'] ?? 0));
        break;

    case 'record_payment':
        $res = PurchaseService::recordPayment(
            $orgId,
            $adminId,
            (int) ($body['purchase_id'] ?? 0),
            (float) ($body['amount'] ?? 0)
        );
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown purchase action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
