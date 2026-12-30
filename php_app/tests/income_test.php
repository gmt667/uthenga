<?php
/** Every kind of income is counted once, tax is never income, and all the totals agree. Everything it writes is undone. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../db.php';
require __DIR__ . '/../includes/income.php';
require __DIR__ . '/../includes/poster_orders.php';
$fails = 0;
$ok = static function (string $what, bool $good) use (&$fails): void { echo ($good ? 'PASS ' : 'FAIL ') . $what . "\n"; $fails += $good ? 0 : 1; };
$l = dbQueryOne("SELECT * FROM listings WHERE listing_type = 'event' AND is_active = 1 AND vendor_id NOT LIKE 'smp-%' LIMIT 1");
$c = dbQueryOne("SELECT id FROM users WHERE role = 'Customer' LIMIT 1");
if (!$l || !$c || !uthenga_table_exists('uthenga_poster_orders')) { echo "SKIP no listing to try with\n"; exit(0); }
$pdo = getDB(); $pdo->beginTransaction();
$agree = static function (array $i): bool {
    $s = 0.0; foreach ($i['streams'] as $x) $s += $x['earned']; $m = 0.0; foreach ($i['months'] as $x) $m += $x['fee'] + $x['own'];
    return abs($s - $i['groups']['fee']['earned'] - $i['groups']['own']['earned']) < .01 && abs($s - $m) < .01 && abs($s - array_sum(array_column(uthenga_income_lines(), 'earned'))) < .01;
};
try {
    $was = uthenga_income(); $ok('streams, months and lines agree', $agree($was));
    $book = static function (string $id, float $price) use ($l, $c): void { dbExecute("INSERT INTO bookings (id, listing_id, quantity, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, booking_date, booked_at, details, currency, total_price, payment_status, booking_status) VALUES (?, ?, 2, 'Try', '', 'event', ?, 'Try', 'try@uthenga-qa.mw', CURDATE(), NOW(), '{}', 'MWK', ?, 'Paid', 'confirmed')", [$id, $l['id'], $c['id'], $price]); };
    $rule = uthenga_finance_active_fee_rule('event');
    $book('T-INCOME-1', 100000); $now = uthenga_income();
    $fee = 100000 * (float) $rule['commission_rate'] / 100; $tax = 100000 * (float) $rule['tax_rate'] / 100;
    $ok('a ticket sale adds the fee', abs($now['streams']['event']['earned'] - $was['streams']['event']['earned'] - $fee) < .01);
    $ok('and its tax is held apart', abs($now['tax'] - $was['tax'] - $tax) < .01 && $agree($now));
    // The same sale paid online is also in the book of online money. It must not count again.
    dbExecute("INSERT INTO uthenga_revenue_ledger (payment_intent_id, intent_ref, service_category, gross_amount, commission_rate, platform_fee, provider_fee, net_revenue) VALUES ('T-INCOME', 'T-INCOME', 'event', 100000, 3, 3000, 0, 3000)");
    $ok('a sale in two books counts once', uthenga_income()['streams'] == $now['streams']);
    dbExecute("UPDATE bookings SET payment_status = 'Refunded' WHERE id = 'T-INCOME-1'");
    $ok('a refunded sale earns nothing', uthenga_income()['streams'] == $was['streams']);
    dbExecute("INSERT INTO uthenga_poster_orders (vendor_id, listing_id, work_key, title, amount, covers_until) VALUES (?, ?, 'l:try', 'Try', 7000, DATE_ADD(NOW(), INTERVAL 30 DAY))", [$l['vendor_id'], $l['id']]);
    $made = uthenga_income(); $ok('a poster made here is its own stream', abs($made['streams']['poster']['earned'] - $was['streams']['poster']['earned'] - 7000) < .01 && $made['streams']['boost'] == $was['streams']['boost'] && $agree($made));
    $ok('and is under the business', abs(($made['vendors'][$l['vendor_id']]['services'] ?? 0) - ($was['vendors'][$l['vendor_id']]['services'] ?? 0) - 7000) < .01);
    $ok('days outside are left out', uthenga_income('2001-01-01', '2001-01-31')['groups']['fee']['n'] === 0);
    $ok('one name is one poster, however it is typed', uthenga_poster_key('', '  Big   NIGHT ') === uthenga_poster_key('', 'big night') && uthenga_poster_key('x', 'a') === 'l:x');
} finally { $pdo->rollBack(); }
echo "FAILED $fails\n";
exit($fails ? 1 : 0);
