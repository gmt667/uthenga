<?php
/**
 * Uthenga AI answers by looking things up. It works out what is being asked for
 * (a kind of thing, a place, dates, people, a budget), searches what is on sale,
 * the drinks shop, what is on elsewhere and the guide to Malawi, and says what it found.
 * With a Gemini key it can also search the web, and then it names its sources.
 * It never states a price or a figure that did not come out of one of those searches.
 */
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/availability.php';
require_once __DIR__ . '/payment_engine.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/malawi_locations.php';
require_once __DIR__ . '/malawi_guide.php';
require_once __DIR__ . '/whats_on.php';
require_once __DIR__ . '/amai_help.php';
require_once __DIR__ . '/amai_ways.php';

final class UthengaAmai
{
    private const KINDS = [
        'plan' => '/\b(plan|trip|itinerary|weekend in|holiday|vacation|visit)\b/', 'stay' => '/\b(hotels?|lodges?|hostels?|stay|rooms?|sleep|accommodations?|guest ?houses?|cottages?|beds?)\b/',
        'event' => '/\b(events?|concerts?|festivals?|gospel|music|shows?|football|netball|sports?|match|matches|fixtures?|playing|plays?|happening|going on|what.?s on|(?:is|are) on|tonight|gigs?|comedy|conference|part(?:y|ies)|new year.?s? eve|exhibition|theatre|quiz)\b/', 'tour' => '/\b(tours?|safaris?|hik(?:e|es|ing)|snorkel\w*|guided|wildlife|boat|dhow|see and do|things to do|attractions?)\b/',
        'car' => '/\b(car hire|hire (?:a |me a )?car|rent(?:al)?|car rental|rent a car|airports?|driver|chauffeur)\b/',
        'ride' => '/\b(bus(?:es)?|coach(?:es)?|taxis?|rides?|transport|travel from|get to|go to|from \w+ to)\b/', 'drink' => '/\b(drinks?|beers?|wines?|whisk(?:e)?y|gin|vodka|rum|brandy|ciders?|spirits?|liquor|carlsberg|kuche|chibuku|sodas?|soft drinks?|juices?|water|shop)\b/',
    ];

    /** What people ask a lodge to have, and how lodges write it. */
    private const HAS = ['a pool' => '/\b(?:swimming )?pools?\b/', 'wifi' => '/\b(?:wi-?fi|internet)\b/', 'a gym' => '/\bgym\b/', 'a spa' => '/\bspa\b/', 'a restaurant' => '/\brestaurants?\b/', 'parking' => '/\bparking\b/', 'breakfast' => '/\bbreakfast\b/', 'a conference room' => '/\bconference (?:room|hall|cent(?:re|er))\b/'];

    /** A kind of drink: the words for it, and what is on the bottle. */
    private const DRINKS = [['whisk(?:e)?y|scotch|bourbon', '/whisk|walker|jameson/'], ['gin', '/\bgin\b/'], ['vodka', '/vodka|smirnoff/'], ['rum', '/\brum\b|morgan/'], ['brandy|cognac', '/brandy|cognac/'], ['liqueurs?', '/amarula|liqueur/']];

    private const MOODS = ['gospel' => '/\b(gospel|praise|worship|church)\b/', 'party' => '/\b(?:part(?:y|ies)|new year.?s? eve|dj)\b/', 'sport' => '/\b(football|sports?|match(?:es)?|fixtures?|netball|derby|playing)\b/', 'music' => '/\b(music|concerts?|gigs?|bands?|dj)\b/', 'comedy' => '/\bcomed(?:y|ian)\b/', 'food' => '/\bfood\b/', 'business' => '/\b(conference|business|summit|networking)\b/'];

    /** @return array{reply:string,items:array,links:array,ask:array} */
    public static function answer(string $message, array &$memory): array
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/', ' ', $message)));
        // Only the name of a place, with or without "tell me about": its page says it best.
        $only = trim((string) preg_replace('/^(?:please |can you )?(?:tell me (?:more )?about|what is(?: it like)?(?: at| in)?|what\'s|where is|about|show me|visit(?:ing)?|i want to (?:visit|see)) (?:the )?|[ ?.!]+$/', '', $text));
        foreach (UTHENGA_PLACES as $slug => $p) if (mb_strtolower($p['n']) === $only && !isset(UTHENGA_GUIDE[$p['n']])) {
            $memory = ['kind' => '', 'place' => $p['n']] + array_intersect_key($memory, ['town' => 1, 'at' => 1]);
            return ['reply' => $p['about'][0] . ' It is in ' . $p['d'] . ' district. Best time to go: ' . $p['when'], 'items' => [['title' => $p['n'], 'about' => $p['line'], 'left' => '', 'price' => '', 'image' => BASE_URL . uthenga_place_photo($slug, true), 'url' => uthenga_place_url($slug)]], 'links' => [['See it on the map', 'tourism.php#' . $slug], ['Plan a trip to ' . $p['n'], 'trip-planner.php?to=' . urlencode($p['n'])]], 'ask' => ['How far is ' . $p['n'] . ' from Lilongwe?', 'Where can I stay in ' . $p['d'] . '?']];
        }
        [$text, $chichewa] = amai_english($text);
        [$text, $guess] = amai_spell($text, self::places());
        // "How much is it?" is about the thing we were just talking about.
        if (!empty($memory['last']) && empty($memory['about']) && str_word_count($text) <= 6 && preg_match('/^(?:and |ok |so )?(?:how much(?: is (?:it|that|one)| are they)?|(?:what is |what.?s )?the price|when(?: is (?:it|that))?|where(?: is (?:it|that))?|what (?:day|time)(?: is it)?)[ ?.!]*$/', $text)) $text = (string) $memory['last'];
        $want = self::understand($text, $memory);
        $town = $memory['town'] ?? '';
        $kept = array_intersect_key($memory, ['at' => 1, 'about' => 1, 'last' => 1]);
        $memory = array_intersect_key($want, array_flip(['kind', 'place', 'from', 'people', 'budget', 'nights', 'start', 'end', 'has', 'order'])) + ['town' => $town] + $kept;
        $answer = self::reply($message, $text, $want, $memory);
        // A question about something else ends the talk about one listing.
        if (empty($answer['about']) && empty($answer['map']) && ($kept['about'] ?? '') === ($memory['about'] ?? '') && empty($answer['help'])) unset($memory['about']);
        $answer['items'] = array_map(static fn(array $i): array => array_diff_key($i, ['on' => 1]), $answer['items']);
        if ($guess !== '' && empty($answer['missed']) && empty($answer['help'])) $answer['reply'] = 'I took that to mean ' . $guess . '. ' . $answer['reply'];
        if ($chichewa && empty($answer['help'])) $answer['reply'] = (!empty($answer['missed']) ? 'Pepani, sindinamvetse. ' : ($answer['items'] ? 'Izi ndi zomwe ndapeza. ' : '')) . $answer['reply'];
        return $answer;
    }

    private static function reply(string $message, string $text, array $want, array &$memory): array
    {
        if ($text === '' || preg_match('/^(hi|hie|hello|hey|muli bwanji|moni|good (morning|afternoon|evening))\b[ !.,a-z]{0,20}$/', $text)) {
            return ['reply' => 'Moni! Tell me where you want to go or what you feel like doing, and I will look at what is on sale.', 'items' => [], 'links' => [], 'ask' => ['What is on this month?', 'Best beaches in Malawi', 'Price of Malawi Gin']];
        }
        if (preg_match('/\b(thanks|thank you|zikomo)\b/', $text)) return ['reply' => 'You are welcome. Travel well.', 'items' => [], 'links' => [], 'ask' => ['Plan a weekend in Zomba']];
        // What the office has taught it comes first, then the way somewhere, one listing, and how the site works.
        if ($known = amai_taught_answer($text)) return $known + ['help' => true];
        if ($way = amai_way_answer($message, $text, $memory)) return $way;
        if ($near = amai_near_answer($message, $text, $memory)) return $near;
        if ($one = amai_listing_answer($message, $text, $want, $memory)) return $one;
        if ($all = amai_listing_business($text)) return $all;
        if ($place = amai_where_answer($message, $text, $memory)) return $place;
        if ($known = amai_help($text)) return $known + ['help' => true];
        if (preg_match('/\b(complain\w*|help desk|my booking|help me|i need help|support)\b/', $text)) return ['reply' => 'Your bookings and tickets are under your account. If something went wrong, tell our team and they will sort it out.', 'items' => [], 'links' => [['My tickets', 'dashboard.php'], ['Ask our team', 'support.php?tab=new']], 'ask' => ['How do I pay?', 'Where is my ticket?'], 'help' => true];
        if ($km = self::distance($text, $memory)) return $km;
        if ($want['kind'] !== 'stay' && $want['kind'] !== 'ride' && ($fact = amai_fact($text))) return $fact + ['help' => true];
        if (preg_match('/\b(joke|funny|make me laugh)\b/', $text)) { $fun = self::listings('event', ['mood' => 'comedy', 'place' => '', 'budget' => 0] + $want); return ['reply' => 'I leave the jokes to the professionals.' . ($fun ? ' You can see them here.' : ' I will show you comedy nights as soon as one is announced.'), 'items' => array_slice($fun, 0, 4), 'links' => [], 'ask' => ['What is on this weekend?']]; }
        if (preg_match('/\b(who (?:made|built|created|developed|owns)|your (?:developer|maker|creator)|giant ?plus)\b/', $text)) return ['reply' => 'Uthenga and I were built by GiantPlus, a Malawian software company in Lilongwe.', 'items' => [], 'links' => [['Visit GiantPlus', 'https://giantplus-mw.com/']], 'ask' => ['What is on this weekend?']];
        if (preg_match('/\b(who|what) are you\b|\byour name\b/', $text)) return ['reply' => 'I am Uthenga AI. I look through what is on sale here, what is on around Malawi and the drinks shop, and I know the towns, parks, beaches and road distances. You can ask me in English or Chichewa. If I cannot find a price, I say so.', 'items' => [], 'links' => [], 'ask' => ['Best beaches in Malawi', 'What is on this weekend?']];
        // A lodge, an event or a tour asked for by its whole name, whatever kind of word is in that name.
        if ($same = self::titled($text)) {
            $memory['last'] = $text;
            $memory['town'] = self::known(mb_strtolower($same[0]['about']), self::places());
            $i = $same[0]; $given = !in_array($i['price'], ['', 'Price not given'], true);
            $one = $i['title'] . (preg_match('/^(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day/', $i['about']) ? ' is on ' : ' is at ') . $i['about'] . '. ' . ($given ? 'Tickets: ' . lcfirst(str_replace('MK', "\u{1}", $i['price'])) . '.' : 'I have no ticket price for it.') . ($i['left'] === 'not sold on Uthenga' ? ' It is not sold on Uthenga, so get your ticket from the organiser.' : '');
            return ['reply' => count($same) === 1 ? str_replace("\u{1}", 'MK', $one) : 'This is what I have on that.', 'items' => $same, 'links' => [], 'ask' => $memory['town'] !== '' ? ['How far is it from Blantyre?', 'What is on in ' . $memory['town'] . '?'] : ['What is on this weekend?']];
        }
        // A drink asked for by name is answered with the shop's own price.
        $wantsPrice = preg_match('/\b(price|cost|how much|bei|ndalama|mtengo)\b/', $text) === 1;
        if (in_array($want['kind'], ['', 'drink'], true) && ($drinks = self::drinks($text, (int) $want['budget'], $want['kind'] === 'drink', $want['order']))) {
            $memory['last'] = $text;
            $first = $drinks[0];
            return ['reply' => $want['order'] !== '' && count($drinks) > 1 ? 'The ' . $want['order'] . ' we have is ' . $first['title'] . ', at ' . $first['price'] . '.' : (count($drinks) === 1 ? 'Yes, we have it. This is today\'s price in our shop.' : 'These are in our shop, at today\'s prices.'), 'items' => $drinks, 'links' => [['Open the drinks shop', 'shop.php']], 'ask' => ['What is on this weekend?']];
        }
        if ($want['kind'] === 'drink' && preg_match('/\b(' . implode('|', array_column(self::DRINKS, 0)) . ')\b/', $text, $m)) return ['reply' => 'We have no ' . $m[1] . ($want['budget'] ? ' for ' . formatMWK($want['budget']) . ' or less' : '') . ' in the shop just now.', 'items' => [], 'links' => [['See what we have', 'shop.php']], 'ask' => ['Cheapest beer', 'Price of Malawi Gin']];
        // A coach company or a team asked for by name.
        require_once __DIR__ . '/coaches.php';
        foreach (uthenga_whats_on() as $o) if ($o['kind'] === 'bus' && preg_match('/\b' . preg_quote(mb_strtolower(strtok($o['title'], ' ')), '/') . '\b/', $text) && $want['place'] === '' && $want['from'] === '') {
            $fares = array_filter(uthenga_coach_fares('', '', (string) $o['id']), static fn(array $f): bool => in_array($f['town_from'], ['Blantyre', 'Lilongwe'], true));
            $items = array_map(static fn(array $f): array => ['title' => $f['town_from'] . ' to ' . $f['town_to'], 'about' => ($l = uthenga_coach_leaves($f['coach_id'], $f['town_from'], $f['town_to'])) ? 'Leaves at ' . $l : 'Ring for the time', 'left' => 'book by phone', 'price' => formatMWK((float) $f['fare']) . ' a seat', 'image' => '', 'url' => 'whats-on.php?id=' . rawurlencode($o['id'])], array_slice(array_values($fares), 0, 6));
            return ['reply' => $o['title'] . ' runs between ' . $o['venue'] . '. You book by phone on ' . $o['phone'] . ', and fares can change, so check when you ring.', 'items' => $items, 'links' => [['All fares and times', 'whats-on.php?id=' . rawurlencode($o['id'])]], 'ask' => ['Buses from Lilongwe to Blantyre']];
        }
        if (in_array($want['kind'], ['', 'event'], true) && preg_match('/^(.+?) (?:vs?\.?|versus|against|and) (.+)$/', $text, $m) && ($one = self::team($m[1])) && ($two = self::team($m[2])) && $one[0] !== $two[0]) {
            $memory['last'] = $text;
            $any = self::listings('event', ['place' => '', 'mood' => '', 'budget' => 0] + $want);
            $games = array_values(array_filter($any, static fn(array $g): bool => stripos($g['title'], $one[1]) !== false && stripos($g['title'], $two[1]) !== false));
            $each = array_values(array_filter($any, static fn(array $g): bool => stripos($g['title'], $one[1]) !== false || stripos($g['title'], $two[1]) !== false));
            return ['reply' => $games ? 'Here is ' . $one[0] . ' against ' . $two[0] . '.' : 'I cannot see a game between ' . $one[0] . ' and ' . $two[0] . ' yet.' . ($each ? ' These are the next games of each.' : ''), 'items' => array_slice($games ?: $each, 0, 6), 'links' => [['All sports', 'events.php?group=sports']], 'ask' => ['Who is playing this weekend?']];
        }
        if (in_array($want['kind'], ['', 'event'], true) && ($team = self::team($text))) {
            $memory['last'] = $text;
            $games = self::listings('event', ['place' => '', 'mood' => '', 'budget' => 0] + $want);
            $games = array_values(array_filter($games, static fn(array $g): bool => stripos($g['title'], $team[1]) !== false));
            return ['reply' => $games ? 'These are the next ' . $team[0] . ' games I can see.' : 'I cannot see a game for ' . $team[0] . ' yet. Fixtures are added as they are announced.', 'items' => array_slice($games, 0, 6), 'links' => [['All sports', 'events.php?group=sports']], 'ask' => ['Who is playing this weekend?']];
        }
        // Something asked for by its own name.
        if (in_array($want['kind'], ['', 'event'], true) && $want['place'] === '' && ($same = self::named($text))) {
            $memory['last'] = $text;
            $vip = preg_match('/\bvip\b/', $text) ? ' The page has the price of each kind of ticket.' : '';
            return ['reply' => 'This is what I have on that.' . $vip, 'items' => $same, 'links' => [['All events', 'events.php']], 'ask' => ['What is on this weekend?']];
        }
        // "Where should I go", by what people like.
        $theme = '';
        foreach (UTHENGA_GUIDE_THEMES as $key => [$words]) if (preg_match($words, $text)) { $theme = $key; break; }
        $spot = uthenga_guide_place($text);
        if (($want['place'] === '' || $want['place'] === 'Lake Malawi') && !$wantsPrice && !($want['kind'] === 'event' && $theme !== '') && ($theme !== '' && preg_match('/\b(where|which|best|good|see|visit|go|places?|destinations?|parks?|list|things|ideas?|for|honeymoon|kids|children|family|romantic)\b/', $text) && !in_array($want['kind'], ['stay', 'ride'], true) || in_array($theme, ['mountain', 'wildlife', 'beach', 'culture', 'romance', 'family'], true) && $want['kind'] !== 'stay' && str_word_count($text) <= 4 || preg_match('/\b(destinations?|places to (?:go|visit|see)|where (?:should|can|do) (?:i|we) (?:go|visit)|attractions?)\b/', $text))) {
            $rows = array_filter(UTHENGA_GUIDE, static fn(array $g, string $name): bool => $name !== 'Lake Malawi' && ($theme === '' || str_contains($g[2], $theme)), ARRAY_FILTER_USE_BOTH);
            if ($theme === '') $rows = array_intersect_key(UTHENGA_GUIDE, array_flip(['Cape Maclear', 'Liwonde National Park', 'Mount Mulanje', 'Nyika National Park', 'Zomba Plateau', 'Likoma Island']));
            if (str_contains($text, 'elephant')) unset($rows['Elephant Marsh']); // named for elephants that are long gone
            // An animal asked for by name puts the places known for it first.
            if (preg_match('/\b(elephant|hippo|lion|rhino|zebra|bird|waterfall|snorkel|dive|kayak|museum)/', $text, $m)) uasort($rows, static fn(array $a, array $b): int => (int) (stripos($b[4] . $b[5], $m[1]) !== false) <=> (int) (stripos($a[4] . $a[5], $m[1]) !== false));
            $items = [];
            foreach (array_slice($rows, 0, 6, true) as $name => $g) $items[] = ['title' => $name, 'about' => implode(', ', array_filter([$g[0] !== $name ? $g[0] : '', $g[1]])) . '. ' . $g[5], 'left' => '', 'price' => '', 'image' => ($page = uthenga_place_named($name)) ? BASE_URL . uthenga_place_photo($page, true) : '', 'url' => $page ? uthenga_place_url($page) : 'ai/chat.php?q=' . rawurlencode('Tell me about ' . $name)];
            return ['reply' => ($theme !== '' ? UTHENGA_GUIDE_THEMES[$theme][1] : 'For a first look at Malawi') . ', I would start with these.', 'items' => $items, 'links' => [['See the map', 'tourism.php'], ['Plan a trip', 'trip-planner.php']], 'ask' => ['Best beaches in Malawi', 'Where can I see elephants?', 'Mountains to hike']];
        }
        // Things our own data cannot know. The web can, if searching it is switched on; otherwise say so.
        $outside = preg_match('/\b(exchange rate|fuel|petrol|how far|distance|population|president|entry fee|entrance fee|park fees?|opening (?:hours|times)|electricity|sim card)\b/', $text) === 1;
        $wondering = $want['kind'] === '' && preg_match('/^(?:who|what|why|when|how|which|where|tell me|is|are|does|did)\b/', $text) === 1;
        if ($outside || ($want['kind'] === '' && $want['place'] === '' && !$want['budget'] && $want['start'] === '' && str_word_count($text) > 2)) {
            if ($web = self::web($message)) return $web;
            // Fees and opening times change, so an encyclopedia is the wrong place for them.
            if (($wondering || preg_match('/\b(president|population)\b/', $text)) && !preg_match('/\b(fees?|hours|times|price|cost|how much|rate|fuel|petrol)\b/', $text) && ($web = amai_wikipedia($text))) return $web;
            if ($outside) return ['missed' => true, 'reply' => 'I do not have that, and I would rather not guess. ' . 'Our team can check it for you.', 'items' => [], 'links' => [['Ask our team', 'support.php']], 'ask' => $spot ? ['Where can I stay in ' . $spot['name'] . '?', 'Buses to ' . ($spot['district'] ?: 'Blantyre')] : ['What is on this month?']];
        }
        if (preg_match('/\b(johannesburg|joburg|durban|cape town|south africa|harare|zimbabwe|lusaka|chipata|zambia|dar es salaam|tanzania|mbeya|nairobi|kenya|tete|nampula|maputo|mozambique|addis ababa|dubai|london)\b/', $text, $m)) return ['reply' => ucwords($m[1]) . ' is outside Malawi, and Uthenga only sells trips inside the country. For now I can get you to a border town or an airport.', 'items' => [], 'links' => [['Airport driver', 'airport-transfer.php']], 'ask' => ['Buses from Mzuzu to Karonga', 'Tell me about Mchinji']];
        if (preg_match('/\b(restaurants?|where (?:to|can i) eat|cafes?|night ?clubs?|bars?|pubs?|shops?|banks?|atms?|pharmac(?:y|ies)|clinics?|churches|mosques?|schools?)\b/', $text, $m) && in_array($want['kind'], ['', 'drink'], true)) {
            $items = $want['place'] !== '' ? array_slice(array_merge(array_slice(self::listings('event', $want), 0, 3), array_slice(self::listings('accommodation', $want), 0, 2)), 0, 5) : [];
            return ['missed' => true, 'reply' => 'I do not have ' . (str_ends_with($m[1], 's') ? $m[1] : $m[1] . 's') . ' yet, and I would rather not guess.' . ($items ? ' This is what I do have in ' . $want['place'] . '.' : ''), 'items' => $items, 'links' => [], 'ask' => ['What is on this weekend?']];
        }
        // A place we have never heard of is said out loud, not quietly ignored.
        $strange = $want['place'] === '' && !$spot && preg_match('/\b(?:in|to|at|around|near) ([A-Z][a-z]{3,}(?: [A-Z][a-z]+)?)/', $message, $m) && !preg_match('/^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec|Mon|Tue|Wed|Thu|Fri|Sat|Sun|Malawi)/', $m[1]) ? $m[1] : '';
        $found = self::search($want);
        if ($strange !== '') $found['reply'] = 'I do not know a place called ' . $strange . ' in Malawi.' . ($found['items'] ? ' This is what I have elsewhere.' : ' Try a town or district.');
        return $found;
    }

    /** @return array{0:string,1:string}|null the team's name, and the word to look for in fixtures */
    private static function team(string $text): ?array
    {
        $words = ['bullets' => 'fcb-nyasa-big-bullets', 'wanderers' => 'mighty-wanderers', 'silver strikers' => 'silver-strikers', 'flames' => 'flames', 'scorchers' => 'scorchers', 'queens' => 'queens', 'moyale' => 'moyale-barracks', 'mafco' => 'mafco', 'ekhaya' => 'ekhaya-fc', 'creck' => 'creck-sporting', 'mitundu' => 'luanar-mitundu', 'dynamos' => 'dedza-dynamos', 'red lions' => 'red-lions', 'blue eagles' => 'blue-eagles', 'kamuzu barracks' => 'kamuzu-barracks', 'civil service' => 'civil-service-united', 'masters fc' => 'masters-fc', 'karonga united' => 'karonga-united', 'chitipa united' => 'chitipa-united'];
        $teams = uthenga_teams();
        foreach ($words as $word => $id) if (preg_match('/\b' . $word . '\b/', $text) && isset($teams[$id])) return [$teams[$id]['name'], $word];
        foreach ($teams as $t) if (preg_match('/\b' . preg_quote(mb_strtolower($t['name']), '/') . '\b/', $text)) return [$t['name'], $t['name']];
        return null;
    }

    private static function understand(string $t, array $memory): array
    {
        $want = ['kind' => '', 'place' => '', 'from' => '', 'people' => 0, 'budget' => 0, 'nights' => 0, 'start' => '', 'end' => '', 'mood' => '', 'has' => '', 'order' => '', 'text' => $t];
        if (preg_match('/\b(cheap(?:est|er)?|lowest|least expensive|affordable|budget friendly)\b/', $t)) $want['order'] = 'cheapest';
        elseif (preg_match('/\b(most expensive|dearest|best quality|finest|luxur\w+)\b/', $t)) $want['order'] = 'dearest';
        foreach (self::HAS as $has => $words) if (preg_match($words, $t)) { $want['has'] = $has; break; }
        // A bus tonight is about the bus, whatever else is on tonight.
        if (preg_match('/\b(bus(?:es)?|coach(?:es)?)\b/', $t) && !str_contains($t, 'airport')) $want['kind'] = 'ride';
        else foreach (self::KINDS as $kind => $words) if (preg_match($words, $t)) { $want['kind'] = $kind; if ($kind !== 'plan') break; }
        $places = self::places();
        // "I want to go to the lake" asks about the lake. It becomes a journey once a bus or a starting town is named.
        if ($want['kind'] === 'ride' && !preg_match('/\b(bus(?:es)?|coach(?:es)?|taxis?|rides?|transport|from|seats?)\b/', $t)) $want['kind'] = '';
        if (preg_match('/\bto ([a-z ]+?) from ([a-z ]+?)(?:$|[ ,.?!](?:on|for|with|this|next|tomorrow|today|in)\b|[,.?!])/', $t, $m) && ($a = self::known($m[2], $places)) && ($b = self::known($m[1], $places)) && $a !== $b) { $want['from'] = $a; $want['place'] = $b; $want['kind'] = 'ride'; }
        elseif (preg_match('/\bfrom ([a-z ]+?) to ([a-z ]+?)(?:$|[ ,.?!](?:on|for|with|this|next|tomorrow|today|in)\b|[,.?!])/', $t, $m)) { $want['from'] = self::known($m[1], $places); $want['place'] = self::known($m[2], $places); $want['kind'] = 'ride'; }
        // "Blantyre to Mzuzu" on its own is a question about travel.
        elseif (preg_match('/^([a-z ]+?) to ([a-z ]+?)[ ?.!]*$/', $t, $m) && ($a = self::known($m[1], $places)) && ($b = self::known($m[2], $places)) && $a !== $b) { $want['from'] = $a; $want['place'] = $b; $want['kind'] = 'ride'; }
        if ($want['place'] === '') $want['place'] = self::known($t, $places);
        if (preg_match('/\b(\d{1,2}|one|two|three|four|five|six) (?:people|persons?|adults?|guests?|friends|of us)\b/', $t, $m) || preg_match('/\bfor (\d{1,2}|two|three|four|five|six)\b(?! (?:nights?|days?|k\b|,))/', $t, $m)) $want['people'] = self::number($m[1]);
        if (preg_match('/\b(\d{1,2}|one|two|three|four|five|a week) ?(nights?|days?)\b/', $t, $m)) $want['nights'] = max(1, self::number($m[1]) - ($m[2][0] === 'd' ? 1 : 0));
        if (preg_match('/(?:under|below|less than|budget(?: of)?|max(?:imum)?|up to|mk|mwk|k)\s*(?:mk|mwk|k)?\s*([\d][\d, ]{2,})\s*(k\b)?/', $t, $m)) $want['budget'] = (int) preg_replace('/\D/', '', $m[1]) * (!empty($m[2]) ? 1000 : 1);
        elseif (preg_match('/\b(\d{2,4}) ?k\b/', $t, $m)) $want['budget'] = (int) $m[1] * 1000;
        elseif (preg_match('/\b(\d[\d, ]{3,}) ?(?:kwacha|mk|mwk)\b/', $t, $m) || preg_match('/\b(?:i have|with) (\d[\d,]{3,})\b/', $t, $m)) $want['budget'] = (int) preg_replace('/\D/', '', $m[1]);
        [$want['start'], $want['end']] = self::dates($t);
        foreach (self::MOODS as $mood => $words) if (preg_match($words, $t)) $want['mood'] = $mood;
        if ($want['kind'] === '' && $want['nights'] && $want['people']) $want['kind'] = 'stay';
        // "And hotels?" carries on from the last question. So does "tomorrow" or "in Zomba" on its own.
        $carries = preg_match('/^(and|what about|how about|ok|also|any)\b/', $t) || preg_match('/\b(there|that place)\b/', $t);
        if ($carries) foreach (['place', 'from', 'people', 'budget', 'nights', 'start', 'end', 'kind'] as $k) if (!$want[$k] && !empty($memory[$k])) $want[$k] = $memory[$k];
        // "Tomorrow", "under 50000", "how much?" or "cheapest" on its own is still about the same thing.
        $asks = preg_match('/\b(how much|price|cost|fare)\b/', $t) === 1;
        if ($want['kind'] === '' && !empty($memory['kind']) && str_word_count($t) <= 5 && ($want['place'] || $want['start'] || $want['budget'] || $want['people'] || $want['order'] || $want['has'] || $asks) && !self::team($t))
            foreach (['kind', 'place', 'from', 'people', 'budget', 'nights', 'start', 'end', 'has'] as $k) if (!$want[$k] && !empty($memory[$k])) $want[$k] = $memory[$k];
        if ($want['from'] !== '' && $want['from'] === $want['place']) $want['from'] = '';
        if ($want['kind'] === '' && $want['place'] === '' && $want['start'] !== '' && !$want['budget']) $want['kind'] = 'event';
        if ($want['kind'] === 'event' && preg_match('/\bfree\b/', $t)) $want['free'] = true;
        return $want;
    }

    private static function number(string $w): int { return ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'a week' => 7][$w] ?? (int) $w; }

    private static function places(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $all = ['Cape Maclear' => 'Cape Maclear', 'Lake Malawi' => 'Lake Malawi', 'the lake' => 'Lake Malawi', 'Mzuzu' => 'Mzuzu', 'Nyika' => 'Nyika', 'Likoma' => 'Likoma'];
        foreach (uthenga_malawi_districts() as $d) foreach ([$d['district'], $d['city'], ...($d['aliases'] ?? [])] as $name) if (strlen((string) $name) > 3) $all[$name] = $d['district'];
        foreach (UTHENGA_GUIDE as $name => $g) foreach ([$name, ...$g[3]] as $n) $all[$n] ??= $name;
        foreach (UTHENGA_PLACES as $p) $all[$p['n']] ??= $p['n'];
        $all['Gosheni City'] = 'Goshen City'; // the districts list has it as another name for Mangochi town
        uksort($all, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        return $all;
    }

    private static function known(string $t, array $places): string
    {
        foreach ($places as $name => $place) if (preg_match('/\b' . preg_quote(mb_strtolower((string) $name), '/') . '\b/', $t)) return $place;
        return '';
    }

    /** @return array{0:string,1:string} first and last day, or two empty strings */
    private static function dates(string $t): array
    {
        $d = static fn(string $w): string => uthenga_malawi('Y-m-d', $w);
        if (preg_match('/\b(today|tonight)\b/', $t)) return [$d('today'), $d('today')];
        if (str_contains($t, 'tomorrow')) return [$d('tomorrow'), $d('tomorrow')];
        $soon = static function (string $md) use ($d): array { $y = uthenga_malawi('Y'); $day = "$y-$md"; if ($day < $d('today')) $day = ($y + 1) . "-$md"; return [$day, $day]; };
        if (preg_match('/\bnew year.?s? eve\b/', $t)) return $soon('12-31');
        if (preg_match('/\bnew year(?:.?s)?(?: day)?\b/', $t)) return $soon('01-01');
        if (preg_match('/\bchristmas eve\b/', $t)) return $soon('12-24');
        if (preg_match('/\b(?:christmas|xmas)\b/', $t)) return $soon('12-25');
        if (preg_match('/\bvalentine/', $t)) return $soon('02-14');
        if (preg_match('/\b(\d{1,2})[\/.-](\d{1,2})(?:[\/.-](\d{4}|\d{2}))?\b/', $t, $m) && checkdate((int) $m[2], (int) $m[1], 2028)) { if (empty($m[3])) return $soon(sprintf('%02d-%02d', $m[2], $m[1])); $day = sprintf('%04d-%02d-%02d', strlen($m[3]) === 2 ? 2000 + (int) $m[3] : $m[3], $m[2], $m[1]); return [$day, $day]; }
        if (preg_match('/\bweekend\b/', $t)) { $sat = in_array(uthenga_malawi('N'), ['6', '7'], true) && !str_contains($t, 'next') ? $d('today') : $d('next saturday'); return [$sat, date('Y-m-d', strtotime('sunday', strtotime($sat)))]; }
        if (preg_match('/\bthis week\b/', $t)) return [$d('today'), $d('sunday this week')];
        if (preg_match('/\bnext week\b/', $t)) return [$d('monday next week'), $d('sunday next week')];
        if (preg_match('/\bthis month\b/', $t)) return [$d('today'), $d('last day of this month')];
        if (preg_match('/\bnext month\b/', $t)) return [$d('first day of next month'), $d('last day of next month')];
        if (preg_match('/\b(?:on |this |next )?(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/', $t, $m)) return [$d($m[1]), $d($m[1])];
        $months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
        if (preg_match("/\b(\d{1,2})(?:st|nd|rd|th)? (?:of )?($months)\b/", $t, $m) && ($at = strtotime($m[1] . ' ' . substr($m[2], 0, 3) . ' ' . uthenga_malawi('Y')))) { $day = date('Y-m-d', $at); if ($day < $d('today')) $day = date('Y-m-d', strtotime($day . ' +1 year')); return [$day, $day]; }
        if (preg_match("/\b($months) (\d{1,2})(?:st|nd|rd|th)?\b(?! ?k)/", $t, $m) && checkdate($mn = (int) date('n', strtotime('1 ' . substr($m[1], 0, 3))), (int) $m[2], 2028)) return $soon(sprintf('%02d-%02d', $mn, $m[2]));
        if (preg_match("/\bin ($months)\b/", $t, $m) || preg_match("/^(?:events? )?($months)(?: events?)?[ ?.!]*$/", $t, $m)) { $first = date('Y-m-01', strtotime('1 ' . substr($m[1], 0, 3) . ' ' . uthenga_malawi('Y'))); if (date('Y-m-t', strtotime($first)) < $d('today')) $first = date('Y-m-d', strtotime($first . ' +1 year')); return [max($first, $d('today')), date('Y-m-t', strtotime($first))]; }
        return ['', ''];
    }

    private static function search(array $w): array
    {
        $in = $w['place'] !== '' ? ($w['place'] === 'Lake Malawi' ? ' by the lake' : ' in ' . $w['place']) : '';
        $people = max(1, (int) $w['people']);
        $when = $w['start'] === '' ? '' : ($w['start'] === $w['end'] ? ' on ' . date('l j F', strtotime($w['start'])) : ' between ' . date('j F', strtotime($w['start'])) . ' and ' . date('j F', strtotime($w['end'])));
        $plan = 'trip-planner.php?' . http_build_query(array_filter(['from' => $w['from'], 'to' => $w['place'], 'date' => $w['start'], 'nights' => $w['nights'] ?: null, 'people' => $w['people'] ?: null, 'budget' => $w['budget'] ?: null]));
        $near = $w['place'] === '' || $w['place'] === 'Lake Malawi' ? 'Mangochi' : $w['place'];
        switch ($w['kind']) {
            case 'plan':
                if ($w['place'] === '') return ['reply' => 'I can put a trip together: a way there, a bed and things to do, with one total. Where would you like to go?', 'items' => [], 'links' => [['Open the trip planner', 'trip-planner.php']], 'ask' => ['Plan 3 days in Mangochi for two', 'Plan a weekend in Zomba']];
                $items = array_merge(array_slice(self::listings('accommodation', $w), 0, 2), array_slice(self::listings('tour', $w), 0, 1), array_slice(self::listings('event', $w), 0, 2));
                return ['reply' => ($items ? 'Here is what I would start with' . $in . '.' : 'Nothing is on sale' . $in . ' yet.') . ' The planner adds up travel, beds and things to do for your dates.', 'items' => $items, 'links' => [['Plan this trip', $plan]], 'ask' => ['What is on in ' . $w['place'] . ' this month?', 'Buses to ' . $w['place']]];
            case 'stay': case 'event': case 'tour':
                $type = ['stay' => 'accommodation', 'event' => 'event', 'tour' => 'tour'][$w['kind']];
                $page = ['stay' => 'hotels.php', 'event' => 'events.php', 'tour' => 'tours.php'][$w['kind']];
                $noun = ['stay' => ['place to stay', 'places to stay'], 'event' => ['event', 'events'], 'tour' => ['tour', 'tours']][$w['kind']];
                $items = self::listings($type, $w);
                $has = $w['kind'] === 'stay' && $w['has'] !== '' ? ' with ' . $w['has'] : '';
                if ($has !== '' && !$items && ($all = self::listings($type, ['has' => ''] + $w))) return ['reply' => 'None of the places I have' . $in . ' lists ' . $w['has'] . '. These are the ones there. Ask them before you book.', 'items' => array_slice($all, 0, 6), 'links' => [['See all ' . $noun[1], $page]], 'ask' => ['Hotels with ' . $w['has']]];
                $under = $has . ($w['budget'] ? ' for ' . formatMWK($w['budget']) . ' or less' : '');
                if ($items && $w['order'] !== '' && count($items) > 1) $reply = 'The ' . ($w['order'] === 'cheapest' ? 'cheapest' : 'dearest') . ' ' . $noun[0] . $in . $when . ' is ' . $items[0]['title'] . ', at ' . $items[0]['price'] . '.';
                elseif ($items) { $n = count($items); $reply = 'I found ' . $n . ' ' . ($w['mood'] !== '' && $w['kind'] === 'event' ? ($w['mood'] === 'sport' ? 'sports' : $w['mood']) . ' ' : '') . $noun[$n === 1 ? 0 : 1] . $in . $when . $under . '.' . ($w['kind'] === 'stay' ? ' Prices are for one night.' : ''); }
                else {
                    $spot = uthenga_guide_place($w['place']);
                    $far = false;
                    // Loosen one thing at a time: another day, then another town, then another kind.
                    $loose = ['start' => '', 'end' => '', 'budget' => 0, 'has' => '', 'free' => false] + $w;
                    foreach ([$loose, ['place' => ''] + $loose, ['mood' => ''] + $loose, ['place' => '', 'mood' => ''] + $loose] as $n => $try) {
                        $items = self::listings($type, $try);
                        if ($try['place'] === '') $items = self::nearest($items, $w['place'], $far);
                        elseif ($w['start'] !== '') usort($items, static fn(array $a, array $b): int => abs(strtotime($a['on'] ?: 'now') - strtotime($w['start'])) <=> abs(strtotime($b['on'] ?: 'now') - strtotime($w['start'])));
                        if ($items) break;
                    }
                    if ($w['place'] === '' && $w['start'] !== '') usort($items, static fn(array $a, array $b): int => abs(strtotime($a['on'] ?: 'now') - strtotime($w['start'])) <=> abs(strtotime($b['on'] ?: 'now') - strtotime($w['start'])));
                    // Something two months off is not close to the day they asked about.
                    if ($w['start'] !== '') $items = array_values(array_filter($items, static fn(array $i): bool => $i['on'] === '' || abs(strtotime($i['on']) - strtotime($w['start'])) < 45 * 86400));
                    $items = array_slice($items, 0, 4);
                    $reply = ($w['kind'] === 'tour' && $spot ? $spot['do'] . ' No tour there is on sale here yet.' : (!empty($w['free']) ? 'I cannot see a free event' . $in . $when . ' just now.' : ($w['mood'] === 'sport' ? 'I cannot see a game' . $in . $when . '.' : 'Nothing is on sale' . $in . $when . $under . '.'))) . ($items ? ($far ? ' These are the nearest, by road.' : ' These are the closest I can find.') : '');
                }
                return ['reply' => $reply, 'items' => array_slice($items, 0, 6), 'links' => [['See all ' . $noun[1], $page]], 'ask' => array_slice(array_filter([$w['kind'] !== 'stay' ? 'Where can I stay in ' . $near . '?' : null, $w['kind'] !== 'event' ? 'What is on in ' . $near . '?' : null, 'Buses to ' . $near, 'Plan a trip to ' . $near]), 0, 3)];
            case 'ride':
                $items = self::rides($w, $people);
                if (preg_match('/\btaxis?\b/', $w['text']) && $w['from'] === '') {
                    $items = array_values(array_filter($items, static fn(array $i): bool => str_contains($i['about'], 'shared taxi')));
                    if (!$items) return ['reply' => 'I cannot see a shared taxi' . $in . $when . ' just now. For a ride across town, or from the airport, book a driver and our office confirms it.', 'items' => [], 'links' => [['Shared taxis', 'mbanda/index.php'], ['Book a driver', 'airport-transfer.php'], ['Hire a car', 'car-rental.php']], 'ask' => ['Buses to ' . $near]];
                }
                // How far it is helps whether or not there is a seat.
                $road = $w['from'] !== '' && $w['place'] !== '' && ($p = uthenga_map_find($w['from'])) && ($q = uthenga_map_find($w['place'])) && ($way = uthenga_map_way($p, $q)) ? ' By road it is about ' . uthenga_map_km($way['km']) . ', roughly ' . uthenga_map_time($way['minutes']) . ' of driving without stops.' : '';
                $route = ($w['from'] !== '' ? ' from ' . $w['from'] : '') . ($w['place'] !== '' ? ' to ' . $w['place'] : '');
                return ['map' => $road !== '', 'reply' => ($items && $w['order'] === 'cheapest' ? 'The cheapest seat' . $route . $when . ' is ' . rtrim(str_replace(' a seat', '', $items[0]['price'])) . '.' : ($items && str_starts_with($items[0]['url'], 'whats-on') ? 'These coaches run' . $route . '. You book with them by phone, and fares can change, so check when you ring.' : ($items ? 'These leave next' . $route . $when . ' and still have ' . ($people > 1 ? $people . ' seats' : 'seats') . '.' : 'I cannot see any seats' . $route . $when . '. More are added closer to the day, or you can hire a car.'))) . $road, 'items' => $items, 'links' => [['All buses', 'bus-tickets.php'], ['Shared taxis', 'mbanda/index.php']], 'ask' => $w['place'] !== '' ? ['Where can I stay in ' . $w['place'] . '?', 'What is on in ' . $w['place'] . '?'] : ['Buses from Lilongwe to Blantyre']];
            case 'car': return ['reply' => 'You can hire a car by the day, or book a driver to meet you at the airport. Our office confirms before you pay.', 'items' => [], 'links' => [['Hire a car', 'car-rental.php'], ['Airport driver', 'airport-transfer.php']], 'ask' => ['Buses from Lilongwe to Blantyre']];
            case 'drink': return ['reply' => 'Our own shop sells beer, wine and spirits to adults, delivered or collected.', 'items' => [], 'links' => [['Open the drinks shop', 'shop.php']], 'ask' => ['What is on this weekend?']];
        }
        if ($w['place'] !== '') {
            $items = array_slice(array_merge(array_slice(self::listings('event', $w), 0, 2), array_slice(self::listings('accommodation', $w), 0, 2), array_slice(self::listings('tour', $w), 0, 2)), 0, 5);
            $spot = uthenga_guide_place($w['place']);
            $about = $spot ? $spot['about'] . ' ' . $spot['do'] : (current(array_filter(uthenga_malawi_districts(), static fn(array $d): bool => $d['district'] === $w['place']))['summary'] ?? '');
            return ['reply' => trim($about . ($items ? ' Here is what I found there.' : ' Nothing there is on sale on Uthenga yet.')), 'items' => $items, 'links' => [...(($page = uthenga_place_named($w['place'])) ? [['Photo and more about ' . UTHENGA_PLACES[$page]['n'], uthenga_place_url($page)]] : []), ['Plan a trip to ' . $w['place'], $plan]], 'ask' => ['Where can I stay in ' . $w['place'] . '?', 'Buses to ' . ($spot['district'] ?? '' ?: $w['place'])]];
        }
        // Only a day or a budget: show what fits it.
        if ($w['start'] !== '' || $w['budget']) {
            $items = array_slice(array_merge(array_slice(self::listings('event', $w), 0, 4), array_slice(self::listings('tour', $w), 0, 1), $w['budget'] ? array_slice(self::listings('accommodation', $w), 0, 1) : []), 0, 6);
            if ($items) return ['reply' => 'This is what I would look at' . $when . ($w['budget'] ? ' with ' . formatMWK($w['budget']) : '') . '.', 'items' => $items, 'links' => [['See all events', 'events.php'], ['Plan a trip', $plan]], 'ask' => ['Only gospel events', 'Cheapest place to stay']];
        }
        return ['missed' => true, 'reply' => 'I did not catch that, and I would rather not guess. Our team sees questions I miss, so I can learn. I can find events, places to stay, buses, taxis, tours and drinks, and tell you about places in Malawi.', 'items' => [], 'links' => [], 'ask' => ['What is on this month?', 'Best beaches in Malawi', 'Price of Malawi Gin']];
    }

    private static function listings(string $type, array $w): array
    {
        $found = [];
        $place = $w['place'] === 'Lake Malawi' ? '' : $w['place'];
        if (isset(UTHENGA_GUIDE[$place]) && UTHENGA_GUIDE[$place][0] !== '') $place = dbCount('SELECT COUNT(*) FROM listings WHERE listing_type = ? AND is_active = 1 AND (location LIKE ? OR title LIKE ?)', [$type, "%$place%", "%$place%"]) ? $place : UTHENGA_GUIDE[$place][0];
        $lake = $w['place'] === 'Lake Malawi';
        $sql = 'SELECT * FROM listings WHERE listing_type = ? AND is_active = 1'; $with = [$type];
        if ($place !== '') { $sql .= ' AND (location LIKE ? OR title LIKE ?)'; array_push($with, "%$place%", "%$place%"); }
        if ($lake) $sql .= " AND location REGEXP 'Lake|Mangochi|Nkhata|Salima|Maclear|Likoma|Monkey'";
        foreach (dbQuery($sql . ' LIMIT 200', $with) as $l) {
            $meta = json_decode((string) $l['meta'], true) ?: [];
            $live = uthenga_places_left($l);
            $price = uthenga_from_price($l);
            $sort = $price;
            $about = (string) $l['location'];
            if ($place !== '' && !self::isIn($place, $l['location'] . ' ' . $l['title'])) continue;
            if ($type === 'accommodation' && ($w['has'] ?? '') !== '' && !preg_match(self::HAS[$w['has']], mb_strtolower(implode(', ', array_filter((array) ($meta['amenities'] ?? []), 'is_string')) . ' ' . $l['description']))) continue;
            if ($type === 'event') {
                $on = substr((string) ($meta['date'] ?? ''), 0, 10);
                if ($on < uthenga_malawi('Y-m-d') || ($w['start'] && ($on < $w['start'] || $on > $w['end']))) continue;
                $words = mb_strtolower($l['title'] . ' ' . ($meta['category'] ?? '') . ' ' . $l['description']);
                if (($w['mood'] ?? '') !== '' && !preg_match(['party' => '/party|lockdown|fest|dj|session|countdown|new year|music|concert/', 'gospel' => '/gospel|praise|worship/', 'sport' => '/sport|football|match|netball|derby|cup/', 'music' => '/music|concert|session|festival|gospel|dj|band|live/', 'comedy' => '/comed|laugh|seka/', 'food' => '/food|taste|cook/', 'business' => '/conference|summit|business|breakfast|network/'][$w['mood']], $words)) continue;
                $about = date('l j F', strtotime($on)) . ', ' . $about;
                $sort = $on;
            } elseif ($type === 'tour') {
                $days = array_filter(array_keys($live['items']), static fn(string $d): bool => $live['items'][$d] > 0 && (!$w['start'] || ($d >= $w['start'] && $d <= $w['end'])));
                if ($w['start'] && !$days) continue;
                if ($days) $about = 'Next on ' . date('j F', strtotime(min($days))) . ', ' . $about;
            }
            if (!empty($w['free']) && $price > 0) continue;
            if ($live['total'] < 1 || ($w['budget'] && $price > $w['budget'])) continue;
            $found[] = ['title' => (string) $l['title'], 'about' => $about, 'left' => uthenga_left_words($live['total'], $live['unit'], $live['when']), 'price' => $price > 0 ? formatMWK($price) . (['accommodation' => ' a night', 'tour' => ' a person'][$type] ?? '') : 'Free', 'image' => (string) $l['image'], 'url' => 'event-details.php?type=' . ($type === 'accommodation' ? 'property' : $type) . '&id=' . rawurlencode($l['id']), 'sort' => $sort, 'on' => $type === 'event' ? $sort : ''];
        }
        // What we list but do not sell counts too, and says so.
        if ($type === 'event') foreach (uthenga_whats_on(['dated' => true]) as $o) {
            $words = mb_strtolower($o['kind'] . ' ' . uthenga_whats_on_title($o) . ' ' . $o['about']);
            if ($w['start'] && (($o['ends_on'] ?? null ?: $o['starts_on']) < $w['start'] || $o['starts_on'] > $w['end'])) continue;
            if ($place !== '' && !self::isIn($place, $o['city'] . ' ' . $o['venue']) && !self::isIn($w['place'], $o['city'] . ' ' . $o['venue']) || $lake) continue;
            if (($w['mood'] ?? '') !== '' && !preg_match(['party' => '/party|lockdown|fest|dj|countdown|new year|music|concert/', 'gospel' => '/gospel/', 'sport' => '/football/', 'music' => '/music|gospel/', 'comedy' => '/comed/', 'food' => '/food|wine/', 'business' => '/conference|summit/'][$w['mood']], $words)) continue;
            if ($w['budget'] && ($o['price_from'] === null || $o['price_from'] > $w['budget'])) continue;
            if (!empty($w['free'])) continue; // we do not know what the door costs
            $found[] = ['title' => uthenga_whats_on_title($o), 'about' => uthenga_days_say($o['starts_on'], $o['ends_on'] ?? null) . ($o['starts_at'] ? ', ' . substr($o['starts_at'], 0, 5) : '') . ', ' . $o['venue'], 'left' => 'not sold on Uthenga', 'price' => $o['price_from'] !== null ? 'From ' . formatMWK((float) $o['price_from']) : 'Price not given', 'image' => '', 'url' => 'whats-on.php?id=' . rawurlencode($o['id']), 'sort' => $o['starts_on'], 'on' => $o['starts_on']];
        }
        // Cheapest first when that is what was asked. A price nobody gave cannot win.
        $order = $w['order'] ?? '';
        if ($order !== '') { $money = static fn(array $i): float => $i['price'] === 'Free' ? 0.0 : (float) (preg_replace('/\D/', '', $i['price']) ?: ($order === 'cheapest' ? PHP_INT_MAX : -1)); usort($found, static fn(array $a, array $b): int => $order === 'cheapest' ? $money($a) <=> $money($b) : $money($b) <=> $money($a)); }
        else usort($found, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);
        return array_map(static function (array $i): array { unset($i['sort']); return $i; }, $found);
    }

    /** Puts what is a short drive from the place first, and says how far each one is. */
    private static function nearest(array $items, string $place, bool &$far): array
    {
        $town = static function (string $p): string { $p = in_array($p, AMAI_TOWNS, true) ? $p : (string) (UTHENGA_GUIDE[$p][0] ?? ''); return in_array($p, AMAI_TOWNS, true) ? $p : ''; };
        $from = $town($place);
        if ($from === '') return $items;
        foreach ($items as &$i) { $to = $town(self::known(mb_strtolower($i['about']), self::places())); $i['km'] = $to === $from ? 1 : ($to !== '' ? amai_road($from, $to) : 0); if ($i['km'] > 1) { $i['about'] .= ', about ' . $i['km'] . ' km away'; $far = true; } }
        unset($i);
        usort($items, static fn(array $a, array $b): int => ($a['km'] ?: 9999) <=> ($b['km'] ?: 9999));
        return array_map(static function (array $i): array { unset($i['km']); return $i; }, $items);
    }

    /** A street named after a town is not in that town. */
    private static function isIn(string $place, string $where): bool
    {
        return preg_match('/\b' . preg_quote($place, '/') . '\b(?! (?:street|road|drive|avenue|crescent|way|close|rd|st|ave)\b)/i', $where) === 1;
    }

    /** "How far is Mzuzu from Lilongwe?" */
    private static function distance(string $t, array $memory): ?array
    {
        if (!empty($memory['town'])) $t = preg_replace('/\b(?:it|there|that place)\b/', mb_strtolower((string) $memory['town']), $t);
        if (!preg_match('/\b(how far|distance|how many (?:km|kilomet\w+)|how long (?:is|does|will)[a-z ]* (?:drive|journey|trip|take))\b/', $t)) return null;
        $towns = [];
        foreach (self::places() as $name => $place) if (preg_match('/\b' . preg_quote(mb_strtolower((string) $name), '/') . '\b/', $t, $m, PREG_OFFSET_CAPTURE)) {
            $town = in_array($place, AMAI_TOWNS, true) ? $place : (in_array(UTHENGA_GUIDE[$place][0] ?? '', AMAI_TOWNS, true) ? UTHENGA_GUIDE[$place][0] : '');
            if ($town !== '' && !in_array($town, array_column($towns, 0), true)) $towns[] = [$town, $m[0][1], $place];
            $t = str_replace($m[0][0], str_repeat('.', strlen($m[0][0])), $t);
        }
        usort($towns, static fn(array $a, array $b): int => $a[1] <=> $b[1]);
        if (count($towns) === 1 && $towns[0][0] !== 'Lilongwe') $towns = [['Lilongwe', 0, 'Lilongwe'], $towns[0]];
        if (count($towns) < 2) return ['reply' => 'Tell me both towns, like “How far is Mzuzu from Lilongwe?”', 'items' => [], 'links' => [], 'ask' => ['How far is Mzuzu from Lilongwe?'], 'help' => true];
        if ( !($km = amai_road($towns[0][0], $towns[1][0]))) return null;
        [$a, $b] = [$towns[0][0], $towns[1][0]];
        $near = array_filter([$towns[0], $towns[1]], static fn(array $x): bool => $x[0] !== $x[2]);
        return ['reply' => $a . ' to ' . $b . ' is about ' . number_format($km) . ' kilometres by road.' . ($near ? ' ' . current($near)[2] . ' is in ' . current($near)[0] . ' district, so allow a little more or less.' : '') . ' How long it takes depends on the road and the stops, so ask the bus company for the time.', 'items' => [], 'links' => [['Find a bus', 'bus-tickets.php?' . http_build_query(['from' => $a, 'to' => $b])]], 'ask' => ['Buses from ' . $a . ' to ' . $b, 'Where can I stay in ' . $b . '?'], 'help' => true];
    }

    public static function rides(array $w, int $people): array
    {
        // A company asked for by name: "AXA bus times".
        $by = static fn(string $company): bool => preg_match('/\b' . preg_quote(mb_strtolower((string) strtok($company, ' ')), '/') . '\b/', $w['text'] ?? '') === 1;
        $found = [];
        $fits = static fn(string $day): bool => !$w['start'] || ($day >= $w['start'] && $day <= $w['end']);
        try {
            if (UthengaTieFeatureFlags::enabled('bus_operations')) foreach ((new UthengaTieKernel())->busOperations->searchDepartures(['origin' => $w['from'], 'destination' => $w['place']])['departures'] as $d) {
                $at = uthenga_local_time((string) $d['departure_at'], 'Y-m-d H:i');
                $seats = array_sum(array_column($d['seat_classes'], 'remaining_seats'));
                if ($seats < $people || !$fits(substr($at, 0, 10))) continue;
                $only = ($only ?? false) || $by((string) $d['operator']);
                $found[] = ['title' => $d['origin'] . ' to ' . $d['destination'], 'about' => date('H:i, l j F', strtotime($at)) . ', ' . $d['operator'], 'by' => (string) $d['operator'], 'left' => uthenga_left_words($seats, 'seat'), 'price' => formatMWK((float) min(array_column($d['seat_classes'], 'price'))) . ' a seat', 'image' => '', 'at' => $at, 'url' => 'bus-tickets.php?' . http_build_query(['from' => $d['origin'], 'to' => $d['destination'], 'date' => substr($at, 0, 10), 'passengers' => $people])];
            }
        } catch (Throwable $error) { error_log('[Uthenga AI] ' . $error->getMessage()); }
        foreach (dbQuery("SELECT * FROM ride_sharing_trips WHERE status = 'open' AND departure_datetime > ? AND available_seats - booked_seats >= ? AND pickup_location LIKE ? AND destination LIKE ? ORDER BY departure_datetime LIMIT 10", [uthenga_malawi('Y-m-d H:i:s'), $people, '%' . $w['from'] . '%', '%' . $w['place'] . '%']) as $t) {
            if (!$fits(substr($t['departure_datetime'], 0, 10))) continue;
            $found[] = ['title' => $t['pickup_location'] . ' to ' . $t['destination'], 'about' => date('H:i, l j F', strtotime($t['departure_datetime'])) . ', shared taxi', 'left' => uthenga_left_words($t['available_seats'] - $t['booked_seats'], 'seat'), 'price' => formatMWK((float) $t['price_per_seat']) . ' a seat', 'image' => (string) ($t['image_url'] ?? ''), 'at' => substr($t['departure_datetime'], 0, 16), 'url' => 'mbanda/trip_detail.php?id=' . rawurlencode($t['id'])];
        }
        if (!empty($only)) $found = array_values(array_filter($found, static fn(array $f): bool => isset($f['by']) && $by($f['by'])));
        $fare = static fn(array $f): int => (int) preg_replace('/\D/', '', $f['price']);
        usort($found, ($w['order'] ?? '') === 'cheapest' ? static fn(array $a, array $b): int => $fare($a) <=> $fare($b) : static fn(array $a, array $b): int => $a['at'] <=> $b['at']);
        if (!empty($only)) return array_map(static function (array $i): array { unset($i['at'], $i['by']); return $i; }, array_slice($found, 0, 6));
        // Coaches sold by phone, with the fare the company publishes.
        require_once __DIR__ . '/coaches.php';
        if ($w['from'] !== '' || $w['place'] !== '') foreach (array_slice(uthenga_coach_fares((string) $w['from'], (string) $w['place']), 0, $found ? 3 : 6) as $n => $f) {
            $leaves = uthenga_coach_leaves($f['coach_id'], $f['town_from'], $f['town_to']);
            $found[] = ['title' => $f['town_from'] . ' to ' . $f['town_to'], 'about' => $f['company'] . ($leaves ? ', leaves at ' . $leaves : '') . '. Ring ' . ($f['office_phone'] ?: $f['phone']) . ' to book.', 'left' => 'book by phone', 'price' => formatMWK((float) $f['fare']) . ' a seat', 'image' => '', 'at' => '9' . $n, 'url' => 'whats-on.php?id=' . rawurlencode($f['coach_id'])];
        }
        if (!$found) foreach (uthenga_whats_on() as $o) if ($o['kind'] === 'bus' && ($w['place'] === '' || stripos($o['venue'] . ' ' . $o['about'], $w['place']) !== false) && ($w['from'] === '' || stripos($o['venue'] . ' ' . $o['about'], $w['from']) !== false)) $found[] = ['title' => $o['title'], 'about' => 'Not sold on Uthenga. Ring ' . $o['phone'] . ' for times and today\'s fare.', 'left' => '', 'price' => 'Ask for the fare', 'image' => '', 'at' => '9', 'url' => 'whats-on.php?id=' . rawurlencode($o['id'])];
        if (($w['order'] ?? '') === 'cheapest') usort($found, static fn(array $a, array $b): int => ($fare($a) ?: PHP_INT_MAX) <=> ($fare($b) ?: PHP_INT_MAX));
        return array_map(static function (array $i): array { unset($i['at'], $i['by']); return $i; }, array_slice($found, 0, 6));
    }

    /** Says the same thing more warmly. Anything that goes wrong leaves the plain answer in place. */
    public static function word(string $question, array $answer): string
    {
        $key = (string) uthenga_env('GEMINI_API_KEY', '');
        if ($key === '' || !function_exists('curl_init')) return $answer['reply'];
        $facts = json_encode(['answer' => $answer['reply'], 'found' => array_map(static fn(array $i): array => array_diff_key($i, ['image' => 1, 'url' => 1]), $answer['items'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ask = curl_init(rtrim((string) uthenga_env('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/') . '/models/' . rawurlencode((string) uthenga_env('GEMINI_MODEL', 'gemini-flash-latest')) . ':generateContent');
        curl_setopt_array($ask, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key], CURLOPT_POSTFIELDS => json_encode([
            'system_instruction' => ['parts' => [['text' => 'You are Uthenga AI, a friendly travel helper on a Malawian booking site. Reply in one to three short, plain sentences, in the language of the question. Use only the facts given. Never add a place, price, number, date or promise that is not in them. The items are shown under your words, so do not list them. No emoji, no markdown.']]],
            'contents' => [['role' => 'user', 'parts' => [['text' => "Question: $question\nFacts: $facts"]]]], 'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 300],
        ])]);
        $raw = curl_exec($ask);
        $status = curl_getinfo($ask, CURLINFO_HTTP_CODE);
        curl_close($ask);
        $said = $status === 200 ? trim((string) (json_decode((string) $raw, true)['candidates'][0]['content']['parts'][0]['text'] ?? '')) : '';
        if ($said === '') { error_log('[Uthenga AI] Gemini answered ' . $status); return $answer['reply']; }
        return self::honest($said, $question . ' ' . $facts) ? mb_substr($said, 0, 700) : $answer['reply'];
    }

    /** Every figure in the wording must be in what was looked up. One that is not means it was made up. */
    public static function honest(string $said, string $facts): bool
    {
        $figures = static fn(string $t): array => array_map(static fn(string $n): string => ltrim(preg_replace('/\D/', '', $n), '0'), preg_match_all('/\d[\d,. ]*\d|\d/', $t, $m) ? $m[0] : []);
        $known = $figures($facts);
        foreach ($figures($said) as $n) if ($n !== '' && !in_array($n, $known, true)) { error_log('[Uthenga AI] Dropped wording with a figure nobody looked up.'); return false; }
        return true;
    }

    /** Things whose whole name is in the question. */
    private static function titled(string $t): array
    {
        $any = ['place' => '', 'start' => '', 'end' => '', 'budget' => 0, 'mood' => ''];
        return array_slice(array_values(array_filter(array_merge(self::listings('accommodation', $any), self::listings('tour', $any), self::listings('event', $any)), static fn(array $i): bool => mb_strlen($i['title']) > 5 && preg_match('/\b' . preg_quote(preg_replace('/ (?:19|20)\d\d$/', '', mb_strtolower($i['title'])), '/') . '\b/u', $t) === 1)), 0, 6);
    }

    /** Events, stays and tours whose name shares its unusual words with the question. */
    private static function named(string $t): array
    {
        $common = ['the', 'and', 'for', 'with', 'music', 'concert', 'show', 'festival', 'gospel', 'football', 'events', 'event', 'tour', 'tours', 'united', 'malawi', 'year', 'end', 'live', 'lake', 'park', 'game', 'city', 'night', 'food', 'weekend', 'this', 'blantyre', 'lilongwe', 'mzuzu', 'zomba', 'tickets', 'ticket', 'price', 'what', 'when', 'how', 'much', 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'next', 'east', 'north', 'south', 'district', 'central', 'left', 'sold', 'out', 'many', 'are', 'there', 'capital', 'who', 'where', 'you', 'can', 'does', 'have', 'tell', 'about', 'want', 'like', 'some', 'any', 'good', 'best', 'from'];
        $asked = array_diff(array_filter(preg_split('/[^a-z0-9]+/', $t), static fn(string $x): bool => strlen($x) > 2), $common);
        if (!$asked) return [];
        $any = ['place' => '', 'start' => '', 'end' => '', 'budget' => 0, 'mood' => ''];
        $hits = [];
        foreach (array_merge(self::listings('event', $any), self::listings('tour', $any), self::listings('accommodation', $any)) as $i) {
            // A word in the name says more than one in the address, and one word of an address alone says nothing.
            $score = 2 * count(array_intersect($asked, $name = preg_split('/[^a-z0-9]+/', mb_strtolower($i['title'])))) + count(array_diff(array_intersect($asked, preg_split('/[^a-z0-9]+/', mb_strtolower($i['about']))), $name));
            if ($score > 1) $hits[] = [$score, $i];
        }
        if (!$hits) return [];
        $top = max(array_column($hits, 0));
        return array_slice(array_column(array_filter($hits, static fn(array $h): bool => $h[0] === $top), 1), 0, 6);
    }

    /** Drinks in the shop that the question names, by brand first and then by kind. */
    private static function drinks(string $t, int $budget, bool $browse, string $order = ''): array
    {
        if (!uthenga_table_exists('shop_products')) return [];
        $rows = dbQuery("SELECT p.name, p.slug, p.price, p.stock_quantity, p.unit_label, c.name AS category FROM shop_products p LEFT JOIN shop_categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL AND p.status = 'active' ORDER BY p.is_featured DESC, p.name");
        $dull = ['water', 'juice', 'beer', 'wine', 'sweet', 'dry', 'original', 'orange', 'red', 'gold', 'fruit', 'pack', 'green', 'special', 'malawi', 'premier', 'street', 'black', 'label', 'soda'];
        $kinds = ['beer' => 'beer', 'wine' => 'wine', 'spirit' => 'spirit|whisky|whiskey|gin|vodka|rum|brandy|liquor', 'cider' => 'cider', 'soft' => 'soda|soft drink|fanta|coke|sprite|sobo', 'water' => 'water', 'juice' => 'juice', 'energy' => 'energy'];
        // Whisky, gin or rum is asked for by what it is, not by the shelf it stands on.
        $sort = null; foreach (self::DRINKS as [$words, $bottle]) if (preg_match('/\b(?:' . $words . ')\b/', $t)) $sort = $bottle;
        $named = $ofKind = [];
        foreach ($rows as $r) {
            if ($r['stock_quantity'] < 1 || ($budget && $r['price'] > $budget)) continue;
            $name = mb_strtolower($r['name']);
            $score = 0;
            foreach (preg_split('/[^a-z0-9\']+/', $name) as $word) if (strlen($word) > 2 && !preg_match('/\d/', $word) && preg_match('/\b' . preg_quote($word, '/') . '\b/', $t)) $score += in_array($word, $dull, true) ? 1 : 3;
            if ($sort && !preg_match($sort, $name)) continue;
            $item = ['cost' => (float) $r['price'], 'title' => $r['name'], 'about' => (string) $r['category'], 'left' => $r['stock_quantity'] . ' left', 'price' => formatMWK((float) $r['price']), 'image' => '', 'url' => 'shop.php?product=' . rawurlencode((string) $r['slug'])];
            if ($score >= 3) $named[] = [$score, $item];
            elseif ($sort) $ofKind[] = $item;
            elseif ($browse) foreach ($kinds as $key => $words) if (preg_match('/\b(' . $words . ')s?\b/', $t) && stripos((string) $r['category'], $key) !== false) { $ofKind[] = $item; break; }
        }
        if ($named) { usort($named, static fn(array $a, array $b): int => $b[0] <=> $a[0]); $top = $named[0][0]; $ofKind = array_column(array_filter($named, static fn(array $n): bool => $n[0] === $top), 1); }
        if ($order !== '') usort($ofKind, static fn(array $a, array $b): int => $order === 'cheapest' ? $a['cost'] <=> $b['cost'] : $b['cost'] <=> $a['cost']);
        return array_map(static function (array $i): array { unset($i['cost']); return $i; }, array_slice($ofKind, 0, 6));
    }

    /** Searches the web through Gemini. No source, no answer. */
    private static function web(string $question): ?array
    {
        $key = (string) uthenga_env('GEMINI_API_KEY', '');
        if ($key === '' || !function_exists('curl_init')) return null;
        $ask = curl_init(rtrim((string) uthenga_env('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/') . '/models/' . rawurlencode((string) uthenga_env('GEMINI_MODEL', 'gemini-flash-latest')) . ':generateContent');
        curl_setopt_array($ask, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key], CURLOPT_POSTFIELDS => json_encode([
            'system_instruction' => ['parts' => [['text' => 'You are Uthenga AI, a travel helper for Malawi. Today is ' . uthenga_malawi('j F Y') . '. Search the web and answer about Malawi in two to four short plain sentences, in the language of the question. State only what the pages you found say, with how recent a price is. If they do not answer it, say you could not find it. No markdown, no emoji.']]],
            'contents' => [['role' => 'user', 'parts' => [['text' => mb_substr($question, 0, 400)]]]], 'tools' => [['google_search' => new stdClass()]], 'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 500],
        ])]);
        $raw = curl_exec($ask);
        $status = curl_getinfo($ask, CURLINFO_HTTP_CODE);
        curl_close($ask);
        $found = $status === 200 ? (json_decode((string) $raw, true)['candidates'][0] ?? []) : [];
        $said = trim(implode('', array_column($found['content']['parts'] ?? [], 'text')));
        $links = [];
        foreach ($found['groundingMetadata']['groundingChunks'] ?? [] as $c) if (preg_match('~^https://~', (string) ($c['web']['uri'] ?? ''))) $links[$c['web']['title'] ?? 'Source'] = [mb_substr((string) ($c['web']['title'] ?? 'Source'), 0, 40), $c['web']['uri']];
        if ($said === '' || !$links) { if ($status !== 200) error_log('[Uthenga AI] Web search answered ' . $status); return null; }
        return ['reply' => mb_substr($said, 0, 900), 'items' => [], 'links' => array_slice(array_values($links), 0, 3), 'ask' => ['What is on this weekend?'], 'web' => true];
    }
}
