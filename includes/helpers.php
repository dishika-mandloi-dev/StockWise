<?php
/**
 * includes/helpers.php
 *
 * Shared escaping, URL, JSON response, and validation helpers.
 */

declare(strict_types=1);

if (!function_exists('e')) {
    /**
     * Escape HTML output to prevent Cross-Site Scripting (XSS).
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('appBasePath')) {
    /**
     * Compute the web base path dynamically so URLs work whether served from
     * http://localhost:8000/ or http://localhost/StockWise/.
     */
    function appBasePath(): string
    {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(dirname(__DIR__));

        if ($docRoot !== false && $appRoot !== false) {
            $docRootNorm = str_replace('\\', '/', rtrim($docRoot, '\\/'));
            $appRootNorm = str_replace('\\', '/', rtrim($appRoot, '\\/'));

            if (str_starts_with(strtolower($appRootNorm), strtolower($docRootNorm))) {
                $rel = substr($appRootNorm, strlen($docRootNorm));
                return $rel === '' ? '' : '/' . ltrim($rel, '/');
            }
        }

        // Fallback for Apache Alias or Windows Junctions outside DocumentRoot
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptName !== '') {
            if (preg_match('#^(.*?)/(?:public|admin|staff|shared|api)/[^/]+$#', $scriptName, $m)) {
                return $m[1];
            }
            if (preg_match('#^(.*?)/index\.php$#', $scriptName, $m)) {
                return $m[1];
            }
        }

        return '';
    }
}

if (!function_exists('appUrl')) {
    /**
     * Build an application-relative URL path (e.g. /public/login.php).
     */
    function appUrl(string $path = ''): string
    {
        $base = appBasePath();
        $clean = '/' . ltrim($path, '/');
        return ($base === '' ? '' : $base) . ($path === '' ? '/' : $clean);
    }
}

if (!function_exists('redirect')) {
    /**
     * Perform a safe HTTP redirect and stop script execution.
     */
    function redirect(string $path): never
    {
        header('Location: ' . appUrl($path));
        exit;
    }
}

if (!function_exists('jsonResponse')) {
    /**
     * Send a JSON API response with proper headers and status code.
     */
    function jsonResponse(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('getJsonInput')) {
    /**
     * Parse JSON request body safely; falls back to $_POST if form-encoded.
     */
    function getJsonInput(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            if ($raw === false || trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }

        return $_POST;
    }
}

if (!function_exists('cleanString')) {
    /**
     * Trim string input and normalize null/empty handling.
     */
    function cleanString(mixed $value, int $maxLength = 255): string
    {
        $str = trim((string) ($value ?? ''));
        if ($maxLength > 0 && mb_strlen($str, 'UTF-8') > $maxLength) {
            $str = mb_substr($str, 0, $maxLength, 'UTF-8');
        }
        return $str;
    }
}

if (!function_exists('isValidEmail')) {
    function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('getClientIp')) {
    function getClientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        return substr((string) $ip, 0, 45);
    }
}
