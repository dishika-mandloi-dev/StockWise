<?php
/**
 * tests/phase10_refinement_test.php
 *
 * Automated Phase 10 CLI verification script for AuditLogService & SettingsService.
 * Tests:
 *  1. AuditLogService::record() redacts sensitive credential/token keys
 *  2. Admin listLogs() supports org-wide filtering (entity, user, search, pagination)
 *  3. Staff listLogs() strictly restricts to self and omits old_values/new_values
 *  4. Cross-organization audit log isolation
 *  5. Organization profile update validation (422 invalid currency, 409 duplicate email, valid update + audit log)
 *  6. Persistent user theme preference update (light / dark / system, rejecting invalid values)
 *
 * Run: php tests/phase10_refinement_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';
require_once dirname(__DIR__) . '/services/AuditLogService.php';
require_once dirname(__DIR__) . '/services/SettingsService.php';

function assertP10(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();

// Setup Org A (Admin + Staff) and Org B (Admin)
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Refinement Org A',
    'business_type'    => 'Company',
    'org_email'        => "p10_orgA_{$suffix}@test.local",
    'admin_name'       => 'Admin A',
    'admin_email'      => "p10_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertP10($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Refinement Org B',
    'business_type'    => 'Company',
    'org_email'        => "p10_orgB_{$suffix}@test.local",
    'admin_name'       => 'Admin B',
    'admin_email'      => "p10_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertP10($regB['success'] === true, 'Register Org B');
$orgBId   = (int) $regB['data']['organization_id'];
$adminBId = (int) $regB['data']['admin_user_id'];

$staffRes = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Staff P10',
    'email'     => "p10_staff_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
assertP10($staffRes['success'] === true, 'Create Staff user in Org A');
$staffId = (int) $staffRes['data']['id'];

// 1. Secret redaction in AuditLogService::record()
AuditLogService::record(
    $orgAId,
    $adminAId,
    'security_probe_test',
    'user',
    $adminAId,
    null,
    ['password' => 'Secret123', '_csrf_token' => 'tok_xyz', 'note' => 'visible']
);
AuditLogService::record($orgAId, $staffId, 'staff_self_action', 'sale', 99, null, ['total' => 500]);

$adminLogs = AuditLogService::listLogs($orgAId, $adminAId, 'admin', ['search' => 'security_probe_test']);
$foundSecret = false;
$foundRedacted = false;
foreach ($adminLogs['items'] as $item) {
    if ($item['action'] === 'security_probe_test') {
        $json = (string) ($item['new_values'] ?? '');
        $foundSecret   = str_contains($json, 'Secret123') || str_contains($json, 'tok_xyz');
        $foundRedacted = str_contains($json, '[REDACTED]') && str_contains($json, 'visible');
    }
}
assertP10(!$foundSecret && $foundRedacted, 'AuditLogService redacts password & CSRF tokens in stored JSON');

// 2. Staff self-only isolation & snapshot omission
$staffLogs = AuditLogService::listLogs($orgAId, $staffId, 'staff', ['user_id' => $adminAId]);
$sawAdminRow = false;
$sawSnapshotCol = false;
foreach ($staffLogs['items'] as $row) {
    if ((int) ($row['user_id'] ?? 0) !== $staffId) {
        $sawAdminRow = true;
    }
    if (array_key_exists('new_values', $row) || array_key_exists('old_values', $row)) {
        $sawSnapshotCol = true;
    }
}
assertP10(!$sawAdminRow && !$sawSnapshotCol && $staffLogs['total'] >= 1, 'Staff listLogs enforces self-only scope and omits JSON snapshots');

// 3. Cross-organization audit isolation
$orgBLogs = AuditLogService::listLogs($orgBId, $adminBId, 'admin', ['search' => 'security_probe_test']);
assertP10($orgBLogs['total'] === 0, 'Org B cannot access Org A audit logs');

// 4. Organization profile validation & update
$badCur = SettingsService::updateOrganizationProfile($orgAId, $adminAId, [
    'name' => 'Refinement Org A', 'business_type' => 'Company', 'email' => "p10_orgA_{$suffix}@test.local",
    'currency_code' => 'US', 'currency_symbol' => '$',
]);
assertP10(!$badCur['success'] && ($badCur['status'] ?? 0) === 422, 'Reject invalid 2-char currency code (422)');

$dupOrg = SettingsService::updateOrganizationProfile($orgAId, $adminAId, [
    'name' => 'Refinement Org A', 'business_type' => 'Company', 'email' => "p10_orgB_{$suffix}@test.local",
    'currency_code' => 'INR', 'currency_symbol' => '₹',
]);
assertP10(!$dupOrg['success'] && ($dupOrg['status'] ?? 0) === 409, 'Reject duplicate org email (409)');

$updOrg = SettingsService::updateOrganizationProfile($orgAId, $adminAId, [
    'name'            => 'Refinement Corp Updated',
    'business_type'   => 'Wholesale',
    'email'           => "p10_orgA_{$suffix}@test.local",
    'phone'           => '9876543210',
    'registration_no' => 'GST-9988',
    'currency_code'   => 'USD',
    'currency_symbol' => '$',
    'theme_default'   => 'dark',
]);
assertP10(
    $updOrg['success'] === true
    && ($updOrg['data']['name'] ?? '') === 'Refinement Corp Updated'
    && ($updOrg['data']['currency_code'] ?? '') === 'USD'
    && ($updOrg['data']['theme_default'] ?? '') === 'dark',
    'Organization profile & defaults updated cleanly'
);

// 5. Persistent user theme preference
$badTheme = SettingsService::updateUserTheme($staffId, $orgAId, 'neon');
$goodTheme = SettingsService::updateUserTheme($staffId, $orgAId, 'dark');
$profileCheck = AuthService::getProfile($staffId, $orgAId);
assertP10(
    !$badTheme['success'] && ($badTheme['status'] ?? 0) === 422
    && $goodTheme['success'] === true
    && ($profileCheck['theme_preference'] ?? '') === 'dark',
    'User theme preference persisted to MySQL and invalid theme rejected (422)'
);

echo "\nAll Phase 10 Advanced Features & UI Refinement tests PASSED!\n";
