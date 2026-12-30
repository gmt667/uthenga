<?php
/**
 * Uthenga — Airport transfer
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pageTitle = 'Book Airport Transfer';
$activeNav = 'transport';

// Check if user is logged in
$isLoggedIn = isLoggedIn();

// Handle form submission
$successMsg = '';
$errorMsg = '';
$bookingCode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isLoggedIn) {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errorMsg = 'CSRF token validation failed.';
    } else {
        $transferType = $_POST['transfer_type'] ?? 'arrival';
        $airport = $_POST['airport'] ?? 'Chileka International Airport';
        $destination = trim($_POST['destination_address'] ?? '');
        $pickupDate = $_POST['pickup_date'] ?? '';
        $pickupTime = $_POST['pickup_time'] ?? '';
        $passengers = (int)($_POST['passengers'] ?? 1);
        $luggage = (int)($_POST['luggage_count'] ?? 1);
        $vehicleType = $_POST['vehicle_type'] ?? 'sedan';
        $notes = trim($_POST['notes'] ?? '');
        
        if ($destination === '' || $pickupDate === '' || $pickupTime === '') {
            $errorMsg = 'Please fill in all required fields.';
        } elseif (strtotime($pickupDate . ' ' . $pickupTime) === false || strtotime($pickupDate . ' ' . $pickupTime) < time()) {
            $errorMsg = 'Pickup must be a valid date and time in the future.';
        } elseif ($passengers < 1 || $passengers > (['sedan' => 3, 'minivan' => 7, 'suv' => 4, 'bus' => 22][$vehicleType] ?? 0)) {
            $errorMsg = 'That vehicle is too small for everyone. Choose a bigger one.';
        } else {
            // Published flat rates by vehicle; a round trip is discounted by 10%.
            $baseFare = 35000; // 35k MK default
            if ($vehicleType === 'minivan') $baseFare = 55000;
            if ($vehicleType === 'suv') $baseFare = 75000;
            if ($vehicleType === 'bus') $baseFare = 120000;
            if ($transferType === 'round_trip') $baseFare *= 1.8; // discount for round trip

            $pickupDatetime = $pickupDate . ' ' . $pickupTime . ':00';
            
            // Create core booking record
            $bookingCode = 'AP-' . strtoupper(bin2hex(random_bytes(4)));
            $userId = $_SESSION['user_id'];
            
            try {
                $hasBChannel = uthenga_column_exists('bookings', 'booking_channel');
                $dbConnection = uthenga_db_is_available() ? $pdo : null;
                
                if ($dbConnection instanceof PDO) {
                    $dbConnection->beginTransaction();
                }
                
                if ($hasBChannel) {
                    // Modern bookings schema
                    dbExecute("INSERT INTO bookings (booking_code, customer_id, booking_channel, booking_status, payment_status, currency, total_amount, grand_total, reference_name) 
                               VALUES (?, ?, 'web', 'pending', 'pending', 'MWK', ?, ?, ?)",
                              [$bookingCode, $userId, $baseFare, $baseFare, 'Airport Transfer (' . $airport . ')']);
                } else {
                    // Traditional bookings schema
                    $detailsJson = json_encode([
                        'destination' => $destination,
                        'pickup_datetime' => $pickupDatetime,
                        'vehicle_type' => $vehicleType,
                        'passengers' => $passengers,
                        'luggage' => $luggage
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    
                    dbExecute("INSERT INTO bookings (id, listing_id, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, details, total_price, commission_paid, payment_status, booking_status) 
                               VALUES (?, ?, ?, ?, 'transport', ?, ?, ?, ?, ?, 0, 'Pending', 'pending')",
                              [
                                  $bookingCode,
                                  'airport_transfer',
                                  'Airport Transfer (' . $airport . ')',
                                  'https://images.unsplash.com/photo-1544620347-c4fd4a3d5957?w=600&fit=crop&q=80',
                                  $userId,
                                  $_SESSION['user_name'] ?? 'Customer',
                                  $_SESSION['user_email'] ?? 'customer@uthenga.co',
                                  $detailsJson,
                                  $baseFare
                              ]);
                }
                
                $bookingId = dbLastId();
                if ($bookingId === '0' || $bookingId === '') {
                    $bookingId = $bookingCode;
                }
                
                // Create booking item
                dbExecute("INSERT INTO booking_items (booking_id, item_type, reference_id, item_name, quantity, unit_price, subtotal, service_date) 
                           VALUES (?, 'transport_seat', ?, ?, 1, ?, ?, ?)",
                          [$bookingId, 'airport_transfer_' . $bookingId, 'Airport Transfer - ' . $vehicleType, $baseFare, $baseFare, $pickupDate]);
                
                // Create airport transfer detail record
                dbExecute("INSERT INTO airport_transfers (booking_id, passenger_id, transfer_type, airport, destination_address, pickup_datetime, passengers, luggage_count, vehicle_type, fare_mwk, status, notes) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)",
                          [$bookingId, $userId, $transferType, $airport, $destination, $pickupDatetime, $passengers, $luggage, $vehicleType, $baseFare, $notes]);
                
                if ($dbConnection instanceof PDO) {
                    $dbConnection->commit();
                }
                uthenga_office_notice('transport.view', 'Someone wants an airport driver', $airport . ', ' . date('j F, H:i', strtotime($pickupDatetime)) . '. Confirm it so they can pay.', 'admin/rides.php');
                $successMsg = 'Airport transfer booked successfully! Reference code: ' . $bookingCode;
            } catch (Throwable $e) {
                if ($dbConnection instanceof PDO && $dbConnection->inTransaction()) {
                    $dbConnection->rollBack();
                }
                error_log('[Airport transfer] ' . $e->getMessage());
                $errorMsg = 'We could not save your booking. Please try again.';
            }
        }
    }
}

$fares = ['sedan' => ['Car, up to 3 people', 35000], 'minivan' => ['Minivan, up to 7', 55000], 'suv' => ['Large 4x4, up to 4', 75000], 'bus' => ['Small bus, up to 22', 120000]];
$old = static fn(string $key, string $else = ''): string => e((string) ($_POST[$key] ?? $else));
$pageTitle = 'Airport transfer';
require __DIR__ . '/includes/header.php';
?>
<section class="ut-lead"><div class="ut-wrap"><h1>A driver waiting when you land</h1><p>One price for the whole car, agreed before you fly.</p></div></section>
<div class="ut-wrap">
  <?php if ($successMsg !== ''): ?><div class="ut-notice" role="status"><strong>We have your request, <?= e($bookingCode) ?>.</strong> You have not paid yet. We will confirm your driver first. <a href="<?= BASE_URL ?>ride.php?id=<?= e(rawurlencode((string) $bookingId)) ?>">Follow this request</a></div>
  <?php elseif ($errorMsg !== ''): ?><div class="ut-notice is-bad" role="alert"><?= e($errorMsg) ?></div><?php endif; ?>
  <div class="ut-ask"><form method="post" action="airport-transfer.php">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <div>
      <fieldset><legend>The trip</legend><div class="ut-ask__two">
        <label>Which way?<select name="transfer_type" class="form-control"><?php foreach (['arrival' => 'From the airport', 'departure' => 'To the airport', 'round_trip' => 'There and back, 10% less'] as $k => $v): ?><option value="<?= $k ?>" <?= $old('transfer_type') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
        <label>Airport<select name="airport" class="form-control"><option value="Kamuzu International Airport (LLW)">Kamuzu International, Lilongwe</option><option value="Chileka International Airport (BLZ)">Chileka, Blantyre</option><option value="Mzuzu Airport (ZZU)">Mzuzu</option></select></label></div>
        <label>Address in town<input class="form-control" name="destination_address" required placeholder="Hotel, or area and street" value="<?= $old('destination_address') ?>"></label>
        <div class="ut-ask__two"><label>Date<input class="form-control" type="date" name="pickup_date" required min="<?= date('Y-m-d') ?>" value="<?= $old('pickup_date') ?>"></label><label>Time<input class="form-control" type="time" name="pickup_time" required value="<?= $old('pickup_time') ?>"></label></div></fieldset>
      <fieldset><legend>Who is coming</legend><div class="ut-ask__two">
        <label>Vehicle<select name="vehicle_type" class="form-control"><?php foreach ($fares as $k => [$v, $f]): ?><option value="<?= $k ?>" data-fare="<?= $f ?>" <?= $old('vehicle_type') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
        <label>People<input class="form-control" type="number" name="passengers" min="1" max="22" value="<?= $old('passengers', '1') ?>"></label><label>Bags<input class="form-control" type="number" name="luggage_count" min="0" max="30" value="<?= $old('luggage_count', '1') ?>"></label></div>
        <label>Flight number, or anything the driver should know<textarea class="form-control" name="notes" rows="2" maxlength="500"><?= $old('notes') ?></textarea></label></fieldset>
    </div>
    <aside class="ut-stub">Whole vehicle<b id="fare"><?= formatMWK(35000) ?></b>
      <?php if ($isLoggedIn): ?><p>You pay after we confirm the driver.</p><button class="btn btn-primary">Ask for this driver</button>
      <?php else: ?><p>Sign in so we can reach you about your driver.</p><a class="btn btn-primary" href="<?= BASE_URL ?>login.php?redirect=<?= rawurlencode(BASE_URL . 'airport-transfer.php') ?>">Sign in to book</a><p style="margin:1rem 0 0"><a href="<?= BASE_URL ?>register.php">Create an account</a></p><?php endif; ?></aside>
  </form></div>
</div>
<script>
(function () { var f = document.querySelector('.ut-ask form'), show = function () { document.getElementById('fare').textContent = 'MK ' + Math.round(f.vehicle_type.selectedOptions[0].dataset.fare * (f.transfer_type.value === 'round_trip' ? 1.8 : 1)).toLocaleString('en-US'); }; f.addEventListener('change', show); show(); })();
</script>
<?php require __DIR__ . '/includes/footer.php';
