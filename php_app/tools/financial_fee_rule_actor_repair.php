<?php
/** CLI-only, test-database-only repair for legacy fee-rule actor metadata. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../tests/support/FinancialTestDatabase.php';
require_once __DIR__ . '/../includes/fee_rule_actor_migration.php';
$pdo = UthengaFinancialTestDatabase::connect(getenv());
$stats = UthengaFeeRuleActorMigration::apply($pdo);
echo 'Fee-rule actor repair complete: examined='.$stats['examined'].' mapped='.$stats['mapped'].' unresolved='.$stats['unresolved'].PHP_EOL;
