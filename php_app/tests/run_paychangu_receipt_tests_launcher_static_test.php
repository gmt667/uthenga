<?php
$launcher = file_get_contents(dirname(__DIR__) . '/tools/run_paychangu_receipt_tests.ps1');
if ($launcher === false) throw new RuntimeException('Receipt test launcher is missing.');
foreach ([
    'Split-Path -Parent $MyInvocation.MyCommand.Path',
    "Resolve-Path -LiteralPath (Join-Path \$toolDirectory '..\\..')",
    'UTHENGA_TEST_PHP_BINARY',
    'C:\\xampp\\php\\php.exe',
    'Read-Host \'Enter test database password\' -AsSecureString',
    'SecureStringToBSTR',
    'ZeroFreeBSTR',
    'finally',
    'Uthenga PayChangu receipt test launcher D2.4D.1E v2',
    'financial_test_preflight.php',
    'financial_test_reset.php',
    'financial_test_bootstrap.php',
    'paychangu_receipt_ingestion_scenarios.php',
    'Remove-Item Env:UTHENGA_TEST_DB_PASSWORD',
    'Remove-Item Env:UTHENGA_TEST_DB_HOST',
    'Remove-Item Env:UTHENGA_ENV',
    'if ($LASTEXITCODE -ne 0)',
] as $required) {
    if (!str_contains($launcher, $required)) throw new RuntimeException('Launcher lacks required safety control: ' . $required);
}
$preflight = strpos($launcher, 'financial_test_preflight.php');
$reset = strpos($launcher, 'financial_test_reset.php');
$bootstrap = strpos($launcher, 'financial_test_bootstrap.php');
$scenarios = strpos($launcher, 'paychangu_receipt_ingestion_scenarios.php');
if ($preflight === false || $reset === false || $bootstrap === false || $scenarios === false || !($preflight < $reset && $reset < $bootstrap && $bootstrap < $scenarios)) throw new RuntimeException('Launcher test stages are not ordered safely.');
if (str_contains($launcher, "Arguments = @('--confirm')")) throw new RuntimeException('Launcher bypasses the reset tool operator confirmation.');
if (preg_match('/UTHENGA_TEST_DB_PASSWORD\s*=\s*[\'\"][^\'\"]+/i', $launcher)) throw new RuntimeException('Launcher contains a hardcoded database password.');
foreach (['uthenga_db', 'uthenga_app'] as $normalDatabase) if (stripos($launcher, $normalDatabase) !== false) throw new RuntimeException('Launcher mentions a normal database.');
echo "PayChangu receipt launcher static tests passed.\n";
