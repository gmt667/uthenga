<?php
/**
 * Everything Uthenga earns, sorted by where it comes from. Each kind of income is read from one book only, so
 * nothing is counted twice: a bus seat paid online is in two books, and only its booking counts here.
 * Tax is never income. It is held for the tax office and shown apart. Sample businesses are left out.
 */
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/functions.php';

/** stream => [name, group, what it is]. 'fee' is earned from businesses; 'own' is Uthenga's own sales, before what they cost. */
const UTHENGA_STREAMS = [
    'event' => ['Event tickets', 'fee', 'Our fee on each ticket sold'], 'accommodation' => ['Accommodation', 'fee', 'Our fee on each stay'], 'transport' => ['Bus seats', 'fee', 'Our fee on each seat'], 'taxi' => ['Quick taxis', 'fee', 'Our fee on each paid ride'], 'tour' => ['Tours', 'fee', 'Our fee on each place'],
    'request' => ['Scan to pay', 'fee', 'Our fee on money paid by scanning a code'], 'boost' => ['Poster boosts', 'fee', 'Posters shown on the home page'], 'poster' => ['Posters made here', 'fee', 'Businesses paying to make a poster'],
    'drinks' => ['Drinks shop', 'own', 'Paid orders, before the cost of stock'], 'delivery' => ['Drinks delivery', 'own', 'Delivery paid by customers'], 'ride' => ['Drivers and car hire', 'own', 'Paid rides, before the driver and car'],
];

/** One query for each book. Every one gives: stream, at (UTC), vendor, ref, what, gross, earned, tax. */
function uthenga_income_sources(): array
{
    $rides = 'SELECT booking_id FROM airport_transfers WHERE booking_id IS NOT NULL UNION SELECT booking_id FROM car_rental_bookings WHERE booking_id IS NOT NULL';
    $has = static fn(string ...$t): bool => !array_filter($t, static fn(string $x): bool => !uthenga_table_exists($x));
    $own = $has('airport_transfers', 'car_rental_bookings');
    $q = [];
    if ($has('uthenga_ticket_charges')) $q['charges'] = "SELECT b.listing_type AS stream, c.sold_at AS at, c.vendor_id AS vendor, c.booking_id AS ref, b.listing_title AS what, c.gross_amount AS gross, c.fee_amount AS earned, c.tax_amount AS tax
        FROM uthenga_ticket_charges c INNER JOIN bookings b ON b.id = c.booking_id WHERE c.voided_at IS NULL AND c.vendor_id NOT LIKE 'smp-%'";
    // Sales from before the 2% and 1% terms, and those not in kwacha, keep the fee written on the booking.
    $q['older'] = "SELECT b.listing_type AS stream, COALESCE(b.booked_at, b.created_at) AS at, l.vendor_id AS vendor, b.id AS ref, b.listing_title AS what, b.total_price AS gross, COALESCE(NULLIF(b.commission_paid, 0), b.commission_amount, 0) AS earned, 0 AS tax
        FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE LOWER(b.payment_status) = 'paid' AND LOWER(b.booking_status) <> 'cancelled' AND b.total_price > 0 AND l.vendor_id NOT LIKE 'smp-%'"
        . ($has('uthenga_ticket_charges') ? ' AND NOT EXISTS (SELECT 1 FROM uthenga_ticket_charges c WHERE c.booking_id = b.id)' : '') . ($own ? " AND b.id NOT IN ($rides)" : '');
    if ($own) $q['ride'] = "SELECT 'ride' AS stream, COALESCE(b.booked_at, b.created_at) AS at, '' AS vendor, b.id AS ref, b.listing_title AS what, b.total_price AS gross, b.total_price AS earned, 0 AS tax
        FROM bookings b WHERE LOWER(b.payment_status) = 'paid' AND LOWER(b.booking_status) <> 'cancelled' AND b.id IN ($rides)";
    if ($has('uthenga_revenue_ledger')) {
        // These two books hold the fee and the tax as one figure, so the tax is taken out at the rate it was sold under.
        $tax = 'COALESCE((SELECT f.tax_rate FROM uthenga_fee_rules f WHERE f.service_category = %s AND f.effective_from <= r.created_at AND (f.effective_to IS NULL OR f.effective_to > r.created_at) ORDER BY f.effective_from DESC LIMIT 1), 0)';
        if ($has('payment_requests', 'uthenga_payment_intents')) { $t = sprintf($tax, 'p.fee_category'); $q['request'] = "SELECT 'request' AS stream, r.created_at AS at, i.service_id AS vendor, r.intent_ref AS ref, p.description AS what, r.gross_amount AS gross, r.platform_fee - ROUND(r.gross_amount * $t / 100, 2) AS earned, ROUND(r.gross_amount * $t / 100, 2) AS tax
            FROM uthenga_revenue_ledger r INNER JOIN uthenga_payment_intents i ON i.id = r.payment_intent_id INNER JOIN payment_requests p ON p.token = i.booking_id WHERE r.service_category = 'request' AND i.service_id NOT LIKE 'smp-%'"; }
        if ($has('tie_transport_payments', 'tie_transport_sessions')) { $t = sprintf($tax, "'transport'"); $q['taxi'] = "SELECT 'taxi' AS stream, r.created_at AS at, s.vendor_id AS vendor, r.intent_ref AS ref, 'Quick taxi ride' AS what, r.gross_amount AS gross, r.platform_fee - ROUND(r.gross_amount * $t / 100, 2) AS earned, ROUND(r.gross_amount * $t / 100, 2) AS tax
            FROM uthenga_revenue_ledger r INNER JOIN tie_transport_payments t ON t.id = r.payment_intent_id INNER JOIN tie_transport_sessions s ON s.id = t.session_id WHERE r.service_category = 'transport'"; }
    }
    if ($has('uthenga_poster_boosts')) $q['boost'] = "SELECT 'boost' AS stream, b.reviewed_at AS at, b.vendor_id AS vendor, CONCAT('BOOST-', b.id) AS ref, l.title AS what, b.amount AS gross, b.amount AS earned, 0 AS tax
        FROM uthenga_poster_boosts b LEFT JOIN listings l ON l.id = b.listing_id WHERE b.status = 'approved' AND b.amount > 0 AND b.vendor_id NOT LIKE 'smp-%'";
    if ($has('uthenga_poster_orders')) $q['poster'] = "SELECT 'poster' AS stream, o.created_at AS at, o.vendor_id AS vendor, CONCAT('POSTER-', o.id) AS ref, o.title AS what, o.amount AS gross, o.amount AS earned, 0 AS tax
        FROM uthenga_poster_orders o WHERE o.status = 'charged' AND o.vendor_id NOT LIKE 'smp-%'";
    if ($has('shop_orders')) {
        $paid = "FROM shop_orders o WHERE o.payment_status = 'paid' AND o.order_status <> 'cancelled'";
        $q['drinks'] = "SELECT 'drinks' AS stream, COALESCE(o.placed_at, o.created_at) AS at, '' AS vendor, o.order_number AS ref, o.customer_name AS what, o.total_amount - o.delivery_fee AS gross, o.total_amount - o.delivery_fee AS earned, 0 AS tax $paid";
        $q['delivery'] = "SELECT 'delivery' AS stream, COALESCE(o.placed_at, o.created_at) AS at, '' AS vendor, o.order_number AS ref, o.customer_name AS what, o.delivery_fee AS gross, o.delivery_fee AS earned, 0 AS tax $paid AND o.delivery_fee > 0";
    }
    return $q;
}

/** Days are Malawi days, two hours ahead of what is stored. @return array{0:string,1:array} */
function uthenga_income_between(string $from, string $to): array
{
    $with = []; $sql = '';
    if ($from !== '') { $sql .= ' AND x.at >= DATE_SUB(?, INTERVAL 2 HOUR)'; $with[] = $from . ' 00:00:00'; }
    if ($to !== '') { $sql .= ' AND x.at < DATE_SUB(DATE_ADD(?, INTERVAL 1 DAY), INTERVAL 2 HOUR)'; $with[] = $to . ' 00:00:00'; }
    return [$sql, $with];
}

/** @return array{streams:array,groups:array,months:array,vendors:array,tax:float} all from the same lines, so every total agrees */
function uthenga_income(string $from = '', string $to = ''): array
{
    uthenga_sync_charges();
    [$when, $with] = uthenga_income_between($from, $to);
    $none = ['n' => 0, 'gross' => 0.0, 'earned' => 0.0, 'tax' => 0.0];
    $out = ['streams' => array_map(static fn(): array => $none, UTHENGA_STREAMS), 'groups' => ['fee' => $none, 'own' => $none], 'months' => [], 'vendors' => [], 'tax' => 0.0];
    $add = static function (array &$to, array $r): void { $to['n'] += (int) $r['n']; foreach (['gross', 'earned', 'tax'] as $k) $to[$k] = round($to[$k] + (float) $r[$k], 2); };
    foreach (uthenga_income_sources() as $sql) {
        foreach (dbQuery("SELECT x.stream, DATE_FORMAT(DATE_ADD(x.at, INTERVAL 2 HOUR), '%Y-%m') AS month, x.vendor, SUM(x.gross > 0) AS n, SUM(x.gross) AS gross, SUM(x.earned) AS earned, SUM(x.tax) AS tax FROM ($sql) x WHERE x.at IS NOT NULL$when GROUP BY x.stream, month, x.vendor", $with) as $r) {
            $s = isset(UTHENGA_STREAMS[$r['stream']]) ? (string) $r['stream'] : 'event'; $g = UTHENGA_STREAMS[$s][1]; $m = (string) $r['month'];
            $add($out['streams'][$s], $r); $add($out['groups'][$g], $r); $out['tax'] = round($out['tax'] + (float) $r['tax'], 2);
            $out['months'][$m] ??= ['fee' => 0.0, 'own' => 0.0, 'tax' => 0.0, 'streams' => []];
            $out['months'][$m][$g] = round($out['months'][$m][$g] + (float) $r['earned'], 2); $out['months'][$m]['tax'] = round($out['months'][$m]['tax'] + (float) $r['tax'], 2); $out['months'][$m]['streams'][$s] = round(($out['months'][$m]['streams'][$s] ?? 0) + (float) $r['earned'], 2);
            if ((string) $r['vendor'] !== '') { $v = (string) $r['vendor']; $out['vendors'][$v] ??= $none + ['sales' => 0.0, 'services' => 0.0]; $add($out['vendors'][$v], $r); $out['vendors'][$v][in_array($s, ['boost', 'poster'], true) ? 'services' : 'sales'] += (float) $r['earned']; }
        }
    }
    krsort($out['months']); uasort($out['vendors'], static fn(array $a, array $b): int => $b['earned'] <=> $a['earned']);
    return $out;
}

/** Every line behind the totals, newest first. */
function uthenga_income_lines(string $from = '', string $to = '', string $stream = '', int $most = 20000): array
{
    [$when, $with] = uthenga_income_between($from, $to); $rows = [];
    foreach (uthenga_income_sources() as $sql) foreach (dbQuery("SELECT x.* FROM ($sql) x WHERE x.at IS NOT NULL$when ORDER BY x.at DESC LIMIT " . max(1, $most), $with) as $r) if ($stream === '' || $r['stream'] === $stream) $rows[] = $r;
    usort($rows, static fn(array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));
    return array_slice($rows, 0, $most);
}

/** What businesses still owe for boosts, posters and refunds, after their sales and what they paid in. */
function uthenga_income_unpaid(): float
{
    if (!uthenga_table_exists('uthenga_vendor_payable_ledger')) return 0.0;
    return (float) (dbQueryOne("SELECT COALESCE(SUM(-m), 0) AS v FROM (SELECT SUM(net_payable) AS m FROM uthenga_vendor_payable_ledger WHERE payout_status = 'PENDING' AND vendor_id NOT LIKE 'smp-%' GROUP BY vendor_id HAVING m < 0) x")['v'] ?? 0);
}
