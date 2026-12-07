<#
.SYNOPSIS
  Runs PHP syntax linting and all StockWise Phase 02-11 automated CLI tests.
  Requires XAMPP PHP 8.x (or php in PATH), configured .env, and imported MySQL 8.0 schema + migrations.
#>

$phpExe = if (Get-Command php -ErrorAction SilentlyContinue) {
  'php'
} elseif (Test-Path 'C:\xampp\php\php.exe') {
  'C:\xampp\php\php.exe'
} else {
  Write-Error "PHP 8.x executable not found in PATH or C:\xampp\php\php.exe. Install XAMPP first."
  exit 1
}

if (-not (Test-Path '.env')) {
  Write-Error ".env file not found. Copy .env.example to .env and configure MySQL credentials first."
  exit 1
}

Write-Host "=== 1. PHP Syntax Check (php -l) ===" -ForegroundColor Cyan
$lintFailed = $false
Get-ChildItem -Recurse -Filter *.php | ForEach-Object {
  & $phpExe -l $_.FullName | Out-Null
  if ($LASTEXITCODE -ne 0) {
    Write-Host "[LINT FAIL] $($_.FullName)" -ForegroundColor Red
    $lintFailed = $true
  }
}
if ($lintFailed) { exit 1 }
Write-Host "[PASS] All PHP files passed syntax lint." -ForegroundColor Green

Write-Host "`n=== 2. Running Automated CLI Test Suites ===" -ForegroundColor Cyan
$suites = @(
  'tests\test_db_connection.php',
  'tests\phase02_auth_test.php',
  'tests\phase03_dashboard_test.php',
  'tests\phase04_inventory_test.php',
  'tests\phase05_purchase_test.php',
  'tests\phase06_sale_test.php',
  'tests\phase07_asset_test.php',
  'tests\phase08_alerts_test.php',
  'tests\phase09_analytics_test.php',
  'tests\phase10_refinement_test.php',
  'tests\phase11_security_and_regression_test.php'
)

foreach ($suite in $suites) {
  if (Test-Path $suite) {
    Write-Host "`n--- Running $suite ---" -ForegroundColor Yellow
    & $phpExe $suite
    if ($LASTEXITCODE -ne 0) {
      Write-Host "[FAIL] $suite exited with code $LASTEXITCODE" -ForegroundColor Red
      exit $LASTEXITCODE
    }
  }
}

Write-Host "`nALL STOCKWISE CLI SUITES PASSED!" -ForegroundColor Green
