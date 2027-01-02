<?php
/** What a vendor is charged per sale, poster boosts, and the dollar rate. */

/** Kwacha for one US dollar, as set by the office. 0 means dollars are not offered. */
function uthenga_usd_rate(): float
{
    return max(0.0, (float) getSetting('usd_mwk_rate', 0));
}

/** Rounded up to the next cent, so a dollar payment never falls short. */
function uthenga_usd_from_mwk(float $mwk): float
{
    $rate = uthenga_usd_rate();
    return $rate > 0 ? ceil($mwk / $rate * 100 - 0.000001) / 100 : 0.0;
}

function uthenga_usd(float $amount): string
{
    return 'US$' . number_format($amount, 2);
}

/** Puts the dollar price after every kwacha price in a text we send out. Pages do the same in assets/js/dollars.js. */
function ut_with_usd(string $text): string
{
    $rate = uthenga_usd_rate();
    if ($rate <= 0) return $text;
    return (string) preg_replace_callback('/(?<![A-Za-z])(?:MK|MWK)[ \x{a0}]?(-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)(?![\d.,]*\d)(?!\s*\((?:US)?-?\$)/u', static function (array $m): string {
        $mwk = (float) str_replace(',', '', $m[1]);
        if ($mwk == 0.0) return $m[0];
        $usd = uthenga_usd_from_mwk(abs($mwk));
        return $m[0] . ' (' . ($mwk < 0 ? '-' : '') . '$' . number_format($usd, floor($usd) === $usd ? 0 : 2) . ')';
    }, $text) ?: $text;
}

/** One price for one poster. */
function uthenga_boost_price(): float
{
    return max(0.0, (float) getSetting('boost_price_mwk', 50000));
}

/** How long a boosted poster stays up. */
function uthenga_boost_days(): int
{
    return max(1, min(90, (int) getSetting('boost_days', 7)));
}

/**
 * Brings the charge lines up to date from paid bookings. Safe to run often.
 * Only sales made under the 2% + 1% terms get a line; the rate is the one in force when sold.
 */
function uthenga_sync_charges(string $vendorId = ''): void
{
    if (!uthenga_table_exists('uthenga_ticket_charges')) return;
    $mine = $vendorId !== '' ? ' AND l.vendor_id = ?' : '';
    $args = $vendorId !== '' ? [$vendorId] : [];
    dbExecute(
        "INSERT IGNORE INTO uthenga_ticket_charges (booking_id, vendor_id, listing_id, tickets, gross_amount, fee_rate, fee_amount, tax_rate, tax_amount, net_amount, sold_at)
         SELECT b.id, l.vendor_id, b.listing_id, GREATEST(1, b.quantity), b.total_price, r.commission_rate, ROUND(b.total_price * r.commission_rate / 100, 2),
                r.tax_rate, ROUND(b.total_price * r.tax_rate / 100, 2),
                b.total_price - ROUND(b.total_price * r.commission_rate / 100, 2) - ROUND(b.total_price * r.tax_rate / 100, 2), b.booked_at
         FROM bookings b INNER JOIN listings l ON l.id = b.listing_id
         INNER JOIN uthenga_fee_rules r ON r.service_category = b.listing_type AND r.tax_rate > 0 AND b.booked_at >= r.effective_from AND (r.effective_to IS NULL OR b.booked_at < r.effective_to)
         WHERE LOWER(b.payment_status) = 'paid' AND b.currency = 'MWK' AND b.total_price > 0$mine", $args
    );
    // A refunded or cancelled sale is charged nothing; one that is paid again comes back.
    dbExecute(
        "UPDATE uthenga_ticket_charges c INNER JOIN bookings b ON b.id = c.booking_id INNER JOIN listings l ON l.id = b.listing_id
         SET c.voided_at = CASE WHEN LOWER(b.payment_status) = 'paid' THEN NULL ELSE COALESCE(c.voided_at, NOW()) END
         WHERE (LOWER(b.payment_status) = 'paid') = (c.voided_at IS NOT NULL)$mine", $args
    );
}

function uthenga_charge_totals(string $vendorId = ''): array
{
    $row = dbQueryOne(
        'SELECT COALESCE(SUM(tickets),0) AS tickets, COALESCE(SUM(gross_amount),0) AS gross, COALESCE(SUM(fee_amount),0) AS fee,
                COALESCE(SUM(tax_amount),0) AS tax, COALESCE(SUM(net_amount),0) AS net
         FROM uthenga_ticket_charges WHERE voided_at IS NULL' . ($vendorId !== '' ? ' AND vendor_id = ?' : ''), $vendorId !== '' ? [$vendorId] : []
    ) ?: [];
    return array_map('floatval', $row + ['tickets' => 0, 'gross' => 0, 'fee' => 0, 'tax' => 0, 'net' => 0]);
}

/**
 * Puts a poster up and takes its price from what the business is owed, both or neither.
 * Returns false when someone has already dealt with it.
 */
function uthenga_approve_boost(int $id, string $staffId, string $note = ''): bool
{
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $done = dbExecuteAffected("UPDATE uthenga_poster_boosts SET status = 'approved', reviewed_at = NOW(), reviewed_by = ?, note = ?, starts_at = NOW(), ends_at = DATE_ADD(NOW(), INTERVAL days DAY) WHERE id = ? AND status = 'pending'", [$staffId, $note ?: null, $id]) === 1;
        if ($done) {
            dbExecute("INSERT INTO uthenga_vendor_payable_ledger (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status)
                       SELECT vendor_id, CONCAT('boost-', id), CONCAT('BOOST-', id), 'poster_boost', 0, amount, -amount, 'PENDING' FROM uthenga_poster_boosts WHERE id = ?", [$id]);
        }
        $pdo->commit();
        return $done;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Everything a business has been charged for boosts. Already taken off what it is owed. */
function uthenga_boost_owed(string $vendorId): float
{
    if (!uthenga_table_exists('uthenga_poster_boosts')) return 0.0;
    return (float) (dbQueryOne("SELECT COALESCE(SUM(amount),0) AS v FROM uthenga_poster_boosts WHERE vendor_id = ? AND status = 'approved'", [$vendorId])['v'] ?? 0);
}

/**
 * Posters for the top of the home page: paid boosts first, then posters of coming events.
 * Every picture here was put up by a business for its own listing.
 */
function uthenga_hero_posters(int $limit = 5): array
{
    $found = [];
    if (uthenga_table_exists('uthenga_poster_boosts')) {
        foreach (dbQuery(
            "SELECT b.image_url, l.id, l.title, l.location, l.listing_type, l.meta FROM uthenga_poster_boosts b INNER JOIN listings l ON l.id = b.listing_id AND l.is_active = 1
             WHERE b.status = 'approved' AND b.starts_at <= NOW() AND b.ends_at > NOW() ORDER BY b.amount DESC, b.starts_at DESC LIMIT " . max(1, $limit)
        ) as $row) {
            // A paid poster goes when its show has been: nobody can buy that ticket any more.
            $date = (string) (json_decode((string) $row['meta'], true)['date'] ?? '');
            if ($row['listing_type'] === 'event' && $date !== '' && $date < uthenga_malawi('Y-m-d')) continue;
            unset($row['meta']);
            $found[$row['id']] = $row + ['boosted' => true];
        }
    }
    require_once __DIR__ . '/whats_on.php';
    // What people are really going to comes next: businesses' own events, then the shows, matches and
    // coaches we list. Our sample events only fill a space that would otherwise be empty.
    $own = $samples = [];
    foreach (dbQuery("SELECT id, vendor_id, title, location, listing_type, image AS image_url, meta FROM listings WHERE is_active = 1 AND listing_type = 'event' AND image <> '' ORDER BY created_at DESC LIMIT 60") as $row) {
        $date = (string) (json_decode((string) $row['meta'], true)['date'] ?? '');
        if ($date < date('Y-m-d') || isset($found[$row['id']])) continue;
        $sample = str_starts_with((string) $row['vendor_id'], 'smp-');
        unset($row['meta'], $row['vendor_id']);
        if ($sample) $samples[] = $row + ['boosted' => false, 'date' => $date]; else $own[] = $row + ['boosted' => false, 'date' => $date];
    }
    $more = uthenga_whats_on(['hero' => true]);
    $dated = array_values(array_filter($more, static fn(array $w): bool => $w['starts_on'] !== null));
    $always = array_values(array_filter($more, static fn(array $w): bool => $w['starts_on'] === null));
    $room = max(0, $limit - count($found));
    $own = array_slice($own, 0, max(0, $room - min(10, count($more))));
    $room -= count($own);
    // The same coach every day would be dull, so they take turns.
    $coach = $room > 1 && $always ? [$always[(int) date('z') % count($always)]] : [];
    // The next one of each kind first, so a week of football does not push out the music.
    // A real poster goes before one we drew.
    usort($dated, static fn(array $a, array $b): int => [(string) $a['image_url'] === '', $a['starts_on']] <=> [(string) $b['image_url'] === '', $b['starts_on']]);
    $first = $rest = $kinds = [];
    foreach ($dated as $w) { if (isset($kinds[$w['kind']])) $rest[] = $w; else { $kinds[$w['kind']] = true; $first[] = $w; } }
    $picked = array_slice([...$first, ...$rest], 0, max(0, $room - count($coach)));
    usort($picked, static fn(array $a, array $b): int => strcmp((string) $a['starts_on'], (string) $b['starts_on']));
    $samples = array_slice($samples, 0, max(0, $room - count($coach) - count($picked)));

    // A picture still being checked is not for the front page.
    require_once __DIR__ . '/pictures.php';
    $hidden = ut_pictures_hidden(array_column([...array_values($found), ...$own, ...$samples], 'image_url'));
    [$found, $own, $samples] = array_map(static fn(array $set): array => array_filter($set, static fn(array $p): bool => !isset($hidden[$p['image_url']])), [$found, $own, $samples]);

    $listed = static fn(array $p): array => $p + ['date' => '', 'elsewhere' => null, 'url' => BASE_URL . marketplace_detail_url(['type' => $p['listing_type'], 'id' => $p['id']]), 'verb' => $p['listing_type'] === 'event' ? 'Buy tickets' : 'Book now'];
    $posters = array_map($listed, [...array_values($found), ...$own]);
    foreach ([...$picked, ...$coach] as $w) {
        $posters[] = ['id' => $w['id'], 'title' => uthenga_whats_on_title($w), 'location' => $w['kind'] === 'bus' ? $w['venue'] : implode(', ', array_filter([$w['venue'], stripos($w['venue'], $w['city']) === false ? $w['city'] : ''])), 'image_url' => $w['kind'] === 'bus' ? '' : $w['image_url'], 'date' => (string) $w['starts_on'], 'boosted' => false, 'elsewhere' => $w, 'url' => uthenga_whats_on_url($w), 'verb' => $w['kind'] === 'bus' ? 'Fares and times' : 'See details'];
    }
    foreach ($samples as $p) $posters[] = $listed($p);
    return $posters;
}
