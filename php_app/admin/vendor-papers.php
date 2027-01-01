<?php
/** Everything a business gave to show who it is, side by side, so that one person can compare it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/papers.php';
require_once __DIR__ . '/../includes/connect.php';
requireAdminPermission('vendors.review');
$id = is_string($_REQUEST['id'] ?? null) ? $_REQUEST['id'] : '';
$v = dbQueryOne('SELECT p.*, u.name AS owner, u.email, u.phone AS own_phone FROM vendor_profiles p INNER JOIN users u ON u.id = p.vendor_id WHERE p.vendor_id = ?', [$id]);
if (!$v) redirect(BASE_URL . 'admin/vendors.php');
$self = BASE_URL . 'admin/vendor-papers.php?id=' . rawurlencode($id);
$me = (string) $_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    if (isset($_POST['right'])) {
        $waits = strtolower((string) $v['approval_status']) === 'pending';
        if ($waits && empty($v['id_number_enc'])) $_SESSION['admin_notice'] = 'This business has not given its ID details yet, so it cannot be opened.';
        else {
            if ($waits) { uthenga_business_open($id, $me); uthenga_tell_vendor($id, 'approve'); }
            else dbExecute('UPDATE vendor_profiles SET papers_checked_at = NOW(), papers_checked_by = ?, check_note = NULL WHERE vendor_id = ?', [$me, $id]);
            logAction('Business papers checked', $v['business_name'] . ($waits ? '. Opened.' : '.'));
            $_SESSION['admin_notice'] = $v['business_name'] . ($waits ? ' is open and has been told.' : ': papers checked.');
            redirect(BASE_URL . 'admin/vendors.php?status=papers');
        }
    }
    redirect($self);
}
$papers = ut_papers_of($id);
// Written down once an hour for each person and business, not for every picture on the page.
if ((int) ($_SESSION['papers_opened'][$id] ?? 0) < time() - 1800) { $_SESSION['papers_opened'][$id] = time(); if ($papers) logAction('Business papers opened', $v['business_name']); }
$worries = uthenga_business_worries($id);
$missing = uthenga_business_missing($id);
$number = !empty($v['id_number_enc']) ? uthenga_unseal($v['id_number_enc']) : '';
$pageTitle = 'Papers of ' . $v['business_name'];
$activeNav = 'admin-vendors';
require_once __DIR__ . '/includes/admin_header.php';
if ($n = $_SESSION['admin_notice'] ?? null) { unset($_SESSION['admin_notice']); echo '<div class="alert alert-info" role="status">' . e($n) . '</div>'; }
$pic = static function (string $k) use ($papers): void {
    $p = $papers[$k] ?? null;
    echo '<figure><figcaption>' . e(UT_PAPERS[$k]) . '</figcaption>';
    if (!$p) echo '<p>Not given</p>';
    elseif ($p['mime'] === 'application/pdf') echo '<p><a class="btn btn-secondary" href="' . BASE_URL . 'admin/paper.php?id=' . e($p['id']) . '" target="_blank" rel="noopener">Open the PDF</a></p>';
    else echo '<a href="' . BASE_URL . 'admin/paper.php?id=' . e($p['id']) . '" target="_blank" rel="noopener"><img src="' . BASE_URL . 'admin/paper.php?id=' . e($p['id']) . '" alt="' . e(UT_PAPERS[$k]) . '"></a>' . (str_starts_with($k, 'face') ? '<small>' . ($p['source'] === 'camera' ? 'Taken with the camera at sign-up' : 'Chosen from saved photos') . '</small>' : '');
    echo '</figure>';
};
?>
<h1><?= e($v['business_name']) ?></h1>
<p><a href="<?= BASE_URL ?>admin/vendors.php">All businesses</a></p>
<?php if ($worries): ?><div class="alert alert-error" role="alert"><strong>Look closely.</strong><ul><?php foreach ($worries as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($missing): ?><div class="alert alert-info">Still missing: <?= e(implode(', ', array_map(static fn(string $m): string => preg_replace('/^(photos of )?your /', '$1', $m), $missing))) ?>.</div><?php endif; ?>
<section class="pv"><h2>Is it the same person?</h2><p>Compare the face on the ID with the three photos.</p><div class="pv__row"><?php foreach (['id_front', 'face_front', 'face_left', 'face_right'] as $k) $pic($k); ?></div></section>
<section class="pv"><h2>Do the papers match what was typed?</h2><div class="pv__row"><?php $pic('certificate'); if ($v['id_type'] !== 'passport') $pic('id_back'); ?>
  <dl><dt>Owner</dt><dd><?= e($v['owner']) ?></dd><dt><?= e(UTHENGA_ID_TYPES[$v['id_type']] ?? 'ID') ?></dt><dd><?= e($number ?: 'Not given') ?></dd><dt>Born</dt><dd><?= e($v['date_of_birth'] ? date('j F Y', strtotime($v['date_of_birth'])) : 'Not given') ?></dd><dt>Nationality</dt><dd><?= e($v['nationality'] ?: 'Not given') ?></dd><dt>Registration number</dt><dd><?= e($v['business_reg_number'] ?: 'Not given') ?></dd><dt>TPIN</dt><dd><?= e($v['tax_number'] ?: 'Not given') ?></dd><dt>Phone</dt><dd><?= e($v['phone'] ?: $v['own_phone']) ?></dd><dt>Email</dt><dd><?= e($v['email']) ?></dd></dl></div></section>
<section class="pv"><h2>Where it is</h2><p><?= e(implode(', ', array_filter([$v['address'], $v['city'], $v['district']])) ?: 'No address given') ?>. <?php if ($v['gps_lat'] !== null): ?><a href="https://www.google.com/maps/search/?api=1&amp;query=<?= (float) $v['gps_lat'] ?>,<?= (float) $v['gps_lng'] ?>" target="_blank" rel="noopener">See the place in Google Maps</a><?php else: ?>No place on the map yet.<?php endif; ?></p></section>
<?php if ($v['papers_checked_at']): ?><p>Checked on <?= e(uthenga_local_time((string) $v['papers_checked_at'], 'j F Y')) ?> by <?= e(dbQueryOne('SELECT name FROM users WHERE id = ?', [$v['papers_checked_by']])['name'] ?? 'the office') ?>.</p><?php endif; ?>
<form method="post" class="pv__do"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="id" value="<?= e($id) ?>">
  <button class="btn btn-primary" name="right" value="1"><?= strtolower((string) $v['approval_status']) === 'pending' ? 'The papers are right, open this business' : 'The papers are right' ?></button>
  <a class="btn btn-secondary" href="<?= BASE_URL ?>admin/vendors.php?q=<?= rawurlencode((string) $v['email']) ?>">Something is wrong</a></form>
<?php require_once __DIR__ . '/includes/admin_footer.php';
