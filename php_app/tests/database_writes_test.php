<?php
/** Every INSERT in the site must name real columns that may be written. A generated column makes the whole write fail in strict mode. */
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/tie/bootstrap.php';
$columns = $generated = [];
foreach (dbQuery('SELECT table_name AS t, column_name AS c, extra AS x FROM information_schema.columns WHERE table_schema = DATABASE()') as $row) {
    $columns[strtolower($row['t'])][strtolower($row['c'])] = true;
    if (stripos((string) $row['x'], 'GENERATED') !== false && stripos((string) $row['x'], 'DEFAULT_GENERATED') === false) $generated[strtolower($row['t'])][strtolower($row['c'])] = true;
}
// These run only on an older database layout; the code checks for it first.
$older = ['car-rental.php:bookings', 'airport-transfer.php:bookings', 'request_api.php:bookings', 'request_api.php:transactions'];
$root = realpath(__DIR__ . '/..');
$bad = [];
$seen = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    $name = substr((string) $file, strlen($root) + 1);
    if (!str_ends_with($name, '.php') || preg_match('#^(tests|database|tools|install|cache)/|^(init_db|run_migrations)\.php#', $name)) continue;
    preg_match_all('/INSERT\s+(?:IGNORE\s+)?INTO\s+`?(\w+)`?\s*\(([^()$]*)\)/i', (string) file_get_contents((string) $file), $found, PREG_SET_ORDER);
    foreach ($found as [, $table, $list]) {
        $table = strtolower($table);
        if (!isset($columns[$table]) || in_array("{$name}:{$table}", $older, true)) continue;
        $seen++;
        foreach (array_map(static fn(string $c): string => strtolower(trim($c, " `\n\r\t")), explode(',', $list)) as $c) {
            if (isset($generated[$table][$c])) $bad[] = "{$name}: {$table}.{$c} is worked out by the database";
            elseif (!isset($columns[$table][$c])) $bad[] = "{$name}: {$table}.{$c} does not exist";
        }
    }
}
if ($bad) { fwrite(STDERR, implode("\n", $bad) . "\n"); exit(1); }
if ($seen < 100) { fwrite(STDERR, "Only {$seen} writes were found, so this test is not looking in the right place.\n"); exit(1); }

// The write that follows a verified payment, tried for real and then undone.
$pdo = getDB();
$booking = dbQueryOne('SELECT b.id, b.customer_id, l.vendor_id FROM bookings b INNER JOIN listings l ON l.id = b.listing_id LIMIT 1');
if ($booking) {
    $pdo->beginTransaction();
    $commit = (new ReflectionClass('UthengaTieMariaDbBookingCommitProvider'))->newInstanceWithoutConstructor();
    (new ReflectionProperty($commit, 'db'))->setValue($commit, $pdo);
    (new ReflectionMethod($commit, 'insertTransaction'))->invoke($commit, 'REF-TEST', $booking['id'], ['id' => $booking['customer_id'], 'name' => 'Test'], ['vendor_id' => $booking['vendor_id']], ['total' => 1000, 'service_id' => 's'], ['id' => 'i', 'provider_tx_ref' => 'PC-TEST-1', 'quote_hash' => 'h']);
    $row = dbQueryOne("SELECT status, user_id, gateway_name FROM transactions WHERE gateway_ref = 'PC-TEST-1'");
    $pdo->rollBack();
    if (!$row || $row['status'] !== 'success' || $row['user_id'] !== $booking['customer_id'] || $row['gateway_name'] !== 'PayChangu') { fwrite(STDERR, "A verified payment was not written down.\n"); exit(1); }
}
echo "Database write tests passed ({$seen} writes).\n";
