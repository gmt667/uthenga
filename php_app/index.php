<?php
/**
 * Uthenga — public homepage.
 * Everything listed here is live marketplace data; an empty section says so.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/tie/bootstrap.php';
require_once __DIR__ . '/includes/public_components.php';

$legacySearch = trim((string) ($_GET['q'] ?? ''));
if ($legacySearch !== '') redirect(BASE_URL . 'search.php?q=' . rawurlencode($legacySearch));

$pageTitle = 'Buses, taxis, events and stays in Malawi';
$activeNav = 'home';
$pageStyles = ['assets/css/home.css'];
$today = date('Y-m-d');

/* Upcoming events, soonest first, filtered on the page by group. */
$events = [];
foreach (marketplace_fetch_events('', 0, false) as $event) {
    $meta = json_decode((string) ($event['meta'] ?? '{}'), true) ?: [];
    if (($meta['date'] ?? '') < $today) continue;
    $category = trim((string) ($meta['category'] ?? ''));
    $groups = [];
    foreach (uthenga_event_groups() as $key => $definition) {
        if (in_array($category, $definition['categories'], true)) $groups[] = $key;
    }
    $events[] = $event + ['date' => $meta['date'], 'time' => (string) ($meta['time'] ?? ''), 'category' => $category, 'groups' => $groups];
}
usort($events, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);
$usedGroups = array_unique(array_merge([], ...array_column($events, 'groups')));
$guide = array_slice($events, 0, 24);

/* Next buses: real departures that still have seats. */
$departures = [];
if (UthengaTieFeatureFlags::enabled('bus_operations') && uthenga_table_exists('tie_bus_departures')) {
    try {
        foreach ((new UthengaTieKernel())->busOperations->searchDepartures([])['departures'] as $departure) {
            $seats = array_sum(array_column($departure['seat_classes'], 'remaining_seats'));
            if ($seats > 0) $departures[] = $departure + ['seats' => $seats, 'fare' => min(array_column($departure['seat_classes'], 'price'))];
            if (count($departures) === 6) break;
        }
    } catch (Throwable $error) {
        error_log('[Uthenga home] Departures unavailable: ' . $error->getMessage());
    }
}
$routes = $departures ? [] : array_slice(marketplace_fetch_transport_routes('', 6, false), 0, 6);
$stays = array_slice(marketplace_fetch_properties('', 5, false), 0, 5);

/* Listings along the country, north to south. */
$stops = [];
foreach (['Karonga', 'Mzuzu', 'Kasungu', 'Lilongwe', 'Mangochi', 'Zomba', 'Blantyre', 'Mulanje'] as $city) {
    $count = dbCount('SELECT COUNT(*) FROM listings WHERE is_active = 1 AND (location LIKE ? OR title LIKE ?)', ["%{$city}%", "%{$city}%"]);
    $stops[] = ['city' => $city, 'count' => $count];
}
$places = array_column($stops, 'city');

require_once __DIR__ . '/includes/header.php';
?>

<section class="ut-hero">
  <div class="ut-wrap ut-hero__grid">
    <div class="ut-hero__copy">
      <h1>Malawi is closer than you think.</h1>
      <p>Book the bus, the taxi, the show and the room in one place.</p>
    </div>
    <img class="ut-hero__host" src="<?= BASE_URL ?>assets/images/uthenga-hero-host.webp?v=<?= uthenga_asset_version('assets/images/uthenga-hero-host.webp') ?>" alt="Smiling Uthenga host in a branded T-shirt" width="869" height="1000" fetchpriority="high">
  </div>
  <div class="ut-wrap ut-hero__finder"><?php ut_finder('bus', $places); ?></div>
</section>

<section class="ut-section" id="events">
  <div class="ut-wrap">
    <header class="ut-head">
      <h2>What's on</h2>
      <a href="<?= BASE_URL ?>events.php">All events</a>
    </header>
    <?php if ($guide): ?>
      <?php if (count($usedGroups) > 1): ?>
      <div class="ut-filter" role="group" aria-label="Filter events">
        <button type="button" aria-pressed="true" data-group="">Everything</button>
        <?php foreach (uthenga_event_groups() as $key => $group): if (!in_array($key, $usedGroups, true)) continue; ?>
          <button type="button" aria-pressed="false" data-group="<?= e($key) ?>"><?= e($group['label']) ?></button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <ol class="ut-gigs" data-gigs><?php foreach ($guide as $event) ut_event_row($event); ?></ol>
    <?php else: ?>
      <p class="ut-empty">No upcoming events are listed right now. <a href="<?= BASE_URL ?>vendor/register.php">List yours</a> and it will appear here.</p>
    <?php endif; ?>
  </div>
</section>

<section class="ut-board" id="transport">
  <div class="ut-wrap">
    <header class="ut-head">
      <h2>Leaving soon</h2>
      <a href="<?= BASE_URL ?>bus-tickets.php">All departures</a>
    </header>
    <?php if ($departures): ?>
    <table>
      <thead><tr><th scope="col">Departs</th><th scope="col">To</th><th scope="col">From</th><th scope="col">Operator</th><th scope="col">Seats left</th><th scope="col">Fare</th></tr></thead>
      <tbody>
      <?php foreach ($departures as $d): $at = (new DateTimeImmutable($d['departure_at']))->setTimezone(new DateTimeZone('Africa/Blantyre')); ?>
        <tr>
          <td data-label="Departs"><b><?= $at->format('H:i') ?></b> <?= $at->format('D j M') ?></td>
          <td data-label="To"><a href="<?= BASE_URL ?>bus-tickets.php?from=<?= rawurlencode($d['origin']) ?>&amp;to=<?= rawurlencode($d['destination']) ?>&amp;date=<?= gmdate('Y-m-d', $at->getTimestamp()) ?>"><?= e($d['destination']) ?></a></td>
          <td data-label="From"><?= e($d['origin']) ?></td>
          <td data-label="Operator"><?= e($d['operator']) ?></td>
          <td data-label="Seats left"><?= (int) $d['seats'] ?></td>
          <td data-label="Fare"><?= e(formatMWK((float) $d['fare'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php elseif ($routes): ?>
      <p class="ut-board__note">No departures are on sale this minute. These operators run regularly:</p>
      <ul class="ut-routes"><?php foreach ($routes as $route): ?><li><a href="<?= e($route['detail_url']) ?>"><strong><?= e($route['title']) ?></strong><span><?= e($route['price_label']) ?></span></a></li><?php endforeach; ?></ul>
    <?php else: ?>
      <p class="ut-board__note">No departures are on sale this minute. Check back soon.</p>
    <?php endif; ?>
    <ul class="ut-ways">
      <li><a href="<?= BASE_URL ?>mbanda/index.php"><strong>Quick Taxi</strong><span>Share a ride, or offer the empty seats in your car.</span></a></li>
      <li><a href="<?= BASE_URL ?>airport-transfer.php"><strong>Airport transfer</strong><span>Flat fares from Chileka and Kamuzu International.</span></a></li>
      <li><a href="<?= BASE_URL ?>car-rental.php"><strong>Car rental</strong><span>Drive yourself, or hire a driver too.</span></a></li>
    </ul>
  </div>
</section>

<?php if ($stays): ?>
<section class="ut-section" id="stays">
  <div class="ut-wrap">
    <header class="ut-head">
      <h2>Places to stay</h2>
      <a href="<?= BASE_URL ?>hotels.php">All stays</a>
    </header>
    <ul class="ut-stays ut-stays--<?= min(5, count($stays)) ?>">
      <?php foreach ($stays as $stay): ?>
      <li><a href="<?= e($stay['detail_url']) ?>">
        <img src="<?= e($stay['image']) ?>" alt="" loading="lazy">
        <strong><?= e($stay['title']) ?></strong>
        <span><?= e($stay['location']) ?></span>
        <span class="ut-stays__price"><?= e($stay['price_label']) ?></span>
      </a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>

<section class="ut-road" aria-labelledby="road-title">
  <div class="ut-wrap">
    <h2 id="road-title">Pick a stop, north to south</h2>
    <ol>
      <?php foreach ($stops as $stop): ?>
      <li class="<?= $stop['count'] ? 'has-listings' : '' ?>"><a href="<?= BASE_URL ?>search.php?q=<?= rawurlencode($stop['city']) ?>">
        <strong><?= e($stop['city']) ?></strong>
        <span><?= $stop['count'] ? $stop['count'] . ' ' . ($stop['count'] === 1 ? 'listing' : 'listings') : 'Nothing yet' ?></span>
      </a></li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

<section class="ut-amai">
  <div class="ut-wrap ut-amai__grid">
    <div>
      <h2>Not sure where to start? Ask Amai.</h2>
      <p>Amai is our AI travel assistant. She knows what is listed on Uthenga and can put a trip and a budget together with you. You always confirm before anything is booked.</p>
    </div>
    <ul>
      <?php foreach (['What gospel events are coming up?', 'Plan a weekend at Lake Malawi for a family of four', 'What does a trip from Lilongwe to Zomba cost?', 'Find me a quiet lodge near Blantyre'] as $question): ?>
      <li><a href="<?= BASE_URL ?>ai/chat.php?q=<?= rawurlencode($question) ?>"><?= e($question) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<aside class="ut-promo ut-wrap" data-promo hidden aria-label="Sponsored">
  <img alt="" data-promo-image hidden>
  <div><small data-promo-sponsor></small><strong data-promo-title></strong><p data-promo-text></p></div>
  <a class="btn btn-secondary" data-promo-link rel="sponsored noopener"></a>
</aside>

<section class="ut-vendor">
  <div class="ut-wrap ut-vendor__grid">
    <h2>Run buses, taxis, events or rooms?</h2>
    <p>List your business, sell tickets with QR check-in, and see every booking and payment in one dashboard.</p>
    <a class="btn btn-lg ut-vendor__cta" href="<?= BASE_URL ?>vendor/register.php">List your business</a>
  </div>
</section>

<?php $pageFooterScripts = ['assets/js/home.js']; require_once __DIR__ . '/includes/footer.php'; ?>
