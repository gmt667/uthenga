<?php
$bootstrap = file_get_contents(dirname(__DIR__) . '/tools/financial_test_bootstrap.php');
if ($bootstrap === false) throw new RuntimeException('Bootstrap is missing.');
foreach (['SqlMigrationParser.php','UthengaSqlMigrationParser::split','CREATE TABLE IF NOT EXISTS users','BIGINT UNSIGNED','075_uthenga_fee_rules.sql','081_financial_control_hardening.sql','082_provider_callback_receipts.sql','083_provider_callback_receipt_processing.sql','084_fee_rule_actor_compatibility.sql','VALIDATE_075_SCHEMA','Bootstrap failed: migration=','statement=','operation=','lines=','sha256=','SQLSTATE=','driver_code=','summary=','$validate075'] as $required) {
    if (!str_contains($bootstrap, $required)) throw new RuntimeException('Missing bootstrap prerequisite or diagnostic: ' . $required);
}
if (!str_contains($bootstrap, 'UthengaFinancialTestDatabase::connect(getenv())')) throw new RuntimeException('Bootstrap does not use the canonical process environment guard.');
if (strpos($bootstrap, "INSERT INTO uthenga_test_migrations") < strpos($bootstrap, 'UthengaSqlMigrationParser::split')) throw new RuntimeException('Bootstrap can mark a migration applied before its statements succeed.');
echo "Financial bootstrap order tests passed.\n";
