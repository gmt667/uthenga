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
                $type = str_contains($words, 'hostel') || str_contains($words, 'dorm') ? 'HOSTEL' : (str_contains($words, 'guest house') || str_contains($words, 'guesthouse') ? 'GUESTHOUSE' : (str_contains($words, 'lodge') || str_contains($words, 'cottage') || str_contains($words, 'chalet') ? 'LODGE' : 'HOTEL'));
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
    // A room with several rates is priced by its owner in the hotel console.
    if ((int) dbQueryOne('SELECT COUNT(*) AS n FROM tie_accommodation_rate_plans WHERE room_type_id = ? AND is_active = 1', [$roomId])['n'] === 1) {
        dbExecute('UPDATE tie_accommodation_rate_plans SET base_rate = ?, version = version + 1 WHERE room_type_id = ? AND is_active = 1', [$room['price_per_night'], $roomId]);
    }
}
