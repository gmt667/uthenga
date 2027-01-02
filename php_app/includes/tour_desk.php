<?php
/**
 * Everything a tour business does: the tour and the days it runs, people booked by phone, who is coming on each day,
 * moving people, cancelling a day, and letting them in. vendor/tours.php and the first screen use it. Places are
 * counted in catalog.php, the same for customers and owners. A problem the owner can put right is a RuntimeException in plain words.
 */
require_once __DIR__ . '/event_desk.php'; // tickets, telling people and giving money back work the same way
require_once __DIR__ . '/catalog.php';

const TOUR_KINDS = ['Guided tour', 'Safari', 'Boat trip', 'Hike', 'Village and culture', 'Cycling', 'Diving and snorkelling', 'Fishing', 'Birdwatching', 'City tour', 'Day visit'];
const TOUR_DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
const TOUR_PHOTOS = 6;

function tour_read(array $t): array
{
    $m = json_decode((string) $t['meta'], true) ?: []; $today = uthenga_malawi('Y-m-d');
    return $t + ['about' => $m, 'price' => (float) ($m['pricePerPerson'] ?? 0), 'size' => max(0, (int) ($m['maxGroupSize'] ?? 0)), 'leaves' => substr((string) ($m['leaves'] ?? ''), 0, 5), 'meet' => (string) ($m['meetingPoint'] ?? ''),
        'days' => max(1, (int) ($m['durationDays'] ?? 1)), 'next' => uthenga_tour_dates($t, $today, date('Y-m-d', strtotime($today . ' +' . TOUR_AHEAD . ' days'))), 'photos' => array_values(array_unique(array_filter(array_merge([(string) $t['image']], json_decode((string) ($t['gallery'] ?? ''), true) ?: []), static fn($p): bool => is_string($p) && $p !== '')))];
}

function tour_list(string $vendorId): array
{
    return array_map('tour_read', dbQuery("SELECT * FROM listings WHERE vendor_id = ? AND listing_type = 'tour' ORDER BY is_active DESC, title", [$vendorId]));
}

function tour_one(string $vendorId, string $id): array
{
    return tour_read(dbQueryOne("SELECT * FROM listings WHERE id = ? AND vendor_id = ? AND listing_type = 'tour'", [$id, $vendorId]) ?: throw new RuntimeException('That tour is not yours.'));
}

/** Everyone with a place, by the day they come: date => people. */
function tour_people(string $listingId, string $date = ''): array
{
    $by = [];
    foreach (event_people($listingId, '', false, 20000) as $p) { $x = json_decode((string) $p['details'], true) ?: []; $d = (string) ($x['tour_date'] ?? $x['tourDate'] ?? ''); if ($date === '' || $d === $date) $by[$d][] = $p; }
    ksort($by);
    return $date === '' ? $by : ($by[$date] ?? []);
}

function tour_when(array $t, string $day): string { return date('l j F', strtotime($day)) . ($t['leaves'] !== '' ? ', ' . $t['leaves'] : ''); }

/** "Every Saturday", "Mon, Wed and Sat", "every day". '' when nothing repeats. */
function tour_repeats(array $m): string
{
    $d = array_values(array_intersect(array_keys(TOUR_DAYS), array_map('intval', (array) ($m['weekly']['days'] ?? []))));
    if (!$d || (!empty($m['weekly']['until']) && $m['weekly']['until'] < uthenga_malawi('Y-m-d'))) return '';
    if (count($d) === 7) return 'every day';
    $full = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']; $w = array_map(static fn(int $n): string => $full[$n], $d);
    return 'every ' . (count($w) > 1 ? implode(', ', array_slice($w, 0, -1)) . ' and ' . end($w) : $w[0]);
}

/* ── The tour ────────────────────────────────────────────────────────────── */

/** @return array{0:string,1:string} its id, and what to say */
function tour_save(string $vendorId, array $in, array $files, bool $sell, bool $waiting): array
{
    $old = ($in['tour'] ?? '') !== '' ? tour_one($vendorId, (string) $in['tour']) : null; $live = $old && $old['is_active']; $full = $sell || $live;
    $word = static fn(string $k, int $n): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $n);
    $today = uthenga_malawi('Y-m-d'); $name = $word('name', 200); $about = $word('about', 5000); $town = $word('town', 120); $meet = $word('meet', 255);
    if ($name === '') throw new RuntimeException('Give the tour a name.');
    $kind = in_array($in['kind'] ?? '', TOUR_KINDS, true) ? (string) $in['kind'] : 'Guided tour';
    if ($full && mb_strlen($about) < 30) throw new RuntimeException('Say what people will do and see, in a sentence or two.');
    if ($full && $town === '') throw new RuntimeException('Enter the town or park it is in.');
    if ($full && $meet === '') throw new RuntimeException('Say where people meet you, such as Cape Maclear beach office.');
    $long = (int) ($in['long'] ?? 0); $hours = ($in['unit'] ?? 'days') === 'hours';
    if ($long < 1 && $full || $long > ($hours ? 23 : 60)) throw new RuntimeException($hours ? 'Enter how many hours it takes, up to 23.' : 'Enter how many days it takes, up to 60.');
    $price = trim((string) ($in['price'] ?? '')); $price = $price === '' && !$full ? 0.0 : stay_money($price, 'the price for one person');
    $size = (int) ($in['size'] ?? 0); if (($full && $size < 1) || $size > 500) throw new RuntimeException('Enter how many people you can take each time.');
    $leaves = $word('leaves', 5); if ($leaves !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $leaves)) throw new RuntimeException('Enter the time you leave like 07:30.');
    if ($full && $leaves === '') throw new RuntimeException('Enter the time you leave.');
    // Days: some every week, some single ones, or both.
    $weekly = array_values(array_intersect(array_keys(TOUR_DAYS), array_map('intval', (array) ($in['days'] ?? [])))); $until = $word('until', 10) !== '' ? stay_day($word('until', 10), 'last day') : null;
    if ($weekly && $until && $until < $today) throw new RuntimeException('The last day has passed. Choose a later one, or leave it empty.');
    $single = []; foreach ((array) ($in['dates'] ?? []) as $d) if (trim((string) $d) !== '') $single[] = stay_day(trim((string) $d), 'day');
    $single = array_values(array_unique(array_filter($single, static fn(string $d): bool => $d >= date('Y-m-d', strtotime($today . ' -90 days'))))); sort($single);
    if (count($single) > 200) throw new RuntimeException('Add up to 200 single days. For days that repeat, tick the days of the week.');
    $plan = []; foreach ((array) ($in['plan_title'] ?? []) as $i => $h) { $h = mb_substr(trim((string) $h), 0, 160); $b = mb_substr(trim((string) ($in['plan_text'][$i] ?? '')), 0, 1500); if ($h !== '' || $b !== '') $plan[] = ['day' => count($plan) + 1, 'title' => $h !== '' ? $h : 'Day ' . (count($plan) + 1), 'description' => $b]; }
    if (!$hours && count($plan) > max(1, $long)) throw new RuntimeException('The plan has more days than the tour, which takes ' . $long . ($long === 1 ? ' day.' : ' days.'));
    $spot = $word('spot', 900); $at = $old['about']['coordinates'] ?? null; if ($spot !== '') { require_once __DIR__ . '/papers.php'; [$la, $lo] = ut_spot_read($spot); $at = ['lat' => $la, 'lng' => $lo]; } elseif (array_key_exists('spot', $in)) $at = null;
    $link = $word('video', 500); require_once __DIR__ . '/videos.php'; if ($link !== '' && ut_video_id($link) === '') throw new RuntimeException('That is not a link to a YouTube video. Open the video on YouTube, press Share, and copy the link.');
    $drop = array_filter((array) ($in['drop'] ?? []), 'is_string'); $photos = array_values(array_filter($old['photos'] ?? [], static fn(string $p): bool => !in_array($p, $drop, true)));
    $new = stay_files($files['photos'] ?? null, 20); if (count($photos) + count($new) > TOUR_PHOTOS) throw new RuntimeException('A tour can have up to ' . TOUR_PHOTOS . ' photos. Take some off first.');

    $meta = ['tourKind' => $kind, 'durationDays' => $hours ? 1 : ($long ?: null), 'hours' => $hours ? $long : 0, 'pricePerPerson' => $price, 'maxGroupSize' => $size, 'leaves' => $leaves, 'meetingPoint' => $meet, 'sameDay' => ($in['cutoff'] ?? '') === 'day', 'weekly' => $weekly ? ['days' => $weekly, 'until' => $until] : null, 'datesAvailable' => $single,
        'included' => $word('included', 1500), 'bring' => $word('bring', 1000), 'itinerary' => $plan, 'town' => $town, 'coordinates' => $at, 'rules' => ['refund_policy' => isset(EVENT_REFUNDS[$in['refunds'] ?? '']) ? (string) $in['refunds'] : 'refund_before_event']] + ($old['about'] ?? []);
    unset($meta['showWhenApproved']);
    // A day stays shut only while it would otherwise run again.
    $meta['closedDates'] = array_values(array_filter((array) ($meta['closedDates'] ?? []), static fn($d): bool => is_string($d) && $d >= $today && !in_array($d, $single, true)));
    $probe = ['id' => $old['id'] ?? '', 'meta' => $meta]; $far = date('Y-m-d', strtotime($today . ' +' . TOUR_AHEAD . ' days')); $kept = [];
    if ($old) foreach (tour_people((string) $old['id']) as $d => $people) {
        if ($d < $today) continue;
        if (count($people) > $size) throw new RuntimeException(count($people) . ' people are booked on ' . date('j F', strtotime($d)) . ', so the group cannot be smaller than that.');
        if (!in_array($d, uthenga_tour_dates($probe, $d, $d), true)) { $meta['datesAvailable'][] = $d; $kept[] = date('j F', strtotime($d)); }
    }
    sort($meta['datesAvailable']); $probe['meta'] = $meta;
    if ($sell && !uthenga_tour_open_dates($probe)) throw new RuntimeException('Say when it runs: tick days of the week, or add a day still to come.');
    foreach ($new as $f) $photos[] = uthenga_store_image($f, 'tours');
    if ($full && !$photos) throw new RuntimeException('Add a photo of the tour.');
    if ($waiting && $sell) $meta['showWhenApproved'] = true;

    $id = $old['id'] ?? 'tour-' . bin2hex(random_bytes(5)); $where = $town; $json = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); $on = $waiting ? 0 : ($sell || $live ? 1 : 0);
    $set = [$name, $about, $where, $photos[0] ?? '', json_encode(array_slice($photos, 1), JSON_UNESCAPED_SLASHES), uthenga_vendor_business_name($vendorId), $on, $json, $id];
    if ($old) dbExecute('UPDATE listings SET title = ?, description = ?, location = ?, image = ?, gallery = ?, vendor_name = ?, is_active = ?, meta = ? WHERE id = ?', $set);
    else dbExecute("INSERT INTO listings (title, description, location, image, gallery, vendor_name, is_active, meta, id, listing_type, vendor_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'tour', ?)", [...$set, $vendorId]);
    $note = ''; try { ut_video_save($id, $link, $vendorId, $vendorId); } catch (RuntimeException $problem) { $note = ' The video was not added: ' . $problem->getMessage(); }
    uthenga_cache_invalidate();
    $say = $waiting ? 'Saved.' . ($sell ? ' It goes on the website by itself when your business opens.' : '') : ($sell && !$live ? $name . ' is on sale.' : 'Saved.' . ($on ? '' : ' Nobody can see it until you put it on sale.'));
    if ($kept) $say .= ' People are booked on ' . implode(', ', array_slice($kept, 0, 4)) . ', so ' . (count($kept) === 1 ? 'that day stays' : 'those days stay') . '. If it does not run then, cancel the day on the tour’s page and we tell them.';
    // A new time or meeting point matters to everyone who is coming.
    if ($old) {
        $news = []; if ($old['leaves'] !== '' && $old['leaves'] !== $leaves) $news[] = 'It now leaves at ' . $leaves . ', not ' . $old['leaves'] . '.'; if ($old['meet'] !== '' && $meet !== '' && strcasecmp($old['meet'], $meet) !== 0) $news[] = 'You now meet at ' . $meet . '.';
        if ($news) { $who = []; foreach (tour_people($id) as $d => $people) if ($d >= $today) foreach ($people as $p) $who[] = $p + ['day' => $d];
            if ($who) $say .= ' Everyone who booked online has been told.' . tour_ring(event_tell($who, $vendorId, $name . ' has changed', static fn(array $p): string => implode(' ', $news) . ' Your place on ' . date('j F', strtotime($p['day'])) . ' is kept.')); }
    }
    return [$id, $say . $note];
}

function tour_ring(array $ring): string { return str_replace('who did not buy online', 'who did not book online', event_ring($ring)); }

function tour_show(string $vendorId, string $id, bool $on): string
{
    $t = tour_one($vendorId, $id);
    if ($on && !uthenga_tour_open_dates($t)) throw new RuntimeException('Add a day still to come first.');
    if ($on && ($t['price'] <= 0 || !$t['photos'] || $t['size'] < 1)) throw new RuntimeException('Finish the tour first: it needs a price, a photo and how many people you take.');
    dbExecute('UPDATE listings SET is_active = ? WHERE id = ?', [$on ? 1 : 0, $id]); uthenga_cache_invalidate();
    return $t['title'] . ($on ? ' is on sale.' : ' is off the website. People already booked can still come.');
}

function tour_delete(string $vendorId, string $id): string
{
    $t = tour_one($vendorId, $id);
    if (dbCount('SELECT COUNT(*) FROM bookings WHERE listing_id = ?', [$id])) throw new RuntimeException('People have booked this tour, so it is kept for your records. Take it off the website instead.');
    dbExecute('DELETE FROM listings WHERE id = ?', [$id]); uthenga_cache_invalidate();
    return $t['title'] . ' is deleted.';
}

/* ── One day of a tour ───────────────────────────────────────────────────── */

/** Books people who rang or walked in. The money is the owner's own. Returns the booking's id. */
function tour_book(string $vendorId, string $id, array $in): string
{
    $many = max(1, (int) ($in['many'] ?? 1)); $phone = mb_substr(trim((string) ($in['phone'] ?? '')), 0, 30); $day = stay_day((string) ($in['day'] ?? ''), 'day');
    $names = array_values(array_filter(array_map(static fn($n): string => mb_substr(trim((string) $n), 0, 120), (array) ($in['names'] ?? [])), static fn(string $n): bool => $n !== ''));
    if (!$names) throw new RuntimeException('Enter a name.');
    while (count($names) < $many) $names[] = $names[0];
    return stay_once(static function () use ($vendorId, $id, $in, $many, $phone, $day, $names): string {
        global $pdo; dbQueryOne('SELECT id FROM listings WHERE id = ? FOR UPDATE', [$id]); $t = tour_one($vendorId, $id);
        if ($day < uthenga_malawi('Y-m-d') || !in_array($day, uthenga_tour_dates($t, $day, $day), true)) throw new RuntimeException('The tour does not run on that day. Add the day to the tour first.');
        $left = uthenga_tour_places_left($t, $day); if ($many > $left) throw new RuntimeException($left ? 'Only ' . $left . ($left === 1 ? ' place is' : ' places are') . ' left that day.' : 'That day is full.');
        $typed = trim((string) ($in['total'] ?? '')); $cost = $typed !== '' ? stay_money($typed, 'what they pay in all') : $t['price'] * $many;
        $paid = empty($in['owes']); $how = in_array($in['how'] ?? '', STAY_PAID_BY, true) ? $in['how'] : 'Cash'; $booking = 'BKG-' . strtoupper(bin2hex(random_bytes(6)));
        $details = ['quantity' => $many, 'tour_date' => $day, 'phone' => $phone, 'desk' => ['paid' => $paid, 'how' => $paid ? $how : '']];
        dbExecute("INSERT INTO bookings (id, listing_id, quantity, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, details, currency, total_price, payment_status, payment_gateway, booking_status, qr_code, booked_at, confirmed_at) VALUES (?, ?, ?, ?, ?, 'tour', ?, ?, '', ?, 'MWK', ?, 'Pending', 'desk', 'confirmed', ?, NOW(), NOW())",
            [$booking, $id, $many, $t['title'], (string) $t['image'], $vendorId, $names[0], json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $cost, 'UTHENGA-' . $booking]);
        (new UthengaTicketsService($pdo))->issueTickets(dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$booking]));
        foreach (dbQuery('SELECT id FROM event_tickets WHERE booking_id = ? ORDER BY id', [$booking]) as $n => $k) dbExecute('UPDATE event_tickets SET holder_name = ?, holder_email = NULL, holder_phone = ? WHERE id = ?', [$names[$n], $phone ?: null, $k['id']]);
        return $booking;
    });
}

/** Puts a whole booking on another day. */
function tour_move(string $vendorId, string $id, string $booking, string $to): string
{
    $to = stay_day($to, 'new day');
    [$t, $people, $was] = stay_once(static function () use ($vendorId, $id, $booking, $to): array {
        dbQueryOne('SELECT id FROM listings WHERE id = ? FOR UPDATE', [$id]); $t = tour_one($vendorId, $id);
        $people = array_values(array_filter(event_people($id, '', false, 20000), static fn(array $p): bool => $p['booking_id'] === $booking)); if (!$people) throw new RuntimeException('That booking is not on this tour.');
        if (array_filter($people, static fn(array $p): bool => (bool) $p['checked_in_at'])) throw new RuntimeException('They have already come, so they cannot be moved.');
        $x = json_decode((string) $people[0]['details'], true) ?: []; $was = (string) ($x['tour_date'] ?? $x['tourDate'] ?? '');
        if ($to === $was || $to < uthenga_malawi('Y-m-d') || !in_array($to, uthenga_tour_dates($t, $to, $to), true)) throw new RuntimeException('Choose another day the tour runs.');
        $left = uthenga_tour_places_left($t, $to); if ($left < count($people)) throw new RuntimeException($left ? 'Only ' . $left . ($left === 1 ? ' place is' : ' places are') . ' left that day.' : 'That day is full.');
        dbExecute('UPDATE bookings SET details = ? WHERE id = ?', [json_encode(['tour_date' => $to] + $x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $booking]);
        return [$t, $people, $was];
    });
    $ring = event_tell($people, $vendorId, 'Your tour is on another day', static fn(): string => $t['title'] . ' is now on ' . tour_when($t, $to) . ($was !== '' ? ', not ' . date('j F', strtotime($was)) : '') . '. Your ticket still works.');
    return $people[0]['customer_name'] . ' now comes on ' . date('l j F', strtotime($to)) . '.' . tour_ring($ring);
}

/** The tour does not run on this day. Everyone booked is told and gets their money back. */
function tour_close(string $vendorId, string $id, string $day, string $why): string
{
    $why = mb_substr(trim($why), 0, 200); $day = stay_day($day, 'day');
    [$t, $gone] = stay_once(static function () use ($vendorId, $id, $day): array {
        dbQueryOne('SELECT id FROM listings WHERE id = ? FOR UPDATE', [$id]); $t = tour_one($vendorId, $id);
        if ($day < uthenga_malawi('Y-m-d') || !in_array($day, uthenga_tour_dates($t, $day, $day), true)) throw new RuntimeException('The tour does not run on that day.');
        $gone = tour_people($id, $day); if (array_filter($gone, static fn(array $p): bool => (bool) $p['checked_in_at'])) throw new RuntimeException('People have already come on this day, so it cannot be cancelled here. Ask our office to help.');
        $m = $t['about']; $m['datesAvailable'] = array_values(array_diff((array) ($m['datesAvailable'] ?? []), [$day])); $m['closedDates'] = array_values(array_unique([...(array) ($m['closedDates'] ?? []), $day]));
        dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
        foreach ($gone as $p) dbExecute("UPDATE event_tickets SET status = 'CANCELLED' WHERE id = ?", [$p['id']]);
        return [$t, $gone];
    });
    uthenga_cache_invalidate();
    event_money_back($gone, uthenga_vendor_business_name($vendorId) . ' cancelled ' . $t['title'] . ' on ' . date('j F Y', strtotime($day)) . '.');
    $ring = event_tell($gone, $vendorId, 'Your tour is cancelled', static fn(array $p): string => $t['title'] . ', ' . tour_when($t, $day) . ', will not run. ' . ($why !== '' ? rtrim($why, '.') . '. ' : '') . ((float) $p['total_price'] > 0 ? 'You will get all your money back.' : ''));
    $say = $t['title'] . ' does not run on ' . date('l j F', strtotime($day)) . '.'; if (!$gone) return $say . ' Nobody had booked that day.';
    $cash = count(array_filter($gone, static fn(array $p): bool => event_how($p) === 'door' && !event_owes($p)));
    return $say . (count(array_filter($gone, static fn(array $p): bool => event_how($p) === 'online')) ? ' Everyone who booked online has been told, and our office sends their money back.' : '') . ($cash ? ' Give back the money of those who paid you.' : '') . tour_ring($ring);
}

/** Puts a cancelled day back. */
function tour_reopen(string $vendorId, string $id, string $day): string
{
    $t = tour_one($vendorId, $id); $m = $t['about']; $day = stay_day($day, 'day');
    if (!in_array($day, (array) ($m['closedDates'] ?? []), true)) throw new RuntimeException('That day is not cancelled.');
    $m['closedDates'] = array_values(array_diff($m['closedDates'], [$day])); if (!in_array($day, uthenga_tour_dates(['meta' => $m], $day, $day), true)) $m['datesAvailable'][] = $day;
    dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]); uthenga_cache_invalidate();
    return date('l j F', strtotime($day)) . ' is on sale again.';
}

/** A message to everyone coming on one day. */
function tour_message(string $vendorId, string $id, string $day, string $words): string
{
    $t = tour_one($vendorId, $id); $words = mb_substr(trim($words), 0, 600); $people = tour_people($id, $day);
    if (mb_strlen($words) < 5) throw new RuntimeException('Write your message first.');
    if (preg_match('~https?://|www\.|\bwa\.me\b~i', $words)) throw new RuntimeException('Leave links out. People trust messages from Uthenga, so we do not send links for anyone.');
    if (!$people) throw new RuntimeException('Nobody is booked on that day.');
    $sent = (array) ($t['about']['messages'] ?? []); $sent = array_values(array_filter($sent, static fn($at): bool => is_int($at) && $at > time() - 86400)); if (count($sent) >= 6) throw new RuntimeException('You have sent six messages in the last day. Wait until tomorrow, so people keep reading them.');
    dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode(['messages' => [...$sent, time()]] + $t['about'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
    return 'Your message is sent to everyone who booked online.' . tour_ring(event_tell($people, $vendorId, 'About ' . $t['title'] . ', ' . date('j F', strtotime($day)), static fn(): string => $words . "\n\n" . uthenga_vendor_business_name($vendorId)));
}
