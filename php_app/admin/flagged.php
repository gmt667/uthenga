<?php
/** What people reported, the most reported first. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/catalog.php';
requireAdminPermission('support.view');
$pageTitle = 'Reported pages';
$activeNav = 'admin-flagged';
$why = ['picture' => 'The picture is naked, violent or harmful', 'trick' => 'It looks like a trick to get money', 'false' => 'It is not true, or not theirs', 'danger' => 'It is dangerous or against the law', 'other' => 'Something else'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf() && is_string($_POST['done'] ?? null)) {
    dbExecute("UPDATE uthenga_reports SET state = 'done', done_by = ? WHERE BINARY item_id = ? AND state = 'open'", [$_SESSION['user_id'], $_POST['done']]);
    logAction('Report closed', $_POST['done']);
    $_SESSION['admin_notice'] = 'Done. It is off the list.';
    redirect(BASE_URL . 'admin/flagged.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf() && ctype_digit((string) ($_POST['words'] ?? ''))) {
    $hide = ($_POST['hide'] ?? '') === '1' ? 1 : 0;
    dbExecute('UPDATE uthenga_place_reviews SET is_hidden = ?, hidden_by = ? WHERE id = ?', [$hide, $hide ? $_SESSION['user_id'] : null, (int) $_POST['words']]);
    logAction($hide ? 'Words about a place taken down' : 'Words about a place put back', $_POST['words']);
    $_SESSION['admin_notice'] = $hide ? 'Taken down. Nobody can see it now.' : 'It is back on the page.';
    redirect(BASE_URL . 'admin/flagged.php#places');
}
require_once __DIR__ . '/../includes/tourism_places.php';
$wrote = uthenga_table_exists('uthenga_place_reviews') ? dbQuery('SELECT * FROM uthenga_place_reviews ORDER BY created_at DESC LIMIT 60') : [];
$rows = uthenga_table_exists('uthenga_reports') ? dbQuery("SELECT r.*, l.title, l.listing_type, l.vendor_id, l.is_active, w.title AS on_title FROM uthenga_reports r LEFT JOIN listings l ON BINARY l.id = BINARY r.item_id LEFT JOIN uthenga_whats_on w ON BINARY w.id = BINARY r.item_id WHERE r.state = 'open' ORDER BY r.created_at") : [];
$by = [];
foreach ($rows as $r) $by[$r['item_id']][] = $r;
uasort($by, static fn(array $a, array $b): int => count($b) <=> count($a));
require_once __DIR__ . '/includes/admin_header.php';
if ($n = $_SESSION['admin_notice'] ?? null) { unset($_SESSION['admin_notice']); echo '<div class="alert alert-success" role="status">' . e($n) . '</div>'; } ?>
<h1>Reported pages</h1>
<?php if (!$by): ?><p class="cx-none">Nobody has reported anything.</p><?php endif; ?>
<?php foreach ($by as $id => $list): $f = $list[0]; $title = $f['title'] ?? $f['on_title'] ?? $id; $url = $f['title'] !== null ? marketplace_detail_url(['type' => $f['listing_type'], 'id' => $id]) : 'whats-on.php?id=' . rawurlencode((string) $id); ?>
<section class="fl"><h2><?= e($title) ?></h2><p><?= count($list) === 1 ? 'One report' : count($list) . ' reports' ?><?= $f['vendor_id'] ? ', by ' . e(uthenga_vendor_business_name((string) $f['vendor_id'])) : ', listed by the office' ?></p>
  <ul><?php foreach ($list as $r): ?><li><strong><?= e($why[$r['reason']] ?? $r['reason']) ?></strong> <small><?= e(uthenga_local_time((string) $r['created_at'], 'j M, H:i')) ?><?= $r['contact'] !== '' ? ', ' . e($r['contact']) : '' ?></small><?php if ((string) $r['words'] !== ''): ?><p><?= nl2br(e($r['words'])) ?></p><?php endif; ?></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><a class="btn btn-secondary" href="<?= e(BASE_URL . $url) ?>" target="_blank" rel="noopener">See the page</a> <?php if ($f['vendor_id'] && adminHasPermission('vendors.view')): ?><a class="btn btn-secondary" href="<?= BASE_URL ?>admin/vendors.php?q=<?= rawurlencode((string) (dbQueryOne('SELECT email FROM users WHERE id = ?', [$f['vendor_id']])['email'] ?? '')) ?>">See the business</a> <?php endif; ?><button class="btn btn-primary" name="done" value="<?= e((string) $id) ?>">I have dealt with it</button></form></section>
<?php endforeach; ?>
<h2 id="places" style="margin-top:2.5rem">What people wrote about places</h2>
<?php if (!$wrote): ?><p class="cx-none">Nobody has written anything yet.</p><?php endif; ?>
<?php foreach ($wrote as $r): ?>
<section class="fl"><h2><?= e(UTHENGA_PLACES[$r['place']]['n'] ?? $r['place']) ?></h2><p><?= e($r['user_name']) ?>, <?= (int) $r['rating'] ?> out of 5, <?= e(uthenga_local_time((string) $r['created_at'], 'j M, H:i')) ?><?= $r['is_hidden'] ? '. Taken down' : '' ?></p>
  <p><?= nl2br(e($r['words'])) ?></p>
  <form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="words" value="<?= (int) $r['id'] ?>"><input type="hidden" name="hide" value="<?= $r['is_hidden'] ? 0 : 1 ?>"><a class="btn btn-secondary" href="<?= e(BASE_URL . uthenga_place_url($r['place'])) ?>#said" target="_blank" rel="noopener">See the page</a> <button class="btn btn-secondary"><?= $r['is_hidden'] ? 'Put it back' : 'Take it down' ?></button></form></section>
<?php endforeach; require_once __DIR__ . '/includes/admin_footer.php';
