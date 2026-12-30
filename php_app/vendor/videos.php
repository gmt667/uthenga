<?php
/** A business puts a YouTube video beside the poster of anything it has listed. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/videos.php';

$vendorId = (string) $_SESSION['user_id'];
$error = '';
$typed = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inEditor = !empty($_POST['json']);
    try {
        if (!validateCsrf()) throw new RuntimeException('Please refresh the page and try again.');
        $id = is_string($_POST['listing_id'] ?? null) ? $_POST['listing_id'] : '';
        $link = is_string($_POST['video'] ?? null) ? mb_substr($_POST['video'], 0, 500) : '';
        $typed[$id] = $link;
        $listing = dbQueryOne('SELECT id, title FROM listings WHERE BINARY id = ? AND BINARY vendor_id = ?', [$id, $vendorId]);
        if (!$listing) throw new RuntimeException('That is not one of your listings.');
        $done = ut_video_save($listing['id'], $link, $vendorId, $vendorId);
        if ($done === 'saved') uthenga_office_notice('marketing.view', 'A business added a video', uthenga_vendor_business_name($vendorId) . ', ' . $listing['title'] . '.', 'admin/whats-on.php#videos');
        $say = ['saved' => 'The video is on.', 'off' => 'The video is off.', 'same' => 'Nothing to change.'][$done];
        if ($inEditor) { header('Content-Type: application/json'); $v = ut_videos([$listing['id']])[$listing['id']] ?? null; exit(json_encode(['ok' => true, 'say' => $say, 'link' => ut_video_link($v), 'name' => $v['title'] ?? ''])); }
        $_SESSION['vendor_notice'] = $listing['title'] . ': ' . lcfirst($say);
        redirect(BASE_URL . 'vendor/videos.php');
    } catch (RuntimeException $problem) {
        $error = $problem->getMessage();
        if ($inEditor) { http_response_code(422); header('Content-Type: application/json'); exit(json_encode(['ok' => false, 'say' => $error])); }
    }
}
// For the event editor, which asks what is there now.
if (isset($_GET['listing_id'])) {
    $mine = dbQueryOne('SELECT id FROM listings WHERE BINARY id = ? AND BINARY vendor_id = ?', [(string) $_GET['listing_id'], $vendorId]);
    $v = $mine ? (ut_videos([$mine['id']])[$mine['id']] ?? null) : null;
    header('Content-Type: application/json');
    exit(json_encode(['link' => ut_video_link($v), 'name' => $v['title'] ?? '']));
}
$listings = dbQuery("SELECT id, title, image, listing_type FROM listings WHERE vendor_id = ? AND is_active = 1 AND listing_type <> 'transport' ORDER BY created_at DESC LIMIT 200", [$vendorId]);
$films = ut_videos(array_column($listings, 'id'));
renderDashboardChromeStart(['title' => 'Videos', 'active' => 'vendor/videos.php']);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-success" role="status">' . e(is_array($notice) ? $notice[1] : $notice) . '</div>'; }
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
?>
<p>Put a YouTube video beside your poster. People play it on your page without leaving Uthenga, and on the home page while your poster is there. It is free.</p>
<p>Open the video on YouTube, press Share, copy the link and paste it here. Use one you made, or one of the artists or teams who are coming.</p>
<?php if (!$listings): ?><p class="cx-none">Publish an event, stay or tour first. Then you can add its video. <a href="<?= BASE_URL ?>vendor/boost.php">A boosted bus poster</a> can have one too.</p><?php endif; ?>
<ul class="vv">
<?php foreach ($listings as $l): $v = $films[$l['id']] ?? null; $field = 'v-' . e($l['id']); ?>
  <li><?php if ($v): ?><a class="vv__pic" href="<?= e(ut_video_link($v)) ?>" target="_blank" rel="noopener"><img src="https://i.ytimg.com/vi/<?= e($v['youtube_id']) ?>/mqdefault.jpg" alt="Watch it on YouTube" width="160" height="90" loading="lazy"></a><?php else: ?><span class="vv__pic"><?php if ($l['image'] !== ''): ?><img src="<?= e($l['image']) ?>" alt="" width="160" height="90" loading="lazy"><?php endif; ?></span><?php endif; ?>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="listing_id" value="<?= e($l['id']) ?>">
      <label for="<?= $field ?>"><strong><?= e($l['title']) ?></strong><?php if ($v && $v['title'] !== ''): ?><small><?= e($v['title']) ?></small><?php endif; ?></label>
      <div><input class="form-control" id="<?= $field ?>" name="video" type="text" inputmode="url" maxlength="500" placeholder="https://youtu.be/" aria-label="YouTube link for <?= e($l['title']) ?>" value="<?= e($typed[$l['id']] ?? ut_video_link($v)) ?>"><button class="btn btn-primary">Save</button><?php if ($v): ?><button class="btn btn-secondary" name="video" value="" formnovalidate>Take off</button><?php endif; ?></div>
    </form></li>
<?php endforeach; ?>
</ul>
<?php renderDashboardChromeEnd();
