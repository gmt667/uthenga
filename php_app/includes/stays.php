<?php
/**
 * Everything a lodge or hotel owner does, in one place: guests, rooms, prices and the page customers see.
 * vendor/stays.php and the first screen use it; the older console and the ticket scanner call the same functions.
 * A problem the owner can put right is thrown as a RuntimeException in words made for them.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/tie/Accommodation.php';
require_once __DIR__ . '/stay_setup.php';
require_once __DIR__ . '/tell.php';
require_once __DIR__ . '/image_upload.php';

const STAY_KINDS = ['LODGE' => 'Lodge or cottages', 'HOTEL' => 'Hotel', 'RESORT' => 'Resort', 'GUESTHOUSE' => 'Guest house', 'HOSTEL' => 'Hostel or backpackers', 'CAMP' => 'Camp or campsite', 'SERVICED_APARTMENT' => 'Apartment or whole house'];
/** What a place can have. The keys are the ones the older console knows. */
const STAY_HAS = [
    'WIFI' => 'Wi-Fi', 'PARKING' => 'Parking', 'RESTAURANT' => 'Restaurant', 'BAR' => 'Bar', 'BREAKFAST' => 'Breakfast', 'SWIMMING_POOL' => 'Swimming pool', 'BEACH' => 'Beach', 'GARDEN' => 'Garden',
    'HOT_WATER' => 'Hot water', 'BACKUP_POWER' => 'Power during blackouts', 'AIR_CONDITIONING' => 'Air conditioning', 'TV' => 'TV', 'LAUNDRY' => 'Laundry', 'ROOM_SERVICE' => 'Room service',
    'CONFERENCE_ROOM' => 'Conference room', 'AIRPORT_TRANSFER' => 'Airport transfer', 'RECEPTION_24_7' => 'Reception open all night', 'GYM' => 'Gym', 'SPA' => 'Spa', 'SAFE' => 'Safe', 'MINI_FRIDGE' => 'Fridge', 'WORKSPACE' => 'Desk to work at',
];
const STAY_ROOM_HAS = ['Own bathroom', 'Hot shower', 'Mosquito net', 'Breakfast', 'Wi-Fi', 'Fan', 'Air conditioning', 'TV', 'Fridge', 'Lake view', 'Balcony', 'Kitchen'];
const STAY_PAID_BY = ['Cash', 'Airtel Money', 'TNM Mpamba', 'Bank transfer', 'Card machine'];
const STAY_PHOTOS = 12;

/** The service keeps its reasons in details; "The request is invalid." helps nobody. */
function stay_words(Throwable $problem): string
{
    if ($problem instanceof UthengaTieException) {
        $fields = (array) ($problem->details()['fields'] ?? []);
        foreach ($fields as $line) if (is_string($line) && $line !== '') return $line;
    }
    return $problem->getMessage();
}

function stay_log(string $propertyId, string $by, string $what, string $type, string $id, ?array $before = null, ?array $after = null): void
{
    try {
        dbExecute('INSERT INTO tie_accommodation_audit_events (property_id, actor_id, action_key, entity_type, entity_id, correlation_id, before_state, after_state) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$propertyId, $by, $what, $type, mb_substr($id, 0, 64), 'desk-' . bin2hex(random_bytes(6)), $before === null ? null : json_encode($before), $after === null ? null : json_encode($after)]);
    } catch (PDOException $e) { error_log('[Stays] ' . $e->getMessage()); }
}

function stay_day(string $day, string $what): string
{
    $at = DateTimeImmutable::createFromFormat('!Y-m-d', trim($day));
    if (!$at || $at->format('Y-m-d') !== trim($day)) throw new RuntimeException('Choose the ' . $what . '.');
    return trim($day);
}

function stay_money($typed, string $what): float
{
    $typed = str_replace([',', ' ', 'MK', 'mk'], '', (string) $typed);
    if (!is_numeric($typed) || (float) $typed <= 0 || (float) $typed > 100000000) throw new RuntimeException('Enter ' . $what . ' in kwacha, as a number above zero.');
    return round((float) $typed, 2);
}

/** "bed" in a dorm, "room" anywhere else, for one or more. */
function stay_unit(array $room, int $n = 1): string
{
    return (($room['sold_by'] ?? 'room') === 'bed' ? 'bed' : 'room') . ($n === 1 ? '' : 's');
}

/** What the place has altogether: "6 rooms and 2 dorms with 16 beds". */
function stay_size(array $rooms): string
{
    $n = $dorms = $beds = 0;
    foreach ($rooms as $r) if (($r['sold_by'] ?? 'room') === 'bed') { $dorms += (int) $r['dorms']; $beds += (int) $r['total_rooms']; } else $n += (int) $r['total_rooms'];
    return implode(' and ', array_filter([$n ? $n . ($n === 1 ? ' room' : ' rooms') : '', $dorms ? $dorms . ($dorms === 1 ? ' dorm' : ' dorms') . ' with ' . $beds . ' beds' : '']));
}

/** One kind of room in words: how many, how big, and for whom. */
function stay_about_room(array $r): string
{
    if (($r['sold_by'] ?? 'room') !== 'bed') return 'You have ' . (int) $r['total_rooms'] . '. Each sleeps ' . (int) $r['max_occupancy'] . '.';
    return (int) $r['dorms'] . ((int) $r['dorms'] === 1 ? ' dorm with ' : ' dorms with ') . (int) $r['beds_each'] . ' beds' . ((int) $r['dorms'] === 1 ? '' : ' each, ' . (int) $r['total_rooms'] . ' beds in all') . '.' . (['women' => ' Women only.', 'men' => ' Men only.'][$r['sleeps_who']] ?? '');
}

/** What a booking is for: "2 beds in Girls dorm", "2 × Double room", "Double room". */
function stay_line(array $b): string
{
    $n = (int) $b['quantity'];
    if (($b['sold_by'] ?? '') === 'bed') return $n . ($n === 1 ? ' bed' : ' beds') . ' in ' . $b['rooms'];
    return ($n > 1 ? $n . ' × ' : '') . $b['rooms'];
}

/** Runs $work so that it happens completely or not at all. */
function stay_once(callable $work)
{
    global $pdo;
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try { $out = $work(); if ($own) $pdo->commit(); return $out; }
    catch (Throwable $problem) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $problem; }
}

/* ── What there is ───────────────────────────────────────────────────────── */

/** The owner's places. A listing that was never set up gets its record here, so it can be managed like the others. */
function stay_places(string $vendorId): array
{
    uthenga_prepare_stays(['vendor_id' => $vendorId]);
    foreach (dbQuery("SELECT l.* FROM listings l LEFT JOIN tie_accommodation_properties p ON p.listing_id = l.id WHERE l.vendor_id = ? AND l.listing_type = 'accommodation' AND p.id IS NULL", [$vendorId]) as $l) {
        dbExecute("INSERT IGNORE INTO tie_accommodation_properties (id, vendor_id, listing_id, name, property_type, description, address, city, image_url, status) VALUES (UUID(), ?, ?, ?, 'LODGE', ?, ?, ?, ?, ?)",
            [$vendorId, $l['id'], mb_substr((string) $l['title'], 0, 180), $l['description'], mb_substr((string) $l['location'], 0, 255), mb_substr(trim((string) strrchr(',' . $l['location'], ','), ', '), 0, 120), mb_substr((string) $l['image'], 0, 500), $l['is_active'] ? 'ACTIVE' : 'PRIVATE_DRAFT']);
    }
    $places = dbQuery("SELECT p.*, l.title, l.location, l.image, l.gallery, l.meta, l.is_active, f.latitude, f.longitude, f.amenities AS has, f.guest_policy, (SELECT COUNT(*) FROM room_types r WHERE r.property_id = p.id AND r.is_active = 1) AS kinds
        FROM tie_accommodation_properties p INNER JOIN listings l ON l.id = p.listing_id LEFT JOIN tie_accommodation_property_profiles f ON f.property_id = p.id WHERE p.vendor_id = ? AND p.status <> 'ARCHIVED' ORDER BY p.name", [$vendorId]);
    foreach ($places as $p) uthenga_match_doors((string) $p['id']);
    return $places;
}

/** Kinds of room with the price customers pay on an ordinary night. */
function stay_rooms(string $propertyId, bool $all = false): array
{
    return dbQuery('SELECT r.*, COALESCE((SELECT p.base_rate FROM tie_accommodation_rate_plans p WHERE p.room_type_id = r.id AND p.property_id = r.property_id AND p.is_active = 1 ORDER BY p.created_at, p.id LIMIT 1), r.price_per_night) AS price FROM room_types r WHERE r.property_id = ?' . ($all ? '' : ' AND r.is_active = 1') . ' ORDER BY r.is_active DESC, r.sort_order, r.id', [$propertyId]);
}

/** For each kind of room and each night: rooms free, price, and whether selling is stopped. */
function stay_nights(string $propertyId, string $from, int $days): array
{
    $out = []; $rooms = stay_rooms($propertyId);
    $to = date('Y-m-d', strtotime($from . ' +' . $days . ' days'));
    $known = [];
    foreach (dbQuery('SELECT * FROM tie_accommodation_inventory_nights WHERE property_id = ? AND stay_date >= ? AND stay_date < ?', [$propertyId, $from, $to]) as $n) $known[$n['room_type_id']][$n['stay_date']] = $n;
    foreach ($rooms as $r) for ($i = 0; $i < $days; $i++) {
        $day = date('Y-m-d', strtotime("$from +$i days")); $n = $known[$r['id']][$day] ?? null;
        $out[$r['id']][$day] = [
            'free' => $n ? max(0, (int) $n['capacity_rooms'] - (int) $n['blocked_rooms'] - (int) $n['held_rooms'] - (int) $n['confirmed_rooms']) : (int) $r['total_rooms'],
            'price' => $n && $n['rate_override'] !== null ? (float) $n['rate_override'] : (float) $r['price'], 'own' => $n && $n['rate_override'] !== null, 'closed' => $n && (int) $n['closed'] === 1, 'total' => (int) $r['total_rooms'],
        ];
    }
    return $out;
}

/** What these nights cost and how many rooms are free for all of them. */
function stay_price(string $propertyId, int $roomId, string $in, string $out): array
{
    $nights = (int) round((strtotime($out) - strtotime($in)) / 86400);
    if ($nights < 1) throw new RuntimeException('The leaving day must be after the arriving day.');
    if ($nights > 90) throw new RuntimeException('A stay can be up to 90 nights.');
    $days = stay_nights($propertyId, $in, $nights)[$roomId] ?? throw new RuntimeException('Choose one of your rooms.');
    $free = min(array_column($days, 'free')); $shut = null;
    foreach ($days as $day => $n) if ($n['closed'] || $n['free'] < 1) { $shut = $day; break; }
    return ['nights' => $nights, 'total' => array_sum(array_column($days, 'price')), 'free' => $shut !== null ? 0 : $free, 'full_on' => $shut];
}

/** Every actual room, who is in it, and what it needs. */
function stay_doors(string $propertyId): array
{
    $today = uthenga_malawi('Y-m-d');
    $rows = dbQuery("SELECT u.*, r.room_name, r.sold_by, s.id AS stay_id, s.guest_name, s.check_out_date, b.id AS block_id, b.start_date, b.end_date,
            (SELECT t.note FROM tie_accommodation_unit_tasks t WHERE t.unit_id = u.id AND t.task_kind = 'MAINTENANCE' AND t.status IN ('OPEN', 'IN_PROGRESS') ORDER BY t.created_at DESC LIMIT 1) AS why
        FROM tie_accommodation_units u INNER JOIN room_types r ON r.id = u.room_type_id
        LEFT JOIN tie_accommodation_assignments a ON a.unit_id = u.id AND a.released_at IS NULL LEFT JOIN tie_accommodation_reservations s ON s.id = a.reservation_id AND s.status = 'CHECKED_IN'
        LEFT JOIN tie_accommodation_unit_blocks b ON b.unit_id = u.id AND b.status = 'ACTIVE'
        WHERE u.property_id = ? AND u.is_active = 1 AND r.is_active = 1 ORDER BY r.sort_order, r.id, LENGTH(u.unit_code), u.unit_code", [$propertyId]);
    $out = [];
    foreach ($rows as $u) {
        if (isset($out[$u['id']])) continue;
        $shut = $u['block_id'] && $u['start_date'] <= $today;
        $out[$u['id']] = $u + ['state' => $u['stay_id'] ? 'guest' : ($shut || in_array($u['operational_status'], ['MAINTENANCE', 'OUT_OF_SERVICE'], true) ? 'shut' : ($u['operational_status'] === 'CLEAN_READY' ? 'ready' : 'dirty'))];
    }
    return array_values($out);
}

/** Guests, with where each one has got to. $one is a single booking by its id. */
function stay_bookings(array $places, string $group = '', string $find = '', string $one = ''): array
{
    if (!$places) return [];
    $ids = array_column($places, 'id'); $names = array_column($places, 'name', 'id');
    $where = ['r.property_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')']; $args = $ids;
    $today = uthenga_malawi('Y-m-d');
    $groups = ['coming' => "r.status IN ('HOLD_PENDING', 'PENDING_APPROVAL', 'CONFIRMED')", 'here' => "r.status = 'CHECKED_IN'", 'left' => "r.status = 'CHECKED_OUT'", 'off' => "r.status IN ('CANCELLED', 'NO_SHOW', 'EXPIRED')"];
    if ($one !== '') { $where[] = 'r.id = ?'; $args[] = $one; }
    elseif ($find !== '') { $where[] = '(r.guest_name LIKE ? OR r.guest_phone LIKE ? OR r.guest_email LIKE ? OR r.reservation_code LIKE ? OR r.booking_id LIKE ?)'; array_push($args, ...array_fill(0, 5, '%' . addcslashes($find, '%_\\') . '%')); }
    elseif (isset($groups[$group])) $where[] = $groups[$group];
    $rows = dbQuery("SELECT r.*, GROUP_CONCAT(DISTINCT t.room_name SEPARATOR ', ') AS rooms, COALESCE(SUM(l.quantity), 1) AS quantity, MAX(l.room_type_id) AS room_type_id, MAX(IF(t.sold_by = 'bed', 'bed', '')) AS sold_by,
            (SELECT GROUP_CONCAT(u.unit_code ORDER BY u.unit_code SEPARATOR ', ') FROM tie_accommodation_assignments a INNER JOIN tie_accommodation_units u ON u.id = a.unit_id WHERE a.reservation_id = r.id AND a.released_at IS NULL) AS doors,
            (SELECT b.customer_id FROM bookings b WHERE b.id = r.booking_id) AS customer_id
        FROM tie_accommodation_reservations r LEFT JOIN tie_accommodation_reservation_rooms l ON l.reservation_id = r.id LEFT JOIN room_types t ON t.id = l.room_type_id
        WHERE " . implode(' AND ', $where) . ' GROUP BY r.id ORDER BY ' . ($group === 'coming' || $group === 'here' ? 'r.check_in_date, r.guest_name' : 'r.check_in_date DESC') . ' LIMIT 300', $args);
    foreach ($rows as &$r) {
        $late = $r['status'] === 'CONFIRMED' && $r['check_in_date'] < $today;
        [$r['key'], $r['say']] = match ($r['status']) {
            'HOLD_PENDING', 'DRAFT' => ['unpaid', 'Paying now'], 'PENDING_APPROVAL' => ['unpaid', 'Waiting for your yes'],
            'CONFIRMED' => $late ? ['unpaid', $r['check_out_date'] <= $today ? 'Never checked in' : 'Late'] : ['upcoming', $r['check_in_date'] === $today ? 'Arrives today' : 'Booked'],
            'CHECKED_IN' => $r['check_out_date'] < $today ? ['unpaid', 'Should have left'] : ['upcoming', $r['check_out_date'] === $today ? 'Leaves today' : 'Here now'],
            'CHECKED_OUT' => ['past', 'Left'], 'NO_SHOW' => ['closed', 'Did not come'], default => ['closed', 'Cancelled'],
        };
        $r['place'] = $names[$r['property_id']] ?? '';
        $r['nights'] = max(1, (int) round((strtotime($r['check_out_date']) - strtotime($r['check_in_date'])) / 86400));
        $r['online'] = $r['source'] === 'UTHENGA';
    }
    return $rows;
}

/** Everyone who has stayed or will, however they booked. The same phone or email is one person. */
function stay_guests(array $places, string $find = ''): array
{
    if (!$places) return [];
    $ids = array_column($places, 'id'); $like = '%' . addcslashes($find, '%_\\') . '%';
    return dbQuery("SELECT MAX(r.guest_name) AS name, MAX(r.guest_phone) AS phone, MAX(r.guest_email) AS email, COUNT(*) AS stays, SUM(DATEDIFF(r.check_out_date, r.check_in_date)) AS nights, SUM(r.amount_paid) AS paid, MAX(r.check_in_date) AS last, MAX(r.reservation_code) AS code
        FROM tie_accommodation_reservations r WHERE r.property_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") AND r.status IN ('CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT') AND (r.guest_name LIKE ? OR r.guest_phone LIKE ? OR r.guest_email LIKE ?)
        GROUP BY COALESCE(NULLIF(RIGHT(REGEXP_REPLACE(r.guest_phone, '[^0-9]', ''), 9), ''), NULLIF(LOWER(r.guest_email), ''), CONCAT(r.guest_name, r.id)) ORDER BY last DESC LIMIT 300", [...$ids, $like, $like, $like]);
}

/* ── Guests ──────────────────────────────────────────────────────────────── */

/** A guest who rang or walked in. Takes real rooms off sale, so nobody can book them online. Returns the booking's id. */
function stay_book(string $propertyId, string $by, array $in): string
{
    global $pdo;
    $name = mb_substr(trim((string) ($in['guest_name'] ?? '')), 0, 120);
    if ($name === '') throw new RuntimeException('Enter the guest’s name.');
    $phone = mb_substr(trim((string) ($in['guest_phone'] ?? '')), 0, 60); $email = trim((string) ($in['guest_email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('That email address is not complete.');
    $from = stay_day((string) ($in['check_in'] ?? ''), 'arriving day'); $to = stay_day((string) ($in['check_out'] ?? ''), 'leaving day');
    if ($from < uthenga_malawi('Y-m-d')) throw new RuntimeException('The arriving day has passed. Choose today or later.');
    $many = max(1, (int) ($in['quantity'] ?? 1)); $people = max(1, (int) ($in['adults'] ?? 1));
    $room = null; foreach (stay_rooms($propertyId) as $r) if ((int) $r['id'] === (int) ($in['room'] ?? 0)) $room = $r;
    if (!$room) throw new RuntimeException('Choose which room.');
    if ($room['sold_by'] === 'bed') $many = $people = max($many, $people); // everyone has a bed
    if ($people > $many * (int) $room['max_occupancy']) throw new RuntimeException($room['room_name'] . ' sleeps ' . $room['max_occupancy'] . '. Choose more rooms or a bigger one.');
    $price = stay_price($propertyId, (int) $room['id'], $from, $to);
    if ($price['free'] < $many) throw new RuntimeException($price['full_on'] ? $room['room_name'] . ' is full on ' . date('l j F', strtotime($price['full_on'])) . '. Choose another room or other days.' : 'Only ' . $price['free'] . ' ' . stay_unit($room, $price['free']) . ' in ' . $room['room_name'] . ' ' . ($price['free'] === 1 ? 'is' : 'are') . ' free for all those nights.');
    $plan = dbQueryOne('SELECT id FROM tie_accommodation_rate_plans WHERE room_type_id = ? AND property_id = ? AND is_active = 1 ORDER BY created_at, id LIMIT 1', [$room['id'], $propertyId]);
    if (!$plan) throw new RuntimeException('Set a price for ' . $room['room_name'] . ' first.');
    try {
        $made = (new UthengaAccommodationService($pdo))->createManualReservation($propertyId, $by, ['room_type_id' => (int) $room['id'], 'rate_plan_id' => $plan['id'], 'quantity' => $many, 'check_in_date' => $from, 'check_out_date' => $to,
            'guest_name' => $name, 'guest_phone' => $phone, 'guest_email' => $email, 'adults' => $people, 'children' => 0, 'source' => ($in['source'] ?? '') === 'WALK_IN' ? 'WALK_IN' : 'FRONT_DESK'], 'desk-' . bin2hex(random_bytes(6)), 'desk-' . bin2hex(random_bytes(12)));
    } catch (UthengaTieException $problem) { throw new RuntimeException(stay_words($problem)); }
    return (string) $made['id'];
}

function stay_mine(string $propertyId, string $id): array
{
    return dbQueryOne('SELECT * FROM tie_accommodation_reservations WHERE id = ? AND property_id = ? FOR UPDATE', [$id, $propertyId]) ?: throw new RuntimeException('That booking is not at this place.');
}

/** Gives the guest a clean room and the key. $door picks one; otherwise the first ready one. Returns the room names. */
function stay_check_in(string $propertyId, string $id, string $by, string $door = '', bool $scanned = false): string
{
    return stay_once(static function () use ($propertyId, $id, $by, $door, $scanned): string {
        $today = uthenga_malawi('Y-m-d'); $r = stay_mine($propertyId, $id);
        if ($r['status'] === 'CHECKED_IN') throw new RuntimeException($r['guest_name'] . ' is already checked in.');
        if ($r['status'] !== 'CONFIRMED') throw new RuntimeException('Only a confirmed booking can be checked in.');
        if ($r['check_in_date'] > $today) throw new RuntimeException('This stay starts on ' . date('l j F', strtotime($r['check_in_date'])) . '. If the guest is early, change the dates first.');
        if ($r['check_out_date'] <= $today) throw new RuntimeException('This stay was to end on ' . date('l j F', strtotime($r['check_out_date'])) . '. Change the dates first if the guest is here now.');
        $given = [];
        foreach (dbQuery('SELECT l.room_type_id, l.quantity, t.room_name FROM tie_accommodation_reservation_rooms l INNER JOIN room_types t ON t.id = l.room_type_id WHERE l.reservation_id = ?', [$id]) as $line) {
            $ready = dbQuery("SELECT u.id, u.unit_code FROM tie_accommodation_units u WHERE u.property_id = ? AND u.room_type_id = ? AND u.operational_status = 'CLEAN_READY' AND u.is_active = 1
                AND NOT EXISTS (SELECT 1 FROM tie_accommodation_assignments a WHERE a.unit_id = u.id AND a.released_at IS NULL) AND NOT EXISTS (SELECT 1 FROM tie_accommodation_unit_blocks b WHERE b.unit_id = u.id AND b.status = 'ACTIVE' AND b.start_date < ? AND b.end_date >= ?)
                ORDER BY (u.id = ?) DESC, LENGTH(u.unit_code), u.unit_code LIMIT " . (int) $line['quantity'] . ' FOR UPDATE', [$propertyId, $line['room_type_id'], $r['check_out_date'], $today, $door]);
            if (count($ready) < (int) $line['quantity']) throw new RuntimeException('No clean ' . $line['room_name'] . ' is ready. Mark one as clean on the room board, then check the guest in.');
            foreach ($ready as $u) {
                dbExecute('INSERT INTO tie_accommodation_assignments (id, reservation_id, unit_id, assigned_at, assigned_by) VALUES (UUID(), ?, ?, NOW(), ?) ON DUPLICATE KEY UPDATE released_at = NULL, assigned_at = NOW()', [$id, $u['id'], $by]);
                $given[] = $u['unit_code'];
            }
        }
        dbExecute("UPDATE tie_accommodation_reservations SET status = 'CHECKED_IN', checked_in_at = NOW(), version = version + 1 WHERE id = ?", [$id]);
        // Let in by name: their tickets count as used, so the same code cannot bring in someone else. The scanner marks its own, one at a time.
        if (!$scanned && $r['booking_id'] && uthenga_table_exists('event_tickets')) dbExecute("UPDATE event_tickets SET checked_in_at = NOW(), checked_in_gate = 'Front desk' WHERE booking_id = ? AND checked_in_at IS NULL", [$r['booking_id']]);
        stay_log($propertyId, $by, 'stay.check_in', 'reservation', $id, null, ['rooms' => $given]);
        return implode(', ', $given);
    });
}

/** Called by the ticket scanner. Says which room, or why there is none yet; the guest is let in either way. */
function stay_arrived(string $bookingId, string $by): string
{
    $r = dbQueryOne('SELECT id, property_id, status FROM tie_accommodation_reservations WHERE booking_id = ?', [$bookingId]);
    if (!$r || $r['status'] !== 'CONFIRMED') return '';
    try { return 'Room: ' . stay_check_in((string) $r['property_id'], (string) $r['id'], $by, '', true); }
    catch (PDOException $e) { error_log('[Stays] ' . $e->getMessage()); return 'Give them a room on the front desk.'; }
    catch (RuntimeException $problem) { return $problem->getMessage(); }
}

/** The guest gives back the key. Nights they leave early are free to sell again and the room goes on the cleaning list. */
function stay_check_out(string $propertyId, string $id, string $by): array
{
    return stay_once(static function () use ($propertyId, $id, $by): array {
        $r = stay_mine($propertyId, $id);
        if ($r['status'] !== 'CHECKED_IN') throw new RuntimeException('That guest is not checked in.');
        $today = uthenga_malawi('Y-m-d');
        dbExecute("UPDATE tie_accommodation_reservations SET status = 'CHECKED_OUT', checked_out_at = NOW(), version = version + 1 WHERE id = ?", [$id]);
        stay_free_nights($id, max($today, $r['check_in_date']), $r['check_out_date']);
        $clean = [];
        foreach (dbQuery('SELECT a.id, a.unit_id, u.unit_code FROM tie_accommodation_assignments a INNER JOIN tie_accommodation_units u ON u.id = a.unit_id WHERE a.reservation_id = ? AND a.released_at IS NULL', [$id]) as $d) {
            dbExecute('UPDATE tie_accommodation_assignments SET released_at = NOW() WHERE id = ?', [$d['id']]);
            stay_to_clean($propertyId, $d['unit_id'], $by, 'Clean after check-out', $id);
            $clean[] = $d['unit_code'];
        }
        if ($r['booking_id']) dbExecute("UPDATE bookings SET booking_status = 'completed', completed_at = NOW() WHERE id = ? AND LOWER(payment_status) = 'paid'", [$r['booking_id']]);
        stay_log($propertyId, $by, 'stay.check_out', 'reservation', $id, null, ['rooms' => $clean, 'still_owed' => (float) $r['balance_due']]);
        return ['name' => $r['guest_name'], 'clean' => $clean, 'owed' => (float) $r['balance_due']];
    });
}

/** Gives back the nights from $from up to the day before $to. */
function stay_free_nights(string $id, string $from, string $to): void
{
    foreach (dbQuery('SELECT room_type_id, quantity FROM tie_accommodation_reservation_rooms WHERE reservation_id = ?', [$id]) as $l)
        dbExecute('UPDATE tie_accommodation_inventory_nights SET confirmed_rooms = GREATEST(0, CAST(confirmed_rooms AS SIGNED) - ?), version = version + 1 WHERE room_type_id = ? AND stay_date >= ? AND stay_date < ?', [$l['quantity'], $l['room_type_id'], $from, $to]);
}

/** A booking was cancelled by the guest or the office: the stay ends and its nights go back on sale. False when there was no stay to end. */
function stay_release(string $bookingId, string $by): bool
{
    if (!uthenga_table_exists('tie_accommodation_reservations')) return false;
    return stay_once(static function () use ($bookingId, $by): bool {
        $r = dbQueryOne('SELECT * FROM tie_accommodation_reservations WHERE booking_id = ? FOR UPDATE', [$bookingId]);
        if ($r && in_array($r['status'], ['CHECKED_IN', 'CHECKED_OUT'], true)) throw new RuntimeException('The guest has already stayed there, so it cannot be cancelled.');
        if (!$r || !in_array($r['status'], ['CONFIRMED', 'PENDING_APPROVAL'], true)) return false;
        dbExecute("UPDATE tie_accommodation_reservations SET status = 'CANCELLED', cancelled_at = NOW(), version = version + 1 WHERE id = ?", [$r['id']]);
        dbExecute('UPDATE tie_accommodation_assignments SET released_at = NOW() WHERE reservation_id = ? AND released_at IS NULL', [$r['id']]);
        stay_free_nights((string) $r['id'], (string) $r['check_in_date'], (string) $r['check_out_date']);
        stay_log((string) $r['property_id'], $by, 'stay.cancelled', 'reservation', (string) $r['id']);
        return true;
    });
}

/** A confirmed guest who never came. The nights left go back on sale; what they paid stays yours under the cancellation rule. */
function stay_no_show(string $propertyId, string $id, string $by): string
{
    return stay_once(static function () use ($propertyId, $id, $by): string {
        $r = stay_mine($propertyId, $id); $today = uthenga_malawi('Y-m-d');
        if ($r['status'] !== 'CONFIRMED' || $r['check_in_date'] >= $today) throw new RuntimeException('Wait until the day after they were due, then you can mark that they did not come.');
        dbExecute("UPDATE tie_accommodation_reservations SET status = 'NO_SHOW', version = version + 1 WHERE id = ?", [$id]);
        stay_free_nights($id, $today, $r['check_out_date']);
        stay_log($propertyId, $by, 'stay.no_show', 'reservation', $id);
        return (string) $r['guest_name'];
    });
}

/** The owner cancels. Money paid through Uthenga goes back in full, because it was not the guest who changed their mind. */
function stay_cancel(string $propertyId, string $id, string $by): string
{
    global $pdo;
    $r = dbQueryOne('SELECT r.*, p.name AS place, b.customer_id, b.payment_status AS online_paid FROM tie_accommodation_reservations r INNER JOIN tie_accommodation_properties p ON p.id = r.property_id LEFT JOIN bookings b ON b.id = r.booking_id WHERE r.id = ? AND r.property_id = ?', [$id, $propertyId]);
    if (!$r) throw new RuntimeException('That booking is not at this place.');
    if ($r['status'] === 'CHECKED_IN') throw new RuntimeException('The guest is already here. Check them out instead.');
    if (!in_array($r['status'], ['CONFIRMED', 'PENDING_APPROVAL'], true)) throw new RuntimeException($r['status'] === 'HOLD_PENDING' ? 'The guest is paying now. If they do not finish, the room is free again in 15 minutes.' : 'That booking can no longer be cancelled.');
    $online = $r['source'] === 'UTHENGA' && strtolower((string) $r['online_paid']) === 'paid';
    try {
        (new UthengaAccommodationService($pdo))->reservationAction($propertyId, $by, ['reservation_id' => $id, 'operation' => $r['status'] === 'PENDING_APPROVAL' ? 'REJECT' : 'CANCEL', 'reason' => 'Cancelled by the property'], 'desk-' . bin2hex(random_bytes(6)));
    } catch (UthengaTieException $problem) { throw new RuntimeException(stay_words($problem)); }
    dbExecute('UPDATE tie_accommodation_assignments SET released_at = NOW() WHERE reservation_id = ? AND released_at IS NULL', [$id]);
    $money = '';
    if ($online) {
        $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$r['booking_id']]);
        uthenga_create_refund_ticket($booking, $r['place'] . ' cancelled this stay. The guest is due everything back.');
        dbExecute("UPDATE tie_accommodation_refund_requests SET status = 'MANUAL_REVIEW', review_note = 'With the Uthenga office' WHERE reservation_id = ? AND status = 'PENDING'", [$id]);
        $money = ' Our office will send their money back.';
    } elseif ((float) $r['amount_paid'] > 0) $money = ' They paid you ' . formatMWK((float) $r['amount_paid']) . ', so give that back to them.';
    $words = $r['place'] . ' cancelled your stay from ' . date('j F', strtotime($r['check_in_date'])) . '.' . ($online ? ' You will get all your money back.' : '');
    $account = (string) ($r['customer_id'] ?? '');
    $told = $account !== '' && $account !== $by ? uthenga_tell($account, 'accommodation', 'Your stay was cancelled', $words) : ((string) $r['guest_email'] !== '' && uthenga_mail_note((string) $r['guest_email'], 'Your stay was cancelled', $words));
    return 'Cancelled. The room is on sale again for those nights.' . $money . ($told ? '' : ' Please ring ' . $r['guest_name'] . ($r['guest_phone'] ? ' on ' . $r['guest_phone'] : '') . ' to tell them.');
}

/** Changes the guest, the days or the number of people. Kept nights keep their price; new nights cost what they cost now. */
function stay_change(string $propertyId, string $id, string $by, array $in): string
{
    return stay_once(static function () use ($propertyId, $id, $by, $in): string {
        $r = stay_mine($propertyId, $id);
        if (!in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'PENDING_APPROVAL'], true)) throw new RuntimeException('That booking can no longer be changed.');
        $name = mb_substr(trim((string) ($in['guest_name'] ?? '')), 0, 120);
        if ($name === '') throw new RuntimeException('Enter the guest’s name.');
        $email = trim((string) ($in['guest_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('That email address is not complete.');
        $from = stay_day((string) ($in['check_in'] ?? ''), 'arriving day'); $to = stay_day((string) ($in['check_out'] ?? ''), 'leaving day');
        $people = max(1, (int) ($in['adults'] ?? 1));
        $line = dbQueryOne('SELECT l.*, t.max_occupancy, t.room_name FROM tie_accommodation_reservation_rooms l INNER JOIN room_types t ON t.id = l.room_type_id WHERE l.reservation_id = ? LIMIT 1', [$id]);
        if ($line && $people > (int) $line['quantity'] * (int) $line['max_occupancy']) throw new RuntimeException($line['room_name'] . ' sleeps ' . $line['max_occupancy'] . '.');
        $total = (float) $r['subtotal'];
        if ($from !== $r['check_in_date'] || $to !== $r['check_out_date']) {
            if ($r['status'] === 'CHECKED_IN' && $from !== $r['check_in_date']) throw new RuntimeException('The guest is already here, so only the leaving day can change.');
            if ($r['status'] === 'CHECKED_IN' && $to <= uthenga_malawi('Y-m-d')) throw new RuntimeException('To end the stay today, check the guest out.');
            if ($to <= $from) throw new RuntimeException('The leaving day must be after the arriving day.');
            if ($from !== $r['check_in_date'] && $from < uthenga_malawi('Y-m-d')) throw new RuntimeException('The arriving day has passed. Choose today or later.');
            uthenga_move_stay($propertyId, $r, $from, $to);
            if ($line) {
                $total = 0.0; $now = [];
                for ($d = $from; $d < $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
                    $kept = $d >= $r['check_in_date'] && $d < $r['check_out_date'];
                    if (!$kept && !$now) $now = stay_nights($propertyId, $from, (int) round((strtotime($to) - strtotime($from)) / 86400))[$line['room_type_id']] ?? [];
                    $total += $kept ? (float) $line['nightly_rate'] : (float) ($now[$d]['price'] ?? $line['nightly_rate']);
                }
                $total = round($total * max(1, (int) $line['quantity']), 2);
                $nights = (int) round((strtotime($to) - strtotime($from)) / 86400);
                dbExecute('UPDATE tie_accommodation_reservation_rooms SET line_total = ?, nightly_rate = ? WHERE reservation_id = ?', [$total, round($total / $nights / max(1, (int) $line['quantity']), 2), $id]);
            }
            // The ticket carries the days too, and the scanner goes by them.
            if ($r['booking_id'] && ($b = dbQueryOne('SELECT details, payment_status FROM bookings WHERE id = ?', [$r['booking_id']]))) {
                $details = ['check_in_date' => $from, 'check_out_date' => $to] + (json_decode((string) $b['details'], true) ?: []);
                dbExecute('UPDATE bookings SET details = ?, total_price = ? WHERE id = ?', [json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), strtolower((string) $b['payment_status']) === 'paid' ? dbQueryOne('SELECT total_price FROM bookings WHERE id = ?', [$r['booking_id']])['total_price'] : $total, $r['booking_id']]);
            }
        }
        $owed = max(0, round($total - (float) $r['amount_paid'], 2));
        dbExecute('UPDATE tie_accommodation_reservations SET guest_name = ?, guest_phone = ?, guest_email = ?, check_in_date = ?, check_out_date = ?, adults = ?, guest_notes = ?, subtotal = ?, balance_due = ?, version = version + 1 WHERE id = ?',
            [$name, mb_substr(trim((string) ($in['guest_phone'] ?? '')), 0, 60), $email, $from, $to, $people, mb_substr(trim((string) ($in['guest_notes'] ?? $r['guest_notes'] ?? '')), 0, 2000), $total, $owed, $id]);
        stay_log($propertyId, $by, 'reservation.changed', 'reservation', $id, ['in' => $r['check_in_date'], 'out' => $r['check_out_date'], 'total' => (float) $r['subtotal']], ['in' => $from, 'out' => $to, 'total' => $total]);
        $over = round((float) $r['amount_paid'] - $total, 2);
        return 'Saved. The stay costs ' . formatMWK($total) . ($owed > 0 ? ', with ' . formatMWK($owed) . ' still to pay.' : ($over > 0 ? '. They paid ' . formatMWK($over) . ' more than that.' : ' and is paid.'));
    });
}

/** Money the guest gave the owner at the desk. It never passes through Uthenga, so it is not part of the owner's payout. */
function stay_take_money(string $propertyId, string $id, string $by, $typed, string $how): string
{
    $amount = stay_money($typed, 'the amount');
    return stay_once(static function () use ($propertyId, $id, $by, $amount, $how): string {
        $r = stay_mine($propertyId, $id);
        if (in_array($r['status'], ['CANCELLED', 'EXPIRED', 'NO_SHOW', 'HOLD_PENDING'], true)) throw new RuntimeException('That booking cannot take a payment.');
        if ((float) $r['balance_due'] <= 0) throw new RuntimeException('This stay is already paid.');
        if ($amount > (float) $r['balance_due']) throw new RuntimeException('Only ' . formatMWK((float) $r['balance_due']) . ' is still to pay.');
        $paid = round((float) $r['amount_paid'] + $amount, 2); $owed = max(0, round((float) $r['subtotal'] - $paid, 2));
        dbExecute('UPDATE tie_accommodation_reservations SET amount_paid = ?, balance_due = ?, payment_status = ?, version = version + 1 WHERE id = ?', [$paid, $owed, $owed <= 0 ? 'PAID' : 'PARTIAL', $id]);
        stay_log($propertyId, $by, 'payment.taken', 'reservation', $id, null, ['amount' => $amount, 'how' => in_array($how, STAY_PAID_BY, true) ? $how : 'Cash']);
        return formatMWK($amount) . ' saved. ' . ($owed > 0 ? formatMWK($owed) . ' is still to pay.' : 'The stay is paid.');
    });
}

/** Puts a guest who is here in another room of the same kind. */
function stay_swap(string $propertyId, string $id, string $by, string $door): string
{
    return stay_once(static function () use ($propertyId, $id, $by, $door): string {
        $r = stay_mine($propertyId, $id);
        $old = dbQuery('SELECT a.id, a.unit_id, u.room_type_id FROM tie_accommodation_assignments a INNER JOIN tie_accommodation_units u ON u.id = a.unit_id WHERE a.reservation_id = ? AND a.released_at IS NULL', [$id]);
        if ($r['status'] !== 'CHECKED_IN' || count($old) !== 1) throw new RuntimeException('Only a guest in one room can be moved here.');
        $new = dbQueryOne("SELECT u.id, u.unit_code FROM tie_accommodation_units u WHERE u.id = ? AND u.property_id = ? AND u.room_type_id = ? AND u.is_active = 1 AND u.operational_status = 'CLEAN_READY' AND NOT EXISTS (SELECT 1 FROM tie_accommodation_assignments a WHERE a.unit_id = u.id AND a.released_at IS NULL) FOR UPDATE", [$door, $propertyId, $old[0]['room_type_id']]);
        if (!$new) throw new RuntimeException('That room is not free and clean. Choose another.');
        dbExecute('UPDATE tie_accommodation_assignments SET released_at = NOW() WHERE id = ?', [$old[0]['id']]);
        dbExecute('INSERT INTO tie_accommodation_assignments (id, reservation_id, unit_id, assigned_at, assigned_by) VALUES (UUID(), ?, ?, NOW(), ?) ON DUPLICATE KEY UPDATE released_at = NULL, assigned_at = NOW()', [$id, $new['id'], $by]);
        stay_to_clean($propertyId, $old[0]['unit_id'], $by, 'Clean after a guest moved', $id);
        return $r['guest_name'] . ' is now in ' . $new['unit_code'] . '. Their old room is on the cleaning list.';
    });
}

/** A note to one guest: in their Uthenga account if they have one, otherwise by email. */
function stay_message(string $propertyId, string $id, string $by, string $text): string
{
    $text = mb_substr(trim($text), 0, 1000);
    if ($text === '') throw new RuntimeException('Write the message first.');
    $r = dbQueryOne('SELECT r.*, p.name AS place, p.listing_id, b.customer_id FROM tie_accommodation_reservations r INNER JOIN tie_accommodation_properties p ON p.id = r.property_id LEFT JOIN bookings b ON b.id = r.booking_id WHERE r.id = ? AND r.property_id = ?', [$id, $propertyId]) ?: throw new RuntimeException('That booking is not at this place.');
    $account = (string) ($r['customer_id'] ?? '');
    $ok = $account !== '' && $account !== $by ? uthenga_tell($account, 'accommodation', 'Message from ' . $r['place'], $text) : ((string) $r['guest_email'] !== '' && uthenga_mail_note((string) $r['guest_email'], 'Message from ' . $r['place'], $text));
    if (!$ok) throw new RuntimeException('We have no Uthenga account or email for ' . $r['guest_name'] . ', so it was not sent. ' . ($r['guest_phone'] ? 'Ring them on ' . $r['guest_phone'] . '.' : 'Add their email or phone first.'));
    dbExecute("INSERT INTO tie_accommodation_messages (vendor_id, listing_id, recipient_type, recipient_reference, body) VALUES (?, ?, 'GUEST', ?, ?)", [$by, $r['listing_id'], $r['reservation_code'], $text]);
    return 'Sent to ' . $r['guest_name'] . '.';
}

/* ── The room board ──────────────────────────────────────────────────────── */

function stay_door(string $propertyId, string $id): array
{
    return dbQueryOne('SELECT * FROM tie_accommodation_units WHERE id = ? AND property_id = ? AND is_active = 1 FOR UPDATE', [$id, $propertyId]) ?: throw new RuntimeException('That room is not at this place.');
}

function stay_to_clean(string $propertyId, string $door, string $by, string $note, ?string $stay = null): void
{
    dbExecute("UPDATE tie_accommodation_units SET operational_status = 'DIRTY', version = version + 1 WHERE id = ? AND property_id = ?", [$door, $propertyId]);
    if (!dbCount("SELECT COUNT(*) FROM tie_accommodation_unit_tasks WHERE unit_id = ? AND task_kind = 'HOUSEKEEPING' AND status IN ('OPEN', 'IN_PROGRESS')", [$door]))
        dbExecute("INSERT INTO tie_accommodation_unit_tasks (id, property_id, unit_id, reservation_id, task_kind, priority, status, note, created_by) VALUES (UUID(), ?, ?, ?, 'HOUSEKEEPING', 'HIGH', 'OPEN', ?, ?)", [$propertyId, $door, $stay, $note, $by]);
}

/** One press: the room is clean. Anything still open about cleaning or looking it over is done with. */
function stay_clean(string $propertyId, string $id, string $by): string
{
    return stay_once(static function () use ($propertyId, $id, $by): string {
        $u = stay_door($propertyId, $id);
        dbExecute("UPDATE tie_accommodation_unit_tasks SET status = 'COMPLETED', completed_at = NOW() WHERE unit_id = ? AND task_kind IN ('HOUSEKEEPING', 'INSPECTION') AND status IN ('OPEN', 'IN_PROGRESS')", [$id]);
        dbExecute("UPDATE tie_accommodation_units SET operational_status = 'CLEAN_READY', version = version + 1 WHERE id = ?", [$id]);
        stay_log($propertyId, $by, 'housekeeping.clean', 'unit', $id);
        return $u['unit_code'] . ' is clean and ready.';
    });
}

/** Takes one room off sale for these nights, first and last included. Refused when its night is already sold. */
function stay_shut(string $propertyId, string $id, string $by, string $from, string $to, string $why): string
{
    $from = stay_day($from, 'first night'); $to = stay_day($to, 'last night');
    if ($to < $from) throw new RuntimeException('The last night must not be before the first.');
    if ($from < uthenga_malawi('Y-m-d')) throw new RuntimeException('The first night has passed. Choose today or later.');
    if (strtotime($to) - strtotime($from) > 366 * 86400) throw new RuntimeException('Close a room for up to a year at a time.');
    return stay_once(static function () use ($propertyId, $id, $by, $from, $to, $why): string {
        $u = stay_door($propertyId, $id);
        if (dbCount("SELECT COUNT(*) FROM tie_accommodation_unit_blocks WHERE unit_id = ? AND status = 'ACTIVE'", [$id])) throw new RuntimeException($u['unit_code'] . ' is already closed. Open it first, then choose new days.');
        if ($guest = dbQueryOne("SELECT s.guest_name, s.check_out_date FROM tie_accommodation_assignments a INNER JOIN tie_accommodation_reservations s ON s.id = a.reservation_id WHERE a.unit_id = ? AND a.released_at IS NULL AND s.status = 'CHECKED_IN'", [$id])) if ($from < $guest['check_out_date']) throw new RuntimeException($guest['guest_name'] . ' is in ' . $u['unit_code'] . ' until ' . date('j F', strtotime($guest['check_out_date'])) . '. Move them to another room first.');
        $cap = (int) dbQueryOne('SELECT total_rooms FROM room_types WHERE id = ?', [$u['room_type_id']])['total_rooms'];
        for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            dbExecute('INSERT IGNORE INTO tie_accommodation_inventory_nights (property_id, room_type_id, stay_date, capacity_rooms) VALUES (?, ?, ?, ?)', [$propertyId, $u['room_type_id'], $d, $cap]);
            if (dbExecuteAffected('UPDATE tie_accommodation_inventory_nights SET maintenance_blocked_rooms = maintenance_blocked_rooms + 1, blocked_rooms = blocked_rooms + 1, version = version + 1 WHERE room_type_id = ? AND stay_date = ? AND capacity_rooms > blocked_rooms + held_rooms + confirmed_rooms', [$u['room_type_id'], $d]) !== 1)
                throw new RuntimeException('All the rooms of this kind are sold on ' . date('l j F', strtotime($d)) . ', so none can be closed that night. Nothing was changed.');
        }
        $why = mb_substr(trim($why), 0, 300) ?: 'Closed by the owner';
        $task = dbQueryOne('SELECT UUID() AS u')['u'];
        dbExecute("INSERT INTO tie_accommodation_unit_tasks (id, property_id, unit_id, task_kind, status, priority, note, created_by) VALUES (?, ?, ?, 'MAINTENANCE', 'OPEN', 'NORMAL', ?, ?)", [$task, $propertyId, $id, $why, $by]);
        dbExecute("INSERT INTO tie_accommodation_unit_blocks (id, property_id, unit_id, room_type_id, task_id, start_date, end_date, status, created_by) VALUES (UUID(), ?, ?, ?, ?, ?, ?, 'ACTIVE', ?)", [$propertyId, $id, $u['room_type_id'], $task, $from, $to, $by]);
        if ($from <= uthenga_malawi('Y-m-d')) dbExecute("UPDATE tie_accommodation_units SET operational_status = 'MAINTENANCE', version = version + 1 WHERE id = ?", [$id]);
        stay_log($propertyId, $by, 'inventory.unit_blocked', 'unit', $id, null, ['from' => $from, 'to' => $to, 'why' => $why]);
        return $u['unit_code'] . ' is closed ' . ($from === $to ? 'on the night of ' . date('j F', strtotime($from)) : 'from ' . date('j F', strtotime($from)) . ' to ' . date('j F', strtotime($to))) . '.';
    });
}

function stay_open(string $propertyId, string $id, string $by): string
{
    return stay_once(static function () use ($propertyId, $id, $by): string {
        $u = stay_door($propertyId, $id);
        foreach (dbQuery("SELECT * FROM tie_accommodation_unit_blocks WHERE unit_id = ? AND status = 'ACTIVE' FOR UPDATE", [$id]) as $b) {
            dbExecute("UPDATE tie_accommodation_unit_blocks SET status = 'RELEASED', released_by = ?, released_at = NOW() WHERE id = ?", [$by, $b['id']]);
            dbExecute('UPDATE tie_accommodation_inventory_nights SET maintenance_blocked_rooms = GREATEST(0, CAST(maintenance_blocked_rooms AS SIGNED) - 1), blocked_rooms = GREATEST(0, CAST(blocked_rooms AS SIGNED) - 1), version = version + 1 WHERE room_type_id = ? AND stay_date BETWEEN ? AND ?', [$b['room_type_id'], $b['start_date'], $b['end_date']]);
        }
        dbExecute("UPDATE tie_accommodation_unit_tasks SET status = 'COMPLETED', completed_at = NOW() WHERE unit_id = ? AND task_kind = 'MAINTENANCE' AND status IN ('OPEN', 'IN_PROGRESS')", [$id]);
        if (in_array($u['operational_status'], ['MAINTENANCE', 'OUT_OF_SERVICE'], true)) dbExecute("UPDATE tie_accommodation_units SET operational_status = 'CLEAN_READY', version = version + 1 WHERE id = ?", [$id]);
        stay_log($propertyId, $by, 'inventory.unit_released', 'unit', $id);
        return $u['unit_code'] . ' is open again and can be booked.';
    });
}

function stay_rename(string $propertyId, string $id, string $name): string
{
    $name = mb_substr(trim($name), 0, 60);
    if ($name === '') throw new RuntimeException('Give the room a name or a number.');
    $u = stay_once(static fn(): array => stay_door($propertyId, $id));
    if (dbCount('SELECT COUNT(*) FROM tie_accommodation_units WHERE property_id = ? AND unit_code = ? AND id <> ?', [$propertyId, $name, $id])) throw new RuntimeException('Another room is already called ' . $name . '.');
    dbExecute('UPDATE tie_accommodation_units SET unit_code = ?, unit_name = ?, version = version + 1 WHERE id = ?', [$name, $name, $id]);
    return $u['unit_code'] . ' is now called ' . $name . '.';
}

/* ── Prices and days ─────────────────────────────────────────────────────── */

/** One change for a run of nights: a price, the normal price again, stop selling, or sell again. */
function stay_set_nights(string $propertyId, string $by, array $in): string
{
    $from = stay_day((string) ($in['from'] ?? ''), 'first night'); $to = stay_day((string) ($in['to'] ?? $in['from'] ?? ''), 'last night');
    $today = uthenga_malawi('Y-m-d');
    if ($to < $from) throw new RuntimeException('The last night must not be before the first.');
    if ($to < $today) throw new RuntimeException('Those nights have passed.');
    $from = max($from, $today);
    if (strtotime($to) - strtotime($from) > 366 * 86400) throw new RuntimeException('Change up to a year at a time.');
    $what = (string) ($in['what'] ?? '');
    $price = $what === 'price' ? stay_money($in['price'] ?? '', 'the price for one night') : null;
    if (!in_array($what, ['price', 'normal', 'stop', 'sell'], true)) throw new RuntimeException('Choose what to change.');
    $rooms = array_filter(stay_rooms($propertyId), static fn(array $r): bool => ($in['room'] ?? '') === 'all' || (int) $r['id'] === (int) ($in['room'] ?? 0));
    if (!$rooms) throw new RuntimeException('Choose a room.');
    stay_once(static function () use ($propertyId, $rooms, $from, $to, $what, $price): void {
        foreach ($rooms as $r) for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            dbExecute('INSERT IGNORE INTO tie_accommodation_inventory_nights (property_id, room_type_id, stay_date, capacity_rooms) VALUES (?, ?, ?, ?)', [$propertyId, $r['id'], $d, $r['total_rooms']]);
            if ($what === 'price' || $what === 'normal') dbExecute('UPDATE tie_accommodation_inventory_nights SET rate_override = ?, version = version + 1 WHERE room_type_id = ? AND stay_date = ?', [$price, $r['id'], $d]);
            else dbExecute('UPDATE tie_accommodation_inventory_nights SET closed = ?, version = version + 1 WHERE room_type_id = ? AND stay_date = ?', [$what === 'stop' ? 1 : 0, $r['id'], $d]);
        }
    });
    stay_log($propertyId, $by, 'pricing.nights', 'inventory_night', implode(',', array_column($rooms, 'id')), null, ['from' => $from, 'to' => $to, 'what' => $what, 'price' => $price]);
    uthenga_cache_invalidate();
    $who = count($rooms) > 1 ? 'Every room' : reset($rooms)['room_name'];
    $when = $from === $to ? 'on the night of ' . date('j F', strtotime($from)) : 'from ' . date('j F', strtotime($from)) . ' to ' . date('j F', strtotime($to));
    return $who . ' ' . ['price' => 'costs ' . formatMWK((float) $price) . ' a night ', 'normal' => 'is back to the normal price ', 'stop' => 'cannot be booked ', 'sell' => 'can be booked again '][$what] . $when . '.' . ($what === 'stop' ? ' Guests who already booked keep their rooms.' : '');
}

/* ── Rooms ───────────────────────────────────────────────────────────────── */

/** @return array{0:int,1:string} the room's id and what to say */
function stay_save_room(array $place, string $by, array $in, array $files): array
{
    $id = (int) ($in['room'] ?? 0);
    $old = $id ? (dbQueryOne('SELECT * FROM room_types WHERE id = ? AND property_id = ?', [$id, $place['id']]) ?: throw new RuntimeException('That room is not at this place.')) : null;
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 80);
    if ($name === '') throw new RuntimeException('Give this kind of room a name, such as Double room.');
    if (dbCount('SELECT COUNT(*) FROM room_types WHERE property_id = ? AND room_name = ? AND id <> ? AND is_active = 1', [$place['id'], $name, $id])) throw new RuntimeException('You already have a room called ' . $name . '.');
    $price = stay_money($in['price'] ?? '', 'the price for one night');
    $beds = ($in['by'] ?? 'room') === 'bed'; $dorms = $each = null; $who = 'any';
    if ($old && $beds !== ($old['sold_by'] === 'bed') && dbCount("SELECT COUNT(*) FROM tie_accommodation_reservation_rooms l INNER JOIN tie_accommodation_reservations r ON r.id = l.reservation_id WHERE l.room_type_id = ? AND r.status IN ('HOLD_PENDING', 'PENDING_APPROVAL', 'CONFIRMED', 'CHECKED_IN')", [$id])) throw new RuntimeException('Guests have booked this already, so it cannot change between a room and a dorm. Add the other one as new.');
    if ($beds) {
        $dorms = (int) ($in['dorms'] ?? 0); $each = (int) ($in['beds'] ?? 0); $who = in_array($in['who'] ?? '', ['women', 'men'], true) ? $in['who'] : 'any';
        if ($dorms < 1 || $dorms > 100) throw new RuntimeException('Enter how many of these dorms you have.');
        if ($each < 2 || $each > 100) throw new RuntimeException('Enter how many beds are in each dorm, 2 or more.');
        $total = $dorms * $each; $sleeps = 1;
        if ($total > 1000) throw new RuntimeException('That is more than 1,000 beds. Check the two numbers.');
    } else { $total = (int) ($in['total'] ?? 0); $sleeps = (int) ($in['sleeps'] ?? 0); }
    $names = array_values(array_filter(array_map('trim', preg_split('/[,\n;]+/', (string) ($in['numbers'] ?? ''))), static fn(string $n): bool => $n !== ''));
    // The same numbers as before are left alone, so a guest's room is never renamed by changing a price.
    if ($old && implode(', ', $names) === stay_numbers($old)) $names = [];
    if (count($names) > ($dorms ?? $total)) throw new RuntimeException('You wrote ' . count($names) . ' room numbers but have ' . ($dorms ?? $total) . ($beds ? ' dorm' : ' room') . (($dorms ?? $total) === 1 ? '.' : 's.'));
    if (count($names) !== count(array_unique(array_map('mb_strtolower', $names)))) throw new RuntimeException('Two of the room numbers are the same.');
    if (!$beds && $total < 1  || !$beds && $total > 500) throw new RuntimeException('Enter how many of these rooms you have, from 1 to 500.');
    if ($sleeps < 1 || $sleeps > 50) throw new RuntimeException('Enter how many people can sleep in one room.');
    if ($old && ($busy = dbQueryOne('SELECT stay_date, confirmed_rooms + held_rooms + blocked_rooms AS n FROM tie_accommodation_inventory_nights WHERE room_type_id = ? AND stay_date >= ? ORDER BY n DESC, stay_date LIMIT 1', [$id, uthenga_malawi('Y-m-d')])) && (int) $busy['n'] > $total)
        throw new RuntimeException($busy['n'] . ' of these ' . ($beds ? 'beds' : 'rooms') . ' are taken on ' . date('l j F', strtotime($busy['stay_date'])) . ', so you cannot have fewer than that.');
    $has = array_values(array_unique(array_filter(array_map(static fn($h): string => mb_substr(trim((string) $h), 0, 60), array_merge((array) ($in['has'] ?? []), explode(',', (string) ($in['more'] ?? '')))))));
    $about = mb_substr(trim((string) ($in['about'] ?? '')), 0, 600);
    $photos = array_values(array_filter(json_decode((string) ($old['room_images'] ?? '[]'), true) ?: [], 'is_string'));
    foreach (stay_files($files['photos'] ?? null, STAY_PHOTOS - count($photos)) as $f) $photos[] = uthenga_store_image($f, 'rooms');
    $first = !$place['is_active'] && $place['status'] === 'PRIVATE_DRAFT';
    $id = stay_once(static function () use ($place, $old, $id, $name, $price, $total, $sleeps, $has, $about, $photos, $beds, $dorms, $each, $who, $names): int {
        $things = json_encode($has, JSON_UNESCAPED_UNICODE); $pictures = json_encode($photos, JSON_UNESCAPED_SLASHES);
        if ($old) dbExecute('UPDATE room_types SET room_name = ?, description = ?, price_per_night = ?, available_rooms = LEAST(GREATEST(0, CAST(available_rooms AS SIGNED) + ? - CAST(total_rooms AS SIGNED)), ?), total_rooms = ?, max_occupancy = ?, adults_capacity = ?, amenities = ?, room_images = ?, version = version + 1 WHERE id = ?', [$name, $about, $price, $total, $total, $total, $sleeps, $sleeps, $things, $pictures, $id]);
        else {
            dbExecute('INSERT INTO room_types (property_id, listing_id, room_name, description, price_per_night, total_rooms, available_rooms, max_occupancy, adults_capacity, amenities, room_images, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)', [$place['id'], $place['listing_id'], $name, $about, $price, $total, $total, $sleeps, $sleeps, $things, $pictures]);
            $id = (int) dbLastId();
        }
        dbExecute('UPDATE room_types SET sold_by = ?, dorms = ?, beds_each = ?, sleeps_who = ? WHERE id = ?', [$beds ? 'bed' : 'room', $dorms, $each, $who, $id]);
        // The price on this form is the price customers pay, whatever other rates the room once had.
        uthenga_room_changed($id);
        dbExecute('UPDATE tie_accommodation_rate_plans SET base_rate = ?, version = version + 1 WHERE id = (SELECT x.id FROM (SELECT id FROM tie_accommodation_rate_plans WHERE room_type_id = ? AND is_active = 1 ORDER BY created_at, id LIMIT 1) x)', [$price, $id]);
        if ($names || ($old && $old['room_name'] !== $name) || ($old && (int) $old['beds_each'] !== (int) $each)) stay_number((string) $place['id'], $id, $names, $name, (int) $each);
        return $id;
    });
    stay_log((string) $place['id'], $by, 'room.saved', 'room_type', (string) $id, $old ? ['price' => (float) $old['price_per_night'], 'total' => (int) $old['total_rooms']] : null, ['price' => $price, 'total' => $total]);
    if ($first) { stay_show($place, true); uthenga_cache_invalidate(); return [$id, $name . ' is saved and ' . $place['name'] . ' is now on the website. People can book it.']; }
    uthenga_cache_invalidate();
    return [$id, $name . ' is saved.'];
}

/** Gives the doors the owner's own numbers. In a dorm the number is the dorm's, and its beds count from 1. */
function stay_number(string $propertyId, int $room, array $names, string $kind, int $each): void
{
    $doors = dbQuery('SELECT id FROM tie_accommodation_units WHERE room_type_id = ? AND is_active = 1 ORDER BY LENGTH(unit_code), unit_code, id', [$room]);
    // Old names step aside first, so that swapping 101 and 102 works.
    dbExecute("UPDATE tie_accommodation_units SET unit_code = CONCAT('~', LEFT(id, 36)) WHERE room_type_id = ?", [$room]);
    foreach ($doors as $n => $d) {
        $block = $each ? intdiv($n, $each) : $n;
        $code = mb_substr($names[$block] ?? $kind . ' ' . ($block + 1), 0, 60) . ($each ? ', bed ' . ($n % $each + 1) : '');
        if (dbCount('SELECT COUNT(*) FROM tie_accommodation_units WHERE property_id = ? AND unit_code = ?', [$propertyId, $code])) {
            if (isset($names[$block])) throw new RuntimeException('Another room at this place is already called ' . $names[$block] . '.');
            $code = mb_substr($kind, 0, 40) . ' ' . ($block + 1) . ' (' . ($n + 1) . ')';
        }
        dbExecute('UPDATE tie_accommodation_units SET unit_code = ?, unit_name = ?, version = version + 1 WHERE id = ?', [$code, $code, $d['id']]);
    }
}

/** The numbers the owner gave, to show in the form again. Empty when the names are only ours. */
function stay_numbers(array $room): string
{
    $out = [];
    foreach (dbQuery('SELECT unit_code FROM tie_accommodation_units WHERE room_type_id = ? AND is_active = 1 ORDER BY LENGTH(unit_code), unit_code', [$room['id']]) as $u) $out[preg_replace('/, bed \d+$/', '', $u['unit_code'])] = true;
    $out = array_map('strval', array_keys($out));
    return array_filter($out, static fn(string $n): bool => !preg_match('/^' . preg_quote((string) $room['room_name'], '/') . ' \d+/', $n)) ? implode(', ', $out) : '';
}

/** Several files from one <input multiple>, as single uploads. */
function stay_files(?array $f, int $most): array
{
    if (!$f || empty($f['name'])) return [];
    $out = [];
    foreach ((array) $f['name'] as $i => $n) if ($n !== '' && ((array) $f['error'])[$i] !== UPLOAD_ERR_NO_FILE) $out[] = ['name' => $n, 'type' => '', 'tmp_name' => ((array) $f['tmp_name'])[$i], 'error' => ((array) $f['error'])[$i], 'size' => ((array) $f['size'])[$i]];
    if ($out && $most < 1) throw new RuntimeException('There are already ' . STAY_PHOTOS . ' photos. Remove one first.');
    if (count($out) > $most) throw new RuntimeException('You can have up to ' . STAY_PHOTOS . ' photos. Choose ' . $most . ' or fewer.');
    return $out;
}

/* ── The place and its page ──────────────────────────────────────────────── */

function stay_show(array $place, bool $show): void
{
    if ($show && !dbCount('SELECT COUNT(*) FROM room_types WHERE property_id = ? AND is_active = 1', [$place['id']])) throw new RuntimeException('Add a room with a price first, then it can go on the website.');
    stay_once(static function () use ($place, $show): void {
        dbExecute('UPDATE tie_accommodation_properties SET status = ?, version = version + 1 WHERE id = ?', [$show ? 'ACTIVE' : 'PAUSED', $place['id']]);
        dbExecute('UPDATE listings SET is_active = ? WHERE id = ?', [$show ? 1 : 0, $place['listing_id']]);
        if (!empty($place['service_profile_id'])) dbExecute('UPDATE tie_vendor_service_profiles SET status = ?, is_active = ? WHERE id = ?', [$show ? 'ACTIVE' : 'PAUSED', $show ? 1 : 0, $place['service_profile_id']]);
    });
    uthenga_cache_invalidate();
}

/** Saves the place, or makes a new one when $place is null. Returns its id. */
function stay_save_place(?array $place, string $vendorId, array $in, array $files): string
{
    require_once __DIR__ . '/papers.php';
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
    if (mb_strlen($name) < 3) throw new RuntimeException('Enter the name of your place.');
    $kind = (string) ($in['kind'] ?? ''); if (!isset(STAY_KINDS[$kind])) throw new RuntimeException('Choose what kind of place it is.');
    $town = mb_substr(trim((string) ($in['city'] ?? '')), 0, 100); if ($town === '') throw new RuntimeException('Enter the town or district.');
    $area = mb_substr(trim((string) ($in['area'] ?? '')), 0, 180);
    $about = mb_substr(trim((string) ($in['about'] ?? '')), 0, 4000); if (mb_strlen($about) < 20) throw new RuntimeException('Write a sentence or two about the place, so people know what to expect.');
    $spot = trim((string) ($in['spot'] ?? '')) !== '' ? ut_spot_read((string) $in['spot']) : null;
    if (!$place && !$spot) throw new RuntimeException('Show where the place is on the map.');
    $phone = mb_substr(trim((string) ($in['phone'] ?? '')), 0, 60);
    $time = static fn(string $k, string $or): string => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($in[$k] ?? '')) ? $in[$k] . ':00' : $or;
    $arrive = $time('arrive', '14:00:00'); $leave = $time('leave', '10:00:00');
    $has = array_values(array_intersect(array_keys(STAY_HAS), (array) ($in['has'] ?? [])));
    $more = array_values(array_unique(array_filter(array_map(static fn($h): string => mb_substr(trim($h), 0, 60), explode(',', (string) ($in['more'] ?? ''))))));
    $rules = ['children_allowed' => !empty($in['children']), 'pets_allowed' => !empty($in['pets']), 'smoking_allowed' => !empty($in['smoking']), 'events_allowed' => !empty($in['events'])];
    $free = in_array((int) ($in['free_cancel'] ?? 24), [0, 24, 48, 72, 168], true) ? (int) ($in['free_cancel'] ?? 24) : 24;
    $new = [];
    if (!$place) foreach (stay_files($files['photos'] ?? null, STAY_PHOTOS) as $f) $new[] = uthenga_store_image($f, 'listings');
    if (!$place && !$new) throw new RuntimeException('Add at least one photo of the place.');
    $where = implode(', ', array_filter([$area, stripos($area, $town) !== false ? '' : $town]));
    $words = [...array_map(static fn(string $k): string => STAY_HAS[$k], $has), ...$more];
    $meta = ['city' => $town, 'amenities' => $words, 'propertyType' => $kind, 'goodToKnow' => ['arrive' => substr($arrive, 0, 5), 'leave' => substr($leave, 0, 5), 'rules' => $rules, 'freeCancelHours' => $free]] + ($spot ? ['coordinates' => ['lat' => $spot[0], 'lng' => $spot[1]]] : []);
    $id = stay_once(static function () use ($place, $vendorId, $name, $kind, $town, $area, $about, $spot, $phone, $arrive, $leave, $has, $rules, $free, $new, $where, $meta): string {
        if ($place) {
            $id = (string) $place['id'];
            $meta += json_decode((string) $place['meta'], true) ?: [];
            dbExecute('UPDATE tie_accommodation_properties SET name = ?, property_type = ?, description = ?, address = ?, city = ?, phone = ?, check_in_time = ?, check_out_time = ?, version = version + 1 WHERE id = ?', [$name, $kind, $about, $area ?: $town, $town, $phone, $arrive, $leave, $id]);
            dbExecute('UPDATE listings SET title = ?, description = ?, location = ?, meta = ? WHERE id = ?', [$name, $about, $where, json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $place['listing_id']]);
        } else {
            $id = (string) dbQueryOne('SELECT UUID() AS u')['u']; $listing = 'ACC-' . strtoupper(bin2hex(random_bytes(5)));
            dbExecute("INSERT INTO listings (id, listing_type, title, description, location, image, gallery, vendor_id, vendor_name, rating, featured, is_active, meta) VALUES (?, 'accommodation', ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?)",
                [$listing, $name, $about, $where, $new[0], json_encode($new, JSON_UNESCAPED_SLASHES), $vendorId, uthenga_vendor_business_name($vendorId), json_encode($meta + ['propertyId' => $id], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            dbExecute("INSERT INTO tie_accommodation_properties (id, vendor_id, listing_id, name, property_type, description, address, city, phone, image_url, check_in_time, check_out_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PRIVATE_DRAFT')",
                [$id, $vendorId, $listing, $name, $kind, $about, $area ?: $town, $town, $phone, $new[0], $arrive, $leave]);
        }
        dbExecute('INSERT INTO tie_accommodation_property_profiles (property_id, display_name, latitude, longitude, location_source, amenities, highlights, guest_policy) VALUES (?, ?, ?, ?, \'MAP_PIN\', ?, \'[]\', ?)
            ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), latitude = COALESCE(VALUES(latitude), latitude), longitude = COALESCE(VALUES(longitude), longitude), amenities = VALUES(amenities), guest_policy = VALUES(guest_policy), version = version + 1',
            [$id, $name, $spot[0] ?? null, $spot[1] ?? null, json_encode($has), json_encode($rules)]);
        if ($policy = dbQueryOne('SELECT id FROM tie_accommodation_cancellation_policies WHERE property_id = ? AND is_active = 1 ORDER BY created_at LIMIT 1', [$id])) dbExecute('UPDATE tie_accommodation_cancellation_policies SET free_cancel_hours = ?, version = version + 1 WHERE id = ?', [$free, $policy['id']]);
        else dbExecute("INSERT INTO tie_accommodation_cancellation_policies (id, property_id, name, free_cancel_hours, penalty_percent, no_show_percent) VALUES (UUID(), ?, 'Cancelling', ?, 100, 100)", [$id, $free]);
        return $id;
    });
    stay_log($id, $vendorId, $place ? 'property.changed' : 'property.created', 'property', $id, null, ['name' => $name]);
    uthenga_cache_invalidate();
    return $id;
}

/** The photos customers see, the first one large. */
function stay_photos(array $place): array
{
    return array_values(array_unique(array_filter(array_merge([(string) $place['image']], json_decode((string) ($place['gallery'] ?? ''), true) ?: []), static fn($p): bool => is_string($p) && $p !== '')));
}

function stay_keep_photos(array $place, array $photos): void
{
    $photos = array_values($photos);
    dbExecute('UPDATE listings SET image = ?, gallery = ? WHERE id = ?', [$photos[0] ?? '', json_encode($photos, JSON_UNESCAPED_SLASHES), $place['listing_id']]);
    dbExecute('UPDATE tie_accommodation_properties SET image_url = ?, version = version + 1 WHERE id = ?', [mb_substr($photos[0] ?? '', 0, 500), $place['id']]);
    uthenga_cache_invalidate();
}

/** Deletes a picture's file once nothing shows it any more. */
function stay_forget_photo(string $url): void
{
    $path = ut_picture_path($url);
    if (!preg_match('~^uploads/(?:rooms|listings|tickets)/[a-f0-9]{24}\.(?:jpg|png|webp)$~', $path)) return;
    $like = '%' . basename($path) . '%';
    if (dbCount('SELECT COUNT(*) FROM listings WHERE image LIKE ? OR gallery LIKE ?', [$like, $like]) + dbCount('SELECT COUNT(*) FROM room_types WHERE room_images LIKE ?', [$like]) + dbCount('SELECT COUNT(*) FROM bookings WHERE listing_image LIKE ?', [$like]) + dbCount('SELECT COUNT(*) FROM uthenga_poster_boosts WHERE image_url LIKE ?', [$like]) > 0) return;
    @unlink(dirname(__DIR__) . '/' . $path);
    ut_picture_drop($url);
}

/** Add, remove or put first. $room is 0 for the place itself. */
function stay_change_photos(array $place, int $room, string $what, string $url, array $files): string
{
    $row = $room ? (dbQueryOne('SELECT id, room_images FROM room_types WHERE id = ? AND property_id = ?', [$room, $place['id']]) ?: throw new RuntimeException('That room is not at this place.')) : null;
    $photos = $row ? array_values(array_filter(json_decode((string) $row['room_images'], true) ?: [], 'is_string')) : stay_photos($place);
    $keep = static function (array $p) use ($row, $place): void { $row ? dbExecute('UPDATE room_types SET room_images = ?, version = version + 1 WHERE id = ?', [json_encode(array_values($p), JSON_UNESCAPED_SLASHES), $row['id']]) : stay_keep_photos($place, $p); uthenga_cache_invalidate(); };
    if ($what === 'add') {
        $new = stay_files($files['photos'] ?? null, STAY_PHOTOS - count($photos));
        if (!$new) throw new RuntimeException('Choose a photo first.');
        $n = 0;
        try { foreach ($new as $f) { $photos[] = uthenga_store_image($f, $row ? 'rooms' : 'listings'); $n++; } } finally { if ($n) $keep($photos); }
        return $n === 1 ? 'Photo added.' : $n . ' photos added.';
    }
    if (!in_array($url, $photos, true)) throw new RuntimeException('That photo is not here any more.');
    if ($what === 'first') { $keep([$url, ...array_diff($photos, [$url])]); return 'That photo now comes first.'; }
    if (!$row && count($photos) === 1) throw new RuntimeException('Add another photo before you remove the last one.');
    $keep(array_diff($photos, [$url]));
    stay_forget_photo($url);
    return 'Photo removed.';
}
