<?php
/**
 * Uthenga AI reads what each business wrote about its own events, rooms and tours, and answers from that:
 * prices, dates, rooms, what is included, what is left. What the business has not said is never filled in.
 * It is said out loud, and the question goes to the owner, whose answer is used from then on.
 */
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/availability.php';
require_once __DIR__ . '/amai_map.php';

/** Words found in many names. One of these alone does not point at a listing. */
const AMAI_LOOSE = ['the', 'and', 'for', 'with', 'from', 'music', 'concert', 'show', 'festival', 'gospel', 'football', 'netball', 'events', 'event', 'tour', 'tours', 'live', 'lake', 'park', 'game', 'city', 'night', 'food', 'weekend', 'district', 'final', 'praise', 'worship', 'sunset', 'sunrise', 'dawn', 'island', 'beach', 'lodge', 'hotel', 'house', 'guest', 'cottage', 'cottages', 'resort', 'inn', 'hostel', 'party', 'derby', 'sessions', 'session', 'safari', 'snorkeling', 'snorkelling', 'hiking', 'hike', 'trail', 'run', 'sail', 'boat', 'foot', 'breakfast', 'dinner', 'summit', 'conference', 'international', 'national', 'friendly', 'capital', 'plateau', 'wildlife', 'private', 'area', 'malawi', 'south', 'north', 'east', 'africa', 'year', 'end', 'new', 'eve', 'innovation', 'tech', 'acoustic', 'hopping', 'hill', 'mount', 'ridge', 'garden', 'gardens', 'road', 'street', 'open', 'day', 'home', 'view', 'bay', 'cup', 'big', 'bullets', 'wanderers', 'queens', 'drums', 'stars', 'awards', 'youth', 'family', 'kids', 'trip', 'car', 'bus', 'coach', 'club', 'centre', 'grand', 'royal', 'green', 'golden', 'blue', 'sun', 'river', 'mountain', 'forest', 'nature', 'camp', 'pine'];

/** What people ask a place or a show about: how they say it, how a business writes it, and its name in a sentence. */
const AMAI_TOPICS = [
    'pool' => ['(?:swimming )?pools?', '', 'a pool'], 'wifi' => ['wi ?fi|internet', '', 'wifi'], 'gym' => ['gym', '', 'a gym'], 'spa' => ['spa|massages?', '', 'a spa'], 'restaurant' => ['restaurants?', '', 'a restaurant'], 'parking' => ['parking|park (?:my|a|the|our) cars?', 'parking|car park', 'parking'], 'breakfast' => ['breakfast', '', 'breakfast'],
    'conference' => ['conference (?:room|hall|centre|center)s?|meeting rooms?', '', 'a conference room'], 'cool' => ['air ?con(?:ditioning|ditioned|ditioner)?|a\/?c|fans?', 'air ?con|\bac\b|\bfans?\b', 'air conditioning'], 'hot water' => ['hot (?:water|showers?)', '', 'hot water'], 'tv' => ['tv|television|dstv', '', 'a TV'], 'kitchen' => ['kitchen|self.?catering|cook', 'kitchen|self.?catering', 'a kitchen'],
    'bar' => ['bar', '', 'a bar'], 'laundry' => ['laundry', '', 'laundry'], 'pickup' => ['(?:airport )?(?:pick.?up|transfers?|shuttle)', 'pick.?up|transfer|shuttle', 'pick-up'], 'children' => ['child(?:ren)?|kids?|bab(?:y|ies)|toddlers?|infants?|under ?age|age limit|how old|years old|all ages|famil(?:y|ies)', 'child|kids?|bab(?:y|ies)|infant|\bages?\b|adults only|famil(?:y|ies)|under \d', 'children or an age limit'], 'pets' => ['pets?|dogs?|cats?', '', 'pets'], 'smoking' => ['smok(?:e|ing)', '', 'smoking'],
    'wheelchair' => ['wheel ?chairs?|disabled|disabilit\w+|accessible', '', 'wheelchairs'], 'power' => ['generator|power (?:cuts?|back.?up)|back.?up power|solar|electricity|blackouts?|load ?shedding', 'generator|back.?up|solar|inverter', 'back-up power'], 'security' => ['security|guards?|cctv|safe there', 'security|guard|cctv', 'security'], 'camping' => ['camp(?:ing)?|tents?', '', 'camping'], 'braai' => ['braai|barbecue|bbq', '', 'a braai place'],
    'own food' => ['bring (?:my |our |your |in )*(?:own )?(?:food|drinks?|alcohol|cooler ?box\w*|cooler)', 'cooler|own (?:food|drink)|outside food|bring', 'bringing your own food or drinks'], 'food' => ['food|lunch|dinner|meals?|eat|snacks?', 'food|lunch|dinner|meal|grill|snack|restaurant|breakfast', 'food'], 'drinks' => ['drinks?|alcohol|beers?', 'drinks?|beer|bar\b|wine|alcohol', 'drinks'], 'seats' => ['chairs?|sit down|seating|seats? (?:numbered|reserved)', 'seat|chair|standing', 'seating'], 'toilets' => ['toilets?|bathrooms?|en.?suite|showers?', 'toilet|bathroom|en.?suite|shower', 'the toilets or bathrooms'],
    'dress' => ['dress code|what (?:should|do|to) .*\bwear|wear', 'dress|wear|attire', 'a dress code'], 'camera' => ['cameras?|photos?|film(?:ing)?', 'camera|photo|film', 'cameras'], 're-entry' => ['re.?ent(?:er|ry)|go out and come back|leave and come back', 're.?entr|re.?enter', 'going out and coming back'], 'rain' => ['(?:if|when) it rains|rain|indoors?|outdoors?', 'rain|indoor|outdoor|tent|marquee', 'what happens if it rains'], 'bring' => ['what (?:should|do|must|to) .*\bbring|bring', 'bring|pack|carry', 'what to bring'], 'guide' => ['guides?', 'guide', 'a guide'], 'fitness' => ['how (?:hard|difficult)|fit enough|beginners?|easy', 'fit|easy|hard|beginner|difficult|moderate', 'how hard it is'], 'swim' => ['swim', 'swim|life ?jacket', 'swimming'], 'refund' => ['refundable', 'refund', 'refunds'],
];

/** Everything on sale that has a page of its own. Buses are sold by departure and answered elsewhere. */
function amai_listing_all(): array
{
    static $all = null;
    if ($all !== null) return $all;
    $all = [];
    foreach (dbQuery("SELECT * FROM listings WHERE is_active = 1 AND listing_type IN ('event', 'accommodation', 'tour') LIMIT 2000") as $l) {
        $meta = json_decode((string) $l['meta'], true) ?: [];
        if (!empty($meta['privateDraft'])) continue;
        if ($l['listing_type'] === 'event' && ($on = substr((string) ($meta['date'] ?? ''), 0, 10)) !== '' && $on < uthenga_malawi('Y-m-d', '-3 days')) continue;
        $l['m'] = $meta; $l['plain'] = preg_replace('/ (?:19|20)\d\d$/', '', uthenga_map_plain($l['title']));
        $all[(string) $l['id']] = $l;
    }
    return $all;
}

/** Listings named in the question, surest first. @return array<int,array> each with 'sure' => whether its whole name was said */
function amai_listing_named(string $said): array
{
    $t = ' ' . uthenga_map_plain($said) . ' ';
    $towns = array_flip(array_map('uthenga_map_plain', [...AMAI_TOWNS, ...array_keys(UTHENGA_GUIDE)]));
    $how = [];
    foreach (amai_listing_all() as $l) foreach (array_unique(array_filter(explode(' ', $l['plain']), static fn(string $w): bool => strlen($w) > 2)) as $w) $how[$w] = ($how[$w] ?? 0) + 1;
    $hits = [];
    foreach (amai_listing_all() as $id => $l) {
        if (strlen($l['plain']) > 4 && !isset($towns[$l['plain']]) && str_contains($t, ' ' . $l['plain'] . ' ')) { $hits[$id] = ['sure' => true, 'score' => 100 + strlen($l['plain'])] + $l; continue; }
        $words = array_values(array_filter(explode(' ', $l['plain']), static fn(string $w): bool => strlen($w) > 2 && !in_array($w, ['the', 'and', 'for'], true)));
        $own = array_filter($words, static fn(string $w): bool => strlen($w) > 3 && !in_array($w, AMAI_LOOSE, true) && !isset($towns[$w]) && $how[$w] === 1);
        $score = 0;
        foreach ($own as $w) if (str_contains($t, " $w ")) $score += 4;
        // Two words of the name, side by side, as in "the cup final".
        for ($i = 0; $i < count($words) - 1; $i++) if (str_contains($t, " {$words[$i]} {$words[$i + 1]} ") && !isset($towns[$words[$i] . ' ' . $words[$i + 1]]) && !(isset($towns[$words[$i]]) || isset($towns[$words[$i + 1]]))) $score += 5;
        if ($score > 3) $hits[$id] = ['sure' => false, 'score' => $score] + $l;
    }
    usort($hits, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
    // Something half said that fits two listings equally well points at neither.
    if (count($hits) > 1 && !$hits[0]['sure'] && $hits[0]['score'] === $hits[1]['score']) return [];
    return array_values(array_filter($hits, static fn(array $h): bool => $h['sure'] || $h === $hits[0]));
}

/** What is known about a listing, read fresh from what its owner put in and from the bookings. */
function amai_listing_facts(array $l): array
{
    $m = $l['m']; $kind = (string) $l['listing_type']; $id = (string) $l['id'];
    $live = uthenga_places_left($l);
    $f = ['kind' => $kind, 'title' => (string) $l['title'], 'where' => (string) $l['location'], 'address' => (string) ($l['venue_address'] ?? ''), 'by' => trim(preg_replace('/\s*\(sample\)$/i', '', (string) $l['vendor_name'])), 'live' => $live, 'prices' => [], 'list' => [], 'said' => [], 'times' => [], 'sample' => !empty($m['sample']) || uthenga_is_unsellable_sample((string) $l['vendor_id'])];
    $words = static fn($v): array => array_values(array_filter(array_map(static fn($x): string => trim(is_string($x) ? $x : (is_array($x) ? (string) ($x['name'] ?? $x['title'] ?? '') : '')), array_filter((array) $v, static fn($x): bool => is_string($x) || is_array($x)))));
    $f['list'] = $words(is_string($m['amenities'] ?? null) ? explode(',', $m['amenities']) : ($m['amenities'] ?? []));
    foreach ([(string) $l['description'], (string) ($m['notes'] ?? ''), (string) ($m['policies'] ?? ''), (string) ($m['rules'] ?? '')] as $s) if (trim($s) !== '') $f['said'][] = trim($s);
    if ($kind === 'event') {
        $e = uthenga_table_exists('tie_events_events') ? (dbQueryOne('SELECT * FROM tie_events_events WHERE listing_id = ? LIMIT 1', [$id]) ?: []) : [];
        $f['date'] = substr((string) ($m['date'] ?? $e['start_date'] ?? ''), 0, 10); $f['until'] = (string) ($e['end_date'] ?? '');
        $clock = static fn($v): string => is_string($v) && preg_match('/^(\d\d?:\d\d)/', $v, $x) ? $x[1] : '';
        $f['times'] = array_filter(['start' => $clock($m['time'] ?? '') ?: $clock($e['start_time'] ?? ''), 'end' => $clock($m['endTime'] ?? '') ?: $clock($e['end_time'] ?? ''), 'doors' => $clock($m['doorsOpen'] ?? '') ?: $clock($e['doors_open_time'] ?? '')]);
        foreach (['short_description', 'what_to_expect'] as $k) if (trim((string) ($e[$k] ?? '')) !== '') $f['said'][] = trim((string) $e[$k]);
        foreach (['policies', 'highlights'] as $k) foreach ($words(json_decode((string) ($e[$k] ?? ''), true) ?: []) as $s) $f['said'][] = $s;
        $f['programme'] = array_slice(array_values(array_filter((array) ($m['programme'] ?? $m['schedule'] ?? []), 'is_array')), 0, 6);
        foreach (dbQuery('SELECT id, name, description, price, max_per_customer, remaining_quantity, refundable, (sale_start IS NOT NULL AND sale_start > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS early, sale_start, (sale_end IS NOT NULL AND sale_end < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS late FROM ticket_types WHERE listing_id = ? AND is_active = 1 ORDER BY price, id', [$id]) as $t) {
            $f['prices'][] = ['name' => (string) $t['name'], 'price' => (float) $t['price'], 'left' => $live['items'][(string) $t['id']] ?? (int) $t['remaining_quantity'], 'note' => $t['early'] ? 'on sale from ' . date('j F', strtotime($t['sale_start'])) : ($t['late'] ? 'sales closed' : ''), 'about' => (string) $t['description'], 'max' => (int) $t['max_per_customer'], 'id' => (string) $t['id']];
            if (trim((string) $t['description']) !== '') $f['said'][] = $t['name'] . ': ' . trim((string) $t['description']);
        }
        if (!$f['prices']) foreach (['Standard' => 'standard', 'VIP' => 'vip'] as $n => $k) if ((float) ($m[$k . 'TicketPrice'] ?? 0) > 0) $f['prices'][] = ['name' => $n, 'price' => (float) $m[$k . 'TicketPrice'], 'left' => (int) ($m[$k . 'Available'] ?? 0), 'note' => '', 'about' => '', 'max' => 0, 'id' => $k];
        $f['capacity'] = (int) ($l['venue_capacity'] ?: ($m['venueCapacity'] ?? 0));
    } elseif ($kind === 'accommodation') {
        foreach (dbQuery('SELECT id, room_name, description, price_per_night, max_occupancy, amenities, total_rooms, sold_by, dorms, beds_each, sleeps_who FROM room_types WHERE listing_id = ? AND is_active = 1 ORDER BY price_per_night, id', [$id]) as $r) {
            $has = json_decode((string) $r['amenities'], true); $has = is_array($has) && array_is_list($has) ? $words($has) : [];
            $f['prices'][] = ['name' => (string) $r['room_name'], 'price' => (float) $r['price_per_night'], 'left' => $live['items'][(string) $r['id']] ?? 0, 'note' => '', 'about' => (string) $r['description'], 'max' => (int) $r['max_occupancy'], 'id' => (string) $r['id'], 'has' => $has];
            foreach ($has as $h) $f['list'][] = $h . ' (' . $r['room_name'] . ')';
            if ($r['sold_by'] === 'bed') { require_once __DIR__ . '/stays.php'; $f['said'][] = $r['room_name'] . ': ' . stay_about_room($r) . ' The price is for one bed.'; $f['list'][] = 'dorm beds (' . $r['room_name'] . ')'; }
            if (trim((string) $r['description']) !== '') $f['said'][] = $r['room_name'] . ': ' . trim((string) $r['description']);
        }
        if (!$f['prices']) foreach ((array) ($m['rooms'] ?? []) as $r) if (is_array($r) && (float) ($r['pricePerNight'] ?? 0) > 0) $f['prices'][] = ['name' => (string) ($r['type'] ?? $r['name'] ?? 'Room'), 'price' => (float) $r['pricePerNight'], 'left' => 0, 'note' => '', 'about' => '', 'max' => (int) ($r['capacity'] ?? 0), 'id' => '', 'has' => []];
        $p = uthenga_table_exists('tie_accommodation_properties') ? (dbQueryOne('SELECT * FROM tie_accommodation_properties WHERE listing_id = ? LIMIT 1', [$id]) ?: []) : [];
        $f['times'] = array_filter(['in' => substr((string) ($p['check_in_time'] ?? ''), 0, 5), 'out' => substr((string) ($p['check_out_time'] ?? ''), 0, 5)]);
        if ($f['address'] === '') $f['address'] = (string) ($p['address'] ?? '');
        if (!empty($p['id']) && uthenga_table_exists('tie_accommodation_facilities')) try { foreach (dbQuery('SELECT * FROM tie_accommodation_facilities WHERE property_id = ?', [$p['id']]) as $x) if (is_string($x['name'] ?? null)) $f['list'][] = $x['name']; } catch (Throwable) { /* another shape of table */ }
    } else {
        $f['tour'] = $m; $f['days'] = max(1, (int) ($m['durationDays'] ?? 1)); $f['group'] = (int) ($m['maxGroupSize'] ?? 0);
        $f['dates'] = array_filter($live['items'], static fn(int $n): bool => $n > 0);
        $f['includes'] = trim((string) ($m['included'] ?? '')); $f['meet'] = trim((string) ($m['meetingPoint'] ?? ''));
        $f['programme'] = array_slice(array_values(array_filter((array) ($m['itinerary'] ?? []), 'is_array')), 0, 6);
        foreach ($f['programme'] as $d) if (trim((string) ($d['description'] ?? '')) !== '') $f['said'][] = trim((string) $d['description']);
        if ($f['includes'] !== '') $f['said'][] = 'Included: ' . $f['includes'];
        if ((float) ($m['pricePerPerson'] ?? 0) > 0) $f['prices'][] = ['name' => 'each person', 'price' => (float) $m['pricePerPerson'], 'left' => $live['total'], 'note' => '', 'about' => '', 'max' => 0, 'id' => ''];
    }
    $f['list'] = array_values(array_unique($f['list']));
    return $f;
}

/** The card under an answer, the same shape as every other result. */
function amai_listing_card(array $l, array $f): array
{
    $from = uthenga_from_price($l); $kind = $f['kind'];
    return ['title' => $f['title'], 'about' => ($kind === 'event' && ($at = strtotime($f['date'] ?? '')) ? date('l j F', $at) . ', ' : '') . $f['where'], 'left' => $f['live']['items'] || !in_array($kind, ['event', 'tour', 'accommodation'], true) ? uthenga_left_words($f['live']['total'], $f['live']['unit'], $f['live']['when']) : uthenga_shut_words($kind), 'price' => $from > 0 ? ($kind === 'tour' ? '' : 'From ') . formatMWK($from) . (['accommodation' => ' a night', 'tour' => ' a person'][$kind] ?? '') : ($f['prices'] ? 'Free' : ''), 'image' => (string) $l['image'], 'url' => 'event-details.php?type=' . ($kind === 'accommodation' ? 'property' : $kind) . '&id=' . rawurlencode((string) $l['id'])];
}

/** The sentence of theirs that speaks about something, or nothing. */
function amai_listing_sentence(array $said, string $about): string
{
    foreach ($said as $text) foreach (preg_split('/(?<=[.!?])\s+|\R+/u', $text) as $s) if (mb_strlen($s = trim($s)) > 2 && preg_match('/' . $about . '/iu', $s)) return mb_strlen($s) > 260 ? mb_substr($s, 0, 257) . '…' : $s;
    return '';
}

/** The words of a question that are not the listing's own name and not filler. */
function amai_listing_words(string $question, string $title): array
{
    $name = explode(' ', uthenga_map_plain($title));
    return array_values(array_diff(amai_words($question), $name, amai_words($title), ['it', 'plac', 'place', 'allow', 'possibl', 'availabl', 'offer', 'provid', 'there', 'also', 'ar', 'use', 'us', 'be', 'one', 'event', 'lodge', 'lodg', 'hotel', 'tour', 'show', 'venue', 'venu']));
}

/** What a question is about, when it is one of the things people always ask. */
function amai_listing_topic(string $question): string
{
    $q = mb_strtolower($question);
    foreach (AMAI_TOPICS as $k => [$w]) if (preg_match('/\b(?:' . $w . ')\b/', $q)) return $k;
    return '';
}

/** What the owner has answered before, for this listing first and then for the whole business. */
function amai_listing_told(array $l, string $question): string
{
    if (!uthenga_table_exists('uthenga_listing_answers')) return '';
    $here = amai_listing_words($question, (string) $l['title']); $topic = amai_listing_topic(trim(str_ireplace((string) $l['title'], ' ', $question))); $best = ''; $most = 0;
    foreach (dbQuery("SELECT listing_id, question, answer FROM uthenga_listing_answers WHERE vendor_id = ? AND listing_id IN (?, '') AND answer IS NOT NULL", [$l['vendor_id'], $l['id']]) as $r) {
        $need = amai_listing_words((string) $r['question'], (string) $l['title']);
        $same = $topic !== '' && $topic === amai_listing_topic(trim(str_ireplace((string) $l['title'], ' ', (string) $r['question'])));
        // The same subject, or every word that matters in what they answered is in what is asked now.
        if (!$same && (!$need || array_diff($need, $here))) continue;
        $score = 2 * count(array_intersect($need, $here)) + ($same ? 1 : 0) + ($r['listing_id'] !== '' ? 1 : 0);
        if ($score > $most) { $most = $score; $best = (string) $r['answer']; }
    }
    return $best;
}

/** Keeps a question for the owner. No phone, email or link of whoever asked goes with it. */
function amai_listing_ask_owner(array $l, string $question): bool
{
    if (defined('UTHENGA_AI_TRYING') || !uthenga_table_exists('uthenga_listing_answers')) return false; // staff trying it out
    $q = trim(preg_replace(['/\S+@\S+/', '/\+?\d[\d\s().-]{6,}\d/', '~https?://\S+~', '/\s+/'], ['', '', '', ' '], strip_tags($question)));
    $words = amai_listing_words($q, (string) $l['title']); sort($words);
    // Ten ways of asking about parking are one question.
    if (($about = amai_listing_topic(trim(str_ireplace((string) $l['title'], ' ', $q)))) !== '') $words = ['topic', $about];
    if (!$words || mb_strlen($q) < 6) return false;
    if (dbCount('SELECT COUNT(*) FROM uthenga_listing_answers WHERE vendor_id = ? AND answer IS NULL', [$l['vendor_id']]) >= 60) return false;
    dbExecute('INSERT INTO uthenga_listing_answers (vendor_id, listing_id, question, topic) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE times = times + IF(answer IS NULL, 1, 0), asked_at = NOW()', [$l['vendor_id'], $l['id'], mb_substr($q, 0, 240), substr(hash('sha256', implode(' ', $words)), 0, 16)]);
    return true;
}

/** Real prices for real nights, from the same place the booking page asks. @return array{rooms:array,full:bool}|null */
function amai_listing_nights(array $l, array $f, string $in, int $nights): ?array
{
    if ($in < uthenga_malawi('Y-m-d') || !UthengaTieFeatureFlags::enabled('accommodation_v2') || !uthenga_table_exists('tie_accommodation_properties')) return null;
    try {
        global $pdo;
        require_once __DIR__ . '/stay_setup.php';
        uthenga_prepare_stays(['listing_id' => $l['id']]);
        $service = new UthengaAccommodationService($pdo); $out = date('Y-m-d', strtotime($in . " +$nights days")); $rooms = [];
        foreach ($f['prices'] as $r) {
            if ($r['id'] === '') return null;
            try { $quote = $service->quoteListing((string) $l['id'], (int) $r['id'], 1, $in, $out); $rooms[] = [$r['name'], (float) ($quote['total'] ?? $quote['total_amount'] ?? 0), $r['max']]; } catch (UthengaTieException) { /* that room is taken */ }
        }
        return ['rooms' => array_values(array_filter($rooms, static fn(array $r): bool => $r[1] > 0)), 'full' => !$rooms];
    } catch (Throwable $e) { error_log('[Uthenga AI] ' . $e->getMessage()); return null; }
}

/** "A, B and C" */
function amai_and(array $a): string
{
    $a = array_values($a); $last = array_pop($a);
    return $a ? implode(', ', $a) . ' and ' . $last : (string) $last;
}

/**
 * Answers a question about one listing, or null when it is not about one.
 * @param array $want what was understood: people, nights, start, end
 */
function amai_listing_answer(string $message, string $t, array $want, array &$memory): ?array
{
    if (preg_match('/\b(?:refund|money back|cancel\w*|my (?:tickets?|booking|order|account|password)|sell|commission|scan to pay|how (?:do|can) (?:i|we) (?:pay|book|buy))\b/', $t)) return null;
    $hits = amai_listing_named($t); $whole = $t;
    $asks = static function (string $w) use (&$t): bool { return preg_match('/\b(?:' . $w . ')\b/', $t) === 1; };
    // Two of them in one question are set side by side.
    if (count($hits) > 1 && $hits[1]['sure'] && $asks('compare|cheaper|cheapest|better|difference|versus|vs|or|and|between')) {
        $two = array_slice($hits, 0, 3); $cards = $say = [];
        foreach ($two as $l) { $f = amai_listing_facts($l); $cards[] = amai_listing_card($l, $f); $say[] = [uthenga_from_price($l), $f]; }
        $priced = array_values(array_filter($say, static fn(array $s): bool => $s[0] > 0)); usort($priced, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $reply = count($priced) > 1 ? ($priced[0][0] < $priced[1][0] ? $priced[0][1]['title'] . ' is cheaper: from ' . formatMWK($priced[0][0]) . ', against ' . formatMWK($priced[1][0]) . ' at ' . $priced[1][1]['title'] . '.' : 'Both start at ' . formatMWK($priced[0][0]) . '.') : 'Here they are side by side.';
        foreach ($say as [, $f]) if ($f['kind'] === 'accommodation' && $f['list']) $reply .= ' ' . $f['title'] . ' lists ' . mb_strtolower(amai_and(array_slice($f['list'], 0, 5))) . '.';
        if ($asks('better')) $reply .= ' Which is better depends on what you need, so I will not pick for you.';
        $memory['about'] = (string) $two[0]['id'];
        return ['reply' => $reply, 'items' => $cards, 'links' => [], 'ask' => [], 'help' => true];
    }
    $l = $hits[0] ?? null;
    if (!$l) {
        // "Does it have wifi?" is about the one we were just looking at.
        $about = (string) ($memory['about'] ?? '');
        if ($about === '' || $want['place'] !== '' || $want['from'] !== '' || !($l = amai_listing_all()[$about] ?? null)) return null;
        $points = $asks('it|its|they|them|their|there|that (?:place|one|event|show|tour|hotel|lodge)|this (?:place|one)|the (?:rooms?|tickets?|tour|show|event|place|lodge|hotel|price)');
        $topic = false; foreach (AMAI_TOPICS as [$w]) if ($asks($w)) { $topic = true; break; }
        $short = str_word_count($t) <= 7 && ($topic || $asks('how much|price|cost|vip|when|what time|where|included|include|rooms? left|tickets? left|places? left|available|how long|how many|reviews?|cheapest|nights?'));
        $part = false; foreach (amai_listing_facts($l)['prices'] as $p) if ($p['name'] !== 'each person' && str_contains(' ' . uthenga_map_plain($t) . ' ', ' ' . uthenga_map_plain($p['name']) . ' ')) $part = true;
        if (!$points && !$short && !$part || $asks('weekend|hotels|lodges|events|concerts|buses|bus|taxis?|beaches|drinks shop|beer|gin') && !$points) return null;
        $l += ['sure' => false];
    }
    // Words in the name itself are not part of the question: "Lake of Stars" is not asking for a rating.
    if ($hits) { $name = implode('[^a-z0-9]+', array_map(static fn(string $w): string => preg_quote($w, '/'), explode(' ', $l['plain']))); $t = trim(preg_replace(['/\b' . $name . '\b(?: (?:19|20)\d\d)?/', '/\s+/'], [' it ', ' '], $t)); }
    $f = amai_listing_facts($l); $kind = $f['kind']; $name = $f['title'];
    $named = !empty($hits);
    $people = max(1, (int) $want['people']); $bit = null;
    foreach ($f['prices'] as $p) { $n = uthenga_map_plain($p['name']); if ($n !== '' && $n !== 'each person' && (str_contains(' ' . uthenga_map_plain($t) . ' ', ' ' . $n . ' ') || count($f['prices']) > 1 && array_filter(explode(' ', $n), static fn(string $w): bool => strlen($w) > 2 && !in_array($w, ['room', 'ticket', 'bed', 'the', 'entry', 'for', 'and', 'one', 'two', 'three', 'four', 'person', 'people', 'adult', 'night', ...AMAI_LOOSE, ...explode(' ', $l['plain'])], true) && preg_match('/\b' . preg_quote($w, '/') . 's?\b/', $t)))) { $bit = $p; break; } }
    $per = ['accommodation' => ' a night', 'tour' => ' a person', 'event' => ''][$kind];
    $priceList = static fn(array $ps): string => amai_and(array_map(static fn(array $p): string => ($p['price'] > 0 ? formatMWK($p['price']) : 'free') . ($p['name'] === 'each person' ? '' : ' for ' . $p['name']) . ($p['note'] !== '' ? ' (' . $p['note'] . ')' : ($p['left'] < 1 && $kind === 'event' ? ' (sold out)' : '')), array_slice($ps, 0, 6)));
    $place = $f['address'] !== '' && stripos($f['where'], $f['address']) === false ? $f['address'] . ', ' . $f['where'] : $f['where'];
    $when = $kind === 'event' && ($at = strtotime($f['date'] ?? '')) ? date('l j F Y', $at) . (!empty($f['until']) && $f['until'] > $f['date'] ? ' to ' . date('l j F', strtotime($f['until'])) : '') . (isset($f['times']['start']) ? ', at ' . $f['times']['start'] : '') : '';
    $out = []; $links = [];
    $told = $named || str_word_count($t) > 2 ? amai_listing_told($l, $t) : '';
    // Their own answer to this very question beats anything worked out here.
    if ($told !== '') $out[] = ($f['by'] !== '' ? $f['by'] : 'The owner') . ' says: “' . $told . '”';
    $money = $asks('how much|price|prices|cost|costs|fare|fee|fees|pay|charge|charges|cheapest|expensive|total|mtengo') || ($bit && !$asks('when|where|what time|left|available|include|includes|included'));
    if (!$out && $money && !$asks('left|remain\w*') ) {
        $nights = max(1, (int) $want['nights']);
        $stay = $kind === 'accommodation' && $want['start'] !== '' ? amai_listing_nights($l, $f, $want['start'], $nights) : null;
        if (!$f['prices']) $out[] = $name . ' has not put a price up yet, so I cannot give you one.';
        elseif ($stay && $stay['full']) $out[] = $name . ' has no room free on ' . date('l j F', strtotime($want['start'])) . ($nights > 1 ? ' for ' . $nights . ' nights' : '') . '.';
        elseif ($stay && $stay['rooms']) $out[] = 'At ' . $name . ', ' . $nights . ($nights > 1 ? ' nights' : ' night') . ' from ' . date('l j F', strtotime($want['start'])) . ($nights > 1 ? ' cost ' : ' costs ') . amai_and(array_map(static fn(array $r): string => formatMWK($r[1]) . ' in ' . $r[0] . ($r[2] ? ' (sleeps ' . $r[2] . ')' : ''), $stay['rooms'])) . ', for the whole stay.';
        else {
            $show = $bit ? [$bit] : $f['prices'];
            $out[] = ($kind === 'event' ? 'Tickets for ' . $name . ' cost ' : ($kind === 'tour' ? $name . ' costs ' : 'A night at ' . $name . ' costs ')) . $priceList($show) . ($kind === 'tour' ? $per : '') . '.';
            $one = $bit ?? $f['prices'][0];
            if ($kind === 'accommodation' && $nights > 1 && $one['price'] > 0) $out[] = $nights . ' nights in ' . $one['name'] . ' come to ' . formatMWK($nights * $one['price']) . ' for one room, at today\'s price.';
            elseif ($kind !== 'accommodation' && $people > 1 && $one['price'] > 0) $out[] = 'For ' . $people . ' people that is ' . formatMWK($people * $one['price']) . ($one['name'] !== 'each person' && count($show) > 1 ? ' in ' . $one['name'] : '') . '.';
        }
    }
    if (!$out && $asks('left|remain\w*|available|availability|sold out|full|space|spaces|vacanc\w+|free (?:room|rooms|tonight)|any (?:rooms|tickets|seats|places)|how many (?:tickets|rooms|places|seats|people)|capacity|sleeps?|fit')) {
        if ($asks('capacity|how many people|sleeps?|fit|big')) {
            if ($kind === 'accommodation' && ($big = array_filter($f['prices'], static fn(array $p): bool => $p['max'] > 0))) $out[] = 'At ' . $name . ', ' . amai_and(array_map(static fn(array $p): string => $p['name'] . ' sleeps ' . $p['max'], $big)) . '.';
            elseif ($kind === 'event' && $f['capacity'] > 0) $out[] = $name . ' has room for ' . number_format($f['capacity']) . ' people.';
            elseif ($kind === 'tour' && $f['group'] > 0) $out[] = $name . ' takes at most ' . $f['group'] . ' people at a time.';
        }
        if (!$out) {
            if ($kind === 'accommodation' && $want['start'] !== '' && ($stay = amai_listing_nights($l, $f, $want['start'], max(1, (int) $want['nights'])))) $out[] = $stay['full'] ? $name . ' is full on ' . date('l j F', strtotime($want['start'])) . '.' : 'Yes. On ' . date('l j F', strtotime($want['start'])) . ' ' . $name . ' has ' . amai_and(array_column($stay['rooms'], 0)) . ' free.';
            elseif ($kind === 'tour') $out[] = $f['dates'] ? $name . ' has places on ' . amai_and(array_map(static fn(string $d, int $n): string => date('j F', strtotime($d)) . ' (' . $n . ' left)', array_slice(array_keys($f['dates']), 0, 4), array_slice($f['dates'], 0, 4))) . '.' : $name . ' has no open dates just now.';
            elseif ($bit) $out[] = $bit['left'] > 0 ? $bit['name'] . ' at ' . $name . ': ' . number_format($bit['left']) . ' ' . $f['live']['when'] . '.' : $bit['name'] . ' at ' . $name . ' is ' . ($kind === 'event' ? 'sold out.' : 'full tonight.');
            else $out[] = $name . ': ' . mb_strtolower(uthenga_left_words($f['live']['total'], $f['live']['unit'], $f['live']['when'])) . (count($f['prices']) > 1 && $f['live']['total'] > 0 ? '. That is ' . amai_and(array_map(static fn(array $p): string => number_format($p['left']) . ' ' . $p['name'], array_filter($f['prices'], static fn(array $p): bool => $p['left'] > 0))) : '') . '. This is counted from bookings, so it is right as of now.';
        }
    }
    if (!$out && $asks('check.?in|check.?out|arrive|arrival') && $kind === 'accommodation') { if ($f['times']) $out[] = 'At ' . $name . (isset($f['times']['in']) ? ' you can check in from ' . $f['times']['in'] : '') . (isset($f['times']['out']) ? (isset($f['times']['in']) ? ', and' : '') . ' you leave by ' . $f['times']['out'] : '') . '.'; }
    if (!$out && $kind === 'event' && $asks('doors?|gates?|open') && isset($f['times']['doors'])) $out[] = 'The gates for ' . $name . ' open at ' . $f['times']['doors'] . (isset($f['times']['start']) ? ', and it starts at ' . $f['times']['start'] : '') . '.';
    if (!$out && $asks('end|ends|finish|finishes|over|close|closes') && $kind === 'event' && $asks('what time|when|time')) { if (isset($f['times']['end'])) $out[] = $name . ' ends at ' . $f['times']['end'] . '.'; }
    elseif (!$out && $asks('when|what (?:time|day|date)|which (?:day|date|days|dates)|dates?|start|starts|time') && !$asks('doors?|gates?|check.?in|check.?out')) {
        if ($kind === 'event' && $when !== '') $out[] = $name . ' is on ' . $when . '.' . (isset($f['times']['doors']) ? ' The gates open at ' . $f['times']['doors'] . '.' : '') . (isset($f['times']['start']) ? '' : ' They have not given a starting time.');
        elseif ($kind === 'tour') $out[] = ($f['dates'] ? 'The next dates for ' . $name . ' are ' . amai_and(array_map(static fn(string $d): string => date('l j F', strtotime($d)), array_slice(array_keys($f['dates']), 0, 4))) . '.' : $name . ' has no open dates just now.') . ($f['meet'] !== '' ? ' You meet at: ' . $f['meet'] . '.' : '');
        elseif ($kind === 'accommodation') $out[] = $name . ' takes guests every night it has a room free. Pick your days on its page to see the price.';
    }
    if (!$out && $asks('how long|duration|how many days|last') && $kind === 'tour') $out[] = $name . ' takes ' . strtolower(uthenga_tour_length($f['tour'])) . '.';
    if (!$out && $kind === 'tour' && $asks('includ\w*|what do (?:i|we|you) get|cover\w*|part of')) $out[] = $f['includes'] !== '' ? $name . ' includes: ' . $f['includes'] . '. Anything not on that list, ask before you book.' : '';
    if (!$out && !empty($f['programme']) && $asks('programme|program|itinerary|schedule|line.?up|what happens|what will|plan|who is (?:performing|playing|singing)|perform\w*|artists?|acts')) $out[] = 'This is the plan for ' . $name . ': ' . implode('; ', array_map(static fn(array $d): string => trim((isset($d['day']) && count($f['programme']) > 1 ? 'day ' . $d['day'] . ', ' : (isset($d['time']) ? $d['time'] . ', ' : '')) . ($d['title'] ?? $d['name'] ?? '')), $f['programme'])) . '.';
    if (!$out && $asks('where|location|located|address|venue|meeting point|meet')) { $out[] = $kind === 'tour' && $f['meet'] !== '' ? $name . ' is at ' . $place . '. You meet at: ' . $f['meet'] . '.' : $name . ' is at ' . $place . '.'; $links[] = ['Open in Google Maps', uthenga_google_place((isset($l['gps_lat']) && $l['gps_lat'] !== null ? $l['gps_lat'] . ',' . $l['gps_lng'] : $name . ', ' . $f['where'] . ', Malawi'))]; }
    if (!$out && $asks('reviews?|rating|rated|stars|any good|is (?:it|this) good|recommend|worth')) {
        $r = uthenga_table_exists('customer_reviews') ? dbQueryOne("SELECT COUNT(*) AS n, AVG(rating) AS s FROM customer_reviews WHERE reference_id = ? AND status = 'published'", [$l['id']]) : dbQueryOne('SELECT COUNT(*) AS n, AVG(rating) AS s FROM reviews WHERE listing_id = ?', [$l['id']]);
        $out[] = (int) ($r['n'] ?? 0) > 0 ? $name . ' has ' . number_format((float) $r['s'], 1) . ' out of 5 from ' . $r['n'] . ((int) $r['n'] === 1 ? ' review' : ' reviews') . ' by people who booked.' : 'Nobody has reviewed ' . $name . ' yet, so I cannot tell you how good it is.';
    }
    if (!$out && $asks('who (?:runs|owns|organi[sz]es|is (?:behind|organi[sz]ing|running))|organi[sz]er|owner|company')) $out[] = $f['by'] !== '' ? $name . ' is by ' . $f['by'] . '. Uthenga checks every business before it can sell.' : '';
    // Things a place has or allows.
    $missing = '';
    if (!array_filter($out)) {
        $out = [];
        foreach (AMAI_TOPICS as [$w, $theirs, $label]) {
            if (!$asks($w)) continue;
            $seek = $theirs !== '' ? $theirs : '\b(?:' . $w . ')\b';
            $hit = array_values(array_filter($f['list'], static fn(string $a): bool => preg_match('/' . $seek . '/iu', $a) === 1));
            $said = amai_listing_sentence($f['said'], $seek);
            if ($hit) $out[] = 'Yes, ' . $name . ' lists ' . mb_strtolower(amai_and(array_slice($hit, 0, 3))) . '.';
            elseif ($said !== '') $out[] = 'This is what ' . $name . ' says: “' . $said . '”';
            else $missing = $label;
            break;
        }
        if (!$out && $missing === '' && $asks('amenities|facilities|what does (?:it|this) have|offer') && $f['list']) $out[] = $name . ' lists ' . mb_strtolower(amai_and(array_slice($f['list'], 0, 10))) . '.';
    }
    $out = array_values(array_filter($out));
    $overview = false;
    if (!$out && $missing === '') {
        // A question with words of its own is looked for in what they wrote.
        $words = array_diff(amai_words($t), array_map(static fn(string $w): string => preg_replace('/(?:ies|es|s|e)$/', '', $w), explode(' ', $l['plain'])), explode(' ', $l['plain']), ['hotel', 'lodge', 'event', 'show', 'tour', 'place', 'info', 'inform', 'detail', 'more', 'see', 'book', 'ticket', 'room', 'going', 'let', 'also', 'thing', 'it', 'open', 'new', 'just']);
        $asking = preg_match('/^(?:do|does|did|is|are|can|could|will|would|may|what|which|who|how|why|any)\b/', $t) === 1 || str_contains($message, '?');
        $words = array_diff($words, ['it']);
        if ($words && $asking && count($words) <= 8) {
            foreach ($f['said'] as $text) foreach (preg_split('/(?<=[.!?])\s+|\R+/u', $text) as $s) { $in = mb_strtolower($s); $n = count(array_filter($words, static fn(string $w): bool => str_contains($in, $w))); if ($n >= max(1, (int) ceil(count($words) * .6))) { $out[] = 'This is what ' . $name . ' says: “' . mb_substr(trim($s), 0, 260) . '”'; break 2; } }
            if (!$out) $missing = 'that';
        } elseif (!$named) return null;
        else $overview = true;
    }
    if (!$out && $missing !== '') {
        if (!$named && $missing === 'that') return null;
        $sent = amai_listing_ask_owner($l, $message);
        $out[] = $name . ($missing === 'that' ? ' has not written anything about that' : ' has not said anything about ' . $missing) . ', and I will not guess.' . ($sent ? ' I have passed your question to them, without your name.' : ' Ask before you book.');
    }
    if ($overview) {
        $first = trim((string) preg_replace('/^(Sample listing for trying out Uthenga\.\s*(?:It is not a real offer\.)?)\s*/', '', (string) $l['description']));
        $first = preg_match('/^.{20,}?[.!?](?=\s|$)/us', $first, $x) ? $x[0] : mb_strimwidth($first, 0, 220, '…');
        $out[] = match ($kind) { 'event' => $name . ' is on ' . ($when !== '' ? $when : 'a day they have not given') . ', at ' . $place . '.', 'tour' => $name . ' is ' . ($f['days'] === 1 ? 'a one-day tour' : 'a tour of ' . $f['days'] . ' days') . ' at ' . $place . '.' . ($f['dates'] ? ' Next: ' . date('l j F', strtotime((string) array_key_first($f['dates']))) . '.' : ''), default => $name . ' is a place to stay in ' . $place . '.' };
        if ($first !== '') $out[] = $first;
        if ($f['prices']) $out[] = ($kind === 'event' ? 'Tickets: ' : ($kind === 'tour' ? 'It costs ' : 'Rooms: ')) . $priceList($f['prices']) . $per . '.';
        if ($kind === 'accommodation' && $f['list']) $out[] = 'It lists ' . mb_strtolower(amai_and(array_slice($f['list'], 0, 6))) . '.';
    }
    if ($f['sample'] && $named) $out[] = 'This one is a sample, made to show how Uthenga works.';
    $memory['about'] = (string) $l['id']; $memory['last'] = $named ? $whole : ($memory['last'] ?? '');
    $next = ['event' => ['How far is it from Lilongwe?', 'How many tickets are left?', 'What time does it start?'], 'accommodation' => ['Does it have parking?', 'How far is it from Lilongwe?', 'Any rooms free tomorrow?'], 'tour' => ['What is included?', 'Which dates are open?', 'How far is it from Lilongwe?']][$kind];
    return ['reply' => implode(' ', $out), 'items' => [amai_listing_card($l, $f)], 'links' => $links, 'ask' => array_values(array_filter($next, static fn(string $q): bool => mb_strtolower($q) !== mb_strtolower(trim($message)))), 'help' => true, 'about' => true];
}

/** Everything one business has, when it is asked for by its name. */
function amai_listing_business(string $t): ?array
{
    $said = ' ' . uthenga_map_plain($t) . ' '; $all = [];
    foreach (amai_listing_all() as $l) { $n = trim(preg_replace('/ (?:sample|ltd|limited|company)$/', '', uthenga_map_plain((string) $l['vendor_name']))); if (strlen($n) > 5 && str_contains($n, ' ') && str_contains($said, " $n ")) $all[$l['vendor_name']][] = $l; }
    if (!$all) return null;
    $name = trim(preg_replace('/\s*\(sample\)$/i', '', (string) array_key_first($all))); $rows = reset($all);
    return ['reply' => $name . ' has ' . count($rows) . (count($rows) === 1 ? ' listing' : ' listings') . ' on Uthenga just now.', 'items' => array_map(static fn(array $l): array => amai_listing_card($l, amai_listing_facts($l)), array_slice($rows, 0, 8)), 'links' => [], 'ask' => ['What is on this weekend?'], 'help' => true];
}
