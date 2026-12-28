<?php
/** Every event or tour on the site: see it, take it down, put it back. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/tie/bootstrap.php';
require_once __DIR__ . '/../includes/payment_engine.php';
require_once __DIR__ . '/../includes/availability.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/connect.php';
$kind = ($_GET['type'] ?? '') === 'tour' ? 'tour' : 'event';
$words = $kind === 'tour' ? ['Tours', 'tour'] : ['Events', 'event'];
$pageTitle = $words[0];
$activeNav = $kind === 'tour' ? 'admin-tours' : 'admin-events';
requireAdminPermission('events.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('events.manage');
    $id = trim((string) ($_POST['listing_id'] ?? ''));
    $row = validateCsrf() ? dbQueryOne('SELECT id, title, is_active, vendor_id FROM listings WHERE id = ? AND listing_type = ?', [$id, $kind]) : null;
    if ($row) {
        $on = $row['is_active'] ? 0 : 1;
        dbExecute('UPDATE listings SET is_active = ? WHERE id = ?', [$on, $id]);
        uthenga_cache_invalidate();
        uthenga_say((string) $row['vendor_id'], 'listing', $row['title'] . ($on ? ' is on the website again' : ' was taken off the website'), $on ? 'People can book it again.' : 'The Uthenga office took it down. Tickets already sold still work. Write to us if you do not know why.', 'vendor/tickets.php');
        logAction($on ? 'Listing put back' : 'Listing taken down', $row['title'] . ' (' . $id . ')');
        $_SESSION['admin_notice'] = $row['title'] . ($on ? ' is on the site again.' : ' is off the site. Tickets already sold still work.');
    } else $_SESSION['admin_notice'] = 'Nothing was changed. Please try again.';
    redirect(BASE_URL . 'admin/listings.php?' . http_build_query(['type' => $kind, 'q' => $_GET['q'] ?? '', 'page' => $_GET['page'] ?? 1]));
}

$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$like = '%' . $search . '%';
$total = dbCount('SELECT COUNT(*) FROM listings WHERE listing_type = ? AND (title LIKE ? OR location LIKE ? OR vendor_name LIKE ?)', [$kind, $like, $like, $like]);
$pages = max(1, (int) ceil($total / 25));
$page = min($page, $pages);
$rows = dbQuery('SELECT * FROM listings WHERE listing_type = ? AND (title LIKE ? OR location LIKE ? OR vendor_name LIKE ?) ORDER BY is_active DESC, created_at DESC LIMIT 25 OFFSET ' . (($page - 1) * 25), [$kind, $like, $like, $like]);
$notice = $_SESSION['admin_notice'] ?? '';
unset($_SESSION['admin_notice']);
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title"><?= $words[0] ?></h1><p class="text-muted"><?= number_format($total) ?> <?= $words[1] . ($total === 1 ? '' : 's') . ($search !== '' ? ' matching “' . e($search) . '”' : '') ?></p></div>
  <div><?php if ($kind === 'event'): ?><a href="<?= BASE_URL ?>admin/event_report.php" class="btn btn-secondary btn-sm">Report</a> <?php endif; ?><a href="<?= BASE_URL ?>admin/bookings.php?type=<?= $kind ?>" class="btn btn-secondary btn-sm">Bookings</a></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-info" role="status"><?= e($notice) ?></div><?php endif; ?>
<form method="get" class="adm-find"><input type="hidden" name="type" value="<?= $kind ?>"><label class="sr-only" for="q">Search</label><input id="q" type="search" name="q" class="form-control" placeholder="Name, place or business" value="<?= e($search) ?>"><button class="btn btn-secondary">Search</button></form>
<div class="glass-panel"><div class="table-responsive"><table class="admin-table">
  <thead><tr><th><?= $kind === 'tour' ? 'Tour' : 'Event' ?></th><th>When</th><th>Business</th><th>Left to sell</th><th>On the site</th><th><span class="sr-only">Actions</span></th></tr></thead>
  <tbody><?php foreach ($rows as $row): $meta = json_decode((string) $row['meta'], true) ?: []; $live = uthenga_places_left($row); $when = $kind === 'event' ? (string) ($meta['date'] ?? '') : (string) (uthenga_tour_open_dates($row)[0] ?? ''); ?>
    <tr><td><strong><?= e($row['title']) ?></strong><br><span class="text-muted"><?= e($row['location']) ?></span></td>
      <td><?= strtotime($when) ? date('j M Y', strtotime($when)) : 'No date' ?></td><td><?= e($row['vendor_name']) ?></td>
      <td><?= $live['items'] ? ut_left($live['total'], $live['unit'], $row['id'] . ':total', $live['when']) : 'Nothing on sale' ?></td>
      <td><span class="badge <?= $row['is_active'] ? 'badge-approved' : 'badge-cancelled' ?>"><?= $row['is_active'] ? 'Yes' : 'No' ?></span></td>
      <td class="adm-do"><?php if ($row['is_active']): ?><a class="btn btn-secondary btn-sm" href="<?= PUBLIC_BASE_URL ?>event-details.php?type=<?= $kind ?>&amp;id=<?= rawurlencode($row['id']) ?>" target="_blank" rel="noopener">See it</a><?php endif; ?>
        <?php if (adminHasPermission('events.manage')): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="listing_id" value="<?= e($row['id']) ?>"><button class="btn btn-secondary btn-sm"><?= $row['is_active'] ? 'Take down' : 'Put back' ?></button></form><?php endif; ?></td></tr>
  <?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="6">Nothing matches.</td></tr><?php endif; ?></tbody>
</table></div></div>
<?php if ($pages > 1): ?><nav class="pagination" aria-label="Pages"><?php for ($n = 1; $n <= $pages; $n++): ?><a class="page-btn <?= $n === $page ? 'active' : '' ?>" href="?<?= http_build_query(['type' => $kind, 'q' => $search, 'page' => $n]) ?>"><?= $n ?></a><?php endfor; ?></nav><?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
