<?php
/**
 * api/sales.php
 *
 * JSON API for Customers, Multi-Product Sales, Sales History, and Sales Returns.
 * Enforces CSRF, multi-tenant isolation, and Admin vs Staff RBAC permissions.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/SaleService.php';

requireAuth(true);

$orgId  = currentOrgId();
$userId = currentUserId();
$role   = currentUserRole();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $resource = cleanString($_GET['resource'] ?? 'sales', 30);

    switch ($resource) {
        case 'customers':
            $rows = SaleService::listCustomers($orgId, (string) ($_GET['search'] ?? ''));
            if ($role !== 'admin') {
                foreach ($rows as &$r) {
                    unset($r['total_spent']);
                }
                unset($r);
            }
            jsonResponse(['success' => true, 'data' => $rows]);

        case 'sales':
            $data = SaleService::listSales($orgId, $userId, $role, $_GET);
            jsonResponse(['success' => true, 'data' => $data]);

        case 'detail':
            $saleId = (int) ($_GET['id'] ?? 0);
            if ($saleId <= 0) {
                jsonResponse(['success' => false, 'error' => 'Valid sale ID is required.'], 422);
            }
            $detail = SaleService::getSaleDetail($orgId, $userId, $role, $saleId);
            if (!$detail) {
                jsonResponse(['success' => false, 'error' => 'Sale invoice not found.'], 404);
            }
            jsonResponse(['success' => true, 'data' => $detail]);

        default:
            jsonResponse(['success' => false, 'error' => 'Unknown sales resource.'], 400);
    }
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'create_customer':
        $res = SaleService::createCustomer($orgId, $userId, $body);
        break;

    case 'update_customer':
        $res = SaleService::updateCustomer($orgId, $userId, (int) ($body['customer_id'] ?? 0), $body);
        break;

    case 'create_sale':
        $res = SaleService::createSale($orgId, $userId, $body);
        break;

    case 'process_return':
        requireRole(['admin'], true);
        $res = SaleService::processReturn($orgId, $userId, $body);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown sales action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
