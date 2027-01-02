<?php
/** Everything businesses sell: see what is really on sale, take a page down, put it back. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/tie/bootstrap.php';
require_once __DIR__ . '/../includes/payment_engine.php';
require_once __DIR__ . '/../includes/availability.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/connect.php';
// kind => what one is called, several, rights, menu entry, where it shows on the website, where the business looks after it
const OFFICE_SHELVES = [
    'event' => ['event', 'events', 'events', 'admin-events', 'event-details.php?type=event&id=', 'vendor/events.php'],
    'accommodation' => ['place to stay', 'places to stay', 'stays', 'admin-stays', 'event-details.php?type=property&id=', 'vendor/stays.php'],
    'transport' => ['route', 'routes', 'transport', 'admin-transport', 'bus-tickets.php?from=', 'vendor/trips.php'],
    'tour' => ['tour', 'tours', 'events', 'admin-tours', 'event-details.php?type=tour&id=', 'vendor/tours.php'],
];
$kind = isset(OFFICE_SHELVES[$_GET['type'] ?? '']) ? $_GET['type'] : 'event';
[$one, $many, $right, $activeNav, $page_url, $desk] = OFFICE_SHELVES[$kind];
$pageTitle = ucfirst($many);
requireAdminPermission($right . '.view');
$may = adminHasPermission($right . '.manage');
$show = in_array($_GET['show'] ?? '', ['empty', 'off'], true) ? $_GET['show'] : '';
$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$here = static fn(array $change = []): string => BASE_URL . 'admin/listings.php?' . http_build_query(array_filter(array_merge(['type' => $kind, 'show' => $show, 'q' => $search, 'page' => $_GET['page'] ?? ''], $change), static fn($v): bool => $v !== ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission($right . '.manage');
    $ids = array_slice(array_unique(array_filter(array_map('strval', (array) ($_POST['ids'] ?? [])))), 0, 200); $on = ($_POST['do'] ?? '') === 'up' ? 1 : 0; $done = [];
    if (validateCsrf()) foreach ($ids as $id) {
        $row = dbQueryOne('SELECT id, title, vendor_id FROM listings WHERE id = ? AND listing_type = ? AND is_active <> ?', [$id, $kind, $on]);
        if (!$row) continue;
        dbExecute('UPDATE listings SET is_active = ? WHERE id = ?', [$on, $id]);
        uthenga_say((string) $row['vendor_id'], 'listing', $row['title'] . ($on ? ' is on the website again' : ' was taken off the website'), $on ? 'People can book it again.' : 'The Uthenga office took it down. Bookings already made still stand. Write to us if you do not know why.', $desk);
        logAction($on ? 'Listing put back' : 'Listing taken down', $row['title'] . ' (' . $id . ')'); $done[] = $row['title'];
    }
    uthenga_cache_invalidate();
    $_SESSION['admin_notice'] = !$done ? 'Nothing was changed. Tick what you want first.' : (count($done) === 1 ? $done[0] : count($done) . ' ' . $many) . ($on ? (count($done) === 1 ? ' is' : ' are') . ' on the website again.' : (count($done) === 1 ? ' is' : ' are') . ' off the website. Bookings already made still stand.');
    redirect($here());
}

$like = '%' . addcslashes($search, '%_\\') . '%'; $args = [$kind, $like, $like, $like];
$where = 'listing_type = ? AND (title LIKE ? OR location LIKE ? OR vendor_name LIKE ?)' . ($show === 'off' ? ' AND is_active = 0' : ($show === 'empty' ? ' AND is_active = 1' : ''));
/** What a customer can get here now, in a few words. Empty when nothing. */
$selling = static function (array $l) use ($kind): string {
    if ($kind === 'transport') {
        static $next = null;
        if ($next === null) { $next = []; foreach (dbQuery("SELECT d.listing_id, MIN(d.departure_at) AS at, COUNT(*) AS trips, SUM((SELECT COALESCE(SUM(s.remaining_seats), 0) FROM tie_bus_departure_seats s WHERE s.departure_id = d.id)) AS seats FROM tie_bus_departures d WHERE d.status = 'scheduled' AND d.departure_at > UTC_TIMESTAMP() GROUP BY d.listing_id") as $d) $next[$d['listing_id']] = $d; }
        $d = $next[$l['id']] ?? null;
        return $d ? (int) $d['trips'] . ((int) $d['trips'] === 1 ? ' trip' : ' trips') . ', next ' . uthenga_local_time($d['at'], 'D j M, H:i') . '. ' . number_format((int) $d['seats']) . ' seats left' : '';
    }
    $live = uthenga_places_left($l); if (!$live['items']) return '';
    if ($kind === 'accommodation') { $n = count($live['items']); return $n . ($n === 1 ? ' kind of room' : ' kinds of room') . '. ' . uthenga_left_words($live['total'], $live['unit'], $live['when']); }
    return uthenga_left_words($live['total'], $live['unit'], $live['when']);
};
$day = static function (array $l) use ($kind): string { $m = json_decode((string) $l['meta'], true) ?: []; $d = $kind === 'event' ? (string) ($m['date'] ?? '') : ''; return strtotime($d) ? date('D j M Y', strtotime($d)) : ''; };
$today = uthenga_malawi('Y-m-d');
if ($show === 'empty') {
    $rows = array_values(array_filter(dbQuery("SELECT * FROM listings WHERE $where ORDER BY title LIMIT 1000", $args), static fn(array $l): bool => $selling($l) === '' && ($kind !== 'event' || (string) ((json_decode((string) $l['meta'], true) ?: [])['date'] ?? '9') >= $today)));
    $total = count($rows); $pages = $page = 1;
} else {
    $total = dbCount("SELECT COUNT(*) FROM listings WHERE $where", $args); $pages = max(1, (int) ceil($total / 25)); $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
    $rows = dbQuery("SELECT * FROM listings WHERE $where ORDER BY is_active DESC, created_at DESC LIMIT 25 OFFSET " . (($page - 1) * 25), $args);
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
require_once __DIR__ . '/includes/admin_header.php';
?>
<?php if ($notice !== ''): ?><div class="alert alert-info" role="status"><?= e($notice) ?></div><?php endif; ?>
<nav class="adm-tabs" aria-label="Which <?= $many ?>"><?php foreach (['' => 'All', 'empty' => 'Nothing on sale', 'off' => 'Off the website'] as $k => $say): ?><a href="<?= e($here(['show' => $k, 'page' => ''])) ?>"<?= $show === $k ? ' aria-current="page"' : '' ?>><?= $say ?></a><?php endforeach; ?></nav>
<form method="get" class="adm-find"><input type="hidden" name="type" value="<?= $kind ?>"><?php if ($show !== ''): ?><input type="hidden" name="show" value="<?= $show ?>"><?php endif; ?><label class="sr-only" for="q">Search</label><input id="q" type="search" name="q" class="form-control" placeholder="Name, place or business" value="<?= e($search) ?>"><button class="btn btn-secondary">Search</button></form>
<?php if (!$rows): ?><p class="cx-none"><?= ['' => 'Nothing matches.', 'empty' => 'Everything on the website can be booked.', 'off' => 'Nothing is off the website.'][$search !== '' ? '' : $show] ?></p>
<?php else: ?>
<?php if ($show === 'empty'): ?><p>Customers can see these but cannot book them. Take them off until the business puts something on sale, or leave them up.</p><?php endif; ?>
<form method="post" action="<?= e($here()) ?>" id="shelf"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
<div class="ws-scroll"><table class="ws-table ob-list"><thead><tr><?php if ($may && $show !== ''): ?><th><input type="checkbox" data-all aria-label="Tick them all"></th><?php endif; ?><th><?= ucfirst($one) ?></th><th>Business</th><th>On sale now</th><th><span class="sr-only">Actions</span></th></tr></thead>
  <tbody><?php foreach ($rows as $row): $now = $selling($row); $on = (int) $row['is_active'] === 1; $meta = json_decode((string) $row['meta'], true) ?: [];
      $url = PUBLIC_BASE_URL . ($kind === 'transport' ? 'bus-tickets.php?' . http_build_query(['from' => $meta['routeFrom'] ?? '', 'to' => $meta['routeTo'] ?? '']) : $page_url . rawurlencode((string) $row['id'])); ?>
    <tr><?php if ($may && $show !== ''): ?><td><input type="checkbox" name="ids[]" value="<?= e($row['id']) ?>" aria-label="<?= e($row['title']) ?>"></td><?php endif; ?><td><strong><?= e($row['title']) ?></strong><small><?= e(implode(', ', array_filter([$day($row), (string) $row['location']]))) ?></small></td><td><?= e((string) $row['vendor_name']) ?></td>
      <td><?= !$on ? '<span class="tag tag-closed">Off the website</span>' : ($now !== '' ? e($now) : '<span class="tag tag-unpaid">' . ($kind === 'event' && $day($row) !== '' && $meta['date'] < $today ? 'It is over' : 'Nothing') . '</span>') ?></td>
      <td class="adm-do"><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>admin/bookings.php?<?= e(http_build_query(['type' => $kind, 'q' => $row['title']])) ?>">Bookings</a> <?php if ($on): ?><a class="btn btn-secondary btn-sm" href="<?= e($url) ?>" target="_blank" rel="noopener">See it</a><?php endif; ?>
        <?php if ($may && $show === ''): ?><button class="btn btn-secondary btn-sm" name="do" value="<?= $on ? 'down' : 'up' ?>" data-one="<?= e($row['id']) ?>"><?= $on ? 'Take down' : 'Put back' ?></button><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
<?php if ($may && $show !== ''): ?><p class="ob-foot"><button class="btn btn-primary" name="do" value="<?= $show === 'off' ? 'up' : 'down' ?>"><?= $show === 'off' ? 'Put the ticked ones back' : 'Take the ticked ones off the website' ?></button></p><?php endif; ?></form>
<div class="ob-foot"><p><?= number_format($total) ?> <?= $total === 1 ? $one : $many ?>.<?php if ($kind === 'event'): ?> <a href="<?= BASE_URL ?>admin/event_report.php">Event report</a><?php endif; ?></p><?php if ($pages > 1): ?><nav class="pagination" aria-label="Pages"><?php for ($n = 1; $n <= $pages; $n++): ?><a class="page-btn <?= $n === $page ? 'active' : '' ?>" href="<?= e($here(['page' => $n])) ?>"><?= $n ?></a><?php endfor; ?></nav><?php endif; ?></div>
<script>document.getElementById('shelf').addEventListener('click', function (e) { var f = this, b = e.target.closest('[data-one]'), a = e.target.closest('[data-all]'); if (a) f.querySelectorAll('[name="ids[]"]').forEach(function (i) { i.checked = a.checked; }); if (b) { f.querySelectorAll('[data-picked]').forEach(function (i) { i.remove(); }); var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = b.dataset.one; i.dataset.picked = 1; f.append(i); } });</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
