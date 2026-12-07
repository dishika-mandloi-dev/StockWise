<?php
/**
 * api/settings.php
 *
 * JSON API for Organization Profile Settings (Admin-only)
 * and Persistent User Theme Preferences (any authenticated user).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/SettingsService.php';

requireAuth(true);

$orgId  = currentOrgId();
$userId = currentUserId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    requireRole(['admin'], true);
    $profile = SettingsService::getOrganizationProfile($orgId);
    if (!$profile) {
        jsonResponse(['success' => false, 'error' => 'Organization profile not found.'], 404);
    }
    jsonResponse(['success' => true, 'data' => $profile]);
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'save_theme':
        $res = SettingsService::updateUserTheme($userId, $orgId, cleanString($body['theme'] ?? 'system', 20));
        break;

    case 'update_org':
        requireRole(['admin'], true);
        $res = SettingsService::updateOrganizationProfile($orgId, $userId, $body);
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown settings action.'], 400);
}

$status = $res['status'] ?? ($res['success'] ? 200 : 400);
unset($res['status']);
jsonResponse($res, $status);
