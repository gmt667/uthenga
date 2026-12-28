<?php
/**
 * Amai answers from what is on sale right now. She works out what is being
 * asked for (a kind of thing, a place, dates, people, a budget), searches the
 * live listings and says what she found. With a Gemini key the wording is
 * warmer, but the things she shows always come from the search.
 */
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/availability.php';
require_once __DIR__ . '/payment_engine.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/malawi_locations.php';

final class UthengaAmai
{
    private const KINDS = [
        'plan' => '/\b(plan|trip|itinerary|weekend in|holiday|vacation|visit)\b/', 'stay' => '/\b(hotels?|lodges?|hostels?|stay|rooms?|sleep|accommodations?|guest ?houses?|cottages?|beds?)\b/',
        'event' => '/\b(events?|concerts?|festivals?|gospel|music|shows?|football|sports?|match|matches|happening|going on|what.?s on|(?:is|are) on|tonight|gigs?|comedy|conference)\b/', 'tour' => '/\b(tours?|safaris?|hik(?:e|es|ing)|snorkel\w*|guided|wildlife|boat|dhow|see and do|things to do|attractions?)\b/',
        'ride' => '/\b(bus(?:es)?|coach(?:es)?|taxis?|rides?|transport|travel from|get to|go to|from \w+ to)\b/', 'car' => '/\b(car hire|hire a car|rent(?:al)?|car rental|airport|driver)\b/', 'drink' => '/\b(drinks?|beers?|wines?|whisk(?:e)?y|gin|spirits?|liquor|carlsberg|shop)\b/',
    ];

    private const MOODS = ['gospel' => '/\b(gospel|praise|worship|church)\b/', 'sport' => '/\b(football|sports?|match(?:es)?|netball|derby)\b/', 'music' => '/\b(music|concerts?|gigs?|bands?|dj)\b/', 'comedy' => '/\bcomed(?:y|ian)\b/', 'food' => '/\bfood\b/', 'business' => '/\b(conference|business|summit|networking)\b/'];

    /** @return array{reply:string,items:array,links:array,ask:array} */
    public static function answer(string $message, array &$memory): array
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/', ' ', $message)));
        $want = self::understand($text, $memory);
        $memory = array_intersect_key($want, array_flip(['kind', 'place', 'from', 'people', 'budget', 'nights', 'start', 'end']));
        if ($text === '' || preg_match('/^(hi|hie|hello|hey|muli bwanji|moni|good (morning|afternoon|evening))\b[ !.,a-z]{0,20}$/', $text)) {
            return ['reply' => 'Moni! Tell me where you want to go or what you feel like doing, and I will look at what is on sale.', 'items' => [], 'links' => [], 'ask' => ['What is on this month?', 'A room in Mangochi for two', 'Buses from Lilongwe to Blantyre']];
        }
        if (preg_match('/\b(thanks|thank you|zikomo)\b/', $text)) return ['reply' => 'You are welcome. Travel well.', 'items' => [], 'links' => [], 'ask' => ['Plan a weekend in Zomba']];
        if (preg_match('/\b(refund|cancel|lost|ticket (?:not|did)|paid|complain|support|help desk|my booking)\b/', $text)) return ['reply' => 'Your bookings and tickets are under your account, and you can cancel there too. If something went wrong with a payment, our team will sort it out.', 'items' => [], 'links' => [['My tickets', 'dashboard.php'], ['Ask our team', 'support.php?tab=new']], 'ask' => []];
        // A place we have never heard of is said out loud, not quietly ignored.
        $strange = $want['place'] === '' && preg_match('/\b(?:in|to|at|around|near) ([A-Z][a-z]{3,}(?: [A-Z][a-z]+)?)/', $message, $m) && !preg_match('/^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec|Mon|Tue|Wed|Thu|Fri|Sat|Sun|Malawi)/', $m[1]) ? $m[1] : '';
        $found = self::search($want);
        if ($strange !== '') $found['reply'] = 'I do not know a place called ' . $strange . ' in Malawi.' . ($found['items'] ? ' This is what I have elsewhere.' : ' Try a town or district.');
        return $found;
    }

    private static function understand(string $t, array $memory): array
    {
        $want = ['kind' => '', 'place' => '', 'from' => '', 'people' => 0, 'budget' => 0, 'nights' => 0, 'start' => '', 'end' => '', 'mood' => ''];
        foreach (self::KINDS as $kind => $words) if (preg_match($words, $t)) { $want['kind'] = $kind; if ($kind !== 'plan') break; }
        $places = self::places();
        if (preg_match('/\bfrom ([a-z ]+?) to ([a-z ]+?)(?:$|[ ,.?!](?:on|for|with|this|next|tomorrow|today|in)\b|[,.?!])/', $t, $m)) { $want['from'] = self::known($m[1], $places); $want['place'] = self::known($m[2], $places); $want['kind'] = 'ride'; }
        if ($want['place'] === '') $want['place'] = self::known($t, $places);
        if (preg_match('/\b(\d{1,2}|one|two|three|four|five|six) (?:people|persons?|adults?|guests?|friends|of us)\b/', $t, $m) || preg_match('/\bfor (\d{1,2}|two|three|four|five|six)\b(?! (?:nights?|days?|k\b|,))/', $t, $m)) $want['people'] = self::number($m[1]);
        if (preg_match('/\b(\d{1,2}|one|two|three|four|five|a week) ?(nights?|days?)\b/', $t, $m)) $want['nights'] = max(1, self::number($m[1]) - ($m[2][0] === 'd' ? 1 : 0));
        if (preg_match('/(?:under|below|less than|budget(?: of)?|max(?:imum)?|up to|mk|mwk|k)\s*(?:mk|mwk|k)?\s*([\d][\d, ]{2,})\s*(k\b)?/', $t, $m)) $want['budget'] = (int) preg_replace('/\D/', '', $m[1]) * (!empty($m[2]) ? 1000 : 1);
        elseif (preg_match('/\b(\d{2,4}) ?k\b/', $t, $m)) $want['budget'] = (int) $m[1] * 1000;
        [$want['start'], $want['end']] = self::dates($t);
        foreach (self::MOODS as $mood => $words) if (preg_match($words, $t)) $want['mood'] = $mood;
        // "And hotels?" carries on from the last question. So does "tomorrow" or "in Zomba" on its own.
        $carries = preg_match('/^(and|what about|how about|ok|also|any)\b/', $t) || preg_match('/\b(there|that place)\b/', $t);
        if ($carries) foreach (['place', 'from', 'people', 'budget', 'nights', 'start', 'end', 'kind'] as $k) if (!$want[$k] && !empty($memory[$k])) $want[$k] = $memory[$k];
        if ($want['kind'] === '' && !empty($memory['kind']) && str_word_count($t) <= 3 && ($want['place'] || $want['start'] || $want['budget'])) $want['kind'] = $memory['kind'];
        return $want;
    }

    private static function number(string $w): int { return ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'a week' => 7][$w] ?? (int) $w; }

    private static function places(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $all = ['Cape Maclear' => 'Cape Maclear', 'Lake Malawi' => 'Lake Malawi', 'the lake' => 'Lake Malawi', 'Mzuzu' => 'Mzuzu', 'Nyika' => 'Nyika', 'Likoma' => 'Likoma'];
        foreach (uthenga_malawi_districts() as $d) foreach ([$d['district'], $d['city'], ...($d['aliases'] ?? [])] as $name) if (strlen((string) $name) > 3) $all[$name] = $d['district'];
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
        if (preg_match('/\bweekend\b/', $t)) { $sat = in_array(uthenga_malawi('N'), ['6', '7'], true) && !str_contains($t, 'next') ? $d('today') : $d('next saturday'); return [$sat, date('Y-m-d', strtotime('sunday', strtotime($sat)))]; }
        if (preg_match('/\bthis week\b/', $t)) return [$d('today'), $d('sunday this week')];
        if (preg_match('/\bnext week\b/', $t)) return [$d('monday next week'), $d('sunday next week')];
        if (preg_match('/\bthis month\b/', $t)) return [$d('today'), $d('last day of this month')];
        if (preg_match('/\bnext month\b/', $t)) return [$d('first day of next month'), $d('last day of next month')];
        $months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
        if (preg_match("/\b(\d{1,2})(?:st|nd|rd|th)? (?:of )?($months)\b/", $t, $m) && ($at = strtotime($m[1] . ' ' . substr($m[2], 0, 3) . ' ' . uthenga_malawi('Y')))) { $day = date('Y-m-d', $at); if ($day < $d('today')) $day = date('Y-m-d', strtotime($day . ' +1 year')); return [$day, $day]; }
        if (preg_match("/\bin ($months)\b/", $t, $m)) { $first = date('Y-m-01', strtotime('1 ' . substr($m[1], 0, 3) . ' ' . uthenga_malawi('Y'))); if (date('Y-m-t', strtotime($first)) < $d('today')) $first = date('Y-m-d', strtotime($first . ' +1 year')); return [max($first, $d('today')), date('Y-m-t', strtotime($first))]; }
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
                $under = $w['budget'] ? ' for ' . formatMWK($w['budget']) . ' or less' : '';
                if ($items) { $n = count($items); $reply = 'I found ' . $n . ' ' . ($w['mood'] !== '' && $w['kind'] === 'event' ? $w['mood'] . ' ' : '') . $noun[$n === 1 ? 0 : 1] . $in . $when . $under . '.' . ($w['kind'] === 'stay' ? ' Prices are for one night.' : ''); }
                else {
                    $items = array_slice(self::listings($type, ['start' => '', 'end' => '', 'budget' => 0, 'mood' => ''] + $w) ?: self::listings($type, ['place' => '', 'budget' => 0, 'mood' => ''] + $w), 0, 4);
                    $reply = 'Nothing is on sale' . $in . $when . $under . '.' . ($items ? ' These are the closest I can find.' : '');
                }
                return ['reply' => $reply, 'items' => array_slice($items, 0, 6), 'links' => [['See all ' . $noun[1], $page]], 'ask' => array_slice(array_filter([$w['kind'] !== 'stay' ? 'Where can I stay in ' . $near . '?' : null, $w['kind'] !== 'event' ? 'What is on in ' . $near . '?' : null, 'Buses to ' . $near, 'Plan a trip to ' . $near]), 0, 3)];
            case 'ride':
                $items = self::rides($w, $people);
                $route = ($w['from'] !== '' ? ' from ' . $w['from'] : '') . ($w['place'] !== '' ? ' to ' . $w['place'] : '');
                return ['reply' => $items ? 'These leave next' . $route . $when . ' and still have ' . ($people > 1 ? $people . ' seats' : 'seats') . '.' : 'I cannot see any seats' . $route . $when . '. More are added closer to the day, or you can hire a car.', 'items' => $items, 'links' => [['All buses', 'bus-tickets.php'], ['Shared taxis', 'mbanda/index.php']], 'ask' => $w['place'] !== '' ? ['Where can I stay in ' . $w['place'] . '?', 'What is on in ' . $w['place'] . '?'] : ['Buses from Lilongwe to Blantyre']];
            case 'car': return ['reply' => 'You can hire a car by the day, or book a driver to meet you at the airport. Our office confirms before you pay.', 'items' => [], 'links' => [['Hire a car', 'car-rental.php'], ['Airport driver', 'airport-transfer.php']], 'ask' => ['Buses from Lilongwe to Blantyre']];
            case 'drink': return ['reply' => 'Our own shop sells beer, wine and spirits to adults, delivered or collected.', 'items' => [], 'links' => [['Open the drinks shop', 'shop.php']], 'ask' => ['What is on this weekend?']];
        }
        if ($w['place'] !== '') {
            $items = array_slice(array_merge(array_slice(self::listings('event', $w), 0, 2), array_slice(self::listings('accommodation', $w), 0, 2), array_slice(self::listings('tour', $w), 0, 2)), 0, 5);
            $about = current(array_filter(uthenga_malawi_districts(), static fn(array $d): bool => $d['district'] === $w['place']))['summary'] ?? '';
            return ['reply' => trim($about . ($items ? ' Here is what you can book there.' : ' Nothing there is on sale yet.')), 'items' => $items, 'links' => [['Plan a trip to ' . $w['place'], $plan]], 'ask' => ['Where can I stay in ' . $w['place'] . '?', 'Buses to ' . $w['place']]];
        }
        return ['reply' => 'I can find events, places to stay, buses, taxis and tours in Malawi. Tell me a place, a date, or what you enjoy.', 'items' => [], 'links' => [], 'ask' => ['What is on this month?', 'A lodge by the lake under 150,000', 'Plan 3 days in Mangochi for two']];
    }

    private static function listings(string $type, array $w): array
    {
        $found = [];
        $place = $w['place'] === 'Lake Malawi' ? '' : $w['place'];
        $lake = $w['place'] === 'Lake Malawi';
        foreach (dbQuery("SELECT * FROM listings WHERE listing_type = ? AND is_active = 1 AND (? = '' OR location LIKE ? OR title LIKE ?) AND (? = 0 OR location REGEXP 'Lake|Mangochi|Nkhata|Salima|Maclear|Likoma|Monkey') LIMIT 120", [$type, $place, "%$place%", "%$place%", $lake ? 1 : 0]) as $l) {
            $meta = json_decode((string) $l['meta'], true) ?: [];
            $live = uthenga_places_left($l);
            $price = uthenga_from_price($l);
            $sort = $price;
            $about = (string) $l['location'];
            if ($type === 'event') {
                $on = substr((string) ($meta['date'] ?? ''), 0, 10);
                if ($on < uthenga_malawi('Y-m-d') || ($w['start'] && ($on < $w['start'] || $on > $w['end']))) continue;
                $words = mb_strtolower($l['title'] . ' ' . ($meta['category'] ?? '') . ' ' . $l['description']);
                if (($w['mood'] ?? '') !== '' && !preg_match(['gospel' => '/gospel|praise|worship/', 'sport' => '/sport|football|match|netball|derby|cup/', 'music' => '/music|concert|session|festival|gospel|dj|band|live/', 'comedy' => '/comed|laugh|seka/', 'food' => '/food|taste|cook/', 'business' => '/conference|summit|business|breakfast|network/'][$w['mood']], $words)) continue;
                $about = date('l j F', strtotime($on)) . ', ' . $about;
                $sort = $on;
            } elseif ($type === 'tour') {
                $days = array_filter(array_keys($live['items']), static fn(string $d): bool => $live['items'][$d] > 0 && (!$w['start'] || ($d >= $w['start'] && $d <= $w['end'])));
                if ($w['start'] && !$days) continue;
                if ($days) $about = 'Next on ' . date('j F', strtotime(min($days))) . ', ' . $about;
            }
            if ($live['total'] < 1 || ($w['budget'] && $price > $w['budget'])) continue;
            $found[] = ['title' => (string) $l['title'], 'about' => $about, 'left' => uthenga_left_words($live['total'], $live['unit'], $live['when']), 'price' => $price > 0 ? formatMWK($price) . (['accommodation' => ' a night', 'tour' => ' a person'][$type] ?? '') : 'Free', 'image' => (string) $l['image'], 'url' => 'event-details.php?type=' . ($type === 'accommodation' ? 'property' : $type) . '&id=' . rawurlencode($l['id']), 'sort' => $sort];
        }
        usort($found, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);
        return array_map(static function (array $i): array { unset($i['sort']); return $i; }, $found);
    }

    private static function rides(array $w, int $people): array
    {
        $found = [];
        $fits = static fn(string $day): bool => !$w['start'] || ($day >= $w['start'] && $day <= $w['end']);
        try {
            if (UthengaTieFeatureFlags::enabled('bus_operations')) foreach ((new UthengaTieKernel())->busOperations->searchDepartures(['origin' => $w['from'], 'destination' => $w['place']])['departures'] as $d) {
                $at = uthenga_local_time((string) $d['departure_at'], 'Y-m-d H:i');
                $seats = array_sum(array_column($d['seat_classes'], 'remaining_seats'));
                if ($seats < $people || !$fits(substr($at, 0, 10))) continue;
                $found[] = ['title' => $d['origin'] . ' to ' . $d['destination'], 'about' => date('H:i, l j F', strtotime($at)) . ', ' . $d['operator'], 'left' => uthenga_left_words($seats, 'seat'), 'price' => formatMWK((float) min(array_column($d['seat_classes'], 'price'))) . ' a seat', 'image' => '', 'at' => $at, 'url' => 'bus-tickets.php?' . http_build_query(['from' => $d['origin'], 'to' => $d['destination'], 'date' => substr($at, 0, 10), 'passengers' => $people])];
            }
        } catch (Throwable $error) { error_log('[Amai] ' . $error->getMessage()); }
        foreach (dbQuery("SELECT * FROM ride_sharing_trips WHERE status = 'open' AND departure_datetime > ? AND available_seats - booked_seats >= ? AND pickup_location LIKE ? AND destination LIKE ? ORDER BY departure_datetime LIMIT 10", [uthenga_malawi('Y-m-d H:i:s'), $people, '%' . $w['from'] . '%', '%' . $w['place'] . '%']) as $t) {
            if (!$fits(substr($t['departure_datetime'], 0, 10))) continue;
            $found[] = ['title' => $t['pickup_location'] . ' to ' . $t['destination'], 'about' => date('H:i, l j F', strtotime($t['departure_datetime'])) . ', shared taxi', 'left' => uthenga_left_words($t['available_seats'] - $t['booked_seats'], 'seat'), 'price' => formatMWK((float) $t['price_per_seat']) . ' a seat', 'image' => (string) ($t['image_url'] ?? ''), 'at' => substr($t['departure_datetime'], 0, 16), 'url' => 'mbanda/trip_detail.php?id=' . rawurlencode($t['id'])];
        }
        usort($found, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);
        return array_map(static function (array $i): array { unset($i['at']); return $i; }, array_slice($found, 0, 6));
    }

    /** Says the same thing more warmly. Anything that goes wrong leaves the plain answer in place. */
    public static function word(string $question, array $answer): string
    {
        $key = (string) uthenga_env('GEMINI_API_KEY', '');
        if ($key === '' || !function_exists('curl_init')) return $answer['reply'];
        $facts = json_encode(['answer' => $answer['reply'], 'found' => array_map(static fn(array $i): array => array_diff_key($i, ['image' => 1, 'url' => 1]), $answer['items'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ask = curl_init(rtrim((string) uthenga_env('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/') . '/models/' . rawurlencode((string) uthenga_env('GEMINI_MODEL', 'gemini-flash-latest')) . ':generateContent');
        curl_setopt_array($ask, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key], CURLOPT_POSTFIELDS => json_encode([
            'system_instruction' => ['parts' => [['text' => 'You are Amai, a friendly travel helper on a Malawian booking site. Reply in one to three short, plain sentences, in the language of the question. Use only the facts given. Never add a place, price, date or promise that is not in them. The items are shown under your words, so do not list them. No emoji, no markdown.']]],
            'contents' => [['role' => 'user', 'parts' => [['text' => "Question: $question\nFacts: $facts"]]]], 'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 300],
        ])]);
        $raw = curl_exec($ask);
        $status = curl_getinfo($ask, CURLINFO_HTTP_CODE);
        curl_close($ask);
        $said = $status === 200 ? trim((string) (json_decode((string) $raw, true)['candidates'][0]['content']['parts'][0]['text'] ?? '')) : '';
        if ($said === '') { error_log('[Amai] Gemini answered ' . $status); return $answer['reply']; }
        return mb_substr($said, 0, 700);
    }
}
