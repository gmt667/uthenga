<?php
/**
 * Paying businesses. What is owed is always the same sum: the unpaid lines of the payable ledger, which every
 * verified payment, refund and poster boost writes to. Nothing here moves money. Someone sends it at the bank or
 * from a phone, then writes it down once, and the lines it covered are closed with it.
 */
require_once __DIR__ . '/functions.php';

function payout_owed(string $vendorId): float
{
    if (!uthenga_table_exists('uthenga_vendor_payable_ledger')) return 0.0;
    return max(0.0, round((float) dbQueryOne("SELECT COALESCE(SUM(net_payable), 0) AS v FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? AND payout_status = 'PENDING'", [$vendorId])['v'], 2));
}

function payout_sent(string $vendorId): float
{
    return round((float) dbQueryOne("SELECT COALESCE(SUM(amount), 0) AS v FROM vendor_payouts WHERE vendor_id = ? AND status = 'processed'", [$vendorId])['v'], 2);
}

/** When a business asked for its money and is still waiting, or '' */
function payout_asked(string $vendorId): string
{
    return (string) (dbQueryOne("SELECT MIN(requested_at) AS t FROM tie_event_withdrawals WHERE vendor_id = ? AND status IN ('REQUESTED', 'PROCESSING')", [$vendorId])['t'] ?? '');
}

/** Every business with open lines: what it is owed (or owes), where to send it, and whether it has asked. @return list<array> */
function payout_list(): array
{
    if (!uthenga_table_exists('uthenga_vendor_payable_ledger')) return [];
    return dbQuery(
        "SELECT x.*, COALESCE(NULLIF(vp.business_name, ''), u.name, x.vendor_id) AS business, u.email, u.phone, p.settlement_method, p.bank_name, p.bank_account_name, p.bank_account_number, p.bank_branch,
                p.mobile_money_provider, p.mobile_money_number, p.verification_status,
                (SELECT MIN(w.requested_at) FROM tie_event_withdrawals w WHERE w.vendor_id = x.vendor_id AND w.status IN ('REQUESTED', 'PROCESSING')) AS asked_at
         FROM (SELECT vendor_id, ROUND(SUM(net_payable), 2) AS owed, MAX(id) AS last_line, SUM(gross_amount > 0) AS sales, MIN(created_at) AS since
               FROM uthenga_vendor_payable_ledger WHERE payout_status = 'PENDING' GROUP BY vendor_id HAVING owed <> 0) x
         LEFT JOIN users u ON u.id = x.vendor_id LEFT JOIN vendor_profiles vp ON vp.vendor_id = x.vendor_id LEFT JOIN uthenga_vendor_payment_profiles p ON p.vendor_id = x.vendor_id
         ORDER BY asked_at IS NULL, asked_at, owed DESC"
    );
}

/** Where a business wants its money, in one line. Empty when it has not said. */
function payout_where(array $p): string
{
    if (empty($p['settlement_method'])) return '';
    if ($p['settlement_method'] === 'bank') return trim(implode(', ', array_filter([$p['bank_name'], $p['bank_branch'], $p['bank_account_name'], $p['bank_account_number']])));
    return trim((['airtel' => 'Airtel Money', 'tnm' => 'TNM Mpamba', 'mpamba' => 'TNM Mpamba'][strtolower((string) $p['mobile_money_provider'])] ?? ucfirst((string) $p['mobile_money_provider'])) . ', ' . $p['mobile_money_number'] . (!empty($p['bank_account_name']) ? ', ' . $p['bank_account_name'] : ''), ', ');
}

/**
 * Writes down money that has been sent. $lastLine and $amount are what the person saw, so a sale or refund that
 * came in meanwhile is never closed by a payment that did not include it.
 */
function payout_record(string $vendorId, int $lastLine, float $amount, string $reference, string $staffId, bool $bySend = false): int
{
    $reference = mb_substr(trim($reference), 0, 150);
    if (mb_strlen($reference) < 3) throw new RuntimeException('Enter the number the bank or mobile money gave you for this payment.');
    $pdo = getDB();
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction(); // a service send closes its sales inside its own step
    try {
        if (!$bySend && uthenga_table_exists('uthenga_payout_sends') && dbCount("SELECT COUNT(*) FROM uthenga_payout_sends WHERE vendor_id = ? AND is_test = 0 AND state IN ('SENDING', 'PENDING', 'UNKNOWN')", [$vendorId])) throw new RuntimeException('A payment service is already sending this money. Wait for its answer, so nobody is paid twice.');
        $lines = dbQuery("SELECT id, net_payable FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? AND payout_status = 'PENDING' AND id <= ? FOR UPDATE", [$vendorId, $lastLine]);
        $sum = round(array_sum(array_map(static fn(array $l): float => (float) $l['net_payable'], $lines)), 2);
        if (!$lines || $sum <= 0 || abs($sum - $amount) > 0.004) throw new RuntimeException('What we owe this business has changed since you opened the page. Check the amount and try again.');
        $where = dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) ?: [];
        if (($where['verification_status'] ?? '') !== 'VERIFIED') throw new RuntimeException('Check this business’s withdrawal account first, under Businesses.');
        if (dbQueryOne("SELECT id FROM vendor_payouts WHERE transaction_reference = ? AND status = 'processed'", [$reference])) throw new RuntimeException('That payment number is already written down. Check it, so nobody is paid twice.');
        $now = gmdate('Y-m-d H:i:s');
        dbExecute("INSERT INTO vendor_payouts (vendor_id, amount, currency, status, payout_method, transaction_reference, processed_at) VALUES (?, ?, 'MWK', 'processed', ?, ?, ?)", [$vendorId, $sum, mb_substr(payout_where($where), 0, 100), $reference, $now]);
        $id = (int) $pdo->lastInsertId();
        dbExecute("UPDATE uthenga_vendor_payable_ledger SET payout_status = 'PROCESSED', settled_at = ? WHERE vendor_id = ? AND payout_status = 'PENDING' AND id <= ?", [$now, $vendorId, $lastLine]);
        dbExecute("UPDATE tie_event_withdrawals SET status = 'PAID', reference = ?, processed_at = ?, processed_by = ? WHERE vendor_id = ? AND status IN ('REQUESTED', 'PROCESSING')", [mb_substr($reference, 0, 64), $now, $staffId, $vendorId]);
        logAction('Business paid', 'Payout ' . $id . ': ' . formatMWK($sum) . ' to ' . $vendorId . ', number ' . $reference);
        if ($own) $pdo->commit();
        return $id;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** A payment written down by mistake: the lines it closed are owed again. */
function payout_undo(int $id, string $why): string
{
    if (trim($why) === '') throw new RuntimeException('Write why it is being taken back.');
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $p = dbQueryOne("SELECT * FROM vendor_payouts WHERE id = ? AND status = 'processed' FOR UPDATE", [$id]);
        if (!$p) throw new RuntimeException('That payment was not found, or it is already taken back.');
        $sum = round((float) dbQueryOne("SELECT COALESCE(SUM(net_payable), 0) AS v FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? AND payout_status = 'PROCESSED' AND settled_at = ?", [$p['vendor_id'], $p['processed_at']])['v'], 2);
        if (abs($sum - (float) $p['amount']) > 0.004) throw new RuntimeException('The sales in this payment do not add up to it, so it cannot be taken back from here.');
        dbExecute("UPDATE uthenga_vendor_payable_ledger SET payout_status = 'PENDING', settled_at = NULL WHERE vendor_id = ? AND payout_status = 'PROCESSED' AND settled_at = ?", [$p['vendor_id'], $p['processed_at']]);
        dbExecute("UPDATE vendor_payouts SET status = 'cancelled' WHERE id = ?", [$id]);
        logAction('Business payment taken back', 'Payout ' . $id . ', ' . formatMWK((float) $p['amount']) . '. ' . mb_substr($why, 0, 300));
        $pdo->commit();
        return (string) $p['vendor_id'];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/**
 * Money given back for a booking that was paid online: take it out of every book, so the business is not
 * paid for it and Uthenga does not count its share. Records only. Call inside a transaction.
 * With an amount, only that much goes back and every book shrinks by the same share.
 */
function payout_refund(string $bookingId, string $staffId, ?float $amount = null): void
{
    if (!uthenga_table_exists('uthenga_payment_intents')) return;
    foreach (dbQuery("SELECT * FROM uthenga_payment_intents WHERE booking_id = ? AND status IN ('SETTLED', 'PARTIALLY_REFUNDED') FOR UPDATE", [$bookingId]) as $i) {
        $ref = (string) $i['intent_ref'];
        $back = round((float) $i['gross_amount'] - (float) dbQueryOne('SELECT COALESCE(SUM(amount), 0) AS v FROM uthenga_refund_ledger WHERE intent_ref = ?', [$ref])['v'], 2);
        $part = $amount !== null && $amount < $back && $back > 0 ? $amount / $back : 1.0; if ($part < 1) $back = round($amount, 2);
        $cut = static fn($v): float => -round((float) $v * $part, 2);
        if ($back > 0) {
            $receipt = 'UTH-RFD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            dbExecute("INSERT INTO uthenga_refund_ledger (id, intent_ref, amount, reason, actor_id, source_type, source_request_id, receipt_number) VALUES (?, ?, ?, ?, ?, 'office', ?, ?)", ['rfd_' . bin2hex(random_bytes(16)), $ref, $back, 'Booking given back', $staffId, $bookingId, $receipt]);
            dbExecute("INSERT INTO uthenga_customer_ledger (payment_intent_id, intent_ref, customer_id, amount, currency, payment_method, status, receipt_number) VALUES (?, ?, ?, ?, ?, ?, 'REFUNDED', ?)", [$i['id'], $ref, $i['customer_id'], -$back, $i['currency'], $i['payment_method'] ?: 'refund', $receipt]);
        }
        // Whatever each book still holds for this payment goes back to nothing, whichever charges applied then.
        foreach (dbQuery('SELECT service_category, MAX(commission_rate) AS rate, SUM(gross_amount) AS gross, SUM(platform_fee) AS fee, SUM(provider_fee) AS pfee, SUM(net_revenue) AS net FROM uthenga_revenue_ledger WHERE intent_ref = ? GROUP BY service_category', [$ref]) as $r) if (abs((float) $r['gross']) > 0.004 || abs((float) $r['net']) > 0.004)
            dbExecute('INSERT INTO uthenga_revenue_ledger (payment_intent_id, intent_ref, service_category, gross_amount, commission_rate, platform_fee, provider_fee, net_revenue) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$i['id'], $ref, $r['service_category'], $cut($r['gross']), $r['rate'], $cut($r['fee']), $cut($r['pfee']), $cut($r['net'])]);
        foreach (dbQuery('SELECT vendor_id, service_category, SUM(gross_amount) AS gross, SUM(commission_fee) AS fee, SUM(net_payable) AS net FROM uthenga_vendor_payable_ledger WHERE intent_ref = ? GROUP BY vendor_id, service_category', [$ref]) as $v) if (abs((float) $v['net']) > 0.004)
            dbExecute("INSERT INTO uthenga_vendor_payable_ledger (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status) VALUES (?, ?, ?, ?, ?, ?, ?, 'PENDING')", [$v['vendor_id'], $i['id'], $ref, $v['service_category'], $cut($v['gross']), $cut($v['fee']), $cut($v['net'])]);
        dbExecute("UPDATE uthenga_payment_intents SET status = ? WHERE id = ?", [$to = $part < 1 ? 'PARTIALLY_REFUNDED' : 'REFUNDED', $i['id']]);
        dbExecute("INSERT INTO uthenga_payment_audit_log (intent_ref, actor_id, action, source, from_status, to_status, note) VALUES (?, ?, 'refund', 'office', ?, ?, ?)", [$ref, $staffId, $i['status'], $to, formatMWK($back) . ' given back']);
    }
}
