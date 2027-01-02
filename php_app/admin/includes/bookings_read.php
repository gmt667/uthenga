<?php
/** Bookings in the words the office needs: who, what, which day, and where the money is. */
require_once __DIR__ . '/../../includes/giveback.php';

const OFFICE_KINDS = ['event' => 'Event', 'accommodation' => 'Stay', 'tour' => 'Tour', 'transport' => 'Bus or taxi'];

/** Adds day, money, key and state to each booking. */
function office_bookings(array $rows): array
{
    if (!$rows) return [];
    $in = static fn(array $ids): string => implode(',', array_fill(0, count($ids), '?'));
    $events = array_values(array_unique(array_column(array_filter($rows, static fn(array $b): bool => $b['listing_type'] === 'event'), 'listing_id'))); $dates = [];
    if ($events) foreach (dbQuery('SELECT id, meta FROM listings WHERE id IN (' . $in($events) . ')', $events) as $l) { $m = json_decode((string) $l['meta'], true) ?: []; $dates[$l['id']] = [(string) ($m['date'] ?? ''), (string) ($m['time'] ?? '')]; }
    $trips = array_values(array_unique(array_filter(array_map(static fn(array $b): string => (string) (giveback_details($b)['departure_id'] ?? ''), $rows)))); $leaves = [];
    if ($trips) foreach (dbQuery('SELECT id, departure_at FROM tie_bus_departures WHERE id IN (' . $in($trips) . ')', $trips) as $d) $leaves[$d['id']] = (string) $d['departure_at'];
    $day = static fn(string $d): string => strtotime($d) ? date('D j M Y', strtotime($d)) : '';
    foreach ($rows as &$b) {
        $x = giveback_details($b); $pay = strtolower((string) $b['payment_status']); $st = strtolower((string) $b['booking_status']); $gate = (string) $b['payment_gateway'];
        $b['ride'] = preg_match('/^(AP|CR)-/', (string) $b['id']) === 1;
        $b['day'] = match (true) {
            $b['listing_type'] === 'event' => $day($dates[$b['listing_id']][0] ?? '') . (($dates[$b['listing_id']][1] ?? '') !== '' ? ', ' . substr($dates[$b['listing_id']][1], 0, 5) : ''),
            $b['listing_type'] === 'tour' => $day((string) ($x['tour_date'] ?? $x['tourDate'] ?? '')),
            !empty($x['check_in_date']) => $day($x['check_in_date']) . ' to ' . $day((string) ($x['check_out_date'] ?? '')),
            isset($leaves[$x['departure_id'] ?? '']) => uthenga_local_time($leaves[$x['departure_id']], 'D j M Y, H:i'),
            default => $day((string) ($x['pickup_datetime'] ?? $x['pickup_date'] ?? $x['travel_date'] ?? '')),
        };
        $b['due'] = giveback_due($b); $sent = giveback_sent($b); $b['sent'] = $pay === 'refunded' ? giveback_paid($b) : $sent;
        $b['by_hand'] = $gate === 'desk' || $gate === 'Complimentary' || in_array($x['source'] ?? '', ['PHONE', 'FRONT_DESK', 'WALK_IN'], true);
        [$b['key'], $b['money']] = match (true) {
            $b['due'] > 0 => ['unpaid', formatMWK($b['due']) . ' to give back'],
            $pay === 'refunded' => ['closed', 'Money given back'],
            $gate === 'Complimentary' => ['past', 'Guest, nothing to pay'],
            (float) $b['total_price'] <= 0 && $sent <= 0 => ['past', 'Free'],
            $b['by_hand'] => !empty($x['desk']['paid']) ? ['past', 'Paid to the business'] : ['upcoming', 'Pays the business'],
            $pay === 'paid' => ['upcoming', $gate === 'Sample' ? 'Sample, no real money' : ($sent > 0 ? 'Paid, part given back' : 'Paid on Uthenga')],
            $pay === 'failed' || $st === 'cancelled' => ['closed', 'Did not pay'],
            default => ['unpaid', 'Not paid yet'],
        };
        $b['state'] = ['cancelled' => 'Cancelled', 'completed' => 'Done', 'confirmed' => 'Booked', 'pending' => $b['ride'] ? 'Waiting for an answer' : 'Waiting for payment', 'pending_payment' => 'Waiting for payment'][$st] ?? ucfirst(str_replace('_', ' ', $st));
    }
    return $rows;
}

/** The tickets, seats or rooms of one booking. @return list<array{0:string,1:string,2:string}> name, phone, what happened */
function office_tickets(array $b): array
{
    if ($b['listing_type'] === 'transport') return array_map(static fn(array $t): array => [(string) $t['passenger_name'] . ($t['seat_label'] ? ', seat ' . $t['seat_label'] : ''), (string) $t['passenger_phone'], ['issued' => 'Not boarded yet', 'boarded' => 'Boarded', 'cancelled' => 'Cancelled', 'no_show' => 'Did not come'][$t['status']] ?? $t['status'], (string) $t['id']], dbQuery('SELECT * FROM tie_bus_tickets WHERE booking_id = ? ORDER BY passenger_name', [$b['id']]));
    if ($b['listing_type'] === 'accommodation') return array_map(static fn(array $r): array => [(string) $r['guest_name'] . ', ' . $r['rooms'], (string) $r['guest_phone'], ['CHECKED_IN' => 'Here now', 'CHECKED_OUT' => 'Left', 'NO_SHOW' => 'Did not come', 'CANCELLED' => 'Cancelled', 'EXPIRED' => 'Did not pay in time', 'HOLD_PENDING' => 'Paying now', 'CONFIRMED' => 'Not checked in yet'][$r['status']] ?? 'Waiting', (string) $r['reservation_code']],
        dbQuery("SELECT r.*, COALESCE(GROUP_CONCAT(DISTINCT t.room_name SEPARATOR ', '), 'room') AS rooms FROM tie_accommodation_reservations r LEFT JOIN tie_accommodation_reservation_rooms l ON l.reservation_id = r.id LEFT JOIN room_types t ON t.id = l.room_type_id WHERE r.booking_id = ? GROUP BY r.id", [$b['id']]));
    return array_map(static fn(array $t): array => [(string) $t['holder_name'] . ($t['kind'] ? ', ' . $t['kind'] : ''), (string) $t['holder_phone'], in_array($t['status'], ['CANCELLED', 'REFUNDED'], true) ? 'Cancelled' : ($t['checked_in_at'] ? 'Used ' . uthenga_local_time((string) $t['checked_in_at'], 'j M, H:i') : 'Not used yet'), (string) $t['id']],
        dbQuery('SELECT t.*, k.name AS kind FROM event_tickets t LEFT JOIN ticket_types k ON k.id = t.ticket_type_id WHERE t.booking_id = ? ORDER BY t.holder_name', [$b['id']]));
}
