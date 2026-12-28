<?php
/**
 * Plan a trip from what is really on sale: a way there, a bed, things to do and
 * a way back, with one running total. Nothing is held until it is booked.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/catalog.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/restoration_helpers.php';

$get = static fn(string $k): string => mb_substr(trim(is_string($_GET[$k] ?? null) ? $_GET[$k] : ''), 0, 80);
$to = $get('to') ?: $get('destination');
$from = $get('from');
$today = uthenga_malawi('Y-m-d');
$day = preg_match('/^\d{4}-\d\d-\d\d$/', $get('date')) && strtotime($get('date')) ? max($today, $get('date')) : uthenga_malawi('Y-m-d', '+7 days');
$nights = max(0, min(21, $get('nights') === '' ? 2 : (int) $get('nights')));
$people = max(1, min(10, (int) ($get('people') ?: 2)));
$budget = max(0, (int) str_replace([',', ' '], '', $get('budget')));
$back = date('Y-m-d', strtotime("$day +$nights days"));
$places = array_map(static fn(string $p): string => trim($p), ['Blantyre', 'Cape Maclear', 'Karonga', 'Kasungu', 'Likoma', 'Lilongwe', 'Mangochi', 'Mulanje', 'Mzuzu', 'Nkhata Bay', 'Rumphi', 'Salima', 'Zomba']);

/** Buses and shared taxis on one day, cheapest first, with room for everyone. */
$rides = static function (string $a, string $b, string $date) use ($people): array {
    if ($a === '' || $b === '') return [];
    $found = [];
    try {
        if (UthengaTieFeatureFlags::enabled('bus_operations')) foreach ((new UthengaTieKernel())->busOperations->searchDepartures(['origin' => $a, 'destination' => $b])['departures'] as $d) {
            $at = (new DateTimeImmutable($d['departure_at']))->setTimezone(new DateTimeZone('Africa/Blantyre'));
            $open = array_filter($d['seat_classes'], static fn(array $c): bool => (int) $c['remaining_seats'] >= $people);
            if (!$open || $at->format('Y-m-d') !== $date) continue;
            $found[] = ['key' => 'bus-' . $d['departure_id'], 'title' => $at->format('H:i') . ' bus', 'about' => $d['operator'] . ', ' . array_sum(array_column($open, 'remaining_seats')) . ' seats left', 'image' => '', 'price' => min(array_column($open, 'price')) * $people,
                'url' => 'bus-tickets.php?from=' . rawurlencode($d['origin']) . '&to=' . rawurlencode($d['destination']) . '&date=' . $date . '&passengers=' . $people];
        }
    } catch (Throwable $error) { error_log('[Planner] ' . $error->getMessage()); }
    foreach (dbQuery("SELECT * FROM ride_sharing_trips WHERE status = 'open' AND pickup_location LIKE ? AND destination LIKE ? AND DATE(departure_datetime) = ? AND departure_datetime > ? AND available_seats - booked_seats >= ? ORDER BY price_per_seat LIMIT 10", ["%$a%", "%$b%", $date, uthenga_malawi('Y-m-d H:i:s'), $people]) as $t)
        $found[] = ['key' => 'taxi-' . $t['id'], 'title' => substr($t['departure_datetime'], 11, 5) . ' shared taxi', 'about' => 'With ' . $t['driver_name'] . ', ' . ($t['available_seats'] - $t['booked_seats']) . ' seats left', 'image' => (string) ($t['image_url'] ?? ''), 'price' => (float) $t['price_per_seat'] * $people, 'url' => 'mbanda/trip_detail.php?id=' . rawurlencode($t['id'])];
    usort($found, static fn(array $x, array $y): int => $x['price'] <=> $y['price']);
    return array_slice($found, 0, 6);
};

/** Places to stay with enough rooms free on every night, at those nights' prices. */
$beds = static function () use ($to, $day, $back, $nights, $people): array {
    if ($nights === 0) return [];
    $found = [];
    foreach (dbQuery("SELECT * FROM listings WHERE listing_type = 'accommodation' AND is_active = 1 AND (location LIKE ? OR title LIKE ?) LIMIT 40", ["%$to%", "%$to%"]) as $l) {
        $best = null;
        foreach (dbQuery('SELECT r.*, (SELECT base_rate FROM tie_accommodation_rate_plans p WHERE p.room_type_id = r.id AND p.is_active = 1 ORDER BY p.created_at, p.id LIMIT 1) AS base FROM room_types r WHERE r.listing_id = ? AND r.is_active = 1', [$l['id']]) as $r) {
            $rooms = (int) ceil($people / max(1, (int) $r['max_occupancy']));
            $changed = array_column(dbQuery('SELECT stay_date, rate_override, IF(closed = 1, 0, CAST(capacity_rooms AS SIGNED) - blocked_rooms - held_rooms - confirmed_rooms) AS free FROM tie_accommodation_inventory_nights WHERE room_type_id = ? AND stay_date >= ? AND stay_date < ?', [$r['id'], $day, $back]), null, 'stay_date');
            $price = 0.0;
            $free = (int) $r['total_rooms'];
            for ($d = $day; $d < $back; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
                $price += (float) ($changed[$d]['rate_override'] ?? $r['base'] ?? $r['price_per_night']);
                $free = min($free, (int) ($changed[$d]['free'] ?? $r['total_rooms']));
            }
            if ($free < $rooms || $price <= 0) continue;
            if ($best === null || $price * $rooms < $best['price']) $best = ['price' => $price * $rooms, 'about' => ($rooms > 1 ? $rooms . ' × ' : '') . $r['room_name'] . ', ' . $free . ($free === 1 ? ' room' : ' rooms') . ' free'];
        }
        if ($best) $found[] = $best + ['key' => 'stay-' . $l['id'], 'title' => $l['title'], 'image' => (string) $l['image'], 'url' => 'event-details.php?type=property&id=' . rawurlencode($l['id']) . "&check_in=$day&check_out=$back"];
    }
    usort($found, static fn(array $x, array $y): int => $x['price'] <=> $y['price']);
    return array_slice($found, 0, 6);
};

/** Events and tours that happen while they are there. */
$things = static function () use ($to, $day, $back, $people): array {
    $found = [];
    foreach (dbQuery("SELECT * FROM listings WHERE listing_type IN ('event', 'tour') AND is_active = 1 AND (location LIKE ? OR title LIKE ?) LIMIT 80", ["%$to%", "%$to%"]) as $l) {
        $meta = json_decode((string) $l['meta'], true) ?: [];
        $live = uthenga_places_left($l);
        if ($l['listing_type'] === 'event') {
            $on = substr((string) ($meta['date'] ?? ''), 0, 10);
            if ($on < $day || $on > $back || $live['total'] < $people) continue;
            $dates = [$on];
        } else $dates = array_keys(array_filter($live['items'], static fn(int $left, string $d): bool => $left >= $people && $d >= $day && $d <= $back, ARRAY_FILTER_USE_BOTH));
        if (!$dates) continue;
        $found[] = ['key' => $l['listing_type'] . '-' . $l['id'], 'title' => $l['title'], 'about' => date('l j F', strtotime($dates[0])) . ', ' . $l['location'], 'image' => (string) $l['image'], 'price' => uthenga_from_price($l) * $people, 'when' => $dates[0],
            'url' => 'event-details.php?type=' . $l['listing_type'] . '&id=' . rawurlencode($l['id'])];
    }
    usort($found, static fn(array $x, array $y): int => $x['when'] <=> $y['when']);
    return array_slice($found, 0, 12);
};

$steps = $to === '' ? [] : array_filter([
    'there' => ['Getting there', $rides($from, $to, $day), 'one', $from === '' ? 'Tell us where you start and we will look for seats.' : 'No bus or shared taxi has ' . $people . ($people === 1 ? ' seat' : ' seats') . ' on ' . date('l j F', strtotime($day)) . '. Try the day before or after, or <a href="' . BASE_URL . 'car-rental.php">hire a car</a>.'],
    'stay' => $nights ? ['Where to stay', $beds(), 'one', 'Nothing in ' . e($to) . ' is free for those nights. <a href="' . BASE_URL . 'hotels.php">See every place to stay</a>.'] : null,
    'do' => ['Things to do', $things(), 'many', 'Nothing is on sale in ' . e($to) . ' for those days yet. <a href="' . BASE_URL . 'events.php">See every event</a>.'],
    'back' => $nights ? ['Getting back', $rides($to, $from, $back), 'one', $from === '' ? 'Tell us where you start and we will look for seats home.' : 'No seats home on ' . date('l j F', strtotime($back)) . ' yet. Buses are often added closer to the day.'] : null,
]);
$pageTitle = $to === '' ? 'Plan a trip' : 'A trip to ' . $to;
$activeNav = 'tourism';
$pageStyles = ['assets/css/planner.css'];
require_once __DIR__ . '/includes/header.php';
?>
<section class="ut-lead"><div class="ut-wrap">
  <h1><?= $to === '' ? 'Plan a trip' : e($to) . ', ' . ($nights ? $nights . ($nights === 1 ? ' night' : ' nights') : 'for the day') ?></h1>
  <form class="ut-ticket" method="get" action="<?= BASE_URL ?>trip-planner.php">
    <div class="ut-ticket__fields">
      <label class="ut-field"><span>From</span><input name="from" list="pl-places" autocomplete="off" placeholder="Lilongwe" value="<?= e($from) ?>"></label>
      <label class="ut-field"><span>To</span><input name="to" list="pl-places" autocomplete="off" required placeholder="Mangochi" value="<?= e($to) ?>"></label>
      <label class="ut-field"><span>Leave on</span><input type="date" name="date" min="<?= $today ?>" value="<?= e($day) ?>"></label>
      <label class="ut-field ut-field--small"><span>Nights</span><select name="nights"><?php for ($n = 0; $n <= 14; $n++): ?><option <?= $n === $nights ? 'selected' : '' ?>><?= $n ?></option><?php endfor; ?></select></label>
      <label class="ut-field ut-field--small"><span>People</span><select name="people"><?php for ($n = 1; $n <= 10; $n++): ?><option <?= $n === $people ? 'selected' : '' ?>><?= $n ?></option><?php endfor; ?></select></label>
      <label class="ut-field"><span>Budget, if you have one</span><input name="budget" inputmode="numeric" placeholder="300,000" value="<?= $budget ? number_format($budget) : '' ?>"></label>
    </div><button class="ut-ticket__stub">Plan it</button>
  </form>
  <datalist id="pl-places"><?php foreach ($places as $p): ?><option value="<?= e($p) ?>"></option><?php endforeach; ?></datalist>
</div></section>
<?php if (!$steps): ?>
<div class="ut-wrap pl-start"><h2>Where to?</h2><ul><?php foreach (['Mangochi' => 'Beaches and fishing villages', 'Zomba' => 'Cool walks on the plateau', 'Nkhata Bay' => 'Clear water and lazy days', 'Blantyre' => 'Football, music and markets', 'Mzuzu' => 'Coffee, and the way north'] as $p => $why): ?>
  <li><a href="?to=<?= rawurlencode($p) ?>"><strong><?= $p ?></strong><span><?= $why ?></span></a></li><?php endforeach; ?></ul></div>
<?php else: ?>
<div class="ut-wrap pl-page"><form class="pl-steps" id="pl" data-budget="<?= $budget ?>" onsubmit="return false">
  <?php foreach ($steps as $key => [$title, $options, $mode, $none]): ?>
  <section><h2><?= $title ?></h2>
    <?php if (!$options): ?><p class="ut-empty"><?= $none ?></p><?php else: ?><ul>
      <?php foreach ($options as $n => $o): $picked = $n === 0 && $mode === 'one'; ?>
      <li><label class="pl-option<?= $o['image'] === '' ? ' pl-option--plain' : '' ?>"><input type="<?= $mode === 'one' ? 'radio' : 'checkbox' ?>" name="<?= $key . ($mode === 'one' ? '' : '[]') ?>" value="<?= e($o['key']) ?>" data-price="<?= (float) $o['price'] ?>" data-title="<?= e($o['title']) ?>" data-url="<?= e(BASE_URL . $o['url']) ?>" <?= $picked ? 'checked' : '' ?>>
        <?php if ($o['image'] !== ''): ?><img src="<?= e($o['image']) ?>" alt="" loading="lazy" width="112" height="84"><?php endif; ?>
        <span class="pl-what"><strong><?= e($o['title']) ?></strong><span><?= e($o['about']) ?></span></span><span class="pl-price"><?= $o['price'] > 0 ? formatMWK($o['price']) : 'Free' ?></span></label></li>
      <?php endforeach; if ($mode === 'one'): ?><li><label class="pl-option pl-option--plain"><input type="radio" name="<?= $key ?>" value="" data-price="0"><span class="pl-what"><span>I will arrange this myself</span></span></label></li><?php endif; ?></ul><?php endif; ?></section>
  <?php endforeach; ?></form>
  <aside class="pl-total" aria-live="polite"><h2>Your trip</h2><p><?= date('j F', strtotime($day)) . ($nights ? ' to ' . date('j F', strtotime($back)) : '') ?>, <?= $people . ($people === 1 ? ' person' : ' people') ?></p>
    <ol id="pl-list"></ol><p class="pl-sum"><b id="pl-sum">MK 0</b><span id="pl-left"></span></p>
    <p class="pl-note">Book each part with its own button. Seats and rooms are yours only once booked.</p><button type="button" class="ut-link" id="pl-share">Copy a link to this plan</button></aside>
</div>
<?php $pageFooterScripts = ['assets/js/planner.js'];
endif;
require_once __DIR__ . '/includes/footer.php';
