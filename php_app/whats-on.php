<?php
/** One event, match or coach that is sold somewhere else. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/whats_on.php';

$w = uthenga_table_exists('uthenga_whats_on') ? dbQueryOne('SELECT * FROM uthenga_whats_on WHERE id = ? AND is_active = 1', [trim((string) ($_GET['id'] ?? ''))]) : null;
if (!$w) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$name = uthenga_whats_on_title($w);
$over = $w['starts_on'] && $w['starts_on'] < uthenga_malawi('Y-m-d');
$bus = $w['kind'] === 'bus';
$safe = static fn(?string $url): string => preg_match('~^https?://~i', (string) $url) ? (string) $url : '';
$more = array_slice(array_filter(uthenga_whats_on(['dated' => !$bus]), static fn(array $o): bool => $o['id'] !== $w['id'] && $o['kind'] === $w['kind']), 0, 4);
$town = uthenga_town($w['city'] . ' ' . $w['venue']);
$pageTitle = $name;
$activeNav = $bus ? 'transport' : 'events';
$pageStyles = ['assets/css/home.css'];
require __DIR__ . '/includes/header.php';
?>
<div class="ut-wrap wo">
  <div class="wo__poster"><?= $w['image_url'] ? '<img src="' . e(uthenga_shop_asset_url((string) $w['image_url'])) . '" alt="">' : ut_poster($w) ?></div>
  <div>
    <h1><?= e($name) ?></h1>
    <?php if ($over): ?><div class="alert alert-info">This has finished.</div><?php endif; ?>
    <?php if ($w['about']): ?><p class="wo__about"><?= e($w['about']) ?></p><?php endif; ?>
    <dl>
      <?php if ($w['starts_on']): ?><dt>When</dt><dd><?= date('l j F Y', strtotime($w['starts_on'])) ?><?= $w['starts_at'] ? ', ' . substr($w['starts_at'], 0, 5) : '' ?></dd><?php endif; ?>
      <dt>Where</dt><dd><?= e($bus ? $w['venue'] : implode(', ', array_filter([$w['venue'], stripos($w['venue'], $w['city']) === false ? $w['city'] : '']))) ?></dd>
      <?php if ($w['prices']): ?><dt>Tickets</dt><dd><?= e($w['prices']) ?></dd><?php endif; ?>
    </dl>
    <?php if (!$over): ?><p class="wo__do">
      <?php if ($safe($w['seller_url'])): ?><a class="btn btn-primary btn-lg" href="<?= e($w['seller_url']) ?>" target="_blank" rel="noopener">Buy on <?= e($w['seller'] ?: 'the seller\'s site') ?></a>
      <?php elseif ($w['phone']): ?><a class="btn btn-primary btn-lg" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $w['phone'])) ?>">Call <?= e($w['phone']) ?></a>
      <?php elseif ($safe($w['source_url'])): ?><a class="btn btn-primary btn-lg" href="<?= e($w['source_url']) ?>" target="_blank" rel="noopener">See it on <?= e($w['source'] ?: 'their site') ?></a><?php endif; ?></p><?php endif; ?>
    <p class="wo__note"><?= $bus ? 'You cannot book this coach on Uthenga yet.' : 'Uthenga does not sell tickets for this.' ?> We list it so you know what is on.<?php if ($safe($w['source_url'])): ?> Details from <a href="<?= e($w['source_url']) ?>" target="_blank" rel="noopener"><?= e($w['source'] ?: 'the organiser') ?></a>, read on <?= date('j F Y', strtotime($w['updated_at'])) ?>. Check there before you travel.<?php endif; ?></p>
    <?php if ($town !== '' && !$bus && !$over): ?><p>Coming from another town? <a href="<?= BASE_URL ?>bus-tickets.php?to=<?= rawurlencode($town) ?>">Buses to <?= e($town) ?></a> and <a href="<?= BASE_URL ?>hotels.php?location=<?= rawurlencode($town) ?>">places to stay</a>.</p><?php endif; ?>
    <p>Is this yours? <a href="<?= BASE_URL . (isLoggedIn() && hasRole(VENDOR_ROLES) ? 'vendor/portal.php' : 'vendor/register.php') ?>">Sell your tickets on Uthenga</a>, with seats counted live and tickets scanned at the gate.</p>
  </div>
</div>
<?php if ($more): ?><section class="ut-section"><div class="ut-wrap"><h2><?= $bus ? 'Other coaches' : ($w['kind'] === 'football' ? 'More matches' : 'More like this') ?></h2><ul class="wo-more"><?php foreach ($more as $o): ?><li><a href="<?= e(uthenga_whats_on_url($o)) ?>" aria-label="<?= e(uthenga_whats_on_title($o)) ?>"><?= ut_poster($o) ?></a></li><?php endforeach; ?></ul></div></section><?php endif;
require __DIR__ . '/includes/footer.php';
