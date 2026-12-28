<?php
/** Teams on a sports event: what a vendor sends is checked before it is kept. */
$_SERVER['HTTP_HOST'] = 'localhost';
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/teams.php';
$fails = 0;
$ok = static function (string $name, bool $good) use (&$fails): void { echo $good ? 'PASS ' : 'FAIL ', $name, "\n"; if (!$good) $fails++; };
$two = ['home' => ['id' => 'mighty-wanderers'], 'away' => ['id' => 'silver-strikers']];
$m = uthenga_match_from_input($two, 'Football Games');
$ok('two of our teams are kept by name', ($m['home']['name'] ?? '') === 'Mighty Wanderers' && ($m['away']['name'] ?? '') === 'Silver Strikers');
$ok('a concert has no teams', uthenga_match_from_input($two, 'Music Shows') === null);
$ok('one side alone is not a match', uthenga_match_from_input(['home' => ['id' => 'mighty-wanderers']], 'Football Games') === null);
$ok('a team cannot play itself', uthenga_match_from_input(['home' => ['id' => 'mafco'], 'away' => ['id' => 'mafco']], 'Football Games') === null);
$v = uthenga_match_from_input(['home' => ['id' => 'flames'], 'away' => ['name' => '<b>Zambia</b> <script>x</script>', 'logo' => 'https://evil.example/x.png']], 'Football Games');
$ok('a visitor is kept as plain words', $v && !str_contains($v['away']['name'], '<'));
$ok('a logo address in the request is ignored', $v && empty($v['away']['logo']));
$keep = uthenga_match_from_input(['home' => ['id' => 'flames'], 'away' => ['name' => 'Zambia']], 'Football Games', ['home' => ['name' => 'Malawi Flames'], 'away' => ['name' => 'Zambia', 'logo' => '/uploads/teams/a.png']]);
$ok('a logo already uploaded stays', ($keep['away']['logo'] ?? '') === '/uploads/teams/a.png');
$ok('a badge never carries markup from a name', !str_contains(ut_team_badge(['name' => '"><script>', 'sport' => 'football']), '<script>'));
$ok('every league team in the fixtures has a badge', !array_filter(dbQuery("SELECT DISTINCT title AS t FROM uthenga_whats_on WHERE kind = 'football' AND versus <> '' UNION SELECT DISTINCT versus FROM uthenga_whats_on WHERE kind = 'football' AND versus <> ''"), static fn(array $r): bool => uthenga_team_named($r['t']) === null));
exit($fails ? 1 : 0);
