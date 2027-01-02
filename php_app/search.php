<?php
/** Search everything on the marketplace at once. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/shop_helpers.php';

$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$sections = [];
if ($query !== '') {
    $sections = array_filter([
        'Events' => uthenga_open_first(array_filter(marketplace_fetch_events($query, 24, false), static fn(array $i): bool => substr((string) ((json_decode((string) $i['meta'], true) ?: [])['date'] ?? '9'), 0, 10) >= date('Y-m-d'))),
        'Stays' => uthenga_open_first(marketplace_fetch_properties($query, 24, false)),
        'Transport' => marketplace_fetch_transport_routes($query, 24, false),
        'Tours' => uthenga_open_first(marketplace_fetch_tours($query, 24, false)),
        'Drinks' => array_map(static fn(array $p): array => ['detail_url' => BASE_URL . 'shop.php?product=' . rawurlencode((string) $p['slug']), 'image' => uthenga_shop_product_image_urls($p)[0] ?? '', 'title' => $p['name'], 'location' => (string) $p['category_name'], 'price_label' => (int) $p['stock_quantity'] > 0 ? uthenga_shop_money((float) $p['price']) : 'Sold out'],
            array_slice(array_filter(uthenga_shop_products(['query' => $query]), static fn(array $p): bool => ($_SESSION['shop_adult'] ?? null) !== 0 || !uthenga_shop_has_alcohol([$p])), 0, 12)),
    ]);
}
$total = array_sum(array_map('count', $sections));
$pageTitle = $query !== '' ? 'Results for ' . $query : 'Search';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
?>
<section class="ut-section">
  <div class="ut-wrap">
    <h1 class="ut-title"><?= $query !== '' ? e($query) : 'Search Uthenga' ?></h1>
    <form class="ut-search" role="search">
      <label class="sr-only" for="q">Search</label>
      <input class="form-control" id="q" name="q" type="search" value="<?= e($query) ?>" placeholder="A place, an artist, a lodge, a drink">
      <button class="btn btn-primary" type="submit">Search</button>
    </form>
    <?php if ($query !== '' && !$total): ?>
      <p class="ut-empty">Nothing matches "<?= e($query) ?>" yet. Try a nearby town, or browse <a href="<?= BASE_URL ?>events.php">events</a>, <a href="<?= BASE_URL ?>hotels.php">stays</a> and <a href="<?= BASE_URL ?>bus-tickets.php">buses</a>.</p>
    <?php endif; ?>
    <?php foreach ($sections as $label => $items): ?>
      <h2 class="ut-subhead"><?= e($label) ?></h2>
      <ul class="ut-results">
        <?php foreach ($items as $item): ?>
        <li><a href="<?= e($item['detail_url']) ?>"><img src="<?= e($item['image']) ?>" alt="" loading="lazy"><span><strong><?= e($item['title']) ?></strong><span><?= e($item['location']) ?></span></span><b><?= isset($item['listing_type']) && !uthenga_opens($item) ? uthenga_shut_words((string) $item['listing_type']) : e($item['price_label']) ?></b></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endforeach; ?>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
