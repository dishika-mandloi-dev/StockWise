<?php
/**
 * includes/csrf.php
 *
 * Synchronizer-token CSRF protection for forms and Fetch API JSON endpoints.
 */

declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/helpers.php';

if (!function_exists('generateCsrfToken')) {
    function generateCsrfToken(): string
    {
        startSecureSession();

        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }
}

if (!function_exists('csrfMetaTag')) {
    function csrfMetaTag(): string
    {
        return '<meta name="csrf-token" content="' . e(generateCsrfToken()) . '">';
    }
}

if (!function_exists('csrfField')) {
    function csrfField(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(generateCsrfToken()) . '">';
    }
}

if (!function_exists('verifyCsrfToken')) {
    /**
     * Validate CSRF token from X-CSRF-Token header or POST body.
     */
    function verifyCsrfToken(?array $body = null, bool $isApi = true): void
    {
        startSecureSession();

        $sessionToken = $_SESSION['_csrf_token'] ?? '';
        $headerToken  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $postToken    = $body['_csrf_token'] ?? ($_POST['_csrf_token'] ?? '');

        $submittedToken = $headerToken !== '' ? (string) $headerToken : (string) $postToken;

        $valid = ($sessionToken !== '' && $submittedToken !== '' && hash_equals($sessionToken, $submittedToken));

        if (!$valid) {
            if ($isApi) {
                jsonResponse([
                    'success' => false,
                    'error'   => 'Invalid or expired security token (CSRF). Please refresh the page and try again.',
                ], 403);
            }
            http_response_code(403);
            exit('403 Forbidden: Invalid security token.');
        }
    }
}
