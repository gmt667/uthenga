<?php
/** Audit log: who did what. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireAdminPermission('audit.view');
$pageTitle = 'Audit log';
$activeNav = 'admin-logs';
// The log is mostly people signing in. Opening on what staff changed is what someone comes here for.
const LOG_WHO = ['staff' => 'What staff changed', 'signin' => 'Staff signing in', 'business' => 'Businesses', 'customer' => 'Customers', 'all' => 'Everything'];
$who = isset(LOG_WHO[$_GET['who'] ?? '']) ? (string) $_GET['who'] : (isset($_GET['q']) && $_GET['q'] !== '' ? 'all' : 'staff');
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$day = static fn(string $k): string => ($d = DateTime::createFromFormat('!Y-m-d', (string) ($_GET[$k] ?? ''))) ? $d->format('Y-m-d') : '';
[$from, $to] = [$day('from'), $day('to')];
$signIn = "(action LIKE '%Login%' OR action LIKE '%Reauthenticated%' OR action LIKE '%Access Denied%' OR action LIKE '2FA%')";
$where = match ($who) {
    'staff' => ["user_role IN ('Administrator', 'Super Administrator') AND NOT $signIn"],
    'signin' => ["(user_role IN ('Administrator', 'Super Administrator') OR action LIKE '%Admin Login%') AND $signIn"],
    'customer' => ["user_role = 'Customer'"],
    'business' => ["user_role NOT IN ('Administrator', 'Super Administrator', 'Customer', 'Guest', 'System')"],
    default => ['1 = 1'],
};
$with = [];
if ($q !== '') { $where[] = '(user_name LIKE ? OR details LIKE ? OR action LIKE ?)'; array_push($with, ...array_fill(0, 3, '%' . addcslashes($q, '%_\\') . '%')); }
$clock = static fn(string $local): string => (new DateTime($local, new DateTimeZone('Africa/Blantyre')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
if ($from !== '') { $where[] = 'created_at >= ?'; $with[] = $clock($from . ' 00:00:00'); }
if ($to !== '') { $where[] = 'created_at <= ?'; $with[] = $clock($to . ' 23:59:59'); }
$sql = 'FROM audit_logs WHERE ' . implode(' AND ', $where);
$total = dbCount('SELECT COUNT(*) ' . $sql, $with);
$pages = max(1, (int) ceil($total / 50));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$rows = dbQuery('SELECT user_name, user_role, action, details, created_at ' . $sql . ' ORDER BY id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50), $with);
$link = static fn(array $more): string => '?' . http_build_query(array_filter([...['who' => $who, 'q' => $q, 'from' => $from, 'to' => $to], ...$more], static fn($v) => $v !== '' && $v !== null));
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Audit log</h1><p class="text-muted">Who did what, and when. Nobody can change or delete these.</p></div></div>
<nav class="adm-tabs" aria-label="Whose"><?php foreach (LOG_WHO as $key => $label): ?><a href="<?= e($link(['who' => $key])) ?>" <?= $who === $key ? 'aria-current="page" class="active"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav>
<form class="ws-filter pay-find" method="get"><input type="hidden" name="who" value="<?= e($who) ?>"><label>Find<input class="form-control" type="search" name="q" placeholder="A name or a word" value="<?= e($q) ?>"></label><label>From<input class="form-control" type="date" name="from" value="<?= e($from) ?>"></label><label>To<input class="form-control" type="date" name="to" value="<?= e($to) ?>"></label><button class="btn btn-secondary">Show</button><?php if ($q . $from . $to !== ''): ?><a class="btn btn-secondary" href="?who=<?= $who ?>">Clear</a><?php endif; ?></form>
<?php if (!$rows): ?><p class="cx-none"><?= $q . $from . $to !== '' ? 'Nothing matches that.' : 'Nothing yet.' ?></p><?php else: ?>
<table class="ws-table logs"><thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= e(office_when($r['created_at'])) ?></td><td><strong><?= e($r['user_name'] === 'Unknown' ? 'Someone unknown' : $r['user_name']) ?></strong><br><span class="text-muted"><?= e(office_role((string) $r['user_role'])) ?></span></td><td><?= e(office_action((string) $r['action'])) ?></td><td><?= e(office_detail((string) $r['details'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if ($pages > 1): ?><nav class="staff__do" style="align-items:center;margin-top:1.2rem" aria-label="Pages"><?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= e($link(['page' => $page - 1])) ?>">Newer</a><?php endif; ?><span>Page <?= number_format($page) ?> of <?= number_format($pages) ?></span><?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= e($link(['page' => $page + 1])) ?>">Older</a><?php endif; ?></nav><?php endif; endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
