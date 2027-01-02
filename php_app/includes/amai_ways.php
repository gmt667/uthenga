<?php
/**
 * Uthenga AI on getting about: how far, how long, which road, short or long, where a place is and what is near it.
 * Everything is measured on our own map (includes/amai_map.php). A place it cannot find is said out loud.
 */
require_once __DIR__ . '/amai_map.php';
require_once __DIR__ . '/amai_listing.php';

/** What people look for near them: how they say it, what the map calls it, and the word for several. */
const AMAI_NEAR = [
    'hospital' => ['hospitals?', ['hospital'], 'hospitals'], 'clinic' => ['clinics?|doctors?|health cent(?:re|er)s?', ['clinic', 'hospital'], 'clinics'], 'pharmacy' => ['pharmac(?:y|ies)|chemists?|drug ?stores?', ['pharmacy'], 'pharmacies'], 'bank' => ['banks?', ['bank'], 'banks'], 'atm' => ['atms?|cash machines?', ['atm', 'bank'], 'cash machines and banks'], 'fuel' => ['(?:petrol|filling|fuel|gas) stations?|(?:petrol|fuel|diesel)', ['fuel'], 'filling stations'], 'police' => ['police(?: stations?)?', ['police'], 'police stations'],
    'food' => ['restaurants?|(?:places?|where) (?:can i |can we |should i |do i |to )?eat|eat(?:ing)? out|fast ?food|takeaways?', ['restaurant', 'cafe'], 'places to eat'], 'cafe' => ['cafes?|coffee shops?', ['cafe'], 'cafes'], 'bar' => ['bars?|pubs?', ['bar', 'nightclub'], 'bars'], 'club' => ['night ?clubs?|clubs?', ['nightclub', 'bar'], 'night clubs'], 'market' => ['markets?', ['market'], 'markets'], 'shop' => ['supermarkets?|shops?|shopping|malls?|grocer(?:y|ies)', ['supermarket', 'mall'], 'supermarkets and malls'],
    'church' => ['church(?:es)?', ['church'], 'churches'], 'mosque' => ['mosques?', ['mosque'], 'mosques'], 'school' => ['schools?', ['school'], 'schools'], 'university' => ['universit(?:y|ies)|colleges?', ['university'], 'universities and colleges'], 'airport' => ['airports?|airstrips?', ['airport'], 'airports'], 'depot' => ['bus (?:stations?|depots?|stages?|stops?)', ['bus_station'], 'bus stations'], 'stadium' => ['stadiums?|sports? grounds?', ['stadium'], 'stadiums'], 'embassy' => ['embass(?:y|ies)|high commissions?', ['embassy'], 'embassies'], 'post' => ['post offices?', ['post_office'], 'post offices'],
    'sight' => ['museums?|sights?|attractions?|things to see|waterfalls?|view ?points?', ['attraction', 'museum', 'waterfall', 'beach', 'park'], 'things to see'], 'stay' => ['hotels?|lodges?|guest ?houses?|places? to (?:stay|sleep)|accommodation|hostels?', ['hotel'], 'places to stay'],
];
const AMAI_KIND_WORDS = ['city' => 'a city', 'town' => 'a town', 'suburb' => 'an area', 'village' => 'a village', 'hamlet' => 'a small place', 'island' => 'an island', 'airport' => 'an airport', 'hospital' => 'a hospital', 'clinic' => 'a clinic', 'pharmacy' => 'a pharmacy', 'bank' => 'a bank', 'atm' => 'a cash machine', 'fuel' => 'a filling station', 'police' => 'a police station', 'university' => 'a place of study', 'school' => 'a school', 'market' => 'a market', 'supermarket' => 'a supermarket', 'mall' => 'a shopping centre', 'restaurant' => 'a place to eat', 'cafe' => 'a cafe', 'bar' => 'a bar', 'nightclub' => 'a night club', 'hotel' => 'a place to stay', 'bus_station' => 'a bus station', 'stadium' => 'a sports ground', 'museum' => 'a museum', 'attraction' => 'a sight', 'park' => 'a park or reserve', 'church' => 'a church', 'mosque' => 'a mosque', 'peak' => 'a mountain or hill', 'beach' => 'a beach', 'waterfall' => 'a waterfall', 'venue' => 'a venue', 'embassy' => 'an embassy', 'office' => 'an office'];

/** Where a visitor told us they are, for this visit only. */
function amai_here(array $memory): ?array
{
    $at = $memory['at'] ?? null;
    return is_array($at) && isset($at[0], $at[1]) ? ['name' => 'where you are', 'kind' => 'here', 'lat' => (float) $at[0], 'lng' => (float) $at[1], 'town' => '', 'others' => [], 'exact' => true, 'here' => true] : null;
}

/** What a phrase in a question stands for: here, a listing, or a place on the map. 'ask' means we need to know where they are. */
function amai_spot(string $said, array $memory, ?array $by = null): array|string|null
{
    $said = trim(preg_replace(['/\b(?:by (?:road|car|bus|taxi|foot|minibus)|please|driving|walking|on foot|in (?:km|kms|kilomet\w+|miles|hours|minutes)|short or long|long or short|exactly|roughly|right now|now|today|tomorrow|a (?:short|long) (?:way|distance|drive|trip|journey))\b/i', '/[?!,.;: ]+$/', '/^(?:the |a |an |my )?(?:distance|way|road|route|directions?|drive|journey|trip) (?:to|from) /i', '/\s+/'], ['', '', '', ' '], ' ' . $said . ' '));
    $said = trim($said, " ?!,.;:");
    if ($said === '') return null;
    if (preg_match('/^(?:me|here|where i am|my (?:place|location|home|house|area)|my current location|us|i am)$/i', $said)) return amai_here($memory) ?? 'ask';
    if (preg_match('/^(?:it|there|that place|that one|this place|the (?:place|venue|lodge|hotel|event|show))$/i', $said)) {
        if (!empty($memory['about']) && isset(amai_listing_all()[$memory['about']])) return amai_listing_spot(amai_listing_all()[$memory['about']]);
        $said = (string) ($memory['town'] ?? '');
        if ($said === '') return null;
    }
    $map = uthenga_map_find($said, $by);
    if ($map && in_array($map['kind'], ['city', 'town'], true) && $map['exact']) return $map;
    foreach (amai_listing_named($said) as $l) if ($l['sure'] || !$map || !$map['exact']) return amai_listing_spot($l) ?? $map;
    // The guide knows some places by a better name than the map: "Likoma", not "Likoma Aerodrome".
    if ($map && !$map['exact'] && ($g = uthenga_guide_place($said)) && uthenga_map_plain($g['name']) !== '' && str_word_count($said) <= 3 && in_array(uthenga_map_plain($said), array_map('uthenga_map_plain', [$g['name'], ...UTHENGA_GUIDE[$g['name']][3]]), true)) $map = ['name' => $g['name'], 'exact' => true] + $map;
    if ($map) return $map;
    // A place in our guide that the map does not name: its district town, and the answer says so.
    $g = uthenga_guide_place($said);
    $town = $g && $g['district'] !== '' && str_word_count($said) <= 4 ? uthenga_map_find($g['district']) : null;
    // Its own spot, when the places list has one, beats the middle of the district.
    $page = $g && $town ? uthenga_place_named($g['name']) : null;
    if ($page && UTHENGA_PLACES[$page]['n'] === $g['name'] && empty(UTHENGA_PLACES[$page]['rough']) && empty(UTHENGA_PLACES[$page]['boat'])) return ['name' => $g['name'], 'lat' => UTHENGA_PLACES[$page]['at'][0], 'lng' => UTHENGA_PLACES[$page]['at'][1], 'exact_spot' => true, 'others' => []] + $town;
    return $town ? ['name' => $g['name'], 'rough' => $town['name'], 'exact_spot' => false, 'others' => []] + $town : null;
}

/** A listing on the map: the spot its owner set, or else the town in its address, and which of the two it is. */
function amai_listing_spot(array $l): ?array
{
    $say = ['name' => (string) $l['title'], 'listing' => (string) $l['id'], 'others' => [], 'exact' => true, 'phone' => '', 'here' => false];
    if ($l['gps_lat'] !== null && $l['gps_lng'] !== null && abs((float) $l['gps_lat']) > 1) return $say + ['kind' => 'spot', 'lat' => (float) $l['gps_lat'], 'lng' => (float) $l['gps_lng'], 'town' => uthenga_map_near(['city', 'town'], (float) $l['gps_lat'], (float) $l['gps_lng'], 1, 80000)[0]['name'] ?? ''];
    $parts = array_values(array_filter(array_map('trim', preg_split('/[,;(]/', trim((string) ($l['venue_address'] ?? '') . ', ' . $l['location'], ', ')))));
    $town = null;
    foreach (array_reverse($parts) as $p) if (($m = uthenga_map_find($p)) && in_array($m['kind'], ['city', 'town'], true)) { $town = $m; break; }
    foreach ($parts as $p) {
        $m = uthenga_map_find($p, $town);
        // A venue is only believed when it is in the town the owner named.
        if (!$m || !$m['exact'] || $town && uthenga_map_metres($town['lat'], $town['lng'], $m['lat'], $m['lng']) > 45000) continue;
        return ['rough' => in_array($m['kind'], ['city', 'town', 'village', 'suburb', 'hamlet', 'island', 'park'], true) ? $m['name'] : ''] + $say + $m;
    }
    return $town ? ['rough' => $town['name']] + $say + $town : null;
}

function amai_ask_where(string $why): array
{
    return ['reply' => $why, 'items' => [], 'links' => [], 'ask' => [], 'help' => true, 'where' => true];
}

/** North, south-east and so on. */
function amai_compass(array $from, array $to): string
{
    $d = rad2deg(atan2(deg2rad($to['lng'] - $from['lng']) * cos(deg2rad($from['lat'])), deg2rad($to['lat'] - $from['lat'])));
    return ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west'][((int) round($d / 45) + 8) % 8];
}

/** How far, how long, which way. */
function amai_way_answer(string $message, string $t, array &$memory): ?array
{
    if (!uthenga_map_ready()) return null;
    $raw = trim(preg_replace('/\s+/', ' ', $message));
    if (!preg_match('/\b(?:how far|far (?:from|is|away)|is it far|distance|how many (?:km|kms|kilomet\w+|miles)|how long (?:is|does|will|would|to)[a-z ]*(?:drive|journey|trip|take|get|reach|travel|walk)?|directions?|how (?:do|can|to) (?:i |we )?(?:get|go|reach|drive|travel)|which (?:road|way|route)|(?:way|road|route|drive|driving|walk) (?:to|from|between)|driving time|near or far|short or long|long or short|(?:a )?(?:short|long) (?:distance|way|trip|drive|journey)|short distance|long distance|close to each other)\b/i', $t)) return null;
    // "How long does the tour take" and "how can I get a ticket" are about something else.
    if (preg_match('/\b(?:refund|tickets?|code|otp|approved|password|account|festival last|tour take|how long is the (?:tour|show|event|festival|concert))\b/', $t) && !preg_match('/\b(?:from|far)\b/', $t)) return null;
    $a = $b = null; $said = ['', ''];
    foreach (array_unique([$raw, $t]) as $q) {
        $q = trim(preg_replace(['/[?!]+/', '/\b(?:and )?(?:is it|is that|whether it is) (?:a )?(?:short|long|near|far)(?: (?:or|and) (?:a )?(?:short|long|near|far))?(?: (?:distance|trip|way|drive))?\b/i', '/\bnear or far\b/i'], ' ', $q));
        $q = trim(preg_replace(['/\bto (?:drive|get|go|travel|reach|walk|come)\b(?: to)?/i', '/\s+/'], ['to', ' '], $q));
        if (preg_match('/\bfrom (.+?) (?:up )?to (.+)$/i', $q, $m)) $said = [$m[1], $m[2]];
        elseif (preg_match('/\b(?:get|go|travel|drive|walk|far) (there|here|it) from (.+)$/i', $q, $m)) $said = [$m[2], $m[1]];
        elseif (preg_match('/\bbetween (.+?) and (.+)$/i', $q, $m)) $said = [$m[1], $m[2]];
        elseif (preg_match('/\b(?:to|reach|for) (.+?) from (.+)$/i', $q, $m)) $said = [$m[2], $m[1]];
        elseif (preg_match('/\b(?:how far(?: away)? (?:is|are)|is|distance of|far is) (.+?) (?:far |away )?from (.+)$/i', $q, $m)) $said = [$m[2], $m[1]];
        elseif (preg_match('/^(.+?) (?:is )?(?:how far|far|distance|directions?) from (.+)$/i', $q, $m)) $said = [$m[2], $m[1]];
        elseif (preg_match('/\bhow far(?: away)?(?: is| are)? (.+?) (?:to|and) (.+)$/i', $q, $m) && !preg_match('/^(?:it|is)$/i', $m[1])) $said = [$m[1], $m[2]];
        elseif (preg_match('/\b(?:directions?|route|way|road|get|go|drive|travel|walk|distance|far|reach|journey|trip)(?: is it| it is| does it take| will it take)?(?: to (?:get|go|drive|travel|reach))?(?: (?:to|for))? (.+?) to (.+)$/i', $q, $m) && !preg_match('/^(?:is|does|to)\b/i', $m[1])) $said = [$m[1], $m[2]];
        elseif (preg_match('/\b(?:how far is|how far|far is|directions? to|way to|get to|go to|reach|drive to|travel to|road to|route to|distance to|walk to|take to|journey to|trip to|directions? for) (?:it to |is it to |to |it from )?(.+)$/i', $q, $m)) $said = ['', $m[1]];
        elseif (preg_match('/^(.+?) to (.+?)(?: (?:distance|directions?|how far.*|how long.*|short.*|long.*|route|by road))$/i', $q, $m) || preg_match('/^(.+?) to ([^,]+)[ ,]*$/i', $q, $m) && str_word_count($m[1]) < 6) $said = [$m[1], $m[2]];
        elseif (preg_match('/^(?:to|from) (.+)$/i', $q, $m)) $said = ['', $m[1]];
        else continue;
        $b = amai_spot($said[1], $memory); $a = $said[0] === '' ? null : amai_spot($said[0], $memory, is_array($b) ? $b : null);
        // The first of the two is found again beside the second, so that "Chilinde to Area 25" stays in one town.
        if (is_array($a) && is_array($b) && empty($b['listing']) && ($b['others'] ?? [])) $b = amai_spot($said[1], $memory, $a) ?? $b;
        if ($b && ($a || $said[0] === '')) break;
    }
    if ($said[1] === '') return null;
    if ($a === 'ask' || $b === 'ask') return amai_ask_where('I can measure it from where you are. Share your location once, or type the nearest town. I keep it only for this visit.');
    $clean = static fn(string $s): string => mb_strimwidth(trim(preg_replace('/^(?:the|a) /i', '', trim($s, ' ?!.,'))), 0, 60, '…');
    if (!$b || $said[0] !== '' && !$a) {
        $lost = !$b ? $clean($said[1]) : $clean($said[0]);
        if (str_word_count($lost) > 6) return null;
        return ['missed' => true, 'reply' => 'I cannot find ' . $lost . ' on my map of Malawi, and I will not guess a distance. Try the nearest town or trading centre, or look on Google Maps.', 'items' => [], 'links' => [['Look on Google Maps', $said[0] !== '' ? 'https://www.google.com/maps/dir/?' . http_build_query(['api' => 1, 'origin' => $clean($said[0]), 'destination' => $clean($said[1])]) : uthenga_google_place($lost . ', Malawi')]], 'ask' => ['How far is Mzuzu from Lilongwe?'], 'help' => true];
    }
    if (!$a) {
        $a = amai_here($memory) ?? uthenga_map_find($b['name'] === 'Lilongwe' ? 'Blantyre' : 'Lilongwe');
        $assumed = true;
        if (!$a) return null;
    }
    $crow = uthenga_map_metres($a['lat'], $a['lng'], $b['lat'], $b['lng']);
    $A = empty($a['here']) ? $a['name'] : 'From where you are'; $B = $b['name']; $BB = empty($b['here']) ? $B : 'where you are';
    $memory['about'] = $b['listing'] ?? ($a['listing'] ?? ''); $memory['town'] = in_array($b['kind'] ?? '', ['city', 'town'], true) ? $B : ($b['town'] ?? $B);
    $links = [['Directions in Google Maps', uthenga_google_way($a, $b)]];
    if ($a['name'] === $b['name'] && $crow < 300) return ['reply' => 'That is the same place.', 'items' => [], 'links' => [], 'ask' => [], 'help' => true];
    $way = uthenga_map_way($a, $b, empty($a['here']) && empty($b['here']));
    $notes = [];
    foreach ([$a, $b] as $p) {
        if (!empty($p['rough']) && empty($p['listing'])) $notes[] = $p['name'] . ' is not on my map by name, so I measured to ' . $p['rough'] . ', the main town of its district. Allow for the rest.';
        elseif (!empty($p['rough'])) $notes[] = $p['name'] . ' has not set its exact spot, so I measured to ' . $p['rough'] . '.';
        elseif (!empty($p['others'])) $notes[] = 'I took the ' . $p['name'] . ' near ' . $p['town'] . '. There is another near ' . amai_and(array_slice($p['others'], 0, 2)) . '.';
        elseif (empty($p['exact'])) $notes[] = 'The closest name I have is ' . $p['name'] . ($p['town'] !== '' && $p['town'] !== $p['name'] ? ', near ' . $p['town'] : '') . '.';
    }
    if (!$way) {
        $boat = ($a['kind'] ?? '') === 'island' || ($b['kind'] ?? '') === 'island' || preg_match('/likoma|chizumulu/i', $A . ' ' . $B . ' ' . ($a['town'] ?? '') . ' ' . ($b['town'] ?? ''));
        return ['reply' => ($boat ? 'There is no road there: you cross the lake by boat, or fly. ' : 'My map has no road joining those two. ') . 'In a straight line, ' . (empty($a['here']) ? $A : 'from where you are') . ' to ' . $BB . ' is ' . uthenga_map_km($crow / 1000) . '.' . ($boat ? ' Boat days change, so ask at the port before you set off.' : '') . ($notes ? ' ' . implode(' ', $notes) : ''), 'items' => [], 'links' => $links, 'ask' => [], 'help' => true];
    }
    $km = $way['km']; $min = $way['minutes'];
    $size = $km <= 2 ? 'That is close enough to walk.' : ($km <= 15 ? 'That is a short distance.' : ($km <= 60 ? 'That is a short trip.' : ($km <= 160 ? 'That is a medium trip, and you can go and come back in a day.' : ($km <= 450 ? 'That is a long trip, so leave early.' : 'That is a very long trip. Start at dawn, or sleep on the way.'))));
    $walk = $km <= 3 ? ' On foot it takes about ' . uthenga_map_time((int) round($km * 13)) . '.' : '';
    $reply = $A . ' to ' . $BB . ' is about ' . uthenga_map_km($km) . ' by road' . ($km > 2 ? ', roughly ' . uthenga_map_time($min) . ' of driving without stops' : '') . '. ' . $size . $walk;
    if ($way['roads'] && $km > 15) $reply .= ' Take the ' . (count($way['roads']) === 1 ? $way['roads'][0] : implode(', then the ', $way['roads'])) . ($way['past'] ? ', by way of ' . amai_and(count($way['past']) > 5 ? array_map(static fn(int $i): string => $way['past'][(int) round($i * (count($way['past']) - 1) / 4)], range(0, 4)) : $way['past']) : '') . '.';
    if ($way['earth'] > 5 && $way['earth'] > $km * .1) $reply .= ' About ' . $way['earth'] . ' km of it is earth road, slow in the rains.';
    if (($way['off'] ?? 0) > 1.5) $reply .= ' About ' . uthenga_map_km($way['off']) . ' at the end is off the main roads on my map, so that part is a rough figure.';
    if (!empty($assumed) && empty($a['here'])) { $reply .= ' I measured from ' . $A . '. Tell me where you start, or share your location, and I measure it from there.'; }
    if ($notes) $reply .= ' ' . implode(' ', $notes);
    // Seats on that very road, when the two are far enough apart to need a bus.
    $items = [];
    $townOf = static fn(array $p): string => in_array($p['kind'] ?? '', ['city', 'town'], true) ? $p['name'] : (string) ($p['town'] ?? '');
    if ($km > 30 && ($from = $townOf($a)) !== '' && ($to = $townOf($b)) !== '' && $from !== $to) { $items = array_slice(UthengaAmai::rides(['from' => $from, 'place' => $to, 'start' => '', 'end' => '', 'order' => 'cheapest', 'text' => ''], 1), 0, 2); if ($items) $reply .= ' These are the cheapest seats I can see that way.'; $links[] = ['All buses', 'bus-tickets.php?' . http_build_query(['from' => $from, 'to' => $to])]; }
    return ['reply' => $reply, 'items' => $items, 'links' => $links, 'ask' => array_values(array_filter([$townOf($b) !== '' && empty($b['here']) ? 'Where can I stay in ' . $townOf($b) . '?' : '', $townOf($b) !== '' && empty($b['here']) ? 'What is on in ' . $townOf($b) . '?' : ''])), 'help' => true, 'map' => true, 'where' => !empty($assumed) && empty($a['here'])];
}

/** "Hospitals near Area 25", "where can I eat in Zomba", "lodges near Bingu stadium", "what is near me". */
function amai_near_answer(string $message, string $t, array &$memory): ?array
{
    if (!uthenga_map_ready() || preg_match('/\b(?:price|prices|cost|costs|how much|rate|shortage|queue|jobs?|vacanc\w+|fees|password|how far|distance|directions?|lost)\b/', $t)) return null;
    $kind = '';
    // In "hotels near the stadium" they want hotels: what comes before "near" is what is wanted.
    $head = (string) preg_split('/\b(?:near|nearby|close to|closest to|around|next to|walking distance|in|at)\b/', $t)[0];
    foreach ([$head, $t] as $part) foreach (AMAI_NEAR as $k => [$w]) if ($kind === '' && preg_match('/\b(?:' . $w . ')\b/', $part, $m)) { $kind = $k; $word = $m[0]; }
    $around = preg_match('/\b(?:near(?:est|by)?|close(?:st)? to|closest|around|next to|walking distance)\b/', $t) === 1;
    if ($kind === '' && !preg_match('/\bwhat(?:.?s| is| can i (?:see|do))? (?:near|around|close to)\b/', $t)) return null;
    // "Hotels in Zomba" and "football stadiums" have better answers elsewhere, and so has our own drinks shop.
    if (in_array($kind, ['stay', 'sight', 'shop', 'bar', 'stadium', 'market', 'airport'], true) && !$around && !preg_match('/\b(?:stadiums?|supermarkets?|malls?|markets?|shopping|bars?|pubs?|airports?|airstrips?|museums?)\b[a-z ]*\b(?:in|at)\b/', $t)) return null;
    if (preg_match('/\bairports?\b/', $t) && preg_match('/\b(?:driver|taxi|transfer|pick|drop|hire)\b/', $t)) return null;
    $by = null; $said = '';
    foreach ([trim(preg_replace('/\s+/', ' ', $message)), $t] as $q) {
        $q = trim(preg_replace('/[?!.]+/', ' ', $q));
        if (preg_match('/\b(?:near(?:est|by)? to|nearest(?= me)|near(?:by)?|closest to|close to|around|next to|walking distance (?:of|from|to)|in|at|to)\s+((?!eat\b|stay\b|sleep\b|see\b|do\b).+)$/i', $q, $m)) $said = trim(preg_replace('/^(?:to|in|the) /i', '', $m[1]));
        elseif (preg_match('/\bnear(?:est|by)\b|\bclosest\b|\bnear$/i', $q)) $said = 'me';
        if ($said !== '' && ($by = amai_spot($said, $memory))) break;
    }
    if ($said === '') { if ($around) $by = 'ask'; elseif (!empty($memory['town']) && ($by = uthenga_map_find((string) $memory['town']))) { /* the town we were talking about */ } else return null; }
    if ($by === 'ask') return amai_ask_where('Tell me where you are: share your location once, or type a town or an area. I keep it only for this visit.');
    if (!$by) return $around ? ['missed' => true, 'reply' => 'I cannot find ' . mb_strimwidth($said, 0, 60, '…') . ' on my map of Malawi. Try the nearest town or area.', 'items' => [], 'links' => [['Look on Google Maps', uthenga_google_place(($word ?? '') . ' near ' . $said . ', Malawi')]], 'ask' => [], 'help' => true] : null;
    [, $kinds, $many] = AMAI_NEAR[$kind ?: 'sight'];
    $where = !empty($by['here']) ? 'you' : $by['name'];
    $wide = in_array($kind, ['airport', 'sight', 'stadium', 'embassy', 'university', ''], true) ? 80000 : (in_array($by['kind'], ['city', 'town', 'spot'], true) || !empty($by['here']) ? 15000 : 30000);
    $items = [];
    // Rooms on Uthenga come first, with how far each one is.
    if ($kind === 'stay') {
        foreach (amai_listing_all() as $l) if ($l['listing_type'] === 'accommodation' && ($s = amai_listing_spot($l)) && ($m = uthenga_map_metres($by['lat'], $by['lng'], $s['lat'], $s['lng'])) < 60000) { $card = amai_listing_card($l, amai_listing_facts($l)); $card['about'] .= !empty($s['rough']) ? '. About ' . uthenga_map_km($m / 1000) . ' to ' . $s['rough'] : ', ' . uthenga_map_km($m / 1000) . ' away'; $items[] = [$m, $card]; }
        usort($items, static fn(array $x, array $y): int => $x[0] <=> $y[0]); $items = array_slice(array_column($items, 1), 0, 4);
    }
    $ours = count($items);
    foreach (uthenga_map_near($kinds, $by['lat'], $by['lng'], 6 - $ours, $wide) as $r) {
        if (!empty($by['name']) && $r['name'] === $by['name'] && $r['metres'] < 50) continue;
        $items[] = ['title' => (string) $r['name'], 'about' => ucfirst(preg_replace('/^an? /', '', AMAI_KIND_WORDS[$r['kind']] ?? 'a place')) . ', ' . uthenga_map_km($r['metres'] / 1000) . ' ' . (in_array($by['kind'], ['city', 'town'], true) ? 'from the centre' : 'away') . ($r['phone'] !== '' ? '. ' . $r['phone'] : ''), 'left' => $kind === 'stay' ? 'not on Uthenga' : '', 'price' => '', 'image' => '', 'url' => uthenga_google_place($r['name'] . ', ' . ($r['town'] ?: 'Malawi') . ', Malawi')];
    }
    if (in_array($by['kind'], ['city', 'town'], true)) $memory['town'] = $by['name'];
    $help = in_array($kind, ['hospital', 'clinic', 'police'], true) ? ' In an emergency ring 998 for an ambulance or 997 for the police.' : '';
    $more = ['Search on Google Maps', uthenga_google_place(($word ?? 'things to see') . ' near ' . (!empty($by['here']) ? sprintf('%.5f,%.5f', $by['lat'], $by['lng']) : $by['name'] . ', Malawi'))];
    if (!$items) return ['reply' => 'My map shows no ' . $many . ' within ' . round($wide / 1000) . ' km of ' . $where . '. It does not have everything, so look on Google Maps too.' . $help, 'items' => [], 'links' => [$more], 'ask' => [], 'help' => true, 'map' => true];
    $reply = ($kind === '' || $kind === 'sight' ? 'These are close to ' . $where : ucfirst($many) . ' closest to ' . (in_array($by['kind'], ['city', 'town'], true) ? 'the centre of ' . $where : $where)) . ', in a straight line.' . ($kind === 'stay' ? ($ours ? ' The first ' . ($ours === 1 ? 'one is' : $ours . ' are') . ' on Uthenga, so you can book here.' : ' None of these is on Uthenga yet, so ring them yourself.') : (preg_match('/\b(?:best|good|top|nice)\b/', $t) ? ' I have no ratings for them, so I cannot say which is best.' : '') . ' My map does not say when they open, so check before you go.');
    if (!empty($by['others'])) $reply .= ' I took the ' . $by['name'] . ' near ' . $by['town'] . '.';
    return ['reply' => $reply . $help, 'items' => $items, 'links' => [$more], 'ask' => [], 'help' => true, 'map' => true];
}

/** "Where is Area 47?" */
function amai_where_answer(string $message, string $t, array &$memory): ?array
{
    if (!uthenga_map_ready() || !preg_match('/^(?:where(?: is| are|.?s)|location of|locate|show me|find)\s+(.+?)(?: (?:located|found|exactly|on the map))?[ ?.!]*$/i', trim(preg_replace('/\s+/', ' ', $message)), $m)) return null;
    if (preg_match('/\b(?:my|your|office|uthenga|ticket|cheapest|best|next|events?|hotels?|buses|beer|gin|this weekend|tonight|tomorrow)\b/i', $m[1])) return null;
    $p = amai_spot($m[1], $memory);
    if (!is_array($p) || !empty($p['listing']) || isset(UTHENGA_GUIDE[$p['name']]) || str_word_count($m[1]) > 7) return null;
    $town = $p['town'] !== '' && $p['town'] !== $p['name'] ? uthenga_map_find($p['town']) : null;
    if (!$town && in_array($p['kind'], ['city', 'town'], true)) $town = uthenga_map_find('Lilongwe');
    $m2 = $town ? uthenga_map_metres($town['lat'], $town['lng'], $p['lat'], $p['lng']) : 0;
    $memory['town'] = in_array($p['kind'], ['city', 'town'], true) ? $p['name'] : $p['town'];
    return ['reply' => $p['name'] . ' is ' . (AMAI_KIND_WORDS[$p['kind']] ?? 'a place') . ($town ? ', ' . ($m2 < 900 ? 'in the middle of ' . $town['name'] : uthenga_map_km($m2 / 1000) . ' ' . amai_compass($town, $p) . ' of the centre of ' . $town['name'] . ', in a straight line') : '') . '.' . (!empty($p['others']) ? ' There is another near ' . amai_and($p['others']) . '.' : ''), 'items' => [], 'links' => [['Open in Google Maps', uthenga_google_place(sprintf('%.6f,%.6f', $p['lat'], $p['lng']))]], 'ask' => ['How far is ' . $p['name'] . ' from ' . ($p['town'] === 'Blantyre' ? 'Blantyre' : 'Lilongwe') . '?', 'Hotels near ' . $p['name']], 'help' => true, 'map' => true];
}
