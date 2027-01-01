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
<?php endforeach; require_once __DIR__ . '/includes/admin_footer.php';
