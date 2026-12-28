<?php
/** Uthenga's own drinks shop. No other business sells here. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/shop_view.php';

$settings = uthenga_shop_settings();
// Asked once per visit. The order itself checks age again, with ID at the door.
if (isset($_POST['adult']) && validateCsrf()) {
    $_SESSION['shop_adult'] = $_POST['adult'] === 'yes' ? 1 : 0;
    redirect((string) uthenga_safe_redirect_url((string) ($_SERVER['REQUEST_URI'] ?? ''), BASE_URL . 'shop.php'));
}
$adult = $_SESSION['shop_adult'] ?? null;
$slug = trim((string) ($_GET['product'] ?? ''));
$query = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$categories = uthenga_shop_category_tree();
$categoryId = 0;
foreach ($categories as $c) if ($category !== '' && ($c['slug'] === $category || (string) $c['id'] === $category)) { $categoryId = (int) $c['id']; $category = $c['slug']; }
// Someone under 18 can still buy water, juice and soft drinks.
$allowed = static fn(array $p): bool => $adult !== 0 || !uthenga_shop_has_alcohol([$p]);

$product = $slug !== '' ? uthenga_shop_product_by_slug($slug) : null;
if ($product && !$allowed($product)) $product = null;
$products = array_values(array_filter(uthenga_shop_products(['query' => $query, 'category_id' => $categoryId ?: null, 'sort' => (string) ($_GET['sort'] ?? 'featured')]), $allowed));
$shelves = [];
foreach ($products as $p) $shelves[$p['category_slug'] ?: 'other'][] = $p;
$cart = uthenga_shop_cart_items();
$flash = $_SESSION['shop_flash'] ?? [];
unset($_SESSION['shop_flash']);
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';

$pageTitle = $product ? $product['name'] : 'Drinks shop';
$activeNav = 'shop';
$pageStyles = ['assets/css/workspace.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="ut-lead sh-lead"><div class="ut-wrap">
  <div class="ut-lead__top"><h1>Drinks, brought to your door</h1><a href="<?= BASE_URL ?>shop-orders.php">Cart<?= $cart ? ' (' . array_sum(array_column($cart, 'quantity')) . ')' : '' ?></a></div>
  <p>Beer, wine, spirits and soft drinks from Uthenga. Delivery is <?= uthenga_shop_money((float) $settings['delivery_fee_mwk']) ?><?= (float) $settings['free_delivery_threshold_mwk'] > 0 ? ', and free over ' . uthenga_shop_money((float) $settings['free_delivery_threshold_mwk']) : '' ?>.</p>
  <form class="ut-search" method="get"><label class="sr-only" for="sh-q">Search the shop</label><input class="form-control" id="sh-q" type="search" name="q" value="<?= e($query) ?>" placeholder="What are you drinking?"><button class="btn btn-primary">Search</button></form>
</div></section>
<div class="ut-wrap sh">
  <?php if (!empty($flash['message']) || !empty($flash['error'])): ?><div class="alert alert-<?= !empty($flash['error']) ? 'error' : 'success' ?>" role="status"><?= e($flash['error'] ?: $flash['message']) ?> <a href="<?= BASE_URL ?>shop-orders.php">See cart</a></div><?php endif; ?>

  <?php if ($slug !== ''): ?>
    <p><a href="<?= BASE_URL ?>shop.php">All drinks</a></p>
    <?php if (!$product): ?><p class="ut-empty">We do not have that one.</p>
    <?php else: $photo = uthenga_shop_product_image_urls($product)[0] ?? ''; $left = (int) $product['stock_quantity']; ?>
      <div class="sh-one">
        <div class="sh-stand"><?= ut_bottle($product) ?><?php if ($photo !== ''): ?><img src="<?= e($photo) ?>" alt="<?= e($product['name']) ?>" onload="this.previousElementSibling.remove()" onerror="this.remove()"><?php endif; ?></div>
        <div>
          <h2><?= e($product['name']) ?></h2>
          <p class="py-total"><?= uthenga_shop_money((float) $product['price']) ?></p>
          <p><?= e((string) ($product['description'] ?: $product['short_description'])) ?></p>
          <p class="cx-none"><?= e((string) $product['unit_label']) ?>. <?= $left <= 0 ? 'Sold out.' : ($left <= (int) $product['low_stock_threshold'] ? "Only $left left." : 'In stock.') ?><?= uthenga_shop_has_alcohol([$product]) ? ' For people aged 18 or over.' : '' ?></p>
          <?php if ($left > 0): ?><form class="sh-buy" method="post" action="<?= BASE_URL ?>shop-cart.php"><?= $csrf ?><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="return_to" value="<?= e((string) $_SERVER['REQUEST_URI']) ?>">
            <label class="form-label" for="sh-n">How many</label><input class="form-control" id="sh-n" type="number" name="quantity" min="1" max="<?= $left ?>" value="1"><button class="btn btn-primary">Add to cart</button></form><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <nav class="sh-cats" aria-label="Kinds of drink"><a href="<?= BASE_URL ?>shop.php"<?= $category === '' ? ' aria-current="page"' : '' ?>>Everything</a><?php foreach ($categories as $c): if ($adult === 0 && uthenga_shop_has_alcohol([['category_slug' => $c['slug']]])) continue; ?><a href="<?= BASE_URL ?>shop.php?category=<?= e($c['slug']) ?>"<?= $category === $c['slug'] ? ' aria-current="page"' : '' ?>><?= e($c['name']) ?></a><?php endforeach; ?></nav>
    <?php if (!$products): ?><p class="ut-empty">Nothing here right now. <a href="<?= BASE_URL ?>shop.php">See everything we have</a>.</p><?php endif; ?>
    <?php foreach ($categories as $c): if (empty($shelves[$c['slug']])) continue; ?>
      <section class="sh-shelf"><h2><?= e($c['name']) ?></h2><ul><?php foreach ($shelves[$c['slug']] as $p) ut_product($p); ?></ul></section>
    <?php endforeach; ?>
    <?php if (!empty($shelves['other'])): ?><section class="sh-shelf"><h2>More</h2><ul><?php foreach ($shelves['other'] as $p) ut_product($p); ?></ul></section><?php endif; ?>
  <?php endif; ?>
</div>
<?php if ($adult === null): ?>
<dialog class="ws-dialog sh-age" id="age" aria-labelledby="age-title"><form method="post"><?= $csrf ?><h2 id="age-title">Are you 18 or older?</h2><p>We sell alcohol, and our riders check ID. Under 18s can still order water, juice and soft drinks.</p><div><button class="btn btn-secondary" name="adult" value="no">I am under 18</button><button class="btn btn-primary" name="adult" value="yes">I am 18 or older</button></div></form></dialog>
<script>(function () { var d = document.getElementById('age'); d.addEventListener('cancel', function (e) { e.preventDefault(); }); d.showModal(); })();</script>
<?php endif;
require __DIR__ . '/includes/footer.php';
