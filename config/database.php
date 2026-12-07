<?php
/**
 * config/database.php
 *
 * Reusable Singleton PDO connection factory for MySQL 8.0 (InnoDB, utf8mb4).
 * Security highlights:
 *  - ATTR_EMULATE_PREPARES => false (true native prepared statements against SQLi)
 *  - ATTR_ERRMODE => ERRMODE_EXCEPTION (consistent transactional error handling)
 *  - Logs internal connection failures securely without exposing credentials to users
 */

declare(strict_types=1);

require_once __DIR__ . '/app.php';

final class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    /**
     * Prevent unserialization of singleton.
     */
    public function __wakeup(): void
    {
        throw new RuntimeException('Cannot unserialize Database singleton.');
    }

    /**
     * Return the shared PDO connection instance for the current request.
     *
     * @throws RuntimeException When the database connection fails.
     */
    public static function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $store = stockwise_config_store();
        if (!$store['loaded']) {
            error_log('[StockWise DB Config Error] ' . ($store['error'] ?? '.env missing'));
            throw new RuntimeException('Database configuration is missing or unreadable. Please verify the .env file.');
        }

        $requiredKeys = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'];
        foreach ($requiredKeys as $reqKey) {
            if (!stockwise_has_config($reqKey)) {
                error_log("[StockWise DB Config Error] Missing required key {$reqKey} in .env");
                throw new RuntimeException('Database configuration is incomplete. Please verify required .env settings.');
            }
        }

        $host    = trim(env_value('DB_HOST'));
        $port    = trim(env_value('DB_PORT'));
        $dbName  = trim(env_value('DB_NAME'));
        $user    = trim(env_value('DB_USER'));
        $pass    = env_value('DB_PASS');
        $charset = trim(env_value('DB_CHARSET', 'utf8mb4'));

        if ($host === '' || $port === '' || $dbName === '' || $user === '' || $pass === '') {
            error_log('[StockWise DB Config Error] Required database credential or target setting is empty in .env');
            throw new RuntimeException('Database configuration is incomplete. Credentials cannot be empty.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $host,
            $port,
            $dbName,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
            // Enforce strict SQL mode and consistent timezone/charset on every session
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            self::$instance = $pdo;
            return self::$instance;
        } catch (PDOException $e) {
            error_log('[StockWise DB Error] ' . $e->getMessage());
            throw new RuntimeException('Unable to connect to the database. Please check configuration and try again.');
        }
    }
}

if (!function_exists('getDB')) {
    /**
     * Convenience helper for services and scripts.
     */
    function getDB(): PDO
    {
        return Database::getConnection();
    }
}
