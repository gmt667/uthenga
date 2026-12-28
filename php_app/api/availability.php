<?php
/** How many are left right now, for the counts on a page. Public and read-only. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/tie/bootstrap.php';
require_once __DIR__ . '/../includes/payment_engine.php';
require_once __DIR__ . '/../includes/availability.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
session_write_close();

$ids = array_slice(array_values(array_unique(array_filter(explode(',', (string) ($_GET['ids'] ?? '')), static fn(string $i): bool => preg_match('/^[A-Za-z0-9._-]{1,80}$/', $i) === 1))), 0, 80);
$buses = array_map(static fn(string $i): string => substr($i, 4), array_filter($ids, static fn(string $i): bool => str_starts_with($i, 'bus.')));
$listings = array_values(array_filter($ids, static fn(string $i): bool => !preg_match('/^(bus|taxi)\./', $i)));
$taxis = array_map(static fn(string $i): string => substr($i, 5), array_values(array_filter($ids, static fn(string $i): bool => str_starts_with($i, 'taxi.'))));
$left = [];
try {
    if ($taxis && uthenga_table_exists('ride_sharing_trips')) foreach (dbQuery("SELECT id, IF(status = 'open' AND departure_datetime > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR), GREATEST(0, available_seats - booked_seats), 0) AS n FROM ride_sharing_trips WHERE id IN (" . implode(',', array_fill(0, count($taxis), '?')) . ')', $taxis) as $t) $left['taxi.' . $t['id']] = ['total' => (int) $t['n']];
    foreach (uthenga_seats_left(array_values($buses)) as $departure => $seats) $left['bus.' . $departure] = $seats + ['total' => array_sum($seats)];
    if ($listings) foreach (dbQuery('SELECT * FROM listings WHERE is_active = 1 AND id IN (' . implode(',', array_fill(0, count($listings), '?')) . ')', $listings) as $listing) {
        $count = uthenga_places_left($listing);
        $left[(string) $listing['id']] = $count['items'] + ['total' => $count['total'], 'when' => $count['when']];
    }
} catch (Throwable $error) {
    error_log('[Uthenga] Availability: ' . $error->getMessage());
    http_response_code(503);
}
echo json_encode(['left' => (object) $left]);
