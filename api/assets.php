<?php
/**
 * api/assets.php
 *
 * JSON API for Physical Asset Categories, Registry, Lifecycle Operations
 * (Assign, Return, Transfer, Status, Retire) and Staff Assigned Assets.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/AssetService.php';

requireAuth(true);

$orgId  = currentOrgId();
$userId = currentUserId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $resource = cleanString($_GET['resource'] ?? 'list', 30);

    if ($resource === 'my_assets') {
        jsonResponse([
            'success' => true,
            'data'    => AssetService::listMyAssignedAssets($orgId, $userId),
        ]);
    }

    // All organization-wide asset registry endpoints are strictly Admin-only
    requireRole(['admin'], true);

    switch ($resource) {
        case 'categories':
            jsonResponse(['success' => true, 'data' => AssetService::listCategories($orgId)]);

        case 'users':
            jsonResponse(['success' => true, 'data' => AssetService::listActiveOrgUsers($orgId)]);

        case 'generate_code':
            $name = cleanString($_GET['name'] ?? '', 100);
            jsonResponse(['success' => true, 'data' => ['asset_code' => AssetService::generateUniqueAssetCode($orgId, $name)]]);

        case 'detail':
            $assetId = (int) ($_GET['id'] ?? 0);
            if ($assetId <= 0) {
                jsonResponse(['success' => false, 'error' => 'Valid asset ID is required.'], 422);
            }
            $detail = AssetService::getAssetDetail($orgId, $assetId);
            if (!$detail) {
                jsonResponse(['success' => false, 'error' => 'Asset not found.'], 404);
            }
            jsonResponse(['success' => true, 'data' => $detail]);

        case 'list':
        default:
            jsonResponse(['success' => true, 'data' => AssetService::listAssets($orgId, $_GET)]);
    }
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

// All asset registration & lifecycle mutations are strictly Admin-only
requireRole(['admin'], true);

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'create_category':
        $res = AssetService::createCategory($orgId, $userId, $body);
        break;

    case 'create_asset':
        $res = AssetService::createAsset($orgId, $userId, $body);
        break;

    case 'update_asset':
        $res = AssetService::updateAsset($orgId, $userId, (int) ($body['asset_id'] ?? 0), $body);
        break;

    case 'assign':
        $res = AssetService::assignAsset($orgId, $userId, $body);
        break;

    case 'return_asset':
        $res = AssetService::returnAsset($orgId, $userId, (int) ($body['asset_id'] ?? 0), $body);
        break;

    case 'transfer':
        $res = AssetService::transferAsset($orgId, $userId, (int) ($body['asset_id'] ?? 0), $body);
        break;

    case 'change_status':
        $res = AssetService::changeAssetStatus($orgId, $userId, (int) ($body['asset_id'] ?? 0), cleanString($body['status'] ?? '', 30));
        break;

    case 'retire':
        $res = AssetService::retireAsset($orgId, $userId, (int) ($body['asset_id'] ?? 0), $body);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown asset action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
