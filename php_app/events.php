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
$allLocations = array_column(dbQuery("SELECT DISTINCT location FROM listings WHERE listing_type = 'event' AND is_active = 1 AND location <> '' ORDER BY location"), 'location');
$categoriesList = uthenga_event_categories();
$eventGroups = uthenga_event_groups();
$group = isset($eventGroups[$_GET['group'] ?? '']) ? (string) $_GET['group'] : '';
$groupCategories = $group !== '' ? $eventGroups[$group]['categories'] : [];

// Apply catalogue filters to the authoritative active event results.
$today = new DateTimeImmutable('today');
$listings = array_values(array_filter($listings, static function (array $event) use ($location, $category, $datePreset, $minPrice, $maxPrice, $free, $paid, $upcoming, $featured, $today, $groupCategories): bool {
    $meta = json_decode((string) ($event['meta'] ?? '{}'), true) ?: [];
    $price = (float) ($event['price_amount'] ?? $meta['standardTicketPrice'] ?? 0);
    $eventDate = !empty($meta['date']) ? DateTimeImmutable::createFromFormat('!Y-m-d', (string) $meta['date']) : false;

    if ($location !== '' && strcasecmp(trim((string) ($event['location'] ?? '')), $location) !== 0) return false;
    if ($category !== '' && strcasecmp(trim((string) ($meta['category'] ?? '')), $category) !== 0) return false;
    if ($groupCategories && !in_array(trim((string) ($meta['category'] ?? '')), $groupCategories, true)) return false;
    if ($minPrice !== null && $price < $minPrice) return false;
    if ($maxPrice !== null && $price > $maxPrice) return false;
    if ($free && !$paid && $price > 0) return false;
    if ($paid && !$free && $price <= 0) return false;
    if ($featured && empty($event['featured'])) return false;
    if ($upcoming && (!$eventDate || $eventDate < $today)) return false;

    if ($datePreset !== '') {
        if (!$eventDate) return false;
        $rangeEnd = match ($datePreset) {
            'today' => $today,
            'this_week' => $today->modify('sunday this week'),
            'this_month' => $today->modify('last day of this month'),
            default => null,
        };
        if ($rangeEnd && ($eventDate < $today || $eventDate > $rangeEnd)) return false;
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
    $event += ['date' => $eventDate, 'category' => trim((string) ($meta['category'] ?? '')), 'groups' => []];
    if ($eventDate >= $today->format('Y-m-d')) $rows[] = $event; else $past[] = $event;
}
usort($rows, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);
usort($past, static fn(array $a, array $b): int => $b['date'] <=> $a['date']);
$past = array_slice($past, 0, 6);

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

$keep = array_filter(['q' => $search, 'location' => $location, 'category' => $category, 'date_preset' => $datePreset, 'min_price' => $_GET['min_price'] ?? '', 'max_price' => $_GET['max_price'] ?? '', 'free' => $free ? '1' : ''], static fn($v): bool => (string) $v !== '');
$filtering = $keep !== [] || $group !== '';
require_once __DIR__ . '/includes/header.php';
?>
<section class="ut-lead">
  <div class="ut-wrap">
    <h1><?= $group !== '' ? e($eventGroups[$group]['label']) : "What's on in Malawi" ?></h1>
    <form class="ut-ticket" action="<?= BASE_URL ?>events.php">
      <?php if ($group !== ''): ?><input type="hidden" name="group" value="<?= e($group) ?>"><?php endif; ?>
      <div class="ut-ticket__fields">
        <label class="ut-field"><span>Artist, team or event</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search"></label>
        <label class="ut-field"><span>Where</span><select name="location"><option value="">Anywhere</option><?php foreach ($allLocations as $place): ?><option <?= $place === $location ? 'selected' : '' ?>><?= e($place) ?></option><?php endforeach; ?></select></label>
        <label class="ut-field"><span>When</span><select name="date_preset"><?php foreach (['' => 'Any date', 'today' => 'Today', 'this_week' => 'This week', 'this_month' => 'This month'] as $key => $label): ?><option value="<?= $key ?>" <?= $key === $datePreset ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label class="ut-field"><span>Up to</span><select name="max_price"><option value="">Any price</option><?php foreach ([5000, 10000, 25000, 50000] as $cap): ?><option value="<?= $cap ?>" <?= $maxPrice !== null && (int) $maxPrice === $cap ? 'selected' : '' ?>><?= e(formatMWK((float) $cap)) ?></option><?php endforeach; ?></select></label>
      </div>
      <button class="ut-ticket__stub" type="submit">Search</button>
    </form>
  </div>
</section>

<section class="ut-section ut-section--tight">
  <div class="ut-wrap">
    <nav class="ut-filter" aria-label="Kinds of event">
      <a href="<?= BASE_URL ?>events.php<?= $keep ? '?' . e(http_build_query($keep)) : '' ?>" <?= $group === '' ? 'aria-current="page"' : '' ?>>Everything</a>
      <?php foreach ($eventGroups as $key => $definition): ?>
        <a href="<?= BASE_URL ?>events.php?<?= e(http_build_query($keep + ['group' => $key])) ?>" <?= $group === $key ? 'aria-current="page"' : '' ?>><?= e($definition['label']) ?></a>
      <?php endforeach; ?>
    </nav>

    <p class="ut-count" role="status"><?= count($rows) ?> upcoming <?= count($rows) === 1 ? 'event' : 'events' ?><?php if ($filtering): ?>. <a href="<?= BASE_URL ?>events.php">Clear filters</a><?php endif; ?></p>

    <?php if ($rows): ?>
      <ol class="ut-gigs"><?php foreach ($rows as $event) ut_event_row($event); ?></ol>
    <?php elseif ($filtering): ?>
      <p class="ut-empty">Nothing upcoming fits those choices. Try another date or kind of event.</p>
    <?php else: ?>
      <p class="ut-empty">No upcoming events are listed yet. Organising one? <a href="<?= BASE_URL ?>vendor/register.php">List it on Uthenga</a>.</p>
    <?php endif; ?>

    <?php if ($pins): ?>
      <h2 class="ut-subhead">On the map</h2>
      <div id="events-map" class="ut-map" role="region" aria-label="Map of events"></div>
      <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
      <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV/XN/TDI=" crossorigin="" defer></script>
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

    <?php if ($past && !$filtering): ?>
      <h2 class="ut-subhead">Recently finished</h2>
      <ol class="ut-gigs ut-gigs--past"><?php foreach ($past as $event) ut_event_row($event); ?></ol>
    <?php endif; ?>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
