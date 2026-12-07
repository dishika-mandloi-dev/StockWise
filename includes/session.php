<?php
/**
 * includes/session.php
 *
 * Hardened native PHP session bootstrap.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

if (!function_exists('startSecureSession')) {
    function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        );

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_name('STOCKWISE_SESSID');
        session_start();

        // Enforce idle timeout (2 hours = 7200 seconds)
        $maxIdleSeconds = 7200;
        if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > $maxIdleSeconds) {
            destroySessionCompletely();
            session_start();
            $_SESSION['auth_notice'] = 'Your session expired due to inactivity. Please log in again.';
            return;
        }

        $_SESSION['last_activity'] = time();
    }
}

if (!function_exists('destroySessionCompletely')) {
    function destroySessionCompletely(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();
    }
}
