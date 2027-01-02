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
        'event' => ['Create your first event', 'Add its name, poster, date and place, then its tickets and prices. You can keep it as a draft until it is ready.', 'Create an event', 'vendor/events-control-center.php#new'],
        'accommodation' => ['Add your lodge or hotel', 'Add its name, photos and place, then each kind of room with its price. It takes about ten minutes.', 'Add your place', 'vendor/stays.php?go=place'],
        'tour' => ['Add your first tour', 'Say what people will see, the price, the group size and the dates it runs.', 'Add a tour', 'vendor/tours-control-center.php?tour=new'],
        'transport' => ['Add a bus, then a route', 'Add the bus and its seats, the route and its fare, then schedule the first departure.', 'Add a bus', 'vendor/bus-control-center.php#buses'],
    ][$kind] ?? null;
    // Pick up where they left off.
    $draft = dbQueryOne('SELECT id, title, listing_type FROM listings WHERE vendor_id = ? AND is_active = 0 ORDER BY created_at DESC LIMIT 1', [$vendorId]) ?: null;
    if (!$draft && uthenga_table_exists('tie_accommodation_properties') && ($place = dbQueryOne('SELECT name FROM tie_accommodation_properties WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 1', [$vendorId]))) $draft = ['id' => '', 'title' => $place['name'], 'listing_type' => 'accommodation'];
    if ($draft && $draft['listing_type'] !== 'transport') $first = ['Finish ' . ($draft['title'] !== '' ? $draft['title'] : 'your draft'), 'It is saved as a draft. Nobody can see or book it until you publish it.', 'Carry on', [
        'event' => 'vendor/events-control-center.php#events', 'accommodation' => 'vendor/stays.php?go=rooms', 'tour' => 'vendor/tours-control-center.php?tour=' . rawurlencode($draft['id'])][$draft['listing_type']] ?? 'vendor/tickets.php'];
    elseif ($kind === 'transport' && !$taxi && uthenga_table_exists('tie_bus_fleet_vehicles') && dbCount('SELECT COUNT(*) FROM tie_bus_fleet_vehicles WHERE vendor_id = ?', [$vendorId]) > 0) $first = ['Add your first route', 'Your bus is saved. Now add where it goes and the fare, then schedule a departure.', 'Add a route', 'vendor/bus-control-center.php#routes'];
    $pay = !uthenga_table_exists('uthenga_vendor_payment_profiles') || dbCount('SELECT COUNT(*) FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) > 0;
    $soon = ['event' => 'Your first event', 'accommodation' => 'Your lodge or hotel', 'transport' => $taxi ? 'Your first trip' : 'Your buses and routes'][$kind] ?? 'What you sell';
    require_once __DIR__ . '/papers.php';
    $still = uthenga_business_missing($vendorId);
    echo '<section class="vs"><h2>' . ($waiting ? ($still ? 'Finish opening your business' : 'We are looking at your papers') : 'Start here') . '</h2><p>' . ($waiting ? ($still ? 'Your business opens by itself as soon as everything is in.' : 'We have everything. Our office wants to look at it first, and we will email you. You can do these now.') : 'Your business is open. Do these and you can sell and be paid.') . '</p><ol>';
    if ($waiting && $kind !== 'tour') echo '<li><div><strong>' . $soon . '</strong><p>This opens as soon as your business is open. Have your photos, prices and dates ready and it takes a few minutes.</p></div></li>';
    elseif ($waiting && $draft) echo '<li class="is-done"><div><strong>Your tour is written</strong><p>' . e($draft['title']) . ' goes on the website by itself when your business opens, if it has a date that has not passed.</p></div><a class="btn btn-secondary" href="' . BASE_URL . 'vendor/tours-control-center.php">See your tours</a></li>';
    elseif ($first) echo '<li><div><strong>' . $first[0] . '</strong><p>' . $first[1] . '</p></div><a class="btn btn-primary" href="' . BASE_URL . $first[3] . '">' . $first[2] . '</a></li>';
    else {
        echo '<li><div><strong>Choose what you will sell first</strong><p>You can add the others later.</p><p class="vs-pick">';
        foreach (dashboard_vendor_services($vendorId, (string) $_SESSION['user_role'])['other'] as [$label, $icon, $href]) echo '<a class="btn btn-secondary" href="' . BASE_URL . e($href) . '">' . dashboard_icon_svg($icon) . e($label) . '</a>';
        echo '</p></div></li>';
    }
    foreach ([[!$still, 'Show us who you are', 'We still need ' . e(count($still) > 1 ? implode(', ', array_slice($still, 0, -1)) . ' and ' . end($still) : ($still[0] ?? '')) . '. All of it is locked away.', 'Add my papers', 'vendor/identity.php'], [$pay, 'Tell us where to send your money', 'A bank account, Airtel Money or TNM Mpamba.', 'Add payout details', 'vendor/payment-settings.php']] as [$done, $what, $why, $verb, $href])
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
    $events = dbQuery(
        "SELECT l.id, l.title, l.location, l.image, e.start_date, COALESCE(e.end_date, e.start_date) AS end_date, e.start_time FROM listings l INNER JOIN tie_events_events e ON e.listing_id = l.id
         WHERE l.vendor_id = ? AND l.is_active = 1 AND COALESCE(e.end_date, e.start_date) >= CURDATE() ORDER BY e.start_date, e.start_time LIMIT 30", [$vendorId]
    );
    $payable = uthenga_vendor_payable_summary($vendorId);
    $week = vendor_sales_between($vendorId, date('Y-m-d', strtotime('-6 days')), date('Y-m-d', strtotime('+1 day')));
    $first = $events[0] ?? null;
    if ($first):
        $types = dbQuery('SELECT name, price, total_quantity, remaining_quantity FROM ticket_types WHERE listing_id = ? AND is_active = 1 ORDER BY price', [$first['id']]);
        $sold = dbQueryOne("SELECT COALESCE(SUM(quantity), 0) AS n, COALESCE(SUM(total_price), 0) AS m FROM bookings WHERE listing_id = ? AND LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled'", [$first['id']]);
        $gate = UthengaGate::count($first['id']);
        $isToday = $first['start_date'] <= uthenga_malawi('Y-m-d');
    ?>
    <section class="ev-next">
      <img src="<?= e($first['image']) ?>" alt="">
      <div>
        <p class="ev-when"><?= $isToday ? 'Today' : e(uthenga_days_away($first['start_date'])) ?><?= $first['start_time'] ? ', ' . substr($first['start_time'], 0, 5) : '' ?></p>
        <h2><?= e($first['title']) ?></h2><p><?= e($first['location']) ?></p>
        <ul class="ev-types"><?php foreach ($types as $t): $total = max(1, (int) $t['total_quantity']); $gone = $total - (int) $t['remaining_quantity']; ?><li><span><?= e($t['name']) ?> <small><?= $t['price'] > 0 ? formatMWK((float) $t['price']) : 'Free' ?></small></span><i><b style="width:<?= round($gone / $total * 100, 1) ?>%"></b></i><span><?= number_format($gone) ?> of <?= number_format($total) ?></span></li><?php endforeach; ?></ul>
        <p class="ev-do"><?php if ($isToday): ?><a class="btn btn-primary" href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode($first['id']) ?>">Open the gate</a> <strong><?= $gate['in'] ?> of <?= $gate['sold'] ?> are in</strong><?php else: ?><a class="btn btn-primary" href="<?= BASE_URL ?>vendor/tickets.php?for=<?= rawurlencode($first['id']) ?>">Manage tickets</a> <strong><?= formatMWK((float) $sold['m']) ?> sold so far</strong><?php endif; ?></p>
      </div>
    </section>
    <?php endif;
    vendor_figures([['Tickets sold, last 7 days', number_format($week['bookings']) . ' orders', formatMWK($week['sales'])], ['Events coming up', count($events), $events ? 'Last one on ' . date('j F', strtotime(end($events)['start_date'])) : 'None published'], [...uthenga_balance_words((float) $payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]);
    ?>
    <div class="vw-split"><section><div class="cx-head"><h2>All upcoming events</h2><a href="<?= BASE_URL ?>vendor/events-control-center.php#new">Create an event</a></div>
      <?php if (!$events): ?><p class="cx-none">No events are on sale. Create one, add its tickets, and it goes on the website.</p><?php else: ?><ul class="ev-list"><?php foreach ($events as $e): $c = dbQueryOne('SELECT COALESCE(SUM(total_quantity), 0) AS total, COALESCE(SUM(total_quantity - remaining_quantity), 0) AS gone FROM ticket_types WHERE listing_id = ? AND is_active = 1', [$e['id']]); ?>
        <li><span class="cx-date"><b><?= date('j', strtotime($e['start_date'])) ?></b><?= date('M', strtotime($e['start_date'])) ?></span><div><a href="<?= BASE_URL ?>vendor/tickets.php?for=<?= rawurlencode($e['id']) ?>"><?= e($e['title']) ?></a><p><?= e($e['location']) ?></p></div><div class="ev-sold"><i><b style="width:<?= $c['total'] ? round($c['gone'] / $c['total'] * 100, 1) : 0 ?>%"></b></i><span><?= number_format((int) $c['gone']) ?> of <?= number_format((int) $c['total']) ?></span></div></li><?php endforeach; ?></ul><?php endif; ?></section>
      <div><?php vendor_todo_list($vendorId); ?><section><h2>Sales, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section></div></div>
    <?php
}

/* ── Transport: a departure board ────────────────────────────────────────── */
function vendor_home_transport(string $vendorId): void
{
    $day = (string) ($_GET['day'] ?? '');
    $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && strtotime($day) ? $day : uthenga_malawi('Y-m-d');
    // Departures are kept in UTC; the board shows a Malawi day.
    $zone = new DateTimeZone('Africa/Blantyre');
    $from = (new DateTimeImmutable($day . ' 00:00', $zone))->setTimezone(new DateTimeZone('UTC'));
    $rows = dbQuery(
        "SELECT d.*, l.title, l.meta, v.reg_number, dr.name AS driver_name,
                (SELECT COALESCE(SUM(s.total_seats), 0) FROM tie_bus_departure_seats s WHERE s.departure_id = d.id) AS seats,
                (SELECT COUNT(*) FROM tie_bus_tickets t WHERE t.departure_id = d.id AND t.status <> 'cancelled') AS sold,
                (SELECT COUNT(*) FROM tie_bus_tickets t WHERE t.departure_id = d.id AND t.status = 'boarded') AS boarded
         FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id LEFT JOIN tie_bus_fleet_vehicles v ON v.id = d.vehicle_id LEFT JOIN tie_bus_drivers dr ON dr.id = d.driver_id
         WHERE l.vendor_id = ? AND d.departure_at >= ? AND d.departure_at < ? ORDER BY d.departure_at", [$vendorId, $from->format('Y-m-d H:i:s'), $from->modify('+1 day')->format('Y-m-d H:i:s')]
    );
    $seats = array_sum(array_column($rows, 'seats')); $sold = array_sum(array_column($rows, 'sold'));
    $noBus = count(array_filter($rows, static fn(array $r): bool => !$r['vehicle_id'] && $r['status'] === 'scheduled'));
    $payable = uthenga_vendor_payable_summary($vendorId);
    ?>
    <nav class="bd-days" aria-label="Day"><?php for ($i = -1; $i < 6; $i++): $d = date('Y-m-d', strtotime(sprintf('%+d days', $i))); ?><a href="?day=<?= $d ?>"<?= $d === $day ? ' aria-current="date"' : '' ?>><?= $i === 0 ? 'Today' : date('D', strtotime($d)) ?><b><?= date('j', strtotime($d)) ?></b></a><?php endfor; ?></nav>
    <section class="bd">
      <table><caption class="sr-only">Departures on <?= e(date('l j F', strtotime($day))) ?></caption>
        <thead><tr><th>Leaves</th><th>To</th><th>From</th><th>Bus</th><th>Seats sold</th><th>On board</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
        <?php foreach ($rows as $r): $m = json_decode((string) $r['meta'], true) ?: []; $full = $r['seats'] > 0 && $r['sold'] >= $r['seats']; ?>
          <tr class="is-<?= e($r['status']) ?>"><td><?= uthenga_local_time($r['departure_at'], 'H:i') ?></td><td><?= e($m['routeTo'] ?? $r['title']) ?></td><td><?= e($m['routeFrom'] ?? '') ?></td>
            <td><?= $r['reg_number'] ? e($r['reg_number']) . ($r['driver_name'] ? '<small>' . e($r['driver_name']) . '</small>' : '') : 'No bus yet' ?></td><td><?= $r['sold'] ?> / <?= $r['seats'] ?></td><td><?= $r['boarded'] ?></td>
            <td><?= $r['status'] === 'scheduled' ? ($full ? 'Full' : 'On time') : e(ucfirst($r['status'])) ?></td>
            <td><?php if (in_array($r['status'], ['scheduled', 'boarding'], true) && $day === uthenga_malawi('Y-m-d')): ?><a href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode('bus:' . $r['id']) ?>">Board</a><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8">No departures on this day.</td></tr><?php endif; ?></tbody></table>
    </section>
    <?php vendor_figures([['Seats sold on this day', $sold . ' of ' . $seats, $seats ? round($sold / $seats * 100) . '% full' : 'Nothing scheduled'], ['Trips without a bus', $noBus, $noBus ? 'Tickets cannot be sold until one is assigned. <a href="' . BASE_URL . 'vendor/bus-control-center.php">Assign buses</a>' : 'All set'], [...uthenga_balance_words((float) $payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]);
    $routes = dbQuery("SELECT l.title, COALESCE(SUM(b.quantity), 0) AS seats, COALESCE(SUM(b.total_price), 0) AS money FROM listings l LEFT JOIN bookings b ON b.listing_id = l.id AND LOWER(b.payment_status) = 'paid' AND b.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY) WHERE l.vendor_id = ? AND l.listing_type = 'transport' AND l.is_active = 1 GROUP BY l.id, l.title ORDER BY money DESC", [$vendorId]); ?>
    <div class="vw-split"><section><div class="cx-head"><h2>Routes, last 30 days</h2><a href="<?= BASE_URL ?>vendor/bus-control-center.php">Schedule a trip</a></div><table class="ws-table"><thead><tr><th>Route</th><th class="num">Seats</th><th class="num">Fares</th></tr></thead><tbody><?php foreach ($routes as $r): ?><tr><td><?= e($r['title']) ?></td><td class="num"><?= number_format((int) $r['seats']) ?></td><td class="num"><?= formatMWK((float) $r['money']) ?></td></tr><?php endforeach; ?></tbody></table></section><div><?php vendor_todo_list($vendorId); ?></div></div>
    <?php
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
    $dates = [];
    foreach (dbQuery("SELECT * FROM listings WHERE vendor_id = ? AND listing_type = 'tour' AND is_active = 1", [$vendorId]) as $t) {
        $m = json_decode((string) $t['meta'], true) ?: [];
        foreach ((array) ($m['datesAvailable'] ?? []) as $d) if ($d >= uthenga_malawi('Y-m-d')) $dates[] = [$d, $t, (int) ($m['maxGroupSize'] ?? 0), uthenga_tour_places_left($t, $d)];
    }
    usort($dates, static fn(array $a, array $b): int => strcmp($a[0], $b[0]));
    $payable = uthenga_vendor_payable_summary($vendorId);
    $week = vendor_sales_between($vendorId, date('Y-m-d', strtotime('-6 days')), date('Y-m-d', strtotime('+1 day')));
    vendor_figures([['Sales, last 7 days', formatMWK($week['sales']), $week['bookings'] . ' bookings'], ['Departures planned', count($dates), $dates ? 'Next on ' . date('j F', strtotime($dates[0][0])) : 'Add dates to sell places'], [...uthenga_balance_words((float) $payable['unpaid']), '<a href="' . BASE_URL . 'vendor/portal.php?tab=money">See how it is worked out</a>']]);
    ?>
    <div class="vw-split"><section><div class="cx-head"><h2>Departures</h2><a href="<?= BASE_URL ?>vendor/tours-control-center.php?tour=new">Add a tour</a></div><?php if (!$dates): ?><p class="cx-none">No dates are open.</p><?php else: ?><ul class="ev-list"><?php foreach (array_slice($dates, 0, 20) as [$d, $t, $size, $left]): ?><li><span class="cx-date"><b><?= date('j', strtotime($d)) ?></b><?= date('M', strtotime($d)) ?></span><div><a href="<?= BASE_URL ?>vendor/tours-control-center.php?tour=<?= rawurlencode($t['id']) ?>"><?= e($t['title']) ?></a><p><?= e($t['location']) ?></p><?php if ($d === uthenga_malawi('Y-m-d')): ?><p><a href="<?= BASE_URL ?>vendor/scan-tickets.php?door=<?= rawurlencode($t['id'] . '@' . $d) ?>">Check people in</a></p><?php endif; ?></div><div class="ev-sold"><i><b style="width:<?= $size ? round(($size - $left) / $size * 100) : 0 ?>%"></b></i><span><?= $size - $left ?> of <?= $size ?></span></div></li><?php endforeach; ?></ul><?php endif; ?></section>
      <div><?php vendor_todo_list($vendorId); ?><section><h2>Sales, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section></div></div>
    <?php
}
