<?php
/**
 * How many are left, counted in one place: tickets, tour places, rooms, bus seats.
 * Every page prints the count with ut_left(); assets/js/availability.js keeps it fresh.
 */

/**
 * @return array{total:int,unit:string,when:string,items:array<string,int>}
 *   items is keyed by ticket type id, room type id or tour date.
 */
function uthenga_places_left(array $listing): array
{
    $id = (string) $listing['id'];
    $kind = (string) ($listing['listing_type'] ?? '');
    $meta = json_decode((string) ($listing['meta'] ?? ''), true) ?: [];
    $items = [];
    if ($kind === 'event') {
        // Tickets held by people who never paid go back on sale after 15 minutes.
        if (class_exists('UthengaPaymentEngine')) UthengaPaymentEngine::sweepStaleEventBookings($id);
        $total = 0;
        foreach (dbQuery('SELECT id, remaining_quantity, (sale_start IS NOT NULL AND sale_start > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) OR (sale_end IS NOT NULL AND sale_end < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS shut FROM ticket_types WHERE listing_id = ? AND is_active = 1', [$id]) as $t) {
            $items[(string) $t['id']] = max(0, (int) $t['remaining_quantity']);
            if (!$t['shut']) $total += $items[(string) $t['id']];
        }
        if (!$items) {
            $fresh = json_decode((string) (dbQueryOne('SELECT meta FROM listings WHERE id = ?', [$id])['meta'] ?? ''), true) ?: $meta;
            foreach (['standard', 'vip'] as $key) if ((float) ($fresh[$key . 'TicketPrice'] ?? 0) > 0) $items[$key] = max(0, (int) ($fresh[$key . 'Available'] ?? 0));
            $total = array_sum($items);
        }
        return ['total' => $total, 'unit' => 'ticket', 'when' => 'left', 'items' => $items];
    }
    if ($kind === 'accommodation') {
        // Tonight: rooms, less those blocked, sold, or held by someone paying right now.
        $units = [];
        $nightly = uthenga_table_exists('tie_accommodation_inventory_nights') && class_exists('UthengaTieFeatureFlags') && UthengaTieFeatureFlags::enabled('accommodation_v2');
        $sql = $nightly
            ? "SELECT r.id, r.sold_by, CASE WHEN n.stay_date IS NULL THEN r.total_rooms WHEN n.closed = 1 THEN 0 ELSE n.capacity_rooms - n.blocked_rooms - n.confirmed_rooms
                 - (SELECT COALESCE(SUM(hn.quantity), 0) FROM tie_accommodation_hold_nights hn JOIN tie_inventory_holds h ON h.id = hn.hold_id WHERE hn.room_type_id = r.id AND hn.stay_date = ? AND hn.status = 'ACTIVE' AND h.expires_at > NOW()) END AS free
               FROM room_types r LEFT JOIN tie_accommodation_inventory_nights n ON n.room_type_id = r.id AND n.stay_date = ? WHERE r.listing_id = ? AND r.is_active = 1"
            : 'SELECT id, sold_by, available_rooms AS free FROM room_types WHERE listing_id = ? AND is_active = 1';
        foreach (dbQuery($sql, $nightly ? [date('Y-m-d'), date('Y-m-d'), $id] : [$id]) as $r) { $items[(string) $r['id']] = max(0, (int) $r['free']); $units[(string) $r['id']] = $r['sold_by']; }
        $sorts = array_unique($units);
        return ['total' => array_sum($items), 'unit' => count($sorts) > 1 ? 'place' : (reset($sorts) ?: 'room'), 'when' => 'free tonight', 'items' => $items, 'units' => $units];
    }
    if ($kind === 'tour') {
        $items = uthenga_tour_places($listing, uthenga_tour_open_dates($listing));
        foreach ($items as $day => $left) if ($left > 0) return ['total' => $left, 'unit' => 'place', 'when' => 'left on ' . date('j F', strtotime($day)), 'items' => $items];
        return ['total' => 0, 'unit' => 'place', 'when' => 'left', 'items' => $items];
    }
    return ['total' => 0, 'unit' => 'seat', 'when' => 'left', 'items' => []];
}

/** Whether there is anything to book here: a tour with days to come, a lodge with rooms on sale, an event with tickets. Full counts as yes. */
function uthenga_opens(array $listing): bool
{
    return !in_array((string) ($listing['listing_type'] ?? ''), ['event', 'accommodation', 'tour'], true) || uthenga_places_left($listing)['items'] !== [];
}

/** What can be booked comes first, in the order given. The rest follow. */
function uthenga_open_first(array $items, bool $only = false): array
{
    $open = $shut = [];
    foreach ($items as $i) if (uthenga_opens($i)) $open[] = $i; else $shut[] = $i;
    return $only ? $open : array_merge($open, $shut);
}

/** Said instead of a count when nothing is on sale. */
function uthenga_shut_words(string $kind): string
{
    return ['tour' => 'No dates open yet', 'accommodation' => 'Rooms not on sale yet', 'event' => 'Tickets not on sale yet'][$kind] ?? 'Not on sale yet';
}

/** Seats left on each bus departure: [departure id => [seat type id => n]]. */
function uthenga_seats_left(array $departureIds): array
{
    if (!$departureIds || !uthenga_table_exists('tie_bus_departure_seats')) return [];
    $left = [];
    $marks = implode(',', array_fill(0, count($departureIds), '?'));
    foreach (dbQuery("SELECT s.departure_id, s.id, IF(d.status = 'scheduled' AND d.departure_at > UTC_TIMESTAMP(), s.remaining_seats, 0) AS n FROM tie_bus_departure_seats s JOIN tie_bus_departures d ON d.id = s.departure_id WHERE s.departure_id IN ($marks)", $departureIds) as $s) {
        $left[(string) $s['departure_id']][(string) $s['id']] = max(0, (int) $s['n']);
    }
    return $left;
}

/** The words for a count, the same in PHP here and in availability.js. */
function uthenga_left_words(int $left, string $unit, string $when = 'left'): string
{
    if ($left < 1) return ['room' => 'Full tonight', 'bed' => 'Full tonight', 'place' => 'Full'][$unit] ?? 'Sold out';
    return number_format($left) . ' ' . $unit . ($left === 1 ? '' : 's') . ' ' . $when;
}

/** A live count. $key is "listing id:part", where part is "total" or an item key; buses use "bus.departure id:part". */
function ut_left(int $left, string $unit, string $key, string $when = 'left'): string
{
    return '<small class="ut-left' . ($left < 1 ? ' is-gone' : ($left <= 5 ? ' is-few' : '')) . '" data-left="' . e($key) . '" data-unit="' . e($unit) . '" data-when="' . e($when) . '">' . e(uthenga_left_words($left, $unit, $when)) . '</small>';
}
