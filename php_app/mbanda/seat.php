<?php
/** A passenger's ticket for a shared taxi. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/shared_taxi.php';
requireCustomer();
$id = trim((string) ($_GET['id'] ?? ''));
$b = dbQueryOne('SELECT * FROM ride_sharing_bookings WHERE id = ? AND passenger_id = ?', [$id, (string) $_SESSION['user_id']]);
$trip = $b ? UthengaTaxi::trip((string) $b['trip_id']) : null;
if (!$trip) { require __DIR__ . '/../404.php'; exit; }
$problem = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        UthengaTaxi::cancelSeats($id, (string) $_SESSION['user_id']);
        redirect(BASE_URL . 'mbanda/seat.php?id=' . rawurlencode($id));
    } catch (RuntimeException $error) { $problem = $error->getMessage(); }
}
$at = strtotime($trip['departure_datetime']);
$off = $b['status'] === 'cancelled' ? 'Cancelled' : ($b['boarded_at'] ? 'Used' : ($trip['status'] === 'completed' ? 'Finished' : ''));
$phone = preg_replace('/[^\d+]/', '', (string) $trip['driver_phone']);
renderDashboardChromeStart(['title' => UthengaTaxi::name($trip), 'active' => 'dashboard.php', 'scripts' => ['assets/js/qrcode-generator.js']]);
?>
<div class="tk-page"><div class="tk-column">
  <p class="tk-bar"><a href="<?= BASE_URL ?>dashboard.php">All my tickets</a><button type="button" class="ut-link" onclick="print()">Print or save as PDF</button></p>
  <?php if ($problem !== ''): ?><div class="alert alert-error" role="alert"><?= e($problem) ?></div><?php endif; ?>
  <article class="tk tk--transport<?= $off !== '' ? ' is-off' : '' ?>">
    <div class="tk-main"><h1 class="sr-only"><?= e(UthengaTaxi::name($trip)) ?></h1>
      <?php if (!empty($trip['image_url'])): ?><img class="tk-photo" src="<?= e($trip['image_url']) ?>" alt=""><?php endif; ?>
      <div class="tk-route"><p><b><?= date('H:i', $at) ?></b><strong><?= e($trip['pickup_location']) ?></strong></p>
        <svg viewBox="0 0 300 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0 20H300" stroke="currentColor" stroke-width="22"/><path d="M8 20H300" stroke="#fff" stroke-width="3" stroke-dasharray="16 12"/></svg>
        <p><b></b><strong><?= e($trip['destination']) ?></strong></p></div>
      <p class="tk-when"><?= date('l j F Y', $at) ?></p>
      <dl class="tk-facts"><div><dt>Name</dt><dd><?= e($b['passenger_name']) ?></dd></div><div><dt>Seats</dt><dd><?= (int) $b['seats_booked'] ?></dd></div><div><dt>Pay the driver</dt><dd><?= formatMWK((float) $b['total_price']) ?></dd></div>
        <div><dt>Driver</dt><dd><?= e($trip['driver_name']) ?></dd></div><div><dt>Car</dt><dd><?= e(ucfirst(UthengaTaxi::car($trip))) ?></dd></div><div><dt>Number plate</dt><dd><?= e((string) $trip['vehicle_reg']) ?></dd></div></dl></div>
    <div class="tk-stub"><?php if ($off !== ''): ?><p class="tk-off"><?= $off ?></p><?php else: ?><div class="qr-code" data-qr="<?= e(UthengaTaxi::code($b)) ?>" role="img" aria-label="Boarding code"></div><p>Show this to the driver. It works once.</p><?php endif; ?>
      <p class="tk-no"><?= e($b['booking_code']) ?></p><img src="<?= BASE_URL ?>assets/images/favicon.png" alt="Uthenga" width="34" height="34"></div>
  </article>
  <?php if ($off === ''): ?><p class="tk-bar"><?php if ($phone !== ''): ?><a href="tel:<?= e($phone) ?>">Call the driver</a><?php endif; ?>
    <?php if ($at > uthenga_malawi_now()): ?><form data-confirm="Cancel your seats? It is free." method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button class="ut-link">Cancel my seats</button></form><?php endif; ?></p><?php endif; ?>
</div></div>
<?php renderDashboardChromeEnd();
