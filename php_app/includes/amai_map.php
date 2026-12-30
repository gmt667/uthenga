<?php
/**
 * Uthenga AI's own map of Malawi: named places, and the roads between them. It is built from OpenStreetMap by
 * scripts/build_map.php and kept on our server, so a distance is measured along real roads and nobody
 * outside is told what a visitor asked. Until the map is built every lookup here answers null.
 */
const UTHENGA_MAP_DIR = __DIR__ . '/../storage/map';
/** Usual driving speed in km/h, by kind of road: on tar, and on earth. */
const UTHENGA_MAP_SPEED = [1 => [72, 45], 2 => [66, 42], 3 => [56, 38], 4 => [42, 30], 5 => [32, 24]];
/** What people say, and what the sign says. */
const UTHENGA_MAP_SAID = ['kia' => 'kamuzu international airport', 'lilongwe airport' => 'kamuzu international airport', 'blantyre airport' => 'bakili muluzi international airport', 'chileka airport' => 'bakili muluzi international airport', 'chileka international airport' => 'bakili muluzi international airport', 'lilongwe international airport' => 'kamuzu international airport', 'kch' => 'kamuzu central hospital', 'qech' => 'queen elizabeth central hospital', 'queens hospital' => 'queen elizabeth central hospital', 'mch' => 'mzuzu central hospital', 'zch' => 'zomba central hospital', 'bingu stadium' => 'bingu national stadium', 'bns' => 'bingu national stadium', 'bicc' => 'bingu international convention centre', 'must' => 'malawi university of science and technology', 'unima' => 'university of malawi', 'chanco' => 'university of malawi', 'chancellor college' => 'university of malawi', 'mzuni' => 'mzuzu university', 'luanar' => 'lilongwe university of agriculture and natural resources', 'bunda' => 'bunda college'];

function uthenga_map_metres(float $la1, float $lo1, float $la2, float $lo2): float
{
    $x = deg2rad($lo2 - $lo1) * cos(deg2rad(($la1 + $la2) / 2)); $y = deg2rad($la2 - $la1);
    return 6371008.8 * sqrt($x * $x + $y * $y);
}

/** A name as it is searched: small letters, no signs, one space. */
function uthenga_map_plain(string $name): string
{
    $s = mb_strtolower(trim($name));
    $s = (string) (@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s);
    $s = preg_replace(["/['`’.]/u", '/&/', '/[^a-z0-9]+/', '/\bcenter\b/', '/\bst(?= [a-z])/', '/\barea(?=\d)/'], ['', ' and ', ' ', 'centre', 'saint', 'area '], $s);
    return trim(preg_replace('/\s+/', ' ', (string) $s));
}

function uthenga_map_ready(): bool
{
    static $yes = null;
    return $yes ??= function_exists('uthenga_table_exists') && uthenga_table_exists('uthenga_map_places') && dbCount('SELECT COUNT(*) FROM uthenga_map_places LIMIT 1') > 0;
}

/**
 * The place a name stands for. Where several share the name, the best known one wins, or the one nearest $by,
 * and the towns of the others are given so that the answer can say which it took.
 * @return array{name:string,kind:string,lat:float,lng:float,town:string,phone:string,others:array,exact:bool}|null
 */
function uthenga_map_find(string $said, ?array $by = null): ?array
{
    if (!uthenga_map_ready()) return null;
    $q = trim(preg_replace('/^(?:the|a|my|our) /', '', uthenga_map_plain($said)));
    if (strlen($q) < 3 || strlen($q) > 80) return null;
    $look = static fn(string $n): array => dbQuery('SELECT * FROM uthenga_map_places WHERE search_name = ? ORDER BY weight DESC LIMIT 60', [$n]);
    $rows = isset(UTHENGA_MAP_SAID[$q]) ? $look(UTHENGA_MAP_SAID[$q]) : [];
    if ($rows) $q = UTHENGA_MAP_SAID[$q]; else $rows = $look($q);
    // Area 18 is on the map as 18A, 18B and so on.
    if (!$rows && preg_match('/^area \d+$/', $q)) { $rows = dbQuery("SELECT * FROM uthenga_map_places WHERE search_name LIKE ? AND weight >= 60 ORDER BY weight DESC, search_name LIMIT 5", [$q . '_']); if ($rows) $rows = [['name' => ucfirst($q)] + $rows[0]]; }
    // An airport by its town: the sign may say more than people do.
    if (!$rows && preg_match('/^(.+?)(?: international)? airport$/', $q, $m)) $rows = dbQuery("SELECT * FROM uthenga_map_places WHERE kind = 'airport' AND (search_name LIKE ? OR town = ?) ORDER BY search_name LIKE ? DESC, CHAR_LENGTH(search_name) DESC LIMIT 1", ['%' . $m[1] . '%', $m[1], '%' . $m[1] . '%']);
    // A district town must never lose to a hamlet of the same name: the map may write the town as "Mulanje Boma".
    if (defined('AMAI_TOWNS') && (!$rows || $rows[0]['weight'] < 90) && in_array($q, array_map('mb_strtolower', AMAI_TOWNS), true)) {
        $boma = dbQuery('SELECT * FROM uthenga_map_places WHERE search_name IN (?, ?, ?, ?) ORDER BY weight DESC LIMIT 5', [$q . ' boma', $q . ' town', $q . ' district hospital', $q . ' mission hospital']);
        $rows = $boma ? [['name' => ucwords($q), 'kind' => 'town', 'weight' => 90, 'town' => ucwords($q)] + $boma[0]] : [];
        if (!$rows) return null;
    }
    $exact = (bool) $rows;
    // "Chilinde in Lilongwe", "Chilinde Lilongwe": the town says which one is meant.
    if (!$rows && preg_match('/^(.{3,}?) (?:in |at |near )?([a-z]+(?: [a-z]+)?)$/', $q, $m)) foreach ([$m[2], substr((string) strrchr($m[2], ' '), 1)] as $end) {
        if ($end === '' || !($town = dbQueryOne("SELECT * FROM uthenga_map_places WHERE search_name = ? AND weight >= 90 LIMIT 1", [$end]))) continue;
        $first = trim(preg_replace('/ (?:in|at|near)$/', '', substr($q, 0, -strlen($end) - 1)));
        $near = ['lat' => (float) $town['lat'], 'lng' => (float) $town['lng']];
        $hit = uthenga_map_find($first, $near);
        return $hit && uthenga_map_metres($near['lat'], $near['lng'], $hit['lat'], $hit['lng']) < 60000 ? ['others' => []] + $hit : null;
    }
    // Every word has to be in the name, and at least one of them has to say something.
    if (!$rows) {
        $words = array_values(array_filter(explode(' ', $q), static fn(string $w): bool => !in_array($w, ['the', 'of', 'at', 'in', 'and'], true)));
        $plain = ['hotel', 'lodge', 'hospital', 'school', 'market', 'bank', 'church', 'stadium', 'airport', 'university', 'college', 'police', 'station', 'centre', 'town', 'city', 'village', 'primary', 'secondary', 'district', 'clinic', 'health', 'restaurant', 'park', 'national', 'filling', 'mission', 'area', 'shop', 'mall', 'beach', 'mount', 'lake', 'river', 'malawi', 'house', 'place', 'near', 'north', 'south', 'east', 'west', 'old', 'new', 'big', 'main', 'bus', 'depot'];
        $says = array_filter($words, static fn(string $w): bool => strlen($w) >= 4 && !in_array($w, $plain, true));
        if (!$says || count($words) > 7) return null;
        $rows = dbQuery('SELECT * FROM uthenga_map_places WHERE ' . implode(' AND ', array_fill(0, count($words), "CONCAT(' ', search_name, ' ') LIKE ?")) . ' ORDER BY weight DESC, CHAR_LENGTH(search_name) LIMIT 60', array_map(static fn(string $w): string => '% ' . $w . ' %', $words));
        // One word out of a long name is a coincidence, not an answer, and a bus to a place is not the place.
        $rows = array_values(array_filter($rows, static fn(array $r): bool => count(explode(' ', $r['search_name'])) <= count($words) + 3 && $r['kind'] !== 'bus_station'));
        usort($rows, static fn(array $a, array $b): int => [str_starts_with($b['search_name'], $q), (int) $b['weight'], strlen($a['search_name'])] <=> [str_starts_with($a['search_name'], $q), (int) $a['weight'], strlen($b['search_name'])]);
    }
    if (!$rows) return null;
    $top = (int) $rows[0]['weight'];
    $far = static fn(array $r): float => $by ? uthenga_map_metres($by['lat'], $by['lng'], (float) $r['lat'], (float) $r['lng']) : 0.0;
    if ($by && $top < 90) usort($rows, static fn(array $a, array $b): int => $far($a) <=> $far($b));
    $r = $rows[0];
    $others = [];
    foreach ($rows as $o) if ($o['weight'] >= $r['weight'] - 5 && $o['town'] !== $r['town'] && $o['town'] !== '' && $r['weight'] < 90) $others[$o['town']] = true;
    return ['name' => (string) $r['name'], 'kind' => (string) $r['kind'], 'lat' => (float) $r['lat'], 'lng' => (float) $r['lng'], 'town' => (string) $r['town'], 'phone' => (string) $r['phone'], 'others' => array_slice(array_keys($others), 0, 3), 'exact' => $exact];
}

/** Places of a kind around a point, nearest first. Distances are straight lines. @return array<int,array> */
function uthenga_map_near(array $kinds, float $lat, float $lng, int $most = 5, float $within = 30000): array
{
    if (!uthenga_map_ready() || !$kinds) return [];
    $dy = $within / 111000; $dx = $dy / cos(deg2rad($lat));
    $rows = dbQuery('SELECT * FROM uthenga_map_places WHERE is_alias = 0 AND kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ') AND lat BETWEEN ? AND ? AND lng BETWEEN ? AND ? LIMIT 3000', [...$kinds, $lat - $dy, $lat + $dy, $lng - $dx, $lng + $dx]);
    $seen = $out = [];
    foreach ($rows as $r) { $r['metres'] = uthenga_map_metres($lat, $lng, (float) $r['lat'], (float) $r['lng']); if ($r['metres'] <= $within) $out[] = $r; }
    usort($out, static fn(array $a, array $b): int => $a['metres'] <=> $b['metres']);
    return array_slice(array_values(array_filter($out, static function (array $r) use (&$seen): bool { $k = $r['search_name'] . round($r['lat'], 2); return isset($seen[$k]) ? false : $seen[$k] = true; })), 0, $most);
}

/** The road map, read once for each request. @return array{n:int,s:string,...}|null */
function uthenga_map_roads(): ?array
{
    static $map = false;
    if ($map !== false) return $map;
    $s = is_file(UTHENGA_MAP_DIR . '/roads.bin') ? (string) file_get_contents(UTHENGA_MAP_DIR . '/roads.bin') : '';
    if (!str_starts_with($s, 'UMAP1')) return $map = null;
    ['n' => $n, 'e' => $e] = unpack('Vn/Ve', $s, 5);
    $at = 13; $where = [];
    foreach (['lat' => [$n, 4], 'lng' => [$n, 4], 'first' => [$n + 1, 4], 'to' => [$e, 4], 'far' => [$e, 4], 'how' => [$e, 2]] as $k => [$many, $size]) { $where[$k] = $at; $at += $many * $size; }
    return $map = ['n' => $n, 'e' => $e, 's' => $s, 'refs' => json_decode(substr($s, $at), true) ?: ['']] + $where;
}

/** The nearest point of the road network. @return array{0:int,1:float} its number, and how many metres off it is */
function uthenga_map_snap(array $map, float $lat, float $lng): array
{
    $la = (int) round($lat * 1e6); $lo = (int) round($lng * 1e6); $c = cos(deg2rad($lat)); $best = 0; $least = INF;
    for ($from = 0; $from < $map['n']; $from += 20000) {
        $many = min(20000, $map['n'] - $from);
        $a = unpack('l' . $many, $map['s'], $map['lat'] + 4 * $from); $b = unpack('l' . $many, $map['s'], $map['lng'] + 4 * $from);
        foreach ($a as $i => $v) { $y = $v - $la; $x = ($b[$i] - $lo) * $c; $d = $x * $x + $y * $y; if ($d < $least) { $least = $d; $best = $from + $i - 1; } }
    }
    return [$best, sqrt($least) * 0.111195];
}

/**
 * The way by road that a driver would take.
 * @return array{km:float,minutes:int,roads:array,past:array,earth:int,off:float}|null null when no road joins them
 */
function uthenga_map_way(array $a, array $b, bool $keep = true): ?array
{
    if (!($map = uthenga_map_roads())) return null;
    $file = UTHENGA_MAP_DIR . '/way_' . substr(hash('sha256', sprintf('3|%.4f,%.4f|%.4f,%.4f', $a['lat'], $a['lng'], $b['lat'], $b['lng'])), 0, 24) . '.json';
    if ($keep && is_file($file)) return json_decode((string) file_get_contents($file), true) ?: null;
    [$start, $offA] = uthenga_map_snap($map, $a['lat'], $a['lng']); [$end, $offB] = uthenga_map_snap($map, $b['lat'], $b['lng']);
    $off = $offA + $offB;
    if (max($offA, $offB) > 8000) return null; // an island, or a hill with no road we know of
    $s = $map['s'];
    $place = static function (int $i) use ($s, $map): array { return [unpack('l', $s, $map['lat'] + 4 * $i)[1] / 1e6, unpack('l', $s, $map['lng'] + 4 * $i)[1] / 1e6]; };
    [$ela, $elo] = $place($end);
    // The quickest way, looking first towards where it is going.
    $queue = new SplPriorityQueue(); $queue->setExtractFlags(SplPriorityQueue::EXTR_DATA); $queue->insert($start, 0);
    $cost = [$start => 0.0]; $came = []; $shut = []; $pace = []; $found = $start === $end;
    foreach (UTHENGA_MAP_SPEED as $kind => [$tar, $earth]) { $pace[$kind] = 3.6 / $tar; $pace[$kind + 8] = 3.6 / $earth; }
    $quick = 3.6 / 72;
    while (!$queue->isEmpty()) {
        $i = $queue->extract();
        if (isset($shut[$i])) continue;
        $shut[$i] = true;
        if ($i === $end) { $found = true; break; }
        ['a' => $from, 'b' => $till] = unpack('Va/Vb', $s, $map['first'] + 4 * $i);
        for ($e = $from; $e < $till; $e++) {
            $to = unpack('V', $s, $map['to'] + 4 * $e)[1];
            if (isset($shut[$to])) continue;
            $how = unpack('v', $s, $map['how'] + 2 * $e)[1];
            $c = $cost[$i] + unpack('V', $s, $map['far'] + 4 * $e)[1] * ($pace[$how & 15] ?? .15);
            if (isset($cost[$to]) && $cost[$to] <= $c) continue;
            $cost[$to] = $c; $came[$to] = [$i, $e];
            [$tla, $tlo] = $place($to);
            $queue->insert($to, -($c + uthenga_map_metres($tla, $tlo, $ela, $elo) * $quick));
        }
    }
    if (!$found) return null;
    $metres = 0; $earth = 0; $long = []; $line = [$end]; $order = [];
    for ($i = $end; $i !== $start; $i = $came[$i][0]) {
        $e = $came[$i][1]; $m = unpack('V', $s, $map['far'] + 4 * $e)[1]; $how = unpack('v', $s, $map['how'] + 2 * $e)[1];
        $metres += $m; if ($how & 8) $earth += $m;
        $ref = (string) ($map['refs'][$how >> 4] ?? ''); if ($ref !== '') { $long[$ref] = ($long[$ref] ?? 0) + $m; $order[$ref] = count($line); }
        $line[] = $came[$i][0];
    }
    // The last bit, from the road to the door, is a guess of a third more than a straight line.
    $metres += $off * 1.3; $seconds = $cost[$end] + $off * 1.3 * .14;
    // Numbered roads worth naming, in the order they are driven.
    $long = array_filter($long, static fn(int $m): bool => $m > max(1500, $metres * .06));
    arsort($order); $roads = array_values(array_intersect(array_map('strval', array_keys($order)), array_map('strval', array_keys($long))));
    // Towns on the way, not the ones at either end.
    $past = [];
    if ($metres > 40000) {
        $line = array_reverse($line); $points = [];
        foreach ($line as $n => $i) if ($n % 2 === 0) $points[] = $place($i);
        foreach (dbQuery("SELECT name, lat, lng FROM uthenga_map_places WHERE is_alias = 0 AND kind IN ('city', 'town')") as $t) {
            if (min(uthenga_map_metres((float) $t['lat'], (float) $t['lng'], $a['lat'], $a['lng']), uthenga_map_metres((float) $t['lat'], (float) $t['lng'], $b['lat'], $b['lng'])) < 12000) continue;
            foreach ($points as $n => [$la, $lo]) if (uthenga_map_metres((float) $t['lat'], (float) $t['lng'], $la, $lo) < 2500) { $past[$t['name']] = $n; break; }
        }
        asort($past); $past = array_keys($past);
    }
    // Getting out of one town and into another is slower than the road between them.
    $way = ['km' => round($metres / 1000, 1), 'minutes' => (int) round($seconds / 60 + min($metres / 1000, 12) * .6), 'roads' => array_slice($roads, 0, 5), 'past' => $past, 'earth' => (int) round($earth / 1000), 'off' => round(max($offA, $offB) / 1000, 1)];
    if ($keep) @file_put_contents($file, json_encode($way, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $way;
}

/** Google Maps, opened with the way already filled in. An empty start means where the visitor is. */
function uthenga_google_way(array $from, array $to): string
{
    $say = static fn(array $p): string => isset($p['lat']) && ($p['exact_spot'] ?? true) ? sprintf('%.6f,%.6f', $p['lat'], $p['lng']) : $p['name'] . ', Malawi';
    return 'https://www.google.com/maps/dir/?' . http_build_query(array_filter(['api' => 1, 'origin' => $from ? $say($from) : '', 'destination' => $say($to), 'travelmode' => 'driving']));
}

function uthenga_google_place(string $words): string
{
    return 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => $words]);
}

/** "3.4 km", "46 km", "1,020 km", "350 metres" */
function uthenga_map_km(float $km): string
{
    return $km < 1 ? max(50, (int) (round($km * 20) * 50)) . ' metres' : ($km < 10 ? rtrim(rtrim(number_format($km, 1), '0'), '.') : number_format($km)) . ' km';
}

/** "10 minutes", "1 hour 30 minutes", "about" is for the sentence to add */
function uthenga_map_time(int $minutes): string
{
    $m = $minutes < 60 ? max(5, (int) (round($minutes / 5) * 5)) : (int) (round($minutes / 15) * 15);
    $h = intdiv($m, 60); $m %= 60;
    return implode(' ', array_filter([$h ? $h . ($h === 1 ? ' hour' : ' hours') : '', $m ? $m . ' minutes' : '']));
}
