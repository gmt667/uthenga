<?php
/** Shown where nothing can be booked: what can be, of the same kind, or the nearest thing. */
$others = array_slice(uthenga_open_first(array_values(array_filter($kind === 'tour' ? marketplace_fetch_tours('', 0, false) : ($kind === 'event' ? marketplace_fetch_events('', 0, false) : marketplace_fetch_properties('', 0, false)),
    static fn(array $o): bool => $o['id'] !== $id && ($kind !== 'event' || substr((string) ((json_decode((string) $o['meta'], true) ?: [])['date'] ?? ''), 0, 10) >= date('Y-m-d')))), true), 0, 3);
if ($others): ?>
  <h3 class="ld-else">You can book these now</h3>
  <ul class="ld-others"><?php foreach ($others as $o): $p = uthenga_from_price($o); ?><li><a href="<?= BASE_URL . e($o['detail_url']) ?>"><strong><?= e($o['title']) ?></strong><span><?= e($o['location']) ?></span><b><?= $p > 0 ? formatMWK($p) : 'Free' ?></b></a></li><?php endforeach; ?></ul>
<?php else: ?>
  <p>Meanwhile you can <a href="<?= BASE_URL ?>hotels.php">book a room</a>, <a href="<?= BASE_URL ?>events.php">get tickets for an event</a> or <a href="<?= BASE_URL ?>ai/chat.php">ask Uthenga AI</a>.</p>
<?php endif;
