<?php
/**
 * api/inventory.php
 *
 * JSON API for Batches, Stock Movements (stock-in, stock-out, damaged, lost, adjustments),
 * and immutable Stock Transaction History.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';

requireAuth(true);

$orgId  = currentOrgId();
$userId = currentUserId();
$role   = currentUserRole();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $resource = cleanString($_GET['resource'] ?? 'transactions', 40);

    switch ($resource) {
        case 'batches':
            $pid = !empty($_GET['product_id']) ? (int) $_GET['product_id'] : null;
            jsonResponse([
                'success' => true,
                'data'    => InventoryService::listBatches($orgId, $role, $pid),
            ]);

        case 'transactions':
            $data = InventoryService::listStockTransactions($orgId, $role, $_GET);
            jsonResponse(['success' => true, 'data' => $data]);

        default:
            jsonResponse(['success' => false, 'error' => 'Unknown inventory resource.'], 400);
    }
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

if ($action === 'stock_movement') {
    $res = InventoryService::recordManualMovement($orgId, $userId, $role, $body);
    $status = $res['status'] ?? ($res['success'] ? 200 : 400);
    unset($res['status']);
    jsonResponse($res, $status);
}

jsonResponse(['success' => false, 'error' => 'Unknown inventory action.'], 400);
