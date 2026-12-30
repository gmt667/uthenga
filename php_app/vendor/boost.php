<?php
/** A business pays to show its poster at the top of the home page. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/image_upload.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/videos.php';

$vendorId = (string) $_SESSION['user_id'];
$price = uthenga_boost_price();
$days = uthenga_boost_days();
$listings = dbQuery('SELECT id, title, image, listing_type FROM listings WHERE vendor_id = ? AND is_active = 1 ORDER BY created_at DESC', [$vendorId]);
$error = '';
// Sent here from the poster maker with a poster already made.
$made = dbQueryOne('SELECT * FROM uthenga_vendor_posters WHERE id = ? AND vendor_id = ?', [(int) ($_REQUEST['poster_id'] ?? $_GET['poster'] ?? 0), $vendorId]) ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validateCsrf()) throw new RuntimeException('Please refresh the page and try again.');
        if (isset($_POST['withdraw'])) {
            dbExecute("UPDATE uthenga_poster_boosts SET status = 'withdrawn' WHERE id = ? AND vendor_id = ? AND status = 'pending'", [(int) $_POST['withdraw'], $vendorId]);
            redirect(BASE_URL . 'vendor/boost.php');
        }
        $listing = null;
        foreach ($listings as $row) if ($row['id'] === ($_POST['listing_id'] ?? '')) $listing = $row;
        if (!$listing) throw new RuntimeException('Choose which of your listings the poster is for.');
        $image = ($_FILES['poster']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? (string) ($made['image_url'] ?? $listing['image']) : uthenga_store_image($_FILES['poster'], 'posters');
        if ($image === '') throw new RuntimeException('Add a poster picture.');
        if (dbCount("SELECT COUNT(*) FROM uthenga_poster_boosts WHERE vendor_id = ? AND listing_id = ? AND (status = 'pending' OR (status = 'approved' AND ends_at > NOW()))", [$vendorId, $listing['id']]) > 0) {
            throw new RuntimeException('That listing already has a boost waiting or running.');
        }
        // A wrong video link stops here, before anything is sent. An empty one leaves the video as it is.
        $link = is_string($_POST['video'] ?? null) ? mb_substr(trim($_POST['video']), 0, 500) : '';
        if ($link !== '') ut_video_save($listing['id'], $link, $vendorId, $vendorId);
        // The price is worked out here, never taken from the form.
        dbExecute('INSERT INTO uthenga_poster_boosts (vendor_id, listing_id, image_url, days, daily_rate, amount) VALUES (?,?,?,?,?,?)', [$vendorId, $listing['id'], $image, $days, round($price / $days, 2), $price]);
        uthenga_office_notice('marketing.view', 'A poster to check for the home page', uthenga_vendor_business_name($vendorId) . ', ' . $listing['title'] . ', ' . formatMWK($price) . '.', 'admin/money-terms.php');
        $_SESSION['vendor_notice'] = 'Sent. We check each poster before it goes up, and you pay nothing unless we put it up.';
        redirect(BASE_URL . 'vendor/boost.php');
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}

$boosts = dbQuery('SELECT b.*, l.title FROM uthenga_poster_boosts b LEFT JOIN listings l ON l.id = b.listing_id WHERE b.vendor_id = ? ORDER BY b.created_at DESC LIMIT 50', [$vendorId]);
$state = static function (array $b): string {
    if ($b['status'] !== 'approved') return ['pending' => 'Waiting for us to check it', 'rejected' => 'Not put up', 'withdrawn' => 'Withdrawn'][$b['status']] ?? $b['status'];
    return strtotime((string) $b['ends_at']) > time() ? 'On the home page until ' . date('j M', strtotime($b['ends_at'])) : 'Finished';
};
renderDashboardChromeStart(['title' => 'Boost a poster', 'active' => 'vendor/boost.php']);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-success" role="status">' . e(is_array($notice) ? $notice[1] : $notice) . '</div>'; }
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
?>
<p>Your poster shows large at the top of the Uthenga home page for <?= $days ?> days, and people can click it to book or buy. It costs <strong><?= formatMWK($price) ?> per poster</strong>, taken from your next payout.</p>
<?php if (!$listings): ?><p class="cx-none">Publish an event, stay, tour or route first. Then you can boost it.</p><?php else: ?>
<form method="post" enctype="multipart/form-data" class="ws-form">
  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <label class="form-label" for="b-listing">What is the poster for?</label><select class="form-control" id="b-listing" name="listing_id" required><?php foreach ($listings as $l): ?><option value="<?= e($l['id']) ?>"<?= $made && $made['listing_id'] === $l['id'] ? ' selected' : '' ?>><?= e($l['title']) ?></option><?php endforeach; ?></select>
  <?php if ($made): ?><input type="hidden" name="poster_id" value="<?= (int) $made['id'] ?>"><img class="ws-preview" src="<?= e($made['image_url']) ?>" alt="The poster you made"><p><a href="<?= BASE_URL ?>vendor/boost.php">Use another picture</a></p><?php else: ?>
  <label class="form-label" for="b-poster">Poster picture, upright works best</label><input class="form-control" id="b-poster" type="file" name="poster" accept="image/jpeg,image/png,image/webp">
  <small>Leave this empty to use the listing's own picture. No poster yet? <a href="<?= BASE_URL ?>vendor/poster.php">Make one here</a>.</small><?php endif; ?>
  <label class="form-label" for="b-video">YouTube video to play with it, if you have one</label><input class="form-control" id="b-video" name="video" type="text" inputmode="url" maxlength="500" placeholder="https://youtu.be/" value="<?= e(is_string($_POST['video'] ?? null) ? $_POST['video'] : '') ?>">
  <small>A “Watch video” button then shows under your poster. Leave this empty to keep the video you already have.</small>
  <button class="btn btn-primary">Send my poster, <?= formatMWK($price) ?></button>
</form>
<?php endif; ?>
<h2>Your boosts</h2>
<?php if (!$boosts): ?><p class="cx-none">None yet.</p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Poster</th><th>For</th><th class="num">Days</th><th class="num">Cost</th><th>Where it is</th><th></th></tr></thead><tbody>
<?php foreach ($boosts as $b): ?><tr><td><img src="<?= e(uthenga_shop_asset_url((string) $b['image_url'])) ?>" alt="" width="48" height="60" style="object-fit:cover;border-radius:4px"></td><td><?= e((string) $b['title']) ?></td><td class="num"><?= (int) $b['days'] ?></td><td class="num"><?= formatMWK((float) $b['amount']) ?></td><td><?= e($state($b)) ?><?= $b['note'] ? '<small>' . e($b['note']) . '</small>' : '' ?></td>
  <td><?php if ($b['status'] === 'pending'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button class="btn btn-secondary btn-sm" name="withdraw" value="<?= (int) $b['id'] ?>">Withdraw</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php renderDashboardChromeEnd();
