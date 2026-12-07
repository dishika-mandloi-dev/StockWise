<?php
/**
 * tests/phase07_asset_test.php
 *
 * Automated Phase 07 CLI verification script for AssetService & MaintenanceService.
 * Tests:
 *  1. Asset category creation, asset registration, and duplicate asset_code rejection (409)
 *  2. Asset assignment to staff + duplicate active assignment rejection (409)
 *  3. Atomic asset transfer from Staff 1 to Staff 2 (transfer_from_assignment_id chain)
 *  4. Staff issue reporting blocked on unassigned asset (403), allowed on assigned asset
 *  5. Admin issue resolution, asset return with 'damaged' status, and retirement block while assigned (400)
 *  6. Maintenance record creation ('in_progress' -> 'completed') restoring asset to 'available'
 *  7. Asset retirement/disposal preserving historical records + cross-organization isolation (404)
 *
 * Run: php tests/phase07_asset_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';
require_once dirname(__DIR__) . '/services/AssetService.php';
require_once dirname(__DIR__) . '/services/MaintenanceService.php';

function assertAsset(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();

// Setup Org A (Admin + 2 Staff) and Org B (Admin)
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Asset Test Org A',
    'business_type'    => 'IT Company',
    'org_email'        => "ast_orgA_{$suffix}@test.local",
    'admin_name'       => 'Asset Admin A',
    'admin_email'      => "ast_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertAsset($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Asset Test Org B',
    'business_type'    => 'IT Company',
    'org_email'        => "ast_orgB_{$suffix}@test.local",
    'admin_name'       => 'Asset Admin B',
    'admin_email'      => "ast_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertAsset($regB['success'] === true, 'Register Org B');
$orgBId   = (int) $regB['data']['organization_id'];
$adminBId = (int) $regB['data']['admin_user_id'];

$staff1 = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Rohan Staff 1',
    'email'     => "ast_staff1_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
$staff2 = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Priya Staff 2',
    'email'     => "ast_staff2_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
assertAsset($staff1['success'] === true && $staff2['success'] === true, 'Create 2 Staff users in Org A');
$s1Id = (int) $staff1['data']['id'];
$s2Id = (int) $staff2['data']['id'];

// 1. Category & Asset creation + duplicate asset_code check
$cat = AssetService::createCategory($orgAId, $adminAId, [
    'name'        => 'Laptops',
    'description' => 'Company laptops and workstations',
]);
assertAsset($cat['success'] === true, 'Create asset category');
$catId = (int) $cat['data']['id'];

$laptopCode = 'AST-LTP-' . substr($suffix, -4);
$assetRes = AssetService::createAsset($orgAId, $adminAId, [
    'category_id'     => $catId,
    'asset_code'      => $laptopCode,
    'name'            => 'Dell Latitude 5440',
    'serial_number'   => 'SN-DL-' . $suffix,
    'purchase_date'   => date('Y-m-d', strtotime('-6 months')),
    'purchase_value'  => 78000.00,
    'warranty_expiry' => date('Y-m-d', strtotime('+18 months')),
    'asset_condition' => 'excellent',
    'location'        => 'HQ Floor 2',
]);
assertAsset($assetRes['success'] === true && !empty($assetRes['data']['id']), 'Register asset');
$assetId = (int) $assetRes['data']['id'];
$initialDetail = AssetService::getAssetDetail($orgAId, $assetId);
assertAsset(($initialDetail['asset']['status'] ?? '') === 'available', 'New asset starts in available status');

$dupCode = AssetService::createAsset($orgAId, $adminAId, [
    'category_id' => $catId,
    'asset_code'  => $laptopCode,
    'name'        => 'Duplicate Asset Code Check',
]);
assertAsset($dupCode['success'] === false && (int) ($dupCode['status'] ?? 0) === 409, 'Duplicate asset_code rejected with 409');

// 2. Assign to Staff 1 + Duplicate active assignment guard
$assign1 = AssetService::assignAsset($orgAId, $adminAId, [
    'asset_id'             => $assetId,
    'assigned_to_user_id'  => $s1Id,
    'expected_return_date' => date('Y-m-d', strtotime('+90 days')),
    'location'             => 'Engineering Desk 12',
    'notes'                => 'Initial laptop issue to Rohan',
]);
assertAsset($assign1['success'] === true, 'Assign asset to Staff 1');

$dupAssign = AssetService::assignAsset($orgAId, $adminAId, [
    'asset_id'            => $assetId,
    'assigned_to_user_id' => $s2Id,
    'notes'               => 'Should fail because asset is already assigned',
]);
assertAsset($dupAssign['success'] === false && (int) ($dupAssign['status'] ?? 0) === 409, 'Conflicting active assignment blocked with 409');

// Retirement blocked while assigned
$retireBlocked = AssetService::retireAsset($orgAId, $adminAId, $assetId, [
    'disposal_notes' => 'Attempt early retire',
]);
assertAsset($retireBlocked['success'] === false && (int) ($retireBlocked['status'] ?? 0) === 400, 'Retirement blocked while asset is assigned (400)');

// 3. Transfer from Staff 1 to Staff 2
$transfer = AssetService::transferAsset($orgAId, $adminAId, $assetId, [
    'assigned_to_user_id' => $s2Id,
    'location'            => 'QA Desk 4',
    'notes'               => 'Reassigned to Priya for QA sprint',
]);
assertAsset($transfer['success'] === true, 'Transfer asset from Staff 1 to Staff 2');

$s1Assets = AssetService::listMyAssignedAssets($orgAId, $s1Id);
$s2Assets = AssetService::listMyAssignedAssets($orgAId, $s2Id);
assertAsset(count($s1Assets['active'] ?? []) === 0 && count($s2Assets['active'] ?? []) === 1, 'Staff 1 has 0 active assets; Staff 2 has 1');

// 4. Staff issue reporting RBAC check
$unassignedReport = MaintenanceService::reportIssue($orgAId, $s1Id, 'staff', [
    'asset_id'    => $assetId,
    'title'       => 'Unauthorized issue',
    'description' => 'Staff 1 no longer holds this laptop',
    'severity'    => 'medium',
]);
assertAsset($unassignedReport['success'] === false && (int) ($unassignedReport['status'] ?? 0) === 403, 'Staff 1 blocked from reporting issue on unassigned asset (403)');

$validReport = MaintenanceService::reportIssue($orgAId, $s2Id, 'staff', [
    'asset_id'    => $assetId,
    'title'       => 'Screen flicker & cracked hinge',
    'description' => 'Display flickers when lid moves past 90 degrees',
    'severity'    => 'high',
]);
assertAsset($validReport['success'] === true, 'Staff 2 reports issue on currently assigned asset');
$issueId = (int) $validReport['data']['id'];

// 5. Return damaged asset & resolve issue
$returnRes = AssetService::returnAsset($orgAId, $adminAId, $assetId, [
    'return_condition' => 'damaged',
    'next_status'      => 'damaged',
    'location'         => 'IT Repair Bench',
    'notes'            => 'Returned by Priya for hinge repair',
]);
assertAsset($returnRes['success'] === true, 'Return asset in damaged condition');

$resolveRes = MaintenanceService::resolveIssue($orgAId, $adminAId, $issueId, [
    'status'           => 'in_review',
    'resolution_notes' => 'Acknowledged; creating vendor repair ticket',
]);
assertAsset($resolveRes['success'] === true, 'Admin updates issue to in_review');

// 6. Maintenance lifecycle ('in_progress' -> 'completed' restores 'available')
$maintCreate = MaintenanceService::createMaintenanceRecord($orgAId, $adminAId, [
    'asset_id'          => $assetId,
    'maintenance_type'  => 'repair',
    'service_date'      => date('Y-m-d'),
    'next_service_date' => date('Y-m-d', strtotime('+180 days')),
    'vendor_name'       => 'Dell Authorized Care',
    'cost'              => 4500.00,
    'description'       => 'Replaced hinge assembly and eDP display cable',
    'status'            => 'in_progress',
]);
assertAsset($maintCreate['success'] === true, 'Create in_progress maintenance record');
$maintId = (int) $maintCreate['data']['id'];

$detailMid = AssetService::getAssetDetail($orgAId, $assetId);
assertAsset(($detailMid['asset']['status'] ?? '') === 'under_maintenance', 'Asset automatically moved to under_maintenance');

$maintDone = MaintenanceService::updateMaintenanceStatus($orgAId, $adminAId, $maintId, [
    'status'            => 'completed',
    'cost'              => 4500.00,
    'next_service_date' => date('Y-m-d', strtotime('+180 days')),
]);
assertAsset($maintDone['success'] === true, 'Complete maintenance record');

$detailDone = AssetService::getAssetDetail($orgAId, $assetId);
assertAsset(($detailDone['asset']['status'] ?? '') === 'available', 'Completed maintenance restores asset to available');

// Also resolve the issue
$issueResolved = MaintenanceService::resolveIssue($orgAId, $adminAId, $issueId, [
    'status'           => 'resolved',
    'resolution_notes' => 'Repaired under maintenance ticket #' . $maintId,
]);
assertAsset($issueResolved['success'] === true, 'Resolve issue after repair');

// 7. Retire asset & verify terminal transition + cross-org isolation
$retireRes = AssetService::retireAsset($orgAId, $adminAId, $assetId, [
    'disposal_notes' => 'End-of-project write-off after verification test',
]);
assertAsset($retireRes['success'] === true, 'Retire available asset');

$assignRetired = AssetService::assignAsset($orgAId, $adminAId, [
    'asset_id'            => $assetId,
    'assigned_to_user_id' => $s1Id,
]);
assertAsset($assignRetired['success'] === false && (int) ($assignRetired['status'] ?? 0) === 400, 'Retired asset cannot be assigned (400)');

$detailFinal = AssetService::getAssetDetail($orgAId, $assetId);
assertAsset(
    $detailFinal !== null
    && ($detailFinal['asset']['status'] ?? '') === 'retired'
    && count($detailFinal['assignments']) === 2
    && count($detailFinal['maintenance']) === 1
    && count($detailFinal['issues']) === 1,
    'Historical assignments, maintenance, and issues preserved after retirement'
);

$crossOrgDetail = AssetService::getAssetDetail($orgBId, $assetId);
$crossOrgAssign = AssetService::assignAsset($orgBId, $adminBId, [
    'asset_id'            => $assetId,
    'assigned_to_user_id' => $s1Id,
]);
assertAsset($crossOrgDetail === null && $crossOrgAssign['success'] === false && (int) ($crossOrgAssign['status'] ?? 0) === 404, 'Cross-organization asset access & assignment blocked');

echo "\nAll Phase 07 Asset & Maintenance tests PASSED!\n";
