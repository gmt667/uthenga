<?php
/** A business makes its own poster: pick a design, add photos, then download it, share it or put it on Uthenga. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireWaitingVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/image_upload.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/public_components.php';
require_once __DIR__ . '/../includes/teams.php';
require_once __DIR__ . '/../includes/poster_orders.php';

const POSTERS_KEPT = 24; // the server is small
$vendorId = (string) $_SESSION['user_id'];
$waiting = vendorStanding($vendorId) === 'waiting';
$listings = dbQuery('SELECT * FROM listings WHERE vendor_id = ? ORDER BY is_active DESC, created_at DESC LIMIT 100', [$vendorId]);

/** The listing's own photos, without posters made or uploaded before. */
$photosOf = static fn(array $l): array => array_values(array_unique(array_filter([(string) $l['image'], ...(json_decode((string) ($l['gallery'] ?? ''), true) ?: [])], static fn($p): bool => is_string($p) && $p !== '' && !str_contains($p, 'uploads/posters/'))));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Refresh the page and try again.');
        $do = (string) ($_POST['do'] ?? '');
        if ($do === 'delete') {
            $row = dbQueryOne('SELECT * FROM uthenga_vendor_posters WHERE id = ? AND vendor_id = ?', [(int) ($_POST['poster'] ?? 0), $vendorId]);
            if (!$row) throw new RuntimeException('That poster is not here any more.');
            dbExecute('DELETE FROM uthenga_vendor_posters WHERE id = ?', [$row['id']]);
            // The picture itself stays while a page or a boost still shows it.
            $used = dbCount('SELECT COUNT(*) FROM listings WHERE image = ? OR gallery LIKE ?', [$row['image_url'], '%' . basename($row['image_url']) . '%']) + dbCount('SELECT COUNT(*) FROM uthenga_poster_boosts WHERE image_url = ?', [$row['image_url']]);
            if (!$used && preg_match('~uploads/posters/([a-f0-9]{24}\.(?:jpg|png|webp))$~', $row['image_url'], $m)) {
                @unlink(__DIR__ . '/../uploads/posters/' . $m[1]);
                ut_picture_drop($row['image_url']);
            }
            exit(json_encode(['ok' => true]));
        }
        if (!in_array($do, ['save', 'use', 'buy'], true)) throw new RuntimeException('That did not work. Refresh the page and try again.');
        $listing = null;
        foreach ($listings as $l) if ($l['id'] === ($_POST['listing'] ?? '')) $listing = $l;
        $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160);
        if ($do === 'buy') {
            if ($waiting) throw new RuntimeException('You can take your poster as soon as your business is open.');
            exit(json_encode(['ok' => true, 'until' => uthenga_poster_buy($vendorId, $listing, $title, (float) ($_POST['price'] ?? -1)), 'key' => uthenga_poster_key((string) ($listing['id'] ?? ''), $title)]));
        }
        if (!uthenga_poster_is_paid($vendorId, uthenga_poster_key((string) ($listing['id'] ?? ''), $title))) throw new RuntimeException('Pay for this poster first.');
        if ($do === 'use' && !$listing) throw new RuntimeException('Choose which of your listings this is for.');
        if (dbCount('SELECT COUNT(*) FROM uthenga_vendor_posters WHERE vendor_id = ?', [$vendorId]) >= POSTERS_KEPT) throw new RuntimeException('You have ' . POSTERS_KEPT . ' saved posters. Delete one you no longer need first.');
        $image = uthenga_store_image($_FILES['poster'] ?? [], 'posters');
        dbExecute('INSERT INTO uthenga_vendor_posters (vendor_id, listing_id, title, image_url) VALUES (?, ?, ?, ?)', [$vendorId, $listing['id'] ?? null, $title, $image]);
        $id = (int) (dbQueryOne('SELECT MAX(id) AS id FROM uthenga_vendor_posters WHERE vendor_id = ?', [$vendorId])['id'] ?? 0);
        if ($do === 'use') {
            // The page shows a wide picture at the top; the upright poster joins the pictures under it.
            $wide = uthenga_store_image($_FILES['wide'] ?? [], 'posters');
            $gallery = [$image, ...$photosOf($listing)]; // an older poster makes way for this one
            dbExecute('UPDATE listings SET image = ?, gallery = ? WHERE id = ? AND vendor_id = ?', [$wide, json_encode(array_slice($gallery, 0, 12), JSON_UNESCAPED_SLASHES), $listing['id'], $vendorId]);
            if (uthenga_table_exists('tie_events_events')) dbExecute('UPDATE tie_events_events SET cover_image_url = ?, version = version + 1 WHERE listing_id = ? AND vendor_id = ?', [$wide, $listing['id'], $vendorId]);
            foreach (glob(__DIR__ . '/../cache/listings_*.cache') ?: [] as $old) @unlink($old);
            logAction('Poster put on listing', $listing['id']);
        }
        exit(json_encode(['ok' => true, 'id' => $id, 'url' => $image]));
    } catch (RuntimeException $problem) { if ($problem instanceof PDOException) { error_log('[Poster] ' . $problem->getMessage()); $problem = new RuntimeException('That could not be saved. Please try again.'); } http_response_code(422); exit(json_encode(['ok' => false, 'error' => $problem->getMessage()])); }
}

/** What a listing says about itself, ready to go on a poster. */
$facts = static function (array $l) use ($waiting, $photosOf): array {
    $meta = json_decode((string) ($l['meta'] ?? ''), true) ?: [];
    $money = static fn($n): string => (float) $n > 0 ? formatMWK((float) $n) : 'Free';
    $kind = (string) $l['listing_type'];
    $when = $who = ''; $prices = []; $badges = [];
    $url = BASE_URL . 'event-details.php?' . http_build_query(['type' => $kind === 'accommodation' ? 'property' : $kind, 'id' => $l['id']]);
    if ($kind === 'event') {
        if ($at = strtotime((string) ($meta['date'] ?? ''))) $when = date('l j F', $at) . (!empty($meta['time']) ? ', ' . substr((string) $meta['time'], 0, 5) : '');
        foreach (dbQuery('SELECT name, price FROM ticket_types WHERE listing_id = ? AND is_active = 1 ORDER BY price LIMIT 4', [$l['id']]) as $t) $prices[] = [$t['name'], $money($t['price'])];
        if ($sides = uthenga_match_teams($meta['teams'] ?? null, (string) ($meta['category'] ?? ''))) foreach ($sides as $s) $badges[] = ut_team_badge($s);
    } elseif ($kind === 'accommodation') {
        foreach (dbQuery('SELECT room_name, price_per_night FROM room_types WHERE listing_id = ? AND is_active = 1 ORDER BY price_per_night LIMIT 3', [$l['id']]) as $r) $prices[] = [$r['room_name'], $money($r['price_per_night'])];
        $when = 'Prices for one night';
    } elseif ($kind === 'tour') {
        $dates = array_slice(array_values(array_filter((array) ($meta['datesAvailable'] ?? []), static fn($d): bool => is_string($d) && $d >= date('Y-m-d'))), 0, 3);
        if ($dates) $when = implode(', ', array_map(static fn(string $d): string => date('j F', strtotime($d)), $dates));
        if (!empty($meta['pricePerPerson'])) $prices[] = ['Each person', $money($meta['pricePerPerson'])];
        $who = (string) ($meta['included'] ?? '');
    } else {
        $url = BASE_URL . 'bus-tickets.php?' . http_build_query(array_filter(['from' => $meta['routeFrom'] ?? '', 'to' => $meta['routeTo'] ?? '']));
        if (!empty($meta['departureTime'])) $when = 'Leaves at ' . substr((string) $meta['departureTime'], 0, 5);
        foreach (dbQuery('SELECT class_name, price FROM seat_classes WHERE listing_id = ? AND is_active = 1 ORDER BY price LIMIT 3', [$l['id']]) as $s) $prices[] = [$s['class_name'], $money($s['price'])];
    }
    return ['id' => $l['id'], 'title' => $l['title'], 'kind' => $kind, 'when' => $when, 'where' => (string) $l['location'], 'who' => mb_strimwidth($who, 0, 120, ''), 'prices' => $prices, 'image' => $photosOf($l)[0] ?? '', 'badges' => $badges, 'url' => (int) $l['is_active'] === 1 && !$waiting ? $url : ''];
};
$price = uthenga_poster_price();
$mine = dbQuery('SELECT p.*, l.title AS listing FROM uthenga_vendor_posters p LEFT JOIN listings l ON l.id = p.listing_id WHERE p.vendor_id = ? ORDER BY p.id DESC', [$vendorId]);
$data = ['listings' => array_map($facts, $listings), 'by' => uthenga_vendor_business_name($vendorId), 'pick' => (string) ($_GET['for'] ?? ''), 'kind' => dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']), 'boost' => !$waiting, 'price' => $price, 'paid' => (object) uthenga_posters_covered($vendorId)];
$owes = -uthenga_vendor_balance($vendorId);
renderDashboardChromeStart(['title' => 'Make a poster', 'active' => 'vendor/poster.php', 'pageStyles' => ['assets/css/poster.css?v=' . uthenga_asset_version('assets/css/poster.css')], 'scripts' => ['assets/js/qrcode-generator.js', 'assets/js/poster-maker.js']]);
?>
<script type="application/json" id="pm-data"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<div class="pm" id="pm">
  <div class="pm-view">
    <canvas id="pm-canvas" width="1080" height="1350" role="img" aria-label="Your poster"></canvas>
    <p id="pm-hint" hidden>Drag a photo to move it.</p>
  </div>
  <form class="pm-form ws-form" onsubmit="return false">
    <label class="form-label" for="pm-for">What is it for?</label>
    <select class="form-control" id="pm-for"><?php foreach ($listings as $l): ?><option value="<?= e($l['id']) ?>"><?= e($l['title']) ?><?= (int) $l['is_active'] ? '' : ' (not published)' ?></option><?php endforeach; ?><option value="">Something else</option></select>

    <fieldset><legend>Design</legend><div class="pm-designs" id="pm-designs"></div></fieldset>
    <fieldset><legend>Colours</legend><div class="pm-colours" id="pm-colours"></div></fieldset>
    <fieldset><legend>Lettering</legend><div class="pm-letters" id="pm-letters"></div></fieldset>

    <fieldset><legend>Photos</legend>
      <div id="pm-photos" class="pm-photos"></div>
      <label class="btn btn-secondary pm-add" id="pm-add">Add photos<input type="file" id="pm-file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only"></label>
      <small>Up to five. A person cut out as a PNG with no background stands in front of the design. Use photos you took or are allowed to use.</small>
    </fieldset>

    <fieldset class="pm-words"><legend>Words</legend>
      <label class="form-label" for="pm-by">Small line at the top</label><input class="form-control" id="pm-by" maxlength="60">
      <label class="form-label" for="pm-title">Name</label><input class="form-control" id="pm-title" maxlength="90">
      <label class="form-label" for="pm-who">Who is performing, or what is included</label><textarea class="form-control" id="pm-who" rows="2" maxlength="200" placeholder="Put a comma between names"></textarea>
      <label class="form-label" for="pm-when">When</label><input class="form-control" id="pm-when" maxlength="70">
      <label class="form-label" for="pm-where">Where</label><input class="form-control" id="pm-where" maxlength="90">
      <span class="form-label" id="pm-pl">Prices</span><div id="pm-prices" class="pm-prices" role="group" aria-labelledby="pm-pl"></div>
      <label class="form-label" for="pm-phone">Phone, if you want calls</label><input class="form-control" id="pm-phone" maxlength="40" inputmode="tel">
      <label class="pm-check" id="pm-qr-row"><input type="checkbox" id="pm-qr" checked> <span>Add a code people scan to book on Uthenga</span></label>
    </fieldset>

    <fieldset><legend>Shape</legend><div class="pm-shapes" id="pm-shapes" role="group" aria-label="Shape"></div></fieldset>
    <div class="pm-end">
      <?php if ($price > 0): ?><div class="pm-pay" id="pm-pay" hidden>
        <?php if ($waiting): ?><p><strong>You can design it now.</strong> Taking it away costs <?= formatMWK($price) ?>, and opens once your business is open.</p>
        <?php else: ?><button type="button" class="btn btn-primary" id="pm-buy">Get this poster, <?= formatMWK($price) ?></button><p>One price for <span id="pm-covers">this event</span>: every shape, and every change you make for <?= POSTER_DAYS ?> days. It comes off your next payout.<?= $owes > 0 ? ' You owe Uthenga ' . formatMWK($owes) . ' now.' : '' ?></p><?php endif; ?>
      </div><p class="pm-paid" id="pm-paid" hidden></p><?php endif; ?>
      <button type="button" class="btn btn-primary" id="pm-down">Download</button>
      <button type="button" class="btn btn-secondary" id="pm-share" hidden>Share</button>
      <button type="button" class="btn btn-secondary" id="pm-use">Put it on my page</button>
      <?php if (!$waiting): ?><button type="button" class="btn btn-secondary" id="pm-boost">Boost it</button><?php endif; ?>
      <button type="button" class="btn btn-secondary" id="pm-save">Save it here</button>
    </div>
    <p id="pm-say" role="status"></p>
  </form>
</div>
<section id="saved"><h2>Your posters</h2>
<?php if (!$mine): ?><p class="cx-none">The posters you save show here.</p><?php else: ?><ul class="pm-mine"><?php foreach ($mine as $p): ?><li data-poster="<?= (int) $p['id'] ?>"><a href="<?= e($p['image_url']) ?>" target="_blank" rel="noopener"><img src="<?= e($p['image_url']) ?>" alt="<?= e($p['title'] ?: 'Poster') ?>" loading="lazy"></a><strong><?= e($p['title'] ?: 'Poster') ?></strong><span><?= uthenga_local_time((string) $p['created_at'], 'j F') ?></span>
  <span><a href="<?= e($p['image_url']) ?>" download="poster-<?= (int) $p['id'] ?>.jpg">Download</a><?php if (!$waiting && $p['listing_id']): ?> <a href="<?= BASE_URL ?>vendor/boost.php?poster=<?= (int) $p['id'] ?>">Boost</a><?php endif; ?> <button type="button" class="pm-del">Delete</button></span></li><?php endforeach; ?></ul><?php endif; ?></section>
<?php renderDashboardChromeEnd();
