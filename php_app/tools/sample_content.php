<?php
/**
 * Sample listings with pictures and tickets, for trying the platform out.
 *
 *   php tools/sample_content.php install   add them, or refresh their dates
 *   php tools/sample_content.php remove    take every trace of them away
 *
 * Businesses, events and people here are invented, and the pictures were drawn
 * for Uthenga. Every row belongs to an owner whose id starts with "smp-", so the
 * set can be removed cleanly, and outside development nobody can pay for one.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER += ['HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'];
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/restoration_helpers.php';
require_once __DIR__ . '/../includes/tie/bootstrap.php';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['install', 'remove'], true)) { echo "Use: php tools/sample_content.php install|remove\n"; exit(1); }

$removeAll = static function (): void {
    $listings = "(SELECT id FROM (SELECT id FROM listings WHERE vendor_id LIKE 'smp-%') x)";
    $bookings = "(SELECT id FROM (SELECT id FROM bookings WHERE listing_id IN $listings OR customer_id LIKE 'smp-%') y)";
    foreach (["DELETE FROM checkin_scans WHERE listing_id IN $listings", "DELETE FROM event_ticket_audit WHERE listing_id IN $listings", "DELETE FROM event_tickets WHERE booking_id IN $bookings",
        "DELETE FROM tie_bus_boarding_scans WHERE ticket_id IN (SELECT id FROM tie_bus_tickets WHERE booking_id IN $bookings)", "DELETE FROM tie_bus_tickets WHERE booking_id IN $bookings", "DELETE FROM transactions WHERE booking_id IN $bookings", "DELETE FROM bookings WHERE id IN $bookings",
        "DELETE FROM tie_bus_departure_seats WHERE departure_id IN (SELECT id FROM tie_bus_departures WHERE listing_id IN $listings)", "DELETE FROM tie_bus_departures WHERE listing_id IN $listings",
        "DELETE FROM seat_classes WHERE listing_id IN $listings", "DELETE FROM room_types WHERE listing_id IN $listings", "DELETE FROM ticket_types WHERE listing_id IN $listings", "DELETE FROM reviews WHERE listing_id IN $listings", "DELETE FROM wishlist WHERE listing_id IN $listings",
        "DELETE FROM tie_events_schedule_occurrences WHERE event_id IN (SELECT id FROM tie_events_events WHERE vendor_id LIKE 'smp-%')", "DELETE FROM tie_events_events WHERE vendor_id LIKE 'smp-%'",
        "DELETE FROM tie_bus_fleet_vehicles WHERE vendor_id LIKE 'smp-%'", "DELETE FROM tie_bus_drivers WHERE vendor_id LIKE 'smp-%'",
        "DELETE FROM payment_requests WHERE vendor_id LIKE 'smp-%'", "DELETE FROM vendor_counter_codes WHERE vendor_id LIKE 'smp-%'",
        "DELETE FROM ride_sharing_bookings WHERE trip_id IN (SELECT id FROM ride_sharing_trips WHERE driver_id LIKE 'smp-%')", "DELETE FROM ride_sharing_trips WHERE driver_id LIKE 'smp-%'",
        "DELETE FROM car_rental_listings WHERE vehicle_name LIKE '%(sample)'",
        "DELETE FROM listings WHERE vendor_id LIKE 'smp-%'", "DELETE FROM users WHERE id LIKE 'smp-%'"] as $sql) dbExecute($sql);
};
$pdo->beginTransaction();
try {
    $removeAll();
    if ($mode === 'remove') { $pdo->commit(); uthenga_cache_invalidate(); echo "Sample content removed.\n"; exit; }

    $password = bin2hex(random_bytes(5));
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $user = static function (string $id, string $name, string $role) use ($hash): void {
        dbExecute('INSERT INTO users (id, name, email, phone, password_hash, role, is_approved, email_verified_at, joined_date) VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), CURDATE())',
            [$id, $name, substr($id, 4) . '@sample.uthenga.test', '+2650000' . substr((string) crc32($id), 0, 5), $hash, $role]);
    };
    $user('smp-events', 'Tikumane Events (sample)', ROLE_EVENT_ORG);
    $user('smp-coaches', 'Mtunda Coaches (sample)', ROLE_TRANSPORT);
    $user('smp-stays', 'Khonde Stays (sample)', ROLE_HOTEL_MGR);
    $user('smp-tours', 'Ulendo Trails (sample)', ROLE_TOUR_OP);
    $guests = ['smp-chikondi' => 'Chikondi Sample', 'smp-thoko' => 'Thoko Sample', 'smp-yamikani' => 'Yamikani Sample', 'smp-alinafe' => 'Alinafe Sample'];
    foreach ($guests as $id => $name) $user($id, $name, ROLE_CUSTOMER);

    $picture = static fn(string $name): string => BASE_URL . 'assets/images/samples/' . $name . '.webp';
    // CLI runs may not know the public address, so keep picture links relative to the site.
    $picture = static fn(string $name): string => (string) (parse_url(BASE_URL, PHP_URL_PATH) ?: '/') . 'assets/images/samples/' . $name . '.webp';
    $day = static fn(int $ahead): string => date('Y-m-d', strtotime("+{$ahead} days"));
    $note = 'Sample listing for trying out Uthenga. It is not a real offer. ';
    $listing = static function (string $id, string $type, string $vendor, string $title, string $about, string $place, string $image, array $meta, float $rating = 0) use ($picture, $note): void {
        $name = dbQueryOne('SELECT name FROM users WHERE id = ?', [$vendor])['name'];
        dbExecute('INSERT INTO listings (id, listing_type, title, description, location, image, vendor_id, vendor_name, rating, featured, is_active, meta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?)',
            [$id, $type, $title, $note . $about, $place, $picture($image), $vendor, $name, $rating, json_encode($meta + ['sample' => true], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    };
    /** A paid booking with its tickets, so there is something to scan. */
    $sell = static function (string $listingId, string $type, string $guest, int $quantity, float $total, array $details, ?int $ticketType = null) use ($guests): string {
        $id = 'SMP-' . strtoupper(bin2hex(random_bytes(5)));
        $l = dbQueryOne('SELECT title, image FROM listings WHERE id = ?', [$listingId]);
        dbExecute("INSERT INTO bookings (id, listing_id, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, details, total_price, payment_status, payment_gateway, booking_status, qr_code, quantity, ticket_type_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Paid', 'Sample', 'confirmed', ?, ?, ?)",
            [$id, $listingId, $l['title'], $l['image'], $type, $guest, $guests[$guest], substr($guest, 4) . '@sample.uthenga.test', json_encode($details + ['quantity' => $quantity]), $total, 'UTHENGA-' . $id, $quantity, $ticketType]);
        return $id;
    };

    // Events: [id, name, about, place, picture, category, days ahead, time, tickets[name, price, quantity, includes]]
    $events = [
        ['praise', 'Praise at Dawn', 'A morning of worship with three choirs and a live band. Bring the family.', 'Civic grounds, Lilongwe', 'praise', 'Gospel Concert', 0, '06:00', [['Standard', 10000, 800, 'Entry'], ['VIP', 30000, 120, 'Front seating, tea and scones']]],
        ['cup', 'District Cup Final', 'Two district sides, ninety minutes, one cup. Gates open two hours before kick-off.', 'Community stadium, Blantyre', 'cup', 'Football', 5, '14:30', [['Open stand', 3000, 5000, 'Entry'], ['Covered stand', 8000, 900, 'Shaded seating'], ['VIP', 25000, 80, 'Covered seat, lunch, parking']]],
        ['sunset', 'Sunset Sessions', 'Live bands from four, DJs after dark, right on the sand.', 'Lakeshore, Mangochi', 'sunset', 'Music Festivals', 12, '16:00', [['Early bird', 20000, 300, 'Entry before 17:00'], ['Standard', 30000, 900, 'Entry'], ['VIP', 80000, 100, 'Deck seating, two drinks']]],
        ['comedy', 'Seka Lero', 'Six comedians, one microphone, no refunds for hurt feelings.', 'Arts theatre, Blantyre', 'comedy', 'Comedy', 18, '19:00', [['Standard', 15000, 350, 'Seat'], ['Front rows', 25000, 60, 'Seat in rows A to C']]],
        ['kwaya', 'Kwaya Festival', 'Choirs from the north, centre and south share one stage for a whole day.', 'Botanic gardens, Zomba', 'kwaya', 'Gospel Concert', 26, '10:00', [['Adult', 7000, 1500, 'Entry'], ['Child', 2000, 600, 'Ages 5 to 14']]],
        ['trail', 'Mulanje Trail Run', 'Ten or twenty-five kilometres through the foothills, with water points and a hot lunch.', 'Likhubula, Mulanje', 'trail', 'Sports', 34, '06:30', [['10 km', 18000, 300, 'Race number, medal, lunch'], ['25 km', 28000, 200, 'Race number, medal, lunch']]],
        ['drums', 'Drums of Dedza', 'Dance troupes, pottery stalls and food from across the central region.', 'Showgrounds, Dedza', 'drums', 'Cultural Festival', 41, '09:00', [['Day ticket', 5000, 2000, 'Entry'], ['Family of four', 15000, 300, 'Entry for two adults and two children']]],
        ['founders', 'Founders Breakfast', 'Short talks and long coffee for people running small businesses.', 'City conference centre, Lilongwe', 'founders', 'Conference', 9, '07:30', [['Seat', 35000, 120, 'Breakfast, notebook']]],
    ];
    $types = [];
    foreach ($events as [$key, $name, $about, $place, $image, $category, $ahead, $time, $tickets]) {
        $id = 'smp-evt-' . $key;
        $capacity = array_sum(array_column($tickets, 2));
        $listing($id, 'event', 'smp-events', $name, $about, $place, $image, ['date' => $day($ahead), 'time' => $time, 'category' => $category, 'standardTicketPrice' => $tickets[0][1], 'vipTicketPrice' => end($tickets)[1], 'standardAvailable' => $capacity, 'vipAvailable' => 0, 'venueCapacity' => $capacity]);
        dbExecute("INSERT INTO tie_events_events (id, vendor_id, listing_id, title, slug, category, short_description, description, cover_image_url, start_date, end_date, start_time, status, organizer_display_name, published_at, created_by) VALUES (?, 'smp-events', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PUBLISHED', 'Tikumane Events (sample)', NOW(), 'smp-events')",
            ['smp-e-' . $key, $id, $name, 'sample-' . $key, $category, $about, $note . $about, $picture($image), $day($ahead), $day($ahead), $time . ':00']);
        dbExecute('INSERT INTO tie_events_schedule_occurrences (event_id, occurrence_date, start_time, sort_order) VALUES (?, ?, ?, 0)', ['smp-e-' . $key, $day($ahead), $time . ':00']);
        foreach ($tickets as $n => [$ticket, $price, $quantity, $includes]) {
            dbExecute('INSERT INTO ticket_types (listing_id, name, description, price, total_quantity, remaining_quantity, max_per_customer, is_active, tier, category, sort_order) VALUES (?, ?, ?, ?, ?, ?, 10, 1, ?, ?, ?)',
                [$id, $ticket, $includes, $price, $quantity, $quantity, $ticket === 'VIP' ? 'vip' : 'standard', $ticket === 'VIP' ? 'VIP' : 'General Admission', $n]);
            $types[$key][$n] = ['id' => (int) dbLastId(), 'price' => $price];
        }
    }
    $sellEvent = static function (string $key, int $type, string $guest, int $quantity) use ($sell, $types, $pdo): void {
        $t = $types[$key][$type];
        $booking = $sell('smp-evt-' . $key, 'event', $guest, $quantity, $t['price'] * $quantity, ['ticket_type_id' => $t['id']], $t['id']);
        dbExecute('UPDATE ticket_types SET remaining_quantity = remaining_quantity - ? WHERE id = ?', [$quantity, $t['id']]);
        UthengaTicketsService::issueOnCommit($pdo, $booking);
    };
    foreach ([['praise', 0, 'smp-chikondi', 3], ['praise', 1, 'smp-thoko', 2], ['praise', 0, 'smp-yamikani', 1], ['cup', 1, 'smp-chikondi', 2], ['sunset', 1, 'smp-alinafe', 2], ['comedy', 0, 'smp-thoko', 2]] as $sale) $sellEvent(...$sale);

    // Buses. Fares follow what these routes cost in late 2026.
    $routes = [
        ['llw-bt', 'Lilongwe', 'Blantyre', 'coach-red', 'Main bus depot, Lilongwe', '07:00', 5, [['Standard', 55000, 50, 'One bag up to 25 kg'], ['Comfort', 70000, 12, 'More leg room, charging port']]],
        ['llw-mz', 'Lilongwe', 'Mzuzu', 'coach-blue', 'Main bus depot, Lilongwe', '07:30', 6, [['Standard', 55000, 50, 'One bag up to 25 kg'], ['Comfort', 70000, 12, 'More leg room, charging port']]],
        ['mz-ka', 'Mzuzu', 'Karonga', 'coach-green', 'Town bus stage, Mzuzu', '08:00', 5, [['Standard', 60000, 44, 'One bag up to 25 kg']]],
        ['llw-sa', 'Lilongwe', 'Salima', 'minibus', 'Town bus stage, Lilongwe', '09:00', 2, [['Standard', 18000, 26, 'One small bag']]],
    ];
    foreach ($routes as $r => [$key, $from, $to, $image, $stop, $time, $hours, $classes]) {
        $id = 'smp-bus-' . $key;
        $seats = array_sum(array_column($classes, 2));
        $listing($id, 'transport', 'smp-coaches', "$from to $to", "Daily service from $from to $to with a stop for food.", $stop, $image, ['vehicleType' => $seats > 30 ? 'Coach Bus' : 'Minibus', 'routeFrom' => $from, 'routeTo' => $to, 'departureTime' => $time, 'arrivalTime' => date('H:i', strtotime("$time +$hours hours")), 'scheduleDays' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 'pricePerSeat' => $classes[0][1], 'totalSeats' => $seats, 'availableSeats' => $seats]);
        $vehicle = UthengaTieBusOperationsContracts::newUuid(); $driver = UthengaTieBusOperationsContracts::newUuid();
        $plate = 'SMP ' . (101 + $r * 7);
        dbExecute("INSERT INTO tie_bus_fleet_vehicles (id, vendor_id, reg_number, make_model, vehicle_type, capacity, status) VALUES (?, 'smp-coaches', ?, ?, ?, ?, 'active')", [$vehicle, $plate, $seats > 30 ? 'Coach' : 'Minibus', $seats > 30 ? 'Coach' : 'Minibus', $seats]);
        dbExecute("INSERT INTO tie_bus_drivers (id, vendor_id, name, status) VALUES (?, 'smp-coaches', ?, 'active')", [$driver, ['Limbani', 'Mphatso', 'Atupele', 'Wongani'][$r] . ' (sample)']);
        $classIds = [];
        foreach ($classes as [$name, $price, $count, $includes]) {
            dbExecute('INSERT INTO seat_classes (listing_id, class_name, description, price, total_seats, remaining_seats, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)', [$id, $name, $includes, $price, $count, $count]);
            $classIds[] = (int) dbLastId();
        }
        for ($ahead = 0; $ahead < 10; $ahead++) {
            // Today's trips leave late, so there is always one that can be boarded.
            $local = $ahead === 0 ? max(strtotime('+2 hours'), strtotime($day(0) . " $time")) : strtotime($day($ahead) . " $time");
            if ($ahead === 0 && date('Y-m-d', $local) !== $day(0)) continue;
            $departure = UthengaTieBusOperationsContracts::newUuid();
            dbExecute("INSERT INTO tie_bus_departures (id, vehicle_id, driver_id, listing_id, departure_at, arrival_estimate, status) VALUES (?, ?, ?, ?, ?, ?, 'scheduled')", [$departure, $vehicle, $driver, $id, gmdate('Y-m-d H:i:s', $local), gmdate('Y-m-d H:i:s', $local + $hours * 3600)]);
            foreach ($classes as $n => [$name, $price, $count]) {
                dbExecute('INSERT INTO tie_bus_departure_seats (departure_id, seat_class_id, class_name, price, total_seats, remaining_seats) VALUES (?, ?, ?, ?, ?, ?)', [$departure, $classIds[$n], $name, $price, $count, $count]);
                if ($n > 0 || $ahead > 1 || $r > 1) continue;
                $seatRow = (int) dbLastId();
                foreach ([['smp-thoko', 2], ['smp-yamikani', 1]] as [$guest, $quantity]) {
                    $booking = $sell($id, 'transport', $guest, $quantity, $price * $quantity, ['departure_id' => $departure, 'travel_date' => date('Y-m-d', $local)]);
                    dbExecute('UPDATE tie_bus_departure_seats SET remaining_seats = remaining_seats - ? WHERE id = ?', [$quantity, $seatRow]);
                    for ($i = 1; $i <= $quantity; $i++) {
                        $ticket = 'BUS-' . strtoupper(bin2hex(random_bytes(6))); $token = bin2hex(random_bytes(24));
                        dbExecute("INSERT INTO tie_bus_tickets (id, booking_id, departure_id, departure_seat_id, passenger_name, seat_label, vehicle_reg_number, vehicle_make_model, qr_token, verification_signature, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'issued')", [$ticket, $booking, $departure, $seatRow, $guests[$guest], (string) ($guest === 'smp-thoko' ? $i : 9), $plate, $seats > 30 ? 'Coach' : 'Minibus', $token, UthengaTieBusOperationsContracts::ticketSignature($ticket, $token)]);
                    }
                }
            }
        }
    }

    // Places to stay
    $stays = [
        ['lake', 'Khonde Beach Lodge', 'Thatched chalets on a quiet beach, ten steps from the water.', 'Mangochi', 'stay-lake', [['Beach chalet', 140000, 8, 2, 'Breakfast, fan, mosquito net'], ['Family chalet', 220000, 3, 5, 'Breakfast, two bedrooms']]],
        ['hill', 'Pine Ridge Cottages', 'Log fires and cool air near the top of the plateau.', 'Zomba', 'stay-hill', [['Cottage for two', 95000, 6, 2, 'Fireplace, kitchen'], ['Cottage for six', 190000, 2, 6, 'Fireplace, kitchen, braai stand']]],
        ['city', 'Area Hotel', 'A plain, quiet business hotel close to offices and shops.', 'Lilongwe', 'stay-city', [['Single', 85000, 20, 1, 'Breakfast, Wi-Fi, desk'], ['Double', 120000, 24, 2, 'Breakfast, Wi-Fi, desk']]],
        ['guest', 'Maluwa Guest House', 'Six clean rooms around a garden, with home cooking on request.', 'Mzuzu', 'stay-guest', [['Room', 45000, 6, 2, 'Breakfast, hot shower']]],
        ['bay', 'Hammock Bay', 'Simple rooms, a long veranda and the best sunset in the district.', 'Nkhata Bay', 'stay-bay', [['Dorm bed', 20000, 12, 1, 'Locker, shared kitchen'], ['Bay room', 60000, 5, 2, 'Private bathroom, hammock']]],
    ];
    foreach ($stays as [$key, $name, $about, $place, $image, $rooms]) {
        $id = 'smp-stay-' . $key;
        $listing($id, 'accommodation', 'smp-stays', $name, $about, $place, $image, ['rooms' => array_map(static fn(array $r): array => ['type' => $r[0], 'pricePerNight' => $r[1], 'capacity' => $r[3]], $rooms), 'amenities' => ['Parking', 'Breakfast']]);
        foreach ($rooms as $n => [$room, $price, $count, $people, $includes]) dbExecute('INSERT INTO room_types (listing_id, room_name, description, price_per_night, total_rooms, available_rooms, max_occupancy, adults_capacity, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)', [$id, $room, $includes, $price, $count, $count, $people, $people, $n]);
    }
    foreach ([['lake', 'smp-alinafe', 1, 140000, 0, 2], ['city', 'smp-chikondi', 1, 120000, 0, 1], ['hill', 'smp-yamikani', 1, 95000, 7, 9]] as [$key, $guest, $rooms, $rate, $in, $out]) UthengaTicketsService::issueOnCommit($pdo, $sell('smp-stay-' . $key, 'accommodation', $guest, $rooms, $rate * $rooms * ($out - $in), ['check_in_date' => $day($in), 'check_out_date' => $day($out)]));

    // Tours
    foreach ([['nyika', 'Nyika on Foot', 'Two days on the high grassland with a guide who knows where the zebra graze.', 'Rumphi', 'tour-nyika', 2, 180000, 8, 'Park fees, tent, meals, guide', [6, 20, 34]],
        ['island', 'Sail to the Island', 'Out on a wooden dhow in the morning, snorkel and grilled fish at noon, home by five.', 'Cape Maclear, Mangochi', 'tour-island', 1, 45000, 12, 'Boat, snorkel, lunch', [0, 3, 10, 17]]] as [$key, $name, $about, $place, $image, $days, $price, $group, $includes, $dates]) {
        $id = 'smp-tour-' . $key;
        $listing($id, 'tour', 'smp-tours', $name, $about, $place, $image, ['durationDays' => $days, 'maxGroupSize' => $group, 'pricePerPerson' => $price, 'datesAvailable' => array_map($day, $dates), 'included' => $includes, 'meetingPoint' => $key === 'island' ? 'Beach office, 08:00' : 'Park gate, 07:00', 'itinerary' => [['day' => 1, 'title' => $key === 'island' ? 'Out and back' : 'Up to the plateau', 'description' => $about]]]);
        foreach (array_slice($dates, 0, 2) as $n => $ahead) UthengaTicketsService::issueOnCommit($pdo, $sell($id, 'tour', $n ? 'smp-thoko' : 'smp-chikondi', 2 + $n, $price * (2 + $n), ['tour_date' => $day($ahead)]));
    }

    // Shared taxis and cars to hire
    foreach ([['Lilongwe', 'Salima', 1, '07:30', 4, 0, 9000, 'Toyota', 'Sienta', 'Silver'], ['Blantyre', 'Zomba', 1, '16:00', 3, 0, 6000, 'Mazda', 'Demio', 'Red'], ['Mzuzu', 'Nkhata Bay', 2, '09:00', 6, 0, 7000, 'Toyota', 'Noah', 'White']] as $n => [$from, $to, $ahead, $at, $seats, $gone, $fare, $make, $model, $colour]) {
        dbExecute('INSERT INTO ride_sharing_trips (id, driver_id, driver_name, pickup_location, destination, departure_datetime, available_seats, booked_seats, price_per_seat, vehicle_make, vehicle_model, vehicle_color, vehicle_reg, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', ['smp-ride-' . $n, 'smp-coaches', 'Kondwani (sample)', $from, $to, $day($ahead) . ' ' . $at . ':00', $seats, $gone, $fare, $make, $model, $colour, 'SAMPLE ' . $n, 'Sample ride for trying out Uthenga. It is not a real offer.']);
    }
    dbExecute("INSERT INTO ride_sharing_bookings (id, trip_id, passenger_id, passenger_name, seats_booked, total_price, status, booking_code) SELECT 'smp-seat-0', 'smp-ride-0', id, name, 1, 9000, 'confirmed', 'TX-5A3B1C0D' FROM users WHERE id = 'smp-chikondi'");
    dbExecute("UPDATE ride_sharing_trips SET booked_seats = 1 WHERE id = 'smp-ride-0'");
    foreach ([['Toyota Vitz (sample)', 'hatchback', 'Blantyre', 5, 'automatic', 'petrol', 38000, ['Air conditioning', 'Bluetooth'], 0], ['Toyota Hilux (sample)', 'pickup', 'Lilongwe', 5, 'manual', 'diesel', 95000, ['Four-wheel drive', 'Roof tent on request'], 0], ['Toyota Hiace (sample)', 'van', 'Lilongwe', 14, 'manual', 'diesel', 110000, ['Air conditioning', 'Luggage rack'], 1]] as [$name, $type, $where, $seats, $gears, $fuel, $rate, $has, $driver]) {
        dbExecute('INSERT INTO car_rental_listings (vehicle_name, vehicle_type, location, seats, transmission, fuel_type, price_per_day, image_url, features, with_driver) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$name, $type, $where, $seats, $gears, $fuel, $rate, $picture($type === 'van' ? 'minibus' : 'car-' . $type), json_encode($has), $driver]);
    }
    $pdo->commit();
    uthenga_cache_invalidate();
    echo "Sample content installed: " . count($events) . " events, " . count($routes) . " bus routes, " . count($stays) . " places to stay, 2 tours, 3 shared taxis, 3 cars, with paid tickets to scan.\n";
    echo "Sign in with password $password as:\n  events@sample.uthenga.test    event organiser\n  coaches@sample.uthenga.test   bus company\n  stays@sample.uthenga.test     lodge owner\n  tours@sample.uthenga.test     tour guide\n  chikondi@sample.uthenga.test  customer with tickets\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Nothing was changed: ' . $error->getMessage() . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ")\n");
    exit(1);
}
