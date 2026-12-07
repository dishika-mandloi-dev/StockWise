<?php
/**
 * api/suppliers.php
 *
 * Admin-only JSON API for Supplier directory, search, and purchase history.
 * Staff are strictly blocked (403) because supplier invoices expose confidential costs.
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
        $supId = (int) ($_GET['id'] ?? 0);
        if ($supId <= 0) {
            jsonResponse(['success' => false, 'error' => 'Valid supplier ID is required.'], 422);
        }
        $detail = PurchaseService::getSupplierDetail($orgId, $supId);
        if (!$detail) {
            jsonResponse(['success' => false, 'error' => 'Supplier not found.'], 404);
        }
        jsonResponse(['success' => true, 'data' => $detail]);
    }

    jsonResponse([
        'success' => true,
        'data'    => PurchaseService::listSuppliers($orgId, $_GET),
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
        $res = PurchaseService::createSupplier($orgId, $adminId, $body);
        break;

    case 'update':
        $res = PurchaseService::updateSupplier($orgId, $adminId, (int) ($body['supplier_id'] ?? 0), $body);
        break;

    case 'toggle_status':
        $res = PurchaseService::setSupplierStatus(
            $orgId,
            $adminId,
            (int) ($body['supplier_id'] ?? 0),
            cleanString($body['status'] ?? '', 20)
        );
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown supplier action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
