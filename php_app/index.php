<?php
/**
 * Uthenga — public homepage.
 * Everything listed here is live marketplace data; an empty section says so.
 */
require_once __DIR__ . '/config.php';
// The compression rule in .htaccess does not reach "/" itself, so the home page packs its own.
if (empty($_SERVER['HTTP_ACCEPT_ENCODING']) && str_starts_with((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'Mozilla/')) {
    ob_start(static function (string $page, int $phase): string {
        if ($phase !== (PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL) || headers_sent() || strlen($page) < 1400) return $page;
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding, User-Agent', false);
        return (string) gzencode($page, 6);
    });
}
require_once __DIR__ . '/includes/tie/bootstrap.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/shop_view.php';

$legacySearch = trim((string) ($_GET['q'] ?? ''));
if ($legacySearch !== '') redirect(BASE_URL . 'search.php?q=' . rawurlencode($legacySearch));

$pageTitle = 'Tickets, rooms, buses, tours and drinks in Malawi';
$activeNav = 'home';
$pageStyles = ['assets/css/home.css', 'assets/css/video.css'];
$today = uthenga_malawi('Y-m-d');

/* Upcoming events, soonest first, filtered on the page by group. */
$events = [];
foreach (marketplace_fetch_events('', 0, false) as $event) {
    $meta = json_decode((string) ($event['meta'] ?? '{}'), true) ?: [];
    if (($meta['date'] ?? '') < $today) continue;
    $events[] = uthenga_event_sorted($event + ['date' => $meta['date'], 'time' => (string) ($meta['time'] ?? '')]);
}
usort($events, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);
foreach (uthenga_whats_on(['dated' => true]) as $w) $events[] = uthenga_whats_on_as_event($w);
usort($events, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);
$usedGroups = array_unique(array_merge([], ...array_column($events, 'groups')));
// The first rows of every kind, so that no filter opens on an empty list.
$guide = [];
foreach (array_merge([''], $usedGroups) as $g) foreach (array_slice(array_filter($events, static fn(array $ev): bool => $g === '' || in_array($g, $ev['groups'], true)), 0, 8) as $ev) $guide[$ev['id']] = $ev;
usort($guide, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);
// A round of the league is eight matches on one day. With nothing chosen, two of them are enough.
$matches = 0;
foreach ($guide as $i => $ev) if ($ev['sides'] && ++$matches > 2) $guide[$i]['extra'] = true;

/* Next buses: real departures that still have seats. */
$departures = ut_next_departures(6);
$routes = $departures ? [] : array_slice(marketplace_fetch_transport_routes('', 6, false), 0, 6);
// Only what can really be booked gets a place on the front page.
$stays = array_slice(uthenga_open_first(marketplace_fetch_properties('', 0, false), true), 0, 5);
$tours = array_slice(uthenga_open_first(marketplace_fetch_tours('', 0, false), true), 0, 3);
// Beer and spirits are shown here only to someone who has said they are 18.
$drinks = array_slice(array_filter(uthenga_shop_products(['sort' => 'featured']), static fn(array $p): bool => (int) $p['stock_quantity'] > 0 && (($_SESSION['shop_adult'] ?? null) === 1 || !uthenga_shop_has_alcohol([$p]))), 0, 6);

/* Listings along the country, north to south. */
$stops = [];
foreach (['Karonga', 'Mzuzu', 'Kasungu', 'Lilongwe', 'Mangochi', 'Zomba', 'Blantyre', 'Mulanje'] as $city) {
    $count = dbCount('SELECT COUNT(*) FROM listings WHERE is_active = 1 AND (location LIKE ? OR title LIKE ?)', ["%{$city}%", "%{$city}%"]);
    $stops[] = ['city' => $city, 'count' => $count];
}
$places = array_column($stops, 'city');

$posters = uthenga_hero_posters(12);
require_once __DIR__ . '/includes/hero_photos.php';
$photos = uthenga_hero_photos_mixed();
require_once __DIR__ . '/includes/videos.php';
$films = ut_videos(array_column($posters, 'id'));
require_once __DIR__ . '/includes/header.php';
?>

<section class="ut-hero<?= $posters || $photos ? ' ut-hero--posters' : '' ?><?= $photos ? ' ut-hero--photos' : '' ?>" data-posters>
  <?php if ($photos): ?><div class="ut-hero__photos" aria-hidden="true"><?php foreach ($photos as $i => $photo) ut_hero_photo($photo, $i === 0); ?></div>
  <?php elseif ($posters): $wash = static fn(array $p): string => UTHENGA_WHATS_ON_KINDS[$p['elsewhere']['kind']][2][crc32((string) $p['id']) % count(UTHENGA_WHATS_ON_KINDS[$p['elsewhere']['kind']][2])][0]; ?><div class="ut-hero__wash" aria-hidden="true"><?php foreach ($posters as $i => $poster): ?><?php if ($poster['image_url']): ?><img src="<?= e(uthenga_shop_asset_url((string) $poster['image_url'])) ?>" alt="" <?= $i ? 'loading="lazy"' : 'class="is-on"' ?>><?php else: ?><span style="background:<?= e($wash($poster)) ?>"<?= $i ? '' : ' class="is-on"' ?>></span><?php endif; ?><?php endforeach; ?></div><?php endif; ?>
  <div class="ut-wrap ut-hero__grid">
    <div class="ut-hero__copy">
      <h1>Malawi is closer than you think.</h1>
      <p>Buy tickets for shows and matches, book a bus, a taxi, a room or a tour, and have drinks brought to your door.</p>
    </div>
    <?php if ($posters): ?>
    <div class="ut-bill">
      <ol class="ut-bill__stage"><?php foreach ($posters as $i => $poster): ?>
        <li<?= $i ? ' hidden' : ' class="is-on"' ?>><a href="<?= e($poster['url']) ?>"<?= $poster['image_url'] ? '' : ' aria-label="' . e($poster['title']) . '"' ?>><?php if ($poster['image_url']): ?><img src="<?= e(uthenga_shop_asset_url((string) $poster['image_url'])) ?>" alt="<?= e($poster['title']) ?>" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>><?php else: ?><?= ut_poster($poster['elsewhere']) ?><?php endif; ?></a>
          <p><strong><?= e($poster['title']) ?></strong><span><?= e((string) $poster['location']) ?><?= !empty($poster['date']) ? ', ' . date('j F', strtotime($poster['date'])) : '' ?></span><?php if ($poster['boosted']): ?><small>Promoted</small><?php endif; ?></p>
          <a class="btn btn-primary ut-bill__buy" href="<?= e($poster['url']) ?>"><?= e($poster['verb']) ?><span class="sr-only">: <?= e($poster['title']) ?></span></a><?php if ($film = $films[$poster['id']] ?? null): ?> <a class="btn ut-bill__video" href="<?= e(ut_video_link($film)) ?>" target="_blank" rel="noopener" data-video="<?= e($film['youtube_id']) ?>" data-video-big data-name="<?= e($film['title'] ?: $poster['title']) ?>"><?= ut_video_play() ?> Watch video<span class="sr-only">: <?= e($poster['title']) ?></span></a><?php endif; ?></li>
      <?php endforeach; ?></ol>
      <?php if (count($posters) > 1): ?><button type="button" class="ut-bill__pause" aria-label="Stop the slideshow" title="Stop the slideshow" hidden><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path class="ut-bill__stop" d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/><path class="ut-bill__go" d="M8 5l11 7-11 7z"/></svg></button><div class="ut-bill__pick" role="group" aria-label="Choose a poster"><?php foreach ($posters as $i => $poster): ?><button type="button" aria-pressed="<?= $i ? 'false' : 'true' ?>"><?php if ($poster['image_url']): ?><img src="<?= e(uthenga_shop_asset_url((string) $poster['image_url'])) ?>" alt="<?= e($poster['title']) ?>"><?php else: ?><?= ut_poster($poster['elsewhere'], true) ?><span class="sr-only"><?= e($poster['title']) ?></span><?php endif; ?></button><?php endforeach; ?></div><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="ut-wrap ut-hero__finder"><?php ut_finder('bus', $places); ?></div>
  <?php if ($photos): ?><div class="ut-wrap ut-hero__credit"><?php if (count($photos) > 1 && count($posters) < 2): ?><button type="button" class="ut-bill__pause" aria-label="Stop the slideshow" title="Stop the slideshow" hidden><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path class="ut-bill__stop" d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/><path class="ut-bill__go" d="M8 5l11 7-11 7z"/></svg></button><?php endif; ?><?php foreach ($photos as $i => $photo): ?><p<?= $i ? ' hidden' : '' ?>><?= ut_hero_credit($photo) ?></p><?php endforeach; ?></div><?php endif; ?>
</section>

<?php ut_best_2027(BASE_URL . 'tourism.php'); ?>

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
      <ol class="ev-list" data-gigs><?php foreach ($guide as $event) ut_event_card($event); ?></ol>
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
    <?php ut_departure_board($departures); ?>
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

<?php if ($tours): ?>
<section class="ut-section" id="tours">
  <div class="ut-wrap">
    <header class="ut-head"><h2>Go with a guide</h2><a href="<?= BASE_URL ?>tours.php">All tours</a></header>
    <ul class="ut-stays ut-stays--3"><?php foreach ($tours as $t): $next = uthenga_tour_open_dates($t)[0] ?? ''; ?>
      <li><a href="<?= e($t['detail_url']) ?>"><img src="<?= e($t['image']) ?>" alt="" loading="lazy"><strong><?= e($t['title']) ?></strong><span><?= e($t['location']) ?><?= $next !== '' ? ', next on ' . date('j F', strtotime($next)) : '' ?></span><span class="ut-stays__price"><?= formatMWK(uthenga_from_price($t)) ?> a person</span></a></li>
    <?php endforeach; ?></ul>
  </div>
</section>
<?php endif; ?>

<?php if ($drinks): ?>
<section class="ut-section" id="shop">
  <div class="ut-wrap">
    <header class="ut-head"><h2>Drinks, brought to your door</h2><a href="<?= BASE_URL ?>shop.php">The whole shop</a></header>
    <ul class="ut-drinks"><?php foreach ($drinks as $p): $photo = uthenga_shop_product_image_urls($p, false)[0] ?? ''; ?>
      <li><a href="<?= BASE_URL ?>shop.php?product=<?= rawurlencode((string) $p['slug']) ?>"><span><?= ut_bottle($p) ?><?php if ($photo !== ''): ?><img src="<?= e($photo) ?>" alt="" loading="lazy" onload="this.previousElementSibling.remove()" onerror="this.remove()"><?php endif; ?></span><strong><?= e($p['name']) ?></strong><b><?= uthenga_shop_money((float) $p['price']) ?></b></a></li>
    <?php endforeach; ?></ul>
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
      <h2>Not sure where to start? Ask Uthenga AI.</h2>
      <p>It looks up what is on sale, what is on around Malawi and what things cost today, and knows the country from Karonga to Nsanje. You always confirm before anything is booked.</p>
    </div>
    <ul>
      <?php foreach (['What gospel events are coming up?', 'Plan a weekend at Lake Malawi for a family of four', 'What does a trip from Lilongwe to Zomba cost?', 'Find me a quiet lodge near Blantyre'] as $question): ?>
      <li><a href="<?= BASE_URL ?>ai/chat.php?q=<?= rawurlencode($question) ?>"><?= e($question) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<aside class="ut-promo ut-wrap" data-promo hidden aria-label="Notice">
  <img alt="" data-promo-image hidden>
  <div><strong data-promo-title></strong><p data-promo-text></p></div>
  <a class="btn btn-secondary" data-promo-link rel="noopener"></a>
</aside>

<section class="ut-vendor">
  <div class="ut-wrap ut-vendor__grid">
    <h2>Sell your tickets on Uthenga</h2>
    <p>For events, buses, taxis, tours and rooms. Every buyer gets a ticket with its own code, you check it at the gate with your phone, and you see each booking as it comes in.</p>
    <a class="btn btn-lg ut-vendor__cta" href="<?= BASE_URL ?>vendor/register.php">List your business</a>
  </div>
</section>

<?php $pageFooterScripts = ['assets/js/home.js', 'assets/js/video.js']; require_once __DIR__ . '/includes/footer.php'; ?>
