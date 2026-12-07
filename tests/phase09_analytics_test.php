<?php
/**
 * tests/phase09_analytics_test.php
 *
 * Automated Phase 09 CLI verification script for AnalyticsService.
 * Tests:
 *  1. Empty dataset & division-by-zero protection (0 invoices, 0 assets, 0 revenue)
 *  2. Invalid date ranges & granularity rejection (422)
 *  3. Exact financial separation: Sales Revenue vs Gross Profit vs Inventory Valuation (WAC) vs Purchase Spend vs Maintenance Expenses
 *  4. Daily / Monthly / Yearly sales trends, best-selling & slow-moving products, supplier summary, stock movements, and asset utilization
 *  5. CSV formula injection sanitization (=, +, -, @, tab) & invalid report key rejection
 *  6. Cross-organization analytics isolation
 *
 * Run: php tests/phase09_analytics_test.php
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/services/AuthService.php';
require_once dirname(__DIR__) . '/services/InventoryService.php';
require_once dirname(__DIR__) . '/services/PurchaseService.php';
require_once dirname(__DIR__) . '/services/SaleService.php';
require_once dirname(__DIR__) . '/services/AssetService.php';
require_once dirname(__DIR__) . '/services/MaintenanceService.php';
require_once dirname(__DIR__) . '/services/AnalyticsService.php';

function assertAnalytic(bool $cond, string $label): void
{
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    if (!$cond) {
        exit(1);
    }
}

$suffix = (string) time();

// Setup Org A & empty Org B
$regA = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Analytics Org A',
    'business_type'    => 'Electronics',
    'org_email'        => "an_orgA_{$suffix}@test.local",
    'admin_name'       => 'Analytics Admin A',
    'admin_email'      => "an_adminA_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertAnalytic($regA['success'] === true, 'Register Org A');
$orgAId   = (int) $regA['data']['organization_id'];
$adminAId = (int) $regA['data']['admin_user_id'];

$regB = AuthService::registerBusinessAndAdmin([
    'org_name'         => 'Analytics Empty Org B',
    'business_type'    => 'Retail',
    'org_email'        => "an_orgB_{$suffix}@test.local",
    'admin_name'       => 'Analytics Admin B',
    'admin_email'      => "an_adminB_{$suffix}@test.local",
    'password'         => 'StrongPass#123',
    'confirm_password' => 'StrongPass#123',
]);
assertAnalytic($regB['success'] === true, 'Register Empty Org B');
$orgBId = (int) $regB['data']['organization_id'];

// 1. Empty dataset & div-by-zero test on Org B
$emptyReport = AnalyticsService::getAnalyticsReport($orgBId);
assertAnalytic(
    $emptyReport['success'] === true
    && $emptyReport['summary']['sales_revenue'] === 0.0
    && $emptyReport['summary']['gross_margin_pct'] === 0.0
    && $emptyReport['summary']['avg_order_value'] === 0.0
    && $emptyReport['summary']['asset_utilization_pct'] === 0.0,
    'Empty dataset returns zero metrics without division-by-zero'
);

// 2. Invalid date range & granularity checks
$badDate1 = AnalyticsService::getAnalyticsReport($orgAId, ['from_date' => '2026-02-30', 'to_date' => '2026-03-01']);
$badDate2 = AnalyticsService::getAnalyticsReport($orgAId, ['from_date' => '2026-05-10', 'to_date' => '2026-05-01']);
$badGran  = AnalyticsService::getAnalyticsReport($orgAId, ['granularity' => 'weekly']);
assertAnalytic(
    !$badDate1['success'] && ($badDate1['status'] ?? 0) === 422
    && !$badDate2['success'] && ($badDate2['status'] ?? 0) === 422
    && !$badGran['success'] && ($badGran['status'] ?? 0) === 422,
    'Reject invalid calendar date, inverted range, and invalid granularity (422)'
);

$yearlyDefaults = AnalyticsService::validateFilters(['granularity' => 'yearly']);
$expectedYearlyFrom = (new DateTimeImmutable('today'))->modify('-2 years')->format('Y-01-01');
assertAnalytic(
    $yearlyDefaults['success'] === true
    && ($yearlyDefaults['granularity'] ?? '') === 'yearly'
    && ($yearlyDefaults['from_date'] ?? '') === $expectedYearlyFrom
    && ($yearlyDefaults['to_date'] ?? '') === date('Y-m-d'),
    'Yearly granularity resolves default 2-year Jan-01 range reliably in PHP 8.3'
);

// 3. Populate known sample transactions in Org A
$catId = (int) InventoryService::createCategory($orgAId, $adminAId, ['name' => 'Peripherals'])['data']['id'];
$supId = (int) PurchaseService::createSupplier($orgAId, $adminAId, ['name' => 'TechDistri Co'])['data']['id'];

// Product with spreadsheet formula injection payload in name to verify CSV defense
$prodId = (int) InventoryService::createProduct($orgAId, $adminAId, [
    'category_id'    => $catId,
    'sku'            => 'AN-01',
    'name'           => '=SUM(1+1) Mechanical Keyboard',
    'purchase_price' => 100.00,
    'selling_price'  => 180.00,
    'initial_stock'  => 0,
])['data']['id'];

// Purchase 10 units @ 100 = 1000.00 (paid 400 -> pending dues 600)
$purRes = PurchaseService::createPurchase($orgAId, $adminAId, [
    'supplier_id'       => $supId,
    'invoice_reference' => 'AN-INV-' . $suffix,
    'purchase_date'     => date('Y-m-d'),
    'payment_status'    => 'partial',
    'paid_amount'       => 400.00,
    'status'            => 'confirmed',
    'items'             => [['product_id' => $prodId, 'quantity' => 10, 'unit_cost' => 100.00]],
]);
assertAnalytic($purRes['success'] === true, 'Confirm sample purchase of 10 units @ 100.00');

// Sell 4 units @ 180 = 720.00 revenue, 400.00 COGS, 320.00 gross profit (44.44% margin)
$saleRes = SaleService::createSale($orgAId, $adminAId, [
    'submit_token' => 'tok_an_' . $suffix,
    'items'        => [['product_id' => $prodId, 'quantity' => 4]],
]);
assertAnalytic($saleRes['success'] === true, 'Record sample sale of 4 units @ 180.00');

// Assets: 2 assets (1 assigned @ 50000, 1 available @ 30000) => 50% utilization
$astCatId = (int) AssetService::createCategory($orgAId, $adminAId, ['name' => 'Workstations'])['data']['id'];
$ast1Id = (int) AssetService::createAsset($orgAId, $adminAId, [
    'category_id' => $astCatId, 'asset_code' => 'AN-AST-1', 'name' => 'Server Rack', 'purchase_value' => 50000.00,
])['data']['id'];
$ast2Id = (int) AssetService::createAsset($orgAId, $adminAId, [
    'category_id' => $astCatId, 'asset_code' => 'AN-AST-2', 'name' => 'UPS Backup', 'purchase_value' => 30000.00,
])['data']['id'];
AssetService::assignAsset($orgAId, $adminAId, ['asset_id' => $ast1Id, 'assigned_to_user_id' => $adminAId]);

// Maintenance expense: 2500.00
MaintenanceService::createMaintenanceRecord($orgAId, $adminAId, [
    'asset_id' => $ast2Id, 'maintenance_type' => 'repair', 'service_date' => date('Y-m-d'), 'cost' => 2500.00, 'status' => 'completed',
]);

// 4. Verify numerical calculations against known ground truth
$repDaily   = AnalyticsService::getAnalyticsReport($orgAId, ['granularity' => 'daily']);
$repMonthly = AnalyticsService::getAnalyticsReport($orgAId, ['granularity' => 'monthly']);
$repYearly  = AnalyticsService::getAnalyticsReport($orgAId, ['granularity' => 'yearly']);

$s = $repMonthly['summary'];
assertAnalytic(abs($s['sales_revenue'] - 720.00) < 0.01, 'Sales Revenue == 720.00');
assertAnalytic(abs($s['sales_cogs'] - 400.00) < 0.01, 'COGS == 400.00');
assertAnalytic(abs($s['gross_profit'] - 320.00) < 0.01, 'Gross Profit == 320.00');
assertAnalytic(abs($s['gross_margin_pct'] - 44.44) < 0.05, 'Gross Margin % == 44.44%');
assertAnalytic(abs($s['inventory_cost_value'] - 600.00) < 0.01, 'Remaining Inventory Cost Value (6 * 100) == 600.00');
assertAnalytic(abs($s['inventory_retail_value'] - 1080.00) < 0.01, 'Remaining Inventory Retail Value (6 * 180) == 1080.00');
assertAnalytic(abs($s['purchase_spend'] - 1000.00) < 0.01 && abs($s['pending_supplier_dues'] - 600.00) < 0.01, 'Purchase Spend == 1000.00 & Dues == 600.00');
assertAnalytic(abs($s['asset_utilization_pct'] - 50.0) < 0.01, 'Asset Utilization == 50.0% (1/2 active assets assigned)');
assertAnalytic(abs($s['maintenance_expense'] - 2500.00) < 0.01, 'Maintenance Expense == 2500.00 (separate from COGS & Inventory)');
assertAnalytic(
    count($repDaily['sales_trend']) === 1
    && count($repMonthly['sales_trend']) === 1
    && count($repYearly['sales_trend']) === 1,
    'Daily, Monthly, and Yearly sales trend queries return grouped buckets'
);

// 5. CSV Formula Injection Protection & Invalid Report Key
assertAnalytic(
    AnalyticsService::sanitizeCsvCell('=CMD|calc') === "'=CMD|calc"
    && AnalyticsService::sanitizeCsvCell('+1+1') === "'+1+1"
    && AnalyticsService::sanitizeCsvCell('-2+3') === "'-2+3"
    && AnalyticsService::sanitizeCsvCell('@SUM(A1)') === "'@SUM(A1)"
    && AnalyticsService::sanitizeCsvCell("\t=evil") === "'\t=evil",
    'sanitizeCsvCell neutralizes =, +, -, @, and tab triggers'
);

$csvBest = AnalyticsService::getCsvExportData($orgAId, 'best_selling');
assertAnalytic(
    $csvBest['success'] === true
    && isset($csvBest['rows'][0][1])
    && $csvBest['rows'][0][1] === "'=SUM(1+1) Mechanical Keyboard",
    'CSV export escapes dangerous formula payload inside real product name'
);

$badCsv = AnalyticsService::getCsvExportData($orgAId, 'non_existent_report');
assertAnalytic(!$badCsv['success'] && ($badCsv['status'] ?? 0) === 422, 'Reject invalid CSV report key (422)');

// 6. Cross-Org Isolation re-check after Org A data exists
$orgBAfter = AnalyticsService::getAnalyticsReport($orgBId);
assertAnalytic(
    $orgBAfter['summary']['sales_revenue'] === 0.0
    && $orgBAfter['summary']['inventory_cost_value'] === 0.0
    && $orgBAfter['summary']['maintenance_expense'] === 0.0,
    'Org B remains completely isolated from Org A analytics'
);

echo "\nAll Phase 09 Business Analytics & CSV Export tests PASSED!\n";
