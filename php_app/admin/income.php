<?php
/** Everything Uthenga earns, sorted by where it comes from, for any days, by month and by business. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/income.php';
requireAdminPermission('payments.view');
$pageTitle = 'Income';
$activeNav = 'admin-income';
require_once __DIR__ . '/includes/admin_header.php';

$today = uthenga_malawi('Y-m-d');
$spans = ['month' => ['This month', uthenga_malawi('Y-m-01'), $today], 'last' => ['Last month', uthenga_malawi('Y-m-d', 'first day of last month'), uthenga_malawi('Y-m-d', 'last day of last month')], 'year' => ['This year', uthenga_malawi('Y-01-01'), $today], 'all' => ['Since the start', '', '']];
$day = static fn(string $k): string => ($d = DateTime::createFromFormat('!Y-m-d', is_string($_GET[$k] ?? null) ? $_GET[$k] : '')) ? $d->format('Y-m-d') : '';
[$from, $to] = [$day('from'), $day('to')];
$span = $from !== '' || $to !== '' ? '' : (is_string($_GET['span'] ?? null) && isset($spans[$_GET['span']]) ? (string) $_GET['span'] : 'month');
if ($span !== '') [, $from, $to] = $spans[$span]; elseif ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
$nice = static fn(string $d): string => date('j F Y', strtotime($d));
$words = $span === 'all' ? 'since the start' : ($from !== '' && $to !== '' ? ($from === $to ? 'on ' . $nice($from) : 'from ' . $nice($from) . ' to ' . $nice($to)) : ($from !== '' ? 'since ' . $nice($from) : 'up to ' . $nice($to)));
$names = [];
$name = static function (string $id) use (&$names): string { return $id === '' ? '' : ($names[$id] ??= (string) (dbQueryOne("SELECT COALESCE(NULLIF(p.business_name, ''), u.name) AS n FROM users u LEFT JOIN vendor_profiles p ON p.vendor_id = u.id WHERE u.id = ?", [$id])['n'] ?? 'A closed account')); };

if (($_GET['export'] ?? '') === 'csv') {
    office_drop_page();
    uthenga_sync_charges();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="uthenga-income-' . ($from ?: 'start') . '-to-' . ($to ?: $today) . '.csv"');
    $file = fopen('php://output', 'w'); fwrite($file, "\xEF\xBB\xBF");
    // A name that starts like a formula must stay a name when a spreadsheet opens it.
    $safe = static fn(string $s): string => preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
    fputcsv($file, ['Date', 'Kind', 'Group', 'Business', 'For', 'Number', 'Customer or business paid (MWK)', 'Uthenga earned (MWK)', 'Tax held (MWK)']);
    foreach (uthenga_income_lines($from, $to, '', 100000) as $r) { $s = UTHENGA_STREAMS[$r['stream']] ?? UTHENGA_STREAMS['event']; fputcsv($file, [uthenga_local_time((string) $r['at'], 'Y-m-d H:i'), $s[0], $s[1] === 'fee' ? 'Fees and services' : 'Own sales', $safe($name((string) $r['vendor'])), $safe((string) $r['what']), $safe((string) $r['ref']), number_format((float) $r['gross'], 2, '.', ''), number_format((float) $r['earned'], 2, '.', ''), number_format((float) $r['tax'], 2, '.', '')]); }
    fclose($file);
    exit;
}

$in = uthenga_income($from, $to);
$fee = $in['groups']['fee']; $own = $in['groups']['own']; $unpaid = uthenga_income_unpaid();
$months = $span === 'all' || $span === 'year' ? $in['months'] : uthenga_income(uthenga_malawi('Y-m-01', 'first day of -11 months'), $today)['months'];
$chart = array_reverse($months, true);
// A month with nothing in it is still a month.
if ($chart) for ($m = array_key_first($chart), $end = array_key_last($chart); $m < $end; $m = date('Y-m', strtotime($m . '-01 +1 month'))) $chart[$m] ??= ['fee' => 0.0];
ksort($chart); $chart = array_slice($chart, -12, null, true);
$top = max(1, ...array_values(array_map(static fn(array $m): float => $m['fee'], $chart ?: [['fee' => 0]])));
$short = static fn(float $n): string => $n >= 1000000 ? rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M' : ($n >= 1000 ? number_format($n / 1000) . 'K' : number_format($n));
$here = array_filter(['span' => $span, 'from' => $span === '' ? $from : '', 'to' => $span === '' ? $to : '']);
$table = static function (string $group, string $paid, string $kept) use ($in): void {
    $rows = array_filter($in['streams'], static fn(string $k): bool => UTHENGA_STREAMS[$k][1] === $group, ARRAY_FILTER_USE_KEY);
    uasort($rows, static fn(array $a, array $b): int => [$b['earned'], $b['n']] <=> [$a['earned'], $a['n']]);
    $all = $in['groups'][$group]; $most = max(1, ...array_column($rows, 'earned')); $tax = $group === 'fee'; ?>
  <div class="ws-scroll"><table class="ws-table inc"><thead><tr><th>Where it comes from</th><th class="num">How many</th><th class="num"><?= $paid ?></th><?php if ($tax): ?><th class="num">Tax held</th><?php endif; ?><th class="num"><?= $kept ?></th><th>Share</th></tr></thead><tbody>
  <?php foreach ($rows as $k => $r): $share = $all['earned'] > 0 ? $r['earned'] / $all['earned'] * 100 : 0; ?><tr<?= $r['n'] ? '' : ' class="is-none"' ?>><td><strong><?= UTHENGA_STREAMS[$k][0] ?></strong><small><?= UTHENGA_STREAMS[$k][2] ?></small></td><td class="num"><?= number_format($r['n']) ?></td><td class="num"><?= formatMWK($r['gross']) ?></td><?php if ($tax): ?><td class="num"><?= formatMWK($r['tax']) ?></td><?php endif; ?><td class="num"><strong><?= formatMWK($r['earned']) ?></strong></td><td class="inc__share"><i style="width:calc((100% - 4.8rem) * <?= round(max(0, $r['earned']) / $most, 3) ?>)"></i><span><?= $share > 0 && $share < 1 ? 'under 1' : number_format($share) ?>%</span></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr><td>Total</td><td class="num"><?= number_format($all['n']) ?></td><td class="num"><?= formatMWK($all['gross']) ?></td><?php if ($tax): ?><td class="num"><?= formatMWK($all['tax']) ?></td><?php endif; ?><td class="num"><?= formatMWK($all['earned']) ?></td><td></td></tr></tfoot></table></div><?php
};
?>
<div class="page-header"><div><h1 class="page-title">Income</h1><p class="text-muted">What Uthenga earns, sorted by where it comes from, <?= e($words) ?>.</p></div><div class="no-print"><button type="button" class="btn btn-secondary" onclick="print()">Print or save as PDF</button> <a class="btn btn-secondary" href="?<?= e(http_build_query($here + ['export' => 'csv'])) ?>">Download every line</a></div></div>
<div class="inc-pick"><nav class="ws-chips" aria-label="Which days"><?php foreach ($spans as $k => [$label]): ?><a href="?span=<?= $k ?>"<?= $span === $k ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav>
<form method="get"><label>From<input class="form-control" type="date" name="from" value="<?= e($from) ?>" max="<?= $today ?>"></label><label>To<input class="form-control" type="date" name="to" value="<?= e($to) ?>" max="<?= $today ?>"></label><button class="btn btn-secondary">Show these days</button></form></div>
<dl class="vw-figures"><div><dt>Fees and services</dt><dd><?= formatMWK($fee['earned']) ?></dd><p>Uthenga’s to keep</p></div><div><dt>Own sales</dt><dd><?= formatMWK($own['earned']) ?></dd><p>Before stock, drivers and riders</p></div><div><dt>Tax held</dt><dd><?= formatMWK($in['tax']) ?></dd><p>Not income. It goes to the tax office</p></div><div><dt>Businesses still owe</dt><dd><?= formatMWK($unpaid) ?></dd><p><?php if ($unpaid > 0 && adminHasPermission('settlements.review')): ?><a href="<?= BASE_URL ?>admin/finance/settlements.php">See who</a>, as of today<?php else: ?>For boosts, posters and refunds, as of today<?php endif; ?></p></div></dl>
<section><h2>Fees and services</h2><?php $table('fee', 'Was paid', 'Uthenga earned'); ?><p class="text-muted">Boosts and posters count on the day they were charged. They come off what we owe the business, so part of it may still be owed to us.</p></section>
<section><h2>Uthenga’s own sales</h2><?php $table('own', 'Customers paid', 'Taken in'); ?><p class="text-muted">This is money taken in, not profit. What the stock, the drivers and the riders cost is not recorded here, so take it off before you count it as earned.</p></section>
<?php if ($chart): ?><section><h2>Month by month</h2>
<?php if (count($chart) > 1): ?><figure class="inc-chart"><figcaption>Fees and services, in kwacha</figcaption><div role="img" aria-label="Fees and services for each month. The same figures are in the table below."><?php foreach ($chart as $m => $r): ?><div class="inc-bar" tabindex="0"><span class="inc-tip"><strong><?= date('F Y', strtotime($m . '-01')) ?></strong><?= formatMWK($r['fee']) ?></span><b><?= $r['fee'] == $top || $m === array_key_last($chart) ? $short($r['fee']) : '' ?></b><i style="height:calc((100% - 3.4rem) * <?= round(max(0, $r['fee']) / $top, 3) ?>)"></i><small><?= date('M', strtotime($m . '-01')) ?></small></div><?php endforeach; ?></div></figure><?php endif; ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Month</th><th class="num">Fees and services</th><th class="num">Own sales</th><th class="num">Tax held</th><th>Most came from</th></tr></thead><tbody><?php foreach (array_slice($months, 0, 24, true) as $m => $r): arsort($r['streams']); $best = array_key_first(array_filter($r['streams'], static fn(string $k): bool => UTHENGA_STREAMS[$k][1] === 'fee', ARRAY_FILTER_USE_KEY)); ?><tr><td><?= date('F Y', strtotime($m . '-01')) ?></td><td class="num"><?= formatMWK($r['fee']) ?></td><td class="num"><?= formatMWK($r['own']) ?></td><td class="num"><?= formatMWK($r['tax']) ?></td><td><?= $best && $r['streams'][$best] > 0 ? UTHENGA_STREAMS[$best][0] : 'No fees' ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<section><h2>By business</h2><?php if (!$in['vendors']): ?><p class="cx-none">No business has earned Uthenga anything in these days.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th class="num">How many</th><th class="num">From its sales</th><th class="num">Boosts and posters</th><th class="num">Uthenga earned</th></tr></thead><tbody><?php foreach (array_slice($in['vendors'], 0, 50, true) as $id => $r): ?><tr><td><strong><?= e($name((string) $id)) ?></strong></td><td class="num"><?= number_format($r['n']) ?></td><td class="num"><?= formatMWK($r['sales']) ?></td><td class="num"><?= formatMWK($r['services']) ?></td><td class="num"><strong><?= formatMWK($r['earned']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require_once __DIR__ . '/includes/admin_footer.php';
