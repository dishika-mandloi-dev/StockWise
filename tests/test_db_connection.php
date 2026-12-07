<?php
/**
 * tests/test_db_connection.php
 *
 * Phase 01 CLI verification script for config/database.php.
 * Run from project root: php tests/test_db_connection.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

echo "=== StockWise Phase 01 PDO Connectivity Test ===\n";

try {
    $pdo = getDB();

    // 1. Check MySQL version and database name
    $stmt = $pdo->query("SELECT VERSION() AS mysql_version, DATABASE() AS active_db, @@default_storage_engine AS engine");
    $info = $stmt->fetch();

    echo "[PASS] Connected to MySQL: " . ($info['mysql_version'] ?? 'unknown') . "\n";
    echo "[PASS] Active Database:    " . ($info['active_db'] ?? 'unknown') . "\n";
    echo "[PASS] Default Engine:     " . ($info['engine'] ?? 'unknown') . "\n";

    // 2. Verify emulated prepares is disabled (true prepared statements)
    $emulate = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
    echo "[INFO] ATTR_EMULATE_PREPARES = " . ($emulate ? 'true (WARNING)' : 'false (PASS)') . "\n";

    // 3. Count tables in stockwise_db
    $countStmt = $pdo->prepare(
        "SELECT COUNT(*) AS table_count
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_TYPE = 'BASE TABLE'"
    );
    $countStmt->execute([':db' => env_value('DB_NAME', 'stockwise_db')]);
    $row = $countStmt->fetch();

    echo "[PASS] Base Tables Found:  " . (int) ($row['table_count'] ?? 0) . "\n";
    exit(0);
} catch (Throwable $e) {
    echo "[FAIL] " . $e->getMessage() . "\n";
    exit(1);
}
