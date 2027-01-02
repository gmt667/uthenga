<?php
/**
 * Everything an organiser does: the event itself, its tickets, selling at the door, guests, the people who are coming,
 * moving or cancelling, and helpers at the gate. vendor/events.php and the first screen use it; the older console and
 * the payment code call the same functions. A problem the organiser can put right is a RuntimeException in plain words.
 */
require_once __DIR__ . '/event_kinds.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/tie/Events.php';
require_once __DIR__ . '/tie/Tickets.php';
require_once __DIR__ . '/shop_helpers.php';
require_once __DIR__ . '/tell.php';
require_once __DIR__ . '/gate.php';
require_once __DIR__ . '/payment_engine.php';
require_once __DIR__ . '/teams.php';
require_once __DIR__ . '/image_upload.php';
require_once __DIR__ . '/stays.php'; // stay_once, stay_money, stay_day: the same small tools
require_once __DIR__ . '/giveback.php';

const EVENT_AGES = ['none' => 'Everyone', '18+' => '18 and over', '21+' => '21 and over'];
const EVENT_REFUNDS = ['refund_before_event' => 'Yes, until the day before', 'no_refunds' => 'No'];

/* ── What there is ───────────────────────────────────────────────────────── */

function event_read(array $e): array
{
    $today = uthenga_malawi('Y-m-d'); $last = $e['end_date'] ?: $e['start_date'];
    $e['last'] = $last; $e['over'] = $last && $last < $today; $e['today'] = $e['start_date'] && $e['start_date'] <= $today && $today <= $last;
    $e['state'] = match (true) { $e['status'] === 'DRAFT' => 'draft', $e['status'] === 'CANCELLED' => 'cancelled', $e['status'] === 'ARCHIVED', $e['over'] => 'over', $e['status'] === 'PAUSED' => 'hidden', default => 'sale' };
    // Older events carry their place on the listing only, as "Civo Stadium, Lilongwe".
    if (empty($e['venue_name']) && ($at = trim((string) ($e['listed_at'] ?? ''))) !== '') { $cut = strrpos($at, ','); $e['venue_name'] = $cut ? trim(substr($at, 0, $cut)) : $at; $e['venue_city'] = $cut ? trim(substr($at, $cut + 1)) : ''; }
    $e['rules'] = json_decode((string) ($e['policies'] ?? ''), true) ?: [];
    return $e;
}

function event_list(string $vendorId): array
{
    return array_map('event_read', dbQuery("SELECT e.*, v.name AS venue_name, v.city AS venue_city, l.location AS listed_at,
            (SELECT COALESCE(SUM(t.total_quantity), 0) FROM ticket_types t WHERE t.listing_id = e.listing_id) AS places, (SELECT COALESCE(SUM(t.total_quantity - t.remaining_quantity), 0) FROM ticket_types t WHERE t.listing_id = e.listing_id) AS gone
        FROM tie_events_events e LEFT JOIN tie_venues v ON v.id = e.venue_id LEFT JOIN listings l ON l.id = e.listing_id WHERE e.vendor_id = ? ORDER BY e.start_date IS NULL, e.start_date, e.start_time", [$vendorId]));
}

/** One of this organiser's events, by its own id or its listing's. */
function event_one(string $vendorId, string $id): array
{
    $e = dbQueryOne('SELECT e.*, v.name AS venue_name, v.city AS venue_city, v.address AS venue_address, COALESCE(v.gps_lat, l.gps_lat) AS gps_lat, COALESCE(v.gps_lng, l.gps_lng) AS gps_lng, l.location AS listed_at FROM tie_events_events e LEFT JOIN tie_venues v ON v.id = e.venue_id LEFT JOIN listings l ON l.id = e.listing_id WHERE (e.id = ? OR e.listing_id = ?) AND e.vendor_id = ?', [$id, $id, $vendorId]);
    if (!$e) throw new RuntimeException('That event is not yours.');
    $e = event_read($e);
    $e['types'] = dbQuery('SELECT *, (total_quantity - remaining_quantity) AS sold FROM ticket_types WHERE listing_id = ? ORDER BY is_active DESC, sort_order, price, id', [$e['listing_id']]);
    return $e;
}

function event_when(array $e, bool $short = false): string
{
    if (!$e['start_date']) return 'No date yet';
    $f = $short ? 'D j M' : 'l j F'; $a = strtotime($e['start_date']); $say = date($f, $a);
    if ($e['last'] !== $e['start_date']) $say .= ' to ' . date($f, strtotime($e['last']));
    return $say . ($e['start_time'] ? ', ' . substr((string) $e['start_time'], 0, 5) : '');
}

/** Everyone with a ticket, whether bought, given or sold at the door. */
function event_people(string $listingId, string $find = '', bool $gone = false, int $most = 3000): array
{
    $like = '%' . addcslashes($find, '%_\\') . '%';
    return dbQuery("SELECT t.*, k.name AS kind, k.price, b.customer_id, b.customer_name, b.customer_email, b.payment_gateway, b.payment_status, b.booking_status, b.quantity, b.total_price, b.details, b.listing_title, b.booked_at, u.phone AS account_phone
        FROM event_tickets t INNER JOIN bookings b ON b.id = t.booking_id LEFT JOIN ticket_types k ON k.id = t.ticket_type_id LEFT JOIN users u ON u.id = b.customer_id
        WHERE t.listing_id = ?" . ($gone ? '' : " AND t.status NOT IN ('CANCELLED', 'REFUNDED', 'TRANSFERRED') AND LOWER(b.booking_status) <> 'cancelled' AND LOWER(b.payment_status) <> 'refunded'") . ($find === '' ? '' : ' AND (t.holder_name LIKE ? OR t.holder_phone LIKE ? OR t.id LIKE ? OR b.customer_email LIKE ?)') . ' ORDER BY t.holder_name, t.id LIMIT ' . $most,
        $find === '' ? [$listingId] : [$listingId, $like, $like, $like, $like]);
}

function event_phone(array $p): string { return trim((string) ($p['holder_phone'] ?: ($p['payment_gateway'] === 'desk' || strcasecmp((string) $p['payment_gateway'], 'Complimentary') === 0 ? '' : $p['account_phone']))); }
function event_how(array $p): string { return $p['payment_gateway'] === 'desk' ? 'door' : (strcasecmp((string) $p['payment_gateway'], 'Complimentary') === 0 ? 'guest' : 'online'); }
function event_owes(array $p): bool { return $p['payment_gateway'] === 'desk' && empty((json_decode((string) $p['details'], true) ?: [])['desk']['paid']); }

/** What was sold, and how: online, at the door, still owed, and given away. */
function event_takings(string $listingId): array
{
    $sum = ['online' => 0.0, 'door' => 0.0, 'owed' => 0.0, 'guests' => 0, 'in' => 0, 'all' => 0];
    foreach (dbQuery("SELECT b.*, (SELECT COUNT(*) FROM event_tickets t WHERE t.booking_id = b.id AND t.status NOT IN ('CANCELLED', 'REFUNDED', 'TRANSFERRED')) AS held, (SELECT COUNT(*) FROM event_tickets t WHERE t.booking_id = b.id AND t.checked_in_at IS NOT NULL) AS came FROM bookings b WHERE b.listing_id = ? AND LOWER(b.booking_status) <> 'cancelled' AND (LOWER(b.payment_status) = 'paid' OR b.payment_gateway = 'desk')", [$listingId]) as $b) {
        $how = event_how($b); $money = (float) $b['total_price'] * min(1, (int) $b['held'] / max(1, (int) $b['quantity']));
        $sum['all'] += (int) $b['held']; $sum['in'] += (int) $b['came'];
        if ($how === 'guest') $sum['guests'] += (int) $b['held']; elseif ($how === 'online') $sum['online'] += (float) $b['total_price']; else $sum[event_owes($b) ? 'owed' : 'door'] += $money;
    }
    return $sum;
}

/** The address of one ticket, for someone without an account. The long secret in it is the ticket. */
function event_ticket_link(array $t): string { return PUBLIC_BASE_URL . 'tickets/show.php?t=' . rawurlencode($t['id'] . '.' . $t['qr_token']); }

/* ── The event ───────────────────────────────────────────────────────────── */

/**
 * Saves the whole event from one form. A draft needs only a name; going on sale needs everything a buyer looks for.
 * @return array{0:string,1:string} its id, and what to say
 */
function event_save(string $vendorId, array $in, array $files, bool $sell): array
{
    global $pdo;
    $old = ($in['event'] ?? '') !== '' ? event_one($vendorId, (string) $in['event']) : null;
    if ($old && $old['status'] === 'CANCELLED') throw new RuntimeException('This event was cancelled, so it cannot be changed. Copy it instead.');
    $live = $old && $old['status'] !== 'DRAFT'; $full = $sell || $live;
    $word = static fn(string $k, int $n): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $n);
    $today = uthenga_malawi('Y-m-d');
    $name = $word('name', 200); $kind = (string) ($in['kind'] ?? ''); $about = $word('about', 20000);
    if ($name === '') throw new RuntimeException('Enter the name of the event.');
    if ($kind !== '' && !in_array($kind, UthengaEventsService::CATEGORIES, true) && $kind !== ($old['category'] ?? '')) $kind = '';
    if ($full && $kind === '') throw new RuntimeException('Choose what kind of event it is.');
    $day = trim((string) ($in['day'] ?? '')) !== '' ? stay_day((string) $in['day'], 'day') : null;
    $last = !empty($in['more_days']) && trim((string) ($in['last'] ?? '')) !== '' ? stay_day((string) $in['last'], 'last day') : $day;
    $time = static function (string $k, string $what) use ($in): ?string { $v = trim((string) ($in[$k] ?? '')); if ($v === '') return null; if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $v)) throw new RuntimeException('Enter ' . $what . ' like 18:30.'); return substr($v, 0, 5) . ':00'; };
    [$from, $until, $doors] = [$time('from', 'the time it starts'), $time('until', 'the time it ends'), $time('doors', 'the time the gates open')];
    if ($full && !$day) throw new RuntimeException('Choose the day.');
    if ($full && !$from) throw new RuntimeException('Enter the time it starts.');
    if ($day && $last < $day) throw new RuntimeException('The last day is before the first.');
    if ($day && $last > date('Y-m-d', strtotime($day . ' +60 days'))) throw new RuntimeException('An event can run for up to 60 days.');
    if ($day && $last < $today && (!$old || $old['last'] !== $last || $sell)) throw new RuntimeException('That day has passed. Choose today or later.');
    if ($doors && $from && $last === $day && $doors > $from) throw new RuntimeException('The gates open after the event starts. Check the two times.');
    $place = $word('place', 180); $town = $word('town', 120);
    if ($full && $place === '') throw new RuntimeException('Enter the place, such as Civo Stadium.');
    if ($full && $town === '') throw new RuntimeException('Enter the town.');
    $spot = trim((string) ($in['spot'] ?? '')); [$la, $lo] = [null, null];
    if ($spot !== '') { require_once __DIR__ . '/papers.php'; [$la, $lo] = ut_spot_read($spot); }
    if ($full && mb_strlen($about) < 20) throw new RuntimeException('Tell people about it in a sentence or two: who is on, and what happens.');
    $rules = ['refund_policy' => isset(EVENT_REFUNDS[$in['refunds'] ?? '']) ? (string) $in['refunds'] : ($old['rules']['refund_policy'] ?? 'refund_before_event'), 'refund_custom_text' => $old['rules']['refund_custom_text'] ?? null, 'transfer_allowed' => $old['rules']['transfer_allowed'] ?? true, 'id_verification_required' => !empty($in['show_id']), 'age_restriction' => isset(EVENT_AGES[$in['age'] ?? '']) ? (string) $in['age'] : 'none'];
    $sides = []; foreach (['home', 'away'] as $s) $sides[$s] = ['id' => (string) ($in[$s . '_team'] ?? '') === '*' ? '' : (string) ($in[$s . '_team'] ?? ''), 'name' => (string) ($in[$s . '_other'] ?? '')];
    $match = uthenga_match_from_input($sides, $kind, json_decode((string) ($old['teams'] ?? ''), true) ?: null);
    if (!$match && isset(UTHENGA_TEAM_SPORTS[$kind]) && ($sides['home']['id'] . $sides['home']['name'] !== '' || $sides['away']['id'] . $sides['away']['name'] !== '')) throw new RuntimeException('Choose two different teams, or leave both empty for a tournament.');
    $league = isset(UTHENGA_TEAM_SPORTS[$kind], UTHENGA_COMPETITIONS[$in['league'] ?? '']) ? (string) $in['league'] : null;
    $types = event_types_from($in, $old, $full);
    if ($full && !array_filter($types, static fn(array $t): bool => $t['on'] && !$t['gone'])) throw new RuntimeException('Add at least one ticket with its price. For a free event, put 0.');
    $link = trim((string) ($in['video'] ?? '')); require_once __DIR__ . '/videos.php';
    if ($link !== '' && ut_video_id($link) === '') throw new RuntimeException('That is not a link to a YouTube video. Open the video on YouTube, press Share, and copy the link.');
    // The pictures come last, so a typing mistake does not leave stray files behind.
    $cover = !empty($files['poster']['name']) ? uthenga_store_image($files['poster'], 'listings') : (string) ($old['cover_image_url'] ?? '');
    if ($full && $cover === '') throw new RuntimeException('Add the poster.');
    if ($match) foreach (['home', 'away'] as $s) if (!empty($files[$s . '_logo']['name'])) $match[$s]['logo'] = uthenga_store_image($files[$s . '_logo'], 'teams');

    $service = new UthengaEventsService($pdo); $by = (string) ($_SESSION['user_id'] ?? $vendorId);
    $who = ['id' => $by, 'name' => uthenga_vendor_business_name($vendorId)];
    if (!$old) $old = event_one($vendorId, (string) $service->createDraft($vendorId, $who, ['title' => $name])['event']['id']);
    $id = (string) $old['id'];
    stay_once(static function () use ($old, $id, $vendorId, $by, $who, $name, $kind, $about, $day, $last, $from, $until, $doors, $place, $town, $la, $lo, $spot, $rules, $match, $league, $types, $cover, $sell, $service, $live): void {
        $venue = $old['venue_id'];
        if ($place !== '') {
            $same = dbQueryOne('SELECT id FROM tie_venues WHERE vendor_id = ? AND is_active = 1 AND LOWER(name) = LOWER(?) AND LOWER(COALESCE(city, \'\')) = LOWER(?) LIMIT 1', [$vendorId, $place, $town]);
            // A place from the shared list stays that place while its name is not touched.
            if (!$same && $venue && strcasecmp((string) $old['venue_name'], $place) === 0 && strcasecmp((string) $old['venue_city'], $town) === 0) $same = ['id' => $venue];
            $venue = $same['id'] ?? generateId('VEN');
            if (!$same) dbExecute('INSERT INTO tie_venues (id, vendor_id, name, city, gps_lat, gps_lng) VALUES (?, ?, ?, ?, ?, ?)', [$venue, $vendorId, $place, $town ?: null, $la, $lo]);
            elseif ($spot !== '') dbExecute('UPDATE tie_venues SET gps_lat = ?, gps_lng = ? WHERE id = ? AND vendor_id = ?', [$la, $lo, $venue, $vendorId]);
        }
        $shown = trim((string) $old['organizer_display_name']); $person = (string) (dbQueryOne('SELECT name FROM users WHERE id = ?', [$vendorId])['name'] ?? '');
        $type = ['Gospel Concerts' => 'Concert', 'Religious Gatherings' => 'Religious Gathering', 'Music Shows' => 'Concert', 'Music Festivals' => 'Festival', 'Food Festivals' => 'Festival', 'Dance Festivals' => 'Festival', 'Gospel Festivals' => 'Festival', 'Cultural Festivals' => 'Festival', 'Expos and Trade Fairs' => 'Exhibition', 'Workshops' => 'Workshop', 'Conferences' => 'Conference'][$kind] ?? (isset(UTHENGA_TEAM_SPORTS[$kind]) ? 'Sports Match' : 'Other');
        dbExecute('UPDATE tie_events_events SET title = ?, category = ?, event_type = ?, short_description = ?, description = ?, cover_image_url = ?, schedule_mode = ?, start_date = ?, end_date = ?, start_time = ?, end_time = ?, doors_open_time = ?, recurrence_rule = NULL, venue_id = ?, policies = ?, teams = ?, competition = ?, organizer_display_name = ?, updated_by = ?, version = version + 1 WHERE id = ?',
            [$name, $kind ?: null, $type, mb_strimwidth(preg_replace('/\s+/', ' ', $about), 0, 280, '…') ?: null, $about ?: null, $cover ?: null, $last !== $day ? 'MULTI_DAY' : 'SINGLE', $day, $last, $from, $until, $doors, $venue, json_encode($rules), $match ? json_encode($match, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, $league, $shown === '' || $shown === $person ? $who['name'] : $shown, $by, $id]);
        dbExecute('DELETE FROM tie_events_schedule_occurrences WHERE event_id = ?', [$id]);
        for ($d = $day, $n = 0; $d && $d <= $last; $d = date('Y-m-d', strtotime($d . ' +1 day')), $n++) dbExecute('INSERT INTO tie_events_schedule_occurrences (event_id, occurrence_date, start_time, end_time, doors_open_time, label, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $d, $from, $until, $doors, $last !== $day ? 'Day ' . ($n + 1) : null, $n]);
        foreach ($types as $n => $t) event_type_write((string) $old['listing_id'], $t, $n);
        if ($sell) dbExecute("UPDATE tie_events_events SET status = 'PUBLISHED', published_by = ?, published_at = COALESCE(published_at, UTC_TIMESTAMP()) WHERE id = ?", [$by, $id]);
        if ($sell || $live) $service->syncListing($id);
        else dbExecute('UPDATE listings SET title = ?, image = ?, vendor_name = ? WHERE id = ?', [$name, $cover, $who['name'], $old['listing_id']]);
        dbExecute('INSERT INTO tie_events_audit_log (event_id, actor_id, action, field_changes) VALUES (?, ?, ?, ?)', [$id, $by, $sell ? 'event.published' : 'event.saved', json_encode(['title' => $name])]);
    });
    $note = '';
    try { ut_video_save((string) $old['listing_id'], $link, $vendorId, $by); } catch (RuntimeException $problem) { $note = ' The video was not added: ' . $problem->getMessage(); }
    uthenga_cache_invalidate();
    $now = event_one($vendorId, $id);
    $say = $sell && $old['status'] !== 'PUBLISHED' ? $name . ' is on sale.' : 'Saved.' . (!$live ? ' Nobody can see it until you put it on sale.' : '');
    // People who already hold a ticket hear about a new day, time or place.
    if ($live) {
        $moved = [];
        if ($old['start_date'] !== $now['start_date'] || $old['last'] !== $now['last'] || substr((string) $old['start_time'], 0, 5) !== substr((string) $now['start_time'], 0, 5)) $moved[] = 'It is now on ' . event_when($now) . ', not ' . event_when($old) . '.';
        if (strcasecmp((string) $old['venue_name'], (string) $now['venue_name']) !== 0 || strcasecmp((string) $old['venue_city'], (string) $now['venue_city']) !== 0) $moved[] = 'It is now at ' . $now['venue_name'] . ', ' . $now['venue_city'] . '.';
        if ($moved && ($people = event_people((string) $old['listing_id']))) {
            $ring = event_tell($people, $vendorId, $name . ' has changed', static fn(): string => implode(' ', $moved) . ' Your ticket still works. If you cannot come now, open your ticket and press “Get help with this booking”.');
            $say .= ' Everyone who bought online has been told.' . event_ring($ring);
        }
    }
    return [$id, $say . $note];
}

/** The ticket rows of the form, checked. */
function event_types_from(array $in, ?array $old, bool $full = true): array
{
    $mine = array_column($old['types'] ?? [], null, 'id'); $out = []; $names = [];
    foreach ((array) ($in['ticket'] ?? []) as $r) {
        if (!is_array($r)) continue;
        $was = $mine[(int) ($r['id'] ?? 0)] ?? null; $name = mb_substr(trim((string) ($r['name'] ?? '')), 0, 80); $price = str_replace([',', ' '], '', trim((string) ($r['price'] ?? ''))); $many = trim((string) ($r['many'] ?? ''));
        if (!empty($r['gone'])) { if ($was) { if ($was['sold'] > 0) throw new RuntimeException($was['name'] . ' has been sold, so it cannot be removed. Stop selling it instead.'); $out[] = ['id' => (int) $was['id'], 'gone' => true, 'on' => false]; } continue; }
        if (!$was && $price === '' && $many === '' && ($name === '' || !$full)) continue; // a draft can leave the prices for later
        if ($name === '') throw new RuntimeException('Give each ticket a name, such as Ordinary or VIP.');
        if (isset($names[mb_strtolower($name)])) throw new RuntimeException('Two tickets are called ' . $name . '. Give them different names.');
        $names[mb_strtolower($name)] = true;
        if ($price === '' || !is_numeric($price) || $price < 0 || $price > 100000000) throw new RuntimeException('Enter the price of the ' . $name . ' ticket. Put 0 if it is free.');
        if (!ctype_digit($many) || $many < 1 || $many > 1000000) throw new RuntimeException('Enter how many ' . $name . ' tickets there are.');
        if ($was && (int) $many < $was['sold']) throw new RuntimeException($was['sold'] . ' ' . $name . ' tickets are already sold, so there cannot be fewer.');
        $date = static function (string $k, string $what) use ($r): ?string { $v = trim((string) ($r[$k] ?? '')); return $v === '' ? null : stay_day($v, $what); };
        $from = $date('from', 'day ' . $name . ' goes on sale'); $until = $date('until', 'last day ' . $name . ' is sold');
        if ($from && $until && $until < $from) throw new RuntimeException('The ' . $name . ' ticket stops selling before it starts.');
        $max = (int) ($r['max'] ?? 0); if ($max < 0 || $max > 1000) throw new RuntimeException('Enter how many ' . $name . ' tickets one person can buy.');
        $out[] = ['id' => (int) ($was['id'] ?? 0), 'gone' => false, 'on' => empty($r['off']), 'name' => $name, 'price' => round((float) $price, 2), 'many' => (int) $many, 'about' => mb_substr(trim((string) ($r['about'] ?? '')), 0, 500), 'max' => $max ?: 10, 'from' => $from, 'until' => $until];
    }
    if (count($out) > 12) throw new RuntimeException('An event can have up to 12 kinds of ticket.');
    return $out;
}

function event_type_write(string $listingId, array $t, int $n): void
{
    if ($t['gone']) { dbExecute('DELETE FROM ticket_types WHERE id = ? AND listing_id = ? AND total_quantity = remaining_quantity', [$t['id'], $listingId]); return; }
    $tier = stripos($t['name'], 'vip') !== false ? 'vip' : 'standard';
    $set = [$t['name'], $t['about'] ?: null, $t['price'], $t['max'], $t['from'], $t['until'] ? $t['until'] . ' 23:59:59' : null, $t['on'] ? 1 : 0, $tier, $n];
    if ($t['id']) {
        $row = dbQueryOne('SELECT total_quantity, remaining_quantity FROM ticket_types WHERE id = ? AND listing_id = ? FOR UPDATE', [$t['id'], $listingId]);
        $sold = (int) $row['total_quantity'] - (int) $row['remaining_quantity'];
        if ($sold > $t['many']) throw new RuntimeException($sold . ' ' . $t['name'] . ' tickets are already sold, so there cannot be fewer.');
        dbExecute('UPDATE ticket_types SET name = ?, description = ?, price = ?, max_per_customer = ?, sale_start = ?, sale_end = ?, is_active = ?, tier = ?, sort_order = ?, total_quantity = ?, remaining_quantity = ? WHERE id = ?', [...$set, $t['many'], $t['many'] - $sold, $t['id']]);
    } else dbExecute("INSERT INTO ticket_types (name, description, price, max_per_customer, sale_start, sale_end, is_active, tier, sort_order, total_quantity, remaining_quantity, listing_id, category) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [...$set, $t['many'], $t['many'], $listingId, $tier === 'vip' ? 'VIP' : 'General Admission']);
}

/** Takes the event off the website, or puts it back. Tickets already sold still work. */
function event_show(string $vendorId, string $id, bool $on): string
{
    global $pdo; $e = event_one($vendorId, $id);
    if (!in_array($e['status'], $on ? ['PAUSED'] : ['PUBLISHED'], true)) throw new RuntimeException('Nothing was changed. Refresh the page and look again.');
    if ($on && $e['over']) throw new RuntimeException('That day has passed. Change the day first.');
    dbExecute('UPDATE tie_events_events SET status = ?, updated_by = ?, version = version + 1 WHERE id = ?', [$on ? 'PUBLISHED' : 'PAUSED', $vendorId, $e['id']]);
    (new UthengaEventsService($pdo))->syncListing((string) $e['id']); uthenga_cache_invalidate();
    return $e['title'] . ($on ? ' is on sale again.' : ' is off the website. Tickets already sold still work.');
}

/** The same event for another day: a draft with everything filled in except the day. */
function event_copy(string $vendorId, string $id): string
{
    global $pdo; $e = event_one($vendorId, $id);
    $new = (string) (new UthengaEventsService($pdo))->duplicate((string) $e['id'], $vendorId, ['id' => $vendorId, 'name' => uthenga_vendor_business_name($vendorId)], ['title' => $e['title'], 'copy_description' => 1, 'copy_media' => 1, 'copy_tickets' => 1, 'copy_pricing' => 1])['event']['id'];
    dbExecute('UPDATE tie_events_events SET start_date = NULL, end_date = NULL WHERE id = ?', [$new]); dbExecute('DELETE FROM tie_events_schedule_occurrences WHERE event_id = ?', [$new]);
    dbExecute('UPDATE listings l INNER JOIN tie_events_events e ON e.listing_id = l.id SET l.image = COALESCE(e.cover_image_url, \'\') WHERE e.id = ?', [$new]);
    return $new;
}

/* ── Tickets sold or given by the organiser ──────────────────────────────── */

/** Sells tickets at the door or by phone, or gives them to guests. Cash stays the organiser's own. Returns the booking's id. */
function event_sell(string $vendorId, string $id, array $in): string
{
    $many = max(1, (int) ($in['many'] ?? 1)); $free = !empty($in['free']); $phone = mb_substr(trim((string) ($in['phone'] ?? '')), 0, 30);
    $names = array_values(array_filter(array_map(static fn($n): string => mb_substr(trim((string) $n), 0, 120), (array) ($in['names'] ?? [])), static fn(string $n): bool => $n !== ''));
    if (!$names) throw new RuntimeException($free ? 'Enter the guest’s name.' : 'Enter the buyer’s name.');
    if ($many > 50) throw new RuntimeException('Sell up to 50 tickets at a time.');
    while (count($names) < $many) $names[] = $names[0];
    return stay_once(static function () use ($vendorId, $id, $in, $many, $free, $phone, $names): string {
        global $pdo; $e = event_one($vendorId, $id);
        if ($e['state'] === 'draft') throw new RuntimeException('Put the event on sale first.');
        if (!in_array($e['state'], ['sale', 'hidden'], true)) throw new RuntimeException('This event is over, so no more tickets can be sold.');
        $type = null; $on = array_values(array_filter($e['types'], static fn(array $t): bool => (bool) $t['is_active'])); foreach ($on as $t) if ((int) $t['id'] === (int) ($in['type'] ?? 0) || count($on) === 1) $type = $t;
        if (!$type) throw new RuntimeException('Choose the ticket.');
        if (dbExecuteAffected('UPDATE ticket_types SET remaining_quantity = remaining_quantity - ? WHERE id = ? AND remaining_quantity >= ?', [$many, $type['id'], $many]) !== 1) {
            $left = (int) dbQueryOne('SELECT remaining_quantity FROM ticket_types WHERE id = ?', [$type['id']])['remaining_quantity'];
            throw new RuntimeException($left ? 'Only ' . $left . ' ' . $type['name'] . ($left === 1 ? ' ticket is' : ' tickets are') . ' left.' : $type['name'] . ' is sold out. Add more to the event if you have room.');
        }
        $paid = $free || (float) $type['price'] === 0.0 || empty($in['owes']); $how = in_array($in['how'] ?? '', STAY_PAID_BY, true) ? $in['how'] : 'Cash';
        $booking = 'BKG-' . strtoupper(bin2hex(random_bytes(6))); $cost = $free ? 0.0 : (float) $type['price'] * $many;
        $details = ['quantity' => $many, 'ticket_type_id' => (int) $type['id'], 'ticket_type' => $type['name'], 'phone' => $phone] + ($free ? ['comp_reason' => 'Guest'] : ['desk' => ['paid' => $paid, 'how' => $paid ? $how : '']]);
        dbExecute("INSERT INTO bookings (id, listing_id, ticket_type_id, quantity, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, details, currency, total_price, payment_status, payment_gateway, booking_status, qr_code, booked_at, confirmed_at) VALUES (?, ?, ?, ?, ?, ?, 'event', ?, ?, '', ?, 'MWK', ?, ?, ?, 'confirmed', ?, NOW(), NOW())",
            [$booking, $e['listing_id'], $type['id'], $many, $e['title'], (string) $e['cover_image_url'], $vendorId, $names[0], json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $cost, $free ? 'Paid' : 'Pending', $free ? 'Complimentary' : 'desk', 'UTHENGA-' . $booking]);
        (new UthengaTicketsService($pdo))->issueTickets(dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$booking]));
        foreach (dbQuery('SELECT id FROM event_tickets WHERE booking_id = ? ORDER BY id', [$booking]) as $n => $t) {
            dbExecute('UPDATE event_tickets SET holder_name = ?, holder_email = NULL, holder_phone = ? WHERE id = ?', [$names[$n], $phone ?: null, $t['id']]);
            if (!empty($in['now']) && $e['today'] && ($no = UthengaGate::admit($pdo, $t['id'], $vendorId, 'Door sale')) !== '') throw new RuntimeException('The tickets could not be used at the door. Nothing was sold.');
        }
        return $booking;
    });
}

function event_ticket(string $vendorId, string $ticket): array
{
    return dbQueryOne('SELECT t.*, l.vendor_id, l.title, b.customer_id, b.customer_name, b.payment_gateway, b.payment_status, b.booking_status, b.quantity, b.total_price, b.details, b.listing_title, b.customer_email FROM event_tickets t INNER JOIN listings l ON l.id = t.listing_id INNER JOIN bookings b ON b.id = t.booking_id WHERE t.id = ? AND l.vendor_id = ? AND l.listing_type IN (\'event\', \'tour\') FOR UPDATE', [strtoupper($ticket), $vendorId]) ?: throw new RuntimeException('That ticket is not one of yours.');
}

/** Lets someone in by name, for when the phone cannot scan, or undoes it. */
function event_let_in(string $vendorId, string $ticket, bool $in): string
{
    return stay_once(static function () use ($vendorId, $ticket, $in): string {
        global $pdo; $t = event_ticket($vendorId, $ticket);
        $door = array_values(array_filter(UthengaGate::doors($vendorId), static fn(array $d): bool => $d['id'] === $t['listing_id'] . (($on = (string) ((json_decode((string) $t['details'], true) ?: [])['tour_date'] ?? '')) !== '' ? '@' . $on : '')))[0] ?? null;
        if (!$door || !$door['open']) throw new RuntimeException('You can let people in on the day itself.');
        if ($in) {
            $no = UthengaGate::admit($pdo, $t['id'], $vendorId, 'By name');
            if ($no !== '') throw new RuntimeException($no === 'ALREADY_CHECKED_IN' ? $t['holder_name'] . ' is already in.' : 'That ticket cannot be used. It was cancelled or never paid for.');
            return $t['holder_name'] . ' is in.' . (event_owes($t) ? ' They still have to pay ' . uthenga_plain_mwk((float) $t['total_price'] / max(1, (int) $t['quantity'])) . '.' : '');
        }
        if (!$t['checked_in_at']) throw new RuntimeException($t['holder_name'] . ' is not in.');
        dbExecute("UPDATE event_tickets SET status = 'ISSUED', checked_in_at = NULL, checked_in_by = NULL, checked_in_gate = NULL WHERE id = ?", [$t['id']]);
        $used = dbCount('SELECT COUNT(*) FROM event_tickets WHERE booking_id = ? AND checked_in_at IS NOT NULL', [$t['booking_id']]);
        dbExecute('UPDATE bookings SET tickets_used = ?, ticket_status = ? WHERE id = ?', [$used, $used ? 'partially_used' : 'active', $t['booking_id']]);
        return $t['holder_name'] . ' is out again, and the ticket can be used.';
    });
}

function event_paid(string $vendorId, string $ticket): string
{
    return stay_once(static function () use ($vendorId, $ticket): string {
        $t = event_ticket($vendorId, $ticket); $x = json_decode((string) $t['details'], true) ?: [];
        if (!event_owes($t) || $t['status'] === 'CANCELLED') throw new RuntimeException('There is nothing left to pay for this ticket.');
        $x['desk'] = ['paid' => true, 'how' => 'Cash'];
        dbExecute('UPDATE bookings SET details = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $t['booking_id']]);
        return $t['customer_name'] . ' has paid' . ((int) $t['quantity'] > 1 ? ' for all ' . $t['quantity'] . ' tickets' : '') . '.';
    });
}

/* ── Telling people, and giving money back ───────────────────────────────── */

function uthenga_plain_mwk(float $v): string { return 'MK ' . number_format($v); }

/** Tells each online buyer once. Gives back those we could not reach, as "Name 0991…". */
function event_tell(array $people, string $vendorId, string $title, callable $words): array
{
    $ring = []; $done = [];
    foreach ($people as $p) {
        $account = (string) $p['customer_id'];
        if ($account !== '' && $account !== $vendorId) { if (isset($done[$account]) || uthenga_tell($account, 'event', $title, $words($p))) { $done[$account] = true; continue; } }
        $phone = (string) ($p['holder_phone'] ?? ''); $ring[preg_replace('/\D/', '', $phone) ?: $p['holder_name']] ??= $p['holder_name'] . ($phone !== '' ? ' ' . $phone : '');
    }
    return array_values($ring);
}

function event_ring(array $ring): string { return $ring ? ' Please ring ' . implode(', ', array_slice($ring, 0, 6)) . (count($ring) > 6 ? ' and ' . (count($ring) - 6) . ' more on the list' : '') . ', who did not buy online.' : ''; }

/** Money for cancelled tickets: our office for online payments, the organiser for cash. */
function event_money_back(array $rows, string $why): void
{
    $by = []; foreach ($rows as $r) $by[$r['booking_id']][] = $r;
    foreach ($by as $id => $tickets) {
        $b = dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$id]); if (!$b) continue;
        $left = dbCount("SELECT COUNT(*) FROM event_tickets WHERE booking_id = ? AND status NOT IN ('CANCELLED', 'REFUNDED')", [$id]);
        if ($left === 0) dbExecute("UPDATE bookings SET booking_status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$id]);
        if (strtolower((string) $b['payment_status']) !== 'paid' || (float) $b['total_price'] <= 0) continue;
        $say = $why . ' ' . ($left === 0 ? 'The buyer is due everything back.' : count($tickets) . ' of ' . $b['quantity'] . ' tickets were cancelled, so ' . uthenga_plain_mwk(giveback_unit($b) * count($tickets)) . ' is due back.');
        $made = uthenga_create_refund_ticket($b, $say);
        if (!$made['created']) dbExecute('UPDATE support_tickets SET message = ? WHERE id = ?', [(dbQueryOne('SELECT message FROM support_tickets WHERE id = ?', [$made['ticket_id']])['message'] ?? '') . "\n\n" . $say, $made['ticket_id']]);
    }
}

/** Cancels one ticket, and frees the place. */
function event_drop(string $vendorId, string $ticket): string
{
    $t = stay_once(static function () use ($vendorId, $ticket): array {
        $t = event_ticket($vendorId, $ticket);
        if (in_array($t['status'], ['CANCELLED', 'REFUNDED', 'TRANSFERRED'], true)) throw new RuntimeException('That ticket is already cancelled.');
        if ($t['checked_in_at']) throw new RuntimeException($t['holder_name'] . ' is already in, so the ticket cannot be cancelled.');
        dbExecute("UPDATE event_tickets SET status = 'CANCELLED' WHERE id = ?", [$t['id']]);
        dbExecute('UPDATE ticket_types SET remaining_quantity = LEAST(remaining_quantity + 1, total_quantity) WHERE id = ?', [$t['ticket_type_id']]);
        return $t;
    });
    event_money_back([$t], uthenga_vendor_business_name($vendorId) . ' cancelled a ticket.');
    $how = event_how($t); $paid = $how === 'online' && (float) $t['total_price'] > 0;
    $ring = event_tell([$t], $vendorId, 'Your ticket was cancelled', static fn(): string => $t['title'] . ', for ' . $t['holder_name'] . '.' . ($paid ? ' You will get your money back.' : ''));
    return $t['holder_name'] . '’s ticket no longer works, and the place can be sold again.' . ($paid ? ' Our office sends their money back.' : ($how === 'door' ? ' If they paid you, give it back to them.' : '')) . event_ring($ring);
}

/** A message from the organiser to everyone with a ticket. */
function event_message(string $vendorId, string $id, string $words): string
{
    $e = event_one($vendorId, $id); $words = mb_substr(trim($words), 0, 600);
    if (mb_strlen($words) < 5) throw new RuntimeException('Write your message first.');
    if (preg_match('~https?://|www\.|\bwa\.me\b~i', $words)) throw new RuntimeException('Leave links out. People trust messages from Uthenga, so we do not send links for anyone.');
    if (dbCount("SELECT COUNT(*) FROM tie_events_audit_log WHERE event_id = ? AND action = 'event.message' AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)", [$e['id']]) >= 3) throw new RuntimeException('You have sent three messages in the last day. Wait until tomorrow, so people keep reading them.');
    $people = event_people((string) $e['listing_id']); if (!$people) throw new RuntimeException('Nobody has a ticket yet.');
    dbExecute("INSERT INTO tie_events_audit_log (event_id, actor_id, action, field_changes) VALUES (?, ?, 'event.message', ?)", [$e['id'], $vendorId, json_encode(['message' => $words], JSON_UNESCAPED_UNICODE)]);
    $ring = event_tell($people, $vendorId, 'About ' . $e['title'], static fn(): string => $words . "\n\n" . uthenga_vendor_business_name($vendorId));
    return 'Your message is sent to everyone who bought online.' . event_ring($ring);
}

/** The event does not happen. Every ticket stops working, everyone is told, and everyone who paid gets it back. */
function event_cancel(string $vendorId, string $id, string $why): string
{
    global $pdo; $why = mb_substr(trim($why), 0, 200);
    [$e, $gone] = stay_once(static function () use ($vendorId, $id, $why, $pdo): array {
        $e = event_one($vendorId, $id);
        if ($e['state'] === 'draft') throw new RuntimeException('Nobody can see this event yet. Delete it instead.');
        if (!in_array($e['state'], ['sale', 'hidden'], true)) throw new RuntimeException('This event is already over or cancelled.');
        $gone = event_people((string) $e['listing_id'], '', false, 100000);
        if (array_filter($gone, static fn(array $p): bool => (bool) $p['checked_in_at']) && $e['start_date'] < uthenga_malawi('Y-m-d')) throw new RuntimeException('People have already been to this event, so it cannot be cancelled here. Ask our office to help.');
        dbExecute("UPDATE event_tickets t INNER JOIN bookings b ON b.id = t.booking_id SET t.status = 'CANCELLED' WHERE t.listing_id = ? AND t.status NOT IN ('REFUNDED', 'TRANSFERRED')", [$e['listing_id']]);
        dbExecute("UPDATE tie_events_events SET status = 'CANCELLED', updated_by = ?, version = version + 1 WHERE id = ?", [$vendorId, $e['id']]);
        dbExecute("INSERT INTO tie_events_audit_log (event_id, actor_id, action, field_changes) VALUES (?, ?, 'event.cancelled', ?)", [$e['id'], $vendorId, json_encode(['reason' => $why], JSON_UNESCAPED_UNICODE)]);
        (new UthengaEventsService($pdo))->syncListing((string) $e['id']);
        return [$e, $gone];
    });
    // Anyone half way through paying is let go; money that still arrives is sent back (see event_late_money).
    foreach (dbQuery("SELECT id FROM bookings WHERE listing_id = ? AND payment_status = 'Pending' AND payment_gateway <> 'desk' AND booking_status <> 'cancelled'", [$e['listing_id']]) as $b) try { UthengaPaymentEngine::releaseEventInventory((string) $b['id']); } catch (Throwable $x) { error_log('[Events] ' . $x->getMessage()); }
    event_money_back($gone, uthenga_vendor_business_name($vendorId) . ' cancelled ' . $e['title'] . ', ' . event_when($e) . '.');
    $ring = event_tell($gone, $vendorId, $e['title'] . ' is cancelled', static fn(array $p): string => $e['title'] . ', ' . event_when($e) . ', will not take place. ' . ($why !== '' ? rtrim($why, '.') . '. ' : '') . ((float) $p['total_price'] > 0 ? 'You will get all your money back.' : ''));
    uthenga_cache_invalidate();
    if (!$gone) return 'The event is cancelled. Nobody had a ticket.';
    $online = count(array_filter($gone, static fn(array $p): bool => event_how($p) === 'online')); $door = count(array_filter($gone, static fn(array $p): bool => event_how($p) === 'door' && !event_owes($p)));
    return 'The event is cancelled.' . ($online ? ' Everyone who bought online has been told, and our office sends their money back.' : '') . ($door ? ' Give back the money of those who paid you.' : '') . event_ring($ring);
}

/** A payment arrived after the event was cancelled, or after its tickets went to someone else. True when the money must go back. */
function event_late_money(array $b): bool
{
    if ($b['listing_type'] === 'tour') {
        // A tour holds an unpaid place for 15 minutes. After that it may be sold, or the day cancelled.
        $listing = dbQueryOne('SELECT * FROM listings WHERE id = ?', [$b['listing_id']]) ?: []; $x = json_decode((string) $b['details'], true) ?: []; $day = (string) ($x['tour_date'] ?? '');
        $shut = in_array($day, (array) ((json_decode((string) ($listing['meta'] ?? ''), true) ?: [])['closedDates'] ?? []), true);
        $held = strtotime((string) dbQueryOne('SELECT NOW() AS n')['n']) - strtotime((string) $b['created_at']) < 900 && strtolower((string) $b['booking_status']) !== 'cancelled';
        if (!$listing || $day === '' || (!$shut && ($held || uthenga_tour_places_left($listing, $day) >= (int) $b['quantity']))) return false;
        dbExecute("UPDATE bookings SET booking_status = 'cancelled', payment_status = 'Paid', cancelled_at = NOW() WHERE id = ?", [$b['id']]);
        uthenga_create_refund_ticket($b, $shut ? 'The payment arrived after that day of the tour was cancelled. Everything is due back.' : 'The payment arrived after the places went to someone else. Everything is due back.');
        uthenga_notify_user((string) $b['customer_id'], 'tour', 'Your payment came too late', $b['listing_title'] . ($shut ? ' does not run on that day any more.' : ' had no places left.') . ' You will get all your money back.', 'dashboard.php');
        return true;
    }
    if ($b['listing_type'] !== 'event') return false;
    $off = (string) (dbQueryOne('SELECT status FROM tie_events_events WHERE listing_id = ? LIMIT 1', [$b['listing_id']])['status'] ?? '') === 'CANCELLED';
    $held = strtolower((string) $b['payment_status']) === 'pending' && strtolower((string) $b['booking_status']) !== 'cancelled';
    if (!$off && $held) return false;
    if (!$off && (strtolower((string) $b['payment_status']) !== 'failed' || (int) $b['ticket_type_id'] === 0)) return false;
    // The places were let go while the money was on its way. Take them again if they are still there.
    if (!$off && dbExecuteAffected('UPDATE ticket_types SET remaining_quantity = remaining_quantity - ? WHERE id = ? AND remaining_quantity >= ?', [$b['quantity'], $b['ticket_type_id'], $b['quantity']]) === 1) return false;
    dbExecute("UPDATE bookings SET booking_status = 'cancelled', payment_status = 'Paid', cancelled_at = NOW() WHERE id = ?", [$b['id']]);
    uthenga_create_refund_ticket($b, $off ? 'The payment arrived after the event was cancelled. Everything is due back.' : 'The payment arrived after the tickets were sold to someone else. Everything is due back.');
    uthenga_notify_user((string) $b['customer_id'], 'event', 'Your payment came too late', $b['listing_title'] . ($off ? ' was cancelled.' : ' had no tickets left.') . ' You will get all your money back.', 'dashboard.php');
    return true;
}

/* ── Helpers at the gate ─────────────────────────────────────────────────── */

function event_helpers(string $vendorId): array
{
    global $pdo; require_once __DIR__ . '/tie/Staff.php'; $staff = new UthengaStaffService($pdo);
    $in = $staff->staffMembers($vendorId)['items'];
    foreach ($in as &$s) $s['events'] = array_column(dbQuery("SELECT e.title FROM tie_staff_assignments a INNER JOIN tie_events_events e ON e.id = a.event_id COLLATE utf8mb4_general_ci WHERE a.staff_id = ? AND a.status IN ('active', 'scheduled') ORDER BY e.start_date", [$s['staff_id']]), 'title');
    unset($s);
    $wait = array_values(array_filter($staff->invitations($vendorId), static fn(array $i): bool => in_array($i['status'], ['pending', 'expired'], true)));
    return [$in, $wait];
}

/** Invites someone to scan tickets. They get an email, and use their own phone. */
function event_helper_add(string $vendorId, array $in): string
{
    global $pdo; require_once __DIR__ . '/tie/Staff.php'; $staff = new UthengaStaffService($pdo); $staff->ensureBaselineRoles($vendorId);
    $name = preg_split('/\s+/', trim((string) ($in['name'] ?? '')), 2); $email = strtolower(trim((string) ($in['email'] ?? '')));
    if (count($name) < 2 || $name[1] === '') throw new RuntimeException('Enter their first name and surname.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter their email address. That is where we send the invitation.');
    if ($email === strtolower((string) (dbQueryOne('SELECT email FROM users WHERE id = ?', [$vendorId])['email'] ?? ''))) throw new RuntimeException('That is you. You can already scan tickets.');
    $events = array_values(array_filter((array) ($in['events'] ?? []), 'is_string'));
    if (!$events) throw new RuntimeException('Choose the events they help at.');
    $all = in_array('all', $events, true); $role = (string) dbQueryOne("SELECT id FROM tie_staff_roles WHERE vendor_id = ? AND role_key = 'checkin_staff'", [$vendorId])['id'];
    $me = ['id' => $vendorId, 'name' => mb_substr(uthenga_vendor_business_name($vendorId), 0, 30)];
    if ($user = dbQueryOne('SELECT id, name FROM users WHERE LOWER(email) = ?', [$email])) {
        $was = dbQueryOne('SELECT id, status FROM tie_staff WHERE vendor_id = ? AND user_id = ?', [$vendorId, $user['id']]);
        if ($was && $was['status'] === 'active') { $staff->assign($me, ['staff_id' => $was['id'], 'scope_type' => $all ? 'organization' : 'events', 'event_ids' => $all ? [] : $events, 'replace_scope' => 1]); return $user['name'] . ' is already on your team. The events they help at are changed.'; }
        if ($was) { dbExecute('DELETE FROM tie_staff_assignments WHERE staff_id = ?', [$was['id']]); dbExecute('DELETE FROM tie_staff WHERE id = ?', [$was['id']]); } // removed before: they start again
    }
    dbExecute('DELETE FROM tie_staff_invitations WHERE vendor_id = ? AND email = ?', [$vendorId, $email]); // the old link stops working, and there can be one invitation for each address
    $sent = $staff->invite($me, ['email' => $email, 'first_name' => $name[0], 'last_name' => $name[1], 'role_id' => $role, 'scope_type' => $all ? 'organization' : 'events', 'event_ids' => $all ? [] : $events]);
    return $name[0] . ($sent['emailed'] ? ' will get an email with a link. Once they open it, they can scan with their own phone.' : ' is invited, but the email did not go out. Press “Copy the link” below and send it to them.');
}

function event_helper_drop(string $vendorId, string $id, bool $invite): string
{
    global $pdo; require_once __DIR__ . '/tie/Staff.php';
    if ($invite) { if (dbExecuteAffected("UPDATE tie_staff_invitations SET status = 'revoked' WHERE id = ? AND vendor_id = ? AND status IN ('pending', 'expired')", [$id, $vendorId]) !== 1) throw new RuntimeException('That invitation is not yours.'); return 'The invitation no longer works.'; }
    (new UthengaStaffService($pdo))->setStatus(['id' => $vendorId, 'name' => uthenga_vendor_business_name($vendorId)], ['staff_id' => $id, 'status' => 'removed']);
    return 'They can no longer scan your tickets.';
}
