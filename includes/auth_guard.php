<?php
/**
 * includes/auth_guard.php
 *
 * Server-side authentication, RBAC authorization, and strict multi-tenant
 * organization isolation guards.
 */

declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';

if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool
    {
        startSecureSession();
        return !empty($_SESSION['user_id'])
            && !empty($_SESSION['organization_id'])
            && !empty($_SESSION['role']);
    }
}

if (!function_exists('currentUserId')) {
    function currentUserId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('currentOrgId')) {
    function currentOrgId(): int
    {
        return (int) ($_SESSION['organization_id'] ?? 0);
    }
}

if (!function_exists('currentUserRole')) {
    function currentUserRole(): string
    {
        return (string) ($_SESSION['role'] ?? '');
    }
}

if (!function_exists('dashboardPathForRole')) {
    function dashboardPathForRole(string $role): string
    {
        return $role === 'admin' ? '/admin/dashboard.php' : '/staff/dashboard.php';
    }
}

if (!function_exists('requireAuth')) {
    /**
     * Enforce an authenticated, active user belonging to an active organization.
     * Re-validates DB status so deactivated accounts are blocked immediately.
     */
    function requireAuth(bool $isApi = false): void
    {
        startSecureSession();

        if (!isLoggedIn()) {
            if ($isApi) {
                jsonResponse(['success' => false, 'error' => 'Authentication required.'], 401);
            }
            redirect('/public/login.php');
        }

        try {
            $pdo = getDB();
            $stmt = $pdo->prepare(
                "SELECT u.id, u.organization_id, u.full_name, u.email, u.role, u.status AS user_status,
                        o.name AS org_name, o.status AS org_status
                 FROM users u
                 INNER JOIN organizations o ON o.id = u.organization_id
                 WHERE u.id = :uid AND u.organization_id = :org_id
                 LIMIT 1"
            );
            $stmt->execute([
                ':uid'    => currentUserId(),
                ':org_id' => currentOrgId(),
            ]);
            $row = $stmt->fetch();

            if (!$row || $row['user_status'] !== 'active' || $row['org_status'] !== 'active') {
                destroySessionCompletely();
                if ($isApi) {
                    jsonResponse([
                        'success' => false,
                        'error'   => 'Your account or organization is inactive. Please contact your administrator.',
                    ], 401);
                }
                startSecureSession();
                $_SESSION['auth_notice'] = 'Your account or organization has been deactivated.';
                redirect('/public/login.php');
            }

            // Refresh session role/name from authoritative DB state
            $_SESSION['role']      = $row['role'];
            $_SESSION['full_name'] = $row['full_name'];
            $_SESSION['org_name']  = $row['org_name'];
        } catch (Throwable $e) {
            error_log('[StockWise AuthGuard DB Error] ' . $e->getMessage());
            // Do NOT destroy $_SESSION or masquerade DB failures as session expiry
            if ($isApi) {
                jsonResponse([
                    'success' => false,
                    'error'   => 'Database service temporarily unavailable. Please retry.',
                ], 503);
            }
            http_response_code(503);
            exit('Database service temporarily unavailable. Please refresh in a moment.');
        }
    }
}

if (!function_exists('requireRole')) {
    /**
     * Enforce role-based access control on pages and API endpoints.
     *
     * @param array<int, string> $allowedRoles
     */
    function requireRole(array $allowedRoles, bool $isApi = false): void
    {
        requireAuth($isApi);

        $role = currentUserRole();
        if (!in_array($role, $allowedRoles, true)) {
            if ($isApi) {
                jsonResponse([
                    'success' => false,
                    'error'   => 'Access denied. You do not have permission to perform this action.',
                ], 403);
            }

            http_response_code(403);
            $homeUrl = e(appUrl(dashboardPathForRole($role)));
            echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 Forbidden - StockWise</title>'
                . '<style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:grid;place-items:center;min-height:100vh;margin:0;}'
                . '.box{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:32px;max-width:460px;text-align:center;}'
                . 'a{display:inline-block;margin-top:16px;padding:10px 18px;background:#0d9488;color:#fff;text-decoration:none;border-radius:6px;font-weight:600;}</style></head>'
                . '<body><div class="box"><h1>403 — Access Denied</h1>'
                . '<p>You do not have permission to access this resource.</p>'
                . '<a href="' . $homeUrl . '">Return to Your Dashboard</a></div></body></html>';
            exit;
        }
    }
}

if (!function_exists('requireGuest')) {
    /**
     * Redirect already-authenticated users away from login/register pages.
     */
    function requireGuest(): void
    {
        if (isLoggedIn()) {
            redirect(dashboardPathForRole(currentUserRole()));
        }
    }
}
