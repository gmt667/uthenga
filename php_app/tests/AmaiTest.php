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
$gin = dbQueryOne("SELECT price FROM shop_products WHERE sku = 'GIN-MW-750'");
if ($gin) $ok('a drink is quoted at the shop price', in_array(formatMWK((float) $gin['price']), array_column($ask('how much is Malawi Gin?', $m)['items'], 'price'), true));
$m = [];
$ok('a place is described from the guide', str_contains($ask('Tell me about Mount Mulanje', $m)['reply'], '3,002'));
$m = [];
$ok('beaches bring beaches', in_array('Cape Maclear', array_column($ask('best beaches in Malawi', $m)['items'], 'title'), true));
$m = [];
$ok('what it cannot know is not guessed', getenv('GEMINI_API_KEY') || str_contains($ask('what is the entrance fee for Liwonde?', $m)['reply'], 'rather not guess'));
$ok('a made-up figure is caught', !UthengaAmai::honest('It costs MK 45,000.', 'Facts: MK 27,230') && UthengaAmai::honest('It costs MK 27,230.', 'Facts: MK 27,230'));
exit($fails ? 1 : 0);
