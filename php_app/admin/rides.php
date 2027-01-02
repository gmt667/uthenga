<?php
/** Airport drivers and hired cars: answer requests, and look after the cars. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/ride_requests.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireAdminPermission('transport.view');
$pageTitle = 'Drivers and cars';
$activeNav = 'admin-rides';
$tab = in_array($_GET['tab'] ?? '', ['cars', 'taxis'], true) ? $_GET['tab'] : 'requests';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission(($_POST['do'] ?? '') === 'taxi-off' ? 'quick_taxi.manage' : 'transport.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $do = (string) ($_POST['do'] ?? '');
        $id = trim((string) ($_POST['id'] ?? ''));
        $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500);
        if ($do === 'confirm') { UthengaRides::confirm($id, mb_substr(trim((string) ($_POST['driver'] ?? '')), 0, 120), mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 40), $note); $said = 'Confirmed. The customer has been told and can pay now.'; }
        elseif ($do === 'decline') { UthengaRides::decline($id, $note); $said = 'Declined. The customer has been told.'; }
        elseif ($do === 'taxi-off') { require_once __DIR__ . '/../includes/shared_taxi.php'; UthengaTaxi::cancelTrip($id, null, $note); $said = 'Trip cancelled. The driver and the passengers have been told.'; }
        elseif ($do === 'car-toggle') { dbExecute('UPDATE car_rental_listings SET is_available = 1 - is_available WHERE id = ?', [(int) $id]); $said = 'Saved.'; }
        elseif ($do === 'car') {
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 180);
            $where = mb_substr(trim((string) ($_POST['where'] ?? '')), 0, 100);
            $rate = round((float) str_replace([',', ' '], '', (string) ($_POST['rate'] ?? '')), 2);
            $seats = (int) ($_POST['seats'] ?? 0);
            $types = ['sedan', 'suv', '4x4', 'minivan', 'pickup', 'van', 'hatchback', 'luxury', 'truck'];
            if ($name === '' || $where === '') throw new RuntimeException('Enter the car’s name and the town it is in.');
            if ($rate <= 0) throw new RuntimeException('Enter the price for one day.');
            if ($seats < 1 || $seats > 60) throw new RuntimeException('Enter how many seats it has.');
            $values = [$name, in_array($_POST['type'] ?? '', $types, true) ? $_POST['type'] : 'sedan', $where, $seats, ($_POST['gears'] ?? '') === 'manual' ? 'manual' : 'automatic', ($_POST['fuel'] ?? '') === 'diesel' ? 'diesel' : 'petrol', $rate, json_encode(array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['has'] ?? '')))))), empty($_POST['driver_only']) ? 0 : 1];
            $photo = !empty($_FILES['image']['name']) ? uthenga_store_image($_FILES['image'], 'cars') : '';
            if ($id !== '') {
                dbExecute('UPDATE car_rental_listings SET vehicle_name=?, vehicle_type=?, location=?, seats=?, transmission=?, fuel_type=?, price_per_day=?, features=?, with_driver=? WHERE id=?', [...$values, (int) $id]);
                if ($photo !== '') dbExecute('UPDATE car_rental_listings SET image_url = ? WHERE id = ?', [$photo, (int) $id]);
            } else dbExecute("INSERT INTO car_rental_listings (vehicle_name, vehicle_type, location, seats, transmission, fuel_type, price_per_day, features, with_driver, image_url, is_available, status) VALUES (?,?,?,?,?,?,?,?,?,?,1,'active')", [...$values, $photo]);
            $said = $name . ' saved.';
        } else throw new RuntimeException('Nothing was changed.');
        logAction('Drivers and cars', $do . ' ' . $id);
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/rides.php?tab=' . $tab);
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$may = adminHasPermission('transport.manage');
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Drivers and cars</h1><p class="text-muted">Customers can pay only after you confirm.</p></div></div>
<nav class="adm-tabs" aria-label="What to look at"><a href="?tab=requests" <?= $tab === 'requests' ? 'aria-current="page"' : '' ?>>Requests</a><a href="?tab=cars" <?= $tab === 'cars' ? 'aria-current="page"' : '' ?>>Cars for hire</a><?php if (adminHasPermission('quick_taxi.view')): ?><a href="?tab=taxis" <?= $tab === 'taxis' ? 'aria-current="page"' : '' ?>>Shared taxis</a><?php endif; ?></nav>
<?php if ($notice !== ''): ?><div class="alert alert-info" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($tab === 'requests'):
    $rows = dbQuery("SELECT b.*, u.phone FROM bookings b LEFT JOIN users u ON u.id = b.customer_id WHERE b.id IN (SELECT booking_id FROM airport_transfers UNION SELECT booking_id FROM car_rental_bookings) ORDER BY b.created_at DESC LIMIT 200");
    $groups = ['asked' => [], 'confirmed' => [], 'paid' => [], 'closed' => []];
    foreach ($rows as $row) if ($ride = UthengaRides::find((string) $row['id'])) $groups[UthengaRides::state($ride, $row)][] = [$row, $ride];
    if (!$rows): ?><p>No requests yet. They appear here when someone asks for an airport driver or a car.</p><?php endif;
    foreach (['asked' => 'Waiting for you', 'confirmed' => 'Waiting for payment', 'paid' => 'Paid', 'closed' => 'Cancelled'] as $key => $title): if (!$groups[$key]) continue; ?>
    <h2><?= $title ?></h2>
    <?php foreach ($groups[$key] as [$b, $r]): ?><div class="glass-panel adm-ride">
      <div><strong><?= e($r['title']) ?></strong><br><?= date('D j M Y', strtotime($r['from'])) . ($r['time'] !== '' ? ', ' . e($r['time']) : '') . ($r['to'] !== $r['from'] ? ' to ' . date('D j M', strtotime($r['to'])) : '') ?><br><?= e($r['where']) ?><br><?= e($r['about']) ?><?= !empty($r['notes']) ? '<br>“' . e($r['notes']) . '”' : '' ?></div>
      <div><?= e($b['customer_name']) ?><br><?= e((string) ($b['phone'] ?: $b['customer_email'])) ?><br><strong><?= formatMWK($r['fare']) ?></strong><br><span class="text-muted"><?= e($b['id']) ?></span></div>
      <div><?php if ($may && $key !== 'closed'): ?><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($b['id']) ?>">
        <?php if ($r['driven']): ?><label>Driver<input class="form-control" name="driver" maxlength="120" value="<?= e((string) $r['driver_name']) ?>"></label><label>Driver’s phone<input class="form-control" name="phone" type="tel" maxlength="40" value="<?= e((string) $r['driver_phone']) ?>"></label><?php endif; ?>
        <label>Message to the customer<input class="form-control" name="note" maxlength="500" value="<?= e((string) $r['office_note']) ?>"></label>
        <button class="btn btn-primary btn-sm" name="do" value="confirm"><?= $key === 'asked' ? 'Confirm' : 'Save changes' ?></button><?php if ($key !== 'paid'): ?> <button class="btn btn-secondary btn-sm" name="do" value="decline">Decline</button><?php endif; ?></form>
        <?php elseif ($r['office_note']): ?><?= e($r['office_note']) ?><?php endif; ?></div></div><?php endforeach; endforeach; ?>
<?php elseif ($tab === 'taxis'): requireAdminPermission('quick_taxi.view'); $trips = dbQuery("SELECT * FROM ride_sharing_trips ORDER BY status = 'open' AND departure_datetime > ? DESC, departure_datetime DESC LIMIT 100", [uthenga_malawi('Y-m-d H:i:s')]); ?>
  <?php if (!$trips): ?><p class="cx-none">No shared taxi trips yet. Drivers offer them from the Taxi page.</p><?php else: ?>
  <div class="ws-scroll"><table class="ws-table ob-list"><thead><tr><th>Trip</th><th>Driver</th><th>Seats</th><th class="num">A seat</th><th>Now</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody><?php foreach ($trips as $t): $gone = $t['departure_datetime'] < uthenga_malawi('Y-m-d H:i:s'); $open = in_array($t['status'], ['open', 'full'], true); ?>
    <tr><td><strong><?= e($t['pickup_location']) ?> to <?= e($t['destination']) ?></strong><small><?= date('D j M Y, H:i', strtotime($t['departure_datetime'])) ?></small></td><td><?= e($t['driver_name']) ?><small><?= e(implode(', ', array_filter([(string) $t['driver_phone'], (string) $t['vehicle_reg']]))) ?></small></td><td><?= (int) $t['booked_seats'] ?> of <?= (int) $t['available_seats'] ?> taken</td><td class="num"><?= formatMWK((float) $t['price_per_seat']) ?></td><td><span class="tag tag-<?= $open && !$gone ? 'upcoming' : 'closed' ?>"><?= $open ? ($gone ? 'Left' : ($t['status'] === 'full' ? 'Full' : 'On sale')) : ($t['status'] === 'cancelled' ? 'Cancelled' : 'Done') ?></span></td>
      <td class="adm-do"><?php if ($open && !$gone && adminHasPermission('quick_taxi.manage')): ?><form method="post" data-sure="Cancel this trip? The driver and everyone with a seat are told."><?= $csrf ?><input type="hidden" name="id" value="<?= e($t['id']) ?>"><button class="btn btn-secondary btn-sm" name="do" value="taxi-off">Cancel the trip</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php else: $edit = isset($_GET['edit']) ? dbQueryOne('SELECT * FROM car_rental_listings WHERE id = ?', [(int) $_GET['edit']]) : null; $v = static fn(string $post, string $col, string $d = ''): string => e((string) ($_POST[$post] ?? $edit[$col] ?? $d)); ?>
  <div class="glass-panel"><div class="table-responsive"><table class="admin-table"><thead><tr><th>Car</th><th>Where</th><th>A day</th><th>For hire</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
    <?php foreach ($cars = dbQuery('SELECT * FROM car_rental_listings ORDER BY is_available DESC, vehicle_name') as $car): ?><tr><td><strong><?= e($car['vehicle_name']) ?></strong><br><span class="text-muted"><?= (int) $car['seats'] ?> seats, <?= e($car['transmission']) ?></span></td><td><?= e($car['location']) ?></td><td><?= formatMWK((float) $car['price_per_day']) ?></td><td><span class="badge <?= $car['is_available'] ? 'badge-approved' : 'badge-cancelled' ?>"><?= $car['is_available'] ? 'Yes' : 'No' ?></span></td>
      <td class="adm-do"><?php if ($may): ?><a class="btn btn-secondary btn-sm" href="?tab=cars&amp;edit=<?= (int) $car['id'] ?>#car">Change</a> <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $car['id'] ?>"><button class="btn btn-secondary btn-sm" name="do" value="car-toggle"><?= $car['is_available'] ? 'Take off' : 'Put back' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?><?php if (!$cars): ?><tr><td colspan="5">No cars yet.</td></tr><?php endif; ?></tbody></table></div></div>
  <?php if ($may): ?><h2 id="car"><?= $edit ? 'Change ' . e($edit['vehicle_name']) : 'Add a car' ?></h2>
  <form method="post" enctype="multipart/form-data" class="glass-panel adm-car"><?= $csrf ?><input type="hidden" name="do" value="car"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?: '' ?>">
    <label>Name<input class="form-control" name="name" required maxlength="180" placeholder="Toyota Vitz" value="<?= $v('name', 'vehicle_name') ?>"></label><label>Town<input class="form-control" name="where" required maxlength="100" value="<?= $v('where', 'location') ?>"></label>
    <label>Price a day<input class="form-control" name="rate" inputmode="decimal" required value="<?= $v('rate', 'price_per_day') ?>"></label><label>Seats<input class="form-control" type="number" min="1" max="60" name="seats" required value="<?= $v('seats', 'seats', '5') ?>"></label>
    <label>Kind<select class="form-control" name="type"><?php foreach (['sedan', 'hatchback', 'suv', '4x4', 'pickup', 'minivan', 'van', 'luxury', 'truck'] as $t): ?><option value="<?= $t ?>" <?= $v('type', 'vehicle_type') === $t ? 'selected' : '' ?>><?= $t === 'suv' ? 'SUV' : ucfirst($t) ?></option><?php endforeach; ?></select></label>
    <label>Gears<select class="form-control" name="gears"><option value="automatic">Automatic</option><option value="manual" <?= $v('gears', 'transmission') === 'manual' ? 'selected' : '' ?>>Manual</option></select></label><label>Fuel<select class="form-control" name="fuel"><option value="petrol">Petrol</option><option value="diesel" <?= $v('fuel', 'fuel_type') === 'diesel' ? 'selected' : '' ?>>Diesel</option></select></label>
    <label>What it has, with commas<input class="form-control" name="has" maxlength="300" value="<?= e((string) ($_POST['has'] ?? implode(', ', json_decode((string) ($edit['features'] ?? '[]'), true) ?: []))) ?>"></label><label>Picture<input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <label class="adm-check"><input type="checkbox" name="driver_only" value="1" <?= !empty($edit['with_driver']) ? 'checked' : '' ?>> Only with a driver</label><button class="btn btn-primary">Save car</button></form><?php endif; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
