<?php
/** A taxi driver's trips: post one, see who is coming, board them, finish. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/shared_taxi.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireApprovedVendor();
$driver = dbQueryOne('SELECT id, name, phone FROM users WHERE id = ?', [$_SESSION['user_id']]);
$here = BASE_URL . 'vendor/taxi.php';
$error = '';
$posting = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string) ($_POST['do'] ?? '');
    $id = (string) ($_POST['trip'] ?? '');
    $posting = $do === 'post';
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $go = $here . ($id !== '' ? '?trip=' . rawurlencode($id) : '');
        if ($do === 'post') {
            $last = dbQueryOne('SELECT image_url FROM ride_sharing_trips WHERE driver_id = ? AND image_url IS NOT NULL ORDER BY created_at DESC LIMIT 1', [$driver['id']]);
            $photo = !empty($_FILES['photo']['name']) ? uthenga_store_image($_FILES['photo'], 'cars') : (string) ($last['image_url'] ?? '');
            $go = $here . '?trip=' . rawurlencode(UthengaTaxi::post($driver, $_POST, $photo));
            $said = 'Your trip is on the site. We will tell you when someone books.';
        } elseif ($do === 'cancel') { UthengaTaxi::cancelTrip($id, (string) $driver['id'], mb_substr(trim((string) ($_POST['why'] ?? '')), 0, 200)); $said = 'Trip cancelled. Every passenger has been told.'; $go = $here; }
        elseif ($do === 'board') { $b = UthengaTaxi::board($id, (string) $driver['id'], (string) ($_POST['code'] ?? '')); $said = $b['passenger_name'] . ' is on board. Collect ' . formatMWK((float) $b['total_price']) . '.'; }
        elseif ($do === 'finish') { UthengaTaxi::finish($id, (string) $driver['id']); $said = 'Trip finished.'; $go = $here; }
        else throw new RuntimeException('Nothing was changed.');
        $_SESSION['vendor_notice'] = $said;
        redirect($go);
    } catch (PDOException $problem) { error_log('[Taxi] ' . $problem->getMessage()); $error = 'That could not be saved. Please try again.'; }
    catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$notice = $_SESSION['vendor_notice'] ?? '';
unset($_SESSION['vendor_notice']);
$open = isset($_GET['trip']) || (!$posting && isset($_POST['trip'])) ? UthengaTaxi::trip((string) ($_GET['trip'] ?? $_POST['trip'])) : null;
if ($open && $open['driver_id'] !== $driver['id']) $open = null;
$say = static function () use ($notice, $error): void {
    if ($notice !== '') echo '<div class="alert alert-success" role="status">' . e(is_array($notice) ? $notice[1] : $notice) . '</div>';
    if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
};

if ($open):
    $people = UthengaTaxi::passengers($open['id']);
    $on = array_sum(array_map(static fn(array $p): int => $p['boarded_at'] ? (int) $p['seats_booked'] : 0, $people));
    $live = in_array($open['status'], ['open', 'full'], true);
    $at = strtotime($open['departure_datetime']);
    renderDashboardChromeStart(['title' => UthengaTaxi::name($open), 'active' => 'vendor/taxi.php', 'actions' => '<a class="btn btn-secondary btn-sm" href="' . $here . '">All trips</a>']);
    $say(); ?>
  <dl class="tx-figures"><div><dt>Leaves</dt><dd><?= date('H:i', $at) ?></dd><p><?= date('l j F', $at) ?></p></div>
    <div><dt>Seats booked</dt><dd><?= (int) $open['booked_seats'] ?> of <?= (int) $open['available_seats'] ?></dd><p><?= $on ?> on board</p></div>
    <div><dt>Fares to collect</dt><dd><?= formatMWK(array_sum(array_column($people, 'total_price'))) ?></dd><p>Passengers pay you in the car</p></div></dl>
  <?php if ($live): ?><form class="gt-type tx-code" method="post"><?= $csrf ?><input type="hidden" name="do" value="board"><input type="hidden" name="trip" value="<?= e($open['id']) ?>">
    <label class="sr-only" for="tx-code">Ticket number</label><input class="form-control" id="tx-code" name="code" placeholder="Ticket number, such as TX-1A2B3C4D" autocapitalize="characters" required><button class="btn btn-secondary">Put on board</button>
    <a class="btn btn-primary" href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode('taxi:' . $open['id']) ?>">Scan tickets</a></form><?php endif; ?>
  <h2>Passengers</h2>
  <?php if (!$people): ?><p class="cx-none">Nobody has booked yet. Your trip shows to everyone looking for this route.</p>
  <?php else: ?><ul class="tx-people"><?php foreach ($people as $p): ?><li><div><strong><?= e($p['passenger_name']) ?></strong><p><?= (int) $p['seats_booked'] ?> <?= (int) $p['seats_booked'] === 1 ? 'seat' : 'seats' ?>, <?= formatMWK((float) $p['total_price']) ?></p><?php if ($p['notes']): ?><p><?= e($p['notes']) ?></p><?php endif; ?></div>
    <div><?php if ($p['passenger_phone']): ?><a class="btn btn-secondary btn-sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $p['passenger_phone'])) ?>">Call <?= e($p['passenger_phone']) ?></a><?php endif; ?>
      <?php if ($p['boarded_at']): ?><span class="tag tag-upcoming">On board</span><?php elseif ($live): ?><form method="post"><?= $csrf ?><input type="hidden" name="do" value="board"><input type="hidden" name="trip" value="<?= e($open['id']) ?>"><input type="hidden" name="code" value="<?= e($p['booking_code']) ?>"><button class="btn btn-primary btn-sm">On board</button></form><?php endif; ?></div></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($live): ?><div class="tx-end">
    <?php if ($at <= uthenga_malawi_now() + 1800): ?><form data-confirm="Finish this trip?" method="post"><?= $csrf ?><input type="hidden" name="do" value="finish"><input type="hidden" name="trip" value="<?= e($open['id']) ?>"><button class="btn btn-primary">We have arrived</button></form><?php endif; ?>
    <details><summary>Cancel this trip</summary><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="trip" value="<?= e($open['id']) ?>"><label class="form-label" for="tx-why">Tell your passengers why</label><input class="form-control" id="tx-why" name="why" maxlength="200" placeholder="The car needs a repair."><button class="btn btn-secondary">Cancel the trip</button></form></details></div>
  <?php else: ?><p class="cx-none"><?= $open['status'] === 'cancelled' ? 'You cancelled this trip.' : 'This trip is finished.' ?></p><?php endif;
else:
    $trips = dbQuery("SELECT * FROM ride_sharing_trips WHERE driver_id = ? ORDER BY departure_datetime DESC LIMIT 60", [$driver['id']]);
    $next = array_reverse(array_values(array_filter($trips, static fn(array $t): bool => in_array($t['status'], ['open', 'full'], true))));
    $past = array_values(array_filter($trips, static fn(array $t): bool => !in_array($t['status'], ['open', 'full'], true)));
    $car = $trips[0] ?? [];
    // The same trip on another day: everything is filled in except the day.
    $again = null; foreach ($trips as $t) if ($t['id'] === ($_GET['again'] ?? '')) $again = $t;
    if ($again) $car = $again;
    $old = static fn(string $k, string $d = ''): string => e((string) ($_POST[$k] ?? $d));
    renderDashboardChromeStart(['title' => 'Taxi trips', 'active' => 'vendor/taxi.php', 'actions' => '<a class="btn btn-primary btn-sm" href="#new">Post a trip</a>']);
    $say();
    $row = static function (array $t) use ($here): void { $at = strtotime($t['departure_datetime']); ?>
      <li><a href="<?= $here ?>?trip=<?= rawurlencode($t['id']) ?>"><span class="cx-date"><b><?= date('j', $at) ?></b><?= date('M', $at) ?></span><span><strong><?= e(UthengaTaxi::name($t)) ?></strong><small><?= date('H:i', $at) ?>, <?= formatMWK((float) $t['price_per_seat']) ?> a seat</small></span><span class="tx-seats"><b><?= (int) $t['booked_seats'] ?></b> of <?= (int) $t['available_seats'] ?> booked</span></a><?php if (!in_array($t['status'], ['open', 'full'], true)): ?><a class="ut-link" href="<?= $here ?>?again=<?= rawurlencode($t['id']) ?>#new">Post it again</a><?php endif; ?></li>
    <?php };
    if ($next): ?><ul class="tx-trips"><?php foreach ($next as $t) $row($t); ?></ul><?php else: ?><p class="cx-none">You have no trips coming up. Post one below and people looking for that route will see it.</p><?php endif; ?>
  <h2 id="new">Post a trip</h2>
  <form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="post">
    <div class="ws-three"><div><label class="form-label" for="t-from">From</label><input class="form-control" id="t-from" name="from" maxlength="120" required list="t-places" placeholder="Lilongwe, Area 18 roundabout" value="<?= $old('from', (string) ($again['pickup_location'] ?? '')) ?>"></div>
      <div><label class="form-label" for="t-to">To</label><input class="form-control" id="t-to" name="to" maxlength="120" required list="t-places" placeholder="Salima" value="<?= $old('to', (string) ($again['destination'] ?? '')) ?>"></div></div>
    <datalist id="t-places"><?php foreach (['Karonga', 'Mzuzu', 'Nkhata Bay', 'Kasungu', 'Lilongwe', 'Salima', 'Dedza', 'Mangochi', 'Zomba', 'Blantyre', 'Mulanje'] as $place): ?><option><?= $place ?></option><?php endforeach; ?></datalist>
    <div class="ws-three"><div><label class="form-label" for="t-date">Day</label><input class="form-control" type="date" id="t-date" name="date" min="<?= uthenga_malawi('Y-m-d') ?>" max="<?= uthenga_malawi('Y-m-d', '+60 days') ?>" required value="<?= $old('date', uthenga_malawi('Y-m-d', '+1 day')) ?>"></div>
      <div><label class="form-label" for="t-time">Leaves at</label><input class="form-control" type="time" id="t-time" name="time" required value="<?= $old('time', $again ? date('H:i', strtotime($again['departure_datetime'])) : '') ?>"></div></div>
    <div class="ws-three"><div><label class="form-label" for="t-seats">Seats to sell</label><input class="form-control" type="number" min="1" max="30" id="t-seats" name="seats" required value="<?= $old('seats', (string) ($car['available_seats'] ?? 4)) ?>"></div>
      <div><label class="form-label" for="t-fare">Fare for one seat, in kwacha</label><input class="form-control" id="t-fare" name="fare" inputmode="numeric" required value="<?= $old('fare', $again ? (string) (float) $again['price_per_seat'] : '') ?>"></div></div>
    <div class="ws-three"><div><label class="form-label" for="t-car">Car</label><input class="form-control" id="t-car" name="car" maxlength="80" required placeholder="Toyota Sienta" value="<?= $old('car', trim(($car['vehicle_make'] ?? '') . ' ' . ($car['vehicle_model'] ?? ''))) ?>"></div>
      <div><label class="form-label" for="t-colour">Colour</label><input class="form-control" id="t-colour" name="colour" maxlength="50" placeholder="White" value="<?= $old('colour', (string) ($car['vehicle_color'] ?? '')) ?>"></div>
      <div><label class="form-label" for="t-plate">Number plate</label><input class="form-control" id="t-plate" name="plate" maxlength="30" required placeholder="BU 1234" value="<?= $old('plate', (string) ($car['vehicle_reg'] ?? '')) ?>"></div></div>
    <label class="form-label" for="t-photo">Photo of the car<?= !empty($car['image_url']) ? ', if you want a new one' : '' ?></label><input class="form-control" type="file" id="t-photo" name="photo" accept="image/jpeg,image/png,image/webp">
    <label class="form-label" for="t-note">Anything passengers should know</label><input class="form-control" id="t-note" name="note" maxlength="500" placeholder="One bag each. I stop at Mponela." value="<?= $old('note', (string) ($again['description'] ?? '')) ?>">
    <button class="btn btn-primary">Post this trip</button></form>
  <?php if ($past): ?><details class="cx-closed"><summary>Finished and cancelled (<?= count($past) ?>)</summary><ul class="tx-trips"><?php foreach ($past as $t) $row($t); ?></ul></details><?php endif;
endif;
renderDashboardChromeEnd();
