<?php
/**
 * Fills Uthenga AI's own map of Malawi from OpenStreetMap: every main and country road, and every named
 * place people ask for. Run it by hand, once, and again every few months:
 *
 *   php scripts/build_map.php              download, build, check
 *   php scripts/build_map.php --places        only the named places, which is quick
 *   php scripts/build_map.php --keep          also keep the downloaded files
 *   php scripts/build_map.php --no-download   build again from the files already here
 *
 * The data is © OpenStreetMap contributors, under the Open Database Licence, which allows business use when
 * it is credited; the answers that use it say so. After this nothing is asked of any outside service.
 */
if (PHP_SAPI !== 'cli') exit(1);
ini_set('memory_limit', '1400M');
set_time_limit(0);
require __DIR__ . '/../php_app/config.php';
require __DIR__ . '/../php_app/db.php';
require __DIR__ . '/../php_app/includes/amai_map.php';
$dir = UTHENGA_MAP_DIR;
if (!is_dir($dir) && !mkdir($dir, 0755, true)) exit("Cannot make $dir\n");
$server = rtrim((string) (getenv('OVERPASS_URL') ?: 'https://overpass-api.de/api/interpreter'), '/');
$area = 'area["ISO3166-1"="MW"][admin_level=2]->.m;';
$asks = [
    'roads' => '[out:xml][timeout:600][maxsize:1500000000];' . $area . 'way(area.m)[highway~"^(motorway|trunk|primary|secondary|tertiary|unclassified)(_link)?$"];out body;>;out skel qt;',
    'places' => '[out:xml][timeout:600];' . $area . '(nwr(area.m)[place~"^(city|town|suburb|quarter|neighbourhood|village|hamlet|locality|island|islet)$"][name];nwr(area.m)[landuse~"^(residential|industrial|commercial)$"][name];'
        . 'nwr(area.m)[amenity~"^(hospital|clinic|doctors|pharmacy|bank|atm|fuel|police|university|college|school|marketplace|restaurant|fast_food|cafe|bar|pub|nightclub|bus_station|place_of_worship|embassy|post_office|courthouse|townhall|theatre|cinema|conference_centre|events_venue|ferry_terminal|community_centre|car_rental|bureau_de_change)$"][name];'
        . 'nwr(area.m)[tourism~"^(hotel|guest_house|hostel|motel|chalet|camp_site|attraction|museum|viewpoint|gallery|zoo|picnic_site)$"][name];'
        . 'nwr(area.m)[leisure~"^(stadium|sports_centre|nature_reserve|park|beach_resort|golf_course)$"][name];nwr(area.m)[boundary~"^(national_park|protected_area)$"][name];'
        . 'nwr(area.m)[shop~"^(mall|supermarket|department_store)$"][name];nwr(area.m)[aeroway=aerodrome][name];node(area.m)[natural~"^(peak|beach|waterfall)$"][name];nwr(area.m)[waterway=waterfall][name];nwr(area.m)[historic][name];'
        . 'nwr(area.m)[office~"^(government|diplomatic)$"][name];);out tags center;',
];
if (!in_array('--no-download', $argv, true)) foreach ($asks as $what => $ask) {
    if ($what === 'roads' && in_array('--places', $argv, true)) continue;
    echo "Downloading $what ...";
    $to = "$dir/$what.xml.part"; $file = fopen($to, 'wb');
    $curl = curl_init($server);
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['data' => $ask]), CURLOPT_FILE => $file, CURLOPT_TIMEOUT => 900, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'UthengaMap/1.0 (' . PUBLIC_BASE_URL . '; ' . SUPPORT_EMAIL . ')']);
    curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_HTTP_CODE); $fault = curl_error($curl); curl_close($curl); fclose($file);
    $tail = (string) shell_exec('tail -c 400 ' . escapeshellarg($to));
    if ($status !== 200 || !str_contains($tail, '</osm>') || str_contains($tail, '<remark>')) { echo " failed ($status $fault). Nothing was changed. Try again in ten minutes.\n"; exit(1); }
    rename($to, "$dir/$what.xml"); echo ' ' . round(filesize("$dir/$what.xml") / 1048576, 1) . " MB\n"; sleep(5);
}

/* Roads: which node follows which, how far, on what kind of road. */
if (!in_array('--places', $argv, true)) {
echo "Reading roads ...";
$kinds = ['motorway' => 1, 'trunk' => 1, 'primary' => 2, 'secondary' => 3, 'tertiary' => 4, 'unclassified' => 5];
$ways = []; $lat = $lng = []; $refs = ['']; $refAt = ['' => 0];
$x = new XMLReader(); $x->open("$dir/roads.xml", null, LIBXML_PARSEHUGE | LIBXML_COMPACT);
$nodes = []; $tags = []; $in = false;
while ($x->read()) {
    if ($x->nodeType === XMLReader::ELEMENT) {
        if ($x->name === 'nd') $nodes[] = (int) $x->getAttribute('ref');
        elseif ($x->name === 'tag' && $in) $tags[$x->getAttribute('k')] = $x->getAttribute('v');
        elseif ($x->name === 'way') { $in = true; $nodes = $tags = []; }
        elseif ($x->name === 'node') { $id = (int) $x->getAttribute('id'); $lat[$id] = (int) round(1e6 * (float) $x->getAttribute('lat')); $lng[$id] = (int) round(1e6 * (float) $x->getAttribute('lon')); }
    } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->name === 'way') {
        $in = false; $kind = $kinds[strtok((string) ($tags['highway'] ?? ''), '_')] ?? 5;
        if (in_array($tags['access'] ?? '', ['private', 'no'], true)) continue;
        $earth = preg_match('/^(unpaved|dirt|earth|gravel|ground|sand|compacted|fine_gravel|mud)$/', (string) ($tags['surface'] ?? '')) || ($kind >= 4 && !isset($tags['surface']));
        $ref = strtoupper(preg_replace('/\s+/', '', (string) strtok((string) ($tags['ref'] ?? ''), ';')));
        $ref = preg_match('/^[MSTD]\d{1,3}$/', $ref) ? $ref : '';
        if (!isset($refAt[$ref])) { $refAt[$ref] = count($refs); $refs[] = $ref; }
        $ways[] = [pack('q*', ...$nodes), $kind + ($earth ? 8 : 0), $refAt[$ref]];
    }
}
$x->close();
echo ' ' . count($ways) . ' roads, ' . count($lat) . " points\n";
// A point is kept where roads meet, where one ends, and once in every 600 metres in between.
$use = [];
foreach ($ways as [$pack]) { $n = array_values(unpack('q*', $pack)); foreach ($n as $id) $use[$id] = ($use[$id] ?? 0) + 1; $use[$n[0]] += 2; $use[end($n)] += 2; }
$at = []; $edge = [];
$point = static function (int $id) use (&$at): int { return $at[$id] ??= count($at); };
foreach ($ways as [$pack, $kind, $ref]) {
    $n = array_values(unpack('q*', $pack)); $from = null; $run = 0.0; $was = null;
    foreach ($n as $i => $id) {
        if (!isset($lat[$id])) { $from = $was = null; $run = 0.0; continue; }
        if ($was !== null) $run += uthenga_map_metres($lat[$was] / 1e6, $lng[$was] / 1e6, $lat[$id] / 1e6, $lng[$id] / 1e6);
        $was = $id;
        if ($from === null) { $from = $id; $run = 0.0; continue; }
        if ($use[$id] < 2 && $run < 600 && $i < count($n) - 1) continue;
        if ($id !== $from) { $a = $point($from); $b = $point($id); $m = max(1, (int) round($run)); $edge[] = [$a, $b, $m, $kind, $ref]; }
        $from = $id; $run = 0.0;
    }
}
unset($ways, $use);
// Roads that touch nothing else cannot be driven to, so only the largest connected piece is kept.
$root = range(0, count($at) - 1);
$find = static function (int $i) use (&$root): int { while ($root[$i] !== $i) $i = $root[$i] = $root[$root[$i]]; return $i; };
foreach ($edge as [$a, $b]) { $p = $find($a); $q = $find($b); if ($p !== $q) $root[$p] = $q; }
$size = []; foreach ($root as $i => $_) { $r = $find($i); $size[$r] = ($size[$r] ?? 0) + 1; }
arsort($size); $main = array_key_first($size);
$new = []; $la = $lo = [];
foreach ($at as $id => $i) if ($find($i) === $main) { $new[$i] = count($la); $la[] = $lat[$id]; $lo[] = $lng[$id]; }
$out = array_fill(0, count($la), []);
foreach ($edge as [$a, $b, $m, $kind, $ref]) if (isset($new[$a], $new[$b])) { $e = $kind | ($ref << 4); $out[$new[$a]][] = [$new[$b], $m, $e]; $out[$new[$b]][] = [$new[$a], $m, $e]; }
$first = [0]; $to = $far = $how = [];
foreach ($out as $list) { foreach ($list as [$b, $m, $e]) { $to[] = $b; $far[] = $m; $how[] = $e; } $first[] = count($to); }
$bin = static function (array $list, string $as): string { $s = ''; foreach (array_chunk($list, 20000) as $c) $s .= pack($as . '*', ...$c); return $s; };
$body = 'UMAP1' . pack('VV', count($la), count($to)) . $bin($la, 'l') . $bin($lo, 'l') . $bin($first, 'V') . $bin($to, 'V') . $bin($far, 'V') . $bin($how, 'v') . json_encode($refs);
file_put_contents("$dir/roads.bin.new", $body);
printf("Road map: %d points, %d stretches, %.0f km, %.1f MB, %d points off the network left out\n", count($la), count($to) / 2, array_sum($far) / 2000, strlen($body) / 1048576, count($at) - count($la));
unset($lat, $lng, $at, $edge, $root, $out, $new, $to, $far, $how, $first);
}

/* Named places. */
echo "Reading places ...";
$sort = ['fast_food' => 'restaurant', 'doctors' => 'clinic', 'pub' => 'bar', 'college' => 'university', 'motel' => 'hotel', 'chalet' => 'hotel', 'guest_house' => 'hotel', 'hostel' => 'hotel', 'beach_resort' => 'hotel', 'marketplace' => 'market', 'department_store' => 'supermarket', 'aerodrome' => 'airport', 'gallery' => 'museum',
    'nature_reserve' => 'park', 'national_park' => 'park', 'protected_area' => 'park', 'quarter' => 'suburb', 'neighbourhood' => 'suburb', 'locality' => 'hamlet', 'islet' => 'island', 'residential' => 'suburb', 'industrial' => 'suburb', 'commercial' => 'suburb', 'viewpoint' => 'attraction', 'zoo' => 'attraction', 'picnic_site' => 'attraction', 'conference_centre' => 'venue', 'events_venue' => 'venue', 'community_centre' => 'venue', 'theatre' => 'venue', 'cinema' => 'venue', 'sports_centre' => 'stadium', 'diplomatic' => 'embassy', 'courthouse' => 'office', 'townhall' => 'office', 'government' => 'office'];
$weigh = ['city' => 100, 'town' => 90, 'airport' => 80, 'suburb' => 70, 'island' => 70, 'park' => 66, 'stadium' => 65, 'hospital' => 60, 'university' => 60, 'mall' => 60, 'bus_station' => 58, 'peak' => 56, 'beach' => 56, 'waterfall' => 56, 'museum' => 55, 'attraction' => 54, 'village' => 50, 'market' => 48, 'hotel' => 46, 'venue' => 45, 'embassy' => 45, 'supermarket' => 42, 'office' => 40, 'school' => 34, 'hamlet' => 30];
$rows = []; $towns = [];
$x = new XMLReader(); $x->open("$dir/places.xml", null, LIBXML_PARSEHUGE | LIBXML_COMPACT);
$me = null; $tags = [];
$done = static function () use (&$me, &$tags, &$rows, &$towns, $sort, $weigh): void {
    if (!$me || $me[1] === null || !isset($tags['name'])) return;
    $kind = '';
    foreach (['place', 'aeroway', 'amenity', 'tourism', 'leisure', 'boundary', 'shop', 'natural', 'waterway', 'office', 'historic', 'landuse'] as $k) if (isset($tags[$k]) && $tags[$k] !== 'yes') { $kind = $k === 'historic' ? 'attraction' : (string) $tags[$k]; break; }
    $kind = $sort[$kind] ?? $kind;
    if ($kind === 'beach' && isset($tags['tourism'])) $kind = 'hotel';
    if ($kind === 'place_of_worship') $kind = ($tags['religion'] ?? '') === 'muslim' ? 'mosque' : 'church';
    if ($kind === '' || strlen($kind) > 24) return;
    $names = [];
    foreach (['name', 'name:en', 'official_name', 'alt_name', 'short_name', 'old_name', 'loc_name'] as $k) foreach (explode(';', (string) ($tags[$k] ?? '')) as $n) if (($n = trim($n)) !== '' && ($s = uthenga_map_plain($n)) !== '' && !isset($names[$s])) $names[$s] = mb_substr($n, 0, 160);
    // "Area 56 (Mtandire & Mtsiriza)", "Kameza / Chatha" and "Area 49, Lilongwe" go by each of their parts too.
    if ($kind === 'suburb') foreach (array_values($names) as $n) foreach (preg_split('~[/,()&]| and | also known as ~', $n) as $part) if (($s = uthenga_map_plain($part)) !== '' && strlen($s) > 3 && $s !== 'lilongwe' && $s !== 'blantyre' && $s !== 'malawi') $names[$s] ??= mb_substr($n, 0, 160);
    $show = $names ? reset($names) : ''; $i = 0;
    if ($show === mb_strtoupper($show) && mb_strlen($show) > 5) $show = mb_convert_case($show, MB_CASE_TITLE);
    $show = preg_replace('/^Area(?=\d)/', 'Area ', $show);
    foreach ($names as $s => $n) $rows[] = [$me[0], $show, mb_substr((string) $s, 0, 160), $kind, $weigh[$kind] ?? 38, $me[1], $me[2], mb_substr(preg_replace('/[^\d+ ;\/]/', '', (string) ($tags['phone'] ?? $tags['contact:phone'] ?? '')), 0, 60), $i++ ? 1 : 0];
    if (in_array($kind, ['city', 'town'], true)) $towns[] = [$show, $me[1], $me[2]];
};
while ($x->read()) {
    if ($x->nodeType === XMLReader::ELEMENT) {
        if (in_array($x->name, ['node', 'way', 'relation'], true)) { $done(); $me = [$x->name[0] . $x->getAttribute('id'), $x->getAttribute('lat') !== null ? (float) $x->getAttribute('lat') : null, (float) $x->getAttribute('lon')]; $tags = []; }
        elseif ($x->name === 'center' && $me) { $me[1] = (float) $x->getAttribute('lat'); $me[2] = (float) $x->getAttribute('lon'); }
        elseif ($x->name === 'tag') $tags[$x->getAttribute('k')] = $x->getAttribute('v');
    }
}
$done(); $x->close();
if (count($rows) < (int) (getenv('MAP_AT_LEAST') ?: 3000) || !$towns) exit(' only ' . count($rows) . " places came back. The old ones were kept.\n");
$db = getDB(); $db->beginTransaction();
$db->exec('DELETE FROM uthenga_map_places');
foreach (array_chunk($rows, 400) as $some) {
    $with = [];
    foreach ($some as [$ref, $name, $search, $kind, $weight, $la1, $lo1, $phone, $alias]) {
        $near = ''; $best = INF;
        foreach ($towns as [$t, $tla, $tlo]) { $m = ($tla - $la1) ** 2 + (($tlo - $lo1) * .96) ** 2; if ($m < $best) { $best = $m; $near = $t; } }
        array_push($with, $ref, $name, $search, $kind, $weight, $la1, $lo1, mb_substr($near, 0, 80), $phone, $alias);
    }
    $db->prepare('INSERT INTO uthenga_map_places (osm_ref, name, search_name, kind, weight, lat, lng, town, phone, is_alias) VALUES ' . implode(',', array_fill(0, count($some), '(?,?,?,?,?,?,?,?,?,?)')))->execute($with);
}
$db->commit();
if (is_file("$dir/roads.bin.new")) rename("$dir/roads.bin.new", "$dir/roads.bin");
foreach (glob("$dir/way_*.json") ?: [] as $old) unlink($old);
if (!in_array('--keep', $argv, true)) foreach (['roads', 'places'] as $what) @unlink("$dir/$what.xml"); // 190 MB nobody needs once the map is made
echo ' ' . count($rows) . ' names, ' . count($towns) . " cities and towns\n";

/* Checked against the UN road table: both were measured by other people. */
require __DIR__ . '/../php_app/includes/amai.php';
$off = []; $n = 0; $slow = 0.0;
foreach ([['Lilongwe', 'Blantyre'], ['Lilongwe', 'Mzuzu'], ['Lilongwe', 'Salima'], ['Lilongwe', 'Dedza'], ['Lilongwe', 'Kasungu'], ['Lilongwe', 'Mchinji'], ['Blantyre', 'Zomba'], ['Blantyre', 'Mulanje'], ['Blantyre', 'Mwanza'], ['Blantyre', 'Chikwawa'], ['Blantyre', 'Mangochi'], ['Zomba', 'Mangochi'], ['Mzuzu', 'Karonga'], ['Mzuzu', 'Nkhata Bay'], ['Mzuzu', 'Rumphi'], ['Karonga', 'Chitipa'], ['Salima', 'Nkhotakota'], ['Nkhotakota', 'Nkhata Bay'], ['Balaka', 'Ntcheu'], ['Blantyre', 'Karonga']] as [$a, $b]) {
    $p = uthenga_map_find($a); $q = uthenga_map_find($b); $t = microtime(true);
    $way = $p && $q ? uthenga_map_way($p, $q) : null; $slow = max($slow, microtime(true) - $t);
    $un = amai_road($a, $b); $km = $way['km'] ?? 0; $n++;
    $bad = !$km || abs($km - $un) > max(12, $un * .12); if ($bad) $off[] = "$a-$b";
    printf("%s %-24s map %4d km, %3d min, UN table %4d km  %s\n", $bad ? 'LOOK' : 'ok  ', "$a to $b", $km, $way['minutes'] ?? 0, $un, implode(' ', $way['roads'] ?? []));
}
printf("%d of %d agree. Slowest search %.2f s.\n", $n - count($off), $n, $slow);
