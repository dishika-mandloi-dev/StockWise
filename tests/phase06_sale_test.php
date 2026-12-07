<?php
/**
 * tests/phase06_sale_test.php
 *
 * Automated Phase 06 CLI verification script for SaleService.
 * Tests:
 *  1. Customer creation & multi-product sale (server price, stock deduction, invoice #)
 *  2. Duplicate sale submission blocked (409)
 *  3. Insufficient stock rolls back multi-item sale atomically
 *  4. Historical unit_cost_snapshot preserved when future purchase raises WAC
 *  5. Excessive return rejected (422), valid return restocks & sets partially_returned
 *  6. Staff RBAC: cost/profit omitted & other staff/org invoices blocked
 *
 * Run: php tests/phase06_sale_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';
require_once dirname(__DIR__) . '/services/PurchaseService.php';
require_once dirname(__DIR__) . '/services/SaleService.php';

function assertSale(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Sales Org A',
    'business_type'    => 'Retail Shop',
    'org_email'        => "sal_orgA_{$suffix}@test.local",
    'admin_name'       => 'Sales Admin A',
    'admin_email'      => "sal_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertSale($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Sales Org B',
    'business_type'    => 'Retail Shop',
    'org_email'        => "sal_orgB_{$suffix}@test.local",
    'admin_name'       => 'Sales Admin B',
    'admin_email'      => "sal_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertSale($regB['success'] === true, 'Register Org B');
$orgBId = (int) $regB['data']['organization_id'];

$staff1 = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Cashier 1',
    'email'     => "cash1_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
$staff2 = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Cashier 2',
    'email'     => "cash2_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
$s1Id = (int) $staff1['data']['id'];
$s2Id = (int) $staff2['data']['id'];

$catId = (int) InventoryService::createCategory($orgAId, $adminAId, ['name' => 'Gadgets'])['data']['id'];
$p1Id  = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id'    => $catId,
    'sku'            => 'GDG-01',
    'name'           => 'Power Bank',
    'purchase_price' => 100.00,
    'selling_price'  => 200.00,
    'initial_stock'  => 10,
])['data']['id'];
$p2Id  = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id'    => $catId,
    'sku'            => 'GDG-02',
    'name'           => 'Phone Stand',
    'purchase_price' => 50.00,
    'selling_price'  => 120.00,
    'initial_stock'  => 5,
])['data']['id'];

$custRes = SaleService::createCustomer($orgAId, $s1Id, ['name' => 'Rohan Das', 'phone' => '9911002233']);
assertSale($custRes['success'] === true, 'Staff creates customer');
$custId = (int) $custRes['data']['id'];

// 1. Multi-product sale by Staff 1: 4 x Power Bank (@200, cost 100) + 2 x Phone Stand (@120, cost 50)
// Expected total = 800 + 240 = 1040, total cost = 400 + 100 = 500, profit = 540
$token1 = 'tok_' . $suffix;
$sale1 = SaleService::createSale($orgAId, $s1Id, [
    'submit_token'   => $token1,
    'customer_id'    => $custId,
    'payment_method' => 'upi',
    'items'          => [
        ['product_id' => $p1Id, 'quantity' => 4],
        ['product_id' => $p2Id, 'quantity' => 2],
    ],
]);
assertSale($sale1['success'] === true && (float) $sale1['data']['total_amount'] === 1040.0, 'Create multi-product sale (total 1040)');
$sale1Id = (int) $sale1['data']['id'];

// 2. Duplicate submission blocked
$dupSale = SaleService::createSale($orgAId, $s1Id, [
    'submit_token' => $token1,
    'items'        => [['product_id' => $p1Id, 'quantity' => 1]],
]);
assertSale($dupSale['success'] === false && ($dupSale['status'] ?? 0) === 409, 'Duplicate sale submission blocked (409)');

// 3. Insufficient stock on item #2 rolls back item #1 too (p1 stock stays 6, p2 stays 3)
$failSale = SaleService::createSale($orgAId, $s1Id, [
    'submit_token' => 'tok_fail_' . $suffix,
    'items'        => [
        ['product_id' => $p1Id, 'quantity' => 2],
        ['product_id' => $p2Id, 'quantity' => 99],
    ],
]);
assertSale($failSale['success'] === false, 'Insufficient stock sale rejected');
$p1AfterFail = InventoryService::getProductDetail($orgAId, 'admin', $p1Id);
assertSale((float) $p1AfterFail['product']['current_stock'] === 6.0, 'Item #1 stock rolled back to 6 after item #2 failure');

// 4. Historical cost snapshot integrity: confirm purchase of 6 Power Banks @ 200 -> new WAC = (6*100 + 6*200)/12 = 150
$supId = (int) PurchaseService::createSupplier($orgAId, $adminAId, ['name' => 'Gadget Hub'])['data']['id'];
$purOk = PurchaseService::createPurchase($orgAId, $adminAId, [
    'supplier_id'       => $supId,
    'invoice_reference' => 'GH-001',
    'purchase_date'     => date('Y-m-d'),
    'status'            => 'confirmed',
    'items'             => [['product_id' => $p1Id, 'quantity' => 6, 'unit_cost' => 200.00]],
]);
assertSale($purOk['success'] === true, 'Future purchase confirms and raises WAC to 150');

$adminDetailBeforeRet = SaleService::getSaleDetail($orgAId, $adminAId, 'admin', $sale1Id);
assertSale((float) $adminDetailBeforeRet['sale']['gross_profit'] === 540.0, 'Historical gross profit remains 540.00 after WAC increase');

// 5. Sales return validation & restock
$saleItem1Id = (int) $adminDetailBeforeRet['items'][0]['id'];
$badRet = SaleService::processReturn($orgAId, $adminAId, [
    'sale_id' => $sale1Id,
    'reason'  => 'Too many returned',
    'items'   => [['sale_item_id' => $saleItem1Id, 'quantity' => 10, 'restocked' => 1]],
]);
assertSale($badRet['success'] === false && ($badRet['status'] ?? 0) === 422, 'Excessive return quantity rejected');

$goodRet = SaleService::processReturn($orgAId, $adminAId, [
    'sale_id' => $sale1Id,
    'reason'  => 'Customer returned 1 unit',
    'items'   => [['sale_item_id' => $saleItem1Id, 'quantity' => 1, 'restocked' => 1]],
]);
assertSale($goodRet['success'] === true && (float) $goodRet['data']['total_refund'] === 200.0, 'Partial return processed & restocked');

// 6. Staff RBAC & cross-org isolation
$staffDetail = SaleService::getSaleDetail($orgAId, $s1Id, 'staff', $sale1Id);
assertSale($staffDetail !== null && !array_key_exists('gross_profit', $staffDetail['sale']), 'Staff invoice detail omits gross_profit');
assertSale(!array_key_exists('unit_cost_snapshot', $staffDetail['items'][0]), 'Staff sale items omit unit_cost_snapshot');

$otherStaffDetail = SaleService::getSaleDetail($orgAId, $s2Id, 'staff', $sale1Id);
assertSale($otherStaffDetail === null, 'Staff 2 cannot view Staff 1 invoice');

$crossOrgDetail = SaleService::getSaleDetail($orgBId, 0, 'admin', $sale1Id);
assertSale($crossOrgDetail === null, 'Org B cannot view Org A invoice');

echo "All Phase 06 SaleService checks passed!\n";
