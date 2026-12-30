<?php
/** Uthenga AI understands plain questions and only ever shows things that are on sale. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../db.php';
require __DIR__ . '/../includes/amai.php';
$fails = 0;
$ok = static function (string $what, bool $good) use (&$fails): void { echo ($good ? 'PASS ' : 'FAIL ') . $what . "\n"; $fails += $good ? 0 : 1; };
$ask = static function (string $q, array &$m = []): array { return UthengaAmai::answer($q, $m); };
$m = [];
$a = $ask('A lodge in Mangochi for two under 200k', $m);
$ok('kind, place, people and budget are read', [$m['kind'], $m['place'], $m['people'], $m['budget']] === ['stay', 'Mangochi', 2, 200000]);
$ask('and in Zomba?', $m);
$ok('a follow-up keeps the rest', [$m['kind'], $m['place'], $m['budget']] === ['stay', 'Zomba', 200000]);
$m = [];
$ask('Buses from Lilongwe to Blantyre tomorrow', $m);
$ok('a route and a day are read', [$m['kind'], $m['from'], $m['place'], $m['start']] === ['ride', 'Lilongwe', 'Blantyre', uthenga_malawi('Y-m-d', 'tomorrow')]);
$m = [];
$ok('an unknown place is said out loud', str_contains($ask('Hotels in Paris', $m)['reply'], 'do not know a place called Paris'));
$live = array_column(dbQuery('SELECT id FROM listings WHERE is_active = 1'), 'id');
$all = [];
foreach (['events in january', 'hotels', 'tours', 'Tell me about Blantyre'] as $q) { $m = []; foreach ($ask($q, $m)['items'] as $i) if (!str_starts_with($i['url'], 'whats-on') && preg_match('/[?&]id=([^&]+)/', $i['url'], $id)) $all[] = rawurldecode($id[1]); }
$ok('everything shown is an active listing (' . count($all) . ')', array_diff($all, $live) === []);
$m = [];
$gin = dbQueryOne("SELECT price FROM shop_products WHERE sku = 'GIN-MW-750' AND status = 'active' AND stock_quantity > 0");
if ($gin) $ok('a drink is quoted at the shop price', in_array(formatMWK((float) $gin['price']), array_column($ask('how much is Malawi Gin?', $m)['items'], 'price'), true));
$m = [];
$ok('a place is described from the guide', str_contains($ask('Tell me about Mount Mulanje', $m)['reply'], '3,002'));
$m = [];
$ok('beaches bring beaches', in_array('Cape Maclear', array_column($ask('best beaches in Malawi', $m)['items'], 'title'), true));
$m = [];
$ok('what it cannot know is not guessed', getenv('GEMINI_API_KEY') || str_contains($ask('what is the entrance fee for Liwonde?', $m)['reply'], 'rather not guess'));
$ok('a made-up figure is caught', !UthengaAmai::honest('It costs MK 45,000.', 'Facts: MK 27,230') && UthengaAmai::honest('It costs MK 27,230.', 'Facts: MK 27,230'));
$m = [];
$fare = $ask('bus fare from Blantyre to Lilongwe', $m);
$listed = dbQueryOne("SELECT MIN(f.fare) AS fare FROM uthenga_coach_fares f INNER JOIN uthenga_whats_on w ON w.id = f.coach_id AND w.is_active = 1 WHERE f.town_from = 'Blantyre' AND f.town_to = 'Lilongwe'");
if (!empty($listed['fare'])) $ok('a coach fare is quoted from the fare list', in_array(formatMWK((float) $listed['fare']) . ' a seat', array_column($fare['items'], 'price'), true));
$m = [];
$ok('a team brings its own games', !array_filter($ask('when do bullets play', $m)['items'], static fn(array $i): bool => stripos($i['title'], 'bullets') === false));
$m = [];
$ok('nobody is told where a listing came from', !preg_match('/kwenda|geniyanga|business malawi/i', json_encode($ask('UMP awards tickets', $m))));
// Ways people really write, and what they ask most.
$say = static function (string $q) use ($ask): string { $m = []; return $ask($q, $m)['reply']; };
$ok('a misspelt town is put right, out loud', str_contains($say('hotels in lilogwe'), 'I took that to mean Lilongwe'));
$ok('an ordinary word is not turned into a town', amai_spell('is there limbo and salami at the party', ['Limbe' => 'Blantyre', 'Salima' => 'Salima'])[1] === '');
$m = []; $ask('basi yopita ku Mzuzu mawa', $m);
$ok('Chichewa is understood', [$m['kind'], $m['place'], $m['start']] === ['ride', 'Mzuzu', uthenga_malawi('Y-m-d', 'tomorrow')]);
$m = []; $ask('Buses from Lilongwe to Mzuzu', $m); $ask('tomorrow', $m);
$ok('"tomorrow" keeps the route', [$m['kind'], $m['from'], $m['place']] === ['ride', 'Lilongwe', 'Mzuzu']);
$m = []; $ask('bus to Karonga from Mzuzu', $m);
$ok('"to X from Y" is read the right way round', [$m['from'], $m['place']] === ['Mzuzu', 'Karonga']);
$m = []; $ask('is there a bus tonight to Mzuzu', $m);
$ok('a bus tonight is a bus, not an event', $m['kind'] === 'ride');
$ok('road distances', amai_road('Lilongwe', 'Blantyre') === 311 && amai_road('Blantyre', 'Lilongwe') === 311 && (uthenga_map_ready() || str_contains($say('how far is Mzuzu from Lilongwe'), '367')));
$rows = array_filter(AMAI_ROADS, static fn(array $r, int $i): bool => count($r) !== $i, ARRAY_FILTER_USE_BOTH);
$ok('the road table is whole', !$rows && count(AMAI_ROADS) === count(AMAI_TOWNS));
$m = []; $dear = array_map(static fn(array $i): int => (int) preg_replace('/\\D/', '', $i['price']), $ask('cheapest beer', $m)['items']); $up = $dear; sort($up);
$ok('cheapest comes first', $dear !== [] && $dear === $up);
$m = []; $ok('whisky does not bring gin', !array_filter($ask('whisky', $m)['items'], static fn(array $i): bool => stripos($i['title'], 'gin ') !== false));
$ok('how to pay matches whether online payment is on', str_contains($say('how do I pay?'), 'not switched on') === !uthenga_financial_callback_commit_allowed());
foreach (['I forgot my password' => 'I forgot my password', 'I did not get my code' => 'spam', 'how do I sell tickets on uthenga' => 'Register your business', 'where is my ticket' => 'My tickets', 'can I cancel and get my money back' => 'refund', 'how old must I be to buy beer' => '18', 'emergency' => '997', 'talk to a person' => SUPPORT_CONTACT['phone'], 'delete my account' => 'close your account'] as $q => $has) $ok('help: ' . $q, str_contains($say($q), $has));
$ok('someone in danger is answered with care, not with events', str_contains($say('I want to die'), 'I am sorry') && ($x = []) === [] && $ask('I want to die', $x)['items'] === []);
$ok('a street named after a town is not in the town', !array_filter(array_column(($y = []) === [] ? $ask('events in Zomba', $y)['items'] : [], 'about'), static fn(string $a): bool => str_contains($a, 'Zomba Street')));
$m = []; $a = $ask('zzxq florble wump', $m);
$ok('what it does not know is marked, so the office sees it', !empty($a['missed']));
$old = getSetting('ai_answers', '[]');
setSetting('ai_answers', json_encode([['ask' => "parking at the office\noffice car park", 'say' => 'QA parking answer.', 'link' => 'contact.php']]));
$ok('a taught answer is used, in other words too', $say('Is there any parking near your offices?') === 'QA parking answer.');
$ok('and it does not answer something else', $say('Hotels in Lilongwe with parking') !== 'QA parking answer.');
setSetting('ai_answers', $old);
// One listing, read from what its owner wrote.
$l = array_values(array_filter(amai_listing_all(), static fn(array $l): bool => $l['listing_type'] === 'event' && count(amai_listing_facts($l)['prices']) > 0 && count(amai_listing_named($l['title'])) === 1))[0] ?? null;
if ($l) {
    $f = amai_listing_facts($l); $m = []; $r = $ask('how much is ' . $l['title'], $m);
    $ok('a ticket is quoted at its own price', str_contains($r['reply'], $f['prices'][0]['price'] > 0 ? formatMWK($f['prices'][0]['price']) : 'free') && $m['about'] === $l['id']);
    $ok('its date is its own date', str_contains($say('when is ' . $l['title']), date('j F Y', strtotime($f['date']))));
    $was = dbCount('SELECT COUNT(*) FROM uthenga_listing_answers');
    dbExecute("DELETE FROM uthenga_listing_answers WHERE listing_id = ? AND question LIKE 'is there a helipad%'", [$l['id']]);
    $ok('what a business has not said is not made up', str_contains($say('is there a helipad at ' . $l['title'] . '?'), 'will not guess'));
    $ok('and the question goes to the business', dbCount("SELECT COUNT(*) FROM uthenga_listing_answers WHERE listing_id = ? AND vendor_id = ? AND question LIKE 'is there a helipad%'", [$l['id'], $l['vendor_id']]) === 1);
    dbExecute("UPDATE uthenga_listing_answers SET answer = 'Behind the stage.' WHERE listing_id = ? AND question LIKE 'is there a helipad%'", [$l['id']]);
    $ok('its owner\'s answer is used from then on', str_contains($say('do you have a helipad at ' . $l['title']), 'Behind the stage.'));
    dbExecute("DELETE FROM uthenga_listing_answers WHERE listing_id = ? AND question LIKE 'is there a helipad%'", [$l['id']]);
}
$ok('a phone number in a question is not passed on', (static function () use ($l): bool { if (!$l) return true; amai_listing_ask_owner($l, 'helipad ring me 0999 123 456 or a@b.com'); $q = (string) (dbQueryOne('SELECT question FROM uthenga_listing_answers ORDER BY id DESC LIMIT 1')['question'] ?? ''); dbExecute("DELETE FROM uthenga_listing_answers WHERE question LIKE 'helipad ring me%'"); return $q !== '' && !preg_match('/0999|a@b/', $q); })());
// The map, where it has been built.
if (uthenga_map_ready() && uthenga_map_roads()) {
    foreach (['How far is Mzuzu from Lilongwe?', 'Lilongwe to Mzuzu distance', 'how long does it take to drive from Lilongwe to Mzuzu', 'distance between Lilongwe and Mzuzu', 'ndi kutali bwanji kuchokera ku Lilongwe kupita ku Mzuzu', 'how far is lilongwe to mzuzu, short or long'] as $q) $ok('"' . $q . '"', preg_match('/^Lilongwe to Mzuzu is about \d+ km by road|^Mzuzu to Lilongwe is about \d+ km/', preg_replace('/^Izi ndi zomwe ndapeza\. /', '', $say($q))) === 1);
    $ok('a place that is not on the map gets no distance', !preg_match('/\d+ km/', $say('how far is Wakanda from Lilongwe')));
    $m = []; $r = $ask('how far is Zomba from me', $m); $ok('"from me" asks for the place first', !empty($r['where']) && !preg_match('/\d+ km/', $r['reply']));
    $m = ['at' => [-13.9626, 33.7741]]; $r = $ask('how far is Zomba from me', $m); $ok('and measures from it once shared', str_starts_with($r['reply'], 'From where you are to Zomba is about'));
    $ok('a distance opens in Google Maps', str_starts_with($r['links'][0][1], 'https://www.google.com/maps/dir/?api=1&origin='));
}
exit($fails ? 1 : 0);
