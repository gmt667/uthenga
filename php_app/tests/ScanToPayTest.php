<?php
/** Scan to pay: needs a migrated database. Run: php tests/ScanToPayTest.php */
$_SERVER += ['HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'];
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/restoration_helpers.php';
require_once __DIR__ . '/../includes/financial_controls.php';
require_once __DIR__ . '/../includes/payment_engine.php';

$failed = 0;
$check = static function (string $what, bool $ok) use (&$failed): void { echo ($ok ? 'PASS ' : 'FAIL ') . $what . PHP_EOL; $failed += $ok ? 0 : 1; };
$refused = static function (callable $run): string { try { $run(); return ''; } catch (UthengaPaymentRejected $e) { return $e->getMessage(); } };

$ids = ['v' => 'tst-stp-v', 'v2' => 'tst-stp-v2', 'a' => 'tst-stp-a', 'b' => 'tst-stp-b'];
$clean = static function () use ($ids): void {
    $in = "'" . implode("','", $ids) . "'";
    dbExecute("DELETE FROM uthenga_payment_intents WHERE customer_id IN ($in)");
    dbExecute("DELETE FROM payment_requests WHERE vendor_id IN ($in)");
    dbExecute("DELETE FROM vendor_counter_codes WHERE vendor_id IN ($in)");
    dbExecute("DELETE FROM notifications WHERE user_id IN ($in)");
    dbExecute("DELETE FROM users WHERE id IN ($in)");
};
$clean();
foreach ($ids as $key => $id) {
    dbExecute('INSERT INTO users (id, name, email, password_hash, role, is_approved) VALUES (?, ?, ?, ?, ?, ?)', [$id, "Test $key", "$id@example.test", 'x', $key[0] === 'v' ? ROLE_TOUR_OP : ROLE_CUSTOMER, $key === 'v2' ? 0 : 1]);
}
try {
    $token = UthengaScanToPay::create($ids['v'], 25000, 'Boat trip');
    $check('an unapproved business cannot ask for money', $refused(fn() => UthengaScanToPay::create($ids['v2'], 5000, 'x')) !== '');
    $check('zero, negative and huge amounts are refused', $refused(fn() => UthengaScanToPay::create($ids['v'], 0, 'x')) !== '' && $refused(fn() => UthengaScanToPay::create($ids['v'], -50, 'x')) !== '' && $refused(fn() => UthengaScanToPay::create($ids['v'], 9e9, 'x')) !== '');

    $intent = UthengaPaymentEngine::createIntent(['customer_id' => $ids['a'], 'service_type' => 'request', 'booking_id' => $token, 'amount' => 1])['intent'];
    $check('the amount comes from the request, not the browser', (float) $intent['gross_amount'] === 25000.0);
    $check('the money is for the business that asked', $intent['service_id'] === $ids['v']);
    $again = UthengaPaymentEngine::createIntent(['customer_id' => $ids['a'], 'service_type' => 'request', 'booking_id' => $token])['intent'];
    $check('opening it on a second screen reuses the same payment', $again['id'] === $intent['id']);
    $check('a second person cannot pay at the same time', str_contains($refused(fn() => UthengaPaymentEngine::createIntent(['customer_id' => $ids['b'], 'service_type' => 'request', 'booking_id' => $token])), 'Someone else'));
    $check('another business cannot cancel it', !UthengaScanToPay::cancel($token, $ids['v2']));
    $check('a business cannot pay itself', $refused(fn() => UthengaPaymentEngine::createIntent(['customer_id' => $ids['v'], 'service_type' => 'request', 'booking_id' => $token])) !== '');

    UthengaPaymentEngine::cancelIntent($intent['intent_ref']);
    $check('walking away lets the next person pay', $refused(fn() => UthengaScanToPay::claim($token, $ids['b'])) === '');

    // The provider step cannot run here, so confirm exactly as the engine does after verification.
    $confirm = new ReflectionMethod(UthengaPaymentEngine::class, 'confirmUnderlyingBooking');
    $confirm->invoke(null, ['service_type' => 'request', 'booking_id' => $token, 'intent_ref' => 'x', 'customer_id' => $ids['b'], 'service_id' => $ids['v']], 'RCP-1');
    $paid = UthengaScanToPay::find($token);
    $check('a verified payment marks it paid once, with the receipt', $paid['status'] === 'paid' && $paid['paid_by'] === $ids['b'] && $paid['receipt_number'] === 'RCP-1');
    $check('both sides are told', dbCount('SELECT COUNT(*) FROM notifications WHERE user_id IN (?, ?)', [$ids['b'], $ids['v']]) === 2);
    $check('a paid request cannot be paid again or cancelled', $refused(fn() => UthengaScanToPay::claim($token, $ids['a'])) !== '' && !UthengaScanToPay::cancel($token, $ids['v']));

    $code = UthengaScanToPay::counterCode($ids['v']);
    $check('the counter code leads to its business', UthengaScanToPay::vendorByCounterCode($code)['id'] === $ids['v']);
    UthengaScanToPay::replaceCounterCode($ids['v']);
    $check('a replaced counter code stops working', UthengaScanToPay::vendorByCounterCode($code) === null);

    $old = UthengaScanToPay::create($ids['v'], 500, 'Late');
    dbExecute('UPDATE payment_requests SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE token = ?', [$old]);
    $check('an expired code cannot be paid', str_contains($refused(fn() => UthengaScanToPay::claim($old, $ids['a'])), 'expired'));
} finally { $clean(); }
echo $failed === 0 ? "Scan to pay: all checks passed.\n" : "Scan to pay: $failed failed.\n";
exit($failed === 0 ? 0 : 1);
