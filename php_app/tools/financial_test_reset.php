<?php
/** CLI-only reset for the disposable guarded financial test schema. Never drops a database. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../tests/support/FinancialTestDatabase.php';
require_once __DIR__ . '/../tests/support/FinancialTestActorFixtureRegistry.php';

$config = UthengaFinancialTestDatabase::configuration(getenv());
$pdo = UthengaFinancialTestDatabase::connect(getenv());
foreach (['uthenga_app', 'uthenga_db'] as $normalDatabase) {
    try {
        $pdo->exec('USE `' . $normalDatabase . '`');
        fwrite(STDERR, "Reset refused: test user can access a normal Uthenga database.\n");
        exit(1);
    } catch (PDOException $expected) {
        $pdo = UthengaFinancialTestDatabase::connect(getenv());
    }
}

$allowlist = [
    'uthenga_provider_callback_processing', 'uthenga_provider_callback_commits', 'uthenga_provider_callback_receipts',
    'uthenga_fee_rules', 'uthenga_payment_intents', 'uthenga_customer_ledger', 'uthenga_revenue_ledger',
    'uthenga_vendor_payable_ledger', 'uthenga_payment_webhook_logs', 'uthenga_refund_ledger', 'event_ticket_refunds',
    'uthenga_financial_audit_log', 'uthenga_financial_review_requests', 'tie_transport_payments',
    'tie_accommodation_refund_requests', 'users', 'uthenga_test_migrations',
];
$statement = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name');
$tables = $statement->fetchAll(PDO::FETCH_COLUMN);
$legacy = [];
foreach (array_diff($tables, $allowlist) as $table) {
    $descriptor = UthengaFinancialTestActorFixtureRegistry::descriptor($table);
    if ($descriptor === null) continue;
    $legacy[$table] = $descriptor;
}
$unexpected = array_values(array_diff($tables, $allowlist, array_keys($legacy)));
if ($unexpected !== []) {
    fwrite(STDERR, 'Reset refused: unexpected tables detected: ' . implode(', ', $unexpected) . PHP_EOL);
    exit(1);
}

// A legacy artifact must prove it is one of the old actor fixtures, not merely
// share their prefix. Validate only metadata and structure; never print rows.
$legacyColumns = $pdo->prepare('SELECT column_name, column_type, is_nullable FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? ORDER BY ordinal_position');
$fixtureIndexes = static function (string $table) use ($pdo): array {
    $query = $pdo->prepare('SELECT index_name, non_unique, seq_in_index, column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? ORDER BY index_name, seq_in_index');
    $query->execute([$table]);
    $result = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $result[$row['index_name']]['unique'] = (int)$row['non_unique'] === 0;
        $result[$row['index_name']]['columns'][] = $row['column_name'];
    }
    return $result;
};
$fixtureForeignKeys = static function (string $table) use ($pdo): array {
    $query = $pdo->prepare('SELECT k.constraint_name, k.column_name, k.referenced_table_name, k.referenced_column_name, r.delete_rule FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_schema=k.constraint_schema AND r.constraint_name=k.constraint_name AND r.table_name=k.table_name WHERE k.constraint_schema=DATABASE() AND k.table_name=? AND k.referenced_table_name IS NOT NULL');
    $query->execute([$table]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
};
$exactIndexes = static function (array $actual, array $expected): bool {
    return $actual === $expected;
};
foreach ($legacy as $table => $descriptor) {
    $legacyColumns->execute([$table]);
    $columns = [];
    foreach ($legacyColumns->fetchAll(PDO::FETCH_ASSOC) as $column) $columns[$column['column_name']] = [$column['column_type'], $column['is_nullable']];
    if ($descriptor['kind'] === 'rules' && $descriptor['scenario'] === 'bad') {
        if (array_keys($columns) !== ['id', 'created_by_user_id']
            || $columns['id'][0] !== 'int(11)' || $columns['id'][1] !== 'NO'
            || $columns['created_by_user_id'] !== ['bigint(20) unsigned', 'YES']) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid negative rules_bad fixture shape: ' . $table . PHP_EOL);
            exit(1);
        }
        if (!$exactIndexes($fixtureIndexes($table), ['ix_actor'=>['unique'=>false,'columns'=>['created_by_user_id']], 'PRIMARY'=>['unique'=>true,'columns'=>['id']]])) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid negative rules_bad fixture index contract: ' . $table . PHP_EOL);
            exit(1);
        }
        $foreignKeysForTable = $fixtureForeignKeys($table);
        $expectedParent = 'uthenga_test_actor_' . $descriptor['token'] . '_other_bad';
        if (count($foreignKeysForTable) !== 1
            || $foreignKeysForTable[0]['referenced_table_name'] !== $expectedParent
            || $foreignKeysForTable[0]['referenced_column_name'] !== 'id'
            || $foreignKeysForTable[0]['column_name'] !== 'created_by_user_id' || $foreignKeysForTable[0]['delete_rule'] !== 'SET NULL'
            || !isset($legacy[$expectedParent]) || $legacy[$expectedParent]['token'] !== $descriptor['token'] || $legacy[$expectedParent]['kind'] !== 'other' || $legacy[$expectedParent]['scenario'] !== 'bad') {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid negative rules_bad foreign-key target: ' . $table . PHP_EOL);
            exit(1);
        }
    } elseif ($descriptor['kind'] === 'rules' && $descriptor['scenario'] === 'equiv') {
        $expectedParent = 'uthenga_test_actor_' . $descriptor['token'] . '_users_equiv';
        $foreignKeysForTable = $fixtureForeignKeys($table);
        if (array_keys($columns) !== ['id', 'created_by_user_id'] || $columns['id'] !== ['int(11)', 'NO'] || $columns['created_by_user_id'] !== ['bigint(20) unsigned', 'YES']
            || !$exactIndexes($fixtureIndexes($table), ['ix_actor'=>['unique'=>false,'columns'=>['created_by_user_id']], 'PRIMARY'=>['unique'=>true,'columns'=>['id']]])
            || count($foreignKeysForTable) !== 1 || $foreignKeysForTable[0]['column_name'] !== 'created_by_user_id' || $foreignKeysForTable[0]['referenced_table_name'] !== $expectedParent || $foreignKeysForTable[0]['referenced_column_name'] !== 'id' || $foreignKeysForTable[0]['delete_rule'] !== 'SET NULL'
            || !isset($legacy[$expectedParent]) || $legacy[$expectedParent]['token'] !== $descriptor['token']) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid equivalent rules fixture contract: ' . $table . PHP_EOL);
            exit(1);
        }
    } elseif ($descriptor['kind'] === 'rules') {
        $expectedParent = 'uthenga_test_actor_' . $descriptor['token'] . '_users_' . $descriptor['scenario'];
        $foreignKeysForTable = $fixtureForeignKeys($table);
        $normalIndexes = ['idx_created_by_user'=>['unique'=>false,'columns'=>['created_by_user_id']], 'PRIMARY'=>['unique'=>true,'columns'=>['id']]];
        $migratedIndexes = ['idx_fee_rules_created_by_user'=>['unique'=>false,'columns'=>['created_by_user_id']], 'PRIMARY'=>['unique'=>true,'columns'=>['id']]];
        $isNormal = array_keys($columns) === ['id', 'created_by', 'created_by_user_id']
            && $columns['id'] === ['int(11)', 'NO'] && $columns['created_by'] === ['varchar(255)', 'YES'] && $columns['created_by_user_id'] === ['bigint(20) unsigned', 'YES']
            && $exactIndexes($fixtureIndexes($table), $normalIndexes)
            && count($foreignKeysForTable) === 1 && $foreignKeysForTable[0]['column_name'] === 'created_by_user_id' && $foreignKeysForTable[0]['referenced_table_name'] === $expectedParent && $foreignKeysForTable[0]['referenced_column_name'] === 'id' && $foreignKeysForTable[0]['delete_rule'] === 'SET NULL';
        $is085Migrated = array_keys($columns) === ['id', 'created_by', 'created_by_user_id']
            && $columns['id'] === ['int(11)', 'NO'] && $columns['created_by'] === ['varchar(255)', 'YES'] && $columns['created_by_user_id'] === ['bigint(20) unsigned', 'YES']
            && $exactIndexes($fixtureIndexes($table), $migratedIndexes)
            && count($foreignKeysForTable) === 1 && $foreignKeysForTable[0]['column_name'] === 'created_by_user_id' && $foreignKeysForTable[0]['referenced_table_name'] === $expectedParent && $foreignKeysForTable[0]['referenced_column_name'] === 'id' && $foreignKeysForTable[0]['delete_rule'] === 'SET NULL';
        $is085Equivalent = $descriptor['scenario'] === 'equiv' && array_keys($columns) === ['id', 'created_by', 'created_by_user_id']
            && $columns['id'] === ['int(11)', 'NO'] && $columns['created_by'] === ['varchar(255)', 'YES'] && $columns['created_by_user_id'] === ['bigint(20) unsigned', 'YES']
            && $exactIndexes($fixtureIndexes($table), ['ix_actor'=>['unique'=>false,'columns'=>['created_by_user_id']], 'PRIMARY'=>['unique'=>true,'columns'=>['id']]])
            && count($foreignKeysForTable) === 1 && $foreignKeysForTable[0]['column_name'] === 'created_by_user_id' && $foreignKeysForTable[0]['referenced_table_name'] === $expectedParent && $foreignKeysForTable[0]['referenced_column_name'] === 'id' && $foreignKeysForTable[0]['delete_rule'] === 'SET NULL';
        $is085Failure = $descriptor['scenario'] === 'failure' && array_keys($columns) === ['id', 'created_by'] && $columns['id'] === ['int(11)', 'NO'] && $columns['created_by'] === ['varchar(255)', 'YES'] && $exactIndexes($fixtureIndexes($table), ['PRIMARY'=>['unique'=>true,'columns'=>['id']]]) && $foreignKeysForTable === [];
        $is085BadColumn = $descriptor['scenario'] === 'badcolumn' && array_keys($columns) === ['id', 'created_by', 'created_by_user_id'] && $columns['id'] === ['int(11)', 'NO'] && $columns['created_by'] === ['varchar(255)', 'YES'] && $columns['created_by_user_id'] === ['bigint(20)', 'YES'] && $exactIndexes($fixtureIndexes($table), ['PRIMARY'=>['unique'=>true,'columns'=>['id']]]) && $foreignKeysForTable === [];
        $is085BadForeignKey = $descriptor['scenario'] === 'badfk' && array_keys($columns) === ['id', 'created_by', 'created_by_user_id'] && $columns['id'] === ['int(11)', 'NO'] && $columns['created_by'] === ['varchar(255)', 'YES'] && $columns['created_by_user_id'] === ['bigint(20) unsigned', 'YES'] && $exactIndexes($fixtureIndexes($table), ['ix_actor'=>['unique'=>false,'columns'=>['created_by_user_id']], 'PRIMARY'=>['unique'=>true,'columns'=>['id']]]) && count($foreignKeysForTable) === 1 && $foreignKeysForTable[0]['referenced_table_name'] === $expectedParent && $foreignKeysForTable[0]['referenced_column_name'] === 'id' && $foreignKeysForTable[0]['delete_rule'] === 'RESTRICT';
        if (!($isNormal || $is085Migrated || $is085Equivalent || $is085Failure || $is085BadColumn || $is085BadForeignKey)
            || ((!$is085Failure) && (!isset($legacy[$expectedParent]) || $legacy[$expectedParent]['token'] !== $descriptor['token']))) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid rules fixture shape: ' . $table . PHP_EOL);
            exit(1);
        }
    } elseif ($descriptor['kind'] === 'users' && $descriptor['scenario'] === 'equiv') {
        if (array_keys($columns) !== ['id'] || $columns['id'] !== ['bigint(20) unsigned', 'NO'] || !$exactIndexes($fixtureIndexes($table), ['PRIMARY'=>['unique'=>true,'columns'=>['id']]]) || $fixtureForeignKeys($table) !== []) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid equivalent users fixture shape: ' . $table . PHP_EOL);
            exit(1);
        }
    } elseif ($descriptor['kind'] === 'users') {
        $firstRunnerShape = array_keys($columns) === ['id', 'name'] && $columns['id'] === ['bigint(20) unsigned', 'NO'] && $columns['name'] === ['varchar(80)', 'NO'];
        $entryRunnerShape = array_keys($columns) === ['id'] && $columns['id'] === ['bigint(20) unsigned', 'NO'];
        if ((!$firstRunnerShape && !$entryRunnerShape) || !$exactIndexes($fixtureIndexes($table), ['PRIMARY'=>['unique'=>true,'columns'=>['id']]]) || $fixtureForeignKeys($table) !== []) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid users fixture shape: ' . $table . PHP_EOL);
            exit(1);
        }
    } elseif ($descriptor['kind'] === 'other' && $descriptor['scenario'] === 'bad') {
        if (array_keys($columns) !== ['id'] || $columns['id'] !== ['bigint(20) unsigned', 'NO'] || !$exactIndexes($fixtureIndexes($table), ['PRIMARY'=>['unique'=>true,'columns'=>['id']]]) || $fixtureForeignKeys($table) !== []) {
            fwrite(STDERR, 'Reset refused: legacy artifact has an invalid other_bad fixture shape: ' . $table . PHP_EOL);
            exit(1);
        }
    } else {
        fwrite(STDERR, 'Reset refused: legacy artifact has an invalid users/other fixture shape: ' . $table . PHP_EOL);
        exit(1);
    }
}

$legacyNames = array_keys($legacy);
$foreignKeys = [];
if ($legacyNames !== []) {
    $placeholders = implode(',', array_fill(0, count($legacyNames), '?'));
    $metadata = $pdo->prepare('SELECT table_name, referenced_table_name FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_name IS NOT NULL AND (table_name IN (' . $placeholders . ') OR referenced_table_name IN (' . $placeholders . '))');
    $metadata->execute(array_merge($legacyNames, $legacyNames));
    foreach ($metadata->fetchAll(PDO::FETCH_ASSOC) as $foreignKey) {
        $child = $foreignKey['table_name']; $parent = $foreignKey['referenced_table_name'];
        if (!isset($legacy[$child]) || !isset($legacy[$parent])) {
            fwrite(STDERR, 'Reset refused: legacy artifact has a foreign key outside the validated legacy fixture set.' . PHP_EOL);
            exit(1);
        }
        $foreignKeys[$child][] = $parent;
    }
    $triggerCheck = $pdo->prepare('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND event_object_table IN (' . $placeholders . ')');
    $triggerCheck->execute($legacyNames);
    if ((int)$triggerCheck->fetchColumn() !== 0) {
        fwrite(STDERR, "Reset refused: legacy artifact trigger detected.\n");
        exit(1);
    }
    $routineCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema=DATABASE() AND routine_name LIKE 'uthenga_test_actor_%'");
    if ((int)$routineCheck->fetchColumn() !== 0) {
        fwrite(STDERR, "Reset refused: legacy artifact routine detected.\n");
        exit(1);
    }
}

$countRows = static function (string $table) use ($pdo): int {
    return (int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
};
foreach (array_diff($tables, ['uthenga_fee_rules', 'uthenga_test_migrations']) as $table) {
    if ($countRows($table) !== 0) {
        fwrite(STDERR, 'Reset refused: non-disposable data detected in allowed table ' . $table . PHP_EOL);
        exit(1);
    }
}
if (in_array('uthenga_fee_rules', $tables, true)) {
    $unsafeRules = (int)$pdo->query("SELECT COUNT(*) FROM uthenga_fee_rules WHERE service_category NOT IN ('accommodation','event','tour','transport','shop') OR commission_rate <> 10.000 OR service_fee <> 0.00 OR effective_from <> '2020-01-01 00:00:00' OR created_by IS NOT NULL OR created_by_user_id IS NOT NULL")->fetchColumn();
    if ($unsafeRules !== 0 || $countRows('uthenga_fee_rules') > 5) {
        fwrite(STDERR, "Reset refused: uthenga_fee_rules contains non-bootstrap data.\n");
        exit(1);
    }
}
if (in_array('uthenga_test_migrations', $tables, true)) {
    $knownMigrations = ['073_uthenga_payment_ledgers.sql','075_uthenga_fee_rules.sql','076_uthenga_refund_ledger.sql','081_financial_control_hardening.sql','082_provider_callback_receipts.sql','083_provider_callback_receipt_processing.sql','084_fee_rule_actor_compatibility.sql'];
    $placeholders = implode(',', array_fill(0, count($knownMigrations), '?'));
    $ledger = $pdo->prepare('SELECT COUNT(*) FROM uthenga_test_migrations WHERE filename NOT IN (' . $placeholders . ')');
    $ledger->execute($knownMigrations);
    if ((int)$ledger->fetchColumn() !== 0) {
        fwrite(STDERR, "Reset refused: migration ledger contains non-bootstrap entries.\n");
        exit(1);
    }
}

$planned = array_values(array_intersect($allowlist, $tables));
foreach ($legacyNames as $table) $planned[] = $table;
sort($planned, SORT_STRING);
fwrite(STDOUT, 'Planned disposable test-schema reset: ' . ($planned === [] ? '(no tables)' : implode(', ', $planned)) . PHP_EOL);
if (!in_array('--confirm', $argv, true)) {
    fwrite(STDOUT, "Type RESET to remove only these disposable test tables: ");
    if (trim((string)fgets(STDIN)) !== 'RESET') {
        fwrite(STDERR, "Reset cancelled.\n");
        exit(1);
    }
}

// Child-first order; names are fixed allowlist members, never user input.
$dropOrder = [
    'uthenga_provider_callback_processing', 'uthenga_provider_callback_commits', 'uthenga_provider_callback_receipts',
    'uthenga_fee_rules', 'uthenga_financial_audit_log', 'uthenga_financial_review_requests', 'uthenga_refund_ledger',
    'event_ticket_refunds', 'uthenga_payment_webhook_logs', 'uthenga_vendor_payable_ledger', 'uthenga_revenue_ledger',
    'uthenga_customer_ledger', 'uthenga_payment_intents', 'tie_accommodation_refund_requests',
    'tie_transport_payments', 'uthenga_test_migrations', 'users',
];
$legacyDropOrder = [];
$visitLegacy = static function (string $table) use (&$visitLegacy, &$legacyDropOrder, $foreignKeys): void {
    if (in_array($table, $legacyDropOrder, true)) return;
    // Add the referencing child before its referenced parent.
    $legacyDropOrder[] = $table;
    foreach ($foreignKeys[$table] ?? [] as $parent) $visitLegacy($parent);
};
foreach (array_keys($foreignKeys) as $table) $visitLegacy($table);
foreach (array_keys($legacy) as $table) $visitLegacy($table);
$dropOrder = array_merge($legacyDropOrder, $dropOrder);
$failed = false;
foreach ($dropOrder as $table) {
    if (!in_array($table, $tables, true)) continue;
    try { $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`'); }
    catch (PDOException $error) {
        $failed = true;
        fwrite(STDERR, 'Reset failed for ' . $table . '; SQLSTATE=' . ($error->errorInfo[0] ?? $error->getCode()) . '; driver_code=' . ($error->errorInfo[1] ?? 'n/a') . PHP_EOL);
    }
}
if ($failed) exit(1);
$remaining = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
if ($remaining !== []) {
    fwrite(STDERR, 'Reset incomplete: remaining tables detected: ' . implode(', ', $remaining) . PHP_EOL);
    exit(1);
}
echo "Guarded disposable test-schema reset completed.\n";
