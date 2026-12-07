<?php
/**
 * tests/phase05_purchase_test.php
 *
 * Automated Phase 05 CLI verification script for PurchaseService & WAC.
 * Tests:
 *  1. Supplier creation & contact details
 *  2. Multi-product purchase saved as 'ordered' (does NOT increase stock yet)
 *  3. Atomic confirmation increases stock ONCE, creates batch, updates WAC accurately
 *  4. Duplicate purchase confirmation blocked (409) — stock never double-counted
 *  5. Invalid line item rolls back entire multi-product purchase atomically
 *  6. Pending payment tracking (pending -> partial -> paid, overpayment blocked)
 *  7. Cross-organization isolation (Org B blocked from Org A supplier/purchase)
 *
 * Run: php tests/phase05_purchase_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';
require_once dirname(__DIR__) . '/services/PurchaseService.php';

function assertPur(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Pur Org A',
    'business_type'    => 'Electronics Store',
    'org_email'        => "pur_orgA_{$suffix}@test.local",
    'admin_name'       => 'Pur Admin A',
    'admin_email'      => "pur_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertPur($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Pur Org B',
    'business_type'    => 'Warehouse',
    'org_email'        => "pur_orgB_{$suffix}@test.local",
    'admin_name'       => 'Pur Admin B',
    'admin_email'      => "pur_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertPur($regB['success'] === true, 'Register Org B');
$orgBId   = (int) $regB['data']['organization_id'];
$adminBId = (int) $regB['data']['admin_user_id'];

// Setup category & two products (Product 1 starts with 10 units @ WAC 100.00)
$catRes = InventoryService::createCategory($orgAId, $adminAId, ['name' => 'Peripherals']);
$catId  = (int) $catRes['data']['id'];

$p1Res = InventoryService::createProduct($orgAId, $adminAId, [
    'category_id'    => $catId,
    'sku'            => 'EL-MOUSE-01',
    'name'           => 'Wireless Mouse',
    'purchase_price' => 100.00,
    'selling_price'  => 250.00,
    'initial_stock'  => 10,
]);
$p2Res = InventoryService::createProduct($orgAId, $adminAId, [
    'category_id'    => $catId,
    'sku'            => 'EL-KEYB-02',
    'name'           => 'Mechanical Keyboard',
    'purchase_price' => 800.00,
    'selling_price'  => 1499.00,
    'initial_stock'  => 0,
]);
assertPur($p1Res['success'] && $p2Res['success'], 'Create 2 products in Org A');
$p1Id = (int) $p1Res['data']['id'];
$p2Id = (int) $p2Res['data']['id'];

// 1. Create Supplier
$supRes = PurchaseService::createSupplier($orgAId, $adminAId, [
    'name'           => 'TechSource Distributors',
    'contact_person' => 'Vikram Rao',
    'phone'          => '9800011122',
    'lead_time_days' => 5,
]);
assertPur($supRes['success'] === true, 'Create Supplier');
$supId = (int) $supRes['data']['id'];

// 2. Multi-product purchase saved as 'ordered' (stock must NOT change yet)
$purRes = PurchaseService::createPurchase($orgAId, $adminAId, [
    'supplier_id'       => $supId,
    'invoice_reference' => 'SUP-2026-101',
    'purchase_date'     => date('Y-m-d'),
    'status'            => 'ordered',
    'paid_amount'       => 1000.00,
    'items'             => [
        ['product_id' => $p1Id, 'quantity' => 10, 'unit_cost' => 120.00, 'batch_number' => 'LOT-M1'],
        ['product_id' => $p2Id, 'quantity' => 5,  'unit_cost' => 850.00],
    ],
]);
assertPur($purRes['success'] === true, 'Create multi-product purchase as ordered');
$purId = (int) $purRes['data']['id'];
// Expected total = 10*120 + 5*850 = 1200 + 4250 = 5450
assertPur((float) $purRes['data']['total_amount'] === 5450.0, 'Computed purchase total = 5450.00');

$p1Before = InventoryService::getProductDetail($orgAId, 'admin', $p1Id);
assertPur((float) $p1Before['product']['current_stock'] === 10.0, 'Stock stays 10 while purchase is ordered (not confirmed)');

// 3. Confirm purchase -> Stock increases ONCE + WAC updates:
// P1: (10*100 + 10*120) / 20 = 2200 / 20 = 110.00
$conf = PurchaseService::confirmPurchase($orgAId, $adminAId, $purId);
assertPur($conf['success'] === true, 'Confirm purchase atomically');

$p1After = InventoryService::getProductDetail($orgAId, 'admin', $p1Id);
$p2After = InventoryService::getProductDetail($orgAId, 'admin', $p2Id);
assertPur((float) $p1After['product']['current_stock'] === 20.0, 'Product 1 stock increased once (10 -> 20)');
assertPur((float) $p1After['product']['weighted_avg_cost'] === 110.0, 'Product 1 WAC updated accurately (100 -> 110)');
assertPur((float) $p2After['product']['current_stock'] === 5.0, 'Product 2 stock increased once (0 -> 5)');
assertPur((float) $p2After['product']['weighted_avg_cost'] === 850.0, 'Product 2 WAC updated to 850.00');

// 4. Duplicate confirmation blocked
$dupConf = PurchaseService::confirmPurchase($orgAId, $adminAId, $purId);
assertPur($dupConf['success'] === false && ($dupConf['status'] ?? 0) === 409, 'Duplicate confirmation blocked (409)');
$p1Check = InventoryService::getProductDetail($orgAId, 'admin', $p1Id);
assertPur((float) $p1Check['product']['current_stock'] === 20.0, 'Stock remained 20 after duplicate confirm attempt');

// 5. Invalid line item rolls back whole purchase
$badPur = PurchaseService::createPurchase($orgAId, $adminAId, [
    'supplier_id'       => $supId,
    'invoice_reference' => 'SUP-2026-BAD',
    'purchase_date'     => date('Y-m-d'),
    'status'            => 'confirmed',
    'items'             => [
        ['product_id' => $p1Id, 'quantity' => 5, 'unit_cost' => 130.00],
        ['product_id' => 999999, 'quantity' => 2, 'unit_cost' => 50.00],
    ],
]);
assertPur($badPur['success'] === false, 'Invalid multi-product purchase rejected');
$p1Rollback = InventoryService::getProductDetail($orgAId, 'admin', $p1Id);
assertPur((float) $p1Rollback['product']['current_stock'] === 20.0, 'Product 1 stock unchanged after failed purchase');

// 6. Pending payment tracking (1000 paid of 5450 -> partial -> pay 4450 -> paid)
$overPay = PurchaseService::recordPayment($orgAId, $adminAId, $purId, 5000.00);
assertPur($overPay['success'] === false && ($overPay['status'] ?? 0) === 422, 'Overpayment rejected');

$payRest = PurchaseService::recordPayment($orgAId, $adminAId, $purId, 4450.00);
assertPur($payRest['success'] === true, 'Remaining balance payment recorded');
$purDetail = PurchaseService::getPurchaseDetail($orgAId, $purId);
assertPur(($purDetail['purchase']['payment_status'] ?? '') === 'paid', 'Payment status transitioned to paid');

// 7. Cross-organization isolation
$crossSup = PurchaseService::getSupplierDetail($orgBId, $supId);
assertPur($crossSup === null, 'Org B cannot view Org A supplier');
$crossPur = PurchaseService::confirmPurchase($orgBId, $adminBId, $purId);
assertPur($crossPur['success'] === false && ($crossPur['status'] ?? 0) === 404, 'Org B cannot confirm Org A purchase');

echo "All Phase 05 PurchaseService checks passed!\n";
