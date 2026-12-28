<?php
/** Tours: write them, set dates and group size, see who is on each departure. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/vendor_workspace.php';

$vendorId = (string) $_SESSION['user_id'];
$self = BASE_URL . 'vendor/tours-control-center.php';
$tourId = trim((string) ($_GET['tour'] ?? ''));
$errors = [];
$tour = null;
if ($tourId !== '' && $tourId !== 'new') {
    $tour = dbQueryOne("SELECT * FROM listings WHERE id = ? AND vendor_id = ? AND listing_type = 'tour'", [$tourId, $vendorId]) ?: null;
    if (!$tour) redirect($self);
}
$meta = $tour ? (json_decode((string) $tour['meta'], true) ?: []) : [];

/** Saves an uploaded picture and returns its address. */
function tour_store_image(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) throw new RuntimeException('The picture must be under 5 MB.');
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    // Judge the file by its content, never by the name or type the browser sent.
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$type]) || !getimagesize($file['tmp_name'])) throw new RuntimeException('Use a JPG, PNG or WebP picture.');
    $dir = __DIR__ . '/../uploads/tours';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('The picture could not be saved.');
    $name = bin2hex(random_bytes(12)) . '.' . $types[$type];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('The picture could not be saved.');
    return BASE_URL . 'uploads/tours/' . $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field = static fn(string $key, int $max = 255): string => mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $max);
    if (!validateCsrf()) {
        $errors[] = 'Your session has expired. Please refresh the page and try again.';
    } elseif (isset($_POST['visibility'], $tour)) {
        $show = $_POST['visibility'] === 'show';
        if ($show && !uthenga_tour_open_dates($tour)) {
            $errors[] = 'Add at least one future date before you show this tour.';
        } else {
            dbExecute('UPDATE listings SET is_active = ? WHERE id = ? AND vendor_id = ?', [$show ? 1 : 0, $tour['id'], $vendorId]);
            uthenga_cache_invalidate();
            $_SESSION['vendor_notice'] = ['good', $show ? 'The tour is on the website.' : 'The tour is hidden. Existing bookings are not affected.'];
            redirect($self . '?tour=' . rawurlencode($tour['id']));
        }
    } else {
        $title = $field('title', 200); $description = $field('description', 5000); $location = $field('location', 200);
        $price = (float) ($_POST['price'] ?? 0); $days = (int) ($_POST['days'] ?? 0); $group = (int) ($_POST['group'] ?? 0);
        $dates = [];
        foreach ((array) ($_POST['dates'] ?? []) as $date) {
            $parsed = DateTime::createFromFormat('!Y-m-d', trim((string) $date));
            if ($parsed && $parsed->format('Y-m-d') === trim((string) $date)) $dates[] = $parsed->format('Y-m-d');
        }
        $dates = array_values(array_unique($dates)); sort($dates);
        $plan = [];
        foreach ((array) ($_POST['plan_title'] ?? []) as $i => $heading) {
            $heading = mb_substr(trim((string) $heading), 0, 160); $body = mb_substr(trim((string) ($_POST['plan_text'][$i] ?? '')), 0, 1500);
            if ($heading !== '' || $body !== '') $plan[] = ['day' => count($plan) + 1, 'title' => $heading !== '' ? $heading : 'Day ' . (count($plan) + 1), 'description' => $body];
        }
        if ($title === '') $errors[] = 'Give the tour a name.';
        if ($location === '') $errors[] = 'Say where the tour starts.';
        if (mb_strlen($description) < 30) $errors[] = 'Describe the tour in at least a sentence or two.';
        if ($price < 1000) $errors[] = 'Set a price of at least MK 1,000 per person.';
        if ($days < 1 || $days > 60) $errors[] = 'A tour lasts between 1 and 60 days.';
        if ($group < 1 || $group > 500) $errors[] = 'Group size must be between 1 and 500.';
        if (count($plan) > $days && $days > 0) $errors[] = "The day plan has more days than the tour. It lasts {$days}.";
        if ($tour) {
            // People have paid for these; they cannot quietly disappear or shrink.
            foreach (dbQuery("SELECT DISTINCT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(details, '$.tour_date')), JSON_UNQUOTE(JSON_EXTRACT(details, '$.tourDate'))) AS d, SUM(quantity) AS n FROM bookings WHERE listing_id = ? AND LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled' GROUP BY 1", [$tour['id']]) as $row) {
                if (!$row['d'] || $row['d'] < date('Y-m-d')) continue;
                if (!in_array($row['d'], $dates, true)) $errors[] = (int) $row['n'] . ' people are booked on ' . date('j F Y', strtotime($row['d'])) . ', so that date has to stay.';
                elseif ($group < (int) $row['n']) $errors[] = (int) $row['n'] . ' people are booked on ' . date('j F Y', strtotime($row['d'])) . '. The group cannot be smaller than that.';
            }
        }
        $image = (string) ($tour['image'] ?? '');
        if (!$errors && !empty($_FILES['image']['name'])) {
            try { $image = tour_store_image($_FILES['image']); } catch (RuntimeException $problem) { $errors[] = $problem->getMessage(); }
        }
        if (!$errors && $image === '') $errors[] = 'Add a picture of the tour.';
        // Keep what was typed when something needs fixing.
        $meta = array_merge($meta, ['durationDays' => $days, 'maxGroupSize' => $group, 'pricePerPerson' => $price, 'datesAvailable' => $dates, 'itinerary' => $plan,
            'included' => $field('included', 1500), 'meetingPoint' => $field('meeting')]);
        if (!$errors) {
            $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($tour) {
                dbExecute('UPDATE listings SET title = ?, description = ?, location = ?, image = ?, meta = ? WHERE id = ? AND vendor_id = ?', [$title, $description, $location, $image, $json, $tour['id'], $vendorId]);
                $id = $tour['id'];
            } else {
                $id = 'tour-' . bin2hex(random_bytes(5));
                $live = array_filter($dates, static fn(string $d): bool => $d > date('Y-m-d')) ? 1 : 0;
                dbExecute("INSERT INTO listings (id, listing_type, title, description, location, image, vendor_id, vendor_name, is_active, meta) VALUES (?, 'tour', ?, ?, ?, ?, ?, ?, ?, ?)", [$id, $title, $description, $location, $image, $vendorId, uthenga_vendor_business_name($vendorId), $live, $json]);
            }
            uthenga_cache_invalidate();
            logAction($tour ? 'Updated Tour' : 'Created Tour', "Tour \"$title\" ($id)");
            $_SESSION['vendor_notice'] = ['good', 'Tour saved.'];
            redirect($self . '?tour=' . rawurlencode($id));
        }
        $tour = array_merge($tour ?? ['id' => '', 'is_active' => 0], ['title' => $title, 'description' => $description, 'location' => $location, 'image' => $image, 'meta' => json_encode($meta)]);
        $tourId = $tour['id'] ?: 'new';
    }
}

$tours = dbQuery("SELECT * FROM listings WHERE vendor_id = ? AND listing_type = 'tour' ORDER BY is_active DESC, created_at DESC", [$vendorId]);
renderDashboardChromeStart(['title' => $tourId === 'new' ? 'New tour' : ($tour['title'] ?? 'Tours'), 'active' => 'vendor/tours-control-center.php',
    'actions' => $tourId === '' ? '<a class="btn btn-primary btn-sm" href="' . $self . '?tour=new">Add a tour</a>' : '<a class="btn btn-secondary btn-sm" href="' . $self . '">All tours</a>']);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-success" role="status">' . e($notice[1]) . '</div>'; }
if ($errors) { echo '<div class="alert alert-error" role="alert"><strong>Not saved yet.</strong><ul>'; foreach ($errors as $error) echo '<li>' . e($error) . '</li>'; echo '</ul></div>'; }

if ($tourId === ''): ?>
  <?php if (!$tours): ?>
    <p class="cx-none">You have no tours yet. Add one with a price, a group size and the dates it runs, and people can book it straight away.</p>
  <?php endif; ?>
  <?php foreach ($tours as $t): $m = json_decode((string) $t['meta'], true) ?: []; $open = uthenga_tour_open_dates($t); ?>
    <article class="vw-tour">
      <img src="<?= e($t['image']) ?>" alt="">
      <div><h2><a href="<?= $self ?>?tour=<?= rawurlencode($t['id']) ?>"><?= e($t['title']) ?></a></h2>
        <p><?= e($t['location']) ?>. <?= (int) ($m['durationDays'] ?? 1) ?> <?= (int) ($m['durationDays'] ?? 1) === 1 ? 'day' : 'days' ?>, <?= formatMWK((float) ($m['pricePerPerson'] ?? 0)) ?> each.</p>
        <p><?= $t['is_active'] ? 'On the website' : 'Hidden' ?></p></div>
      <?php if (!$open): ?><p class="vw-tour__none">No future dates. <a href="<?= $self ?>?tour=<?= rawurlencode($t['id']) ?>#dates">Add dates</a></p>
      <?php else: ?><ol><?php foreach (array_slice($open, 0, 4) as $d): $size = max(1, (int) ($m['maxGroupSize'] ?? 1)); $left = uthenga_tour_places_left($t, $d); ?><li><span><?= date('j M Y', strtotime($d)) ?></span><i><b style="width:<?= round(($size - $left) / $size * 100) ?>%"></b></i><span><?= $left < 1 ? 'Full' : ($size - $left) . ' of ' . $size ?></span></li><?php endforeach; ?></ol><?php endif; ?>
    </article>
  <?php endforeach; ?>

<?php else:
    $value = static fn(string $key, $default = '') => e((string) ($meta[$key] ?? $default));
    $dates = array_values((array) ($meta['datesAvailable'] ?? [])) ?: [''];
    $plan = (array) ($meta['itinerary'] ?? []) ?: [['title' => '', 'description' => '']];
    $guests = $tour && $tour['id'] !== '' ? array_filter(vendor_bookings($vendorId, ['kind' => 'tour']), static fn(array $b): bool => $b['listing_id'] === $tour['id'] && $b['state'] === 'upcoming') : [];
    $byDate = [];
    foreach ($guests as $g) $byDate[$g['from'] ?? ''][] = $g;
    ksort($byDate);
?>
<div class="vw-split">
  <form method="post" enctype="multipart/form-data" class="ws-form">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <label class="form-label" for="t-title">Name</label><input class="form-control" id="t-title" name="title" maxlength="200" required value="<?= e($tour['title'] ?? '') ?>">
    <label class="form-label" for="t-loc">Where it starts</label><input class="form-control" id="t-loc" name="location" maxlength="200" required value="<?= e($tour['location'] ?? '') ?>">
    <label class="form-label" for="t-desc">What people will do and see</label><textarea class="form-control" id="t-desc" name="description" rows="5" required><?= e($tour['description'] ?? '') ?></textarea>
    <div class="ws-three">
      <div><label class="form-label" for="t-price">Price per person (MK)</label><input class="form-control" id="t-price" type="number" name="price" min="1000" step="1" required value="<?= $value('pricePerPerson') ?>"></div>
      <div><label class="form-label" for="t-days">Days</label><input class="form-control" id="t-days" type="number" name="days" min="1" max="60" required value="<?= $value('durationDays', 1) ?>"></div>
      <div><label class="form-label" for="t-group">Largest group</label><input class="form-control" id="t-group" type="number" name="group" min="1" max="500" required value="<?= $value('maxGroupSize', 10) ?>"></div>
    </div>
    <fieldset id="dates"><legend>Starting dates</legend><p class="cx-none">Bookings close the day before.</p>
      <ul class="ws-rows ws-rows--dates" id="date-rows"><?php foreach ($dates as $d): ?><li><input class="form-control" type="date" name="dates[]" aria-label="Starting date" value="<?= e((string) $d) ?>"><button type="button" class="ut-link" data-drop-row>Remove</button></li><?php endforeach; ?></ul>
      <button type="button" class="btn btn-secondary btn-sm" data-add-row="date-rows">Add a date</button>
    </fieldset>
    <fieldset><legend>Day by day</legend>
      <ul class="ws-rows" id="plan-rows"><?php foreach ($plan as $p): ?><li><input class="form-control" name="plan_title[]" aria-label="Heading for the day" placeholder="Arrive and settle in" value="<?= e((string) ($p['title'] ?? '')) ?>"><textarea class="form-control" name="plan_text[]" rows="2" aria-label="What happens"><?= e((string) ($p['description'] ?? '')) ?></textarea><button type="button" class="ut-link" data-drop-row>Remove</button></li><?php endforeach; ?></ul>
      <button type="button" class="btn btn-secondary btn-sm" data-add-row="plan-rows">Add a day</button>
    </fieldset>
    <label class="form-label" for="t-inc">What the price includes</label><textarea class="form-control" id="t-inc" name="included" rows="3" placeholder="Park fees, meals, guide, transport from Lilongwe"><?= $value('included') ?></textarea>
    <label class="form-label" for="t-meet">Meeting point</label><input class="form-control" id="t-meet" name="meeting" value="<?= $value('meetingPoint') ?>">
    <label class="form-label" for="t-img">Picture</label>
    <?php if (!empty($tour['image'])): ?><img class="ws-preview" src="<?= e($tour['image']) ?>" alt="Current picture"><?php endif; ?>
    <input class="form-control" id="t-img" type="file" name="image" accept="image/jpeg,image/png,image/webp">
    <button class="btn btn-primary" type="submit">Save tour</button>
  </form>
  <aside>
    <?php if (!empty($tour['id'])): ?>
      <section><h2>On the website</h2><p><?= $tour['is_active'] ? 'People can find and book this tour. <a href="' . BASE_URL . 'event-details.php?id=' . rawurlencode($tour['id']) . '&amp;type=tour">See it</a>' : 'This tour is hidden.' ?></p>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button class="btn btn-secondary btn-sm" name="visibility" value="<?= $tour['is_active'] ? 'hide' : 'show' ?>"><?= $tour['is_active'] ? 'Hide tour' : 'Show tour' ?></button></form></section>
      <section><h2>Who is coming</h2>
        <?php if (!$byDate): ?><p class="cx-none">Nobody has booked yet.</p><?php endif; ?>
        <?php foreach ($byDate as $date => $people): ?><h3><?= $date ? date('j F Y', strtotime($date)) : 'No date' ?>, <?= array_sum(array_column($people, 'people')) ?> of <?= $value('maxGroupSize') ?></h3>
          <ul class="vw-latest"><?php foreach ($people as $g): ?><li><a href="<?= BASE_URL ?>vendor/portal.php?tab=bookings&amp;id=<?= rawurlencode($g['id']) ?>"><strong><?= e($g['customer']) ?></strong><span><?= e($g['phone'] ?: $g['email']) ?></span></a><span><?= $g['people'] ?></span></li><?php endforeach; ?></ul><?php endforeach; ?>
      </section>
    <?php else: ?><p class="cx-none">Saving with at least one future date puts the tour on the website straight away. Without dates it stays hidden.</p><?php endif; ?>
  </aside>
</div>
<?php endif;
renderDashboardChromeEnd();
