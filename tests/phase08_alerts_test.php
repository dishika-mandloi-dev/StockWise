<?php
/**
 * tests/phase08_alerts_test.php
 *
 * Automated Phase 08 CLI verification script for AlertService.
 * Tests:
 *  1. Low-stock & out-of-stock threshold boundaries (0, == min, > min)
 *  2. Overstock multiplier boundary & dead-stock age/idle criteria
 *  3. Expired vs expiring batch date boundaries
 *  4. Historical sales-velocity restock formula & zero-sales fallback
 *  5. Asset warranty expiry & upcoming/overdue maintenance alerts
 *  6. Configurable alert threshold updates
 *  7. Notification deduplication across repeated sync calls (page refreshes)
 *  8. Read/unread states, Staff RBAC confidentiality, and cross-org isolation
 *
 * Run: php tests/phase08_alerts_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';
require_once dirname(__DIR__) . '/services/SaleService.php';
require_once dirname(__DIR__) . '/services/AssetService.php';
require_once dirname(__DIR__) . '/services/MaintenanceService.php';
require_once dirname(__DIR__) . '/services/AlertService.php';

function assertAlert(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();
$pdo    = getDB();

// Setup Org A (Admin + Staff) and Org B (Admin)
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Alert Test Org A',
    'business_type'    => 'Pharmacy',
    'org_email'        => "al_orgA_{$suffix}@test.local",
    'admin_name'       => 'Alert Admin A',
    'admin_email'      => "al_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertAlert($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Alert Test Org B',
    'business_type'    => 'Retail',
    'org_email'        => "al_orgB_{$suffix}@test.local",
    'admin_name'       => 'Alert Admin B',
    'admin_email'      => "al_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertAlert($regB['success'] === true, 'Register Org B');
$orgBId   = (int) $regB['data']['organization_id'];
$adminBId = (int) $regB['data']['admin_user_id'];

$staffRes = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Alert Staff',
    'email'     => "al_staff_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
assertAlert($staffRes['success'] === true, 'Create Staff user in Org A');
$staffId = (int) $staffRes['data']['id'];

// Update alert settings cleanly (bounds check + valid update)
$badCfg = AlertService::updateAlertSettings($orgAId, $adminAId, ['overstock_multiplier' => 0.5, 'restock_lookback_days' => 30]);
assertAlert($badCfg['success'] === false && (int) ($badCfg['status'] ?? 0) === 422, 'Reject invalid threshold bounds (<1 overstock multiplier)');

$goodCfg = AlertService::updateAlertSettings($orgAId, $adminAId, [
    'default_low_stock_threshold' => 10,
    'expiry_alert_days'           => 30,
    'dead_stock_days'             => 60,
    'overstock_multiplier'        => 4.0,
    'default_lead_time_days'      => 7,
    'safety_stock_days'           => 5,
    'warranty_alert_days'         => 30,
    'maintenance_alert_days'      => 14,
    'restock_lookback_days'       => 30,
]);
assertAlert($goodCfg['success'] === true, 'Save valid configurable alert thresholds');

$catId = (int) InventoryService::createCategory($orgAId, $adminAId, ['name' => 'Pharma & Gear'])['data']['id'];

// Product 1: Out of stock (0)
$pOutId = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id' => $catId, 'sku' => 'AL-OUT', 'name' => 'Zero Stock Item',
    'purchase_price' => 10, 'selling_price' => 20, 'initial_stock' => 0, 'min_stock_threshold' => 10, 'safety_stock' => 5,
])['data']['id'];

// Product 2: Exact Low-Stock boundary (10 == min 10)
$pLowId = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id' => $catId, 'sku' => 'AL-LOW', 'name' => 'Boundary Low Item',
    'purchase_price' => 50, 'selling_price' => 80, 'initial_stock' => 10, 'min_stock_threshold' => 10, 'safety_stock' => 5,
])['data']['id'];

// Product 3: Healthy stock (15 initial + 3x5 batch stock_in = 30, safely between min 10 and overstock limit 40)
$pNormId = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id' => $catId, 'sku' => 'AL-NORM', 'name' => 'Normal Stock Item',
    'purchase_price' => 25, 'selling_price' => 45, 'initial_stock' => 15, 'min_stock_threshold' => 10, 'safety_stock' => 2,
])['data']['id'];

// Product 4: Overstock (41 > 10 * 4.0 = 40) & Dead Stock (created 70 days ago, 0 sales)
$pOverDeadId = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id' => $catId, 'sku' => 'AL-DEAD', 'name' => 'Over & Dead Item',
    'purchase_price' => 100, 'selling_price' => 150, 'initial_stock' => 41, 'min_stock_threshold' => 10, 'safety_stock' => 2,
])['data']['id'];
$pdo->prepare('UPDATE products SET created_at = DATE_SUB(NOW(), INTERVAL 70 DAY) WHERE id = :id')->execute([':id' => $pOverDeadId]);

// Product 5: Historical Sales Velocity Restock Check (sell 30 units -> remaining 4 -> ADS=1.0, lead=7, safety=5 => req=12, suggest=8)
$pVelId = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id' => $catId, 'sku' => 'AL-VEL', 'name' => 'Velocity Item',
    'purchase_price' => 40, 'selling_price' => 70, 'initial_stock' => 34, 'min_stock_threshold' => 5, 'reorder_lead_time_days' => 7, 'safety_stock' => 5,
])['data']['id'];
$saleRes = SaleService::createSale($orgAId, $adminAId, [
    'submit_token' => 'tok_al_' . $suffix,
    'items'        => [['product_id' => $pVelId, 'quantity' => 30]],
]);
assertAlert($saleRes['success'] === true, 'Create historical sale of 30 units for velocity test');

// Batches: 1 expired (-2d), 1 expiring (+10d), 1 safe (+90d)
InventoryService::applyStockMovement([
    'organization_id'  => $orgAId,
    'user_id'          => $adminAId,
    'product_id'       => $pNormId,
    'transaction_type' => 'stock_in',
    'quantity'         => 5,
    'batch_number'     => 'B-EXP-PAST',
    'expiry_date'      => date('Y-m-d', strtotime('-2 days')),
]);
InventoryService::applyStockMovement([
    'organization_id'  => $orgAId,
    'user_id'          => $adminAId,
    'product_id'       => $pNormId,
    'transaction_type' => 'stock_in',
    'quantity'         => 5,
    'batch_number'     => 'B-EXP-SOON',
    'expiry_date'      => date('Y-m-d', strtotime('+10 days')),
]);
InventoryService::applyStockMovement([
    'organization_id'  => $orgAId,
    'user_id'          => $adminAId,
    'product_id'       => $pNormId,
    'transaction_type' => 'stock_in',
    'quantity'         => 5,
    'batch_number'     => 'B-EXP-OK',
    'expiry_date'      => date('Y-m-d', strtotime('+90 days')),
]);

// Assets & Maintenance: 1 expired warranty, 1 expiring warranty (+12d), 1 overdue maintenance (-2d), 1 upcoming (+5d)
$astCatId = (int) AssetService::createCategory($orgAId, $adminAId, ['name' => 'Scanners'])['data']['id'];
$astExpWarId = (int) AssetService::createAsset($orgAId, $adminAId, [
    'category_id' => $astCatId, 'asset_code' => 'AL-WAR-EXP', 'name' => 'Old Barcode Scanner',
    'warranty_expiry' => date('Y-m-d', strtotime('-5 days')),
])['data']['id'];
$astSoonWarId = (int) AssetService::createAsset($orgAId, $adminAId, [
    'category_id' => $astCatId, 'asset_code' => 'AL-WAR-SOON', 'name' => 'Thermal Printer',
    'warranty_expiry' => date('Y-m-d', strtotime('+12 days')),
])['data']['id'];

MaintenanceService::createMaintenanceRecord($orgAId, $adminAId, [
    'asset_id' => $astExpWarId, 'maintenance_type' => 'preventive',
    'service_date' => date('Y-m-d', strtotime('-2 days')), 'status' => 'scheduled',
]);
MaintenanceService::createMaintenanceRecord($orgAId, $adminAId, [
    'asset_id' => $astSoonWarId, 'maintenance_type' => 'inspection',
    'service_date' => date('Y-m-d'), 'next_service_date' => date('Y-m-d', strtotime('+5 days')), 'status' => 'completed',
]);

// Evaluate Admin rules
$adminAlerts = AlertService::analyzeAllAlerts($orgAId, 'admin');
$sum         = $adminAlerts['summary'];

assertAlert($sum['out_of_stock_count'] === 1, 'Out-of-stock count == 1 (only AL-OUT)');
assertAlert($sum['low_stock_count'] === 2, 'Low-stock count == 2 (AL-LOW exact boundary 10==10 and AL-VEL stock 4<=5)');
assertAlert($sum['expired_batch_count'] === 1 && $sum['expiring_batch_count'] === 1, 'Batch expiry separates 1 expired and 1 expiring within 30d');
assertAlert($sum['dead_stock_count'] === 1 && $adminAlerts['dead_stock'][0]['sku'] === 'AL-DEAD', 'Dead stock flags only 70-day-old zero-sale item (excludes newly created items)');
assertAlert($sum['overstock_count'] === 1 && (float) $adminAlerts['overstock'][0]['excess_units'] === 1.0, 'Overstock excludes 40 and flags 41 with excess_units=1');
assertAlert($sum['warranty_alert_count'] === 2, 'Warranty alerts catch 1 expired + 1 expiring');
assertAlert($sum['maintenance_due_count'] === 2, 'Maintenance alerts catch 1 overdue + 1 upcoming');

// Check Restock Recommendations math (Sales Velocity vs Zero-Sales Threshold Fallback)
$velRec  = null;
$zeroRec = null;
foreach ($adminAlerts['restock_recommendations'] as $rec) {
    if ($rec['sku'] === 'AL-VEL') $velRec = $rec;
    if ($rec['sku'] === 'AL-OUT') $zeroRec = $rec;
}
assertAlert(
    $velRec !== null && $velRec['method'] === 'sales_velocity' && (float) $velRec['suggested_purchase_qty'] === 8.0,
    'Historical velocity formula suggests 8 units for AL-VEL (30 sold/30d * 7d + 5 safety - 4 stock)'
);
assertAlert(
    $zeroRec !== null && $zeroRec['method'] === 'threshold_fallback' && $zeroRec['confidence'] === 'insufficient_history' && (float) $zeroRec['suggested_purchase_qty'] === 15.0,
    'Zero-sales item gracefully uses threshold_fallback (10 min + 5 safety - 0 = 15)'
);

// Staff RBAC confidentiality check
$staffAlerts = AlertService::analyzeAllAlerts($orgAId, 'staff');
assertAlert(
    empty($staffAlerts['dead_stock']) && empty($staffAlerts['overstock']) && empty($staffAlerts['restock_recommendations']) && empty($staffAlerts['warranty_alerts']),
    'Staff alert analysis omits confidential dead-stock value, overstock, restock costs, and warranties'
);

// Notification Deduplication across repeated syncs (page refreshes)
$sync1 = AlertService::syncNotifications($orgAId);
$sync2 = AlertService::syncNotifications($orgAId);
$sync3 = AlertService::syncNotifications($orgAId);
assertAlert($sync1['created'] > 0 && $sync2['created'] === 0 && $sync3['created'] === 0, 'Repeated syncs prevent duplicate notifications (created=0 on pass 2 & 3)');

// Read/Unread state + Staff role filter + Cross-org isolation
$adminInbox = AlertService::listNotifications($orgAId, $adminAId, 'admin');
$staffInbox = AlertService::listNotifications($orgAId, $staffId, 'staff');
assertAlert($adminInbox['unread_count'] > $staffInbox['unread_count'] && $staffInbox['unread_count'] > 0, 'Admin sees admin+all alerts; Staff sees only operational all alerts');

$firstId = (int) $adminInbox['items'][0]['id'];
$crossMark = AlertService::markNotificationRead($orgBId, $adminBId, 'admin', $firstId, 1);
assertAlert($crossMark['success'] === false && (int) ($crossMark['status'] ?? 0) === 404, 'Org B blocked from marking Org A notification (404)');

$readOne = AlertService::markNotificationRead($orgAId, $adminAId, 'admin', $firstId, 1);
$readAll = AlertService::markAllNotificationsRead($orgAId, $adminAId, 'admin');
$afterInbox = AlertService::listNotifications($orgAId, $adminAId, 'admin');
assertAlert($readOne['success'] === true && $readAll['success'] === true && $afterInbox['unread_count'] === 0, 'Mark read & mark all read clear unread_count cleanly');

echo "\nAll Phase 08 Smart Features & Notifications tests PASSED!\n";
