<?php
/**
 * api/products.php
 *
 * JSON API for Product Categories and Products CRUD, SKU generation,
 * search/filter/sort/pagination, and product detail views.
 * Admin-only writes; Staff reads omit purchase_price and weighted_avg_cost.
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
    $resource = cleanString($_GET['resource'] ?? 'products', 40);

    switch ($resource) {
        case 'categories':
            $activeOnly = !empty($_GET['active_only']);
            jsonResponse([
                'success' => true,
                'data'    => InventoryService::listCategories($orgId, $activeOnly),
            ]);

        case 'products':
            $data = InventoryService::listProducts($orgId, $role, $_GET);
            jsonResponse(['success' => true, 'data' => $data]);

        case 'detail':
            $productId = (int) ($_GET['id'] ?? 0);
            if ($productId <= 0) {
                jsonResponse(['success' => false, 'error' => 'Valid product ID is required.'], 422);
            }
            $detail = InventoryService::getProductDetail($orgId, $role, $productId);
            if (!$detail) {
                jsonResponse(['success' => false, 'error' => 'Product not found.'], 404);
            }
            jsonResponse(['success' => true, 'data' => $detail]);

        case 'generate_sku':
            requireRole(['admin'], true);
            $name = cleanString($_GET['name'] ?? '', 100);
            jsonResponse([
                'success' => true,
                'data'    => ['sku' => InventoryService::generateUniqueSku($orgId, $name)],
            ]);

        default:
            jsonResponse(['success' => false, 'error' => 'Unknown resource.'], 400);
    }
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

// All Product & Category write operations are strictly Admin-only
requireRole(['admin'], true);

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'create_category':
        $res = InventoryService::createCategory($orgId, $userId, $body);
        break;

    case 'update_category':
        $res = InventoryService::updateCategory($orgId, $userId, (int) ($body['category_id'] ?? 0), $body);
        break;

    case 'toggle_category':
        $res = InventoryService::setCategoryStatus(
            $orgId,
            $userId,
            (int) ($body['category_id'] ?? 0),
            cleanString($body['status'] ?? '', 20)
        );
        break;

    case 'create_product':
        $res = InventoryService::createProduct($orgId, $userId, $body);
        break;

    case 'update_product':
        $res = InventoryService::updateProduct($orgId, $userId, (int) ($body['product_id'] ?? 0), $body);
        break;

    case 'toggle_product':
        $res = InventoryService::setProductStatus(
            $orgId,
            $userId,
            (int) ($body['product_id'] ?? 0),
            cleanString($body['status'] ?? '', 20)
        );
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown product action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
