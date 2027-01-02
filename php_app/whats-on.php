<?php
/** One event, match or coach that Uthenga lists but does not sell. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/whats_on.php';
require_once __DIR__ . '/includes/coaches.php';

$w = uthenga_table_exists('uthenga_whats_on') ? dbQueryOne('SELECT * FROM uthenga_whats_on WHERE id = ? AND is_active = 1', [trim((string) ($_GET['id'] ?? ''))]) : null;
if (!$w) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$name = uthenga_whats_on_title($w);
$over = $w['starts_on'] && ($w['ends_on'] ?? null ?: $w['starts_on']) < uthenga_malawi('Y-m-d');
$bus = $w['kind'] === 'bus';
$more = array_slice(array_filter(uthenga_whats_on(['dated' => !$bus]), static fn(array $o): bool => $o['id'] !== $w['id'] && $o['kind'] === $w['kind']), 0, 4);
$town = uthenga_town($w['city'] . ' ' . $w['venue']);
$sides = $w['versus'] ? array_filter(['home' => uthenga_team_named((string) $w['title']), 'away' => uthenga_team_named((string) $w['versus'])]) : [];
$fares = $offices = [];
if ($bus) {
    foreach (uthenga_coach_fares('', '', (string) $w['id']) as $f) $fares[$f['town_from']][] = $f;
    $order = array_flip(array_map('trim', explode(',', (string) $w['venue'])));
    uksort($fares, static fn(string $a, string $b): int => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
    if (uthenga_table_exists('uthenga_coach_offices')) $offices = dbQuery('SELECT * FROM uthenga_coach_offices WHERE coach_id = ? ORDER BY id', [$w['id']]);
}
$child = $fares && array_filter(array_merge(...array_values($fares)), static fn(array $f): bool => $f['child'] !== null);
$tel = static fn(string $n): string => '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $n)) . '">' . e($n) . '</a>';
require_once __DIR__ . '/includes/share_card.php';
$share = uthenga_share_for('on', (string) $w['id']);
$pageTitle = $name;
$activeNav = $bus ? 'transport' : 'events';
$pageStyles = ['assets/css/home.css', 'assets/css/video.css'];
require_once __DIR__ . '/includes/videos.php';
if ($film = ut_videos([(string) $w['id']])[$w['id']] ?? null) $pageFooterScripts = ['assets/js/video.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="ut-wrap wo">
  <div class="wo__poster"><?= $w['image_url'] ? '<img src="' . e(uthenga_shop_asset_url((string) $w['image_url'])) . '" alt="' . e($name) . '">' : ut_poster($w) ?><?php $second = preg_replace('~\.(\w+)$~', '-2.$1', (string) $w['image_url']); if ($w['image_url'] && str_starts_with($second, 'assets/images/posters/') && is_file(__DIR__ . '/' . $second)): ?><img src="<?= e(BASE_URL . $second) ?>" alt="Another poster for <?= e($name) ?>" loading="lazy" style="margin-top:1rem"><?php endif; ?></div>
  <div>
    <h1><?= e($name) ?></h1>
    <?php if (count($sides) === 2) echo ut_match($sides); ?>
    <?php if ($over): ?><div class="alert alert-info">This has finished.</div><?php endif; ?>
    <?php if ($w['about']): ?><p class="wo__about"><?= e($w['about']) ?></p><?php endif; ?>
    <?php if ($film): ?><div class="wo__film"><?= ut_video_box($film, $name) ?></div><?php endif; ?>
    <dl>
      <?php if ($w['starts_on']): ?><dt>When</dt><dd><?= uthenga_days_say($w['starts_on'], $w['ends_on'] ?? null, true) ?><?= $w['starts_at'] ? ', ' . substr($w['starts_at'], 0, 5) : '' ?></dd><?php endif; ?>
      <dt><?= $bus ? 'Towns' : 'Where' ?></dt><dd><?= e($bus ? $w['venue'] : implode(', ', array_filter([$w['venue'], stripos($w['venue'], $w['city']) === false ? $w['city'] : '']))) ?></dd>
      <?php if ($w['prices']): ?><dt>Tickets</dt><dd><?= e($w['prices']) ?></dd><?php endif; ?>
    </dl>
    <?php if (!$over && $w['phone']): ?><p class="wo__do"><a class="btn btn-primary btn-lg" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $w['phone'])) ?>">Call <?= e($w['phone']) ?></a></p><?php endif; ?>
    <?php if (!$over): ?><p class="wo__note"><?= $bus ? 'You book this coach by phone. Fares can change, so check when you call.' : 'Tickets for this are not sold on Uthenga. We list it so you know what is on.' ?></p><?php endif; ?>
    <?php if ($town !== '' && !$bus && !$over): ?><p>Coming from another town? <a href="<?= BASE_URL ?>bus-tickets.php?to=<?= rawurlencode($town) ?>">Buses to <?= e($town) ?></a> and <a href="<?= BASE_URL ?>hotels.php?location=<?= rawurlencode($town) ?>">places to stay</a>.</p><?php endif; ?>
    <p>Is this yours? <a href="<?= BASE_URL . (isLoggedIn() && hasRole(VENDOR_ROLES) ? 'vendor/portal.php' : 'vendor/register.php') ?>">Sell your tickets on Uthenga</a>, with seats counted live and tickets scanned at the gate.</p>
    <p><a href="<?= BASE_URL ?>report.php?id=<?= rawurlencode((string) $w['id']) ?>" rel="nofollow">Report this</a></p>
  </div>
</div>
<?php if ($fares): ?><section class="ut-section fa"><div class="ut-wrap"><h2>Fares and times</h2>
  <div class="fa__from" role="group" aria-label="Leaving from"><span>From</span><?php foreach (array_keys($fares) as $n => $from): ?><button type="button" data-from="<?= e($from) ?>" aria-pressed="<?= $n ? 'false' : 'true' ?>"><?= e($from) ?></button><?php endforeach; ?></div>
  <?php foreach ($fares as $from => $rows): ?><table class="fa__table" data-town="<?= e($from) ?>"><caption>From <?= e($from) ?></caption><thead><tr><th>To</th><th>Leaves</th><th class="num">Adult</th><?php if ($child): ?><th class="num">Child</th><th class="num">Adult return</th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($rows as $f): $leaves = uthenga_coach_leaves($f['coach_id'], $from, $f['town_to']); ?><tr><th scope="row"><?= e($f['town_to']) ?></th><td><?= $leaves ? e($leaves) : 'Ask' ?></td><td class="num"><?= formatMWK((float) $f['fare']) ?></td><?php if ($child): ?><td class="num"><?= $f['child'] !== null ? formatMWK((float) $f['child']) : '' ?></td><td class="num"><?= $f['fare_return'] !== null ? formatMWK((float) $f['fare_return']) : '' ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table><?php endforeach; ?>
  <?php if ($offices): ?><h2>Where to get on</h2><ul class="fa__offices"><?php foreach ($offices as $o): ?><li><strong><?= e($o['town']) ?></strong><span><?= e($o['place']) ?></span><?= $o['phone'] ? $tel($o['phone']) : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
</div></section>
<script>
(function () {
  var tables = document.querySelectorAll('.fa__table'), picks = document.querySelectorAll('.fa__from button');
  function show(town) { tables.forEach(function (t) { t.hidden = t.dataset.town !== town; }); picks.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.from === town)); }); }
  picks.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.from); }); });
  show(picks[0].dataset.from);
})();
</script><?php endif; ?>
<?php if ($more): ?><section class="ut-section"><div class="ut-wrap"><h2><?= $bus ? 'Other coaches' : ($w['kind'] === 'football' ? 'More matches' : 'More like this') ?></h2><ul class="wo-more"><?php foreach ($more as $o): ?><li><a href="<?= e(uthenga_whats_on_url($o)) ?>" aria-label="<?= e(uthenga_whats_on_title($o)) ?>"><?= $o['image_url'] && !$bus ? '<img src="' . e(uthenga_shop_asset_url((string) $o['image_url'])) . '" alt="" loading="lazy">' : ut_poster($o) ?></a></li><?php endforeach; ?></ul></div></section><?php endif;
require __DIR__ . '/includes/footer.php';
