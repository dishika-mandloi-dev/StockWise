<?php
/**
 * tests/phase11_security_and_regression_test.php
 *
 * Phase 11 Security Audit, Database Engine Verification & Transaction Integrity Test.
 * Run: php tests/phase11_security_and_regression_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';
require_once dirname(__DIR__) . '/services/SaleService.php';

function assertP11(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$pdo = getDB();

// 1. Verify actual MySQL 8.x engine, InnoDB, and strict PDO attributes
$mysqlVer = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
assertP11(version_compare($mysqlVer, '8.0.0', '>=') && stripos($mysqlVer, 'mariadb') === false, "Actual MySQL 8.x server detected ({$mysqlVer})");

$nonInno = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'"
)->fetchColumn();
assertP11((int) $nonInno === 0, 'All base tables use InnoDB storage engine');

$emulatePrepares = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
assertP11($emulatePrepares === false || $emulatePrepares === 0, 'PDO native prepared statements active (ATTR_EMULATE_PREPARES = false)');

// 2. XSS output helper verification
$xssOut = e('<script>alert("xss")</script>');
assertP11(!str_contains($xssOut, '<script>') && str_contains($xssOut, '&lt;script&gt;'), 'e() escapes HTML script payloads cleanly');

// 3. Password hashing & SQLi payload on login
$suffix = (string) time();
$reg = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'SecAudit Org',
    'business_type'    => 'Retail',
    'org_email'        => "sec_org_{$suffix}@test.local",
    'admin_name'       => 'Sec Admin',
    'admin_email'      => "sec_admin_{$suffix}@test.local",
    'password'         => 'AuditPass#999',
    'confirm_password' => 'AuditPass#999',
]);
assertP11($reg['success'] === true, 'Register test organization for security audit');
$orgId   = (int) $reg['data']['organization_id'];
$adminId = (int) $reg['data']['admin_user_id'];

$hashStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
$hashStmt->execute([':id' => $adminId]);
$hash = (string) $hashStmt->fetchColumn();
$hashInfo = password_get_info($hash);
assertP11(($hashInfo['algoName'] ?? 'unknown') !== 'unknown' && $hash !== 'AuditPass#999', "Password stored with strong PHP hash ({$hashInfo['algoName']})");

$sqliLogin = AuthService::login("' OR '1'='1", "' OR '1'='1");
assertP11($sqliLogin['success'] === false, 'SQL injection payload blocked at login');

// 4. SQLi payload stored literally in search & product name without error
$catId = (int) InventoryService::createCategory($orgId, $adminId, ['name' => 'AuditCat'])['data']['id'];
$p1 = InventoryService::createProduct($orgId, $adminId, [
    'category_id'    => $catId,
    'sku'            => 'SEC-01',
    'name'           => "Item ' OR 1=1 --",
    'purchase_price' => 50,
    'selling_price'  => 100,
    'initial_stock'  => 5,
]);
$p2 = InventoryService::createProduct($orgId, $adminId, [
    'category_id'    => $catId,
    'sku'            => 'SEC-02',
    'name'           => 'Low Item',
    'purchase_price' => 50,
    'selling_price'  => 100,
    'initial_stock'  => 1,
]);
assertP11($p1['success'] === true && $p2['success'] === true, 'SQLi-like product name safely parameterized');
$p1Id = (int) $p1['data']['id'];
$p2Id = (int) $p2['data']['id'];

// 5. Transaction atomicity & rollback on insufficient stock in multi-item sale
$failSale = SaleService::createSale($orgId, $adminId, [
    'submit_token' => 'sec_tok_' . $suffix,
    'items'        => [
        ['product_id' => $p1Id, 'quantity' => 3],  // enough stock (5)
        ['product_id' => $p2Id, 'quantity' => 10], // insufficient stock (1) -> must roll back p1Id too!
    ],
]);
assertP11($failSale['success'] === false && (int) ($failSale['status'] ?? 0) === 400, 'Multi-item sale with insufficient stock on item 2 rejected');

$checkP1 = $pdo->prepare('SELECT current_stock FROM products WHERE id = :id');
$checkP1->execute([':id' => $p1Id]);
assertP11((float) $checkP1->fetchColumn() === 5.0, 'Atomic rollback preserved item 1 stock (5.00) when item 2 failed');

// 6. CSRF token check
$tok = generateCsrfToken();
assertP11(strlen($tok) >= 32, 'CSRF token generated with >= 32 chars');
assertP11(hash_equals($tok, $_SESSION['_csrf_token'] ?? ''), 'CSRF token stored in server session');

echo "\nAll Phase 11 Security, Engine & Transaction Integrity tests PASSED!\n";
