<?php
/**
 * public/logout.php
 * Securely destroys the authenticated PHP session (POST with CSRF verification).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/AuditLogService.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST, false);
    if (isLoggedIn()) {
        AuditLogService::record(currentOrgId(), currentUserId(), 'user_logout', 'user', currentUserId());
    }
    destroySessionCompletely();
    redirect('/public/login.php');
}

// Non-POST requests never mutate session silently; redirect safely
if (isLoggedIn()) {
    redirect(dashboardPathForRole(currentUserRole()));
}
redirect('/public/login.php');
