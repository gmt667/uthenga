<?php
/** Transport: four ways to get there, and what is leaving next. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
$pageTitle = 'Transport in Malawi';
$activeNav = 'transport';
$pageStyles = ['assets/css/home.css'];
$places = array_unique(array_merge(['Lilongwe', 'Blantyre', 'Mzuzu', 'Zomba', 'Karonga', 'Salima', 'Mangochi', 'Kasungu'], array_column(dbQuery("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(meta, '$.routeTo')) AS p FROM listings WHERE listing_type = 'transport' AND is_active = 1"), 'p')));
$departures = ut_next_departures(8);
$picture = BASE_URL . 'assets/images/samples/';
$ways = [
    ['bus-tickets.php', 'Bus', 'Between towns and cities. Pick your trip, pay, and board with the ticket on your phone.', $departures ? 'From ' . formatMWK(min(array_column($departures, 'fare'))) : 'See trips', 'coach-red'],
    ['mbanda/index.php', 'Taxi', 'Share a ride going your way, or offer the empty seats in your own car.', 'See rides', 'minibus'],
    ['airport-transfer.php', 'Airport transfer', 'A driver waiting at Chileka or Kamuzu International, at a price agreed before you fly.', 'Book a pick-up', 'coach-blue'],
    ['car-rental.php', 'Car hire', 'Drive yourself, or hire the driver too.', 'See cars', 'coach-green'],
];
require __DIR__ . '/includes/header.php';
?>
<section class="ut-lead"><div class="ut-wrap"><h1>How are you getting there?</h1><?php ut_finder('bus', array_filter($places)); ?></div></section>
<section class="ut-section"><div class="ut-wrap"><ul class="ut-goes">
  <?php foreach ($ways as [$href, $name, $about, $verb, $image]): ?><li><a href="<?= BASE_URL . $href ?>"><img src="<?= $picture . $image ?>.webp" alt="" loading="lazy"><span><strong><?= e($name) ?></strong><?= e($about) ?></span><b><?= e($verb) ?></b></a></li><?php endforeach; ?>
</ul></div></section>
<?php require_once __DIR__ . '/includes/whats_on.php'; if ($coaches = array_filter(uthenga_whats_on(), static fn(array $o): bool => $o['kind'] === 'bus')): ?><section class="ut-section"><div class="ut-wrap"><h2>Coach fares</h2><ul class="co-firms"><?php foreach ($coaches as $o): ?><li><a href="<?= e(uthenga_whats_on_url($o)) ?>"><strong><?= e($o['title']) ?></strong><span><?= e($o['venue']) ?></span><b><?= $o['price_from'] !== null ? 'From ' . formatMWK((float) $o['price_from']) : 'Ring for fares' ?></b></a></li><?php endforeach; ?></ul></div></section><?php endif; ?>
<section class="ut-board"><div class="ut-wrap"><header class="ut-head"><h2>Leaving soon</h2><a href="<?= BASE_URL ?>bus-tickets.php">All departures</a></header>
  <?php if ($departures) ut_departure_board($departures); else echo '<p class="ut-board__note">No departures are on sale this minute. Check back soon.</p>'; ?>
</div></section>
<?php $pageFooterScripts = ['assets/js/home.js'];
require __DIR__ . '/includes/footer.php';
