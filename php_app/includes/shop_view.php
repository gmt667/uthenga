<?php
/** Pieces shared by the shop pages. */
require_once __DIR__ . '/shop_helpers.php';

/** A drawing of the pack with the drink's name on it, shown until a photo is uploaded. */
function ut_bottle(array $product): string
{
    $slug = (string) ($product['category_slug'] ?? '');
    $name = (string) ($product['name'] ?? '');
    $unit = strtolower((string) ($product['unit_label'] ?? ''));
    // The liquid's colour, so a shelf can be read at a glance.
    $colour = '#3d6f8f';
    foreach (['cherry|red bull|sweet red|cream soda' => '#9d1c3a', 'coca|cola' => '#5a1d14', 'passion' => '#c2560c', 'pineapple|gold|mango|orange|squash' => '#e08a0c',
        'cocopina|green|heineken|gordon|sprite' => '#2f7d4f', 'water|tonic|soda|vodka|ice' => '#58aee0', 'whisk|brandy|rum|amarula|jameson|walker' => '#7a4310', 'rose' => '#c8607a', 'gin' => '#3d6f8f'] as $words => $hex) {
        if (preg_match('/(' . $words . ')/i', $name)) { $colour = $hex; break; }
    }
    if ($colour === '#3d6f8f' && in_array($slug, ['beer', 'ciders-rtds'], true)) $colour = '#8a5a14';
    $pack = preg_match('/\b(5|10|18\.9|20)\s?l\b/', $unit) ? 'jug' : (str_contains($unit, 'can') ? 'can' : (str_contains($unit, 'carton') ? 'carton' : (str_contains($unit, 'pack') ? 'pack'
        : (['wine' => 'wine', 'spirits' => 'spirit', 'beer' => 'beer', 'ciders-rtds' => 'beer'][$slug] ?? 'plastic'))));
    [$body, $cap, $labelY] = match ($pack) {
        'wine' => ['M42 6h16v44c0 16 14 18 14 38v92a8 8 0 0 1-8 8H36a8 8 0 0 1-8-8V88c0-20 14-22 14-38z', 'M41 4h18v12H41z', 108],
        'spirit' => ['M41 14h18v26c0 8 19 12 19 28v112a8 8 0 0 1-8 8H30a8 8 0 0 1-8-8V68c0-16 19-20 19-28z', 'M39 4h22v14H39z', 96],
        'beer' => ['M43 14h14v46c0 14 13 18 13 36v84a8 8 0 0 1-8 8H38a8 8 0 0 1-8-8V96c0-18 13-22 13-36z', 'M41 8h18v9H41z', 108],
        'can' => ['M30 44c0-6 6-10 20-10s20 4 20 10v130c0 6-6 12-20 12s-20-6-20-12z', 'M34 34h32v8H34z', 84],
        'jug' => ['M41 40h18v8c16 3 25 12 25 26v108a8 8 0 0 1-8 8H24a8 8 0 0 1-8-8V74c0-14 9-23 25-26z', 'M39 30h22v12H39z', 104],
        'carton' => ['M24 46l12-24h28l12 24v136a6 6 0 0 1-6 6H30a6 6 0 0 1-6-6z', 'M36 14h28v9H36z', 90],
        'pack' => ['M14 70h72v112a6 6 0 0 1-6 6H20a6 6 0 0 1-6-6z', 'M32 56h36v14H32z', 100],
        default => ['M43 16h14v16c0 12 16 16 16 34 0 10-4 14-4 24s4 14 4 24v66a8 8 0 0 1-8 8H35a8 8 0 0 1-8-8v-66c0-10 4-14 4-24s-4-14-4-24c0-18 16-22 16-34z', 'M41 6h18v12H41z', 108],
    };
    // The name over up to three short lines, without the size.
    $words = preg_split('/\s+/', trim(preg_replace('/\b[\d.]+\s?(ml|l)\b|\b\d+ pack\b/i', '', $name)));
    $lines = [''];
    foreach ($words as $word) {
        $i = count($lines) - 1;
        if ($lines[$i] !== '' && mb_strlen($lines[$i] . ' ' . $word) > 9) $lines[] = $word; else $lines[$i] = trim($lines[$i] . ' ' . $word);
    }
    $lines = array_slice($lines, 0, 3);
    $text = '';
    foreach ($lines as $i => $line) {
        $long = mb_strlen($line) > 8 ? ' textLength="36" lengthAdjust="spacingAndGlyphs"' : '';
        $text .= '<text x="50" y="' . ($labelY + 16 + $i * 11) . '" text-anchor="middle" font-size="9" font-weight="700" fill="#06283d"' . $long . '>' . e($line) . '</text>';
    }
    return '<svg class="sh-bottle" viewBox="0 0 100 194" aria-hidden="true"><path d="' . $body . '" fill="' . $colour . '"/><path d="' . $cap . '" fill="#06283d"/>'
        . '<path d="M' . ($pack === 'pack' ? '22' : '29') . ' ' . $labelY . 'h' . ($pack === 'pack' ? '56' : '42') . 'v' . (12 + count($lines) * 11) . 'H' . ($pack === 'pack' ? '22' : '29') . 'z" fill="#fff"/>' . $text . '</svg>';
}

/** How many drinks are in the cart and what they come to. */
function uthenga_shop_cart_summary(): array
{
    $items = uthenga_shop_cart_items();
    $totals = uthenga_shop_order_totals($items);
    $count = array_sum(array_column($items, 'quantity'));
    return ['count' => $count, 'label' => $count . ($count === 1 ? ' drink' : ' drinks'), 'subtotal' => uthenga_shop_money((float) $totals['subtotal']),
        'delivery' => $totals['delivery_fee'] > 0 ? 'and ' . uthenga_shop_money((float) $totals['delivery_fee']) . ' delivery' : 'with free delivery'];
}

/** Add button that turns into a minus, number, plus control once the drink is in the cart. */
function ut_cart_control(array $p): void
{
    $in = (int) (uthenga_shop_cart_state()[(int) $p['id']]['quantity'] ?? 0);
    $max = (int) $p['stock_quantity'];
    $name = e($p['name']);
    ?><form class="sh-add" method="post" action="<?= BASE_URL ?>shop-cart.php" data-max="<?= $max ?>" data-in="<?= $in ?>"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="return_to" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>">
      <button class="btn btn-secondary btn-sm sh-add__first" name="quantity" value="1"<?= $in ? ' hidden' : '' ?>><span>Add<span class="sr-only"> <?= $name ?></span> to cart</span></button>
      <span class="sh-step"<?= $in ? '' : ' hidden' ?>><button name="quantity" value="<?= max(0, $in - 1) ?>" data-step="-1" aria-label="One less <?= $name ?>">&minus;</button><input type="number" inputmode="numeric" min="0" max="<?= $max ?>" value="<?= max(1, $in) ?>" aria-label="How many <?= $name ?>"><button name="quantity" value="<?= min($max, $in + 1) ?>" data-step="1" aria-label="One more <?= $name ?>">+</button></span>
      <span class="sh-add__say" role="status"></span></form><?php
}

function ut_product(array $p): void
{
    $photo = uthenga_shop_product_image_urls($p, false)[0] ?? '';
    $left = (int) $p['stock_quantity'];
    $was = (float) ($p['compare_at_price'] ?? 0);
    ?>
    <li class="sh-item">
      <a href="<?= BASE_URL ?>shop.php?product=<?= rawurlencode((string) $p['slug']) ?>">
        <span class="sh-stand"><?= ut_bottle($p) ?><?php if ($photo !== ''): ?><img src="<?= e($photo) ?>" alt="" loading="lazy" onload="this.previousElementSibling.remove()" onerror="this.remove()"><?php endif; ?></span>
        <strong><?= e($p['name']) ?></strong>
      </a>
      <p><b><?= uthenga_shop_money((float) $p['price']) ?></b><?php if (uthenga_usd_rate() > 0): ?> <small class="sh-usd"><?= uthenga_usd(uthenga_usd_from_mwk((float) $p['price'])) ?></small><?php endif; ?><?php if ($was > (float) $p['price']): ?> <s><?= uthenga_shop_money($was) ?></s><?php endif; ?></p>
      <?php if ($left <= 0): ?><p class="cx-none">Sold out</p>
      <?php else: ?><?php ut_cart_control($p); ?><?php endif; ?>
    </li>
    <?php
}
