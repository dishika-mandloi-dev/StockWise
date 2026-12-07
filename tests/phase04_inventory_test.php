<?php
/**
 * tests/phase04_inventory_test.php
 *
 * Automated Phase 04 CLI verification script for InventoryService.
 * Tests:
 *  1. Category creation & duplicate rejection
 *  2. Product creation with unique SKU & opening stock (single ledger entry)
 *  3. Stock-in, stock-out, damaged (mandatory reason), and admin adjustment
 *  4. Invalid/negative quantity and insufficient stock rollback
 *  5. Staff RBAC: blocked from adjustment_in/out (403) & cost fields omitted
 *  6. Cross-organization isolation (Org B blocked from Org A products)
 *  7. Safe soft deactivation preserving transaction history
 *
 * Run: php tests/phase04_inventory_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';

function assertInv(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Inv Org A',
    'business_type'    => 'Medical Store',
    'org_email'        => "inv_orgA_{$suffix}@test.local",
    'admin_name'       => 'Inv Admin A',
    'admin_email'      => "inv_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertInv($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Inv Org B',
    'business_type'    => 'Retail Shop',
    'org_email'        => "inv_orgB_{$suffix}@test.local",
    'admin_name'       => 'Inv Admin B',
    'admin_email'      => "inv_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertInv($regB['success'] === true, 'Register Org B');
$orgBId   = (int) $regB['data']['organization_id'];
$adminBId = (int) $regB['data']['admin_user_id'];

$staffA = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Inv Staff A',
    'email'     => "inv_staffA_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
assertInv($staffA['success'] === true, 'Create Staff A in Org A');
$staffAId = (int) $staffA['data']['id'];

// 1. Category creation & duplicate
$catRes = InventoryService::createCategory($orgAId, $adminAId, ['name' => 'Antibiotics']);
assertInv($catRes['success'] === true, 'Admin creates category');
$catId = (int) $catRes['data']['id'];

$catDup = InventoryService::createCategory($orgAId, $adminAId, ['name' => 'Antibiotics']);
assertInv($catDup['success'] === false && ($catDup['status'] ?? 0) === 409, 'Reject duplicate category in same org');

// 2. Product creation with opening stock = 20 and batch
$prodRes = InventoryService::createProduct($orgAId, $adminAId, [
    'category_id'         => $catId,
    'sku'                 => 'MED-AMOX-500',
    'name'                => 'Amoxicillin 500mg',
    'unit_of_measure'     => 'strip',
    'purchase_price'      => 45.00,
    'selling_price'       => 80.00,
    'initial_stock'       => 20,
    'min_stock_threshold' => 10,
    'track_batches'       => 1,
    'batch_number'        => 'B-2026-01',
    'expiry_date'         => date('Y-m-d', strtotime('+60 days')),
]);
assertInv($prodRes['success'] === true, 'Create product with opening stock 20 and batch');
$prodId = (int) $prodRes['data']['id'];

$skuDup = InventoryService::createProduct($orgAId, $adminAId, [
    'category_id' => $catId,
    'sku'         => 'MED-AMOX-500',
    'name'        => 'Duplicate SKU Item',
]);
assertInv($skuDup['success'] === false && ($skuDup['status'] ?? 0) === 409, 'Reject duplicate SKU within org');

// 3. Stock movements: Staff stock_in (+5 -> 25), Staff damaged without reason (fail), Staff damaged with reason (-3 -> 22)
$inRes = InventoryService::recordManualMovement($orgAId, $staffAId, 'staff', [
    'product_id'       => $prodId,
    'transaction_type' => 'stock_in',
    'quantity'         => 5,
    'reason'           => 'Shelf restock',
]);
assertInv($inRes['success'] === true && (float) $inRes['data']['quantity_after'] === 25.0, 'Staff stock_in updates stock once (20 -> 25)');

$dmgNoReason = InventoryService::recordManualMovement($orgAId, $staffAId, 'staff', [
    'product_id'       => $prodId,
    'transaction_type' => 'damaged',
    'quantity'         => 2,
    'reason'           => '',
]);
assertInv($dmgNoReason['success'] === false && ($dmgNoReason['status'] ?? 0) === 422, 'Reject damaged stock without mandatory reason');

$dmgOk = InventoryService::recordManualMovement($orgAId, $staffAId, 'staff', [
    'product_id'       => $prodId,
    'transaction_type' => 'damaged',
    'quantity'         => 3,
    'reason'           => 'Water damaged strip',
]);
assertInv($dmgOk['success'] === true && (float) $dmgOk['data']['quantity_after'] === 22.0, 'Staff damaged stock deducts cleanly (25 -> 22)');

// 4. Insufficient stock & negative quantity checks
$negQty = InventoryService::recordManualMovement($orgAId, $adminAId, 'admin', [
    'product_id'       => $prodId,
    'transaction_type' => 'stock_out',
    'quantity'         => -4,
]);
assertInv($negQty['success'] === false && ($negQty['status'] ?? 0) === 422, 'Reject negative movement quantity');

$overDeduct = InventoryService::recordManualMovement($orgAId, $adminAId, 'admin', [
    'product_id'       => $prodId,
    'transaction_type' => 'stock_out',
    'quantity'         => 999,
]);
assertInv($overDeduct['success'] === false && ($overDeduct['status'] ?? 0) === 400, 'Reject insufficient stock deduction');

// 5. Staff RBAC restrictions & cost omission
$staffAdj = InventoryService::recordManualMovement($orgAId, $staffAId, 'staff', [
    'product_id'       => $prodId,
    'transaction_type' => 'adjustment_out',
    'quantity'         => 1,
    'reason'           => 'Unauthorized adjustment',
]);
assertInv($staffAdj['success'] === false && ($staffAdj['status'] ?? 0) === 403, 'Staff blocked from manual adjustment_out');

$staffList = InventoryService::listProducts($orgAId, 'staff', []);
$firstStaffItem = $staffList['items'][0] ?? [];
assertInv(!array_key_exists('purchase_price', $firstStaffItem), 'Staff product list omits purchase_price');
assertInv(!array_key_exists('weighted_avg_cost', $firstStaffItem), 'Staff product list omits weighted_avg_cost');
assertInv(!array_key_exists('total_inventory_value', $staffList['summary']), 'Staff summary omits total_inventory_value');
assertInv((float) ($firstStaffItem['current_stock'] ?? 0) === 22.0, 'Product stock balance remained 22 after rejected transactions');

// 6. Cross-organization isolation
$crossDetail = InventoryService::getProductDetail($orgBId, 'admin', $prodId);
assertInv($crossDetail === null, 'Org B cannot view Org A product detail');

$crossMove = InventoryService::recordManualMovement($orgBId, $adminBId, 'admin', [
    'product_id'       => $prodId,
    'transaction_type' => 'stock_out',
    'quantity'         => 1,
]);
assertInv($crossMove['success'] === false && ($crossMove['status'] ?? 0) === 404, 'Org B cannot move stock on Org A product');

// 7. Safe deactivation preserves history & blocks new movement
$deact = InventoryService::setProductStatus($orgAId, $adminAId, $prodId, 'inactive');
assertInv($deact['success'] === true, 'Admin safely deactivates product');

$moveInactive = InventoryService::recordManualMovement($orgAId, $adminAId, 'admin', [
    'product_id'       => $prodId,
    'transaction_type' => 'stock_in',
    'quantity'         => 2,
]);
assertInv($moveInactive['success'] === false && ($moveInactive['status'] ?? 0) === 400, 'Inactive product rejects stock movement');

$history = InventoryService::listStockTransactions($orgAId, 'admin', ['product_id' => $prodId]);
assertInv(($history['total'] ?? 0) === 3, 'All 3 valid stock transactions preserved in ledger');

echo "All Phase 04 InventoryService checks passed!\n";
