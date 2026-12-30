<?php
/** One shared taxi trip, and the form to take seats on it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/availability.php';
require_once __DIR__ . '/../includes/shared_taxi.php';
$trip = UthengaTaxi::trip(trim((string) ($_GET['id'] ?? '')));
if (!$trip) { require __DIR__ . '/../404.php'; exit; }
$here = BASE_URL . 'mbanda/trip_detail.php?id=' . rawurlencode($trip['id']);
$customer = isLoggedIn() && hasRole([ROLE_CUSTOMER]);
if (isLoggedIn() && $trip['driver_id'] === $_SESSION['user_id']) redirect(BASE_URL . 'vendor/taxi.php?trip=' . rawurlencode($trip['id']));
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$customer) redirect(BASE_URL . 'login.php?redirect=' . rawurlencode('mbanda/trip_detail.php?id=' . $trip['id']));
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $me = dbQueryOne('SELECT id, name, phone FROM users WHERE id = ?', [$_SESSION['user_id']]);
        redirect(BASE_URL . 'mbanda/seat.php?id=' . rawurlencode(UthengaTaxi::book($trip['id'], $me, (int) ($_POST['seats'] ?? 1), trim((string) ($_POST['note'] ?? '')))));
    } catch (PDOException $problem) { error_log('[Taxi] ' . $problem->getMessage()); $error = 'We could not book that. Please try again.'; }
    catch (RuntimeException $problem) { $error = $problem->getMessage(); }
    $trip = UthengaTaxi::trip($trip['id']);
}
$left = max(0, (int) $trip['available_seats'] - (int) $trip['booked_seats']);
$at = strtotime($trip['departure_datetime']);
$open = in_array($trip['status'], ['open', 'full'], true) && $at > uthenga_malawi_now();
$mine = $customer ? dbQueryOne("SELECT id FROM ride_sharing_bookings WHERE trip_id = ? AND passenger_id = ? AND status <> 'cancelled'", [$trip['id'], $_SESSION['user_id']]) : null;
require_once __DIR__ . '/../includes/share_card.php';
$share = uthenga_share_for('taxi', (string) $trip['id']);
$pageTitle = UthengaTaxi::name($trip);
$activeNav = 'transport';
$pageStyles = ['assets/css/listing.css'];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="ut-wrap tx-page">
  <p><a href="<?= BASE_URL ?>mbanda/index.php">All shared taxis</a></p>
  <div class="tx-grid">
    <div>
      <h1><?= e($trip['pickup_location']) ?> to <?= e($trip['destination']) ?></h1>
      <p class="tx-when"><b><?= date('H:i', $at) ?></b> <?= date('l j F', $at) ?></p>
      <?php if (!empty($trip['image_url'])): ?><img class="tx-photo" src="<?= e($trip['image_url']) ?>" alt="The car"><?php endif; ?>
      <dl class="ut-facts"><div><dt>Driver</dt><dd><?= e($trip['driver_name']) ?></dd></div><div><dt>Car</dt><dd><?= e(ucfirst(UthengaTaxi::car($trip))) ?></dd></div><?php if ($mine && $trip['vehicle_reg']): ?><div><dt>Number plate</dt><dd><?= e($trip['vehicle_reg']) ?></dd></div><?php endif; ?></dl>
      <?php if ($trip['description']): ?><p><?= nl2br(e($trip['description'])) ?></p><?php endif; ?>
    </div>
    <aside class="tx-book">
      <p class="tx-fare"><b><?= formatMWK((float) $trip['price_per_seat']) ?></b> a seat</p>
      <p><?= ut_left($open ? $left : 0, 'seat', 'taxi.' . $trip['id'] . ':total') ?></p>
      <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <?php if ($mine): ?><p>You have seats on this trip.</p><a class="btn btn-primary btn-lg" href="<?= BASE_URL ?>mbanda/seat.php?id=<?= rawurlencode($mine['id']) ?>">Open my ticket</a>
      <?php elseif (!$open || $left < 1): ?><p><?= $trip['status'] === 'cancelled' ? 'The driver cancelled this trip.' : ($at <= uthenga_malawi_now() ? 'This trip has left.' : 'Every seat is taken. If someone cancels, it opens again here.') ?></p>
      <?php elseif (isLoggedIn() && !$customer): ?><p>Staff accounts cannot book. Use your own account.</p>
      <?php else: ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <label class="form-label" for="tx-seats">Seats</label><select class="form-control" id="tx-seats" name="seats" data-fare="<?= (float) $trip['price_per_seat'] ?>"><?php for ($n = 1; $n <= $left; $n++): ?><option><?= $n ?></option><?php endfor; ?></select>
        <label class="form-label" for="tx-note">Note to the driver</label><input class="form-control" id="tx-note" name="note" maxlength="500" placeholder="I have a large suitcase.">
        <button class="btn btn-primary btn-lg"><?= $customer ? 'Book' : 'Sign in to book' ?> <span id="tx-total"><?= $customer ? 'for ' . formatMWK((float) $trip['price_per_seat']) : '' ?></span></button></form>
        <p class="tx-pay">You pay the driver when you get in. Cancel free until the car leaves.</p><?php endif; ?>
    </aside>
  </div>
</div>
<?php if ($customer): ?><script>(function () { var s = document.getElementById('tx-seats'); if (s) s.addEventListener('change', function () { document.getElementById('tx-total').textContent = 'for MK ' + (s.value * s.dataset.fare).toLocaleString('en-US'); }); })();</script><?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php';
