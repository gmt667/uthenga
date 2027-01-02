<?php
/** Tourism: every place worth a trip, in a list and on the map. The places are in includes/tourism_places.php. */
require_once __DIR__ . '/config.php';
$pageTitle = 'Tourism in Malawi';
$activeNav = 'tourism';
$pageStyles = ['assets/css/tourism.css'];

require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/tourism_places.php';
require_once __DIR__ . '/includes/malawi_outline.php';
$kinds = array_map(static fn(array $k): string => $k[0], UTHENGA_PLACE_KINDS);
$kind = is_string($_GET['kind'] ?? null) && isset($kinds[$_GET['kind']]) ? $_GET['kind'] : '';
$total = count(UTHENGA_PLACES);
$sale = uthenga_places_for_sale(array_keys(UTHENGA_PLACES));
$regions = ['North' => 'From Chitipa to Likoma', 'Centre' => 'From Kasungu to Dedza', 'South' => 'From Cape Maclear to Nsanje'];
$pageDescription = $total . ' places to visit in Malawi, from Karonga to Nsanje, each with a photo, something to read and its spot on the map.';
$pageFooterScripts = ['assets/js/places.js'];
$tours = array_slice(uthenga_open_first(marketplace_fetch_tours('', 0, false), true), 0, 3);
$guides = uthenga_table_exists('destination_guides') ? dbQuery('SELECT slug, city, title, summary, cover_image FROM destination_guides WHERE is_active = 1 ORDER BY is_featured DESC, created_at DESC LIMIT 3') : [];
$month = (int) date('n');
$season = match (true) {
    in_array($month, [5, 6, 7, 8], true) => ['Cool and dry', 'The easiest months to travel. Nights are cold on Nyika, Zomba and Mulanje, and animals gather at water in the parks.'],
    in_array($month, [9, 10], true) => ['Hot and dry', 'The best game viewing of the year, and the lake is at its calmest. Book lodges early for October.'],
    default => ['Rains', 'Green hills, birds, orchids on Nyika and lower prices. Dirt roads to parks and beaches can be slow or closed, so ask before you drive.'],
};
require __DIR__ . '/includes/header.php';
?>
<section class="tm-top"><div class="ut-wrap">
  <div>
    <h1>One long lake, top to bottom</h1>
    <p>Here are <?= $total ?> places worth the trip, from Karonga to Nsanje. Each one has a photo, something to read and its spot on the map.</p>
  </div>
  <aside class="tm-season"><h2><?= e(date('F')) ?>: <?= e(lcfirst($season[0])) ?></h2><p><?= e($season[1]) ?></p></aside>
</div></section>

<div class="ut-wrap">
  <form class="tm-filter" data-kind="<?= e($kind) ?>" role="search">
    <div class="tm-kinds" role="group" aria-label="What kind of place"><button type="button" data-kind="" aria-pressed="<?= $kind === '' ? 'true' : 'false' ?>">Everywhere</button><?php foreach ($kinds as $k => $say): ?><button type="button" data-kind="<?= $k ?>" aria-pressed="<?= $kind === $k ? 'true' : 'false' ?>"><?= e($say) ?></button><?php endforeach; ?></div>
    <label class="tm-word"><span class="sr-only">Find a place</span><input id="tm-word" class="form-control" type="search" placeholder="Find a place" autocomplete="off"></label>
  </form>
</div>
<div class="ut-wrap tm" id="places">
  <div class="tm-map"><div class="tm-draw"><svg viewBox="0 10 400 810" role="group" aria-label="Map of Malawi with <?= $total ?> places marked">
    <path class="tm-land" d="<?= UTHENGA_OUTLINE['land'] ?>"/><path class="tm-river" d="<?= UTHENGA_OUTLINE['river'] ?>"/><path class="tm-lake" d="<?= UTHENGA_OUTLINE['water'] ?>"/><path class="tm-land" d="<?= UTHENGA_OUTLINE['islands'] ?>"/>
    <?php foreach (UTHENGA_PLACES as $id => $p): [$x, $y] = uthenga_outline_xy(...$p['at']); $main = !empty($p['main']) ? (isset($p['city']) && $id !== 'goshen-city' ? 2 : 1) : 0; ?><a href="<?= BASE_URL . uthenga_place_url($id) ?>" data-place="<?= $id ?>" data-x="<?= $x ?>" data-y="<?= $y ?>" data-main="<?= $main ?>" data-kinds="<?= implode(' ', $p['k']) ?>"<?= isset($p['city']) ? ' class="is-city"' : '' ?> transform="translate(<?= $x ?> <?= $y ?>)"><circle class="tm-hit" r="16"/><circle class="tm-dot" r="6"/><text class="tm-n" y="4.5" text-anchor="middle"></text><text class="tm-name" x="11" y="5"<?= $main ? '' : ' style="display:none"' ?>><?= e($p['n']) ?></text></a>
    <?php endforeach; ?></svg>
    <div class="tm-zoom"><button type="button" data-go="in" aria-label="Closer">+</button><button type="button" data-go="out" aria-label="Further away">−</button><button type="button" data-go="all" class="tm-whole">Whole map</button></div></div>
    <p class="tm-tip">Tap a number to go closer, or a dot to see the place.</p>
    <div class="tm-pick" aria-live="polite" hidden></div>
    <p class="tm-from">Map shape from <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a></p>
  </div>
  <div class="tm-list">
    <p class="tm-none" hidden>No place here fits that. Try another word, or <a href="<?= BASE_URL ?>ai/chat.php">ask Uthenga AI</a>.</p>
    <?php foreach ($regions as $region => $reach): ?><section><h2><?= $region ?></h2><p class="tm-reach"><?= $reach ?></p><ul>
      <?php foreach (UTHENGA_PLACES as $id => $p): if ($p['r'] !== $region) continue; $f = array_filter($sale[$id] ?? [], static fn(array $s): bool => stripos($p['n'], $s[1]) !== false); ?>
        <li id="<?= $id ?>" data-near="<?= e($p['d']) ?> district" data-words="<?= e(strtolower($p['n'] . ' ' . $p['d'] . ' ' . $p['line'] . ' ' . ($p['city'] ?? '') . ' ' . implode(' ', $p['q']))) ?>"><a class="tm-card" href="<?= BASE_URL . uthenga_place_url($id) ?>"><img src="<?= e(BASE_URL . uthenga_place_photo($id, true)) ?>" width="540" height="360" alt="" loading="lazy"><strong><?= e($p['n']) ?></strong></a>
          <small><?= e($p['city'] ?? $p['d'] . ' district') ?></small><p><?= e($p['line']) ?></p>
          <?php if ($f): ?><p class="tm-book"><?php
            if ($s = $f['accommodation'] ?? null) echo '<a href="' . BASE_URL . 'hotels.php?q=' . rawurlencode($s[1]) . '">' . $s[0] . ($s[0] === 1 ? ' place' : ' places') . ' to stay</a>';
            if ($s = $f['event'] ?? null) echo '<a href="' . BASE_URL . 'events.php?q=' . rawurlencode($s[1]) . '">' . $s[0] . ($s[0] === 1 ? ' event' : ' events') . '</a>';
            if ($s = $f['tour'] ?? null) echo '<a href="' . BASE_URL . 'tours.php?q=' . rawurlencode($s[1]) . '">' . $s[0] . ($s[0] === 1 ? ' tour' : ' tours') . '</a>';
          ?></p><?php endif; ?></li>
      <?php endforeach; ?></ul></section><?php endforeach; ?>
  </div>
</div>

<?php ut_best_2027(); ?>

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

<?php require __DIR__ . '/includes/footer.php';
