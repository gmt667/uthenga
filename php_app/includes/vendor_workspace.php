<?php
/** Read model for the vendor console. Every figure comes from the vendor's own rows. */
require_once __DIR__ . '/customer_trips.php';

const UTHENGA_KIND_LABELS = ['event' => 'Event', 'accommodation' => 'Stay', 'tour' => 'Tour', 'transport' => 'Bus'];

function vendor_sales_between(string $vendorId, string $from, string $to): array
{
    $row = dbQueryOne(
        "SELECT COALESCE(SUM(b.total_price), 0) AS sales, COUNT(*) AS bookings FROM bookings b INNER JOIN listings l ON l.id = b.listing_id
         WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid' AND b.created_at >= ? AND b.created_at < ?", [$vendorId, $from, $to]
    );
    return ['sales' => (float) $row['sales'], 'bookings' => (int) $row['bookings']];
}

/** @return array<string,float> day => paid sales, every day present */
function vendor_daily_sales(string $vendorId, int $days = 30): array
{
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) $series[date('Y-m-d', strtotime("-{$i} days"))] = 0.0;
    foreach (dbQuery(
        "SELECT DATE(b.created_at) AS day, SUM(b.total_price) AS sales FROM bookings b INNER JOIN listings l ON l.id = b.listing_id
         WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid' AND b.created_at >= ? GROUP BY DATE(b.created_at)", [$vendorId, array_key_first($series)]
    ) as $row) if (isset($series[$row['day']])) $series[$row['day']] = (float) $row['sales'];
    return $series;
}

/** Bookings for this vendor with a service date and a plain state. */
function vendor_bookings(string $vendorId, array $filters = [], int $limit = 500): array
{
    $where = ['l.vendor_id = ?'];
    $params = [$vendorId];
    if (($filters['id'] ?? '') !== '') { $where[] = 'b.id = ?'; $params[] = $filters['id']; }
    if (($filters['kind'] ?? '') !== '') { $where[] = 'b.listing_type = ?'; $params[] = $filters['kind']; }
    if (($filters['q'] ?? '') !== '') {
        $where[] = '(b.id LIKE ? OR b.customer_name LIKE ? OR b.customer_email LIKE ? OR b.listing_title LIKE ?)';
        array_push($params, ...array_fill(0, 4, '%' . addcslashes($filters['q'], '%_\\') . '%'));
    }
    $rows = dbQuery(
        'SELECT b.*, u.phone AS customer_phone, l.meta AS listing_meta FROM bookings b INNER JOIN listings l ON l.id = b.listing_id LEFT JOIN users u ON u.id = b.customer_id
         WHERE ' . implode(' AND ', $where) . ' ORDER BY b.created_at DESC LIMIT ' . $limit, $params
    );
    $departures = [];
    if (uthenga_table_exists('tie_bus_tickets')) {
        foreach (dbQuery('SELECT t.booking_id, MIN(d.departure_at) AS departure_at FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id INNER JOIN listings l ON l.id = d.listing_id WHERE l.vendor_id = ? GROUP BY t.booking_id', [$vendorId]) as $d) $departures[$d['booking_id']] = $d['departure_at'];
    }
    $found = [];
    foreach ($rows as $b) {
        [$from, $to] = uthenga_booking_dates($b, json_decode((string) $b['listing_meta'], true) ?: []);
        if (isset($departures[$b['id']])) $from = $to = uthenga_local_time($departures[$b['id']], 'Y-m-d');
        $state = uthenga_booking_state($b, $to ?? $from);
        if (($filters['state'] ?? '') !== '' && $filters['state'] !== $state['key']) continue;
        $details = json_decode((string) $b['details'], true) ?: [];
        $found[] = ['id' => $b['id'], 'title' => $b['listing_title'], 'kind' => $b['listing_type'], 'customer' => $b['customer_name'], 'email' => $b['customer_email'], 'phone' => (string) $b['customer_phone'],
            'from' => $from, 'to' => $to, 'state' => $state['key'], 'status' => $state['label'], 'people' => max(1, (int) $b['quantity']), 'option' => (string) ($details['ticket_type'] ?? ''),
            'amount' => (float) $b['total_price'], 'commission' => (float) ($b['commission_paid'] ?: $b['commission_amount']), 'notes' => (string) $b['vendor_notes'], 'customer_notes' => (string) $b['customer_notes'], 'created_at' => $b['created_at'], 'listing_id' => $b['listing_id']];
    }
    return $found;
}

/** Who and what is coming, grouped by day: guests arriving, tours leaving, buses departing. */
function vendor_day_sheet(string $vendorId, int $days = 14): array
{
    $last = date('Y-m-d', strtotime("+{$days} days"));
    $sheet = [];
    foreach (vendor_bookings($vendorId, ['state' => 'upcoming']) as $b) {
        if ($b['kind'] === 'transport' || !$b['from'] || $b['from'] > $last) continue;
        $day = max($b['from'], date('Y-m-d'));
        $key = $b['kind'] === 'accommodation' ? $b['id'] : $b['listing_id'];
        $line = $sheet[$day][$key] ?? ['title' => $b['title'], 'time' => '', 'people' => 0, 'note' => '', 'kind' => $b['kind'], 'who' => [], 'href' => 'vendor/portal.php?tab=bookings&q=' . rawurlencode($b['title'])];
        $line['people'] += $b['people'];
        $line['who'][] = $b['customer'];
        $sheet[$day][$key] = $line;
    }
    if (uthenga_table_exists('tie_bus_departures')) {
        foreach (dbQuery(
            "SELECT d.id, d.departure_at, l.title, (SELECT COUNT(*) FROM tie_bus_tickets t WHERE t.departure_id = d.id AND t.status IN ('issued','boarded')) AS sold,
                    (SELECT COALESCE(SUM(s.total_seats), 0) FROM tie_bus_departure_seats s WHERE s.departure_id = d.id) AS seats
             FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id WHERE l.vendor_id = ? AND d.status IN ('scheduled','boarding') AND d.departure_at >= UTC_TIMESTAMP() AND d.departure_at < DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? DAY) ORDER BY d.departure_at LIMIT 60", [$vendorId, $days]
        ) as $d) $sheet[uthenga_local_time($d['departure_at'], 'Y-m-d')][$d['id']] = ['title' => $d['title'], 'time' => uthenga_local_time($d['departure_at'], 'H:i'), 'people' => (int) $d['sold'], 'note' => $d['seats'] > 0 ? 'of ' . (int) $d['seats'] . ' seats' : '', 'kind' => 'transport', 'who' => [], 'href' => 'vendor/trips.php?go=trip&id=' . rawurlencode($d['id'])];
    }
    ksort($sheet);
    return $sheet;
}

function vendor_customers(string $vendorId, string $search = ''): array
{
    $like = '%' . addcslashes($search, '%_\\') . '%';
    return dbQuery(
        "SELECT MAX(b.customer_name) AS name, b.customer_email AS email, MAX(u.phone) AS phone, COUNT(*) AS bookings, SUM(CASE WHEN LOWER(b.payment_status) = 'paid' THEN b.total_price ELSE 0 END) AS spent, MAX(b.created_at) AS last_booking
         FROM bookings b INNER JOIN listings l ON l.id = b.listing_id LEFT JOIN users u ON u.id = b.customer_id
         WHERE l.vendor_id = ? AND (b.customer_name LIKE ? OR b.customer_email LIKE ?) GROUP BY b.customer_email ORDER BY spent DESC, last_booking DESC LIMIT 300", [$vendorId, $like, $like]
    );
}

/** Things only the vendor can fix, most urgent first. */
function vendor_attention(string $vendorId): array
{
    $todo = [];
    if (uthenga_column_exists('vendor_profiles', 'id_number_enc') && dbCount('SELECT COUNT(*) FROM vendor_profiles WHERE vendor_id = ? AND id_number_enc IS NULL', [$vendorId]) > 0) {
        $todo[] = ['Your ID details are missing, so we cannot pay you out yet.', 'Add them', 'vendor/identity.php'];
    }
    foreach (dbQuery('SELECT t.name, t.listing_id, t.remaining_quantity AS left_over, l.title FROM ticket_types t INNER JOIN listings l ON l.id = t.listing_id WHERE l.vendor_id = ? AND l.is_active = 1 AND t.is_active = 1 AND t.total_quantity > 0 AND t.remaining_quantity <= t.total_quantity * 0.1 AND NOT EXISTS (SELECT 1 FROM tie_events_events e WHERE e.listing_id = l.id AND COALESCE(e.end_date, e.start_date) < CURDATE()) LIMIT 3', [$vendorId]) as $t) {
        $todo[] = [(int) $t['left_over'] === 0 ? "{$t['name']} tickets for {$t['title']} are sold out." : "Only {$t['left_over']} {$t['name']} tickets left for {$t['title']}.", 'Change tickets', 'vendor/events.php?go=edit&id=' . rawurlencode($t['listing_id']) . '#tickets'];
    }
    if (uthenga_table_exists('tie_events_events')) foreach (dbQuery("SELECT e.id, e.title FROM tie_events_events e WHERE e.vendor_id = ? AND e.status = 'DRAFT' ORDER BY e.updated_at DESC LIMIT 2", [$vendorId]) as $d) $todo[] = [$d['title'] . ' is not on sale yet.', 'Finish it', 'vendor/events.php?go=edit&id=' . rawurlencode($d['id'])];
    foreach (dbQuery("SELECT * FROM listings WHERE vendor_id = ? AND listing_type = 'tour' AND is_active = 1", [$vendorId]) as $tour) {
        if (!uthenga_tour_open_dates($tour)) $todo[] = ["{$tour['title']} has no future dates, so nobody can book it.", 'Add dates', 'vendor/tours-control-center.php?tour=' . rawurlencode($tour['id'])];
    }
    if (uthenga_table_exists('tie_bus_timetable')) {
        require_once __DIR__ . '/trips.php';
        $late = dbQuery("SELECT d.id, d.departure_at, l.title FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id WHERE l.vendor_id = ? AND d.status IN ('scheduled', 'boarding') AND d.departure_at BETWEEN DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 HOUR) AND DATE_SUB(UTC_TIMESTAMP(), INTERVAL 20 MINUTE) ORDER BY d.departure_at LIMIT 2", [$vendorId]);
        foreach ($late as $d) $todo[] = ['Has the ' . uthenga_local_time($d['departure_at'], 'H:i') . ' to ' . preg_replace('/^.* to /', '', $d['title']) . ' left?', 'Open it', 'vendor/trips.php?go=trip&id=' . rawurlencode($d['id'])];
        $bare = dbQuery("SELECT d.id, d.departure_at, l.title FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id WHERE l.vendor_id = ? AND d.status = 'scheduled' AND d.vehicle_id IS NULL AND d.departure_at > UTC_TIMESTAMP() ORDER BY d.departure_at LIMIT 2", [$vendorId]);
        foreach ($bare as $d) $todo[] = [$d['title'] . ', ' . uthenga_local_time($d['departure_at'], 'j M, H:i') . ', has no bus, so it is not on sale.', 'Choose a bus', 'vendor/trips.php?go=trip&id=' . rawurlencode($d['id'])];
        foreach (array_slice(trip_papers_due($vendorId), 0, 3) as [$what, $day, $over]) $todo[] = [$what . ($over ? ' ended on ' : ' ends on ') . date('j M Y', strtotime($day)) . '.', 'Change the date', 'vendor/trips.php?go=fleet'];
    }
    if (uthenga_table_exists('tie_msg_conversations')) {
        $unread = dbCount("SELECT COALESCE(SUM(unread_count), 0) FROM tie_msg_conversations WHERE vendor_id = ? AND status IN ('OPEN','PENDING')", [$vendorId]);
        if ($unread > 0) $todo[] = [$unread . ($unread === 1 ? ' message is' : ' messages are') . ' waiting for an answer.', 'Open messages', 'vendor/events-control-center.php#messages'];
    }
    if (uthenga_table_exists('uthenga_vendor_payment_profiles') && dbCount('SELECT COUNT(*) FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) === 0) {
        $todo[] = ['We do not know where to send your money yet.', 'Add payout details', 'vendor/payment-settings.php'];
    }
    if (dbCount('SELECT COUNT(*) FROM listings WHERE vendor_id = ?', [$vendorId]) === 0) $todo[] = ['You have nothing for sale yet.', 'Add your first listing', 'vendor/tickets.php'];
    return $todo;
}

/** Column chart of daily sales. Colour carries nothing on its own; every bar has a title. */
function vendor_sales_chart(array $series): string
{
    $max = max($series) ?: 1.0;
    $html = '';
    foreach ($series as $day => $value) {
        $label = date('j M', strtotime($day)) . ': ' . formatMWK($value);
        $html .= '<li title="' . e($label) . '"><i style="height:' . ($value > 0 ? max(2, round($value / $max * 100, 1)) : 0) . '%"></i><span class="sr-only">' . e($label) . '</span></li>';
    }
    $keys = array_keys($series);
    return '<figure class="vw-chart"><figcaption><span>Highest day ' . formatMWK(max($series)) . '</span></figcaption><ol>' . $html . '</ol><p><span>' . date('j M', strtotime($keys[0])) . '</span><span>Today</span></p></figure>';
}
