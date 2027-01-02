<?php
/**
 * Makes a place to stay sellable. A room added on any screen needs three things
 * behind it before a customer can book: a property, a cancellation rule and a
 * nightly rate. These used to be missing for ordinary listings, so their rooms
 * showed on the site and could never be bought.
 */

/** @param array $where ['listing_id' => ...] or ['vendor_id' => ...] */
function uthenga_prepare_stays(array $where): void
{
    global $pdo;
    if (!uthenga_table_exists('tie_accommodation_properties')) return;
    $column = isset($where['listing_id']) ? 'id' : 'vendor_id';
    $id = static fn(): string => dbQueryOne('SELECT UUID() AS u')['u'];
    foreach (dbQuery("SELECT * FROM listings WHERE listing_type = 'accommodation' AND $column = ?", [$where['listing_id'] ?? $where['vendor_id'] ?? '']) as $listing) {
        $missing = dbQueryOne('SELECT COUNT(*) AS n FROM room_types r LEFT JOIN tie_accommodation_rate_plans p ON p.room_type_id = r.id AND p.property_id = r.property_id AND p.is_active = 1 WHERE r.listing_id = ? AND r.is_active = 1 AND p.id IS NULL', [$listing['id']]);
        if ((int) $missing['n'] === 0) continue;
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            // The listing row is the lock: two visitors must not set the same place up twice.
            dbQueryOne('SELECT id FROM listings WHERE id = ? FOR UPDATE', [$listing['id']]);
            $property = dbQueryOne('SELECT id FROM tie_accommodation_properties WHERE listing_id = ?', [$listing['id']]);
            $propertyId = $property['id'] ?? $id();
            if (!$property) {
                $words = strtolower($listing['title'] . ' ' . $listing['description']);
                $type = str_contains($words, 'hostel') || str_contains($words, 'dorm') ? 'HOSTEL' : (str_contains($words, 'guest house') || str_contains($words, 'guesthouse') ? 'GUESTHOUSE' : (str_contains($words, 'lodge') || str_contains($words, 'cottage') || str_contains($words, 'chalet') ? 'LODGE' : (str_contains($words, 'resort') ? 'RESORT' : 'HOTEL')));
                dbExecute("INSERT INTO tie_accommodation_properties (id, vendor_id, listing_id, name, property_type, description, address, city, image_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$propertyId, $listing['vendor_id'], $listing['id'], mb_substr((string) $listing['title'], 0, 180), $type, $listing['description'], mb_substr((string) $listing['location'], 0, 255), mb_substr(trim((string) strrchr(',' . $listing['location'], ','), ', '), 0, 120), mb_substr((string) $listing['image'], 0, 500), $listing['is_active'] ? 'ACTIVE' : 'PAUSED']);
            }
            dbExecute('UPDATE room_types SET property_id = ? WHERE listing_id = ? AND (property_id IS NULL OR property_id <> ?)', [$propertyId, $listing['id'], $propertyId]);
            $policy = dbQueryOne('SELECT id FROM tie_accommodation_cancellation_policies WHERE property_id = ? AND is_active = 1 ORDER BY created_at LIMIT 1', [$propertyId])['id'] ?? null;
            if (!$policy) {
                $policy = $id();
                dbExecute("INSERT INTO tie_accommodation_cancellation_policies (id, property_id, name, free_cancel_hours, penalty_percent, no_show_percent) VALUES (?, ?, 'Free until the day before', 24, 100, 100)", [$policy, $propertyId]);
            }
            foreach (dbQuery('SELECT r.id, r.price_per_night FROM room_types r LEFT JOIN tie_accommodation_rate_plans p ON p.room_type_id = r.id AND p.property_id = ? AND p.is_active = 1 WHERE r.listing_id = ? AND r.is_active = 1 AND p.id IS NULL', [$propertyId, $listing['id']]) as $room) {
                if ((float) $room['price_per_night'] <= 0) continue;
                dbExecute("INSERT INTO tie_accommodation_rate_plans (id, property_id, room_type_id, cancellation_policy_id, name, base_rate) VALUES (?, ?, ?, ?, 'Standard rate', ?)", [$id(), $propertyId, $room['id'], $policy, $room['price_per_night']]);
            }
            if ($own) $pdo->commit();
        } catch (Throwable $error) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            error_log('[Uthenga] Could not make a stay sellable: ' . $error->getMessage());
            if (!$own) throw $error;
        }
    }
}

/** After a room's price or number changes, the nights not yet sold follow it. */
function uthenga_room_changed(int $roomId): void
{
    if (!uthenga_table_exists('tie_accommodation_inventory_nights')) return;
    $room = dbQueryOne('SELECT listing_id, price_per_night, total_rooms FROM room_types WHERE id = ?', [$roomId]);
    if (!$room) return;
    uthenga_prepare_stays(['listing_id' => $room['listing_id']]);
    dbExecute('UPDATE tie_accommodation_inventory_nights SET capacity_rooms = GREATEST(?, blocked_rooms + held_rooms + confirmed_rooms), version = version + 1 WHERE room_type_id = ? AND stay_date >= CURDATE()', [$room['total_rooms'], $roomId]);
    if ($property = dbQueryOne('SELECT property_id FROM room_types WHERE id = ?', [$roomId])['property_id'] ?? null) uthenga_match_doors((string) $property);
    // A room with several rates is priced by its owner in the hotel console.
    if ((int) dbQueryOne('SELECT COUNT(*) AS n FROM tie_accommodation_rate_plans WHERE room_type_id = ? AND is_active = 1', [$roomId])['n'] === 1) {
        dbExecute('UPDATE tie_accommodation_rate_plans SET base_rate = ?, version = version + 1 WHERE room_type_id = ? AND is_active = 1', [$room['price_per_night'], $roomId]);
    }
}

/**
 * Moves a reservation to other dates and moves the rooms with it. Throws when the
 * new nights are full, and changes nothing in that case. Call inside a transaction.
 */
function uthenga_move_stay(string $propertyId, array $reservation, string $in, string $out): void
{
    $nights = static function (string $from, string $to): array { $days = []; for ($d = $from; $d < $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) $days[] = $d; return $days; };
    $old = $nights((string) $reservation['check_in_date'], (string) $reservation['check_out_date']);
    $new = $nights($in, $out);
    if (!$new || count($new) > 365) throw new RuntimeException('Choose a leaving date after the arriving date.');
    $line = dbQueryOne('SELECT rr.room_type_id, rr.quantity, r.total_rooms FROM tie_accommodation_reservation_rooms rr JOIN room_types r ON r.id = rr.room_type_id WHERE rr.reservation_id = ? LIMIT 1', [$reservation['id']]);
    if (!$line) return;
    foreach (array_diff($old, $new) as $day) dbExecute('UPDATE tie_accommodation_inventory_nights SET confirmed_rooms = GREATEST(0, CAST(confirmed_rooms AS SIGNED) - ?), version = version + 1 WHERE room_type_id = ? AND stay_date = ?', [$line['quantity'], $line['room_type_id'], $day]);
    foreach (array_diff($new, $old) as $day) {
        dbExecute('INSERT IGNORE INTO tie_accommodation_inventory_nights (property_id, room_type_id, stay_date, capacity_rooms) VALUES (?, ?, ?, ?)', [$propertyId, $line['room_type_id'], $day, $line['total_rooms']]);
        if (dbExecuteAffected('UPDATE tie_accommodation_inventory_nights SET confirmed_rooms = confirmed_rooms + ?, version = version + 1 WHERE room_type_id = ? AND stay_date = ? AND closed = 0 AND capacity_rooms - blocked_rooms - held_rooms - confirmed_rooms >= ?', [$line['quantity'], $line['room_type_id'], $day, $line['quantity']]) !== 1) throw new RuntimeException('There is no room free on ' . date('j F', strtotime($day)) . '. Nothing was changed.');
    }
}

/** Every room a property sells is a real door: something to hand over, clean and repair. Keeps the doors in step with the number of rooms. */
function uthenga_match_doors(string $propertyId): void
{
    global $pdo;
    if (!uthenga_table_exists('tie_accommodation_units')) return;
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        dbQueryOne('SELECT id FROM tie_accommodation_properties WHERE id = ? FOR UPDATE', [$propertyId]);
        foreach (dbQuery('SELECT r.id, r.room_name, r.total_rooms, r.sold_by, r.beds_each, (SELECT COUNT(*) FROM tie_accommodation_units u WHERE u.room_type_id = r.id AND u.is_active = 1) AS doors FROM room_types r WHERE r.property_id = ? AND r.is_active = 1', [$propertyId]) as $room) {
            $short = (int) $room['total_rooms'] - (int) $room['doors'];
            if ($short < 0) {
                // Fewer rooms now: retire empty ones, newest first.
                foreach (dbQuery("SELECT u.id FROM tie_accommodation_units u LEFT JOIN tie_accommodation_assignments a ON a.unit_id = u.id AND a.released_at IS NULL WHERE u.room_type_id = ? AND u.is_active = 1 AND a.id IS NULL ORDER BY u.created_at DESC, u.unit_code DESC LIMIT " . -$short, [$room['id']]) as $door) dbExecute('UPDATE tie_accommodation_units SET is_active = 0 WHERE id = ?', [$door['id']]);
                continue;
            }
            if ($short > 0) $short -= dbExecuteAffected('UPDATE tie_accommodation_units SET is_active = 1 WHERE room_type_id = ? AND is_active = 0 LIMIT ' . $short, [$room['id']]);
            for ($n = 1; $short > 0 && $n < 2000; $n++) {
                $code = mb_substr((string) $room['room_name'], 0, 60) . ' ' . $n;
                if ($room['sold_by'] === 'bed' && (int) $room['beds_each'] > 0) $code = mb_substr((string) $room['room_name'], 0, 50) . ' ' . (intdiv($n - 1, (int) $room['beds_each']) + 1) . ', bed ' . (($n - 1) % (int) $room['beds_each'] + 1);
                if (dbQueryOne('SELECT id FROM tie_accommodation_units WHERE property_id = ? AND unit_code = ?', [$propertyId, $code])) continue;
                dbExecute('INSERT INTO tie_accommodation_units (id, property_id, room_type_id, unit_code, unit_name) VALUES (UUID(), ?, ?, ?, ?)', [$propertyId, $room['id'], $code, $code]);
                $short--;
            }
        }
        if ($own) $pdo->commit();
    } catch (Throwable $error) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        if (!$own) throw $error;
        error_log('[Uthenga] Rooms: ' . $error->getMessage());
    }
}
