<?php
/**
 * config/app.php
 *
 * Central application configuration and thread-safe request-local .env loader.
 * Uses an immutable per-request PHP array rather than putenv()/getenv(),
 * preventing race conditions on multithreaded Windows Apache (PHP ZTS).
 */

declare(strict_types=1);

if (!defined('STOCKWISE_ROOT')) {
    define('STOCKWISE_ROOT', dirname(__DIR__));
}

if (!function_exists('stockwise_config_store')) {
    /**
     * Load .env once per PHP request into a thread-isolated static array.
     * Never calls putenv() or getenv() (unsafe under Windows Apache ZTS threads).
     *
     * @return array{loaded: bool, error: ?string, values: array<string, string>}
     */
    function stockwise_config_store(): array
    {
        static $store = null;
        if ($store !== null) {
            return $store;
        }

        $envFilePath = STOCKWISE_ROOT . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($envFilePath) || !is_readable($envFilePath)) {
            $store = [
                'loaded' => false,
                'error'  => 'Environment configuration file (.env) is missing or unreadable.',
                'values' => [],
            ];
            return $store;
        }

        $lines = file($envFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            $store = [
                'loaded' => false,
                'error'  => 'Failed to read environment configuration file (.env).',
                'values' => [],
            ];
            return $store;
        }

        $values = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key   = trim($key);
            $value = trim($value);

            if (strlen($value) >= 2) {
                $firstChar = $value[0];
                $lastChar  = $value[strlen($value) - 1];
                if (($firstChar === '"' && $lastChar === '"') || ($firstChar === "'" && $lastChar === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            if ($key !== '') {
                $values[$key] = $value;
            }
        }

        $store = [
            'loaded' => true,
            'error'  => null,
            'values' => $values,
        ];
        return $store;
    }
}

if (!function_exists('stockwise_has_config')) {
    /**
     * Check whether a configuration key exists in the request-local .env store.
     */
    function stockwise_has_config(string $key): bool
    {
        $store = stockwise_config_store();
        return array_key_exists($key, $store['values']);
    }
}

if (!function_exists('env_value')) {
    /**
     * Read a configuration value strictly from the request-local .env store.
     */
    function env_value(string $key, string $default = ''): string
    {
        $store = stockwise_config_store();
        return array_key_exists($key, $store['values'])
            ? (string) $store['values'][$key]
            : $default;
    }
}

// Initialize request-local config immediately on bootstrap
stockwise_config_store();

if (!defined('APP_NAME')) {
    define('APP_NAME', env_value('APP_NAME', 'StockWise'));
}
if (!defined('APP_ENV')) {
    define('APP_ENV', env_value('APP_ENV', 'development'));
}
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', filter_var(env_value('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN));
}
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', env_value('APP_TIMEZONE', 'Asia/Kolkata'));
}
if (!defined('APP_URL')) {
    define('APP_URL', rtrim(env_value('APP_URL', 'http://localhost/StockWise'), '/'));
}

date_default_timezone_set(APP_TIMEZONE);

// Never display raw PHP errors/stack traces in production
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
