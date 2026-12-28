<?php
/**
 * Everything a customer has booked, in one shape: events, tours, stays, bus
 * seats and taxi rides. The dashboard, the bookings page and the ticket page
 * all read from here so a booking never shows two different states.
 */

require_once __DIR__ . '/ride_requests.php';

/** The day a booking is for, or null when it has none. */
function uthenga_booking_dates(array $booking, array $meta): array
{
    $details = is_array($booking['details'] ?? null) ? $booking['details'] : (json_decode((string) ($booking['details'] ?? '{}'), true) ?: []);
    $day = static function ($value): ?string {
        $time = is_string($value) && $value !== '' ? strtotime($value) : false;
        return $time === false ? null : date('Y-m-d', $time);
    };
    return match ($booking['listing_type'] ?? '') {
        'event' => [$day($meta['date'] ?? null), $day($meta['endDate'] ?? $meta['date'] ?? null)],
        'tour' => (static function () use ($day, $details, $meta) {
            $start = $day($details['tour_date'] ?? $details['tourDate'] ?? null);
            $days = max(1, (int) ($meta['durationDays'] ?? 1));
            return [$start, $start ? date('Y-m-d', strtotime($start . ' +' . ($days - 1) . ' days')) : null];
        })(),
        'accommodation' => [$day($details['check_in_date'] ?? $details['checkIn'] ?? null), $day($details['check_out_date'] ?? $details['checkOut'] ?? null)],
        default => [$day($details['travel_date'] ?? $details['pickup_date'] ?? $details['pickup_datetime'] ?? null), $day($details['travel_date'] ?? $details['return_date'] ?? $details['pickup_datetime'] ?? null)],
    };
}

/** @return array{key:string,label:string} */
function uthenga_booking_state(array $booking, ?string $lastDay): array
{
    $status = strtolower((string) ($booking['booking_status'] ?? ''));
    $payment = strtolower((string) ($booking['payment_status'] ?? ''));
    if ($payment === 'refunded') return ['key' => 'closed', 'label' => 'Refunded'];
    if ($status === 'cancelled') return ['key' => 'closed', 'label' => $payment === 'paid' ? 'Cancelled, refund requested' : 'Cancelled'];
    if ($payment === 'failed' || $status === 'expired') return ['key' => 'closed', 'label' => 'Not paid'];
    if ($payment !== 'paid') return ['key' => 'unpaid', 'label' => 'Waiting for payment'];
    if ($status === 'completed' || ($lastDay !== null && $lastDay < uthenga_malawi('Y-m-d'))) return ['key' => 'past', 'label' => 'Completed'];
    return ['key' => 'upcoming', 'label' => 'Confirmed'];
}

/** @return list<array<string,mixed>> newest booking first */
function uthenga_customer_trips(string $userId): array
{
    $trips = [];
    $bookings = dbQuery(
        'SELECT b.*, l.location, l.vendor_name, l.meta AS listing_meta, l.image AS live_image FROM bookings b
         LEFT JOIN listings l ON l.id = b.listing_id WHERE b.customer_id = ? ORDER BY b.created_at DESC LIMIT 300',
        [$userId]
    );
    $bus = [];
    if (uthenga_table_exists('tie_bus_tickets')) {
        foreach (dbQuery(
            'SELECT t.booking_id, d.departure_at, d.arrival_estimate, d.status AS departure_status, COUNT(*) AS seats
             FROM tie_bus_tickets t INNER JOIN bookings b ON b.id = t.booking_id INNER JOIN tie_bus_departures d ON d.id = t.departure_id
             WHERE b.customer_id = ? GROUP BY t.booking_id, d.id', [$userId]
        ) as $row) $bus[$row['booking_id']] = $row;
    }
    foreach ($bookings as $b) {
        $meta = json_decode((string) ($b['listing_meta'] ?? '{}'), true) ?: [];
        $details = json_decode((string) ($b['details'] ?? '{}'), true) ?: [];
        [$from, $to] = uthenga_booking_dates($b, $meta);
        $time = $b['listing_type'] === 'event' ? trim((string) ($meta['time'] ?? '')) : '';
        if (isset($bus[$b['id']])) {
            $departs = $bus[$b['id']]['departure_at'];
            $from = $to = uthenga_local_time($departs, 'Y-m-d');
            $time = 'Leaves ' . uthenga_local_time($departs, 'H:i');
        }
        $state = uthenga_booking_state($b, $to ?? $from);
        $ride = in_array(substr((string) $b['id'], 0, 3), ['AP-', 'CR-'], true) ? UthengaRides::find((string) $b['id']) : null;
        if ($ride && $state['key'] === 'unpaid') $state['label'] = UthengaRides::state($ride, $b) === 'confirmed' ? 'Confirmed, waiting for payment' : 'We are arranging this';
        $count = max(1, (int) ($b['quantity'] ?? $details['quantity'] ?? 1));
        $unit = ['event' => ['ticket', 'tickets'], 'tour' => ['person', 'people'], 'accommodation' => ['room', 'rooms'], 'transport' => ['seat', 'seats']][$b['listing_type']] ?? ['item', 'items'];
        $trips[] = [
            'id' => (string) $b['id'], 'kind' => (string) $b['listing_type'], 'title' => (string) $b['listing_title'],
            'image' => (string) ($b['live_image'] ?: $b['listing_image']), 'place' => (string) ($b['location'] ?? ''), 'provider' => (string) ($b['vendor_name'] ?? ''),
            'from' => $from, 'to' => $to, 'time' => $time, 'state' => $state['key'], 'status' => $state['label'],
            'quantity' => $count, 'quantity_label' => $ride ? $ride['about'] : $count . ' ' . $unit[$count === 1 ? 0 : 1],
            'option' => (string) ($details['ticket_type'] ?? ''), 'amount' => (float) $b['total_price'], 'paid' => strtolower((string) $b['payment_status']) === 'paid',
            'booked_at' => (string) $b['created_at'], 'url' => BASE_URL . ($ride ? 'ride.php?id=' : 'tickets/ticket.php?id=') . rawurlencode((string) $b['id']),
            'listing_id' => (string) $b['listing_id'],
            'pay_url' => $ride ? ($state['key'] === 'unpaid' && UthengaRides::state($ride, $b) === 'confirmed' ? BASE_URL . 'pay.php?type=' . $ride['kind'] . '&id=' . rawurlencode((string) $b['id']) : '') : ($state['key'] === 'unpaid' && in_array($b['listing_type'], ['event', 'tour', 'accommodation'], true) ? BASE_URL . 'pay.php?type=' . $b['listing_type'] . '&id=' . rawurlencode((string) $b['id']) : ''),
            'cancellable' => in_array($state['key'], ['upcoming', 'unpaid'], true) && $b['listing_type'] !== 'transport',
        ];
    }
    if (uthenga_column_exists('ride_sharing_bookings', 'boarded_at')) {
        foreach (dbQuery('SELECT b.*, t.pickup_location, t.destination, t.departure_datetime, t.driver_name, t.image_url, t.status AS trip_status FROM ride_sharing_bookings b INNER JOIN ride_sharing_trips t ON t.id = b.trip_id WHERE b.passenger_id = ? ORDER BY b.created_at DESC LIMIT 100', [$userId]) as $t) {
            $day = substr((string) $t['departure_datetime'], 0, 10);
            $key = $t['status'] === 'cancelled' ? 'closed' : ($t['boarded_at'] || $t['trip_status'] === 'completed' || strtotime((string) $t['departure_datetime']) < uthenga_malawi_now() - 21600 ? 'past' : 'upcoming');
            $trips[] = [
                'id' => (string) $t['id'], 'kind' => 'taxi', 'title' => $t['pickup_location'] . ' to ' . $t['destination'], 'image' => (string) $t['image_url'],
                'place' => 'With ' . $t['driver_name'], 'provider' => (string) $t['driver_name'], 'from' => $day, 'to' => $day, 'time' => 'Leaves ' . substr((string) $t['departure_datetime'], 11, 5),
                'state' => $key, 'status' => ['closed' => 'Cancelled', 'past' => 'Completed', 'upcoming' => 'Pay the driver'][$key],
                'quantity' => (int) $t['seats_booked'], 'quantity_label' => $t['seats_booked'] . ((int) $t['seats_booked'] === 1 ? ' seat' : ' seats'), 'option' => '', 'amount' => (float) $t['total_price'], 'paid' => false,
                'booked_at' => (string) $t['created_at'], 'url' => BASE_URL . 'mbanda/seat.php?id=' . rawurlencode((string) $t['id']), 'listing_id' => '', 'pay_url' => '', 'cancellable' => false,
            ];
        }
    }
    return $trips;
}

/** Upcoming trips first by date, undated last. */
function uthenga_trips_in_state(array $trips, string $state): array
{
    $found = array_values(array_filter($trips, static fn(array $t): bool => $t['state'] === $state));
    usort($found, static fn(array $a, array $b): int => $state === 'upcoming'
        ? strcmp($a['from'] ?? '9999', $b['from'] ?? '9999') : strcmp($b['from'] ?? $b['booked_at'], $a['from'] ?? $a['booked_at']));
    return $found;
}

/** "Today", "Tomorrow", "In 5 days". */
function uthenga_days_away(?string $date): string
{
    if (!$date) return '';
    $days = (int) (new DateTime('today'))->diff(new DateTime($date))->format('%r%a');
    return $days <= 0 ? ($days === 0 ? 'Today' : 'Happening now') : ($days === 1 ? 'Tomorrow' : 'In ' . $days . ' days');
}

function uthenga_date_range(?string $from, ?string $to): string
{
    if (!$from) return 'Date to be confirmed';
    $start = strtotime($from);
    if (!$to || $to === $from) return date('l j F Y', $start);
    $end = strtotime($to);
    return date(date('Y-m', $start) === date('Y-m', $end) ? 'j' : 'j F', $start) . ' to ' . date('j F Y', $end);
}
