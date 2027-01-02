<?php
/**
 * Uthenga — events directory: filters, gig guide and map
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';

$pageTitle = 'Events in Malawi';
$activeNav = 'events';
$pageStyles = ['assets/css/home.css'];

// Search & filter parameters
$search      = trim($_GET['q'] ?? '');
$location    = trim($_GET['location'] ?? '');
$category    = trim($_GET['category'] ?? '');
$datePreset  = trim($_GET['date_preset'] ?? '');
$minPrice    = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float) $_GET['min_price'] : null;
$maxPrice    = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float) $_GET['max_price'] : null;
$free        = isset($_GET['free'])     && $_GET['free']     === '1';
$paid        = isset($_GET['paid'])     && $_GET['paid']     === '1';
$upcoming    = isset($_GET['upcoming']) && $_GET['upcoming'] === '1';
$featured    = isset($_GET['featured']) && $_GET['featured'] === '1';
$viewMode    = ($_GET['view'] ?? 'grid') === 'map' ? 'map' : 'grid';
$hasActiveFilters = $search !== '' || $location !== '' || $category !== '' || $datePreset !== '' || $minPrice !== null || $maxPrice !== null || $free || $paid || $upcoming || $featured;

// Use AI-ranked events (falls back to latest when no analytics data exists)
$listings = marketplace_fetch_ranked_events($search, 0, ($search === ''));
// The search on the home page sends both in one: sports.football
if (is_string($_GET['group'] ?? null) && str_contains($_GET['group'], '.')) [$_GET['group'], $_GET['type']] = explode('.', $_GET['group'], 2);
$group = isset(UTHENGA_EVENT_KINDS[$_GET['group'] ?? '']) ? (string) $_GET['group'] : '';
$sub = $group !== '' && isset(UTHENGA_EVENT_KINDS[$group][1][$_GET['type'] ?? '']) ? (string) $_GET['type'] : '';
$league = $group === 'sports' && isset(UTHENGA_COMPETITIONS[$_GET['league'] ?? '']) ? (string) $_GET['league'] : '';
if ($league !== '' && $sub === '') $sub = UTHENGA_COMPETITIONS[$league][1];

// What other people sell answers to the same filters as our own events.
foreach (uthenga_whats_on(['dated' => true]) as $w) {
    $w = uthenga_whats_on_as_event($w);
    if ($search !== '' && stripos($w['title'] . ' ' . $w['description'] . ' ' . $w['location'], $search) === false) continue;
    $listings[] = $w + ['meta' => json_encode(['date' => $w['date'], 'until' => $w['until'], 'category' => $w['category'], 'time' => $w['time']])];
}
$allLocations = uthenga_towns_in($listings);

// Apply catalogue filters to the authoritative active event results.
$today = new DateTimeImmutable(uthenga_malawi('Y-m-d')); // the day in Malawi, not on the server
$listings = array_values(array_filter($listings, static function (array $event) use ($location, $category, $datePreset, $minPrice, $maxPrice, $free, $paid, $upcoming, $featured, $today): bool {
    $meta = json_decode((string) ($event['meta'] ?? '{}'), true) ?: [];
    $price = (float) ($event['price_amount'] ?? $meta['standardTicketPrice'] ?? 0);
    $unknown = isset($event['elsewhere']) && $event['price_amount'] === null;
    if ($unknown && ($minPrice !== null || $maxPrice !== null || $free)) return false; // no price given, so it cannot be said to fit
    $eventDate = !empty($meta['date']) ? DateTimeImmutable::createFromFormat('!Y-m-d', (string) $meta['date']) : false;

    $lastDay = !empty($meta['until']) ? new DateTimeImmutable((string) $meta['until']) : $eventDate; // a festival counts on each of its days

    if ($location !== '' && stripos((string) ($event['location'] ?? ''), $location) === false) return false;
    if ($category !== '' && strcasecmp(trim((string) ($meta['category'] ?? '')), $category) !== 0) return false;
    if ($minPrice !== null && $price < $minPrice) return false;
    if ($maxPrice !== null && $price > $maxPrice) return false;
    if ($free && !$paid && $price > 0) return false;
    if ($paid && !$free && $price <= 0) return false;
    if ($featured && empty($event['featured'])) return false;
    if ($upcoming && (!$eventDate || $lastDay < $today)) return false;

    if ($datePreset !== '') {
        if (!$eventDate) return false;
        $rangeEnd = match ($datePreset) {
            'today' => $today,
            'this_week', 'weekend' => $today->modify('sunday this week'),
            'this_month' => $today->modify('last day of this month'),
            'next_month' => $today->modify('last day of next month'),
            default => null,
        };
        if ($datePreset === 'weekend' && $lastDay < $today->modify('saturday this week')) return false;
        if ($datePreset === 'next_month' && $lastDay < $today->modify('first day of next month')) return false;
        if ($rangeEnd && ($lastDay < $today || $eventDate > $rangeEnd)) return false;
    }
    return true;
}));

/* Upcoming first, soonest on top. Past events stay reachable but separate. */
$rows = [];
$past = [];
foreach ($listings as $event) {
    $meta = json_decode((string) ($event['meta'] ?? '{}'), true) ?: [];
    $eventDate = (string) ($meta['date'] ?? '');
    if (!DateTimeImmutable::createFromFormat('!Y-m-d', $eventDate)) continue;
    $event = isset($event['elsewhere']) ? $event : uthenga_event_sorted($event + ['date' => $eventDate]);
    if (((string) ($meta['until'] ?? '') ?: $eventDate) >= $today->format('Y-m-d')) $rows[] = $event;
    elseif (!preg_match('/^(?:evt-\d+|smp-)/', (string) $event['id'])) $past[] = $event; // our samples never took place
}
usort($rows, static fn(array $a, array $b): int => [$a['date'], uthenga_event_time($a) ?: '99'] <=> [$b['date'], uthenga_event_time($b) ?: '99']);
usort($past, static fn(array $a, array $b): int => $b['date'] <=> $a['date']);

/* How many of each kind fit the other choices, then only the kind that was chosen. */
$counts = array_count_values(array_merge([], ...array_column($rows, 'groups')));
$everything = count($rows);
$allShows = array_values(array_filter($rows, static fn(array $ev): bool => empty($ev['sides'])));
$inside = [];
foreach ($rows as $ev) foreach ($ev['subs'] as $g => $k) $inside[$g][$k] = ($inside[$g][$k] ?? 0) + 1;
$inGroup = static fn(array $ev): bool => $group === '' || in_array($group, $ev['groups'], true);
$rows = array_values(array_filter($rows, $inGroup));
$subCounts = $group !== '' ? array_count_values(array_filter(array_map(static fn(array $ev): string => $ev['subs'][$group] ?? '', $rows))) : [];
$groupTotal = count($rows);
if ($sub !== '') $rows = array_values(array_filter($rows, static fn(array $ev): bool => ($ev['subs'][$group] ?? '') === $sub));
$leagues = $group === 'sports' && $sub !== '' ? array_filter(UTHENGA_COMPETITIONS, static fn(array $c): bool => $c[1] === $sub || ($c[1] === '' && in_array($sub, ['football', 'netball', 'basketball'], true))) : [];
$leagueCounts = array_count_values(array_filter(array_column($rows, 'league')));
$subTotal = count($rows);
if ($league !== '') $rows = array_values(array_filter($rows, static fn(array $ev): bool => $ev['league'] === $league));
$keep = array_filter(['q' => $search, 'location' => $location, 'category' => $category, 'date_preset' => $datePreset, 'min_price' => $_GET['min_price'] ?? '', 'max_price' => $_GET['max_price'] ?? '', 'free' => $free ? '1' : ''], static fn($v): bool => (string) $v !== '');
/* What has been: our businesses' own events and the shows we listed, as one. Asked for a kind, only that kind. */
$been = [];
if ($keep === [] && $league === '') {
    foreach ($past as $ev) if ((string) ($ev['image'] ?? '') !== '') $been[] = ['date' => $ev['date'], 'title' => $ev['title'], 'url' => $ev['detail_url'], 'picture' => (string) $ev['image'], 'town' => uthenga_town((string) $ev['location']) ?: (string) $ev['location'], 'ev' => $ev];
    foreach (uthenga_whats_been(40) as $w) $been[] = ['date' => $w['starts_on'], 'title' => uthenga_whats_on_title($w), 'url' => uthenga_whats_on_url($w), 'picture' => uthenga_shop_asset_url((string) $w['image_url']), 'town' => (string) $w['city'], 'ev' => uthenga_whats_on_as_event($w)];
    $been = array_values(array_filter($been, static fn(array $b): bool => $inGroup($b['ev']) && ($sub === '' || ($b['ev']['subs'][$group] ?? '') === $sub)));
    usort($been, static fn(array $a, array $b): int => $b['date'] <=> $a['date']);
    $been = array_slice($been, 0, 15);
}
$matches = array_values(array_filter($rows, static fn(array $ev): bool => !empty($ev['sides'])));
$shows = array_values(array_filter($rows, static fn(array $ev): bool => empty($ev['sides'])));

/* Map pins: only events whose organiser gave real coordinates. */
$pins = [];
$byId = array_column($rows, null, 'id');
if ($byId && uthenga_column_exists('listings', 'gps_lat')) {
    $marks = implode(',', array_fill(0, count($byId), '?'));
    foreach (dbQuery("SELECT id, gps_lat, gps_lng FROM listings WHERE gps_lat IS NOT NULL AND gps_lng IS NOT NULL AND id IN ({$marks})", array_keys($byId)) as $pin) {
        $event = $byId[$pin['id']];
        $pins[] = ['lat' => (float) $pin['gps_lat'], 'lng' => (float) $pin['gps_lng'], 'title' => $event['title'], 'place' => $event['location'], 'url' => $event['detail_url']];
    }
}

$filtering = $keep !== [] || $group !== '';
$to = static fn(array $more = []): string => BASE_URL . 'events.php' . (($q = http_build_query(array_filter($keep + $more))) !== '' ? '?' . $q : '');
$heading = match (true) {
    $league !== '' => UTHENGA_COMPETITIONS[$league][0],
    $sub !== '' => UTHENGA_EVENT_KINDS[$group][1][$sub][0],
    $group !== '' => UTHENGA_EVENT_KINDS[$group][0],
    default => "What's on in Malawi",
};
if ($group !== '') $pageTitle = $heading . ' in Malawi';
$pill = static fn(string $url, string $label, int $n, bool $on): string => '<a href="' . e($url) . '"' . ($on ? ' aria-current="true"' : '') . ($n === 0 ? ' class="is-none"' : '') . '>' . e($label) . ($n ? ' <small>' . $n . '</small>' : '') . '</a>';
require_once __DIR__ . '/includes/header.php';
?>
<section class="ut-lead">
  <div class="ut-wrap">
    <h1><?= e($heading) ?></h1>
    <form class="ut-ticket ev-find" action="<?= BASE_URL ?>events.php" data-filter>
      <?php foreach (['group' => $group, 'type' => $sub, 'league' => $league] as $name => $value): if ($value !== ''): ?><input type="hidden" name="<?= $name ?>" value="<?= e($value) ?>"><?php endif; endforeach; ?>
      <div class="ut-ticket__fields">
        <label class="ut-field"><span>Artist, team or event</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search"></label>
        <label class="ut-field"><span>Where</span><select name="location"><option value="">Anywhere</option><?php foreach ($allLocations as $place): ?><option <?= $place === $location ? 'selected' : '' ?>><?= e($place) ?></option><?php endforeach; ?></select></label>
        <label class="ut-field"><span>When</span><select name="date_preset"><?php foreach (['' => 'Any date', 'today' => 'Today', 'this_week' => 'This week', 'weekend' => 'This weekend', 'this_month' => 'This month', 'next_month' => 'Next month'] as $key => $label): ?><option value="<?= $key ?>" <?= $key === $datePreset ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label class="ut-field"><span>Up to</span><select name="max_price"><option value="">Any price</option><?php foreach ([5000, 10000, 25000, 50000] as $cap): ?><option value="<?= $cap ?>" <?= $maxPrice !== null && (int) $maxPrice === $cap ? 'selected' : '' ?>><?= e(formatMWK((float) $cap)) ?></option><?php endforeach; ?></select></label>
      </div>
      <button class="ut-ticket__stub" type="submit">Search</button>
    </form>
  </div>
</section>

<div class="ev-kinds<?= $group === '' ? ' ev-kinds--phone' : '' ?>"><nav class="ut-wrap" aria-label="Kinds of event">
  <a href="<?= e($to()) ?>"<?= $group === '' ? ' aria-current="page"' : '' ?>>Everything <small><?= $everything ?></small></a>
  <?php foreach (UTHENGA_EVENT_KINDS as $key => [$label]): ?>
    <a href="<?= e($to(['group' => $key])) ?>"<?= $group === $key ? ' aria-current="page"' : '' ?><?= empty($counts[$key]) ? ' class="is-none"' : '' ?>><?= e($label) ?><?= empty($counts[$key]) ? '' : ' <small>' . $counts[$key] . '</small>' ?></a>
  <?php endforeach; ?>
</nav></div>

<?php if ($group === ''): ?>
<details class="ev-index" open><summary>All kinds of event</summary><div class="ut-wrap"><?php foreach (UTHENGA_EVENT_KINDS as $key => [$label, $kinds]): ?>
  <div><h2><a href="<?= e($to(['group' => $key])) ?>"><?= e($label) ?></a><?= empty($counts[$key]) ? '' : ' <small>' . $counts[$key] . '</small>' ?></h2><ul><?php foreach ($kinds as $k => [$name]): $n = $inside[$key][$k] ?? 0; if ($k === 'more' && !$n) continue; ?><li><a href="<?= e($to(['group' => $key, 'type' => $k])) ?>"<?= $n ? '' : ' class="is-none"' ?>><?= e($name) ?><?= $n ? ' <small>' . $n . '</small>' : '' ?></a></li><?php endforeach; ?></ul></div><?php endforeach; ?>
</div></details>
<script>if (innerWidth <= 900) document.querySelector('.ev-index').open = false;</script>
<?php endif; ?>

<section class="ut-section ut-section--tight ev-page">
  <div class="ut-wrap">
    <?php if ($group !== ''): ?>
    <nav class="ev-subs" aria-label="<?= e(UTHENGA_EVENT_KINDS[$group][0]) ?>">
      <?= $pill($to(['group' => $group]), 'All', $groupTotal, $sub === '') ?>
      <?php foreach (UTHENGA_EVENT_KINDS[$group][1] as $key => [$label]): if ($key === 'more' && empty($subCounts[$key]) && $sub !== 'more') continue; echo $pill($to(['group' => $group, 'type' => $key]), $label, $subCounts[$key] ?? 0, $sub === $key); endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if ($leagues): ?>
    <nav class="ev-subs ev-subs--league" aria-label="Leagues and cups">
      <?= $pill($to(['group' => $group, 'type' => $sub]), 'All leagues and cups', $subTotal, $league === '') ?>
      <?php foreach ($leagues as $key => [$label]) echo $pill($to(['group' => $group, 'type' => $sub, 'league' => $key]), $label, $leagueCounts[$key] ?? 0, $league === $key); ?>
    </nav>
    <?php endif; ?>
    <?php if ($keep): ?><p class="ut-count" role="status"><?= count($rows) ?> <?= count($rows) === 1 ? 'fits' : 'fit' ?> your search. <a href="<?= BASE_URL ?>events.php<?= $group !== '' ? '?' . e(http_build_query(array_filter(['group' => $group, 'type' => $sub, 'league' => $league]))) : '' ?>">Clear it</a></p><?php endif; ?>

    <?php if ($shows): $first = $group === '' ? 12 : 24; ?>
      <?php if ($matches): ?><h2 class="sr-only">Events</h2><?php endif; ?>
      <ol class="ev-list"><?php foreach (array_slice($shows, 0, $first) as $event) ut_event_card($event); ?></ol>
      <?php if (count($shows) > $first): ?><details class="ev-more"><summary class="btn btn-secondary">Show <?= count($shows) - $first ?> more</summary><ol class="ev-list"><?php foreach (array_slice($shows, $first) as $event) ut_event_card($event); ?></ol></details><?php endif; ?>
    <?php endif; ?>

    <?php if ($matches): $few = $group === '' ? array_slice($matches, 0, 8) : $matches; ?>
      <?php if ($group === ''): ?><header class="ut-head mc-head"><h2>Next matches</h2><a href="<?= e($to(['group' => 'sports'])) ?>">All <?= count($matches) ?> matches</a></header><?php elseif ($shows): ?><h2 class="mc-head">Matches</h2><?php endif; ?>
      <?php ut_fixtures($few, $league === '', $group === '' || $shows ? 'h3' : 'h2'); ?>
    <?php endif; ?>

    <?php if (!$rows && $league !== ''): ?>
      <p class="ut-empty">No <?= e($heading) ?> matches are listed at the moment. <?php if ($subTotal): ?><a href="<?= e($to(['group' => $group, 'type' => $sub])) ?>">See all <?= mb_strtolower(e(UTHENGA_EVENT_KINDS['sports'][1][$sub][0] ?? 'matches')) ?></a>.<?php endif; ?></p>
    <?php elseif (!$rows && $filtering): ?>
      <p class="ut-empty"><?= $keep ? 'Nothing coming up fits those choices. Try another date, town or price.' : 'Nothing of this kind is listed at the moment.' ?> <a href="<?= BASE_URL ?>events.php">See everything</a>. Organising one? <a href="<?= BASE_URL ?>vendor/register.php">List it on Uthenga</a>.</p>
    <?php elseif (!$rows): ?>
      <p class="ut-empty">No upcoming events are listed yet. Organising one? <a href="<?= BASE_URL ?>vendor/register.php">List it on Uthenga</a>.</p>
    <?php endif; ?>

    <?php if ($pins): ?>
      <h2 class="ut-subhead">On the map</h2>
      <div id="events-map" class="ut-map" role="region" aria-label="Map of events"></div>
      <link rel="stylesheet" href="<?= BASE_URL ?>assets/js/vendor/leaflet/leaflet.css">
      <script src="<?= BASE_URL ?>assets/js/vendor/leaflet/leaflet.js" defer></script>
      <script>
      window.addEventListener('load', function () {
        var box = document.getElementById('events-map'), pins = <?= json_encode($pins, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        if (typeof L === 'undefined') { box.previousElementSibling.remove(); box.remove(); return; }
        var map = L.map(box, { scrollWheelZoom: false });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors', maxZoom: 18 }).addTo(map);
        pins.forEach(function (pin) {
          var link = document.createElement('a'); link.href = pin.url; link.textContent = pin.title;
          var body = document.createElement('div'); body.appendChild(link); body.appendChild(document.createElement('br')); body.appendChild(document.createTextNode(pin.place));
          L.marker([pin.lat, pin.lng]).addTo(map).bindPopup(body);
        });
        map.fitBounds(pins.map(function (pin) { return [pin.lat, pin.lng]; }), { padding: [40, 40], maxZoom: 12 });
      });
      </script>
    <?php endif; ?>

    <?php if (!$rows && $group !== '' && $allShows): ?>
      <h2 class="ut-subhead">Coming up instead</h2>
      <ol class="ev-list"><?php foreach (array_slice($allShows, 0, 4) as $event) ut_event_card($event); ?></ol>
    <?php endif; ?>
    <?php if ($been): $card = static fn(array $b): string => '<li><a href="' . e($b['url']) . '"><img src="' . e($b['picture']) . '" alt="" loading="lazy"><strong>' . e($b['title']) . '</strong><span>' . date('j F', strtotime($b['date'])) . ($b['town'] !== '' ? ', ' . e($b['town']) : '') . '</span></a></li>'; ?>
      <h2 class="ut-subhead">Already been</h2>
      <ul class="wo-more wo-more--been ev-been"><?= implode('', array_map($card, array_slice($been, 0, 5))) ?></ul>
      <?php if (count($been) > 5): ?><details class="ev-more"><summary class="btn btn-secondary">Show <?= count($been) - 5 ?> more</summary><ul class="wo-more wo-more--been ev-been"><?= implode('', array_map($card, array_slice($been, 5))) ?></ul></details><?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
