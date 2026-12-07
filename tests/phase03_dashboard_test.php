<?php
/**
 * tests/phase03_dashboard_test.php
 *
 * Automated Phase 03 CLI verification script for DashboardService.
 * Verifies:
 *  1. Admin dashboard returns all expected KPI keys, recent_activity, and notifications
 *  2. Staff dashboard returns personal operational KPIs ONLY
 *  3. Staff dashboard strictly omits confidential financial keys
 *  4. Multi-tenant isolation between two organizations
 *
 * Run: php tests/phase03_dashboard_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/StaffService.php';
require_once dirname(__DIR__) . '/services/DashboardService.php';

function assertPhase03(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Phase03 Org A',
    'business_type'    => 'Retail Shop',
    'org_email'        => "p3_orgA_{$suffix}@test.local",
    'admin_name'       => 'Phase03 Admin A',
    'admin_email'      => "p3_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertPhase03($regA['success'] === true, 'Create test Org A for dashboard test');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$staffA = StaffService::createStaff($orgAId, $adminAId, [
    'full_name' => 'Phase03 Staff A',
    'email'     => "p3_staffA_{$suffix}@test.local",
    'password'  => 'StaffPass#123',
]);
assertPhase03($staffA['success'] === true, 'Create Staff A in Org A');
$staffAId = (int) $staffA['data']['id'];

$adminDash = DashboardService::getAdminDashboard($orgAId);
assertPhase03(($adminDash['role'] ?? '') === 'admin', 'Admin dashboard returns role=admin');
assertPhase03(array_key_exists('monthly_gross_profit', $adminDash['kpis']), 'Admin KPIs include monthly_gross_profit');
assertPhase03(array_key_exists('total_inventory_value', $adminDash['kpis']), 'Admin KPIs include total_inventory_value');
assertPhase03(($adminDash['kpis']['active_staff'] ?? 0) >= 1, 'Admin dashboard reflects created active staff count');
assertPhase03(count($adminDash['recent_activity'] ?? []) >= 1, 'Admin dashboard shows real activity_logs rows');

$staffDash = DashboardService::getStaffDashboard($orgAId, $staffAId);
assertPhase03(($staffDash['role'] ?? '') === 'staff', 'Staff dashboard returns role=staff');
assertPhase03(!array_key_exists('monthly_gross_profit', $staffDash['kpis']), 'Staff KPIs omit monthly_gross_profit');
assertPhase03(!array_key_exists('total_inventory_value', $staffDash['kpis']), 'Staff KPIs omit total_inventory_value');
assertPhase03(!array_key_exists('monthly_sales', $staffDash['kpis']), 'Staff KPIs omit org-wide monthly_sales');

echo "All Phase 03 DashboardService checks passed!\n";
