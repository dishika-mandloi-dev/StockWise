<?php
/**
 * index.php (Application Root Entry)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth_guard.php';

if (isLoggedIn()) {
    redirect(dashboardPathForRole(currentUserRole()));
}

redirect('/public/index.php');
