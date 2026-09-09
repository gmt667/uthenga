<?php
/** CLI-only receipt-ingestion fixture suite. It never verifies with PayChangu or fulfils a payment. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../tests/support/FinancialTestDatabase.php';
$diagnostic = UthengaFinancialTestDatabase::environmentDiagnostic();
fwrite(STDERR, 'Environment diagnostic: ' . json_encode($diagnostic, JSON_UNESCAPED_SLASHES) . PHP_EOL);

// Establish the explicit, guarded test connection before application bootstrap.
$pdo = UthengaFinancialTestDatabase::connect(getenv());

$tableExists = static function (string $table) use ($pdo): bool {
    $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $statement->execute([$table]);
    return (int) $statement->fetchColumn() > 0;
};
$columns = static function (string $table) use ($pdo): array {
    $statement = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
    $statement->execute([$table]);
    return array_fill_keys($statement->fetchAll(PDO::FETCH_COLUMN), true);
};
$hasIndex = static function (string $table, array $expected, bool $unique) use ($pdo): bool {
    $statement = $pdo->prepare('SELECT index_name, non_unique, seq_in_index, column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? ORDER BY index_name, seq_in_index');
    $statement->execute([$table]);
    $indexes = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $indexes[$row['index_name']]['unique'] = (int) $row['non_unique'] === 0;
        $indexes[$row['index_name']]['columns'][] = $row['column_name'];
    }
    foreach ($indexes as $index) if ($index['unique'] === $unique && $index['columns'] === $expected) return true;
    return false;
};
$missing = [];
if (!$tableExists('uthenga_test_migrations')) {
    $missing[] = 'migration ledger uthenga_test_migrations (run financial_test_bootstrap.php)';
} else {
    foreach (['082_provider_callback_receipts.sql', '083_provider_callback_receipt_processing.sql'] as $migration) {
        $statement = $pdo->prepare('SELECT 1 FROM uthenga_test_migrations WHERE filename = ?');
        $statement->execute([$migration]);
        if (!$statement->fetchColumn()) $missing[] = 'migration record ' . $migration;
    }
}
$requiredColumns = [
    'uthenga_provider_callback_receipts' => ['id','provider','event_identity','event_type','payment_reference','payload_digest','processing_status','failure_code','received_at','processed_at'],
    'uthenga_provider_callback_processing' => ['receipt_id','payment_intent_id','attempt_count','last_attempt_at','safe_metadata_json'],
    'uthenga_provider_callback_commits' => ['payment_intent_id','receipt_id','committed_at'],
];
foreach ($requiredColumns as $table => $required) {
    if (!$tableExists($table)) { $missing[] = 'table ' . $table; continue; }
    $actual = $columns($table);
    foreach ($required as $column) if (!isset($actual[$column])) $missing[] = 'column ' . $table . '.' . $column;
}
foreach ([
    ['uthenga_provider_callback_receipts', ['id'], true, 'primary index uthenga_provider_callback_receipts(id)'],
    ['uthenga_provider_callback_receipts', ['provider','event_identity'], true, 'unique receipt replay key (provider,event_identity)'],
    ['uthenga_provider_callback_receipts', ['provider','payment_reference'], false, 'index uthenga_provider_callback_receipts(provider,payment_reference)'],
    ['uthenga_provider_callback_receipts', ['processing_status','received_at'], false, 'index uthenga_provider_callback_receipts(processing_status,received_at)'],
    ['uthenga_provider_callback_processing', ['receipt_id'], true, 'primary index uthenga_provider_callback_processing(receipt_id)'],
    ['uthenga_provider_callback_processing', ['payment_intent_id'], false, 'index uthenga_provider_callback_processing(payment_intent_id)'],
    ['uthenga_provider_callback_commits', ['payment_intent_id'], true, 'primary index uthenga_provider_callback_commits(payment_intent_id)'],
    ['uthenga_provider_callback_commits', ['receipt_id'], true, 'unique commit receipt key (receipt_id)'],
] as [$table, $index, $unique, $label]) {
    if ($tableExists($table) && !$hasIndex($table, $index, $unique)) $missing[] = $label;
}
if ($missing !== []) {
    foreach ($missing as $component) fwrite(STDERR, 'PREREQUISITE_MISSING ' . $component . PHP_EOL);
    exit(1);
}

require_once __DIR__ . '/../includes/financial_callbacks.php';
$secret = 'fixture-only-paychangu-webhook-secret';
$prefix = 'TEST-RECEIPT-' . bin2hex(random_bytes(4));
$results = [];
$case = static function (string $name, callable $test) use (&$results): void {
    try { $test(); $results[$name] = 'PASS'; }
    catch (Throwable $error) { $results[$name] = 'FAIL'; fwrite(STDERR, "FAIL {$name}: " . $error->getMessage() . PHP_EOL); }
};
$payload = static function (string $event, string $status = 'success') use ($prefix): string {
    return json_encode(['event_type'=>'checkout.payment','tx_ref'=>$prefix,'charge_id'=>$event,'currency'=>'MWK','amount'=>'10.00','status'=>$status], JSON_UNESCAPED_SLASHES);
};
$signed = static fn (string $body): string => hash_hmac('sha256', $body, $secret);

try {
    $case('valid_receipt', static function () use ($payload, $signed, $secret, $pdo): void {
        $raw = $payload('event-valid'); $result = UthengaPaychanguReceiptIngestion::ingest($raw, $signed($raw), $secret, $pdo);
        if ($result['status'] !== 'RECEIVED') throw new RuntimeException('receipt not received');
    });
    $case('same_event_replay', static function () use ($payload, $signed, $secret, $pdo): void {
        $raw = $payload('event-replay'); UthengaPaychanguReceiptIngestion::ingest($raw, $signed($raw), $secret, $pdo);
        $result = UthengaPaychanguReceiptIngestion::ingest($raw, $signed($raw), $secret, $pdo);
        if (!in_array($result['status'], ['DUPLICATE_RECEIVED','IDEMPOTENT_REPLAY'], true)) throw new RuntimeException('replay not recognized');
    });
    $case('conflicting_replay', static function () use ($payload, $signed, $secret, $pdo): void {
        $raw = $payload('event-conflict'); UthengaPaychanguReceiptIngestion::ingest($raw, $signed($raw), $secret, $pdo);
        $conflict = str_replace('10.00', '11.00', $raw);
        try { UthengaPaychanguReceiptIngestion::ingest($conflict, $signed($conflict), $secret, $pdo); throw new RuntimeException('conflict accepted'); }
        catch (RuntimeException $expected) { if ($expected->getMessage() !== 'conflicting_replay') throw $expected; }
    });
    $case('signature_rejection', static function () use ($payload, $secret, $pdo): void {
        $raw = $payload('event-badsig'); try { UthengaPaychanguReceiptIngestion::ingest($raw, str_repeat('0', 64), $secret, $pdo); throw new RuntimeException('invalid signature accepted'); }
        catch (InvalidArgumentException $expected) {}
    });
    $case('unknown_state', static function () use ($payload, $signed, $secret, $pdo): void {
        $raw = $payload('event-unknown', 'invented'); try { UthengaPaychanguReceiptIngestion::ingest($raw, $signed($raw), $secret, $pdo); throw new RuntimeException('unknown state accepted'); }
        catch (InvalidArgumentException $expected) {}
    });
} finally {
    // Child rows first. Each query is guarded so missing prerequisites do not hide the root failure.
    try {
        $like = $prefix . '%';
        if ($tableExists('uthenga_provider_callback_processing') && $tableExists('uthenga_provider_callback_receipts')) {
            $pdo->prepare("DELETE p FROM uthenga_provider_callback_processing p INNER JOIN uthenga_provider_callback_receipts r ON r.id=p.receipt_id WHERE r.provider='paychangu' AND r.payment_reference LIKE ?")->execute([$like]);
        }
        if ($tableExists('uthenga_provider_callback_commits') && $tableExists('uthenga_provider_callback_receipts')) {
            $pdo->prepare("DELETE c FROM uthenga_provider_callback_commits c INNER JOIN uthenga_provider_callback_receipts r ON r.id=c.receipt_id WHERE r.provider='paychangu' AND r.payment_reference LIKE ?")->execute([$like]);
        }
        if ($tableExists('uthenga_provider_callback_receipts')) {
            $pdo->prepare("DELETE FROM uthenga_provider_callback_receipts WHERE provider='paychangu' AND payment_reference LIKE ?")->execute([$like]);
        }
    } catch (Throwable $cleanupError) {
        $results['cleanup'] = 'FAIL';
        fwrite(STDERR, 'FAIL cleanup: ' . $cleanupError->getMessage() . PHP_EOL);
    }
}
foreach ($results as $name => $status) echo "{$status} {$name}" . PHP_EOL;
exit(in_array('FAIL', $results, true) ? 1 : 0);
