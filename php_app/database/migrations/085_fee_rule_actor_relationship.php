<?php
/** Forward-only migration entry point for legacy fee-rule actor schemas. */
require_once __DIR__ . '/../../includes/fee_rule_actor_migration.php';
return static function (PDO $pdo): void { UthengaFeeRuleActorMigration::apply($pdo); };
