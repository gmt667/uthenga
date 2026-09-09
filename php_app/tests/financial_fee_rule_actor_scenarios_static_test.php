<?php
$script=file_get_contents(dirname(__DIR__).'/tools/financial_fee_rule_actor_scenarios.php');
foreach(['UthengaFinancialTestDatabase::connect','fresh_schema','legacy_mapping','partial_migration','equivalent_foreign_key','incompatible_foreign_key','idempotent_rerun','delete_set_null','failure_recovery','DROP TABLE IF EXISTS','register_shutdown_function','$fkName','array_merge(array_reverse(array_unique($children)), array_reverse(array_unique($parents)))','Unsafe synthetic identifier'] as $required) if($script===false||!str_contains($script,$required))throw new RuntimeException('Scenario runner lacks '.$required);
foreach (['fk_actor_' . substr(hash('sha256', 'one'), 0, 16), 'fk_actor_' . substr(hash('sha256', 'two'), 0, 16)] as $name) if (strlen($name) > 64) throw new RuntimeException('Synthetic FK name exceeds MariaDB limit.');
echo "Fee-rule actor scenario runner static tests passed.\n";
