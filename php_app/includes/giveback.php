<?php
/**
 * Money that goes back to a customer: how much is due, and writing down that it was sent.
 * Uthenga does not send the money itself. Someone in the office does, then records it here.
 * What was given back or kept is noted in the booking, and total_price is what is still held.
 */
require_once __DIR__ . '/stays.php';
require_once __DIR__ . '/payouts.php';

function giveback_details(array $b): array { return json_decode((string) ($b['details'] ?? ''), true) ?: []; }
function giveback_sent(array $b): float { return array_sum(array_map(static fn($g): float => (float) ($g['amount'] ?? 0), (array) (giveback_details($b)['given_back'] ?? []))); }
/** What they paid at the start, before anything went back. */
function giveback_paid(array $b): float { return (float) $b['total_price'] + giveback_sent($b); }
/** The price of one ticket or seat as it was paid. */
function giveback_unit(array $b): float { return giveback_paid($b) / max(1, (int) $b['quantity']); }
/** Tickets or seats of this booking that no longer work. */
function giveback_gone(array $b): int
{
    if ($b['listing_type'] === 'transport') return dbCount("SELECT COUNT(*) FROM tie_bus_tickets WHERE booking_id = ? AND status = 'cancelled'", [$b['id']]);
    return in_array($b['listing_type'], ['event', 'tour'], true) ? dbCount("SELECT COUNT(*) FROM event_tickets WHERE booking_id = ? AND status IN ('CANCELLED', 'REFUNDED')", [$b['id']]) : 0;
}

/** How much the customer is still owed. Nothing when they paid the business, or never paid. */
function giveback_due(array $b): float
{
    if (strtolower((string) $b['payment_status']) !== 'paid' || in_array($b['payment_gateway'], ['desk', 'Complimentary', 'Sample'], true) || (float) $b['total_price'] <= 0) return 0.0;
    $x = giveback_details($b);
    $owed = strtolower((string) $b['booking_status']) === 'cancelled' ? giveback_paid($b) : giveback_unit($b) * giveback_gone($b);
    return round(max(0.0, min((float) $b['total_price'], $owed - giveback_sent($b) - (float) ($x['kept_back'] ?? 0))), 2);
}

/** Bookings with money to give back, longest waiting first. */
function giveback_waiting(): array
{
    $rows = dbQuery("SELECT b.* FROM bookings b WHERE LOWER(b.payment_status) = 'paid' AND b.total_price > 0 AND COALESCE(b.payment_gateway, '') NOT IN ('desk', 'Complimentary', 'Sample')
        AND (LOWER(b.booking_status) = 'cancelled' OR EXISTS (SELECT 1 FROM event_tickets t WHERE t.booking_id = b.id AND t.status IN ('CANCELLED', 'REFUNDED')) OR EXISTS (SELECT 1 FROM tie_bus_tickets s WHERE s.booking_id = b.id AND s.status = 'cancelled'))
        ORDER BY COALESCE(b.cancelled_at, b.updated_at) LIMIT 500");
    return array_values(array_filter($rows, static fn(array $b): bool => giveback_due($b) > 0));
}

/** Writes down money sent back. $rest true means nothing more is owed, so the difference stays with the business. */
function giveback_record(string $id, float $amount, bool $rest, string $note, string $staff): string
{
    [$b, $amount, $left] = stay_once(static function () use ($id, $amount, $rest, $note, $staff): array {
        $b = dbQueryOne('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$id]) ?: throw new RuntimeException('That booking does not exist.');
        $pay = strtolower((string) $b['payment_status']); $due = giveback_due($b); $amount = round($amount, 2);
        if ($pay === 'refunded') throw new RuntimeException('This refund is already written down.');
        if ($pay !== 'paid') throw new RuntimeException('Nobody has paid Uthenga for this booking, so there is nothing to give back.');
        if ($due <= 0) throw new RuntimeException('Nothing is due back on this booking. Cancel it first if the customer is not coming.');
        if ($amount < 0 || $amount > $due + 0.009) throw new RuntimeException('They are owed ' . formatMWK($due) . ', so you cannot give back more than that.');
        if ($amount <= 0 && !$rest) throw new RuntimeException('Write how much you sent back.');
        if ($rest && $amount < $due - 0.009 && mb_strlen($note) < 5) throw new RuntimeException('Say why the rest is not given back. The customer will read it.');
        $x = giveback_details($b); $all = $amount >= (float) $b['total_price'] - 0.009;
        $left = $rest ? 0.0 : round($due - $amount, 2);
        if ($rest && $amount < $due) { $x['kept_back'] = round((float) ($x['kept_back'] ?? 0) + $due - $amount, 2); $x['kept_why'] = $note; }
        if ($amount > 0) {
            payout_refund($id, $staff, $all ? null : $amount);
            if ($all) {
                dbExecute("UPDATE bookings SET payment_status = 'refunded' WHERE id = ?", [$id]);
                dbExecute("UPDATE event_tickets SET status = 'REFUNDED' WHERE booking_id = ?", [$id]);
            } else {
                $x['given_back'][] = ['amount' => $amount, 'at' => gmdate('Y-m-d H:i:s'), 'by' => $staff];
                $now = round((float) $b['total_price'] - $amount, 2);
                dbExecute('UPDATE bookings SET total_price = ? WHERE id = ?', [$now, $id]);
                if (uthenga_table_exists('uthenga_ticket_charges')) dbExecute('UPDATE uthenga_ticket_charges SET gross_amount = ?, fee_amount = ROUND(? * fee_rate / 100, 2), tax_amount = ROUND(? * tax_rate / 100, 2), net_amount = ? - ROUND(? * fee_rate / 100, 2) - ROUND(? * tax_rate / 100, 2) WHERE booking_id = ?', [$now, $now, $now, $now, $now, $now, $id]);
            }
        }
        dbExecute('UPDATE bookings SET details = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
        if ($left <= 0) dbExecute("UPDATE support_tickets SET status = 'resolved' WHERE subject LIKE ? AND LOWER(status) NOT IN ('resolved', 'closed')", ['REFUND-' . $id . ' %']);
        return [$b, $amount, $left];
    });
    logAction($amount > 0 ? 'Money given back' : 'Refund turned down', formatMWK($amount) . " to {$b['customer_name']} for booking $id" . ($note !== '' ? '. ' . $note : ''));
    require_once __DIR__ . '/connect.php';
    $say = $amount > 0 ? 'We sent back ' . formatMWK($amount) . ' for ' . $b['listing_title'] . '.' : 'There is no money back for ' . $b['listing_title'] . '.';
    uthenga_say((string) $b['customer_id'], 'booking', $amount > 0 ? 'Your money was sent back' : 'About your refund', $say . ($note !== '' ? ' ' . $note : ''), 'dashboard.php');
    $vendor = (string) (dbQueryOne('SELECT vendor_id FROM listings WHERE id = ?', [$b['listing_id']])['vendor_id'] ?? '');
    if ($vendor !== '' && $amount > 0) uthenga_say($vendor, 'booking', 'A customer got money back', $b['customer_name'] . ' was sent ' . formatMWK($amount) . ' for ' . $b['listing_title'] . '. It comes off what Uthenga owes you.', 'vendor/portal.php?tab=money');
    return ($amount > 0 ? formatMWK($amount) . ' to ' . $b['customer_name'] . ' is written down, and they have been told.' : $b['customer_name'] . ' has been told there is no money back.') . ($left > 0 ? ' ' . formatMWK($left) . ' is still due.' : '');
}

/** The office cancels a whole booking, by the same rules as the business. Money stays due until it is recorded above. */
function giveback_cancel(string $id, string $why, string $staff): string
{
    require_once __DIR__ . '/trips.php'; require_once __DIR__ . '/event_desk.php'; require_once __DIR__ . '/connect.php';
    if (mb_strlen($why) < 5) throw new RuntimeException('Say why it is cancelled. The customer and the business will read it.');
    if (preg_match('/^(AP|CR)-/', $id)) throw new RuntimeException('Answer driver and car requests under Drivers and cars.');
    $b = dbQueryOne('SELECT b.*, l.vendor_id FROM bookings b LEFT JOIN listings l ON l.id = b.listing_id WHERE b.id = ?', [$id]) ?: throw new RuntimeException('That booking does not exist.');
    if (strtolower((string) $b['booking_status']) === 'cancelled') throw new RuntimeException('That booking is already cancelled.');
    $part = stay_once(static function () use ($b, $id, $staff): bool {
            dbQueryOne('SELECT id FROM bookings WHERE id = ? FOR UPDATE', [$id]);
            if ($b['listing_type'] === 'transport') {
                $used = dbCount("SELECT COUNT(*) FROM tie_bus_tickets WHERE booking_id = ? AND status = 'boarded'", [$id]);
                $seats = dbQuery("SELECT id, departure_seat_id FROM tie_bus_tickets WHERE booking_id = ? AND status = 'issued' FOR UPDATE", [$id]);
                if ($used && !$seats) throw new RuntimeException('Everyone on this booking has already boarded, so it cannot be cancelled.');
                if (!$seats && strtolower((string) $b['payment_status']) !== 'paid') throw new RuntimeException('They have not paid for this seat. It goes back on sale by itself.');
                foreach ($seats as $s) { dbExecute("UPDATE tie_bus_tickets SET status = 'cancelled' WHERE id = ?", [$s['id']]); dbExecute('UPDATE tie_bus_departure_seats SET remaining_seats = LEAST(remaining_seats + 1, total_seats) WHERE id = ?', [$s['departure_seat_id']]); }
                if ($used) return true;
            } elseif ($b['listing_type'] === 'accommodation') {
                stay_release($id, $staff);
                dbExecute("UPDATE event_tickets SET status = 'CANCELLED' WHERE booking_id = ?", [$id]);
            } else {
                if (dbCount('SELECT COUNT(*) FROM event_tickets WHERE booking_id = ? AND checked_in_at IS NOT NULL', [$id])) {
                    // Used tickets stay as they are. Only the others are cancelled, and only they are paid back.
                    $n = dbExecuteAffected("UPDATE event_tickets SET status = 'CANCELLED' WHERE booking_id = ? AND checked_in_at IS NULL AND status NOT IN ('CANCELLED', 'REFUNDED', 'TRANSFERRED')", [$id]);
                    if ($n < 1) throw new RuntimeException('Every ticket of this booking was already used, so it cannot be cancelled.');
                    if ($b['listing_type'] === 'event' && (int) $b['ticket_type_id'] > 0) dbExecute('UPDATE ticket_types SET remaining_quantity = LEAST(total_quantity, remaining_quantity + ?) WHERE id = ?', [$n, $b['ticket_type_id']]);
                    return true;
                }
                giveback_places($b);
                dbExecute("UPDATE event_tickets SET status = 'CANCELLED' WHERE booking_id = ? AND status NOT IN ('REFUNDED', 'TRANSFERRED')", [$id]);
            }
            dbExecute("UPDATE bookings SET booking_status = 'cancelled', cancelled_at = NOW()" . (strtolower((string) $b['payment_status']) === 'paid' || $b['payment_gateway'] === 'desk' ? '' : ", payment_status = 'Failed'") . ' WHERE id = ?', [$id]);
            return false;
        });
    $paid = giveback_due($part ? $b : ['booking_status' => 'cancelled'] + $b) > 0;
    if ((string) $b['customer_id'] !== (string) $b['vendor_id']) uthenga_say((string) $b['customer_id'], 'booking', $part ? 'Part of your booking was cancelled' : 'Your booking was cancelled', $b['listing_title'] . '. ' . $why . ($paid ? ' You will get your money back.' : ''), 'dashboard.php');
    uthenga_cache_invalidate();
    $b2 = dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$id]); $due = giveback_due($b2);
    if ((string) $b['vendor_id'] !== '') uthenga_say((string) $b['vendor_id'], 'booking', 'The Uthenga office cancelled a booking', $b['customer_name'] . ', ' . $b['listing_title'] . '. ' . $why . ' The places are back on sale.' . ($b['payment_gateway'] === 'desk' ? ' If they paid you, give it back to them.' : ''), 'vendor/portal.php?tab=bookings');
    logAction('Cancelled Booking', "Booking $id cancelled by the office. $why");
    return ($part ? 'The ones not used yet are cancelled. ' : 'Cancelled. ') . $b['customer_name'] . ($b['payment_gateway'] === 'desk' ? '’s booking was made by the business, so ask them to ring.' : ' has been told.') . ($due > 0 ? ' ' . formatMWK($due) . ' is now due back to them.' : '');
}

/** Puts the places of an event booking back on sale, without counting tickets that were cancelled one by one before. */
function giveback_places(array $b): void
{
    $many = max(0, (int) $b['quantity'] - giveback_gone($b)); $x = giveback_details($b); $type = (int) ($b['ticket_type_id'] ?: ($x['ticket_type_id'] ?? 0));
    if ($b['listing_type'] !== 'event' || $many < 1) return; // tour places are counted from the bookings themselves
    if ($type > 0) { dbExecute('UPDATE ticket_types SET remaining_quantity = LEAST(total_quantity, remaining_quantity + ?) WHERE id = ? AND listing_id = ?', [$many, $type, $b['listing_id']]); return; }
    $meta = json_decode((string) (dbQueryOne('SELECT meta FROM listings WHERE id = ?', [$b['listing_id']])['meta'] ?? ''), true); if (!is_array($meta)) return;
    $key = strtoupper((string) ($x['ticket_type'] ?? 'Standard')) === 'VIP' ? 'vipAvailable' : 'standardAvailable'; $meta[$key] = (int) ($meta[$key] ?? 0) + $many;
    dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $b['listing_id']]);
}
