<?php
/** One airport driver or hired car, from asking to paying to the day itself. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/dashboard_shell.php';
require_once __DIR__ . '/includes/ride_requests.php';
requireCustomer();
$id = trim((string) ($_GET['id'] ?? ''));
$booking = dbQueryOne('SELECT * FROM bookings WHERE id = ? AND customer_id = ?', [$id, (string) $_SESSION['user_id']]);
$ride = $booking ? UthengaRides::find($id) : null;
if (!$ride) { require __DIR__ . '/404.php'; exit; }
$problem = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    try { UthengaRides::decline($id, 'You cancelled this. You have not been charged.'); redirect(BASE_URL . 'ride.php?id=' . rawurlencode($id)); }
    catch (RuntimeException $error) { $problem = $error->getMessage(); }
}
$state = UthengaRides::state($ride, $booking);
$dates = date('l j F Y', strtotime($ride['from'])) . ($ride['to'] !== $ride['from'] ? ' to ' . date('l j F', strtotime($ride['to'])) : '');
renderDashboardChromeStart(['title' => $ride['title'], 'active' => 'dashboard.php']);
?>
<?php if ($problem !== ''): ?><div class="alert alert-error" role="alert"><?= e($problem) ?></div><?php endif; ?>
<div class="py-slip" style="margin:0">
  <h1><?= ['asked' => 'We are arranging this', 'confirmed' => 'Ready for you to pay', 'paid' => 'Paid and confirmed', 'closed' => 'Cancelled'][$state] ?></h1>
  <p class="py-total"><?= formatMWK($ride['fare']) ?></p>
  <p><strong><?= e($dates . ($ride['time'] !== '' ? ', ' . $ride['time'] : '')) ?></strong><br><?= e($ride['where']) ?><br><?= e($ride['about']) ?></p>
  <?php if ($ride['driver_name'] && in_array($state, ['confirmed', 'paid'], true)): ?><p>Your driver is <strong><?= e($ride['driver_name']) ?></strong>.<?php if ($state === 'paid'): ?> Call <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $ride['driver_phone'])) ?>"><?= e($ride['driver_phone']) ?></a>.<?php else: ?> You get their number when you have paid.<?php endif; ?></p><?php endif; ?>
  <?php if ($ride['office_note']): ?><p><?= e($ride['office_note']) ?></p><?php endif; ?>
  <?php if ($state === 'asked'): ?><p>We will tell you here as soon as it is confirmed. You have not paid anything.</p><?php endif; ?>
  <?php if ($state === 'confirmed'): ?><p><a class="btn btn-primary" href="<?= BASE_URL ?>pay.php?type=<?= $ride['kind'] ?>&amp;id=<?= rawurlencode($id) ?>">Pay <?= formatMWK($ride['fare']) ?></a></p><?php endif; ?>
  <p class="cx-none">Reference <?= e($id) ?></p>
  <?php if (in_array($state, ['asked', 'confirmed'], true)): ?><form data-confirm="Cancel this request?" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button class="ut-link">Cancel this request</button></form><?php endif; ?>
</div>
<?php renderDashboardChromeEnd();
