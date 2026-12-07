<?php
/**
 * tests/phase02_auth_test.php
 *
 * Automated Phase 02 service-layer verification script (CLI).
 * Tests:
 *  1. Atomic Organization + Admin registration
 *  2. Duplicate registration rejection (409)
 *  3. Invalid login rejection (401)
 *  4. Valid Admin login & role check
 *  5. Staff creation & cross-organization isolation check
 *  6. Deactivated staff login rejection (403)
 *  7. Password change & re-login verification
 *
 * Run: php tests/phase02_auth_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';

function assertTrue(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();
$orgAEmail   = "orgA_{$suffix}@test.local";
$adminAEmail = "adminA_{$suffix}@test.local";
$staffAEmail = "staffA_{$suffix}@test.local";
$orgBEmail   = "orgB_{$suffix}@test.local";
$adminBEmail = "adminB_{$suffix}@test.local";

echo "=== StockWise Phase 02 Auth & Isolation Test ===\n";

// 1. Register Org A + Admin A
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Test Org A',
    'business_type'    => 'Retail Shop',
    'org_email'        => $orgAEmail,
    'admin_name'       => 'Admin A',
    'admin_email'      => $adminAEmail,
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertTrue($regA['success'] === true, 'Register Org A + Admin A atomically');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

// 2. Duplicate registration rejected
$dup = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Test Org A Dup',
    'business_type'    => 'Retail Shop',
    'org_email'        => $orgAEmail,
    'admin_name'       => 'Admin Dup',
    'admin_email'      => $adminAEmail,
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertTrue($dup['success'] === false && ($dup['status'] ?? 0) === 409, 'Reject duplicate organization/admin email');

// 3. Invalid login rejected
$badLogin = AuthService::login($adminAEmail, 'WrongPassword!');
assertTrue($badLogin['success'] === false && ($badLogin['status'] ?? 0) === 401, 'Reject invalid password');

// 4. Valid Admin login
$goodLogin = AuthService::login($adminAEmail, 'StrongPass#123');
assertTrue($goodLogin['success'] === true && ($goodLogin['data']['role'] ?? '') === 'admin', 'Valid Admin login returns admin role');

// 5. Register Org B and verify cross-organization staff isolation
$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Test Org B',
    'business_type'    => 'Warehouse',
    'org_email'        => $orgBEmail,
    'admin_name'       => 'Admin B',
    'admin_email'      => $adminBEmail,
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertTrue($regB['success'] === true, 'Register Org B + Admin B');
$orgBId   = (int) $regB['data']['organization_id'];
$adminBId = (int) $regB['data']['admin_user_id'];

$staffCreate = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Staff A',
    'email'     => $staffAEmail,
    'password'  => 'StaffPass#123',
]);
assertTrue($staffCreate['success'] === true, 'Admin A creates Staff A');
$staffAId = (int) $staffCreate['data']['id'];

// Admin B attempts to deactivate Staff A (belongs to Org A) -> MUST FAIL 404!
$crossOrgAttempt = StaffService::setStaffStatus($orgBId, $adminBId, $staffAId, 'inactive');
assertTrue($crossOrgAttempt['success'] === false && ($crossOrgAttempt['status'] ?? 0) === 404, 'Cross-organization staff modification blocked');

// 6. Deactivate Staff A by Admin A, then verify Staff A login is blocked
$deact = StaffService::setStaffStatus($orgAId, $adminAId, $staffAId, 'inactive');
assertTrue($deact['success'] === true, 'Admin A deactivates Staff A');

$deactLogin = AuthService::login($staffAEmail, 'StaffPass#123');
assertTrue($deactLogin['success'] === false && ($deactLogin['status'] ?? 0) === 403, 'Deactivated staff account blocked at login');

// 7. Change Admin A password and verify new password works
$pwChange = AuthService::changePassword($adminAId, $orgAId, 'StrongPass#123', 'NewStrong#456', 'NewStrong#456');
assertTrue($pwChange['success'] === true, 'Admin A changes password');

$relogin = AuthService::login($adminAEmail, 'NewStrong#456');
assertTrue($relogin['success'] === true, 'Admin A logs in with updated password');

echo "All Phase 02 automated checks passed!\n";
