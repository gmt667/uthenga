<?php
/** Offers and seasons change the price of real nights. Each remembers what it replaced, and puts it back when it ends. */

/** Sets new prices from today on. $price turns the current nightly price into the new one. Returns how many nights changed. */
function uthenga_change_prices(string $propertyId, string $kind, string $id, array $roomIds, string $from, string $to, callable $price): int
{
    global $pdo;
    $from = max($from, date('Y-m-d'));
    if (strtotime($to) - strtotime($from) > 400 * 86400) throw new RuntimeException('Choose dates less than a year apart.');
    $changed = 0;
    $pdo->beginTransaction();
    try {
        foreach (array_unique(array_map('intval', $roomIds)) as $room) {
            $own = dbQueryOne('SELECT total_rooms FROM room_types WHERE id = ? AND property_id = ? FOR UPDATE', [$room, $propertyId]);
            if (!$own) continue;
            for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
                $now = engineNightlyRate($room, $day);
                if ($now <= 0) continue;
                $new = max(1, round($price($now), 2));
                $before = dbQueryOne('SELECT rate_override FROM tie_accommodation_inventory_nights WHERE room_type_id = ? AND stay_date = ?', [$room, $day])['rate_override'] ?? null;
                dbExecute('INSERT INTO tie_accommodation_price_changes (property_id, source_kind, source_id, room_type_id, stay_date, rate_before, rate_after) VALUES (?, ?, ?, ?, ?, ?, ?)', [$propertyId, $kind, $id, $room, $day, $before, $new]);
                writeNightRateOverride($propertyId, $room, $day, $new, (float) $own['total_rooms']);
                $changed++;
            }
        }
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
    return $changed;
}

/** Puts back every night this offer or season changed, unless someone has set another price since. */
function uthenga_restore_prices(string $propertyId, string $kind, string $id): int
{
    dbExecute('UPDATE tie_accommodation_inventory_nights n INNER JOIN tie_accommodation_price_changes c ON c.room_type_id = n.room_type_id AND c.stay_date = n.stay_date
               SET n.rate_override = c.rate_before, n.version = n.version + 1 WHERE c.property_id = ? AND c.source_kind = ? AND c.source_id = ? AND n.rate_override = c.rate_after', [$propertyId, $kind, $id]);
    return dbExecuteAffected('DELETE FROM tie_accommodation_price_changes WHERE property_id = ? AND source_kind = ? AND source_id = ?', [$propertyId, $kind, $id]);
}

/** @return array{0:string,1:string} message and tone */
function uthenga_offer_action(string $action, string $propertyId, string $listingId, string $vendorId, array $in): array
{
    $id = (int) ($in['promo_id'] ?? 0);
    $offer = $id ? dbQueryOne('SELECT p.*, f.offer_type, f.discount_cap, f.room_type_ids, f.stay_start, f.stay_end FROM tie_accommodation_promotions p LEFT JOIN tie_accommodation_promotion_profiles f ON f.promo_id = p.id WHERE p.id = ? AND p.vendor_id = ? AND (f.property_id = ? OR f.property_id IS NULL)', [$id, $vendorId, $propertyId]) : null;
    if ($id && !$offer) return ['That offer was not found.', 'error'];

    if ($action === 'promo_save') {
        $title = mb_substr(trim((string) ($in['promo_title'] ?? '')), 0, 160);
        $type = in_array($in['offer_type'] ?? '', ['PERCENT', 'FIXED', 'NIGHTLY_PRICE'], true) ? $in['offer_type'] : 'PERCENT';
        $value = (float) ($in['discount_percent'] ?? 0);
        $rooms = array_column(dbQuery('SELECT id FROM room_types WHERE property_id = ?', [$propertyId]), 'id');
        $rooms = array_values(array_intersect(array_map('intval', $rooms), array_map('intval', (array) ($in['room_type_ids'] ?? []))));
        [$from, $to] = [(string) ($in['stay_start'] ?? ''), (string) ($in['stay_end'] ?? '')];
        if ($title === '' || !$rooms || !strtotime($from) || !strtotime($to) || $to < $from) return ['Give the offer a name, at least one room, and its first and last night.', 'error'];
        if ($value <= 0 || ($type === 'PERCENT' && $value > 90)) return ['Enter how much the offer takes off. A percentage can be up to 90.', 'error'];
        // discount_percent holds up to 999.99, so money amounts live in the profile's own column.
        $percent = $type === 'PERCENT' ? $value : 0;
        $cap = $type === 'PERCENT' ? ((float) ($in['discount_cap'] ?? 0) ?: null) : $value;
        if ($offer) {
            uthenga_restore_prices($propertyId, 'offer', (string) $id);
            dbExecute("UPDATE tie_accommodation_promotions SET property_id = ?, title = ?, description = ?, discount_percent = ?, starts_at = ?, ends_at = ?, status = 'DRAFT', version = version + 1 WHERE id = ?", [$propertyId, $title, mb_substr(trim((string) ($in['promo_description'] ?? '')), 0, 1000), $percent, $from, $to, $id]);
            dbExecute('DELETE FROM tie_accommodation_promotion_profiles WHERE promo_id = ?', [$id]);
        } else {
            dbExecute("INSERT INTO tie_accommodation_promotions (property_id, vendor_id, listing_id, title, description, discount_percent, starts_at, ends_at, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'DRAFT')", [$propertyId, $vendorId, $listingId, $title, mb_substr(trim((string) ($in['promo_description'] ?? '')), 0, 1000), $percent, $from, $to]);
            $id = (int) dbLastId();
        }
        dbExecute('INSERT INTO tie_accommodation_promotion_profiles (id, property_id, promo_id, offer_type, discount_cap, room_type_ids, stay_start, stay_end) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', ['pp-' . bin2hex(random_bytes(8)), $propertyId, $id, $type, $cap, json_encode($rooms), $from, $to]);
        return ['Offer saved. Prices change when you publish it.', 'success'];
    }

    if ($action === 'promo_publish') {
        if (!$offer || empty($offer['room_type_ids'])) return ['Choose the rooms and nights for this offer first.', 'error'];
        if ($offer['status'] === 'ACTIVE') return ['This offer is already running.', 'error'];
        if ($offer['stay_end'] < date('Y-m-d')) return ['Those nights have passed. Change the dates first.', 'error'];
        $rooms = json_decode((string) $offer['room_type_ids'], true) ?: [];
        foreach (dbQuery("SELECT p.title, f.room_type_ids FROM tie_accommodation_promotions p INNER JOIN tie_accommodation_promotion_profiles f ON f.promo_id = p.id WHERE f.property_id = ? AND p.status = 'ACTIVE' AND f.stay_start <= ? AND f.stay_end >= ?", [$propertyId, $offer['stay_end'], $offer['stay_start']]) as $other)
            if (array_intersect(json_decode((string) $other['room_type_ids'], true) ?: [], $rooms)) return ['"' . $other['title'] . '" already covers some of these rooms and nights. End it first.', 'error'];
        $cap = $offer['discount_cap'] !== null ? (float) $offer['discount_cap'] : null;
        $percent = (float) $offer['discount_percent'];
        $nights = uthenga_change_prices($propertyId, 'offer', (string) $id, $rooms, $offer['stay_start'], $offer['stay_end'], static fn(float $now): float => match ($offer['offer_type']) {
            'FIXED' => $now - (float) $cap,
            'NIGHTLY_PRICE' => min($now, (float) $cap),
            default => $now - ($cap ? min($cap, $now * $percent / 100) : $now * $percent / 100),
        });
        dbExecute("UPDATE tie_accommodation_promotions SET status = 'ACTIVE' WHERE id = ?", [$id]);
        return ['Offer published. The price of ' . $nights . ' room nights has changed.', 'success'];
    }

    if (!$offer) return ['That offer was not found.', 'error'];
    uthenga_restore_prices($propertyId, 'offer', (string) $id);
    if ($action === 'promo_delete') {
        dbExecute('DELETE FROM tie_accommodation_promotion_profiles WHERE promo_id = ?', [$id]);
        dbExecute('DELETE FROM tie_accommodation_promotions WHERE id = ?', [$id]);
        return ['Offer deleted. Normal prices are back.', 'success'];
    }
    dbExecute("UPDATE tie_accommodation_promotions SET status = 'PAUSED' WHERE id = ?", [$id]);
    return ['Offer ended. Normal prices are back.', 'success'];
}
