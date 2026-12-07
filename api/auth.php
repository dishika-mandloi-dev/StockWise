<?php
/**
 * api/auth.php
 *
 * JSON API endpoint for registration, login, logout, profile updates, and password changes.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/AuditLogService.php';

startSecureSession();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = cleanString($_GET['action'] ?? 'me', 40);
    if ($action === 'me') {
        requireAuth(true);
        $profile = AuthService::getProfile(currentUserId(), currentOrgId());
        if (!$profile) {
            jsonResponse(['success' => false, 'error' => 'Profile not found.'], 404);
        }
        jsonResponse(['success' => true, 'data' => $profile]);
    }
    jsonResponse(['success' => false, 'error' => 'Unsupported GET action.'], 400);
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$body = getJsonInput();
verifyCsrfToken($body, true);

$action = cleanString($body['action'] ?? '', 40);

switch ($action) {
    case 'register':
        $res = AuthService::registerBusinessAndAdmin($body);
        $status = $res['status'] ?? ($res['success'] ? 201 : 400);
        unset($res['status']);
        jsonResponse($res, $status);

    case 'login':
        $email = (string) ($body['email'] ?? '');
        $password = (string) ($body['password'] ?? '');
        $res = AuthService::login($email, $password);
        $status = $res['status'] ?? ($res['success'] ? 200 : 401);
        unset($res['status']);
        jsonResponse($res, $status);

    case 'logout':
        if (isLoggedIn()) {
            AuditLogService::record(currentOrgId(), currentUserId(), 'user_logout', 'user', currentUserId());
        }
        destroySessionCompletely();
        jsonResponse([
            'success' => true,
            'message' => 'Logged out successfully.',
            'data'    => ['redirect_url' => appUrl('/public/login.php')],
        ]);

    case 'update_profile':
        requireAuth(true);
        $res = AuthService::updateProfile(currentUserId(), currentOrgId(), $body);
        $status = $res['status'] ?? 200;
        unset($res['status']);
        jsonResponse($res, $status);

    case 'change_password':
        requireAuth(true);
        $res = AuthService::changePassword(
            currentUserId(),
            currentOrgId(),
            (string) ($body['current_password'] ?? ''),
            (string) ($body['new_password'] ?? ''),
            (string) ($body['confirm_password'] ?? '')
        );
        $status = $res['status'] ?? 200;
        unset($res['status']);
        jsonResponse($res, $status);

    default:
        jsonResponse(['success' => false, 'error' => 'Unknown authentication action.'], 400);
}
