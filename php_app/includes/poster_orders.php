<?php
/**
 * Paying for a poster made on Uthenga. Designing one is free. Taking it away costs one price for each event,
 * room or trip, which covers every shape and every change for 30 days. It comes off what the business is owed,
 * in the same book as boosts. With no price set, posters are free.
 */
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/payouts.php';

const POSTER_DAYS = 30;
/** Posters a business may take before it has the money for them. */
const POSTER_CREDIT = 3;

function uthenga_poster_price(): float
{
    return max(0.0, round((float) getSetting('poster_price_mwk', 0), 2));
}

/** What a poster is for: one listing, or one name when it is not on Uthenga. The page works it out the same way. */
function uthenga_poster_key(string $listingId, string $title): string
{
    return $listingId !== '' ? 'l:' . $listingId : 't:' . mb_substr(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $title))), 0, 160);
}

/** Everything this business has paid for and can still change. @return array<string,string> what it covers => until when */
function uthenga_posters_covered(string $vendorId): array
{
    if (!uthenga_table_exists('uthenga_poster_orders')) return [];
    $out = [];
    foreach (dbQuery("SELECT work_key, MAX(covers_until) AS until FROM uthenga_poster_orders WHERE vendor_id = ? AND status = 'charged' AND covers_until > NOW() GROUP BY work_key", [$vendorId]) as $r) $out[(string) $r['work_key']] = uthenga_local_time((string) $r['until'], 'j F');
    return $out;
}

function uthenga_poster_is_paid(string $vendorId, string $key): bool
{
    return uthenga_poster_price() <= 0 || isset(uthenga_posters_covered($vendorId)[$key]);
}

/** What is owed to a business now. Below zero, the business owes Uthenga. */
function uthenga_vendor_balance(string $vendorId): float
{
    return round((float) (dbQueryOne("SELECT COALESCE(SUM(net_payable), 0) AS v FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? AND payout_status = 'PENDING'", [$vendorId])['v'] ?? 0), 2);
}

/** Charges for one poster, once, however often the button is pressed. $seen is the price the business agreed to. */
function uthenga_poster_buy(string $vendorId, ?array $listing, string $title, float $seen): string
{
    $price = uthenga_poster_price();
    if ($price <= 0) return '';
    if (abs($price - $seen) > 0.004) throw new RuntimeException('The price has changed to ' . formatMWK($price) . '. Refresh the page and look at it again.');
    $title = trim($title); $key = uthenga_poster_key((string) ($listing['id'] ?? ''), $title);
    if (!$listing && mb_strlen($title) < 3) throw new RuntimeException('Write the name on the poster first.');
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        // One at a time for each business, so two quick taps are one charge.
        dbQueryOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$vendorId]);
        $covered = uthenga_posters_covered($vendorId);
        if (!isset($covered[$key])) {
            $open = dbCount("SELECT COUNT(*) FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? AND service_category = 'poster' AND payout_status = 'PENDING' AND net_payable < 0", [$vendorId]);
            if (uthenga_vendor_balance($vendorId) < $price && $open >= POSTER_CREDIT) throw new RuntimeException('You have ' . $open . ' posters that are not paid for yet. They come off your next sales, or ring us on ' . SUPPORT_CONTACT['phone'] . ' to pay now. Then you can make more.');
            dbExecute('INSERT INTO uthenga_poster_orders (vendor_id, listing_id, work_key, title, amount, covers_until) VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . POSTER_DAYS . ' DAY))', [$vendorId, $listing['id'] ?? null, $key, mb_substr($listing ? (string) $listing['title'] : $title, 0, 160), $price]);
            $id = (int) $pdo->lastInsertId();
            dbExecute("INSERT INTO uthenga_vendor_payable_ledger (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status) VALUES (?, ?, ?, 'poster', 0, ?, ?, 'PENDING')", [$vendorId, 'poster-' . $id, 'POSTER-' . $id, $price, -$price]);
            logAction('Poster charged', 'Poster ' . $id . ', ' . formatMWK($price));
        }
        $pdo->commit();
        return uthenga_posters_covered($vendorId)[$key] ?? '';
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** The office takes a charge back: the business is credited, and it no longer counts as income. */
function uthenga_poster_give_back(int $id, string $staffId, string $why): array
{
    $why = mb_substr(trim($why), 0, 300);
    if (mb_strlen($why) < 3) throw new RuntimeException('Write why. The business reads this.');
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $o = dbQueryOne("SELECT * FROM uthenga_poster_orders WHERE id = ? AND status = 'charged' FOR UPDATE", [$id]);
        if (!$o) throw new RuntimeException('That charge was already given back.');
        dbExecute("UPDATE uthenga_poster_orders SET status = 'given back', given_back_at = NOW(), given_back_by = ?, why = ? WHERE id = ?", [$staffId, $why, $id]);
        dbExecute("INSERT INTO uthenga_vendor_payable_ledger (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status) VALUES (?, ?, ?, 'poster', 0, ?, ?, 'PENDING')", [$o['vendor_id'], 'poster-back-' . $id, 'POSTER-' . $id, -(float) $o['amount'], $o['amount']]);
        logAction('Poster charge given back', 'Poster ' . $id . ', ' . formatMWK((float) $o['amount']) . '. ' . $why);
        $pdo->commit();
        return $o;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** A business that owes Uthenga has paid some of it, by phone, bank or cash. */
function uthenga_vendor_paid_in(string $vendorId, float $amount, string $reference): void
{
    $reference = mb_substr(trim($reference), 0, 40);
    if (mb_strlen($reference) < 3) throw new RuntimeException('Enter the payment number, or the cash receipt number.');
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        dbQueryOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$vendorId]);
        $owes = -uthenga_vendor_balance($vendorId);
        if ($owes <= 0) throw new RuntimeException('This business does not owe anything now.');
        if ($amount <= 0 || $amount > $owes + 0.004) throw new RuntimeException('This business owes ' . formatMWK($owes) . '. Enter that or less.');
        $mark = 'paid-in-' . substr(hash('sha256', mb_strtolower(preg_replace('/\s+/', '', $reference))), 0, 40);
        $net = (float) (dbQueryOne('SELECT COALESCE(SUM(net_payable), 0) AS v FROM uthenga_vendor_payable_ledger WHERE payment_intent_id = ?', [$mark])['v'] ?? 0);
        if ($net > 0) throw new RuntimeException('That payment number is already written down.');
        dbExecute("INSERT INTO uthenga_vendor_payable_ledger (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status) VALUES (?, ?, ?, 'paid_in', 0, 0, ?, 'PENDING')", [$vendorId, $mark, mb_substr($reference, 0, 32), round($amount, 2)]);
        logAction('Business paid Uthenga', $vendorId . ', ' . formatMWK($amount) . ', number ' . $reference);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Written down by mistake: the business owes it again. */
function uthenga_vendor_paid_in_undo(int $line, string $why): string
{
    if (mb_strlen(trim($why)) < 3) throw new RuntimeException('Write why it is being taken back.');
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $r = dbQueryOne("SELECT * FROM uthenga_vendor_payable_ledger WHERE id = ? AND service_category = 'paid_in' AND net_payable > 0 FOR UPDATE", [$line]);
        if (!$r || dbCount("SELECT COUNT(*) FROM uthenga_vendor_payable_ledger WHERE payment_intent_id = ? AND net_payable < 0 AND id > ?", [$r['payment_intent_id'], $line])) throw new RuntimeException('That payment was not found, or it is already taken back.');
        dbExecute("INSERT INTO uthenga_vendor_payable_ledger (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status) VALUES (?, ?, ?, 'paid_in', 0, 0, ?, 'PENDING')", [$r['vendor_id'], $r['payment_intent_id'], $r['intent_ref'], -(float) $r['net_payable']]);
        logAction('Business payment to Uthenga taken back', $r['vendor_id'] . ', ' . formatMWK((float) $r['net_payable']) . '. ' . mb_substr(trim($why), 0, 200));
        $pdo->commit();
        return (string) $r['vendor_id'];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** A line in a business's book, in words. */
function uthenga_ledger_words(array $r): string
{
    return match ((string) $r['service_category']) {
        'poster_boost' => 'Poster boost',
        'poster' => (float) $r['net_payable'] > 0 ? 'Poster, given back' : 'Poster made here',
        'paid_in' => (float) $r['net_payable'] > 0 ? 'You paid Uthenga, ' . $r['intent_ref'] : 'Taken back, ' . $r['intent_ref'],
        default => (string) $r['intent_ref'],
    };
}
