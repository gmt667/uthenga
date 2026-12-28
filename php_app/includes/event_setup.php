<?php
/**
 * Every event on the site also needs a record in the event console, or its own
 * organiser is told "No events yet". Older listings never had one.
 */
function uthenga_prepare_events(string $vendorId): void
{
    global $pdo;
    if (!uthenga_table_exists('tie_events_events')) return;
    foreach (dbQuery("SELECT l.* FROM listings l LEFT JOIN tie_events_events e ON e.listing_id = l.id WHERE l.vendor_id = ? AND l.listing_type = 'event' AND e.id IS NULL", [$vendorId]) as $l) {
        $pdo->beginTransaction();
        try {
            dbQueryOne('SELECT id FROM listings WHERE id = ? FOR UPDATE', [$l['id']]);
            if (dbCount('SELECT COUNT(*) FROM tie_events_events WHERE listing_id = ?', [$l['id']]) === 0) {
                $meta = json_decode((string) $l['meta'], true) ?: [];
                $time = static function ($value): ?string { $t = is_string($value) && trim($value) !== '' ? strtotime(trim($value)) : false; return $t === false ? null : date('H:i:s', $t); };
                [$from, $until] = array_pad(preg_split('/\s*[-–]\s*/u', (string) ($meta['time'] ?? ''), 2) ?: [], 2, '');
                $day = strtotime((string) ($meta['date'] ?? '')) ? date('Y-m-d', strtotime((string) $meta['date'])) : null;
                $last = strtotime((string) ($meta['endDate'] ?? '')) ? date('Y-m-d', strtotime((string) $meta['endDate'])) : $day;
                $id = 'evt-' . bin2hex(random_bytes(8));
                dbExecute('INSERT INTO tie_events_events (id, vendor_id, listing_id, title, slug, category, short_description, description, cover_image_url, gallery, schedule_mode, start_date, end_date, start_time, end_time, status, organizer_display_name, published_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                    $id, $vendorId, $l['id'], mb_substr((string) $l['title'], 0, 200), trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $l['title'])), '-') . '-' . substr($id, -6), mb_substr((string) ($meta['category'] ?? ''), 0, 80) ?: null,
                    mb_substr((string) $l['description'], 0, 300), $l['description'], mb_substr((string) $l['image'], 0, 500), $l['gallery'] ?: '[]', $last !== $day ? 'MULTI_DAY' : 'SINGLE', $day, $last, $time($from), $time($until),
                    $l['is_active'] ? 'PUBLISHED' : 'PAUSED', mb_substr((string) $l['vendor_name'], 0, 150), $l['created_at'], $vendorId]);
                if ($day) dbExecute('INSERT INTO tie_events_schedule_occurrences (event_id, occurrence_date, start_time, sort_order) VALUES (?, ?, ?, 0)', [$id, $day, $time($from)]);
            }
            // Tickets once lived as two numbers on the listing. The gate and the counts need real ticket types.
            if (dbCount('SELECT COUNT(*) FROM ticket_types WHERE listing_id = ?', [$l['id']]) === 0) foreach (['Standard' => 'standard', 'VIP' => 'vip'] as $name => $key) {
                $price = (float) (json_decode((string) $l['meta'], true)[$key . 'TicketPrice'] ?? 0);
                $left = max(0, (int) (json_decode((string) $l['meta'], true)[$key . 'Available'] ?? 0));
                $sold = (int) dbQueryOne("SELECT COALESCE(SUM(quantity), 0) AS n FROM bookings WHERE listing_id = ? AND LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled' AND (LOWER(JSON_UNQUOTE(JSON_EXTRACT(details, '$.ticket_type'))) = 'vip') = ?", [$l['id'], $key === 'vip' ? 1 : 0])['n'];
                if ($price > 0 && $left + $sold > 0) dbExecute('INSERT INTO ticket_types (listing_id, name, price, total_quantity, remaining_quantity, is_active, tier, category, sort_order) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)', [$l['id'], $name, $price, $left + $sold, $left, $key, $key === 'vip' ? 'VIP' : 'General Admission', $key === 'vip' ? 1 : 0]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[Uthenga] Event setup: ' . $error->getMessage());
        }
    }
}
