<?php
$migration = file_get_contents(dirname(__DIR__) . '/database/migrations/075_uthenga_fee_rules.sql');
$helper = file_get_contents(dirname(__DIR__) . '/tools/financial_fee_rule_actor_repair.php');
$migrationHelper = file_get_contents(dirname(__DIR__) . '/includes/fee_rule_actor_migration.php');
foreach (['created_by        VARCHAR(255)', 'created_by_user_id BIGINT UNSIGNED', 'idx_fee_rules_created_by_user', 'ON DELETE SET NULL'] as $required) if ($migration === false || !str_contains($migration, $required)) throw new RuntimeException('Fresh fee-rule schema is incomplete: ' . $required);
foreach (['UthengaFinancialTestDatabase::connect', 'UthengaFeeRuleActorMigration::apply'] as $required) if ($helper === false || !str_contains($helper, $required)) throw new RuntimeException('Fee-rule repair wrapper is incomplete: ' . $required);
foreach (['information_schema.columns', 'information_schema.statistics', 'information_schema.referential_constraints', 'Incompatible fee-rule actor foreign key', 'ON DELETE SET NULL'] as $required) if ($migrationHelper === false || !str_contains($migrationHelper, $required)) throw new RuntimeException('Fee-rule migration helper is incomplete: ' . $required);
echo "Fee-rule actor migration static tests passed.\n";
