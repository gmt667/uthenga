<?php
/**
 * Uthenga — Car rental
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pageTitle = 'Car rental';
$activeNav = 'transport';

$isLoggedIn = isLoggedIn();
$carRentalTableExists = uthenga_table_exists('car_rental_listings');
$bookingsTableExists = uthenga_table_exists('bookings');
$bookingItemsTableExists = uthenga_table_exists('booking_items');
$carBookingsTableExists = uthenga_table_exists('car_rental_bookings');

// Search / filters
$locationFilter = trim($_GET['location'] ?? '');
$typeFilter = trim($_GET['type'] ?? '');
$allowedTypes = ['sedan', 'suv', '4x4', 'minivan', 'pickup', 'van', 'hatchback', 'luxury', 'truck'];
if ($typeFilter !== '' && !in_array($typeFilter, $allowedTypes, true)) {
    $typeFilter = '';
}

$cars = [];
$locations = [];
$inventoryAvailable = false;

if ($carRentalTableExists) {
    try {
        $queryStr = "SELECT * FROM car_rental_listings WHERE is_available = 1 AND status = 'active'";
        $params = [];

        if ($locationFilter !== '') {
            $queryStr .= " AND location = ?";
            $params[] = $locationFilter;
        }
        if ($typeFilter !== '') {
            $queryStr .= " AND vehicle_type = ?";
            $params[] = $typeFilter;
        }

        $cars = dbQuery($queryStr, $params) ?: [];
        $locations = dbQuery("SELECT DISTINCT location FROM car_rental_listings WHERE is_available = 1 AND location IS NOT NULL AND location <> '' ORDER BY location") ?: [];
        $inventoryAvailable = true;
    } catch (Throwable $e) {
        error_log('[Car rental] ' . $e->getMessage());
        $cars = [];
        $locations = [];
    }
}

// Handle Booking Submit
$successMsg = '';
$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isLoggedIn) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errorMsg = 'CSRF validation failed.';
    } else {
        $carId = (int)($_POST['car_id'] ?? 0);
        $pickupDate = $_POST['pickup_date'] ?? '';
        $returnDate = $_POST['return_date'] ?? '';
        $pickupLoc = trim($_POST['pickup_location'] ?? '');
        $withDriver = isset($_POST['driver_option']) ? 1 : 0;

        // Fetch vehicle details from the database
        $car = null;
        if ($carRentalTableExists) {
            $car = dbQueryOne("SELECT * FROM car_rental_listings WHERE id = ? AND is_available = 1 AND status = 'active'", [$carId]);
        }
        
        if (!$car) {
            $errorMsg = 'Vehicle not found.';
        } elseif (str_ends_with((string) $car['vehicle_name'], '(sample)') && uthenga_is_unsellable_sample('smp-car')) {
            $errorMsg = 'This is a sample car, so it cannot be hired.';
        } elseif ($pickupDate === '' || $returnDate === '' || strtotime($pickupDate) === false || strtotime($returnDate) === false) {
            $errorMsg = 'Please specify pickup and return dates.';
        } else {
            $pickupTs = strtotime($pickupDate);
            $returnTs = strtotime($returnDate);
            if ($pickupTs < strtotime('today')) {
                $errorMsg = 'Pickup date cannot be in the past.';
            } elseif ($returnTs <= $pickupTs) {
                $errorMsg = 'Return date must be after pickup date.';
            } elseif (!$bookingsTableExists || !$bookingItemsTableExists || !$carBookingsTableExists) {
                $errorMsg = 'Car rental bookings are currently unavailable because the database tables are missing.';
            } else {
                $clash = dbCount(
                    "SELECT COUNT(*) FROM car_rental_bookings WHERE car_id = ? AND status <> 'cancelled' AND pickup_date < ? AND return_date > ?",
                    [$carId, $returnDate, $pickupDate]
                );
                $days = max(1, (int) ceil(($returnTs - $pickupTs) / 86400));
                $dailyRate = (float)$car['price_per_day'];
                if ($withDriver) {
                    $dailyRate += 15000; // Extra 15k MWK per day for driver
                }
                $totalFare = $dailyRate * $days;
                
                // Generate Booking Code
                $bookingCode = 'CR-' . strtoupper(bin2hex(random_bytes(4)));
                $userId = $_SESSION['user_id'];
                
                if ($clash > 0) {
                    $errorMsg = 'This vehicle is already booked for those dates. Please choose other dates.';
                } else try {
                    $hasBChannel = uthenga_column_exists('bookings', 'booking_channel');
                    $dbConnection = uthenga_db_is_available() ? $pdo : null;
                    
                    if ($dbConnection instanceof PDO) {
                        $dbConnection->beginTransaction();
                    }
                    
                    if ($hasBChannel) {
                        // Modern bookings schema
                        dbExecute("INSERT INTO bookings (booking_code, customer_id, booking_channel, booking_status, payment_status, currency, total_amount, grand_total, reference_name) 
                                   VALUES (?, ?, 'web', 'pending', 'pending', 'MWK', ?, ?, ?)",
                                  [$bookingCode, $userId, $totalFare, $totalFare, 'Car Rental (' . $car['vehicle_name'] . ')']);
                    } else {
                        // Traditional bookings schema
                        $detailsJson = json_encode([
                            'pickup_date' => $pickupDate,
                            'return_date' => $returnDate,
                            'pickup_location' => $pickupLoc,
                            'with_driver' => $withDriver,
                            'vehicle' => $car['vehicle_name']
                        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        
                        dbExecute("INSERT INTO bookings (id, listing_id, listing_title, listing_image, listing_type, customer_id, customer_name, customer_email, details, total_price, commission_paid, payment_status, booking_status) 
                                   VALUES (?, ?, ?, ?, 'transport', ?, ?, ?, ?, ?, 0, 'Pending', 'pending')",
                                  [
                                      $bookingCode,
                                      'car_rental_' . $carId,
                                      'Car Rental (' . $car['vehicle_name'] . ')',
                                      $car['image_url'] ?? '',
                                      $userId,
                                      $_SESSION['user_name'] ?? 'Customer',
                                      $_SESSION['user_email'] ?? 'customer@uthenga.co',
                                      $detailsJson,
                                      $totalFare
                                  ]);
                    }
                    
                    $bookingId = dbLastId();
                    if ($bookingId === '0' || $bookingId === '') {
                        $bookingId = $bookingCode;
                    }
                    
                    // Item
                    dbExecute("INSERT INTO booking_items (booking_id, item_type, reference_id, item_name, quantity, unit_price, subtotal, service_date) 
                               VALUES (?, 'transport_seat', ?, ?, ?, ?, ?, ?)",
                              [$bookingId, 'car_rental_' . $carId, $car['vehicle_name'], $days, $dailyRate, $totalFare, $pickupDate]);
                    
                    // Car booking details
                    dbExecute("INSERT INTO car_rental_bookings (booking_id, car_id, renter_id, pickup_date, return_date, pickup_location, total_days, total_fare, status) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                              [$bookingId, $carId, $userId, $pickupDate, $returnDate, $pickupLoc, $days, $totalFare]);
                    
                    if ($dbConnection instanceof PDO) {
                        $dbConnection->commit();
                    }
                    uthenga_office_notice('transport.view', 'Someone wants a car', $car['vehicle_name'] . ' from ' . date('j F', strtotime($pickupDate)) . '. Confirm it so they can pay.', 'admin/rides.php');
                    $successMsg = 'Car rental booking request submitted successfully! Reference: ' . $bookingCode;
                } catch (Throwable $e) {
                    if ($dbConnection instanceof PDO && $dbConnection->inTransaction()) {
                        $dbConnection->rollBack();
                    }
                    error_log('[Car rental] ' . $e->getMessage());
                    $errorMsg = 'We could not save your booking. Please try again.';
                }
            }
        }
    }
}


$pageTitle = 'Car hire';
$old = static fn(string $key): string => e((string) ($_POST[$key] ?? ''));
require __DIR__ . '/includes/header.php';
?>
<section class="ut-lead"><div class="ut-wrap"><h1>Hire a car</h1>
  <form class="ut-ticket" method="get" action="car-rental.php"><div class="ut-ticket__fields">
    <label class="ut-field"><span>Where</span><select name="location"><option value="">Anywhere</option><?php foreach ($locations as $l): ?><option <?= $locationFilter === $l['location'] ? 'selected' : '' ?>><?= e($l['location']) ?></option><?php endforeach; ?></select></label>
    <label class="ut-field"><span>What kind</span><select name="type"><option value="">Any vehicle</option><?php foreach ($allowedTypes as $t): ?><option value="<?= e($t) ?>" <?= $typeFilter === $t ? 'selected' : '' ?>><?= e($t === 'suv' ? 'SUV' : ucfirst($t)) ?></option><?php endforeach; ?></select></label>
  </div><button class="ut-ticket__stub">Search</button></form></div></section>
<div class="ut-wrap" style="padding-block: 1rem 5rem;">
  <?php if ($successMsg !== ''): ?><div class="ut-notice" role="status"><strong><?= e($successMsg) ?></strong> You have not paid yet. The owner confirms first. <a href="<?= BASE_URL ?>ride.php?id=<?= e(rawurlencode((string) $bookingId)) ?>">Follow this request</a></div>
  <?php elseif ($errorMsg !== ''): ?><div class="ut-notice is-bad" role="alert"><?= e($errorMsg) ?></div><?php endif; ?>
  <?php if (!$cars): ?><p class="ut-empty" style="padding-top:2rem">No cars are listed <?= $locationFilter . $typeFilter !== '' ? 'for that search. <a href="car-rental.php">See every car</a>' : 'yet' ?>. You can <a href="<?= BASE_URL ?>airport-transfer.php">book a driver</a> or <a href="<?= BASE_URL ?>mbanda/index.php">share a taxi</a> instead.</p><?php endif; ?>
  <?php foreach ($cars as $car): $has = array_filter(json_decode((string) $car['features'], true) ?: [], 'is_string'); $open = (int) ($_POST['car_id'] ?? 0) === (int) $car['id'] && $errorMsg !== ''; ?>
    <article class="bt-trip"><?php if ($car['image_url']): ?><img src="<?= e($car['image_url']) ?>" alt="" loading="lazy"><?php endif; ?>
      <div class="bt-trip__what" style="grid-column: span <?= $car['image_url'] ? 2 : 1 ?>"><h3><?= e($car['vehicle_name']) ?></h3><p><?= e($car['location']) ?>, <?= (int) $car['seats'] ?> seats, <?= e($car['transmission']) ?>, <?= e($car['fuel_type']) ?></p><?php if ($has): ?><p><?= e(implode(', ', $has)) ?></p><?php endif; ?></div>
      <p class="bt-trip__fare"><b><?= formatMWK((float) $car['price_per_day']) ?></b> a day</p>
      <?php if ($isLoggedIn): ?><button type="button" class="btn btn-primary" onclick="openModal('car-<?= (int) $car['id'] ?>')">Choose dates</button><?php else: ?><a class="btn btn-primary" href="<?= BASE_URL ?>login.php?redirect=<?= rawurlencode(BASE_URL . 'car-rental.php') ?>">Sign in to hire</a><?php endif; ?></article>
    <?php if ($isLoggedIn): ?><div class="modal-overlay <?= $open ? 'open' : '' ?>" id="car-<?= (int) $car['id'] ?>" role="dialog" aria-modal="true" aria-label="Hire <?= e($car['vehicle_name']) ?>"><div class="modal" style="max-width:480px"><div class="modal-header"><h3><?= e($car['vehicle_name']) ?></h3><button type="button" class="modal-close" aria-label="Close" onclick="closeModal('car-<?= (int) $car['id'] ?>')">&times;</button></div>
      <form method="post" data-day="<?= (float) $car['price_per_day'] ?>"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="car_id" value="<?= (int) $car['id'] ?>"><div class="modal-body">
        <div class="ut-ask__two"><label class="form-label">From<input class="form-control" type="date" name="pickup_date" min="<?= date('Y-m-d') ?>" required value="<?= $old('pickup_date') ?>"></label><label class="form-label">Until<input class="form-control" type="date" name="return_date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required value="<?= $old('return_date') ?>"></label></div>
        <label class="form-label">Where should we bring it?<input class="form-control" name="pickup_location" required maxlength="200" value="<?= $old('pickup_location') ?>"></label>
        <?php if (!empty($car['with_driver'])): ?><input type="hidden" name="driver_option" value="1"><p>Comes with a driver, <?= formatMWK(15000) ?> a day.</p><?php else: ?><label><input type="checkbox" name="driver_option" value="1"> Add a driver, <?= formatMWK(15000) ?> a day</label><?php endif; ?>
      </div><div class="modal-footer"><strong data-sum style="margin-right:auto;align-self:center"></strong><button class="btn btn-primary">Ask for this car</button></div></form></div></div><?php endif; ?>
  <?php endforeach; ?>
</div>
<script>document.querySelectorAll('[data-day]').forEach(function (f) { f.addEventListener('change', function () { var d = Math.round((Date.parse(f.return_date.value) - Date.parse(f.pickup_date.value)) / 864e5), drive = f.driver_option.type === 'hidden' || f.driver_option.checked; f.querySelector('[data-sum]').textContent = d > 0 ? 'MK ' + (d * (+f.dataset.day + (drive ? 15000 : 0))).toLocaleString('en-US') + ' for ' + d + (d === 1 ? ' day' : ' days') : ''; }); });</script>
<?php require __DIR__ . '/includes/footer.php';
