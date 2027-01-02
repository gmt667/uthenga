<?php
/**
 * The first screen of each kind of business. Someone at a bus depot, a festival
 * gate and a lodge reception need different things at eight in the morning, so
 * these are three separate screens and not one with different words.
 */
require_once __DIR__ . '/vendor_workspace.php';
require_once __DIR__ . '/gate.php';

function vendor_figures(array $figures): void
{
    echo '<dl class="vw-figures">';
    foreach ($figures as [$label, $value, $note]) echo '<div><dt>' . e($label) . '</dt><dd>' . e((string) $value) . '</dd><p>' . $note . '</p></div>';
    echo '</dl>';
}

/** Anything the office or a customer did since the owner last looked. */
function vendor_news(string $vendorId): void
{
    $all = dbCount("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND type <> 'security'", [$vendorId]);
    if (!$all) return;
    echo '<section class="cx-news vw-news"><h2>New since you last looked</h2><ul>';
    foreach (dbQuery("SELECT title, message, created_at FROM notifications WHERE user_id = ? AND is_read = 0 AND type <> 'security' ORDER BY id DESC LIMIT 4", [$vendorId]) as $n) echo '<li><strong>' . e($n['title']) . '</strong> <small>' . e(uthenga_local_time((string) $n['created_at'], 'j M, H:i')) . '</small><p>' . nl2br(e($n['message'])) . '</p></li>';
    echo '</ul><form method="post"><input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '"><button class="ut-link" name="read_news" value="1">' . ($all > 4 ? 'Mark all ' . $all . ' as read' : 'I have read these') . '</button></form></section>';
}

/** A new business sees what to do first instead of a page of zeros. False once something is on sale or has been booked. */
function vendor_start_here(string $vendorId, string $kind): bool
{
    $waiting = vendorStanding($vendorId) === 'waiting';
    if (!$waiting) if (dbCount('SELECT COUNT(*) FROM listings WHERE vendor_id = ? AND is_active = 1', [$vendorId]) > 0 || dbCount('SELECT COUNT(*) FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ?', [$vendorId]) > 0) return false;
    $taxi = $kind === 'transport' && !isset(dashboard_vendor_services($vendorId, (string) $_SESSION['user_role'])['mine']['bus']);
    if ($kind === 'transport' && dbCount('SELECT COUNT(*) FROM ride_sharing_trips WHERE driver_id = ?', [$vendorId]) > 0) return false;
    $first = $taxi ? ['Post your first trip', 'Say where you are going, when you leave and the fare for a seat.', 'Post a trip', 'vendor/taxi.php#new'] : [
        'event' => ['Create your first event', 'Add its name, poster, date and place, then its tickets and prices. You can keep it as a draft until it is ready.', 'Create an event', 'vendor/events.php?go=new'],
        'accommodation' => ['Add your lodge or hotel', 'Add its name, photos and place, then each kind of room with its price. It takes about ten minutes.', 'Add your place', 'vendor/stays.php?go=place'],
        'tour' => ['Add your first tour', 'Say what people will see, the price, how many you take and the days it runs. It takes about five minutes.', 'Add a tour', 'vendor/tours.php?go=new'],
        'transport' => ['Add your first bus', 'Its number plate and how many seats. Then the route and fare, then the times it runs. It takes about five minutes.', 'Add a bus', 'vendor/trips.php?go=fleet#bus'],
    ][$kind] ?? null;
    // Pick up where they left off.
    $draft = dbQueryOne('SELECT id, title, listing_type FROM listings WHERE vendor_id = ? AND is_active = 0 ORDER BY created_at DESC LIMIT 1', [$vendorId]) ?: null;
    if (!$draft && uthenga_table_exists('tie_accommodation_properties') && ($place = dbQueryOne('SELECT name FROM tie_accommodation_properties WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 1', [$vendorId]))) $draft = ['id' => '', 'title' => $place['name'], 'listing_type' => 'accommodation'];
    if ($draft && $draft['listing_type'] !== 'transport') $first = ['Finish ' . ($draft['title'] !== '' ? $draft['title'] : 'your draft'), 'It is saved as a draft. Nobody can see or book it until you publish it.', 'Carry on', [
        'event' => 'vendor/events.php?go=edit&id=' . rawurlencode($draft['id']), 'accommodation' => 'vendor/stays.php?go=rooms', 'tour' => 'vendor/tours.php?go=edit&id=' . rawurlencode($draft['id'])][$draft['listing_type']] ?? 'vendor/tickets.php'];
    elseif ($kind === 'transport' && !$taxi && uthenga_table_exists('tie_bus_fleet_vehicles') && dbCount('SELECT COUNT(*) FROM tie_bus_fleet_vehicles WHERE vendor_id = ?', [$vendorId]) > 0) $first = ['Add your first route', 'Your bus is saved. Now add where it goes and the fare, then the times it runs.', 'Add a route', 'vendor/trips.php?go=route'];
    $pay = !uthenga_table_exists('uthenga_vendor_payment_profiles') || dbCount('SELECT COUNT(*) FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) > 0;
    $soon = ['event' => 'Your first event', 'accommodation' => 'Your lodge or hotel', 'transport' => $taxi ? 'Your first trip' : 'Your buses and routes'][$kind] ?? 'What you sell';
    require_once __DIR__ . '/papers.php';
    $still = uthenga_business_missing($vendorId);
    echo '<section class="vs"><h2>' . ($waiting ? ($still ? 'Finish opening your business' : 'We are looking at your papers') : 'Start here') . '</h2><p>' . ($waiting ? ($still ? 'Your business opens by itself as soon as everything is in.' : 'We have everything. Our office wants to look at it first, and we will email you. You can do these now.') : 'Your business is open. Do these and you can sell and be paid.') . '</p><ol>';
    if ($waiting && $kind !== 'tour') echo '<li><div><strong>' . $soon . '</strong><p>This opens as soon as your business is open. Have your photos, prices and dates ready and it takes a few minutes.</p></div></li>';
    elseif ($waiting && $draft) echo '<li class="is-done"><div><strong>Your tour is written</strong><p>' . e($draft['title']) . ' goes on the website by itself when your business opens, if it has a date that has not passed.</p></div><a class="btn btn-secondary" href="' . BASE_URL . 'vendor/tours.php?go=tours">See your tours</a></li>';
    elseif ($first) echo '<li><div><strong>' . $first[0] . '</strong><p>' . $first[1] . '</p></div><a class="btn btn-primary" href="' . BASE_URL . $first[3] . '">' . $first[2] . '</a></li>';
    else {
        echo '<li><div><strong>Choose what you will sell first</strong><p>You can add the others later.</p><p class="vs-pick">';
        foreach (dashboard_vendor_services($vendorId, (string) $_SESSION['user_role'])['other'] as [$label, $icon, $href]) echo '<a class="btn btn-secondary" href="' . BASE_URL . e($href) . '">' . dashboard_icon_svg($icon) . e($label) . '</a>';
        echo '</p></div></li>';
    }
    foreach ([[!$still, 'Show us who you are', 'We still need ' . e(count($still) > 1 ? implode(', ', array_slice($still, 0, -1)) . ' and ' . end($still) : ($still[0] ?? '')) . '. All of it is locked away.', 'Add my papers', 'vendor/identity.php'], [$pay, 'Tell us where to send your money', 'A bank account, Airtel Money or TNM Mpamba.', 'Add a withdrawal account', 'vendor/payment-settings.php']] as [$done, $what, $why, $verb, $href])
        echo '<li' . ($done ? ' class="is-done"' : '') . '><div><strong>' . $what . '</strong><p>' . ($done ? 'Done.' : $why) . '</p></div>' . ($done ? '' : '<a class="btn btn-secondary" href="' . BASE_URL . $href . '">' . $verb . '</a>') . '</li>';
    echo '</ol><p>Stuck? <a href="' . BASE_URL . 'support.php">Ask the office</a> or call <a href="tel:' . e(preg_replace('/[^+\d]/', '', SUPPORT_PHONE)) . '">' . e(SUPPORT_PHONE) . '</a>.</p></section>';
    return true;
}

/** Listed something but told us no trade: the plain home. */
function vendor_home_other(string $vendorId): void
{
    $payable = uthenga_vendor_payable_summary($vendorId);
    vendor_figures([['Bookings', dbCount('SELECT COUNT(*) FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ?', [$vendorId]), 'All time'], ['Owed to you', formatMWK($payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]);
    vendor_todo_list($vendorId);
}

function vendor_todo_list(string $vendorId): void
{
    $todo = vendor_attention($vendorId);
    if (!$todo) return;
    echo '<section><h2>Needs you</h2><ul class="cx-todo">';
    foreach ($todo as [$what, $verb, $href]) echo '<li><span>' . e($what) . '</span><a href="' . BASE_URL . e($href) . '">' . e($verb) . '</a></li>';
    echo '</ul></section>';
}

/* ── Events: how is each show selling, and who is in ─────────────────────── */
function vendor_home_event(string $vendorId): void
{
    require_once __DIR__ . '/event_desk.php';
    require_once __DIR__ . '/event_setup.php'; uthenga_prepare_events($vendorId);
    $self = BASE_URL . 'vendor/events.php'; $all = event_list($vendorId); $by = ['sale' => [], 'hidden' => [], 'draft' => [], 'over' => [], 'cancelled' => []];
    foreach ($all as $e) $by[$e['state']][] = $e;
    $coming = [...$by['sale'], ...$by['hidden']]; usort($coming, static fn(array $a, array $b): int => [$a['start_date'], $a['start_time']] <=> [$b['start_date'], $b['start_time']]);
    $over = array_reverse([...$by['over'], ...$by['cancelled']]);
    $payable = uthenga_vendor_payable_summary($vendorId);
    $week = vendor_sales_between($vendorId, date('Y-m-d', strtotime('-6 days')), date('Y-m-d', strtotime('+1 day')));
    $row = static function (array $e) use ($self): void { $url = $self . '?go=' . ($e['state'] === 'draft' ? 'edit' : 'event') . '&amp;id=' . rawurlencode($e['id']); $has = (int) $e['places']; ?>
      <li><span class="cx-date"><?php if ($e['start_date']): ?><b><?= date('j', strtotime($e['start_date'])) ?></b><?= date('M', strtotime($e['start_date'])) ?><?php else: ?><b>?</b><?php endif; ?></span><div><a href="<?= $url ?>"><?= e($e['title']) ?></a><p><?= ['draft' => 'Not on sale yet', 'hidden' => 'Off the website', 'cancelled' => 'Cancelled'][$e['state']] ?? e(implode(', ', array_filter([$e['venue_name'], $e['venue_city']]))) ?></p></div><div class="ev-sold"><?php if ($e['state'] === 'draft'): ?><span>Finish it</span><?php else: ?><i><b style="width:<?= $has ? round($e['gone'] / $has * 100, 1) : 0 ?>%"></b></i><span><?= number_format((int) $e['gone']) ?> of <?= number_format($has) ?> sold</span><?php endif; ?></div></li>
    <?php }; ?>
    <p class="st-start"><a class="btn btn-primary" href="<?= $self ?>?go=new">Create an event</a><?php if ($by['sale'] || $by['hidden']): ?> <a class="btn btn-secondary" href="<?= $self ?>?go=sell">Sell a ticket yourself</a><?php endif; ?></p>
    <?php if ($next = $by['sale'][0] ?? null): $types = dbQuery('SELECT name, price, total_quantity, remaining_quantity FROM ticket_types WHERE listing_id = ? AND is_active = 1 ORDER BY sort_order, price', [$next['listing_id']]); $took = event_takings((string) $next['listing_id']); ?>
    <section class="ev-next">
      <a href="<?= $self ?>?go=event&amp;id=<?= rawurlencode($next['id']) ?>"><img src="<?= e(uthenga_shop_asset_url((string) $next['cover_image_url'])) ?>" alt=""></a>
      <div>
        <p class="ev-when"><?= $next['today'] ? 'Today' : e(uthenga_days_away($next['start_date'])) ?><?= $next['start_time'] ? ', ' . substr($next['start_time'], 0, 5) : '' ?></p>
        <h2><a href="<?= $self ?>?go=event&amp;id=<?= rawurlencode($next['id']) ?>"><?= e($next['title']) ?></a></h2><p><?= e(implode(', ', array_filter([$next['venue_name'], $next['venue_city']]))) ?></p>
        <ul class="ev-types"><?php foreach ($types as $t): $total = max(1, (int) $t['total_quantity']); $gone = $total - (int) $t['remaining_quantity']; ?><li><span><?= e($t['name']) ?> <small><?= $t['price'] > 0 ? formatMWK((float) $t['price']) : 'Free' ?></small></span><i><b style="width:<?= round($gone / $total * 100, 1) ?>%"></b></i><span><?= number_format($gone) ?> of <?= number_format($total) ?></span></li><?php endforeach; ?></ul>
        <p class="ev-do"><?php if ($next['today']): ?><a class="btn btn-primary" href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode($next['listing_id']) ?>">Open the gate</a> <strong><?= number_format($took['in']) ?> of <?= number_format($took['all']) ?> are in</strong><?php else: ?><a class="btn btn-secondary" href="<?= $self ?>?go=event&amp;id=<?= rawurlencode($next['id']) ?>">See who is coming</a> <strong><?= formatMWK($took['online'] + $took['door']) ?> so far</strong><?php endif; ?></p>
      </div>
    </section>
    <?php endif;
    vendor_figures([['Sold on Uthenga, last 7 days', number_format($week['bookings']) . ($week['bookings'] === 1 ? ' order' : ' orders'), formatMWK($week['sales'])], ['Events coming up', count($coming), $coming ? 'Last one on ' . date('j F', strtotime(end($coming)['start_date'])) : 'Nothing is on sale'], [...uthenga_balance_words((float) $payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]); ?>
    <div class="vw-split"><section><h2>Coming up</h2>
      <?php if (!$coming): ?><p class="cx-none">Nothing is on sale. Create an event, and it goes on the website.</p><?php else: ?><ul class="ev-list"><?php foreach ($coming as $e) $row($e); ?></ul><?php endif; ?>
      <?php if ($by['draft']): ?><h2>Not finished</h2><ul class="ev-list"><?php foreach ($by['draft'] as $e) $row($e); ?></ul><?php endif; ?>
      <?php if ($over): ?><details class="cx-closed"><summary>Over and cancelled (<?= count($over) ?>)</summary><ul class="ev-list"><?php foreach (array_slice($over, 0, 60) as $e) $row($e); ?></ul></details><?php endif; ?></section>
      <div><?php vendor_todo_list($vendorId); ?><section><h2>Sales on Uthenga, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section></div></div>
    <?php
}

/* ── Transport: a departure board ────────────────────────────────────────── */
function vendor_home_transport(string $vendorId): void
{
    if (!isset(dashboard_vendor_services($vendorId, (string) $_SESSION['user_role'])['mine']['bus'])) { vendor_home_taxi($vendorId); return; }
    require_once __DIR__ . '/trips.php';
    trip_daily();
    $self = BASE_URL . 'vendor/trips.php'; $today = uthenga_malawi('Y-m-d');
    $day = (string) ($_GET['day'] ?? '');
    $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && strtotime($day) ? $day : $today;
    $rows = trip_list($vendorId, trip_utc($day, '00:00'), trip_utc(date('Y-m-d', strtotime($day . ' +1 day')), '00:00'));
    $run = array_filter($rows, static fn(array $r): bool => $r['status'] !== 'cancelled');
    $seats = array_sum(array_column($run, 'seats')); $sold = $seats - array_sum(array_column($run, 'left_over'));
    $ids = array_column($run, 'id'); $cash = 0.0;
    if ($ids) foreach (dbQuery("SELECT s.price, b.details FROM tie_bus_tickets t INNER JOIN tie_bus_departure_seats s ON s.id = t.departure_seat_id INNER JOIN bookings b ON b.id = t.booking_id WHERE b.payment_gateway = 'desk' AND t.status <> 'cancelled' AND t.departure_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $c) if (!empty((json_decode((string) $c['details'], true) ?: [])['desk']['paid'])) $cash += (float) $c['price'];
    $payable = uthenga_vendor_payable_summary($vendorId);
    $start = $day < date('Y-m-d', strtotime($today . ' -1 day')) || $day > date('Y-m-d', strtotime($today . ' +5 days')) ? date('Y-m-d', strtotime($day . ' -3 days')) : date('Y-m-d', strtotime($today . ' -1 day'));
    $now = ['departed' => 'On the road', 'completed' => 'Finished', 'cancelled' => 'Cancelled', 'boarding' => 'Boarding'];
    ?>
    <p class="st-start"><a class="btn btn-primary" href="<?= $self ?>?go=sell">Sell a seat</a> <a class="btn btn-secondary" href="<?= $self ?>?go=timetable#new">Add a trip</a></p>
    <div class="tp-when"><nav class="bd-days" aria-label="Day"><?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime($start . " +$i days")); ?><a href="?day=<?= $d ?>"<?= $d === $day ? ' aria-current="date"' : '' ?>><?= $d === $today ? 'Today' : date('D', strtotime($d)) ?><b><?= date('j', strtotime($d)) ?></b></a><?php endfor; ?></nav>
      <form method="get"><label class="sr-only" for="day">Another day</label><input class="form-control" type="date" id="day" name="day" value="<?= $day ?>" data-go><noscript><button class="btn btn-secondary">Show</button></noscript></form></div>
    <section class="bd tp-board">
      <table><caption class="sr-only">Trips on <?= e(date('l j F', strtotime($day))) ?></caption>
        <thead><tr><th>Leaves</th><th>Trip</th><th>Bus</th><th>Seats sold</th><th>On board</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($rows as $r): $open = in_array($r['status'], ['scheduled', 'boarding'], true); $gone = $open && strtotime($r['departure_at'] . ' UTC') < time(); ?>
          <tr class="is-<?= e($r['status']) ?>"><td><?= uthenga_local_time($r['departure_at'], 'H:i') ?></td><td><a href="<?= $self ?>?go=trip&amp;id=<?= rawurlencode($r['id']) ?>"><?= e(trip_name($r)) ?></a></td>
            <td><?= $r['reg_number'] ? e($r['reg_number']) . ($r['driver_name'] ? '<small>' . e($r['driver_name']) . '</small>' : '') : 'No bus yet' ?></td><td><?= $r['seats'] - $r['left_over'] ?> of <?= (int) $r['seats'] ?></td><td><?= (int) $r['boarded'] ?></td>
            <td><?= $now[$r['status']] ?? (!$r['vehicle_id'] ? 'Not on sale' : ($gone ? 'Has it left?' : ($r['left_over'] < 1 ? 'Full' : 'On sale'))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="tp-empty">No trips on this day.</td></tr><?php endif; ?></tbody></table>
    </section>
    <?php vendor_figures([['Seats sold for this day', $sold . ' of ' . $seats, $seats ? round($sold / $seats * 100) . '% full' : 'No trips'], ['Fares you took yourself', formatMWK($cash), 'Seats you sold for this day'], [...uthenga_balance_words((float) $payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]); ?>
    <div class="vw-split fd-more"><section><h2>Sales on Uthenga, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section><div><?php vendor_todo_list($vendorId); ?></div></div>
    <?php
}

/** A taxi driver: the next trip first, then the others. */
function vendor_home_taxi(string $vendorId): void
{
    require_once __DIR__ . '/shared_taxi.php';
    require_once __DIR__ . '/trips.php';
    trip_daily();
    $trips = dbQuery("SELECT * FROM ride_sharing_trips WHERE driver_id = ? AND status IN ('open', 'full') ORDER BY departure_datetime LIMIT 30", [$vendorId]);
    $last = dbQueryOne('SELECT id, pickup_location, destination FROM ride_sharing_trips WHERE driver_id = ? ORDER BY created_at DESC LIMIT 1', [$vendorId]);
    $self = BASE_URL . 'vendor/taxi.php'; $today = uthenga_malawi('Y-m-d'); ?>
    <p class="st-start"><a class="btn btn-primary" href="<?= $self ?>#new">Post a trip</a><?php if ($last): ?> <a class="btn btn-secondary" href="<?= $self ?>?again=<?= rawurlencode($last['id']) ?>#new">Post <?= e(UthengaTaxi::name($last)) ?> again</a><?php endif; ?></p>
    <?php if ($next = array_shift($trips)): $at = strtotime($next['departure_datetime']); $people = UthengaTaxi::passengers($next['id']); ?>
    <div class="st-now"><div><p class="st-days"><?= e(UthengaTaxi::name($next)) ?></p><p><?= date('Y-m-d', $at) === $today ? 'Today' : date('l j F', $at) ?> at <?= date('H:i', $at) ?>. <?= (int) $next['booked_seats'] ?> of <?= (int) $next['available_seats'] ?> seats booked.</p><p>You collect <strong><?= formatMWK(array_sum(array_column($people, 'total_price'))) ?></strong>.</p></div><div class="st-do"><a class="btn btn-primary" href="<?= $self ?>?trip=<?= rawurlencode($next['id']) ?>">See passengers</a><?php if (date('Y-m-d', $at) === $today): ?><a class="btn btn-secondary" href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode('taxi:' . $next['id']) ?>">Scan tickets</a><?php endif; ?></div></div>
    <?php else: ?><p class="cx-none">You have no trips coming up. Post one, and people looking for that route will see it.</p><?php endif;
    if ($trips): ?><h2>After that</h2><ul class="tx-trips"><?php foreach ($trips as $t): $at = strtotime($t['departure_datetime']); ?><li><a href="<?= $self ?>?trip=<?= rawurlencode($t['id']) ?>"><span class="cx-date"><b><?= date('j', $at) ?></b><?= date('M', $at) ?></span><span><strong><?= e(UthengaTaxi::name($t)) ?></strong><small><?= date('H:i', $at) ?>, <?= formatMWK((float) $t['price_per_seat']) ?> a seat</small></span><span class="tx-seats"><b><?= (int) $t['booked_seats'] ?></b> of <?= (int) $t['available_seats'] ?> booked</span></a></li><?php endforeach; ?></ul><?php endif;
    vendor_todo_list($vendorId);
}

/* ── Accommodation: who is coming, who is going, what is free ────────────── */
function vendor_home_accommodation(string $vendorId): void
{
    require_once __DIR__ . '/stays.php';
    $today = uthenga_malawi('Y-m-d'); $self = BASE_URL . 'vendor/stays.php';
    $places = stay_places($vendorId); $several = count($places) > 1;
    if (!$places) { echo '<p class="cx-none">Add your lodge, then its rooms, and this fills itself in.</p><p><a class="btn btn-primary" href="' . $self . '?go=place">Add your place</a></p>'; return; }
    $coming = stay_bookings($places, 'coming'); $here = stay_bookings($places, 'here');
    $in = array_filter($coming, static fn(array $r): bool => $r['status'] === 'CONFIRMED' && $r['check_in_date'] <= $today);
    $ask = array_filter($coming, static fn(array $r): bool => $r['status'] === 'PENDING_APPROVAL');
    $out = array_filter($here, static fn(array $r): bool => $r['check_out_date'] <= $today);
    $stay = array_filter($here, static fn(array $r): bool => $r['check_out_date'] > $today);
    $csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '"><input type="hidden" name="back" value="today">';
    $press = static fn(string $at, string $do, string $id, string $word, string $class, string $ask = ''): string => '<form method="post" action="' . $self . '"' . ($ask !== '' ? ' data-ask="' . e($ask) . '"' : '') . '>' . $csrf . '<input type="hidden" name="at" value="' . e($at) . '"><input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . e($id) . '"><button class="' . $class . '">' . $word . '</button></form>';
    $people = static function (array $list, string $empty, callable $button) use ($self, $several): void {
        if (!$list) { echo '<p class="cx-none">' . e($empty) . '</p>'; return; }
        echo '<ul class="st-list st-list--do">';
        foreach ($list as $r) echo '<li><a href="' . $self . '?go=booking&amp;id=' . rawurlencode($r['id']) . '"><span class="st-who"><strong>' . e($r['guest_name']) . '</strong><span>' . e($r['doors'] ?: stay_line($r)) . ', until ' . date('D j M', strtotime($r['check_out_date'])) . ($several ? '. ' . e($r['place']) : '') . '</span>' . ((float) $r['balance_due'] > 0 ? '<span class="st-owed">' . formatMWK((float) $r['balance_due']) . ' to pay</span>' : '') . ($r['say'] === 'Late' || $r['say'] === 'Never checked in' ? '<span class="st-owed">Was due ' . date('D j M', strtotime($r['check_in_date'])) . '</span>' : '') . '</span></a>' . $button($r) . '</li>';
        echo '</ul>';
    };
    $beds = false; $ready = []; $dirty = []; $shut = 0; $doors = 0;
    foreach ($places as $p) foreach (stay_doors((string) $p['id']) as $u) { $doors++; $beds = $beds || $u['sold_by'] === 'bed'; if ($u['state'] === 'dirty') $dirty[] = $u + ['place' => $p['name']]; if ($u['state'] === 'ready') $ready[$u['room_type_id']] = ($ready[$u['room_type_id']] ?? 0) + 1; if ($u['state'] === 'shut') $shut++; }
    $taken = array_sum(array_column($here, 'quantity'));
    $payable = uthenga_vendor_payable_summary($vendorId);
    ?>
    <p class="st-start"><a class="btn btn-primary" href="<?= $self ?>?go=new&amp;now=1">Someone just walked in</a> <a class="btn btn-secondary" href="<?= $self ?>?go=new">Add a booking</a></p>
    <?php if ($ask): ?><section class="st-ask"><h2>Waiting for your yes</h2><?php $people($ask, '', static fn(array $r): string => $press($r['property_id'], 'yes', $r['id'], 'Say yes', 'btn btn-primary btn-sm')); ?></section><?php endif; ?>
    <div class="fd st-today">
      <section><h2><b><?= count($in) ?></b> to check in</h2><?php $people($in, 'Nobody is due today.', static fn(array $r): string => $r['check_out_date'] <= $today || $r['quantity'] > ($ready[$r['room_type_id']] ?? 0) ? '<a class="btn btn-secondary btn-sm" href="' . $self . '?go=booking&amp;id=' . rawurlencode($r['id']) . '">Open</a>' : $press($r['property_id'], 'in', $r['id'], 'Check in', 'btn btn-primary btn-sm')); ?></section>
      <section><h2><b><?= count($out) ?></b> leaving today</h2><?php $people($out, 'Nobody is due to leave.', static fn(array $r): string => $press($r['property_id'], 'out', $r['id'], 'Check out', 'btn btn-primary btn-sm', (float) $r['balance_due'] > 0 ? $r['guest_name'] . ' still has ' . strip_tags(formatMWK((float) $r['balance_due'])) . ' to pay. Check them out anyway?' : '')); ?></section>
      <section><h2><b><?= count($dirty) ?></b> to clean</h2><?php if (!$dirty): ?><p class="cx-none">Every room is clean.</p><?php else: ?><ul class="st-list st-list--do"><?php foreach (array_slice($dirty, 0, 8) as $u): ?><li><span class="st-who"><strong><?= e($u['unit_code']) ?></strong><?= $several ? '<span>' . e($u['place']) . '</span>' : '' ?></span><?= $press($u['property_id'], 'clean', $u['id'], 'It is clean', 'btn btn-secondary btn-sm') ?></li><?php endforeach; ?></ul><?php endif; ?><p><a href="<?= $self ?>?go=board">Open the room board</a></p></section>
    </div>
    <p class="st-sum"><strong><?= $taken ?> of <?= $doors ?></strong> <?= $beds ? 'rooms and beds' : 'rooms' ?> have a guest now<?= $shut ? ', ' . $shut . ' closed' : '' ?>. <?= count($stay) ?> <?= count($stay) === 1 ? 'guest is' : 'guests are' ?> staying on. <?= implode(': <strong>', uthenga_balance_words((float) $payable['unpaid'])) ?></strong>.</p>
    <div class="cx-head"><h2>Rooms free, next two weeks</h2><a href="<?= $self ?>?go=calendar">Change prices or stop selling</a></div>
    <div class="ws-scroll"><table class="fd-grid"><thead><tr><th>Room</th><?php for ($i = 0; $i < 14; $i++): $d = strtotime("$today +$i days"); ?><th<?= in_array(date('N', $d), ['6', '7'], true) ? ' class="is-weekend"' : '' ?>><?= date('D', $d) ?><b><?= date('j', $d) ?></b></th><?php endfor; ?></tr></thead><tbody>
      <?php foreach ($places as $p): $grid = stay_nights((string) $p['id'], $today, 14); foreach (stay_rooms((string) $p['id']) as $r): ?><tr><th><?= e($r['room_name']) ?><?= $several ? '<small>' . e($p['name']) . '</small>' : '' ?></th><?php foreach ($grid[$r['id']] as $d => $n): ?><td class="is-<?= $n['closed'] ? 'none' : ($n['free'] === 0 ? 'full' : ($n['free'] / max(1, $n['total']) < .34 ? 'low' : 'ok')) ?>"><?= $n['closed'] ? 'Shut' : ($n['free'] ?: 'Full') ?></td><?php endforeach; ?></tr><?php endforeach; endforeach; ?></tbody></table></div>
    <div class="vw-split fd-more"><section><h2>Sales on Uthenga, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section><div><?php vendor_todo_list($vendorId); ?></div></div>
    <?php
}

/* ── Tours: places left on each date ─────────────────────────────────────── */
function vendor_home_tour(string $vendorId): void
{
    require_once __DIR__ . '/tour_desk.php';
    $self = BASE_URL . 'vendor/tours.php'; $today = uthenga_malawi('Y-m-d'); $tours = tour_list($vendorId); $rows = []; $come = 0;
    foreach ($tours as $t) {
        $people = tour_people((string) $t['id']);
        foreach (array_unique([...array_slice($t['is_active'] ? $t['next'] : [], 0, 14), ...array_filter(array_keys($people), static fn($d): bool => $d >= $today)]) as $d) { $n = count($people[$d] ?? []); $rows[] = [$d, $t, $n, count(array_filter($people[$d] ?? [], static fn(array $p): bool => (bool) $p['checked_in_at']))]; if ($d <= date('Y-m-d', strtotime($today . ' +6 days'))) $come += $n; }
    }
    usort($rows, static fn(array $a, array $b): int => [$a[0], $a[1]['leaves'], $a[1]['title']] <=> [$b[0], $b[1]['leaves'], $b[1]['title']]);
    $now = array_values(array_filter($rows, static fn(array $r): bool => $r[0] === $today)); $soon = array_values(array_filter($rows, static fn(array $r): bool => $r[0] > $today));
    $payable = uthenga_vendor_payable_summary($vendorId); $week = vendor_sales_between($vendorId, date('Y-m-d', strtotime('-6 days')), date('Y-m-d', strtotime('+1 day'))); ?>
    <p class="st-start"><a class="btn btn-primary" href="<?= $self ?>?go=book">Book someone in</a> <a class="btn btn-secondary" href="<?= $self ?>?go=new">Add a tour</a></p>
    <?php foreach ($now as [$d, $t, $n, $in]): ?><div class="st-now"><div><p class="st-days"><?= e($t['title']) ?></p><p>Today<?= $t['leaves'] !== '' ? ' at ' . $t['leaves'] : '' ?><?= $t['meet'] !== '' ? ', from ' . e($t['meet']) : '' ?>. <?= $n ? $n . ($n === 1 ? ' person is' : ' people are') . ' coming, ' . $in . ' here.' : 'Nobody is booked.' ?></p></div><div class="st-do"><?php if ($n): ?><a class="btn btn-primary" href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode($t['id'] . '@' . $d) ?>">Check people in</a><?php endif; ?><a class="btn btn-secondary" href="<?= $self ?>?go=day&amp;id=<?= rawurlencode($t['id']) ?>&amp;day=<?= $d ?>">See the list</a></div></div><?php endforeach; ?>
    <?php vendor_figures([['People coming, next 7 days', number_format($come), $soon ? 'Next on ' . date('l j F', strtotime($soon[0][0])) : 'No days are open'], ['Sold on Uthenga, last 7 days', formatMWK($week['sales']), $week['bookings'] . ($week['bookings'] === 1 ? ' booking' : ' bookings')], [...uthenga_balance_words((float) $payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]); ?>
    <div class="vw-split"><section><h2>Coming up</h2><?php if (!$soon): ?><p class="cx-none">No days are open. Open a tour and say when it runs.</p><?php else: ?><ul class="ev-list"><?php foreach (array_slice($soon, 0, 12) as [$d, $t, $n]): ?><li><span class="cx-date"><b><?= date('j', strtotime($d)) ?></b><?= date('M', strtotime($d)) ?></span><div><a href="<?= $self ?>?go=day&amp;id=<?= rawurlencode($t['id']) ?>&amp;day=<?= $d ?>"><?= e($t['title']) ?></a><p><?= date('l', strtotime($d)) ?><?= $t['leaves'] !== '' ? ', ' . $t['leaves'] : '' ?></p></div><div class="ev-sold"><i><b style="width:<?= $t['size'] ? min(100, round($n / $t['size'] * 100, 1)) : 0 ?>%"></b></i><span><?= $n ?> of <?= $t['size'] ?></span></div></li><?php endforeach; ?></ul><?php endif; ?></section>
      <div><?php vendor_todo_list($vendorId); ?><section><h2>Sales on Uthenga, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section></div></div>
    <?php
}
