<?php
/** Tourism: the country from north to south, and what you can book in each place. */
require_once __DIR__ . '/config.php';
$pageTitle = 'Tourism in Malawi';
$activeNav = 'tourism';
$pageStyles = ['assets/css/tourism.css'];

// name => [longitude, latitude, region, one line, search words]
$places = [
    'Karonga' => [33.93, -9.93, 'North', 'Fossil country. The museum keeps a dinosaur found just up the road.', ['Karonga']],
    'Nyika Plateau' => [33.80, -10.60, 'North', 'Rolling high grassland with zebra, roan antelope and orchids in the rains. Bring a warm jacket.', ['Nyika', 'Rumphi']],
    'Mzuzu' => [34.01, -11.46, 'North', 'The northern hub, in Mzimba district: coffee, markets and buses to everywhere else up here.', ['Mzuzu'], 'Green city, Mzimba'],
    'Nkhata Bay' => [34.29, -11.60, 'North', 'A steep green bay full of small lodges. Swim, dive or do very little.', ['Nkhata Bay']],
    'Likoma Island' => [34.73, -12.06, 'North', 'An island with a cathedral the size of a big town church, reached by boat.', ['Likoma']],
    'Nkhotakota' => [34.29, -12.92, 'Centre', 'A restocked wildlife reserve beside one of the oldest towns on the lake.', ['Nkhotakota']],
    'Lilongwe' => [33.78, -13.96, 'Centre', 'The capital: tobacco floors, a wildlife centre in town, and the old market.', ['Lilongwe'], 'Capital city'],
    'Salima' => [34.45, -13.78, 'Centre', 'The nearest beach to the capital, ninety minutes by road.', ['Salima', 'Senga']],
    'Dedza' => [34.33, -14.37, 'Centre', 'Pottery, cheesecake and rock paintings in cool hills.', ['Dedza', 'Ntcheu']],
    'Cape Maclear' => [34.83, -14.02, 'South', 'Clear water, bright cichlid fish and islands you can kayak to.', ['Cape Maclear', 'Monkey Bay']],
    'Goshen City' => [34.89, -14.17, 'South', 'A new city being built in Mangochi district, by the road to Monkey Bay and the lake.', ['Monkey Bay', 'Goshen'], 'New city, Mangochi'],
    'Mangochi' => [35.26, -14.48, 'South', 'The long southern shore, where most beach hotels and festivals are.', ['Mangochi']],
    'Liwonde' => [35.30, -14.85, 'South', 'Boat safaris on the Shire among elephants and a great many hippos.', ['Liwonde', 'Machinga']],
    'Zomba' => [35.32, -15.38, 'South', 'The capital until 1975, with its old government buildings under a plateau of pine forest and waterfalls.', ['Zomba'], 'Old capital city'],
    'Blantyre' => [35.00, -15.79, 'South', 'The business city, with the best live music and three hills to climb.', ['Blantyre', 'Limbe'], 'Commercial city'],
    'Mount Mulanje' => [35.58, -15.95, 'South', 'Three thousand metres of granite with huts on top and tea at its feet.', ['Mulanje']],
    'Majete' => [34.73, -15.90, 'South', 'The Big Five, an easy day trip from Blantyre.', ['Majete', 'Chikwawa']],
];
// What can be booked in each place right now, in one query.
$offers = dbQuery("SELECT id, listing_type, title, location, meta FROM listings WHERE is_active = 1 AND listing_type IN ('event', 'accommodation', 'tour', 'transport')");
$today = date('Y-m-d');
$found = $by = [];
foreach ($places as $name => $p) {
    $found[$name] = ['accommodation' => 0, 'event' => 0, 'tour' => 0, 'bus' => ''];
    foreach ($offers as $o) {
        $meta = json_decode((string) $o['meta'], true) ?: [];
        if ($o['listing_type'] === 'event' && !empty($meta['date']) && $meta['date'] < $today) continue;
        foreach ($p[4] as $word) {
            if ($o['listing_type'] === 'transport') { if (strcasecmp((string) ($meta['routeTo'] ?? ''), $word) === 0) $found[$name]['bus'] = $word; continue; }
            if (stripos($o['location'] . ' ' . $o['title'], $word) !== false) { $by[$name][$o['listing_type']][$word] = ($by[$name][$o['listing_type']][$word] ?? 0) + 1; }
        }
    }
}
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/whats_on.php';
$elsewhere = array_filter(uthenga_whats_on([]), static fn(array $w): bool => $w['starts_on'] !== null);
foreach ($places as $name => $p) foreach ($p[4] as $word) foreach ($elsewhere as $w) if (stripos($w['city'] . ' ' . $w['venue'] . ' ' . uthenga_whats_on_title($w), $word) !== false) $by[$name]['event'][$word] = ($by[$name]['event'][$word] ?? 0) + 1;
// Link with the word that finds the most, so the page it opens shows the number promised here.
foreach ($by as $name => $kinds) foreach ($kinds as $kind => $words) { arsort($words); $found[$name][$kind] = current($words); $found[$name]['q'][$kind] = rawurlencode((string) key($words)); }
$tours = array_slice(uthenga_open_first(marketplace_fetch_tours('', 0, false), true), 0, 3);
$guides = uthenga_table_exists('destination_guides') ? dbQuery('SELECT slug, city, title, summary, cover_image FROM destination_guides WHERE is_active = 1 ORDER BY is_featured DESC, created_at DESC LIMIT 3') : [];
$month = (int) date('n');
$season = match (true) {
    in_array($month, [5, 6, 7, 8], true) => ['Cool and dry', 'The easiest months to travel. Nights are cold on Nyika, Zomba and Mulanje, and animals gather at water in the parks.'],
    in_array($month, [9, 10], true) => ['Hot and dry', 'The best game viewing of the year, and the lake is at its calmest. Book lodges early for October.'],
    default => ['Rains', 'Green hills, birds, orchids on Nyika and lower prices. Dirt roads to parks and beaches can be slow or closed, so ask before you drive.'],
};
$slug = static fn(string $name): string => strtolower(str_replace(' ', '-', $name));
/** Longitude and latitude to the drawing. A straight projection is close enough at this size. */
$xy = static fn(float $lon, float $lat): string => round(($lon - 32.4) * 96) . ' ' . round((-$lat - 9.1) * 100);
/** A smooth closed line through the points. */
$line = static function (array $points) use ($xy): string {
    $p = array_map(static fn(array $q): array => array_map('floatval', explode(' ', $xy($q[0], $q[1]))), $points);
    $n = count($p);
    $d = 'M' . implode(' ', $p[0]);
    for ($i = 0; $i < $n; $i++) {
        [$a, $b, $c, $e] = [$p[($i - 1 + $n) % $n], $p[$i], $p[($i + 1) % $n], $p[($i + 2) % $n]];
        $d .= sprintf('C%.1f %.1f %.1f %.1f %.1f %.1f', $b[0] + ($c[0] - $a[0]) / 7, $b[1] + ($c[1] - $a[1]) / 7, $c[0] - ($e[0] - $b[0]) / 7, $c[1] - ($e[1] - $b[1]) / 7, $c[0], $c[1]);
    }
    return $d . 'Z';
};
$country = [[32.76,-9.23],[33.74,-9.42],[33.94,-9.69],[34.28,-10.16],[34.56,-11.52],[34.28,-12.28],[34.56,-13.58],[34.91,-13.57],[35.27,-13.89],[35.69,-14.61],[35.77,-15.90],[35.34,-16.11],[35.03,-16.80],[34.38,-16.18],[34.31,-15.48],[34.52,-15.01],[34.46,-14.61],[34.06,-14.36],[33.79,-14.45],[33.21,-13.97],[32.69,-13.71],[32.99,-12.78],[33.31,-12.44],[33.11,-11.61],[33.32,-10.80],[33.49,-10.53],[33.23,-9.68]];
$lake = [[33.95,-9.55],[34.0,-9.95],[34.16,-10.5],[34.24,-10.95],[34.30,-11.5],[34.26,-11.75],[34.08,-12.2],[34.27,-12.75],[34.35,-13.3],[34.62,-13.72],[34.72,-14.02],[34.9,-14.08],[35.05,-14.02],[35.2,-14.36],[35.29,-14.2],[35.1,-13.85],[34.92,-13.5],[34.86,-12.95],[34.74,-12.3],[34.95,-11.55],[34.66,-10.75],[34.52,-10.2],[34.2,-9.62]];
require __DIR__ . '/includes/header.php';
?>
<section class="tm-top"><div class="ut-wrap">
  <div>
    <h1>One long lake, top to bottom</h1>
    <p>Malawi is nine hundred kilometres of road with water beside most of it. Pick a place on the map to see what is there and what you can book.</p>
  </div>
  <aside class="tm-season"><h2><?= e(date('F')) ?>: <?= e(lcfirst($season[0])) ?></h2><p><?= e($season[1]) ?></p></aside>
</div></section>

<?php ut_best_2027(); ?>

<div class="ut-wrap tm">
  <div class="tm-map"><svg viewBox="0 0 400 800" role="img" aria-label="Map of Malawi with its cities and best-known places marked">
    <path class="tm-land" d="<?= $line($country) ?>"/><path class="tm-lake" d="<?= $line($lake) ?>"/>
    <?php foreach ($places as $name => $p): [$x, $y] = explode(' ', $xy($p[0], $p[1])); $id = $slug($name); $left = in_array($name, ['Karonga', 'Nkhata Bay', 'Likoma Island', 'Nkhotakota', 'Salima', 'Cape Maclear', 'Goshen City', 'Mangochi', 'Liwonde', 'Zomba', 'Blantyre', 'Mount Mulanje'], true); ?>
      <a href="#<?= $id ?>" data-place="<?= $id ?>"<?= isset($p[5]) ? ' class="is-city"' : '' ?>><circle class="tm-hit" cx="<?= $x ?>" cy="<?= $y ?>" r="17"/><circle class="tm-dot" cx="<?= $x ?>" cy="<?= $y ?>" r="<?= isset($p[5]) ? 8 : 6 ?>"/><text x="<?= $x + ($left ? 13 : -13) ?>" y="<?= $y + 5 + (['Cape Maclear' => -9, 'Goshen City' => 5, 'Mangochi' => 8, 'Mount Mulanje' => 9, 'Blantyre' => 1][$name] ?? 0) ?>" text-anchor="<?= $left ? 'start' : 'end' ?>"><?= e($name) ?><?php if (isset($p[5])): ?><tspan x="<?= $x + ($left ? 13 : -13) ?>" dy="<?= $name === 'Blantyre' ? -16 : 14 ?>"><?= e($p[5]) ?></tspan><?php endif; ?></text></a>
    <?php endforeach; ?></svg></div>
  <div class="tm-list">
    <?php foreach (['North', 'Centre', 'South'] as $region): ?><section><h2><?= $region ?></h2><ul>
      <?php foreach ($places as $name => $p): if ($p[2] !== $region) continue; $f = $found[$name]; ?>
        <li id="<?= $slug($name) ?>"><h3><span><?= e($name) ?><?php if (isset($p[5])): ?> <small><?= e($p[5]) ?></small><?php endif; ?></span><span class="tm-now" data-lat="<?= $p[1] ?>" data-lon="<?= $p[0] ?>"></span></h3><p><?= e($p[3]) ?></p>
          <p class="tm-book"><?php
            if ($f['accommodation']) echo '<a href="' . BASE_URL . 'hotels.php?q=' . $f['q']['accommodation'] . '">' . $f['accommodation'] . ($f['accommodation'] === 1 ? ' place' : ' places') . ' to stay</a>';
            if ($f['event']) echo '<a href="' . BASE_URL . 'events.php?q=' . $f['q']['event'] . '">' . $f['event'] . ($f['event'] === 1 ? ' event' : ' events') . '</a>';
            if ($f['tour']) echo '<a href="' . BASE_URL . 'tours.php?q=' . $f['q']['tour'] . '">' . $f['tour'] . ($f['tour'] === 1 ? ' tour' : ' tours') . '</a>';
            if ($f['bus'] !== '') echo '<a href="' . BASE_URL . 'bus-tickets.php?to=' . rawurlencode($f['bus']) . '">Buses here</a>';
          ?><a href="<?= BASE_URL ?>ai/chat.php?q=<?= rawurlencode('Plan a weekend in ' . $name . ' for two people') ?>">Plan a trip here</a></p></li>
      <?php endforeach; ?></ul></section><?php endforeach; ?>
  </div>
</div>

<?php if ($tours): ?><section class="ut-section tm-tours"><div class="ut-wrap"><div class="ut-head"><h2>Go with a guide</h2><a href="<?= BASE_URL ?>tours.php">All tours</a></div>
  <ul><?php foreach ($tours as $t): $dates = uthenga_tour_open_dates($t); ?><li><a href="<?= BASE_URL . e($t['detail_url']) ?>"><img src="<?= e($t['image']) ?>" alt="" loading="lazy"><strong><?= e($t['title']) ?></strong></a><p><?= e($t['location']) ?></p><p><?= formatMWK(marketplace_price_from_meta($t)) ?> a person<?= $dates ? ', next on ' . date('j F', strtotime($dates[0])) : '' ?></p></li><?php endforeach; ?></ul></div></section><?php endif; ?>

<section class="ut-section tm-know"><div class="ut-wrap"><h2>Good to know</h2><dl>
  <div><dt>Money</dt><dd>Kwacha is used everywhere. Airtel Money and TNM Mpamba work in most towns; carry cash for markets and villages.</dd></div>
  <div><dt>Malaria</dt><dd>It is present all year, most of all in the rains. See a clinic about tablets before you come, use repellent and sleep under a net.</dd></div>
  <div><dt>Swimming</dt><dd>The lake is fresh water. Ask locally before you get in: some reedy shores carry bilharzia, and river mouths can have crocodiles or hippos.</dd></div>
  <div><dt>Getting about</dt><dd>Coaches link the cities by day. Avoid driving between towns after dark.</dd></div>
  <div><dt>Wildlife</dt><dd>Stay in the car or the boat unless your guide says otherwise.</dd></div>
  <div><dt>Emergencies</dt><dd>Police 997, ambulance 998, fire 999. Lines are not always answered, so keep the number of your hotel or the nearest hospital too.</dd></div>
</dl></div></section>

<?php if ($guides): ?><section class="ut-section"><div class="ut-wrap"><div class="ut-head"><h2>Longer reads</h2><a href="<?= BASE_URL ?>destination-guide.php">All district guides</a></div>
  <ul class="ut-results"><?php foreach ($guides as $g): ?><li><a href="<?= BASE_URL ?>destination-guide.php?slug=<?= rawurlencode($g['slug']) ?>"><?php if ($g['cover_image']): ?><img src="<?= e($g['cover_image']) ?>" alt="" loading="lazy"><?php endif; ?><span><strong><?= e($g['title']) ?></strong><span><?= e((string) $g['summary']) ?></span></span></a></li><?php endforeach; ?></ul></div></section><?php endif; ?>

<script>
(function () {
  function mark(id) { document.querySelectorAll('.tm-map a').forEach(function (a) { a.classList.toggle('is-on', a.dataset.place === id); }); document.querySelectorAll('.tm-list li').forEach(function (l) { l.classList.toggle('is-on', l.id === id); }); }
  document.querySelectorAll('.tm-map a').forEach(function (a) { a.addEventListener('click', function () { mark(a.dataset.place); }); });
  document.querySelectorAll('.tm-list li').forEach(function (l) { l.addEventListener('mouseenter', function () { mark(l.id); }); });
  if (location.hash) mark(location.hash.slice(1));
  // Temperatures are a nicety: without them the page is still complete.
  var spots = Array.from(document.querySelectorAll('.tm-now'));
  fetch('https://api.open-meteo.com/v1/forecast?current=temperature_2m&timezone=Africa%2FBlantyre&latitude=' + spots.map(function (s) { return s.dataset.lat; }).join() + '&longitude=' + spots.map(function (s) { return s.dataset.lon; }).join())
    .then(function (r) { return r.json(); }).then(function (all) { all.forEach(function (w, i) { spots[i].textContent = Math.round(w.current.temperature_2m) + '° now'; }); }).catch(function () {});
})();
</script>
<?php require __DIR__ . '/includes/footer.php';
