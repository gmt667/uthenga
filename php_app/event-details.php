<?php
/**
 * One event, place to stay or tour: what it is, and the ticket to book it.
 * Buses are sold by departure, so a bus route goes to the bus page.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';

$id = trim((string) ($_GET['id'] ?? $_GET['listing_id'] ?? ''));
$type = trim((string) ($_GET['type'] ?? $_GET['listing_type'] ?? ''));
$listing = null;
foreach ($id === '' ? [] : array_unique(array_filter([$type, 'event', 'property', 'tour', 'transport'])) as $candidate) {
    if (in_array($candidate, ['event', 'property', 'accommodation', 'tour', 'transport'], true) && ($listing = marketplace_resolve_entity($candidate, $id))) break;
}
$kind = (string) ($listing['listing_type'] ?? '');
$meta = json_decode((string) ($listing['meta'] ?? ''), true) ?: [];
if ($kind === 'transport') {
    redirect(BASE_URL . 'bus-tickets.php?' . http_build_query(array_filter(['from' => $meta['routeFrom'] ?? '', 'to' => $meta['routeTo'] ?? ''])));
}
$lists = ['event' => ['events.php', 'All events'], 'accommodation' => ['hotels.php', 'All places to stay'], 'tour' => ['tours.php', 'All tours']];
$activeNav = ['accommodation' => 'stays', 'tour' => 'tourism'][$kind] ?? 'events';
$pageStyles = ['assets/css/listing.css', 'assets/css/video.css'];
require_once __DIR__ . '/includes/videos.php';

if (!$listing || !isset($lists[$kind])) {
    http_response_code(404);
    $pageTitle = 'Not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="ut-wrap ld-missing"><h1>That is not here any more</h1><p>It may have finished, or been taken down by its owner.</p><p><a class="btn btn-primary" href="' . BASE_URL . 'events.php">See what is on</a> <a class="btn btn-secondary" href="' . BASE_URL . 'hotels.php">Find a place to stay</a></p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$userId = isLoggedIn() ? (string) $_SESSION['user_id'] : '';
$isOwner = $userId !== '' && $userId === (string) $listing['vendor_id'];
$isCustomer = $userId !== '' && !$isOwner && hasRole([ROLE_CUSTOMER]);
$here = BASE_URL . 'event-details.php?' . http_build_query(['type' => $listing['type'] ?? $type, 'id' => $id]);
$sample = uthenga_is_unsellable_sample((string) $listing['vendor_id']) || !empty($meta['sample']);
$sellable = !uthenga_is_unsellable_sample((string) $listing['vendor_id']);
$pictures = array_values(array_unique(array_filter(array_merge([(string) $listing['image']], json_decode((string) ($listing['gallery'] ?? ''), true) ?: []))));
$money = static fn(float $amount): string => $amount > 0 ? formatMWK($amount) : 'Free';

$reviews = !uthenga_table_exists('customer_reviews') ? dbQuery("SELECT rating, '' AS title, comment, review_date AS created_at, user_name AS name FROM reviews WHERE listing_id = ? ORDER BY review_date DESC LIMIT 30", [$id]) : dbQuery("SELECT cr.rating, cr.title, cr.comment, cr.created_at, u.full_name AS name FROM customer_reviews cr LEFT JOIN users u ON u.id = cr.user_id WHERE cr.reference_id = ? AND cr.status = 'published' ORDER BY cr.created_at DESC LIMIT 30", [$id]);
$score = $reviews ? array_sum(array_column($reviews, 'rating')) / count($reviews) : 0;
$canReview = $isCustomer && dbCount("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND listing_id = ? AND LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled'", [$userId, $id]) > 0;
$favourite = $kind === 'accommodation' ? 'property' : $kind;
$saved = $isCustomer && (uthenga_table_exists('favorites')
    ? dbCount('SELECT COUNT(*) FROM favorites WHERE user_id = ? AND reference_id = ? AND favorite_type = ?', [$userId, $id, $favourite])
    : dbCount('SELECT COUNT(*) FROM wishlist WHERE user_id = ? AND listing_id = ?', [$userId, $id])) > 0;

$tickets = $rooms = $dates = $programme = [];
$when = null;
$over = false;
if ($kind === 'event') {
    $record = uthenga_table_exists('tie_events_events') ? dbQueryOne('SELECT * FROM tie_events_events WHERE listing_id = ? LIMIT 1', [$id]) : null;
    $start = strtotime((string) ($meta['date'] ?? $record['start_date'] ?? '')) ?: null;
    $when = $start;
    $lastDay = strtotime((string) ($record['end_date'] ?? '')) ?: $start;
    $over = $lastDay !== null && date('Y-m-d', $lastDay) < date('Y-m-d');
    $programme = array_filter((array) ($meta['programme'] ?? $meta['schedule'] ?? []), 'is_array');
    foreach (dbQuery('SELECT id, name, description, price, remaining_quantity, min_qty, max_per_customer, sale_start, (sale_start IS NOT NULL AND sale_start > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS early, (sale_end IS NOT NULL AND sale_end < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS late FROM ticket_types WHERE listing_id = ? AND is_active = 1 ORDER BY sort_order, id', [$id]) as $t) {
        $left = (int) $t['remaining_quantity'];
        $tickets[] = ['id' => (int) $t['id'], 'name' => $t['name'], 'about' => (string) $t['description'], 'price' => (float) $t['price'], 'min' => max(1, (int) $t['min_qty']),
            'max' => min($left, (int) $t['max_per_customer'] ?: 20, 20),
            'note' => $left > 0 && $t['early'] ? 'On sale from ' . date('j F', strtotime((string) $t['sale_start'])) : ($left > 0 && $t['late'] ? 'Sales closed' : ''), 'left' => $left, 'cap' => (int) $t['max_per_customer'] ?: 20,
            'open' => $left > 0 && !$t['early'] && !$t['late']];
    }
    if (!$tickets) foreach (['Standard' => 'standard', 'VIP' => 'vip'] as $name => $key) {
        $price = (float) ($meta[$key . 'TicketPrice'] ?? 0);
        $left = (int) ($meta[$key . 'Available'] ?? 0);
        if ($price > 0) $tickets[] = ['id' => 0, 'name' => $name, 'about' => '', 'price' => $price, 'min' => 1, 'max' => min(20, $left), 'note' => '', 'left' => $left, 'cap' => 20, 'open' => $left > 0];
    }
} elseif ($kind === 'accommodation') {
    $rooms = dbQuery('SELECT id, room_name, description, price_per_night, max_occupancy, amenities, room_images, total_rooms, sold_by, dorms, beds_each, sleeps_who FROM room_types WHERE listing_id = ? AND is_active = 1 ORDER BY sort_order, id', [$id]);
} else {
    $dates = uthenga_tour_places($listing, uthenga_tour_open_dates($listing));
}
$live = uthenga_places_left($listing);
$openTickets = array_filter($tickets, static fn(array $t): bool => $t['open']);
$from = uthenga_from_price($listing);
$checkIn = preg_match('/^\d{4}-\d\d-\d\d$/', (string) ($_GET['check_in'] ?? '')) ? $_GET['check_in'] : '';
$checkOut = preg_match('/^\d{4}-\d\d-\d\d$/', (string) ($_GET['check_out'] ?? '')) ? $_GET['check_out'] : '';

$pageTitle = $listing['title'];
require_once __DIR__ . '/includes/share_card.php';
$share = uthenga_share_for('listing', $id);
$film = ut_videos([(string) $listing['id']])[$listing['id']] ?? null;
$pageFooterScripts = $film ? ['assets/js/listing.js', 'assets/js/video.js'] : ['assets/js/listing.js'];
require __DIR__ . '/includes/header.php';

$sign = static function (string $verb) use ($userId, $here, $isOwner): void {
    if ($isOwner) { echo '<a class="btn btn-secondary ld-go" href="' . BASE_URL . 'vendor/portal.php">Manage this listing</a><p class="ld-note">This is yours, so you cannot book it.</p>'; return; }
    if ($userId !== '') { echo '<p class="ld-note">Staff accounts cannot book. Use your own account.</p>'; return; }
    echo '<a class="btn btn-primary ld-go" href="' . BASE_URL . 'login.php?redirect=' . rawurlencode($here) . '">Sign in to ' . e($verb) . '</a><p class="ld-note">New here? <a href="' . BASE_URL . 'register.php?redirect=' . rawurlencode($here) . '">Create an account</a> first. It takes a minute.</p>';
};
?>
<article class="ut-wrap ld" data-listing="<?= e($id) ?>" data-kind="<?= e($kind) ?>">
  <header class="ld-head">
    <p><a href="<?= BASE_URL . $lists[$kind][0] ?>"><?= $lists[$kind][1] ?></a></p>
    <h1><?= e($listing['title']) ?></h1>
    <?php if (!empty($meta['teams'])) { require_once __DIR__ . '/includes/teams.php'; if ($sides = uthenga_match_teams($meta['teams'], (string) ($meta['category'] ?? ''))) echo ut_match($sides); } ?>
    <p class="ld-line">
      <?php if ($when): ?><strong><?= $kind === 'event' && !empty($lastDay) && $lastDay > $when ? date('j F', $when) . ' to ' . date('j F Y', $lastDay) : date('l j F Y', $when) ?><?= !empty($meta['time']) ? ', ' . e((string) $meta['time']) : '' ?></strong><?php endif; ?>
      <?php if ($kind === 'tour'): ?><strong><?= e(implode(', ', array_filter([(string) ($meta['tourKind'] ?? ''), (string) (empty($meta['tourKind']) ? uthenga_tour_length($meta) : strtolower(uthenga_tour_length($meta)))]))) ?></strong><?php endif; ?>
      <span><?= e($listing['location']) ?></span>
      <?php if ($live && !$over && $live['items']): ?><?= ut_left($live['total'], $live['unit'], $id . ':total', $live['when']) ?><?php endif; ?>
      <?php if ($reviews): ?><a href="#reviews"><?= number_format($score, 1) ?> out of 5 from <?= count($reviews) ?> <?= count($reviews) === 1 ? 'review' : 'reviews' ?></a><?php endif; ?>
    </p>
  </header>

  <div class="ld-pics">
    <img src="<?= e($pictures[0] ?? marketplace_placeholder_image((string) $listing['type'])) ?>" alt="<?= e($listing['title']) ?>" id="ld-main" width="1200" height="600">
    <?php if (count($pictures) > 1): ?><div><?php foreach ($pictures as $n => $picture): ?><button type="button" data-picture="<?= e($picture) ?>" aria-pressed="<?= $n === 0 ? 'true' : 'false' ?>"><img src="<?= e($picture) ?>" alt="Picture <?= $n + 1 ?>" loading="lazy"></button><?php endforeach; ?></div><?php endif; ?>
  </div>

  <aside class="ld-ticket" id="book" aria-label="Book">
    <?php if ($sample): ?><p class="ld-sample">This is a sample, made to show how Uthenga works. <?= $sellable ? 'It can only be booked while testing.' : 'It cannot be booked.' ?></p><?php endif; ?>

    <?php if ($kind === 'event'): ?>
      <h2>Tickets</h2>
      <?php if ($over): ?><p>This event has taken place.</p><p><a class="btn btn-secondary" href="<?= BASE_URL ?>events.php">See what is coming up</a></p>
      <?php elseif (!$tickets): ?><p>Tickets are not on sale yet.</p><?php require __DIR__ . '/includes/book_instead.php'; ?>
      <?php else: ?>
      <form data-book="create_booking">
        <fieldset><legend class="sr-only">Which ticket?</legend>
          <?php $first = true; foreach ($tickets as $t): ?>
            <label class="ld-pick<?= $t['open'] ? '' : ' is-shut' ?>"><input type="radio" name="ticket_type_id" value="<?= $t['id'] ?>" data-name="<?= e($t['name']) ?>" data-price="<?= $t['price'] ?>" data-min="<?= $t['min'] ?>" data-cap="<?= $t['cap'] ?>" data-max="<?= max($t['min'], $t['max']) ?>" <?= $t['open'] ? ($first ? 'checked' : '') : 'disabled' ?>>
              <span><strong><?= e($t['name']) ?></strong><?= $t['about'] !== '' ? '<small>' . e($t['about']) . '</small>' : '' ?><?= $t['note'] !== '' ? '<small class="ld-few">' . e($t['note']) . '</small>' : ut_left($t['left'], 'ticket', $id . ':' . ($t['id'] ?: strtolower($t['name']))) ?></span><b><?= $money($t['price']) ?></b></label>
          <?php if ($t['open']) $first = false; endforeach; ?>
        </fieldset>
        <?php if ($openTickets): ?>
        <div class="ld-row"><label for="ld-qty">How many?</label><input id="ld-qty" name="quantity" type="number" value="1" min="1" max="20" inputmode="numeric" required></div>
        <?php endif; ?>
      <?php endif; ?>
    <?php elseif ($kind === 'tour'): ?>
      <h2>Join a tour</h2>
      <?php if (!$dates): ?><p>This tour has no dates open yet, so it cannot be booked.</p><?php require __DIR__ . '/includes/book_instead.php'; ?>
      <?php else: ?>
      <form data-book="create_booking" data-price="<?= $from ?>">
        <fieldset><legend class="sr-only">Which date?</legend>
          <?php $first = true; $shown = 0; foreach ($dates as $day => $left): if ($shown++ === 6): ?><details class="ld-later"><summary>More days</summary><?php endif; ?>
            <label class="ld-pick<?= $left > 0 ? '' : ' is-shut' ?>"><input type="radio" name="tour_date" value="<?= e($day) ?>" data-price="<?= $from ?>" data-min="1" data-max="<?= max(1, $left) ?>" <?= $left > 0 ? ($first ? 'checked' : '') : 'disabled' ?>>
              <span><strong><?= date('l j F', strtotime($day)) ?></strong><?= ut_left($left, 'place', $id . ':' . $day) ?></span></label>
          <?php if ($left > 0) $first = false; endforeach; if ($shown > 6) echo '</details>'; ?>
        </fieldset>
        <?php $openTickets = array_filter($dates, static fn(int $l): bool => $l > 0); if ($openTickets): ?>
        <div class="ld-row"><label for="ld-qty">How many people?</label><input id="ld-qty" name="quantity" type="number" value="1" min="1" max="20" inputmode="numeric" required></div>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($kind !== 'accommodation' && ($tickets || $dates) && !$over): ?>
        <?php if ($openTickets && $isCustomer): ?>
          <details class="ld-code"><summary>I have a discount code</summary><label class="sr-only" for="ld-code">Discount code</label><input id="ld-code" name="coupon_code" class="form-control" maxlength="40" autocomplete="off"></details>
        <?php endif; ?>
        <?php if ($openTickets): ?><p class="ld-total"><span>To pay</span><output data-total><?= $money($from) ?></output></p><?php endif; ?>
        <?php if ($openTickets && $isCustomer && $sellable): ?><button class="btn btn-primary ld-go"><?= $kind === 'event' ? 'Buy tickets' : 'Book places' ?></button>
        <?php elseif ($openTickets && $sellable): ?><?php $sign($kind === 'event' ? 'buy tickets' : 'book'); ?><?php endif; ?>
        <p class="ld-say" role="status"></p>
      </form>
      <?php endif; ?>

    <?php if ($kind === 'accommodation'): ?>
      <h2><?= $rooms ? 'When are you staying?' : 'Rooms' ?></h2>
      <?php if (!$rooms): ?><p>This place has not put its rooms on sale yet, so it cannot be booked here.</p><?php require __DIR__ . '/includes/book_instead.php'; ?><?php else: ?>
      <form data-rooms class="ld-dates">
        <label>Arrive<input type="date" class="form-control" name="check_in" min="<?= date('Y-m-d') ?>" value="<?= e($checkIn) ?>" required></label>
        <label>Leave<input type="date" class="form-control" name="check_out" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($checkOut) ?>" required></label>
        <label><?= !in_array('room', array_column($rooms, 'sold_by'), true) ? 'Beds' : (in_array('bed', array_column($rooms, 'sold_by'), true) ? 'Rooms or beds' : 'Rooms') ?><input type="number" class="form-control" name="quantity" min="1" max="10" value="1" required></label>
        <button class="btn btn-secondary">See rooms and prices</button>
      </form>
      <form data-book="hold" hidden>
        <fieldset data-room-list><legend class="sr-only">Which room?</legend></fieldset>
        <p class="ld-total"><span data-nights>To pay</span><output data-total></output></p>
        <?php if ($isCustomer && $sellable): ?><button class="btn btn-primary ld-go">Hold this room and pay</button><p class="ld-note">We keep the room for you for 15 minutes while you pay.</p>
        <?php elseif ($sellable): ?><?php $sign('book'); ?><?php endif; ?>
      </form>
      <p class="ld-say" role="status"></p>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($sellable && $live['items']): ?><p class="ld-note ld-scan">Your ticket has a code on it. Show it on your phone when you arrive.</p><?php endif; ?>
  </aside>

  <div class="ld-body">
    <?php if ($film): ?><section><h2>Video</h2><?= ut_video_box($film, (string) $listing['title']) ?></section><?php endif; ?>
    <?php if (trim((string) $listing['description']) !== ''): ?><section><h2>About</h2><p><?= nl2br(e($listing['description'])) ?></p></section><?php endif; ?>

    <?php if ($rooms): ?><?php require_once __DIR__ . '/includes/stays.php'; ?><section><h2>Rooms</h2><p><?= e(ucfirst(stay_size($rooms))) ?> in all.</p><ul class="ld-rooms"><?php foreach ($rooms as $room): $extras = json_decode((string) $room['amenities'], true) ?: []; $photos = json_decode((string) $room['room_images'], true) ?: []; ?>
      <li><?php if ($photos && is_string($photos[0])): ?><img src="<?= e($photos[0]) ?>" alt="" loading="lazy"><?php endif; ?>
        <div><h3><?= e($room['room_name']) ?></h3><p><?= $room['sold_by'] === 'bed' ? e(ltrim(stay_about_room($room))) : 'Sleeps ' . (int) $room['max_occupancy'] . '.' ?> <?= e(trim((string) $room['description'])) ?></p><?php if ($extras): ?><p><?= e(implode(', ', array_filter($extras, 'is_string'))) ?></p><?php endif; ?></div>
        <p><b><?= $money((float) $room['price_per_night']) ?></b> <?= $room['sold_by'] === 'bed' ? 'a bed, each night' : 'a night' ?><?= ut_left((int) $live['items'][(string) $room['id']], $room['sold_by'], $id . ':' . $room['id'], 'free tonight') ?></p></li><?php endforeach; ?></ul></section><?php endif; ?>

    <?php if (!empty($meta['amenities'])): ?><section><h2>What you get</h2><ul class="ld-has"><?php foreach ((array) $meta['amenities'] as $thing): if (is_string($thing)): ?><li><?= e($thing) ?></li><?php endif; endforeach; ?></ul></section><?php endif; ?>

    <?php if ($kind === 'accommodation' && is_array($know = $meta['goodToKnow'] ?? null)): $hours = (int) ($know['freeCancelHours'] ?? 24); $allowed = (array) ($know['rules'] ?? []); $yes = $no = [];
      foreach (['children_allowed' => 'children', 'pets_allowed' => 'pets', 'smoking_allowed' => 'smoking inside', 'events_allowed' => 'parties'] as $k => $w) !empty($allowed[$k]) ? $yes[] = $w : $no[] = $w;
      $join = static fn(array $a): string => count($a) > 1 ? implode(', ', array_slice($a, 0, -1)) . ' and ' . end($a) : (string) ($a[0] ?? ''); ?>
    <section><h2>Good to know</h2><ul class="ld-know"><li>Your room is ready from <?= e((string) ($know['arrive'] ?? '14:00')) ?>, and you leave by <?= e((string) ($know['leave'] ?? '10:00')) ?>.</li><li><?= $hours === 0 ? 'You can cancel for free until the day you arrive.' : 'You can cancel for free up to ' . ($hours === 24 ? 'one day' : round($hours / 24) . ' days') . ' before you arrive.' ?></li><?php if ($yes): ?><li><?= e(ucfirst($join($yes))) ?> <?= count($yes) === 1 && $yes[0] === 'smoking inside' ? 'is' : 'are' ?> welcome.</li><?php endif; ?><?php if ($no): ?><li>No <?= e(str_replace(' and ', ' or ', $join($no))) ?>.</li><?php endif; ?></ul></section><?php endif; ?>

    <?php if (!empty($meta['itinerary'])): ?><section><h2>Day by day</h2><ol class="ld-days"><?php foreach ((array) $meta['itinerary'] as $n => $day): if (is_array($day)): ?><li><b>Day <?= (int) ($day['day'] ?? $n + 1) ?></b><div><h3><?= e((string) ($day['title'] ?? '')) ?></h3><p><?= e((string) ($day['description'] ?? '')) ?></p></div></li><?php endif; endforeach; ?></ol></section><?php endif; ?>

    <?php if ($programme): ?><section><h2>Programme</h2><ol class="ld-days"><?php foreach ($programme as $item): ?><li><b><?= e((string) ($item['time'] ?? '')) ?></b><div><h3><?= e((string) ($item['title'] ?? $item['name'] ?? '')) ?></h3><p><?= e((string) ($item['description'] ?? '')) ?></p></div></li><?php endforeach; ?></ol></section><?php endif; ?>

    <?php if ($kind === 'tour' && !empty($meta['included'])): ?><section><h2>What the price includes</h2><p><?= nl2br(e((string) $meta['included'])) ?></p></section><?php endif; ?>
    <?php if ($kind === 'tour'): $facts = array_filter([!empty($meta['leaves']) ? 'It leaves at ' . $meta['leaves'] . '.' . (!empty($meta['meetingPoint']) ? ' Be there fifteen minutes early.' : '') : '', !empty($meta['maxGroupSize']) ? 'The group is ' . (int) $meta['maxGroupSize'] . ' people at most.' : '', !empty($meta['bring']) ? 'Bring: ' . $meta['bring'] : '',
        ['refund_before_event' => 'You can ask for your money back until the day before.', 'no_refunds' => 'Places are not refunded, unless the tour is cancelled.'][$meta['rules']['refund_policy'] ?? ''] ?? '']); ?>
      <section><h2>Good to know</h2><ul class="ld-know"><?php foreach ($facts as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
    <?php if ($kind === 'event'): $r = (array) ($meta['rules'] ?? []); $facts = array_filter([
        !empty($meta['doorsOpen']) ? 'The gates open at ' . substr((string) $meta['doorsOpen'], 0, 5) . '.' : '', !empty($meta['endTime']) ? 'It ends at about ' . $meta['endTime'] . '.' : '',
        in_array($r['age_restriction'] ?? '', ['18+', '21+'], true) ? 'Only for people aged ' . rtrim($r['age_restriction'], '+') . ' and over.' : '', !empty($r['id_verification_required']) ? 'Bring your ID. It is checked at the gate.' : '',
        ['refund_before_event' => 'You can ask for your money back until the day before.', 'no_refunds' => 'Tickets are not refunded, unless the event is cancelled.', 'custom' => (string) ($r['refund_custom_text'] ?? '')][$r['refund_policy'] ?? ''] ?? '']);
      if ($facts): ?><section><h2>Good to know</h2><ul class="ld-know"><?php foreach ($facts as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></section><?php endif; endif; ?>
    <section><h2>Where it is</h2><p><?= $kind === 'tour' && !empty($meta['meetingPoint']) ? 'You meet at ' . e((string) $meta['meetingPoint']) . '. ' : '' ?><?= e($listing['location']) ?><?= $kind === 'event' && !empty($meta['venueAddress']) && stripos((string) $listing['location'], $meta['venueAddress']) === false ? '. ' . e($meta['venueAddress']) : '' ?></p>
      <p class="ld-links"><a href="https://www.google.com/maps/search/?api=1&amp;query=<?= isset($meta['coordinates']['lat'], $meta['coordinates']['lng']) ? rawurlencode($meta['coordinates']['lat'] . ',' . $meta['coordinates']['lng']) : rawurlencode($listing['location'] . ', Malawi') ?>" target="_blank" rel="noopener">Open in Google Maps</a> <a href="<?= BASE_URL ?>bus-tickets.php">Find a bus</a> <a href="<?= BASE_URL ?>mbanda/index.php">Share a taxi</a><?php if ($kind === 'event'): ?> <a href="<?= BASE_URL ?>hotels.php">Find somewhere to stay</a><?php endif; ?></p></section>

    <section><h2><?= $kind === 'event' ? 'Who is running it' : 'Who runs it' ?></h2><p><?= e((string) $listing['vendor_name']) ?></p>
      <p class="ld-links"><?php if ($isCustomer): ?><button type="button" id="ld-save" aria-pressed="<?= $saved ? 'true' : 'false' ?>"><?= $saved ? 'Saved' : 'Save for later' ?></button> <?php endif; ?><button type="button" id="ld-share">Share</button> <a href="<?= BASE_URL ?>report.php?id=<?= rawurlencode((string) $listing['id']) ?>" rel="nofollow">Report this</a></p></section>

    <section id="reviews"><h2>Reviews</h2>
      <?php if (!$reviews): ?><p>Nobody has reviewed this yet.<?= $canReview ? '' : ' Reviews come from people who booked it here.' ?></p><?php endif; ?>
      <?php foreach ($reviews as $review): ?><blockquote><p><?= nl2br(e($review['comment'])) ?></p><footer><?= e(trim((string) $review['name']) ?: 'A customer') ?>, <?= (int) $review['rating'] ?> out of 5, <?= date('j F Y', strtotime((string) $review['created_at'])) ?></footer></blockquote><?php endforeach; ?>
      <?php if ($canReview): ?>
        <form data-review class="ld-review">
          <input type="hidden" name="type" value="<?= e($kind) ?>">
          <fieldset><legend>How was it?</legend><?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Fine', 2 => 'Poor', 1 => 'Bad'] as $n => $word): ?><label><input type="radio" name="rating" value="<?= $n ?>" required> <?= $word ?></label><?php endforeach; ?></fieldset>
          <label for="ld-words">What should others know?</label><textarea id="ld-words" class="form-control" name="comment" rows="4" maxlength="2000" required></textarea>
          <button class="btn btn-primary">Post review</button><p class="ld-say" role="status"></p>
        </form>
      <?php endif; ?>
    </section>
  </div>
</article>
<?php if ($sellable && $live['items'] && empty($over)): ?><a class="ld-jump" href="#book"><span><?= $from > 0 ? 'From ' . formatMWK($from) : 'Free' ?></span><b><?= $kind === 'event' ? 'Tickets' : 'Book' ?></b></a><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
