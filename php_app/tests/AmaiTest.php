<?php
/** Amai understands plain questions and only ever shows things that are on sale. */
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
foreach (['events in january', 'hotels', 'tours', 'Tell me about Blantyre'] as $q) { $m = []; foreach ($ask($q, $m)['items'] as $i) if (preg_match('/[?&]id=([^&]+)/', $i['url'], $id)) $all[] = rawurldecode($id[1]); }
$ok('everything shown is an active listing (' . count($all) . ')', array_diff($all, $live) === []);
exit($fails ? 1 : 0);
