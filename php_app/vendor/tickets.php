<?php
/**
 * Listings and what can be bought in each: event tickets, bus seats, rooms.
 * Tours have one price for everyone, set together with their dates.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/vendor_workspace.php';
require_once __DIR__ . '/../includes/image_upload.php';
require_once __DIR__ . '/../includes/stay_setup.php';

$vendorId = (string) $_SESSION['user_id'];
$self = BASE_URL . 'vendor/tickets.php';

/** The same form serves three tables; only the words and columns differ. */
$shapes = [
    'event' => ['one' => 'ticket', 'table' => 'ticket_types', 'name' => 'name', 'price' => 'price', 'total' => 'total_quantity', 'left' => 'remaining_quantity', 'about' => 'description',
        'say' => ['Ticket name', 'Price (MK)', 'How many to sell', 'What it includes'], 'example' => ['VIP', 'Front seating, welcome drink'], 'console' => 'vendor/events-control-center.php', 'limit' => 'max_per_customer', 'limitSay' => 'Most one person can buy'],
    'transport' => ['one' => 'seat type', 'table' => 'seat_classes', 'name' => 'class_name', 'price' => 'price', 'total' => 'total_seats', 'left' => 'remaining_seats', 'about' => 'description',
        'say' => ['Seat type', 'Fare (MK)', 'Seats on each bus', 'What it includes'], 'example' => ['Comfort', 'More leg room, charging port'], 'console' => 'vendor/bus-control-center.php', 'limit' => null, 'limitSay' => ''],
    'accommodation' => ['one' => 'room type', 'table' => 'room_types', 'name' => 'room_name', 'price' => 'price_per_night', 'total' => 'total_rooms', 'left' => 'available_rooms', 'about' => 'description',
        'say' => ['Room type', 'Price a night (MK)', 'How many rooms', 'What it includes'], 'example' => ['Lake view double', 'Breakfast, mosquito net, hot shower'], 'console' => 'vendor/stays.php', 'limit' => 'max_occupancy', 'limitSay' => 'Most guests in a room'],
];
$ownListing = static fn(string $id): ?array => dbQueryOne('SELECT * FROM listings WHERE id = ? AND vendor_id = ?', [$id, $vendorId]) ?: null;
$picture = static function (string $kind, array $row): string {
    $json = json_decode((string) ($row[$kind === 'event' ? 'branding' : 'room_images'] ?? ''), true) ?: [];
    return (string) ($json['image'] ?? (is_string($json[0] ?? null) ? $json[0] : ''));
};

$listing = $ownListing(trim((string) ($_GET['for'] ?? '')));
if (!$listing && $_SERVER['REQUEST_METHOD'] === 'GET' && dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']) === 'accommodation') redirect(BASE_URL . 'vendor/stays.php?go=rooms');
if (!$listing && $_SERVER['REQUEST_METHOD'] === 'GET' && dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']) === 'transport') redirect(BASE_URL . (isset(dashboard_vendor_services($vendorId, (string) $_SESSION['user_role'])['mine']['bus']) ? 'vendor/trips.php?go=routes' : 'vendor/taxi.php'));
if (!$listing && $_SERVER['REQUEST_METHOD'] === 'GET' && dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']) === 'tour') redirect(BASE_URL . 'vendor/tours.php?go=tours');
if ($listing && $listing['listing_type'] === 'tour' && $_SERVER['REQUEST_METHOD'] === 'GET') redirect(BASE_URL . 'vendor/tours.php?go=tour&id=' . rawurlencode($listing['id']));
if (!$listing && $_SERVER['REQUEST_METHOD'] === 'GET' && dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']) === 'event') redirect(BASE_URL . 'vendor/portal.php');
if ($listing && $listing['listing_type'] === 'event' && $_SERVER['REQUEST_METHOD'] === 'GET') redirect(BASE_URL . 'vendor/events.php?go=event&id=' . rawurlencode($listing['id']));
if ($listing && $listing['listing_type'] === 'transport' && $_SERVER['REQUEST_METHOD'] === 'GET') redirect(BASE_URL . 'vendor/trips.php?go=route&id=' . rawurlencode($listing['id']));
if ($listing && $listing['listing_type'] === 'accommodation' && $_SERVER['REQUEST_METHOD'] === 'GET' && ($home = dbQueryOne('SELECT id FROM tie_accommodation_properties WHERE listing_id = ?', [$listing['id']]))) redirect(BASE_URL . 'vendor/stays.php?go=rooms&at=' . rawurlencode($home['id']));
$shape = $listing ? ($shapes[$listing['listing_type']] ?? null) : null;
$editing = $shape && (int) ($_GET['edit'] ?? 0) > 0 ? (dbQueryOne("SELECT * FROM {$shape['table']} WHERE id = ? AND listing_id = ?", [(int) $_GET['edit'], $listing['id']]) ?: null) : null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $listing) {
    $back = $self . '?for=' . rawurlencode($listing['id']);
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if (isset($_POST['change_picture'])) {
            $image = uthenga_store_image($_FILES['image'] ?? [], 'listings');
            dbExecute('UPDATE listings SET image = ? WHERE id = ?', [$image, $listing['id']]);
            if ($listing['listing_type'] === 'event') dbExecute('UPDATE tie_events_events SET cover_image_url = ? WHERE listing_id = ? AND vendor_id = ?', [$image, $listing['id'], $vendorId]);
            uthenga_cache_invalidate();
            $_SESSION['vendor_notice'] = ['good', 'Picture changed.'];
            redirect($back);
        }
        if (!$shape) throw new RuntimeException('Set the price of a tour together with its dates.');
        if (isset($_POST['set_active'])) {
            // Never deleted: people may hold tickets of this kind.
            dbExecute("UPDATE {$shape['table']} SET is_active = ? WHERE id = ? AND listing_id = ?", [$_POST['set_active'] === '1' ? 1 : 0, (int) $_POST['item'], $listing['id']]);
            uthenga_cache_invalidate();
            $_SESSION['vendor_notice'] = ['good', $_POST['set_active'] === '1' ? 'On sale again.' : 'No longer on sale. Tickets already sold still work.'];
            redirect($back);
        }
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
        $about = mb_substr(trim((string) ($_POST['about'] ?? '')), 0, 500);
        $price = round((float) str_replace([',', ' '], '', (string) ($_POST['price'] ?? '')), 2);
        $total = (int) ($_POST['total'] ?? 0);
        $limit = max(0, (int) ($_POST['limit'] ?? 0));
        if ($name === '') throw new RuntimeException('Give it a name.');
        if ($price < 0 || $price > 100000000 || ($price == 0 && $listing['listing_type'] !== 'event')) throw new RuntimeException('Enter a price above zero.');
        if ($total < 1 || $total > 1000000) throw new RuntimeException('Enter how many there are, at least 1.');
        $image = !empty($_FILES['image']['name']) ? uthenga_store_image($_FILES['image'], 'tickets') : '';

        $pdo->beginTransaction();
        $set = "{$shape['name']} = ?, {$shape['price']} = ?, {$shape['about']} = ?";
        $values = [$name, $price, $about];
        if ($shape['limit']) { $set .= ", {$shape['limit']} = ?"; $values[] = $listing['listing_type'] === 'accommodation' ? max(1, $limit) : ($limit ?: null); }
        if ($image !== '' && $listing['listing_type'] !== 'transport') { $set .= $listing['listing_type'] === 'event' ? ', branding = ?' : ', room_images = ?'; $values[] = json_encode($listing['listing_type'] === 'event' ? ['image' => $image] : [$image], JSON_UNESCAPED_SLASHES); }
        if ($editing) {
            $now = dbQueryOne("SELECT {$shape['total']} AS total, {$shape['left']} AS unsold FROM {$shape['table']} WHERE id = ? FOR UPDATE", [$editing['id']]);
            $sold = (int) $now['total'] - (int) $now['unsold'];
            if ($total < $sold) throw new RuntimeException("You have already sold {$sold}, so there cannot be fewer than that.");
            dbExecute("UPDATE {$shape['table']} SET $set, {$shape['total']} = ?, {$shape['left']} = ? WHERE id = ? AND listing_id = ?", [...$values, $total, $total - $sold, $editing['id'], $listing['id']]);
        } else {
            dbExecute("INSERT INTO {$shape['table']} SET listing_id = ?, $set, {$shape['total']} = ?, {$shape['left']} = ?, is_active = 1", [$listing['id'], ...$values, $total, $total]);
            $newId = (int) dbLastId();
            if ($listing['listing_type'] === 'event') dbExecute("UPDATE ticket_types SET tier = IF(UPPER(name) LIKE '%VIP%', 'vip', 'standard'), category = IF(UPPER(name) LIKE '%VIP%', 'VIP', 'General Admission') WHERE id = ?", [$newId]);
        }
        if ($listing['listing_type'] === 'accommodation') uthenga_room_changed((int) ($editing['id'] ?? $newId));
        $pdo->commit();
        uthenga_cache_invalidate();
        $_SESSION['vendor_notice'] = ['good', ucfirst($shape['one']) . ' saved.' . ($listing['listing_type'] === 'transport' ? ' New departures will use it; trips already scheduled keep the seats they were sold with.' : '')];
        redirect($back);
    } catch (RuntimeException $problem) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $problem->getMessage();
    }
}

$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
renderDashboardChromeStart(['title' => $listing ? (string) $listing['title'] : dashboard_vendor_words(dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']))[2], 'active' => 'vendor/tickets.php',
    'actions' => $listing ? '<a class="btn btn-secondary btn-sm" href="' . $self . '">All listings</a>' : '']);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-' . ($notice[0] === 'good' ? 'success' : 'error') . '" role="status">' . e($notice[1]) . '</div>'; }
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';

if ($listing):
    $items = $shape ? dbQuery("SELECT * FROM {$shape['table']} WHERE listing_id = ? ORDER BY is_active DESC, {$shape['price']}", [$listing['id']]) : [];
    $old = static fn(string $key, $saved = '') => e((string) ($_POST[$key] ?? $saved));
?>
<div class="vw-split">
  <div>
    <?php if (!$shape): ?><p>A tour has one price for everyone and a number of places on each date.</p><p><a class="btn btn-primary" href="<?= BASE_URL ?>vendor/tours.php?go=edit&amp;id=<?= rawurlencode($listing['id']) ?>">Set price, dates and group size</a></p>
    <?php elseif (!$items): ?><p class="cx-none">Nothing is on sale here yet. Add the first <?= e($shape['one']) ?>.</p>
    <?php else: ?><ul class="tt-list"><?php foreach ($items as $row): $sold = (int) $row[$shape['total']] - (int) $row[$shape['left']]; $image = $picture($listing['listing_type'], $row) ?: $listing['image']; ?>
      <li class="<?= $row['is_active'] ? '' : 'is-off' ?>">
        <img src="<?= e($image) ?>" alt="">
        <div><h2><?= e($row[$shape['name']]) ?></h2><p><strong><?= $row[$shape['price']] > 0 ? formatMWK((float) $row[$shape['price']]) : 'Free' ?></strong> <?= e((string) $row[$shape['about']]) ?></p>
          <p><?= $row['is_active'] ? ($listing['listing_type'] === 'transport' ? (int) $row[$shape['total']] . ' seats on each bus' : number_format($sold) . ' of ' . number_format((int) $row[$shape['total']]) . ' taken') : 'Not on sale' ?></p>
          <div class="tt-do"><a href="<?= $self ?>?for=<?= rawurlencode($listing['id']) ?>&amp;edit=<?= (int) $row['id'] ?>#form">Change</a>
            <form method="post"><?= $csrf ?><input type="hidden" name="item" value="<?= (int) $row['id'] ?>"><button class="ut-link" name="set_active" value="<?= $row['is_active'] ? 0 : 1 ?>"><?= $row['is_active'] ? 'Stop selling' : 'Sell again' ?></button></form></div></div>
      </li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($shape): ?>
      <h2 id="form"><?= $editing ? 'Change ' . e($editing[$shape['name']]) : 'Add a ' . e($shape['one']) ?></h2>
      <form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?>
        <label class="form-label" for="k-name"><?= $shape['say'][0] ?></label><input class="form-control" id="k-name" name="name" maxlength="80" required placeholder="<?= e($shape['example'][0]) ?>" value="<?= $old('name', $editing[$shape['name']] ?? '') ?>">
        <div class="ws-three">
          <div><label class="form-label" for="k-price"><?= $shape['say'][1] ?></label><input class="form-control" id="k-price" name="price" inputmode="decimal" required value="<?= $old('price', $editing ? (float) $editing[$shape['price']] : '') ?>"></div>
          <div><label class="form-label" for="k-total"><?= $shape['say'][2] ?></label><input class="form-control" id="k-total" type="number" min="1" name="total" required value="<?= $old('total', $editing[$shape['total']] ?? '') ?>"></div>
          <?php if ($shape['limit']): ?><div><label class="form-label" for="k-limit"><?= $shape['limitSay'] ?></label><input class="form-control" id="k-limit" type="number" min="1" name="limit" value="<?= $old('limit', $editing[$shape['limit']] ?? ($listing['listing_type'] === 'accommodation' ? 2 : 10)) ?>"></div><?php endif; ?>
        </div>
        <label class="form-label" for="k-about"><?= $shape['say'][3] ?></label><textarea class="form-control" id="k-about" name="about" rows="2" maxlength="500" placeholder="<?= e($shape['example'][1]) ?>"><?= $old('about', $editing[$shape['about']] ?? '') ?></textarea>
        <?php if ($listing['listing_type'] !== 'transport'): ?><label class="form-label" for="k-img">Picture for this <?= e($shape['one']) ?>, if it needs its own</label><input class="form-control" id="k-img" type="file" name="image" accept="image/jpeg,image/png,image/webp"><?php endif; ?>
        <button class="btn btn-primary"><?= $editing ? 'Save changes' : 'Add ' . e($shape['one']) ?></button>
      </form>
    <?php endif; ?>
  </div>
  <aside>
    <section><h2>Picture</h2><?php if ($listing['image']): ?><img class="ws-preview" src="<?= e($listing['image']) ?>" alt=""><?php endif; ?>
      <form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?><label class="form-label" for="l-img">Shown on the website and on every ticket</label><input class="form-control" id="l-img" type="file" name="image" accept="image/jpeg,image/png,image/webp" required><button class="btn btn-secondary" name="change_picture" value="1">Change picture</button></form></section>
    <?php if ($shape): ?><section><h2>Everything else</h2><p><?= ['event' => 'Date, venue, staff and check-in', 'transport' => 'Departures, buses, drivers and boarding', 'accommodation' => 'Availability, housekeeping and guests'][$listing['listing_type']] ?> are in the <a href="<?= BASE_URL . $shape['console'] ?>"><?= ['event' => 'events', 'transport' => 'bus', 'accommodation' => 'rooms'][$listing['listing_type']] ?> console</a>.</p></section><?php endif; ?>
  </aside>
</div>

<?php else:
    $services = dashboard_vendor_services($vendorId, (string) $_SESSION['user_role']);
    $rows = dbQuery("SELECT l.*, (SELECT COALESCE(SUM(b.quantity), 0) FROM bookings b WHERE b.listing_id = l.id AND LOWER(b.payment_status) = 'paid' AND LOWER(b.booking_status) <> 'cancelled') AS sold,
        (SELECT COUNT(*) FROM event_tickets t WHERE t.listing_id = l.id AND t.checked_in_at IS NOT NULL) + (SELECT COUNT(*) FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id WHERE d.listing_id = l.id AND t.status = 'boarded') AS used
        FROM listings l WHERE l.vendor_id = ? ORDER BY l.is_active DESC, l.created_at DESC", [$vendorId]);
?>
<?php if (!$rows): ?><p class="cx-none">You have nothing for sale yet. Pick what you offer below, create it, then come back here to add its tickets.</p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Listing</th><th>Type</th><th>Price</th><th class="num">Sold</th><th class="num">Scanned</th><th>On the website</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
  <?php foreach ($rows as $l): $item = marketplace_normalize_item($l); ?><tr>
    <td class="ws-pic"><img src="<?= e($item['image']) ?>" alt="" loading="lazy"><span><?= e($l['title']) ?><small><?= e($l['location']) ?></small></span></td>
    <td><?= e(UTHENGA_KIND_LABELS[$l['listing_type']] ?? ucfirst($l['listing_type'])) ?></td><td><?= e($item['price_label']) ?></td><td class="num"><?= number_format((int) $l['sold']) ?></td><td class="num"><?= number_format((int) $l['used']) ?></td>
    <td><?= $l['is_active'] ? '<a href="' . BASE_URL . e($item['detail_url']) . '">Showing</a>' : 'Hidden' ?></td><td><a href="<?= $self ?>?for=<?= rawurlencode($l['id']) ?>">Tickets</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<h2>Add something new</h2>
<ul class="vw-add"><?php foreach ($services['mine'] + $services['other'] as [$label, $icon, $href]): ?><li><a href="<?= BASE_URL . e($href) ?>"><?= dashboard_icon_svg($icon) ?><?= e($label) ?></a></li><?php endforeach; ?></ul>
<?php endif;
renderDashboardChromeEnd();
