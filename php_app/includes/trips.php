<?php
/**
 * Everything a bus company does: routes, the weekly timetable, trips, seats, passengers, buses and drivers.
 * vendor/trips.php and the first screen use it; the older console and the customers' pages call the same functions.
 * Times are kept in UTC and shown in Malawi time. A problem the owner can put right is a RuntimeException in plain words.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/tell.php';
require_once __DIR__ . '/image_upload.php';
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/stays.php'; // stay_once, stay_money, stay_day: the same small tools
require_once __DIR__ . '/giveback.php';

const TRIP_DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
const TRIP_AHEAD = 21; // how many days of trips are on sale
const TRIP_PAPERS = ['Certificate of fitness', 'Insurance'];

function trip_utc(string $day, string $time): string
{
    return (new DateTimeImmutable($day . ' ' . $time, new DateTimeZone('Africa/Blantyre')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function trip_time($typed, string $what = 'the time it leaves'): string
{
    if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d/', trim((string) $typed), $m)) throw new RuntimeException('Choose ' . $what . '.');
    return str_pad(substr($m[0], 0, 5), 5, '0', STR_PAD_LEFT);
}

/** "Every day", "Mon to Fri" or "Mon, Wed and Sat". */
function trip_days_words(string $days): string
{
    $d = array_values(array_intersect(array_keys(TRIP_DAYS), array_map('intval', explode(',', $days))));
    if (count($d) === 7) return 'every day';
    if (count($d) > 2 && end($d) - $d[0] === count($d) - 1) return TRIP_DAYS[$d[0]] . ' to ' . TRIP_DAYS[end($d)];
    $w = array_map(static fn(int $n): string => TRIP_DAYS[$n], $d);
    return count($w) > 1 ? implode(', ', array_slice($w, 0, -1)) . ' and ' . end($w) : ($w[0] ?? '');
}

/* ── What there is ───────────────────────────────────────────────────────── */

function trip_route_read(array $l): array
{
    $m = json_decode((string) ($l['meta'] ?? ''), true) ?: [];
    $minutes = (int) ($m['minutes'] ?? 0);
    if ($minutes < 1 && ($a = strtotime('2020-01-01 ' . ($m['departureTime'] ?? ''))) && ($b = strtotime('2020-01-01 ' . ($m['arrivalTime'] ?? '')))) $minutes = (int) (($b - $a + 86400) % 86400 / 60);
    return $l + ['from' => (string) ($m['routeFrom'] ?? ''), 'to' => (string) ($m['routeTo'] ?? ''), 'minutes' => $minutes, 'stops' => (string) ($m['stops'] ?? ''), 'about' => $m];
}

function trip_routes(string $vendorId, bool $all = true): array
{
    $rows = array_map('trip_route_read', dbQuery("SELECT * FROM listings WHERE vendor_id = ? AND listing_type = 'transport'" . ($all ? '' : ' AND is_active = 1') . ' ORDER BY is_active DESC, title', [$vendorId]));
    foreach ($rows as &$r) $r['kinds'] = dbQuery('SELECT * FROM seat_classes WHERE listing_id = ? AND is_active = 1 ORDER BY sort_order, price, id', [$r['id']]);
    return $rows;
}

function trip_route(string $vendorId, string $id): array
{
    foreach (trip_routes($vendorId) as $r) if ($r['id'] === $id) return $r;
    throw new RuntimeException('That route is not yours.');
}

function trip_buses(string $vendorId, bool $all = true): array
{
    $rows = dbQuery("SELECT * FROM tie_bus_fleet_vehicles WHERE vendor_id = ?" . ($all ? " AND status <> 'inactive'" : " AND status = 'active'") . ' ORDER BY reg_number', [$vendorId]);
    foreach ($rows as &$b) $b['papers'] = array_column(dbQuery('SELECT document_type, expiry_date FROM tie_bus_fleet_documents WHERE vehicle_id = ? ORDER BY expiry_date', [$b['id']]), 'expiry_date', 'document_type');
    return $rows;
}

function trip_drivers(string $vendorId): array
{
    return dbQuery("SELECT * FROM tie_bus_drivers WHERE vendor_id = ? AND status = 'active' ORDER BY name", [$vendorId]);
}

/** Papers that have run out or will within a month: [what, when, whether it has passed]. */
function trip_papers_due(string $vendorId): array
{
    $out = []; $soon = uthenga_malawi('Y-m-d', '+30 days'); $today = uthenga_malawi('Y-m-d');
    foreach (trip_buses($vendorId) as $b) foreach ($b['papers'] as $what => $day) if ($day <= $soon) $out[] = [$b['reg_number'] . ': ' . mb_strtolower($what), $day, $day < $today];
    foreach (trip_drivers($vendorId) as $d) if ($d['license_expiry'] && $d['license_expiry'] <= $soon) $out[] = [$d['name'] . ': driving licence', $d['license_expiry'], $d['license_expiry'] < $today];
    return $out;
}

/** One trip of this company with its route, seats, bus and driver. */
function trip_one(string $vendorId, string $id): array
{
    $d = dbQueryOne("SELECT d.*, l.title, l.location, l.meta, l.vendor_id, l.image AS photo, v.reg_number, v.make_model, v.capacity, r.name AS driver_name, r.phone AS driver_phone
        FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id LEFT JOIN tie_bus_fleet_vehicles v ON v.id = d.vehicle_id LEFT JOIN tie_bus_drivers r ON r.id = d.driver_id WHERE d.id = ? AND l.vendor_id = ?", [$id, $vendorId]);
    if (!$d) throw new RuntimeException('That trip is not yours.');
    $d = trip_route_read($d);
    $d['kinds'] = dbQuery('SELECT * FROM tie_bus_departure_seats WHERE departure_id = ? ORDER BY price, id', [$id]);
    return $d + ['seats' => array_sum(array_column($d['kinds'], 'total_seats')), 'left' => array_sum(array_column($d['kinds'], 'remaining_seats')), 'day' => uthenga_local_time($d['departure_at'], 'Y-m-d'), 'time' => uthenga_local_time($d['departure_at'], 'H:i'),
        'open' => in_array($d['status'], ['scheduled', 'boarding'], true)];
}

function trip_name(array $t): string { return $t['from'] !== '' ? $t['from'] . ' to ' . $t['to'] : (string) $t['title']; }
function trip_when(string $utc): string { return date('l j F', strtotime(uthenga_local_time($utc, 'Y-m-d'))) . ', ' . uthenga_local_time($utc, 'H:i'); }

/** Everyone with a seat. */
function trip_people(string $tripId, bool $gone = false): array
{
    return dbQuery("SELECT t.*, s.class_name, s.price, b.customer_id, b.customer_email, b.payment_gateway, b.payment_status, b.details FROM tie_bus_tickets t INNER JOIN tie_bus_departure_seats s ON s.id = t.departure_seat_id LEFT JOIN bookings b ON b.id = t.booking_id
        WHERE t.departure_id = ?" . ($gone ? '' : " AND t.status <> 'cancelled'") . ' ORDER BY t.passenger_name, t.id', [$tripId]);
}

/** Trips that start in this stretch of time, soonest first. */
function trip_list(string $vendorId, string $fromUtc, string $toUtc): array
{
    return array_map('trip_route_read', dbQuery("SELECT d.*, l.title, l.meta, v.reg_number, r.name AS driver_name,
            (SELECT COALESCE(SUM(s.total_seats), 0) FROM tie_bus_departure_seats s WHERE s.departure_id = d.id) AS seats, (SELECT COALESCE(SUM(s.remaining_seats), 0) FROM tie_bus_departure_seats s WHERE s.departure_id = d.id) AS left_over,
            (SELECT COUNT(*) FROM tie_bus_tickets t WHERE t.departure_id = d.id AND t.status <> 'cancelled') AS sold, (SELECT COUNT(*) FROM tie_bus_tickets t WHERE t.departure_id = d.id AND t.status = 'boarded') AS boarded
        FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id LEFT JOIN tie_bus_fleet_vehicles v ON v.id = d.vehicle_id LEFT JOIN tie_bus_drivers r ON r.id = d.driver_id
        WHERE l.vendor_id = ? AND d.departure_at >= ? AND d.departure_at < ? ORDER BY d.departure_at, l.title", [$vendorId, $fromUtc, $toUtc]));
}

/* ── Routes, buses and drivers ───────────────────────────────────────────── */

function trip_save_route(string $vendorId, array $in, array $files): string
{
    $old = ($in['route'] ?? '') !== '' ? trip_route($vendorId, (string) $in['route']) : null;
    $word = static fn(string $k, int $n): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $n);
    [$from, $to, $place] = [$word('from', 80), $word('to', 80), $word('place', 180)];
    if ($from === '' || $to === '') throw new RuntimeException('Enter the town it leaves from and the town it goes to.');
    if (strcasecmp($from, $to) === 0) throw new RuntimeException('The two towns are the same.');
    if ($place === '') throw new RuntimeException('Say where passengers get on, such as Main bus depot, Lilongwe.');
    $minutes = max(0, (int) ($in['hours'] ?? 0)) * 60 + max(0, (int) ($in['mins'] ?? 0));
    if ($minutes < 5 || $minutes > 2880) throw new RuntimeException('Enter how long the trip takes.');
    // One kind of seat for most; up to four for coaches that sell, say, Business as well.
    $kinds = [];
    foreach ((array) ($in['kind'] ?? []) as $i => $k) {
        $name = mb_substr(trim((string) ($k['name'] ?? '')), 0, 60); $fare = trim((string) ($k['fare'] ?? '')); $seats = (int) ($k['seats'] ?? 0);
        if ($name === '' && $fare === '') continue;
        $kinds[] = ['id' => (int) ($k['id'] ?? 0), 'name' => $name !== '' ? $name : 'Ordinary seat', 'fare' => stay_money($fare, 'the fare' . ($name !== '' ? ' for ' . $name : '')), 'seats' => $seats];
    }
    if (!$kinds) throw new RuntimeException('Enter the fare for one seat.');
    if (count($kinds) > 4) throw new RuntimeException('A route can have up to four kinds of seat.');
    if (count($kinds) > 1) {
        foreach ($kinds as $k) if ($k['seats'] < 1 || $k['seats'] > 150) throw new RuntimeException('Enter how many ' . $k['name'] . ' seats there are.');
        if (count(array_unique(array_map(static fn(array $k): string => mb_strtolower($k['name']), $kinds))) < count($kinds)) throw new RuntimeException('Two kinds of seat have the same name.');
    } else $kinds[0]['seats'] = max(1, (int) (dbQueryOne("SELECT MAX(capacity) AS n FROM tie_bus_fleet_vehicles WHERE vendor_id = ? AND status = 'active'", [$vendorId])['n'] ?? 0) ?: 50);
    $photo = !empty($files['photo']['name']) ? uthenga_store_image($files['photo'], 'listings') : (string) ($old['image'] ?? '');
    if ($photo === '') $photo = BASE_URL . 'assets/images/samples/' . ($kinds[0]['seats'] > 32 || count($kinds) > 1 ? 'coach-blue' : 'minibus') . '.webp';
    $meta = ['routeFrom' => $from, 'routeTo' => $to, 'minutes' => $minutes, 'stops' => $word('stops', 200), 'pricePerSeat' => min(array_column($kinds, 'fare')), 'totalSeats' => array_sum(array_column($kinds, 'seats')), 'availableSeats' => array_sum(array_column($kinds, 'seats'))] + ($old['about'] ?? ['vehicleType' => 'Bus', 'scheduleDays' => []]);
    $name = uthenga_vendor_business_name($vendorId);
    $about = $from . ' to ' . $to . ' with ' . $name . '.' . ($meta['stops'] !== '' ? ' Stops at ' . $meta['stops'] . '.' : '');
    $changed = false;
    $id = stay_once(static function () use ($old, $vendorId, $from, $to, $place, $kinds, $photo, $meta, $name, $about, &$changed): string {
        $id = $old['id'] ?? 'BUS-' . strtoupper(bin2hex(random_bytes(6)));
        $json = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($old) dbExecute('UPDATE listings SET title = ?, description = ?, location = ?, image = ?, meta = ? WHERE id = ?', [$from . ' to ' . $to, $about, $place, $photo, $json, $id]);
        else dbExecute("INSERT INTO listings (id, listing_type, title, description, location, image, vendor_id, vendor_name, meta, is_active) VALUES (?, 'transport', ?, ?, ?, ?, ?, ?, ?, 1)", [$id, $from . ' to ' . $to, $about, $place, $photo, $vendorId, $name, $json]);
        $mine = array_column($old['kinds'] ?? [], null, 'id'); $kept = [];
        foreach ($kinds as $n => $k) {
            if (isset($mine[$k['id']])) {
                $was = $mine[$k['id']]; $kept[] = $k['id'];
                if ((float) $was['price'] !== $k['fare'] || $was['class_name'] !== $k['name']) $changed = true;
                dbExecute('UPDATE seat_classes SET class_name = ?, price = ?, total_seats = ?, remaining_seats = ?, sort_order = ? WHERE id = ?', [$k['name'], $k['fare'], $k['seats'], $k['seats'], $n, $k['id']]);
            } else { dbExecute('INSERT INTO seat_classes (listing_id, class_name, price, total_seats, remaining_seats, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)', [$id, $k['name'], $k['fare'], $k['seats'], $k['seats'], $n]); if ($old) $changed = true; }
        }
        foreach ($mine as $k) if (!in_array((int) $k['id'], $kept, true)) { dbExecute('UPDATE seat_classes SET is_active = 0 WHERE id = ?', [$k['id']]); $changed = true; }
        return $id;
    });
    // Trips nobody has booked yet follow the new fares. A sold trip keeps what it was sold at.
    if ($old && $changed) foreach (trip_empty($id) as $d) stay_once(static fn() => trip_seats($d['id'], $vendorId, $id, $d['vehicle_id']));
    uthenga_cache_invalidate();
    return $id;
}

/** Trips still to come on this route that nobody has booked. */
function trip_empty(string $listingId, ?int $timetable = null): array
{
    return dbQuery("SELECT d.id, d.vehicle_id FROM tie_bus_departures d WHERE d.listing_id = ? AND d.status = 'scheduled' AND d.departure_at > UTC_TIMESTAMP()" . ($timetable !== null ? ' AND d.timetable_id = ' . $timetable : '') . "
        AND NOT EXISTS (SELECT 1 FROM tie_bus_departure_seats s WHERE s.departure_id = d.id AND s.remaining_seats <> s.total_seats) AND NOT EXISTS (SELECT 1 FROM tie_bus_tickets t WHERE t.departure_id = d.id)", [$listingId]);
}

function trip_save_bus(string $vendorId, array $in, array $files): string
{
    $id = (string) ($in['bus'] ?? '');
    $old = $id !== '' ? (dbQueryOne('SELECT * FROM tie_bus_fleet_vehicles WHERE id = ? AND vendor_id = ?', [$id, $vendorId]) ?: throw new RuntimeException('That bus is not yours.')) : null;
    $plate = mb_strtoupper(mb_substr(trim((string) ($in['plate'] ?? '')), 0, 30)); $make = mb_substr(trim((string) ($in['make'] ?? '')), 0, 120); $seats = (int) ($in['seats'] ?? 0);
    if ($plate === '') throw new RuntimeException('Enter the number plate.');
    if ($seats < 1 || $seats > 150) throw new RuntimeException('Enter how many seats it has for passengers.');
    if (dbCount("SELECT COUNT(*) FROM tie_bus_fleet_vehicles WHERE vendor_id = ? AND REPLACE(reg_number, ' ', '') = ? AND id <> ? AND status <> 'inactive'", [$vendorId, str_replace(' ', '', $plate), $id])) throw new RuntimeException('You already have a bus with the plate ' . $plate . '.');
    if ($old && $seats < (int) $old['capacity']) {
        $most = dbQueryOne("SELECT d.departure_at, SUM(s.total_seats - s.remaining_seats) AS n FROM tie_bus_departures d INNER JOIN tie_bus_departure_seats s ON s.departure_id = d.id WHERE d.vehicle_id = ? AND d.status IN ('scheduled', 'boarding') AND d.departure_at > UTC_TIMESTAMP() GROUP BY d.id, d.departure_at ORDER BY n DESC LIMIT 1", [$id]);
        if ($most && (int) $most['n'] > $seats) throw new RuntimeException($most['n'] . ' seats are already sold for ' . trip_when($most['departure_at']) . ', so it cannot have fewer.');
    }
    $photo = !empty($files['photo']['name']) ? uthenga_store_image($files['photo'], 'cars') : ($old['photo_url'] ?? null);
    $state = ($in['state'] ?? 'active') === 'maintenance' ? 'maintenance' : 'active';
    if (!$old) { $id = (string) dbQueryOne('SELECT UUID() AS u')['u']; dbExecute('INSERT INTO tie_bus_fleet_vehicles (id, vendor_id, reg_number, make_model, capacity, photo_url, status) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $vendorId, $plate, $make ?: 'Bus', $seats, $photo, $state]); }
    else dbExecute('UPDATE tie_bus_fleet_vehicles SET reg_number = ?, make_model = ?, capacity = ?, photo_url = ?, status = ? WHERE id = ?', [$plate, $make ?: 'Bus', $seats, $photo, $state, $id]);
    foreach (TRIP_PAPERS as $n => $what) {
        $day = trim((string) ($in['paper'][$n] ?? ''));
        if ($day === '') { dbExecute('DELETE FROM tie_bus_fleet_documents WHERE vehicle_id = ? AND document_type = ?', [$id, $what]); continue; }
        dbExecute('INSERT INTO tie_bus_fleet_documents (vehicle_id, document_type, expiry_date) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE expiry_date = VALUES(expiry_date)', [$id, $what, stay_day($day, 'day the ' . mb_strtolower($what) . ' ends')]);
    }
    if ($old && $seats !== (int) $old['capacity']) foreach (dbQuery("SELECT id, listing_id FROM tie_bus_departures WHERE vehicle_id = ? AND status = 'scheduled' AND departure_at > UTC_TIMESTAMP()", [$id]) as $d) { try { stay_once(static fn() => trip_fit($d['id'], $seats)); } catch (RuntimeException) { /* it keeps the seats it had; the trip page says so */ } }
    return $id;
}

function trip_save_driver(string $vendorId, array $in): string
{
    $id = (string) ($in['driver'] ?? '');
    if ($id !== '' && !dbQueryOne('SELECT id FROM tie_bus_drivers WHERE id = ? AND vendor_id = ?', [$id, $vendorId])) throw new RuntimeException('That driver is not yours.');
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
    if ($name === '') throw new RuntimeException('Enter the driver’s name.');
    $until = trim((string) ($in['until'] ?? '')) !== '' ? stay_day((string) $in['until'], 'day the licence ends') : null;
    $set = [$name, mb_substr(trim((string) ($in['phone'] ?? '')), 0, 30) ?: null, mb_substr(trim((string) ($in['licence'] ?? '')), 0, 60) ?: null, $until];
    if ($id === '') { $id = (string) dbQueryOne('SELECT UUID() AS u')['u']; dbExecute('INSERT INTO tie_bus_drivers (name, phone, license_number, license_expiry, id, vendor_id) VALUES (?, ?, ?, ?, ?, ?)', [...$set, $id, $vendorId]); }
    else dbExecute('UPDATE tie_bus_drivers SET name = ?, phone = ?, license_number = ?, license_expiry = ? WHERE id = ?', [...$set, $id]);
    return $id;
}

/** Takes a bus or driver off the lists. Refused while trips still to come depend on them. */
function trip_retire(string $vendorId, string $kind, string $id): string
{
    [$table, $col, $name] = $kind === 'bus' ? ['tie_bus_fleet_vehicles', 'vehicle_id', 'reg_number'] : ['tie_bus_drivers', 'driver_id', 'name'];
    $row = dbQueryOne("SELECT * FROM $table WHERE id = ? AND vendor_id = ?", [$id, $vendorId]) ?: throw new RuntimeException('That is not yours.');
    $n = dbCount("SELECT COUNT(*) FROM tie_bus_departures WHERE $col = ? AND status IN ('scheduled', 'boarding') AND departure_at > UTC_TIMESTAMP()", [$id]);
    if ($n) throw new RuntimeException($row[$name] . ' is on ' . $n . ($n === 1 ? ' trip' : ' trips') . ' still to come. Give ' . ($n === 1 ? 'it' : 'them') . ' to another ' . $kind . ' first, in the timetable.');
    dbExecute("UPDATE $table SET status = 'inactive' WHERE id = ?", [$id]);
    dbExecute("UPDATE tie_bus_timetable SET $col = NULL WHERE $col = ? AND vendor_id = ?", [$id, $vendorId]);
    return $row[$name] . ' is off your list.';
}

/* ── Making trips ────────────────────────────────────────────────────────── */

/** Is this bus or driver on another trip at the time? Says which, or '' when free. */
function trip_clash(string $vendorId, ?string $bus, ?string $driver, string $atUtc, int $minutes, string $except = ''): string
{
    $start = strtotime($atUtc . ' UTC'); $end = $start + max(30, $minutes) * 60;
    foreach (dbQuery("SELECT d.id, d.departure_at, d.vehicle_id, d.driver_id, l.title, l.meta FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id WHERE l.vendor_id = ? AND d.status IN ('scheduled', 'boarding', 'departed') AND d.departure_at BETWEEN ? AND ? AND d.id <> ? ORDER BY d.departure_at",
        [$vendorId, gmdate('Y-m-d H:i:s', $start - 2 * 86400), gmdate('Y-m-d H:i:s', $end), $except]) as $o) {
        $s = strtotime($o['departure_at'] . ' UTC'); $e = $s + max(30, trip_route_read($o)['minutes']) * 60;
        if ($s >= $end || $e <= $start) continue;
        $who = $bus && $o['vehicle_id'] === $bus ? (dbQueryOne('SELECT reg_number FROM tie_bus_fleet_vehicles WHERE id = ?', [$bus])['reg_number'] ?? 'That bus') : ($driver && $o['driver_id'] === $driver ? (dbQueryOne('SELECT name FROM tie_bus_drivers WHERE id = ?', [$driver])['name'] ?? 'That driver') : '');
        if ($who !== '') return $who . ' is on ' . $o['title'] . ' at that time (' . uthenga_local_time($o['departure_at'], 'D j M, H:i') . ').';
    }
    return '';
}

function trip_bus(string $vendorId, string $id): array
{
    $b = dbQueryOne('SELECT * FROM tie_bus_fleet_vehicles WHERE id = ? AND vendor_id = ?', [$id, $vendorId]) ?: throw new RuntimeException('Choose one of your buses.');
    if ($b['status'] !== 'active') throw new RuntimeException($b['reg_number'] . ' is being repaired. Choose another bus.');
    return $b;
}

/** Writes a trip's seats afresh from the route and the bus. Only for trips nobody has booked. */
function trip_seats(string $tripId, string $vendorId, string $listingId, ?string $busId): void
{
    $kinds = dbQuery('SELECT * FROM seat_classes WHERE listing_id = ? AND is_active = 1 ORDER BY sort_order, price, id', [$listingId]);
    if (!$kinds) throw new RuntimeException('Set a fare for this route first.');
    $cap = $busId ? (int) (dbQueryOne('SELECT capacity FROM tie_bus_fleet_vehicles WHERE id = ?', [$busId])['capacity'] ?? 0) : 0;
    $sum = array_sum(array_column($kinds, 'total_seats'));
    if (count($kinds) === 1 && $cap) $kinds[0]['total_seats'] = $cap;
    elseif ($cap && $sum > $cap) throw new RuntimeException('This route sells ' . $sum . ' seats, but the bus has ' . $cap . '. Change the seats on the route, or choose a bigger bus.');
    dbExecute('DELETE FROM tie_bus_departure_seats WHERE departure_id = ?', [$tripId]);
    foreach ($kinds as $k) dbExecute('INSERT INTO tie_bus_departure_seats (departure_id, seat_class_id, class_name, price, total_seats, remaining_seats) VALUES (?, ?, ?, ?, ?, ?)', [$tripId, $k['id'], $k['class_name'], $k['price'], $k['total_seats'], $k['total_seats']]);
}

/** Fits a trip that may already have passengers to a bus with $cap seats. */
function trip_fit(string $tripId, int $cap): void
{
    $kinds = dbQuery('SELECT * FROM tie_bus_departure_seats WHERE departure_id = ? ORDER BY price, id FOR UPDATE', [$tripId]);
    $sold = array_sum(array_map(static fn(array $k): int => (int) $k['total_seats'] - (int) $k['remaining_seats'], $kinds));
    if ($sold > $cap) throw new RuntimeException($sold . ' seats are already sold, and that bus has ' . $cap . '. Choose a bigger bus, or move some passengers first.');
    $total = array_sum(array_column($kinds, 'total_seats'));
    if (count($kinds) === 1) { dbExecute('UPDATE tie_bus_departure_seats SET total_seats = ?, remaining_seats = ? WHERE id = ?', [$cap, $cap - $sold, $kinds[0]['id']]); return; }
    // Several kinds: unsold seats are taken off, cheapest kind first, until everyone fits.
    for ($i = 0, $over = $total - $cap; $over > 0 && $i < count($kinds); $i++) {
        $cut = min($over, (int) $kinds[$i]['remaining_seats']); $over -= $cut;
        dbExecute('UPDATE tie_bus_departure_seats SET total_seats = total_seats - ?, remaining_seats = remaining_seats - ? WHERE id = ?', [$cut, $cut, $kinds[$i]['id']]);
    }
}

/** Puts one trip on sale. Returns its id. */
function trip_add(string $vendorId, array $route, string $day, string $time, ?string $bus, ?string $driver, ?int $timetable = null): string
{
    if (!$route['is_active']) throw new RuntimeException('This route is not on sale. Put it back on sale first.');
    $at = trip_utc($day, $time);
    if (strtotime($at . ' UTC') <= time()) throw new RuntimeException('That time has passed. Choose a later one.');
    if ($bus) trip_bus($vendorId, $bus);
    if ($driver && !dbQueryOne("SELECT id FROM tie_bus_drivers WHERE id = ? AND vendor_id = ? AND status = 'active'", [$driver, $vendorId])) throw new RuntimeException('Choose one of your drivers.');
    if ($clash = trip_clash($vendorId, $bus, $driver, $at, (int) $route['minutes'])) throw new RuntimeException($clash . ' Choose another one.');
    return stay_once(static function () use ($vendorId, $route, $at, $bus, $driver, $timetable, $day): string {
        $id = UthengaTieBusOperationsContracts::newUuid();
        dbExecute('INSERT INTO tie_bus_departures (id, listing_id, departure_at, arrival_estimate, vehicle_id, driver_id, timetable_id, timetable_day) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $route['id'], $at, $route['minutes'] ? gmdate('Y-m-d H:i:s', strtotime($at . ' UTC') + $route['minutes'] * 60) : null, $bus ?: null, $driver ?: null, $timetable, $timetable ? $day : null]);
        trip_seats($id, $vendorId, $route['id'], $bus);
        return $id;
    });
}

function trip_timetable(string $vendorId): array
{
    return dbQuery('SELECT * FROM tie_bus_timetable WHERE vendor_id = ? AND is_active = 1 AND (ends_on IS NULL OR ends_on >= ?) ORDER BY leaves, id', [$vendorId, uthenga_malawi('Y-m-d')]);
}

/** One trip, or a time that repeats every week. @return array{0:bool,1:string} whether all went well, and what to say */
function trip_plan(string $vendorId, array $in): array
{
    $route = trip_route($vendorId, (string) ($in['route'] ?? ''));
    $time = trip_time($in['time'] ?? ''); $bus = (string) ($in['bus'] ?? ''); $driver = (string) ($in['driver'] ?? '') ?: null;
    if ($bus === '') throw new RuntimeException('Choose the bus. Seats go on sale once we know how many it has.');
    $b = trip_bus($vendorId, $bus); $today = uthenga_malawi('Y-m-d');
    $from = stay_day((string) ($in['from'] ?? ''), 'day');
    if ($from < $today) throw new RuntimeException('That day has passed. Choose today or later.');
    if (($in['often'] ?? 'weekly') === 'once') {
        if ($from > date('Y-m-d', strtotime($today . ' +180 days'))) throw new RuntimeException('Add trips up to six months ahead.');
        trip_add($vendorId, $route, $from, $time, $bus, $driver); trip_meta($route['id']); uthenga_cache_invalidate();
        return [true, trip_name($route) . ' on ' . date('l j F', strtotime($from)) . ' at ' . $time . ' is on sale with ' . $b['capacity'] . ' seats.'];
    }
    $days = array_values(array_intersect(array_keys(TRIP_DAYS), array_map('intval', (array) ($in['days'] ?? []))));
    if (!$days) throw new RuntimeException('Tick the days it runs.');
    $until = trim((string) ($in['until'] ?? '')) !== '' ? stay_day((string) $in['until'], 'last day') : null;
    if ($until && $until < $from) throw new RuntimeException('The last day is before the first.');
    if ($driver && !dbQueryOne("SELECT id FROM tie_bus_drivers WHERE id = ? AND vendor_id = ? AND status = 'active'", [$driver, $vendorId])) throw new RuntimeException('Choose one of your drivers.');
    $id = (int) ($in['time_id'] ?? 0); $kept = 0;
    if ($id) {
        $old = dbQueryOne('SELECT * FROM tie_bus_timetable WHERE id = ? AND vendor_id = ?', [$id, $vendorId]) ?: throw new RuntimeException('That time is not yours.');
        trip_clear($old);
        $kept = dbCount("SELECT COUNT(*) FROM tie_bus_departures WHERE timetable_id = ? AND status = 'scheduled' AND departure_at > UTC_TIMESTAMP()", [$id]);
        dbExecute('UPDATE tie_bus_timetable SET listing_id = ?, leaves = ?, days = ?, vehicle_id = ?, driver_id = ?, starts_on = ?, ends_on = ?, filled_to = NULL, is_active = 1 WHERE id = ?', [$route['id'], $time, implode(',', $days), $bus, $driver, $from, $until, $id]);
    } else {
        if (dbQueryOne('SELECT id FROM tie_bus_timetable WHERE vendor_id = ? AND listing_id = ? AND leaves = ? AND is_active = 1 AND vehicle_id = ? AND (ends_on IS NULL OR ends_on >= ?)', [$vendorId, $route['id'], $time . ':00', $bus, $from])) throw new RuntimeException('That bus already has this time on this route. Change that one instead.');
        dbExecute('INSERT INTO tie_bus_timetable (vendor_id, listing_id, leaves, days, vehicle_id, driver_id, starts_on, ends_on) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$vendorId, $route['id'], $time, implode(',', $days), $bus, $driver, $from, $until]);
        $id = (int) dbLastId();
    }
    [$made, $not] = trip_fill($vendorId, $id);
    trip_meta($route['id']); uthenga_cache_invalidate();
    $say = trip_name($route) . ' at ' . $time . ', ' . trip_days_words(implode(',', $days)) . '. ' . ($made ? $made . ($made === 1 ? ' trip is' : ' trips are') . ' on sale now, and more are added by themselves.' : 'No trip could be added yet.');
    if ($kept) $say .= ' ' . $kept . ($kept === 1 ? ' trip that already has passengers stays as it was.' : ' trips that already have passengers stay as they were.');
    if ($not) $say .= ' Not added: ' . implode(' ', array_slice($not, 0, 2)) . (count($not) > 2 ? ' And ' . (count($not) - 2) . ' more.' : '');
    return [!$not, $say];
}

/** Takes away the trips a weekly time made that nobody has booked. */
function trip_clear(array $time): int
{
    $n = 0;
    foreach (trip_empty((string) $time['listing_id'], (int) $time['id']) as $d) { dbExecute('DELETE FROM tie_bus_departure_seats WHERE departure_id = ?', [$d['id']]); dbExecute('DELETE FROM tie_bus_departures WHERE id = ?', [$d['id']]); $n++; }
    return $n;
}

function trip_stop(string $vendorId, int $id): string
{
    $t = dbQueryOne('SELECT * FROM tie_bus_timetable WHERE id = ? AND vendor_id = ?', [$id, $vendorId]) ?: throw new RuntimeException('That time is not yours.');
    dbExecute('UPDATE tie_bus_timetable SET is_active = 0 WHERE id = ?', [$id]);
    trip_clear($t); trip_meta((string) $t['listing_id']); uthenga_cache_invalidate();
    $left = dbCount("SELECT COUNT(*) FROM tie_bus_departures WHERE timetable_id = ? AND status IN ('scheduled', 'boarding') AND departure_at > UTC_TIMESTAMP()", [$id]);
    return 'The ' . substr((string) $t['leaves'], 0, 5) . ' is off the timetable.' . ($left ? ' ' . $left . ($left === 1 ? ' trip has' : ' trips have') . ' passengers, so ' . ($left === 1 ? 'it still runs' : 'they still run') . '. Cancel ' . ($left === 1 ? 'it' : 'them') . ' one by one if not, and we tell the passengers.' : '');
}

/** What other pages say about when this route runs. */
function trip_meta(string $listingId): void
{
    $l = dbQueryOne('SELECT meta FROM listings WHERE id = ?', [$listingId]); if (!$l) return;
    $m = json_decode((string) $l['meta'], true) ?: [];
    $times = dbQuery('SELECT leaves, days FROM tie_bus_timetable WHERE listing_id = ? AND is_active = 1 ORDER BY leaves', [$listingId]);
    if (!$times) return;
    $days = []; foreach ($times as $t) foreach (explode(',', $t['days']) as $d) $days[(int) $d] = TRIP_DAYS[(int) $d] ?? '';
    ksort($days);
    $m['scheduleDays'] = array_values($days); $m['departureTime'] = substr((string) $times[0]['leaves'], 0, 5);
    $m['arrivalTime'] = !empty($m['minutes']) ? date('H:i', strtotime('2020-01-01 ' . $m['departureTime']) + (int) $m['minutes'] * 60) : '';
    dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $listingId]);
}

/** Makes the trips of the weekly times up to three weeks ahead. Safe to call often. @return array{0:int,1:list<string>} */
function trip_fill(string $vendorId = '', int $only = 0): array
{
    if (!uthenga_table_exists('tie_bus_timetable')) return [0, []];
    $today = uthenga_malawi('Y-m-d'); $last = date('Y-m-d', strtotime($today . ' +' . TRIP_AHEAD . ' days')); $made = 0; $not = [];
    $where = 'is_active = 1 AND (ends_on IS NULL OR ends_on >= ?) AND (filled_to IS NULL OR filled_to < ?)'; $args = [$today, $last];
    if ($vendorId !== '') { $where .= ' AND vendor_id = ?'; $args[] = $vendorId; }
    if ($only) { $where .= ' AND id = ?'; $args[] = $only; }
    foreach (dbQuery("SELECT * FROM tie_bus_timetable WHERE $where LIMIT 200", $args) as $t) {
        try { $route = trip_route((string) $t['vendor_id'], (string) $t['listing_id']); } catch (RuntimeException) { continue; }
        if (!$route['is_active'] || vendorStanding((string) $t['vendor_id']) !== 'approved') continue;
        $days = array_map('intval', explode(',', $t['days'])); $time = substr((string) $t['leaves'], 0, 5);
        for ($d = max($today, (string) $t['starts_on'], $t['filled_to'] ? date('Y-m-d', strtotime($t['filled_to'] . ' +1 day')) : ''); $d <= $last && (!$t['ends_on'] || $d <= $t['ends_on']); $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            if (!in_array((int) date('N', strtotime($d)), $days, true) || strtotime(trip_utc($d, $time) . ' UTC') <= time() + 600) continue;
            if (dbQueryOne('SELECT id FROM tie_bus_departures WHERE timetable_id = ? AND timetable_day = ?', [$t['id'], $d])) continue;
            try { trip_add((string) $t['vendor_id'], $route, $d, $time, $t['vehicle_id'] ?: null, $t['driver_id'] ?: null, (int) $t['id']); $made++; }
            catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1062) throw $e; }
            catch (RuntimeException $problem) { $not[] = date('j M', strtotime($d)) . ': ' . $problem->getMessage(); }
        }
        dbExecute('UPDATE tie_bus_timetable SET filled_to = ? WHERE id = ?', [$last, $t['id']]);
    }
    return [$made, $not];
}

/** Once a day, by whoever comes first: fills the timetable and closes trips that are long over. */
function trip_daily(): void
{
    if (!uthenga_table_exists('tie_bus_timetable')) return;
    $mark = __DIR__ . '/../cache/trips_day'; $today = uthenga_malawi('Y-m-d H'); // each hour is cheap, and keeps late sellers right
    if (@file_get_contents($mark) === $today) return;
    @file_put_contents($mark, $today, LOCK_EX);
    try {
        trip_fill();
        // Seats held for a payment that never came go back on sale: half an hour for a phone prompt, a day for a bank transfer.
        foreach (dbQuery("SELECT b.id, b.quantity, b.details FROM bookings b INNER JOIN transactions x ON x.booking_id = b.id WHERE b.listing_type = 'transport' AND b.payment_status = 'Pending' AND b.booking_status = 'pending_payment' AND b.booked_at < DATE_SUB(NOW(), INTERVAL IF(x.payment_channel = 'bank_transfer', 1440, 30) MINUTE)") as $b) {
            if (dbExecuteAffected("UPDATE bookings SET payment_status = 'Failed', booking_status = 'expired', details = JSON_SET(details, '$.seats_released', TRUE) WHERE id = ? AND payment_status = 'Pending' AND booking_status = 'pending_payment'", [$b['id']]) !== 1) continue;
            dbExecute('UPDATE tie_bus_departure_seats SET remaining_seats = LEAST(remaining_seats + ?, total_seats) WHERE id = ?', [$b['quantity'], (int) ((json_decode((string) $b['details'], true) ?: [])['departure_seat_id'] ?? 0)]);
        }
        dbExecute("UPDATE tie_bus_departures SET status = 'completed' WHERE status IN ('scheduled', 'boarding', 'departed') AND COALESCE(arrival_estimate, DATE_ADD(departure_at, INTERVAL 6 HOUR)) < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 HOUR)");
        // Taxi trips keep Malawi time. A driver who forgot to press "We have arrived" is not left with yesterday's trip on top.
        foreach (dbQuery("SELECT id, driver_id FROM ride_sharing_trips WHERE status IN ('open', 'full') AND departure_datetime < ? LIMIT 200", [date('Y-m-d H:i:s', uthenga_malawi_now() - 12 * 3600)]) as $t) { require_once __DIR__ . '/shared_taxi.php'; try { UthengaTaxi::finish((string) $t['id'], (string) $t['driver_id']); } catch (RuntimeException) { /* already closed */ } }
    } catch (Throwable $e) { error_log('[Trips] ' . $e->getMessage()); }
}

/* ── Passengers ──────────────────────────────────────────────────────────── */

/** Sells seats at the office or by phone. The money is the company's own and never passes through Uthenga. Returns the booking's id. */
function trip_sell(string $vendorId, string $tripId, array $in): string
{
    $names = array_values(array_filter(array_map(static fn($n): string => mb_substr(trim((string) $n), 0, 120), (array) ($in['names'] ?? [])), static fn(string $n): bool => $n !== ''));
    $many = max(1, (int) ($in['many'] ?? 1)); $phone = mb_substr(trim((string) ($in['phone'] ?? '')), 0, 30);
    if (!$names) throw new RuntimeException('Enter the passenger’s name.');
    if ($many > 20) throw new RuntimeException('Sell up to 20 seats at a time.');
    while (count($names) < $many) $names[] = $names[0];
    return stay_once(static function () use ($vendorId, $tripId, $in, $names, $many, $phone): string {
        $t = trip_one($vendorId, $tripId);
        if (!$t['open']) throw new RuntimeException('This trip is closed, so no more seats can be sold.');
        $kind = null; foreach ($t['kinds'] as $k) if ((int) $k['id'] === (int) ($in['kind'] ?? 0) || count($t['kinds']) === 1) $kind = $k;
        if (!$kind) throw new RuntimeException('Choose the kind of seat.');
        if (dbExecuteAffected('UPDATE tie_bus_departure_seats SET remaining_seats = remaining_seats - ? WHERE id = ? AND remaining_seats >= ?', [$many, $kind['id'], $many]) !== 1) {
            $left = (int) dbQueryOne('SELECT remaining_seats FROM tie_bus_departure_seats WHERE id = ?', [$kind['id']])['remaining_seats'];
            throw new RuntimeException($left ? 'Only ' . $left . ($left === 1 ? ' seat is' : ' seats are') . ' left.' : 'This trip is full.');
        }
        $seats = array_values(array_filter(array_map('trim', explode(',', (string) ($in['seat'] ?? '')))));
        foreach ($seats as $s) if (dbQueryOne("SELECT id FROM tie_bus_tickets WHERE departure_id = ? AND status <> 'cancelled' AND UPPER(seat_label) = ?", [$tripId, mb_strtoupper($s)])) throw new RuntimeException('Seat ' . $s . ' is taken.');
        $paid = !empty($in['owes']) ? 0 : 1; $how = in_array($in['how'] ?? '', STAY_PAID_BY, true) ? $in['how'] : 'Cash';
        $id = 'BKG-' . strtoupper(bin2hex(random_bytes(6)));
        $details = ['departure_id' => $tripId, 'departure_seat_id' => (int) $kind['id'], 'departure_at' => $t['departure_at'], 'desk' => ['paid' => (bool) $paid, 'how' => $paid ? $how : ''], 'passengers' => array_map(static fn(string $n): array => ['name' => $n, 'phone' => $phone], $names)];
        dbExecute("INSERT INTO bookings (id, listing_id, seat_class_id, quantity, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, details, currency, total_price, payment_status, payment_gateway, booking_status, qr_code, booked_at, confirmed_at) VALUES (?, ?, ?, ?, ?, ?, 'transport', ?, ?, '', ?, 'MWK', ?, 'Pending', 'desk', 'confirmed', ?, NOW(), NOW())",
            [$id, $t['listing_id'], $kind['seat_class_id'], $many, $t['title'], $t['photo'], $vendorId, $names[0], json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (float) $kind['price'] * $many, 'UTHENGA-' . $id]);
        for ($i = 0; $i < $many; $i++) {
            $ticket = 'UTH-BUS-' . strtoupper(bin2hex(random_bytes(4))); $token = bin2hex(random_bytes(24));
            dbExecute("INSERT INTO tie_bus_tickets (id, booking_id, departure_id, departure_seat_id, passenger_name, passenger_phone, seat_label, vehicle_reg_number, vehicle_make_model, qr_token, verification_signature, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'issued')",
                [$ticket, $id, $tripId, $kind['id'], $names[$i], $phone ?: null, isset($seats[$i]) ? mb_substr(mb_strtoupper($seats[$i]), 0, 20) : null, $t['reg_number'], $t['make_model'], $token, UthengaTieBusOperationsContracts::ticketSignature($ticket, $token)]);
        }
        return $id;
    });
}

function trip_ticket(string $vendorId, string $ticket): array
{
    return dbQueryOne('SELECT t.*, l.vendor_id, l.title, d.departure_at, d.status AS trip_status, d.listing_id, b.customer_id, b.payment_gateway, b.payment_status, b.total_price, b.quantity, b.details, b.customer_name, b.customer_email, b.listing_title FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id INNER JOIN listings l ON l.id = d.listing_id LEFT JOIN bookings b ON b.id = t.booking_id WHERE t.id = ? AND l.vendor_id = ? FOR UPDATE', [strtoupper($ticket), $vendorId]) ?: throw new RuntimeException('That passenger is not on your buses.');
}

/** Ticks a passenger on or off by name, for when the phone cannot scan. */
function trip_board(string $vendorId, string $ticket, bool $on): string
{
    return stay_once(static function () use ($vendorId, $ticket, $on): string {
        $t = trip_ticket($vendorId, $ticket);
        if ($t['status'] === 'cancelled') throw new RuntimeException('That seat was cancelled.');
        if ($on && uthenga_local_time($t['departure_at'], 'Y-m-d') > uthenga_malawi('Y-m-d')) throw new RuntimeException('This trip is not today.');
        if (in_array($t['trip_status'], ['cancelled', 'completed'], true)) throw new RuntimeException('This trip is closed.');
        dbExecute('UPDATE tie_bus_tickets SET status = ?, boarded_at = ?, boarded_by = ? WHERE id = ?', [$on ? 'boarded' : 'issued', $on ? gmdate('Y-m-d H:i:s') : null, $on ? $vendorId : null, $t['id']]);
        return $t['passenger_name'] . ($on ? ' is on board.' : ' is off the bus again.');
    });
}

/** Someone who owed the fare has paid it. One booking is paid as a whole. */
function trip_paid(string $vendorId, string $ticket, string $how): string
{
    return stay_once(static function () use ($vendorId, $ticket, $how): string {
        $t = trip_ticket($vendorId, $ticket); $x = json_decode((string) $t['details'], true) ?: [];
        if ($t['payment_gateway'] !== 'desk' || $t['status'] === 'cancelled' || !empty($x['desk']['paid'])) throw new RuntimeException('There is nothing left to pay for this seat.');
        $x['desk'] = ['paid' => true, 'how' => in_array($how, STAY_PAID_BY, true) ? $how : 'Cash'];
        dbExecute('UPDATE bookings SET details = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $t['booking_id']]);
        return $t['customer_name'] . ' has paid' . ((int) $t['quantity'] > 1 ? ' for all ' . $t['quantity'] . ' seats' : '') . '.';
    });
}

/** Tells the passengers of these tickets. Gives back those we could not reach, as "Name 0991…". */
function trip_tell(array $people, string $vendorId, string $title, callable $words): array
{
    $ring = []; $done = [];
    foreach ($people as $p) {
        $account = (string) ($p['customer_id'] ?? '');
        if ($account !== '' && $account !== $vendorId) {
            if (isset($done[$p['booking_id']])) continue;
            $done[$p['booking_id']] = true;
            if (uthenga_tell($account, 'transport', $title, $words($p))) continue;
        }
        $key = preg_replace('/\D/', '', (string) $p['passenger_phone']) ?: $p['passenger_name'];
        $ring[$key] = $p['passenger_name'] . ($p['passenger_phone'] ? ' ' . $p['passenger_phone'] : '');
    }
    return array_values($ring);
}

function trip_ring_words(array $ring): string
{
    return $ring ? ' Please ring ' . implode(', ', array_slice($ring, 0, 6)) . (count($ring) > 6 ? ' and ' . (count($ring) - 6) . ' more on the list' : '') . ', who did not book online.' : '';
}

/** Gives the money back for seats the company cancelled: the office for online payments, the company itself for cash. */
function trip_money_back(array $rows, string $why): void
{
    $by = []; foreach ($rows as $r) $by[$r['booking_id']][] = $r;
    foreach ($by as $id => $seats) {
        $b = dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$id]); if (!$b) continue;
        $left = dbCount("SELECT COUNT(*) FROM tie_bus_tickets WHERE booking_id = ? AND status <> 'cancelled'", [$id]);
        if ($left === 0) dbExecute("UPDATE bookings SET booking_status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$id]);
        if (strtolower((string) $b['payment_status']) === 'paid' && $b['payment_gateway'] !== 'desk') {
            $say = $why . ' ' . ($left === 0 ? 'The passenger is due everything back.' : count($seats) . ' of ' . $b['quantity'] . ' seats were cancelled, so ' . formatMWK(giveback_unit($b) * count($seats)) . ' is due back.');
            $made = uthenga_create_refund_ticket($b, $say);
            // More seats of a booking the office is already looking at: the same request grows.
            if (!$made['created']) { dbExecute('UPDATE support_tickets SET message = ? WHERE id = ?', [(dbQueryOne('SELECT message FROM support_tickets WHERE id = ?', [$made['ticket_id']])['message'] ?? '') . "\n\n" . $say, $made['ticket_id']]); uthenga_office_notice('support.view', 'More seats to refund', $b['customer_name'] . ', ' . $b['listing_title'] . '. ' . $say, 'admin/support.php'); }
        }
    }
}

/** The company takes one passenger off. */
function trip_drop(string $vendorId, string $ticket): string
{
    $t = stay_once(static function () use ($vendorId, $ticket): array {
        $t = trip_ticket($vendorId, $ticket);
        if ($t['status'] === 'cancelled') throw new RuntimeException('That seat is already cancelled.');
        if ($t['status'] === 'boarded') throw new RuntimeException('That passenger is on board. Take them off the bus first.');
        dbExecute("UPDATE tie_bus_tickets SET status = 'cancelled' WHERE id = ?", [$t['id']]);
        dbExecute('UPDATE tie_bus_departure_seats SET remaining_seats = LEAST(remaining_seats + 1, total_seats) WHERE id = ?', [$t['departure_seat_id']]);
        return $t;
    });
    trip_money_back([$t], uthenga_vendor_business_name($vendorId) . ' cancelled a seat.');
    $desk = $t['payment_gateway'] === 'desk';
    $ring = trip_tell([$t], $vendorId, 'Your bus seat was cancelled', static fn(array $p): string => $t['title'] . ', ' . trip_when($t['departure_at']) . ', for ' . $t['passenger_name'] . '. You will get your money back.');
    return $t['passenger_name'] . '’s seat is free to sell again.' . ($desk ? ' If they paid you, give it back to them.' : ' Our office sends their money back.') . trip_ring_words($ring);
}

/** Puts a passenger on another trip of the same route. */
function trip_move(string $vendorId, string $ticket, string $to): string
{
    [$t, $new] = stay_once(static function () use ($vendorId, $ticket, $to): array {
        $t = trip_ticket($vendorId, $ticket); $new = trip_one($vendorId, $to);
        if (!in_array($t['status'], ['issued', 'no_show'], true)) throw new RuntimeException('Only a passenger who has not travelled can be moved.');
        if ($new['listing_id'] !== $t['listing_id'] || !$new['open'] || $new['id'] === $t['departure_id']) throw new RuntimeException('Choose another trip on the same route.');
        $was = dbQueryOne('SELECT class_name FROM tie_bus_departure_seats WHERE id = ?', [$t['departure_seat_id']])['class_name'] ?? '';
        $kind = null; foreach ($new['kinds'] as $k) if ($k['class_name'] === $was || count($new['kinds']) === 1) $kind = $k;
        if (!$kind || dbExecuteAffected('UPDATE tie_bus_departure_seats SET remaining_seats = remaining_seats - 1 WHERE id = ? AND remaining_seats >= 1', [$kind['id']]) !== 1) throw new RuntimeException('That trip has no ' . mb_strtolower($was ?: 'seat') . ' left.');
        dbExecute('UPDATE tie_bus_departure_seats SET remaining_seats = LEAST(remaining_seats + 1, total_seats) WHERE id = ?', [$t['departure_seat_id']]);
        dbExecute("UPDATE tie_bus_tickets SET departure_id = ?, departure_seat_id = ?, seat_label = NULL, vehicle_reg_number = ?, vehicle_make_model = ?, status = 'issued' WHERE id = ?", [$new['id'], $kind['id'], $new['reg_number'], $new['make_model'], $t['id']]);
        if ((int) $t['quantity'] === 1) { $x = ['departure_id' => $new['id'], 'departure_seat_id' => (int) $kind['id'], 'departure_at' => $new['departure_at']] + (json_decode((string) $t['details'], true) ?: []); dbExecute('UPDATE bookings SET details = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $t['booking_id']]); }
        return [$t, $new];
    });
    $ring = trip_tell([$t], $vendorId, 'Your bus was changed', static fn(array $p): string => $t['passenger_name'] . ' now travels ' . $t['title'] . ' on ' . trip_when($new['departure_at']) . '. The same ticket works.');
    return $t['passenger_name'] . ' now travels on ' . trip_when($new['departure_at']) . '.' . trip_ring_words($ring);
}

/* ── Running a trip ──────────────────────────────────────────────────────── */

/** Changes the time, the bus or the driver, and tells passengers what matters to them. */
function trip_change(string $vendorId, string $id, array $in): string
{
    $t = trip_one($vendorId, $id);
    if (!$t['open']) throw new RuntimeException('This trip is closed.');
    $at = trip_utc(stay_day((string) ($in['day'] ?? $t['day']), 'day'), trip_time($in['time'] ?? $t['time']));
    $bus = (string) ($in['bus'] ?? $t['vehicle_id']) ?: null; $driver = (string) ($in['driver'] ?? $t['driver_id']) ?: null;
    if ($at !== $t['departure_at'] && strtotime($at . ' UTC') < time() - 900) throw new RuntimeException('That time has passed. Choose a later one.');
    $b = $bus && $bus !== $t['vehicle_id'] ? trip_bus($vendorId, $bus) : null;
    if ($driver && !dbQueryOne('SELECT id FROM tie_bus_drivers WHERE id = ? AND vendor_id = ?', [$driver, $vendorId])) throw new RuntimeException('Choose one of your drivers.');
    if (!$bus && $t['seats'] !== $t['left']) throw new RuntimeException('Passengers have booked, so the trip needs a bus.');
    if (($at !== $t['departure_at'] || $bus !== $t['vehicle_id'] || $driver !== $t['driver_id']) && ($clash = trip_clash($vendorId, $bus, $driver, $at, (int) $t['minutes'], $id))) throw new RuntimeException($clash);
    stay_once(static function () use ($t, $id, $at, $bus, $driver, $b): void {
        if ($b) trip_fit($id, (int) $b['capacity']);
        dbExecute('UPDATE tie_bus_departures SET departure_at = ?, arrival_estimate = ?, vehicle_id = ?, driver_id = ? WHERE id = ?', [$at, $t['minutes'] ? gmdate('Y-m-d H:i:s', strtotime($at . ' UTC') + $t['minutes'] * 60) : null, $bus, $driver, $id]);
        if ($b) dbExecute("UPDATE tie_bus_tickets SET vehicle_reg_number = ?, vehicle_make_model = ? WHERE departure_id = ? AND status <> 'cancelled'", [$b['reg_number'], $b['make_model'], $id]);
    });
    uthenga_cache_invalidate();
    $moved = $at !== $t['departure_at']; $people = trip_people($id);
    if (!$people || (!$moved && !$b)) return 'Saved.';
    $ring = trip_tell($people, $vendorId, $moved ? 'Your bus leaves at a different time' : 'Your bus was changed', static fn(array $p): string => trip_name($t) . ($moved ? ' now leaves on ' . trip_when($at) . ', not ' . uthenga_local_time($t['departure_at'], 'H:i') . '.' : ', ' . trip_when($at) . '.') . ($b ? ' The bus is ' . $b['reg_number'] . '.' : '') . ' The same ticket works.');
    return 'Saved, and the passengers who booked online have been told.' . trip_ring_words($ring);
}

/** Everyone is on and the bus goes. Seats stop selling, and those who did not come are marked. */
function trip_leave(string $vendorId, string $id): string
{
    $t = trip_one($vendorId, $id);
    if (!$t['open']) throw new RuntimeException('This trip has already left or was cancelled.');
    if (strtotime($t['departure_at'] . ' UTC') > time() + 3600) throw new RuntimeException('It is more than an hour before this trip leaves. Change its time first if it goes early.');
    $came = dbCount("SELECT COUNT(*) FROM tie_bus_tickets WHERE departure_id = ? AND status = 'boarded'", [$id]);
    stay_once(static function () use ($id, $came): void {
        dbExecute("UPDATE tie_bus_departures SET status = 'departed' WHERE id = ?", [$id]);
        // If nobody was ticked at all, nobody was checked, and nobody can be said to have missed it.
        if ($came) dbExecute("UPDATE tie_bus_tickets SET status = 'no_show' WHERE departure_id = ? AND status = 'issued'", [$id]);
        dbExecute("UPDATE tie_bus_boarding_sessions SET status = 'stopped', stopped_at = NOW() WHERE departure_id = ? AND status = 'active'", [$id]);
    });
    $missed = dbCount("SELECT COUNT(*) FROM tie_bus_tickets WHERE departure_id = ? AND status = 'no_show'", [$id]);
    return 'The bus has left' . ($came ? ' with ' . $came . ' on board' . ($missed ? ', and ' . $missed . ' did not come' : '') : '') . '.';
}

function trip_arrive(string $vendorId, string $id): string
{
    $t = trip_one($vendorId, $id);
    if ($t['status'] !== 'departed') throw new RuntimeException('This trip has not left yet.');
    dbExecute("UPDATE tie_bus_departures SET status = 'completed' WHERE id = ?", [$id]);
    dbExecute("UPDATE bookings SET booking_status = 'completed', completed_at = NOW() WHERE LOWER(payment_status) = 'paid' AND LOWER(booking_status) = 'confirmed' AND id IN (SELECT booking_id FROM tie_bus_tickets WHERE departure_id = ? AND status = 'boarded')", [$id]);
    return 'Trip finished.';
}

/** The trip does not run. Every passenger is told, and everyone who paid gets it back. */
function trip_cancel(string $vendorId, string $id, string $why): string
{
    $why = mb_substr(trim($why), 0, 200);
    [$t, $gone] = stay_once(static function () use ($vendorId, $id, $why): array {
        $t = trip_one($vendorId, $id);
        if (!$t['open']) throw new RuntimeException('This trip has already left or was cancelled.');
        $gone = array_values(array_filter(trip_people($id), static fn(array $p): bool => in_array($p['status'], ['issued', 'boarded'], true))); // even those already sitting in the bus
        dbExecute("UPDATE tie_bus_tickets SET status = 'cancelled' WHERE departure_id = ? AND status IN ('issued', 'boarded')", [$id]);
        dbExecute("UPDATE tie_bus_departures SET status = 'cancelled', notes = ? WHERE id = ?", [trim(($t['notes'] ? $t['notes'] . "\n" : '') . ($why !== '' ? 'Cancelled: ' . $why : 'Cancelled')), $id]);
        return [$t, $gone];
    });
    trip_money_back($gone, uthenga_vendor_business_name($vendorId) . ' cancelled ' . trip_name($t) . ', ' . trip_when($t['departure_at']) . '.');
    $ring = trip_tell($gone, $vendorId, 'Your bus was cancelled', static fn(array $p): string => trip_name($t) . ', ' . trip_when($t['departure_at']) . ', will not run. ' . ($why !== '' ? rtrim($why, '.') . '. ' : '') . 'You will get all your money back.');
    uthenga_cache_invalidate();
    if (!$gone) return 'The trip is cancelled. Nobody had booked it.';
    $cash = count(array_filter($gone, static fn(array $p): bool => $p['payment_gateway'] === 'desk'));
    return 'The trip is cancelled.' . (count($gone) > $cash ? ' Passengers who booked online have been told, and our office sends their money back.' : '') . ($cash ? ' Give back the money of those who paid you.' : '') . trip_ring_words($ring);
}

/** Passengers across every trip, newest trip first. */
function trip_find(string $vendorId, string $find): array
{
    $like = '%' . addcslashes($find, '%_\\') . '%';
    return dbQuery("SELECT t.*, d.departure_at, d.status AS trip_status, l.title, s.price, b.payment_gateway FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id INNER JOIN listings l ON l.id = d.listing_id INNER JOIN tie_bus_departure_seats s ON s.id = t.departure_seat_id LEFT JOIN bookings b ON b.id = t.booking_id
        WHERE l.vendor_id = ? AND (t.passenger_name LIKE ? OR t.passenger_phone LIKE ? OR t.id LIKE ? OR t.booking_id LIKE ?) ORDER BY d.departure_at DESC, t.passenger_name LIMIT 200", [$vendorId, $like, $like, $like, $like]);
}
