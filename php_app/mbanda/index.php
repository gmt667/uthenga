<?php
require_once __DIR__ . '/../config.php';

$pageTitle = 'Quick Taxi Ride Sharing';
$activeNav = 'mbanda';

require_once __DIR__ . '/../includes/public_components.php';
$pickup = trim($_GET['pickup'] ?? '');
$dest = trim($_GET['destination'] ?? '');

$hasRideSharingTables = uthenga_table_exists('ride_sharing_trips');
$params = [];
$trips = [];
if ($hasRideSharingTables) {
    $sql = "SELECT * FROM ride_sharing_trips WHERE status = 'open' AND departure_datetime >= DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)";
    if ($pickup !== '') {
        $sql .= " AND pickup_location LIKE ?";
        $params[] = '%' . $pickup . '%';
    }
    if ($dest !== '') {
        $sql .= " AND destination LIKE ?";
        $params[] = '%' . $dest . '%';
    }
    $sql .= " ORDER BY departure_datetime ASC";
    $trips = dbQuery($sql, $params);
}

$pageTitle = 'Share a taxi';
$places = ['Karonga', 'Mzuzu', 'Kasungu', 'Lilongwe', 'Salima', 'Mangochi', 'Zomba', 'Blantyre', 'Mulanje'];
$pageStyles = ['assets/css/home.css'];
require_once __DIR__ . '/../includes/header.php';
?>
<section class="ut-lead"><div class="ut-wrap">
  <div class="ut-lead__top"><h1>Share a taxi</h1><?php if (isLoggedIn()): ?><a href="my_bookings.php">My seats</a> <a href="my_trips.php">My rides</a><?php endif; ?></div>
  <?php ut_finder('taxi', $places, ['from' => $pickup, 'to' => $dest]); ?>
</div></section>
<div class="ut-wrap" style="padding-block: 2.5rem 5rem;">
  <header class="ut-head"><h2><?= $pickup !== '' || $dest !== '' ? e(($pickup ?: 'Anywhere') . ' to ' . ($dest ?: 'anywhere')) : 'Rides leaving next' ?></h2><a href="create_trip.php">Offer seats in your car</a></header>
  <?php if (!$trips): ?>
    <p class="ut-empty">No rides <?= $pickup !== '' || $dest !== '' ? 'on that route' : '' ?> right now. Drivers post them as they plan a journey, so look again later<?= $pickup !== '' || $dest !== '' ? ' or <a href="index.php">see every ride</a>' : '' ?>. <a href="<?= BASE_URL ?>bus-tickets.php?<?= http_build_query(array_filter(['from' => $pickup, 'to' => $dest])) ?>">Buses may be running</a>.</p>
  <?php endif; ?>
  <?php foreach ($trips as $trip): $left = max(0, (int) $trip['available_seats'] - (int) $trip['booked_seats']); $at = strtotime((string) $trip['departure_datetime']); ?>
    <article class="bt-trip">
      <p class="bt-trip__when"><b><?= date('H:i', $at) ?></b> <?= date('D j M', $at) ?></p>
      <div class="bt-trip__what"><h3><?= e($trip['pickup_location']) ?> to <?= e($trip['destination']) ?></h3><p>With <?= e($trip['driver_name']) ?>, <?= e(strtolower((string) $trip['vehicle_color']) . ' ' . $trip['vehicle_make'] . ' ' . $trip['vehicle_model']) ?></p><p class="bt-trip__seats"><?= ut_left($left, 'seat', 'taxi.' . $trip['id'] . ':total') ?></p></div>
      <p class="bt-trip__fare"><b><?= formatMWK((float) $trip['price_per_seat']) ?></b> a seat</p>
      <a href="trip_detail.php?id=<?= rawurlencode((string) $trip['id']) ?>" class="btn btn-primary">See ride</a>
    </article>
  <?php endforeach; ?>
</div>
<?php $pageFooterScripts = ['assets/js/home.js'];
require_once __DIR__ . '/../includes/footer.php';
