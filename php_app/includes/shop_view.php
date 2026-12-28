<?php
/** Pieces shared by the shop pages. */
require_once __DIR__ . '/shop_helpers.php';

/** A plain bottle in the product's own colour, for when a photo is missing or fails to load. */
function ut_bottle(array $product): string
{
    $slug = (string) ($product['category_slug'] ?? '');
    $hues = ['wine' => '#6d1a36', 'beer' => '#8a5a14', 'spirits' => '#3d6f8f', 'soft-drinks' => '#c4181f', 'water' => '#58aee0', 'juice' => '#ef8a17', 'energy-drinks' => '#2f7d4f', 'ciders-rtds' => '#b63a63'];
    $colour = $hues[$slug] ?? '#3d6f8f';
    $shape = match ($slug) {
        'wine' => 'M42 6h16v44c0 16 14 18 14 38v92a8 8 0 0 1-8 8H36a8 8 0 0 1-8-8V88c0-20 14-22 14-38z',
        'spirits' => 'M41 6h18v34c0 8 17 12 17 28v112a8 8 0 0 1-8 8H32a8 8 0 0 1-8-8V68c0-16 17-20 17-28z',
        'beer', 'ciders-rtds' => 'M43 14h14v46c0 14 13 18 13 36v84a8 8 0 0 1-8 8H38a8 8 0 0 1-8-8V96c0-18 13-22 13-36z',
        default => 'M43 10h14v20c0 12 16 16 16 34 0 10-4 14-4 24s4 14 4 24v68a8 8 0 0 1-8 8H35a8 8 0 0 1-8-8v-68c0-10 4-14 4-24s-4-14-4-24c0-18 16-22 16-34z',
    };
    return '<svg class="sh-bottle" viewBox="0 0 100 194" aria-hidden="true"><path d="' . $shape . '" fill="' . $colour . '"/><path d="M41 4h18v12H41z" fill="#06283d"/><path d="M29 108h42v48H29z" fill="#fff"/><path d="M29 118h42v6H29z" fill="' . $colour . '"/><path d="M36 74v104" stroke="#fff" stroke-width="5" stroke-linecap="round" opacity=".28"/></svg>';
}

function ut_product(array $p): void
{
    $photo = uthenga_shop_product_image_urls($p)[0] ?? '';
    $left = (int) $p['stock_quantity'];
    $was = (float) ($p['compare_at_price'] ?? 0);
    ?>
    <li class="sh-item">
      <a href="<?= BASE_URL ?>shop.php?product=<?= rawurlencode((string) $p['slug']) ?>">
        <span class="sh-stand"><?= ut_bottle($p) ?><?php if ($photo !== ''): ?><img src="<?= e($photo) ?>" alt="" loading="lazy" onload="this.previousElementSibling.remove()" onerror="this.remove()"><?php endif; ?></span>
        <strong><?= e($p['name']) ?></strong>
      </a>
      <p><b><?= uthenga_shop_money((float) $p['price']) ?></b><?php if ($was > (float) $p['price']): ?> <s><?= uthenga_shop_money($was) ?></s><?php endif; ?></p>
      <?php if ($left <= 0): ?><p class="cx-none">Sold out</p>
      <?php else: ?><form method="post" action="<?= BASE_URL ?>shop-cart.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="return_to" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>"><button class="btn btn-secondary btn-sm">Add<span class="sr-only"> <?= e($p['name']) ?></span> to cart</button></form><?php endif; ?>
    </li>
    <?php
}
