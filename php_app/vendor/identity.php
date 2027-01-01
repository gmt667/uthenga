<?php
/** A business gives what we still need to open it: who owns it, where it is, its certificate, the ID and the face. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/papers.php';
requireLogin(VENDOR_ROLES);

$vendorId = (string) $_SESSION['user_id'];
$profile = dbQueryOne('SELECT * FROM vendor_profiles WHERE vendor_id = ?', [$vendorId]);
if (!$profile || in_array(vendorStanding($vendorId), ['rejected', 'suspended'], true)) redirect(BASE_URL . 'vendor/portal.php');
// Once given, these are changed by asking the office, not by the account itself.
$hasId = !empty($profile['id_number_enc']);
$hasPlace = $profile['gps_lat'] !== null;
$have = array_keys(ut_papers_of($vendorId));
$done = !uthenga_business_missing($vendorId);
$errors = [];
$old = $profile;
if (!$done && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) $errors[] = 'Please refresh the page and try again.';
    else {
        $type = (string) $profile['id_type'];
        if (!$hasId) { [$in, $errors] = uthenga_identity_input($_POST); $old = $in + $old; $type = $in['id_type']; }
        $old['spot'] = mb_substr(trim((string) ($_POST['spot'] ?? '')), 0, 900);
        $old['face_ok'] = !empty($_POST['face_ok']);
        $spot = null;
        if (!$hasPlace) try { $spot = ut_spot_read($old['spot']); } catch (RuntimeException $problem) { $errors[] = $problem->getMessage(); }
        $errors = array_merge($errors, ut_papers_from_form($_FILES, $type, $have));
        if (!$old['face_ok']) $errors[] = 'Tick the box to agree that we keep your photos and papers.';
        if (!$errors) {
            try {
                if (!$hasId) uthenga_identity_save($vendorId, $in);
                if ($spot) dbExecute('UPDATE vendor_profiles SET gps_lat = ?, gps_lng = ? WHERE vendor_id = ?', [$spot[0], $spot[1], $vendorId]);
                ut_papers_give($vendorId);
                logAction('Business papers given', uthenga_vendor_business_name($vendorId));
                $opened = uthenga_business_try_open($vendorId);
                if (!$opened && (int) ($profile['papers_checked_at'] === null)) uthenga_office_notice('vendors.view', 'A business gave its papers', uthenga_vendor_business_name($vendorId) . '.', 'admin/vendors.php?status=papers');
                $_SESSION['vendor_notice'] = ['good', $opened ? 'Your business is open. Welcome to Uthenga.' : 'Thank you. We have your papers.'];
                redirect(BASE_URL . 'vendor/portal.php');
            } catch (PDOException $e) { error_log('[Papers] ' . $e->getMessage()); $errors[] = 'That could not be saved. Please try again.'; }
            catch (RuntimeException $problem) { $errors[] = $problem->getMessage(); }
        }
    }
}
$pageTitle = 'Your business papers';
$pageStyles = ['assets/css/papers.css'];
require_once __DIR__ . '/../includes/header.php'; ?>
<section class="ut-auth"><div class="ut-auth__card ut-auth__card--wide">
  <h1>Your business papers</h1>
<?php if ($done): ?>
  <p>We have everything: your <?= e(strtolower(UTHENGA_ID_TYPES[$profile['id_type']] ?? 'ID')) ?> ending <?= e((string) $profile['id_last4']) ?>, your registration certificate, your photos and your place on the map. To change something, <a href="<?= BASE_URL ?>support.php?tab=new">ask us</a>.</p>
<?php else: ?>
  <p><?= vendorStanding($vendorId) === 'waiting' ? 'Your business opens as soon as these are in.' : 'Your business stays open. We need these before the next payout.' ?></p>
  <?php foreach ($errors as $message): ?><div class="alert alert-error" role="alert"><?= e($message) ?></div><?php endforeach; ?>
  <form class="ut-auth__form" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <?php if (!$hasId): ?><h2 class="ut-auth__part">Your identity</h2><?php uthenga_identity_fields($old); endif; ut_papers_fields($old, $have, !$hasPlace); ?>
    <button class="btn btn-primary btn-lg" type="submit">Save</button></form>
<?php endif; ?>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>vendor/portal.php">Back</a><a href="<?= BASE_URL ?>logout.php">Sign out</a></div>
</div></section>
<?php $pageFooterScripts = ['assets/js/account.js', 'assets/js/papers.js']; require_once __DIR__ . '/../includes/footer.php';
