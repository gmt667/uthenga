<?php
/**
 * Shared helpers for the Shop module.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/auth_check.php';

if (!function_exists('uthenga_shop_defaults')) {
    function uthenga_shop_defaults(): array {
        return [
            'delivery_fee_mwk' => 1500,
            'free_delivery_threshold_mwk' => 25000,
            'tax_rate_percent' => 0,
            'order_hold_minutes' => 15,
            'cod_enabled' => 1,
            'bank_transfer_enabled' => 1,
            'tnm_mpamba_enabled' => 1,
            'airtel_money_enabled' => 1,
            'paychangu_enabled' => 0,
            'shop_name' => 'Uthenga Drinks Shop',
            'shop_tagline' => 'Malawi beers, spirits, soft drinks, and chilled imports',
        ];
    }
}

if (!function_exists('uthenga_shop_settings')) {
    function uthenga_shop_settings(): array {
        $settings = uthenga_shop_defaults();
        if (!uthenga_table_exists('shop_settings')) {
            return $settings;
        }

        try {
            $rows = dbQuery('SELECT setting_key, setting_value, value_type FROM shop_settings');
            foreach ($rows as $row) {
                $key = (string) ($row['setting_key'] ?? '');
                if ($key === '' || !array_key_exists($key, $settings)) {
                    continue;
                }

                $value = (string) ($row['setting_value'] ?? '');
                $type = (string) ($row['value_type'] ?? 'string');
                if ($type === 'number') {
                    $settings[$key] = (float) $value;
                } elseif ($type === 'boolean') {
                    $settings[$key] = in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) ? 1 : 0;
                } else {
                    $settings[$key] = $value;
                }
            }
        } catch (Throwable $e) {
            // Fall back to defaults.
        }

        return $settings;
    }
}

if (!function_exists('uthenga_shop_money')) {
    function uthenga_shop_money(float $amount): string {
        return formatMWK($amount);
    }
}

if (!function_exists('uthenga_shop_asset_url')) {
    function uthenga_shop_asset_url(string $path): string {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }

        return BASE_URL . ltrim($path, '/');
    }
}

if (!function_exists('uthenga_shop_default_image_for_product')) {
    function uthenga_shop_default_image_for_product(array $product): string {
        $category = strtolower(trim((string) ($product['category_name'] ?? '')));
        $name = strtolower(trim((string) ($product['name'] ?? '')));
        $haystack = $category . ' ' . $name;

        if (str_contains($haystack, 'spirits') || str_contains($haystack, 'gin') || str_contains($haystack, 'vodka') || str_contains($haystack, 'whisky') || str_contains($haystack, 'rum') || str_contains($haystack, 'brandy')) {
            return uthenga_shop_asset_url('assets/images/shop/spirits-bottles.png');
        }

        if (str_contains($haystack, 'beer') || str_contains($haystack, 'lager') || str_contains($haystack, 'stout') || str_contains($haystack, 'ale') || str_contains($haystack, 'kuche kuche') || str_contains($haystack, 'carlsberg')) {
            return uthenga_shop_asset_url('assets/images/shop/beer-assortment.png');
        }

        if (str_contains($haystack, 'soft drink') || str_contains($haystack, 'soda') || str_contains($haystack, 'juice') || str_contains($haystack, 'energy') || str_contains($haystack, 'cola') || str_contains($haystack, 'sprite') || str_contains($haystack, 'fanta') || str_contains($haystack, 'sobo')) {
            return uthenga_shop_asset_url('assets/images/shop/soft-drinks.png');
        }

        if (str_contains($haystack, 'water')) {
            return uthenga_shop_asset_url('assets/images/shop/water-juice.png');
        }

        return uthenga_shop_asset_url('assets/images/shop/beer-assortment.png');
    }
}

if (!function_exists('uthenga_shop_default_categories')) {
    function uthenga_shop_default_categories(): array {
        return [
            ['id' => 1, 'name' => 'Wine', 'slug' => 'wine', 'description' => 'Red, white, sparkling, and special occasion wines.', 'sort_order' => 10, 'is_active' => 1],
            ['id' => 2, 'name' => 'Beer', 'slug' => 'beer', 'description' => 'Lagers, stout, and seasonal beers.', 'sort_order' => 20, 'is_active' => 1],
            ['id' => 3, 'name' => 'Spirits', 'slug' => 'spirits', 'description' => 'Whisky, gin, vodka, rum, and more.', 'sort_order' => 30, 'is_active' => 1],
            ['id' => 4, 'name' => 'Soft Drinks', 'slug' => 'soft-drinks', 'description' => 'Sodas and fizzy refreshments.', 'sort_order' => 40, 'is_active' => 1],
            ['id' => 5, 'name' => 'Water', 'slug' => 'water', 'description' => 'Still and sparkling bottled water.', 'sort_order' => 50, 'is_active' => 1],
            ['id' => 6, 'name' => 'Juice', 'slug' => 'juice', 'description' => 'Fruit juices and nectar drinks.', 'sort_order' => 60, 'is_active' => 1],
            ['id' => 7, 'name' => 'Energy Drinks', 'slug' => 'energy-drinks', 'description' => 'Performance and focus beverages.', 'sort_order' => 70, 'is_active' => 1],
            ['id' => 8, 'name' => 'Ciders & RTDs', 'slug' => 'ciders-rtds', 'description' => 'Ready-to-drink ciders, sparkling cocktails, and aperitifs.', 'sort_order' => 80, 'is_active' => 1],
        ];
    }
}

if (!function_exists('uthenga_shop_default_catalog')) {
    function uthenga_shop_default_catalog(): array {
        $base = [
            [
                'id' => 101,
                'category_id' => 2,
                'sku' => 'BEER-GL-6',
                'name' => 'Great Lakes Lager 6 Pack',
                'slug' => 'great-lakes-lager-6-pack',
                'short_description' => 'A chilled six-pack lager for gatherings.',
                'description' => 'A crisp, easy-drinking lager made for casual nights, celebrations, and restocks.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '6 pack',
                'price' => 10900,
                'compare_at_price' => 11900,
                'stock_quantity' => 48,
                'low_stock_threshold' => 12,
                'primary_image_url' => 'assets/images/shop/beer-assortment.png',
                'secondary_image_url' => 'https://malawiplus.com/wp-content/uploads/2021/07/Linga5.jpg',
                'is_featured' => 1,
                'is_new_arrival' => 1,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 102,
                'category_id' => 2,
                'sku' => 'BEER-PIL-6',
                'name' => 'Premium Pilsner 6 Pack',
                'slug' => 'premium-pilsner-6-pack',
                'short_description' => 'Cold pilsner for parties and home stock.',
                'description' => 'A smooth pilsner with a clean finish and a refreshing taste.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '6 pack',
                'price' => 9900,
                'compare_at_price' => null,
                'stock_quantity' => 60,
                'low_stock_threshold' => 12,
                'primary_image_url' => 'assets/images/shop/beer-assortment.png',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 103,
                'category_id' => 3,
                'sku' => 'SPIRIT-GIN-700',
                'name' => 'Malawi Dry Gin 700ml',
                'slug' => 'malawi-dry-gin-700ml',
                'short_description' => 'Classic gin for mixers and cocktails.',
                'description' => 'A dry gin profile suited to simple mixers, ice, and social occasions.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '700ml bottle',
                'price' => 14900,
                'compare_at_price' => 16200,
                'stock_quantity' => 32,
                'low_stock_threshold' => 8,
                'primary_image_url' => 'assets/images/shop/spirits-bottles.png',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 1,
                'promotion_label' => 'Weekend offer',
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 104,
                'category_id' => 3,
                'sku' => 'SPIRIT-VODKA-700',
                'name' => 'Premium Vodka 700ml',
                'slug' => 'premium-vodka-700ml',
                'short_description' => 'Smooth vodka for premium mixed drinks.',
                'description' => 'A clean vodka with a smooth finish, ideal for social events and mixers.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '700ml bottle',
                'price' => 15800,
                'compare_at_price' => null,
                'stock_quantity' => 28,
                'low_stock_threshold' => 8,
                'primary_image_url' => 'assets/images/shop/spirits-bottles.png',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 105,
                'category_id' => 4,
                'sku' => 'SOFT-COLA-12',
                'name' => 'Cola 12 Pack',
                'slug' => 'cola-12-pack',
                'short_description' => 'Refreshing cola multipack.',
                'description' => 'A classic cola pack for offices, events, and family gatherings.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '12 pack',
                'price' => 6400,
                'compare_at_price' => null,
                'stock_quantity' => 72,
                'low_stock_threshold' => 18,
                'primary_image_url' => 'assets/images/shop/soft-drinks.png',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 106,
                'category_id' => 4,
                'sku' => 'SOFT-ORANGE-12',
                'name' => 'Orange Soda 12 Pack',
                'slug' => 'orange-soda-12-pack',
                'short_description' => 'Bright citrus soda for chilled service.',
                'description' => 'Sweet orange-flavoured soda with a bright, refreshing finish.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '12 pack',
                'price' => 5900,
                'compare_at_price' => null,
                'stock_quantity' => 68,
                'low_stock_threshold' => 16,
                'primary_image_url' => 'assets/images/shop/soft-drinks.png',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 1,
                'promotion_label' => 'Cold stock',
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 107,
                'category_id' => 5,
                'sku' => 'WATER-12',
                'name' => 'Purified Water 12 Pack',
                'slug' => 'purified-water-12-pack',
                'short_description' => 'Bottled water for office and home use.',
                'description' => 'Sealed purified water in a family-friendly pack.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '12 pack',
                'price' => 4300,
                'compare_at_price' => null,
                'stock_quantity' => 88,
                'low_stock_threshold' => 20,
                'primary_image_url' => 'assets/images/shop/water-juice.png',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 108,
                'category_id' => 6,
                'sku' => 'JUICE-MIX-1L',
                'name' => 'Mixed Fruit Juice 1L',
                'slug' => 'mixed-fruit-juice-1l',
                'short_description' => 'Family-size juice for breakfast and snacks.',
                'description' => 'A refreshing mixed fruit juice with a smooth, bright finish.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '1L carton',
                'price' => 3600,
                'compare_at_price' => null,
                'stock_quantity' => 74,
                'low_stock_threshold' => 18,
                'primary_image_url' => 'assets/images/shop/water-juice.png',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 109,
                'category_id' => 7,
                'sku' => 'ENERGY-4',
                'name' => 'Energy Drink 4 Pack',
                'slug' => 'energy-drink-4-pack',
                'short_description' => 'Refreshing energy drink multipack.',
                'description' => 'A bold energy drink pack for long days, events, and road trips.',
                'brand' => 'Uthenga Direct',
                'unit_label' => '4 pack',
                'price' => 7200,
                'compare_at_price' => null,
                'stock_quantity' => 40,
                'low_stock_threshold' => 10,
                'primary_image_url' => 'assets/images/shop/soft-drinks.png',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 1,
                'promotion_label' => 'Cold stock',
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
        ];

        foreach ($base as &$product) {
            $category = null;
            foreach (uthenga_shop_default_categories() as $cat) {
                if ((int) $cat['id'] === (int) $product['category_id']) {
                    $category = $cat;
                    break;
                }
            }
            $product['category_name'] = $category['name'] ?? 'Shop';
            $product['category_slug'] = $category['slug'] ?? 'shop';
            $product['supplier_id'] = $product['supplier_id'] ?? 1;
            $product['warehouse_id'] = $product['warehouse_id'] ?? 1;
            $product['supplier_name'] = $product['supplier_name'] ?? 'Uthenga Direct Stock';
            $product['vendor_name'] = $product['vendor_name'] ?? $product['supplier_name'];
            $product['warehouse_name'] = $product['warehouse_name'] ?? 'Central Dispatch Store';
            $product['stock_label'] = ((int) $product['stock_quantity'] > 0) ? 'In Stock' : 'Out of Stock';
            $product['deleted_at'] = null;
            $product['created_at'] = $product['created_at'] ?? date('Y-m-d H:i:s');
            $product['updated_at'] = $product['updated_at'] ?? $product['created_at'];
        }
        unset($product);

        return uthenga_shop_default_catalog_branded();
    }
}

if (!function_exists('uthenga_shop_default_catalog_branded')) {
    function uthenga_shop_default_catalog_branded(): array {
        $now = date('Y-m-d H:i:s');
        $products = [
            [
                'id' => 201,
                'category_id' => 3,
                'sku' => 'MW-GIN-750',
                'name' => 'Malawi Gin 750ml',
                'slug' => 'malawi-gin-750ml',
                'short_description' => 'Popular local gin for mixers and chilled service.',
                'description' => 'A strong local gin with a clean finish, served well chilled or with mixers.',
                'brand' => 'Malawi Gin',
                'unit_label' => '750ml bottle',
                'price' => 18500,
                'compare_at_price' => 19900,
                'stock_quantity' => 36,
                'low_stock_threshold' => 10,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/Packshots_0004_Malawi-gin-1.png',
                'secondary_image_url' => 'https://castelmalawi.com/storage/2025/02/Spirits-of-Malawi-Babies_0002_Gin-3.0-1-1.png',
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 1,
                'promotion_label' => 'Hot deal',
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 202,
                'category_id' => 3,
                'sku' => 'MW-GIN-330',
                'name' => 'Malawi Gin 330ml',
                'slug' => 'malawi-gin-330ml',
                'short_description' => 'Compact gin bottle for personal use or travel.',
                'description' => 'A smaller bottle of Malawi Gin for convenient ordering and quick restocks.',
                'brand' => 'Malawi Gin',
                'unit_label' => '330ml bottle',
                'price' => 9900,
                'compare_at_price' => null,
                'stock_quantity' => 52,
                'low_stock_threshold' => 12,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/Spirits-of-Malawi-Babies_0002_Gin-3.0-1-1.png',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 203,
                'category_id' => 3,
                'sku' => 'MW-BRANDY-750',
                'name' => 'Premier Brandy 750ml',
                'slug' => 'premier-brandy-750ml',
                'short_description' => 'Rich local brandy for evening pours.',
                'description' => 'A smooth brandy with warm notes, ideal for gifting, hosting, and relaxed evenings.',
                'brand' => 'Premier Brandy',
                'unit_label' => '750ml bottle',
                'price' => 17200,
                'compare_at_price' => 18600,
                'stock_quantity' => 28,
                'low_stock_threshold' => 8,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/bigbrandy.png',
                'secondary_image_url' => 'https://castelmalawi.com/storage/2025/02/Spirits-of-Malawi-Babies_0000_Brandy-3.0-1.png',
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 204,
                'category_id' => 3,
                'sku' => 'MW-BRANDY-330',
                'name' => 'Premier Brandy 330ml',
                'slug' => 'premier-brandy-330ml',
                'short_description' => 'Smaller brandy bottle for individual orders.',
                'description' => 'A convenient 330ml bottle of Premier Brandy for quick personal purchases.',
                'brand' => 'Premier Brandy',
                'unit_label' => '330ml bottle',
                'price' => 8900,
                'compare_at_price' => null,
                'stock_quantity' => 40,
                'low_stock_threshold' => 10,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/Spirits-of-Malawi-Babies_0000_Brandy-3.0-1.png',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 205,
                'category_id' => 3,
                'sku' => 'MW-VODKA-750',
                'name' => 'Malawi Vodka 750ml',
                'slug' => 'malawi-vodka-750ml',
                'short_description' => 'Clean vodka for cocktails and mixers.',
                'description' => 'A crisp vodka profile for events, mixing, and premium chilled service.',
                'brand' => 'Malawi Vodka',
                'unit_label' => '750ml bottle',
                'price' => 17800,
                'compare_at_price' => 18900,
                'stock_quantity' => 30,
                'low_stock_threshold' => 8,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/Packshots_0003_Malawi-vodka-1.png',
                'secondary_image_url' => 'https://castelmalawi.com/storage/2025/02/Spirits-of-Malawi-Babies_0001_Vodka-3.0-1.png',
                'is_featured' => 1,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 1,
                'promotion_label' => 'New stock',
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 206,
                'category_id' => 2,
                'sku' => 'MW-KUCHE-6',
                'name' => 'Kuche Kuche 6 Pack',
                'slug' => 'kuche-kuche-6-pack',
                'short_description' => 'Classic Malawi beer six-pack.',
                'description' => 'A refreshing six-pack of Kuche Kuche for celebrations and chilled deliveries.',
                'brand' => 'Kuche Kuche',
                'unit_label' => '6 pack',
                'price' => 13500,
                'compare_at_price' => 14400,
                'stock_quantity' => 54,
                'low_stock_threshold' => 12,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/Packshot-KK-1.png',
                'secondary_image_url' => 'https://castelmalawi.com/storage/2025/02/KK-6-PACK-1.png',
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 207,
                'category_id' => 2,
                'sku' => 'MW-CARLSBERG-640',
                'name' => 'Carlsberg Green 640ml',
                'slug' => 'carlsberg-green-640ml',
                'short_description' => 'Large chilled beer bottle for easy sharing.',
                'description' => 'A familiar Carlsberg Green bottle for direct delivery to homes, bars, and events.',
                'brand' => 'Carlsberg Green',
                'unit_label' => '640ml bottle',
                'price' => 3600,
                'compare_at_price' => null,
                'stock_quantity' => 96,
                'low_stock_threshold' => 20,
                'primary_image_url' => 'https://castelmalawi.com/storage/2025/02/biggreen.png',
                'secondary_image_url' => 'https://castelmalawi.com/storage/2025/02/Carlsberg-Green-1-1.png',
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 208,
                'category_id' => 4,
                'sku' => 'MW-COKE-2L',
                'name' => 'Coca-Cola 2L',
                'slug' => 'coca-cola-2l',
                'short_description' => 'Large cola bottle for families and events.',
                'description' => 'A familiar 2L Coke bottle for meals, gatherings, and home restocks.',
                'brand' => 'Coca-Cola',
                'unit_label' => '2L bottle',
                'price' => 3500,
                'compare_at_price' => null,
                'stock_quantity' => 120,
                'low_stock_threshold' => 24,
                'primary_image_url' => 'https://www.coca-colacompany.com/content/dam/corporate/us/en/tccc/brands/coca-cola-new-picture-1.jpg',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 0,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 209,
                'category_id' => 4,
                'sku' => 'MW-SPRITE-300',
                'name' => 'Sprite 300ml',
                'slug' => 'sprite-300ml',
                'short_description' => 'Chilled lemon-lime soft drink.',
                'description' => 'A crisp Sprite bottle for single servings, small gatherings, and chilled orders.',
                'brand' => 'Sprite',
                'unit_label' => '300ml bottle',
                'price' => 1200,
                'compare_at_price' => null,
                'stock_quantity' => 140,
                'low_stock_threshold' => 30,
                'primary_image_url' => 'https://www.coca-cola.com/content/dam/onexp/ie/en/brands/sprite/ie_sprite_750x750.jpg',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 1,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 210,
                'category_id' => 4,
                'sku' => 'MW-FANTA-300',
                'name' => 'Fanta Orange 300ml',
                'slug' => 'fanta-orange-300ml',
                'short_description' => 'Sweet orange soda for cold delivery.',
                'description' => 'A bright orange Fanta bottle for events, family packs, and retail delivery.',
                'brand' => 'Fanta',
                'unit_label' => '300ml bottle',
                'price' => 1200,
                'compare_at_price' => null,
                'stock_quantity' => 136,
                'low_stock_threshold' => 30,
                'primary_image_url' => 'https://www.coca-cola.com/content/dam/onexp/cb/en/brands/fanta/fanta-naranja.jpg',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 1,
                'promotion_label' => 'Chilled favorite',
                'requires_age_verification' => 0,
                'status' => 'active',
            ],
            [
                'id' => 211,
                'category_id' => 1,
                'sku' => 'MW-LINGA-WINE-750',
                'name' => 'Linga Fruit Wine 750ml',
                'slug' => 'linga-fruit-wine-750ml',
                'short_description' => 'Sweet fruit wine for relaxed occasions.',
                'description' => 'A smooth fruit wine with a soft finish, suitable for chilled evening service.',
                'brand' => 'Linga Wine',
                'unit_label' => '750ml bottle',
                'price' => 14500,
                'compare_at_price' => null,
                'stock_quantity' => 24,
                'low_stock_threshold' => 6,
                'primary_image_url' => 'https://malawiplus.com/wp-content/uploads/2021/07/Linga4.jpg',
                'secondary_image_url' => null,
                'is_featured' => 0,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 212,
                'category_id' => 8,
                'sku' => 'MW-BRUTAL-FRUIT-275',
                'name' => 'Brutal Fruit Ruby Apple 275ml',
                'slug' => 'brutal-fruit-ruby-apple-275ml',
                'short_description' => 'Refreshing ready-to-drink fruity cocktail.',
                'description' => 'A chilled Brutal Fruit can for social nights and premium ready-to-drink service.',
                'brand' => 'Brutal Fruit',
                'unit_label' => '275ml can',
                'price' => 4200,
                'compare_at_price' => null,
                'stock_quantity' => 48,
                'low_stock_threshold' => 12,
                'primary_image_url' => 'https://www.brutalfruit.co.za/sites/g/files/seuoyk1971/files/styles/product_preview/public/2023-07/packs_Ruby%20Apple.png?itok=EcTg5v1q',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 1,
                'promotion_label' => 'Popular RTD',
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
            [
                'id' => 213,
                'category_id' => 8,
                'sku' => 'MW-ICE-TROPEZ-275',
                'name' => 'Ice Tropez Original 275ml',
                'slug' => 'ice-tropez-original-275ml',
                'short_description' => 'Elegant sparkling ready-to-drink option.',
                'description' => 'A stylish sparkling RTD for premium delivery, celebrations, and gifting.',
                'brand' => 'Ice Tropez',
                'unit_label' => '275ml bottle',
                'price' => 5200,
                'compare_at_price' => null,
                'stock_quantity' => 34,
                'low_stock_threshold' => 8,
                'primary_image_url' => 'https://icetropez.com/23-large_default/ice-tropez-original-12-pack.jpg',
                'secondary_image_url' => null,
                'is_featured' => 1,
                'is_new_arrival' => 1,
                'is_best_seller' => 0,
                'is_promotion' => 0,
                'promotion_label' => null,
                'requires_age_verification' => 1,
                'status' => 'active',
            ],
        ];

        foreach ($products as &$product) {
            $category = null;
            foreach (uthenga_shop_default_categories() as $cat) {
                if ((int) $cat['id'] === (int) $product['category_id']) {
                    $category = $cat;
                    break;
                }
            }

            $product['category_name'] = $category['name'] ?? 'Shop';
            $product['category_slug'] = $category['slug'] ?? 'shop';
            $product['supplier_id'] = $product['supplier_id'] ?? 1;
            $product['warehouse_id'] = $product['warehouse_id'] ?? 1;
            $product['supplier_name'] = $product['supplier_name'] ?? 'Uthenga Drinks Supply';
            $product['vendor_name'] = $product['vendor_name'] ?? $product['supplier_name'];
            $product['warehouse_name'] = $product['warehouse_name'] ?? 'Central Dispatch Store';
            $product['stock_label'] = ((int) $product['stock_quantity'] > 0) ? 'In Stock' : 'Out of Stock';
            $product['deleted_at'] = null;
            $product['created_at'] = $product['created_at'] ?? $now;
            $product['updated_at'] = $product['updated_at'] ?? $now;
        }
        unset($product);

        return $products;
    }
}

if (!function_exists('uthenga_shop_filter_default_catalog')) {
    function uthenga_shop_filter_default_catalog(array $products, array $filters = []): array {
        $filtered = array_values(array_filter($products, static function (array $product) use ($filters): bool {
            if (!empty($filters['query'])) {
                $query = strtolower((string) $filters['query']);
                $haystack = strtolower(implode(' ', [
                    $product['name'] ?? '',
                    $product['short_description'] ?? '',
                    $product['description'] ?? '',
                    $product['sku'] ?? '',
                    $product['brand'] ?? '',
                ]));
                if (!str_contains($haystack, $query)) {
                    return false;
                }
            }

            if (!empty($filters['category_id']) && (int) $product['category_id'] !== (int) $filters['category_id']) {
                return false;
            }
            if (!empty($filters['featured']) && empty($product['is_featured'])) {
                return false;
            }
            if (!empty($filters['new']) && empty($product['is_new_arrival'])) {
                return false;
            }
            if (!empty($filters['best']) && empty($product['is_best_seller'])) {
                return false;
            }
            if (!empty($filters['promotion']) && empty($product['is_promotion'])) {
                return false;
            }
            if (!empty($filters['in_stock']) && (int) ($product['stock_quantity'] ?? 0) <= 0) {
                return false;
            }

            return true;
        }));

        $sort = (string) ($filters['sort'] ?? 'featured');
        usort($filtered, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'price_low' => ($a['price'] <=> $b['price']) ?: strcmp((string) $a['name'], (string) $b['name']),
                'price_high' => ($b['price'] <=> $a['price']) ?: strcmp((string) $a['name'], (string) $b['name']),
                'newest' => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')) ?: strcmp((string) $a['name'], (string) $b['name']),
                'stock' => (($b['stock_quantity'] ?? 0) <=> ($a['stock_quantity'] ?? 0)) ?: strcmp((string) $a['name'], (string) $b['name']),
                'name' => strcmp((string) $a['name'], (string) $b['name']),
                default => (($b['is_featured'] ?? 0) <=> ($a['is_featured'] ?? 0))
                    ?: (($b['is_best_seller'] ?? 0) <=> ($a['is_best_seller'] ?? 0))
                    ?: (($b['is_promotion'] ?? 0) <=> ($a['is_promotion'] ?? 0))
                    ?: strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''))
                    ?: strcmp((string) $a['name'], (string) $b['name']),
            };
        });

        if (!empty($filters['limit'])) {
            $filtered = array_slice($filtered, 0, max(1, (int) $filters['limit']));
        }

        return $filtered;
    }
}

if (!function_exists('uthenga_shop_slugify')) {
    function uthenga_shop_slugify(string $value): string {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?: '';
        $value = trim($value, '-');
        return $value !== '' ? $value : 'item-' . substr(bin2hex(random_bytes(4)), 0, 8);
    }
}

if (!function_exists('uthenga_shop_unique_slug')) {
    function uthenga_shop_unique_slug(string $table, string $baseSlug, string $slugColumn = 'slug'): string {
        $slug = $baseSlug !== '' ? $baseSlug : 'item';
        $candidate = $slug;
        $counter = 2;
        while (true) {
            $exists = dbQueryOne("SELECT id FROM {$table} WHERE {$slugColumn} = ? LIMIT 1", [$candidate]);
            if (!$exists) {
                return $candidate;
            }
            $candidate = $slug . '-' . $counter;
            $counter++;
        }
    }
}

if (!function_exists('uthenga_shop_session_token')) {
    function uthenga_shop_session_token(): string {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                @session_start();
            }
        }

        if (empty($_SESSION['shop_cart_token'])) {
            $_SESSION['shop_cart_token'] = bin2hex(random_bytes(24));
        }

        return (string) $_SESSION['shop_cart_token'];
    }
}

if (!function_exists('uthenga_shop_cart_state')) {
    function uthenga_shop_cart_state(): array {
        if (empty($_SESSION['shop_cart']) || !is_array($_SESSION['shop_cart'])) {
            $_SESSION['shop_cart'] = [];
        }
        // After signing in, bring back what was left in the cart last time and keep what was picked just now.
        $userId = isLoggedIn() ? (string) ($_SESSION['user_id'] ?? '') : '';
        if ($userId !== '' && ($_SESSION['shop_cart_owner'] ?? '') !== $userId) {
            if (($_SESSION['shop_cart_owner'] ?? '') !== '') $_SESSION['shop_cart'] = []; // someone else's
            $_SESSION['shop_cart_owner'] = $userId;
            if (uthenga_table_exists('shop_cart_items')) {
                foreach (dbQuery('SELECT product_id, quantity, unit_price FROM shop_cart_items WHERE user_id = ?', [$userId]) as $row) {
                    $_SESSION['shop_cart'][(int) $row['product_id']] ??= ['quantity' => (int) $row['quantity'], 'unit_price' => (float) $row['unit_price']];
                }
                uthenga_shop_cart_save_state($_SESSION['shop_cart']);
            }
        }
        return $_SESSION['shop_cart'];
    }
}

if (!function_exists('uthenga_shop_cart_save_state')) {
    function uthenga_shop_cart_save_state(array $items): void {
        $_SESSION['shop_cart'] = $items;
        if (!isLoggedIn() || !uthenga_table_exists('shop_cart_items')) {
            return;
        }

        $token = uthenga_shop_session_token();
        $userId = (string) ($_SESSION['user_id'] ?? '');
        dbExecute('DELETE FROM shop_cart_items WHERE user_id = ? OR session_token = ?', [$userId !== '' ? $userId : null, $token]);
        foreach ($items as $productId => $item) {
            dbExecute(
                'INSERT INTO shop_cart_items (user_id, session_token, product_id, quantity, unit_price) VALUES (?, ?, ?, ?, ?)',
                [
                    $userId !== '' ? $userId : null,
                    $token,
                    (int) $productId,
                    max(1, (int) ($item['quantity'] ?? 1)),
                    (float) ($item['unit_price'] ?? 0),
                ]
            );
        }
    }
}

if (!function_exists('uthenga_shop_product_image_urls')) {
    function uthenga_shop_product_image_urls(array $product, bool $standIn = true): array {
        $urls = [];
        foreach (['primary_image_url', 'secondary_image_url'] as $key) {
            if (!empty($product[$key])) {
                $urls[] = uthenga_shop_asset_url((string) $product[$key]);
            }
        }

        if (!empty($product['id']) && uthenga_table_exists('shop_product_images')) {
            try {
                $rows = dbQuery(
                    'SELECT image_url FROM shop_product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC',
                    [$product['id']]
                );
                foreach ($rows as $row) {
                    if (!empty($row['image_url'])) {
                        $urls[] = uthenga_shop_asset_url((string) $row['image_url']);
                    }
                }
            } catch (Throwable $e) {
                // Ignore missing table / data issues.
            }
        }

        if (empty($urls)) {
            // The shelf draws each pack itself, which tells more than one group photo shared by many drinks.
            $defaultImage = $standIn ? uthenga_shop_default_image_for_product($product) : '';
            if ($defaultImage !== '') {
                $urls[] = $defaultImage;
            }
        }

        $urls = array_values(array_unique(array_filter($urls)));
        return $urls;
    }
}

if (!function_exists('uthenga_shop_category_tree')) {
    function uthenga_shop_category_tree(bool $activeOnly = true): array {
        if (!uthenga_table_exists('shop_categories')) {
            $categories = uthenga_shop_default_categories();
            return $activeOnly
                ? array_values(array_filter($categories, static fn (array $category): bool => !empty($category['is_active'])))
                : $categories;
        }

        $sql = 'SELECT * FROM shop_categories';
        $params = [];
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, name ASC';

        return dbQuery($sql, $params);
    }
}

if (!function_exists('uthenga_shop_products')) {
    function uthenga_shop_products(array $filters = []): array {
        if (!uthenga_table_exists('shop_products')) {
            return uthenga_shop_filter_default_catalog(uthenga_shop_default_catalog(), $filters);
        }

        $where = ["p.deleted_at IS NULL", "p.status = 'active'"];
        $params = [];

        if (!empty($filters['query'])) {
            $where[] = '(p.name LIKE ? OR p.short_description LIKE ? OR p.description LIKE ? OR p.sku LIKE ?)';
            $query = '%' . $filters['query'] . '%';
            array_push($params, $query, $query, $query, $query);
        }

        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }

        if (!empty($filters['featured'])) {
            $where[] = 'p.is_featured = 1';
        }
        if (!empty($filters['new'])) {
            $where[] = 'p.is_new_arrival = 1';
        }
        if (!empty($filters['best'])) {
            $where[] = 'p.is_best_seller = 1';
        }
        if (!empty($filters['promotion'])) {
            $where[] = 'p.is_promotion = 1';
        }
        if (!empty($filters['in_stock'])) {
            $where[] = 'p.stock_quantity > 0';
        }

        $sort = (string) ($filters['sort'] ?? 'featured');
        $orderBy = match ($sort) {
            'price_low' => 'p.price ASC',
            'price_high' => 'p.price DESC',
            'newest' => 'p.created_at DESC',
            'stock' => 'p.stock_quantity DESC, p.name ASC',
            'name' => 'p.name ASC',
            default => 'p.is_featured DESC, p.is_best_seller DESC, p.is_promotion DESC, p.created_at DESC',
        };

        $sql = "
            SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   s.name AS supplier_name, s.supplier_code AS supplier_code,
                   w.name AS warehouse_name, w.warehouse_code AS warehouse_code,
                   CASE WHEN p.stock_quantity > 0 THEN 'In Stock' ELSE 'Out of Stock' END AS stock_label
            FROM shop_products p
            LEFT JOIN shop_categories c ON c.id = p.category_id
            LEFT JOIN shop_suppliers s ON s.id = p.supplier_id
            LEFT JOIN shop_warehouses w ON w.id = p.warehouse_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY {$orderBy}
        ";

        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . max(1, (int) $filters['limit']);
        }

        // An empty result is a real answer. The built-in list is not in stock.
        return dbQuery($sql, $params);
    }
}

if (!function_exists('uthenga_shop_product_by_slug')) {
    function uthenga_shop_product_by_slug(string $slug): ?array {
        if (!uthenga_table_exists('shop_products')) {
            foreach (uthenga_shop_default_catalog() as $product) {
                if ((string) $product['slug'] === $slug) {
                    return $product;
                }
            }
            return null;
        }

        $product = dbQueryOne(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    s.name AS supplier_name, s.supplier_code AS supplier_code,
                    w.name AS warehouse_name, w.warehouse_code AS warehouse_code
             FROM shop_products p
             LEFT JOIN shop_categories c ON c.id = p.category_id
             LEFT JOIN shop_suppliers s ON s.id = p.supplier_id
             LEFT JOIN shop_warehouses w ON w.id = p.warehouse_id
             WHERE p.slug = ? AND p.deleted_at IS NULL AND p.status = 'active'
             LIMIT 1",
            [$slug]
        );

        if ($product) {
            return $product;
        }

        foreach (uthenga_shop_default_catalog() as $defaultProduct) {
            if ((string) $defaultProduct['slug'] === $slug) {
                return $defaultProduct;
            }
        }

        return null;
    }
}

if (!function_exists('uthenga_shop_cart_enrich')) {
    function uthenga_shop_cart_enrich(array $items): array {
        $enriched = [];
        foreach ($items as $productId => $item) {
            $product = is_array($item['product'] ?? null) ? $item['product'] : null;
            if (!$product && uthenga_table_exists('shop_products')) {
                $product = dbQueryOne(
                    "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                            s.name AS supplier_name, s.supplier_code AS supplier_code,
                            w.name AS warehouse_name, w.warehouse_code AS warehouse_code
                     FROM shop_products p
                     LEFT JOIN shop_categories c ON c.id = p.category_id
                     LEFT JOIN shop_suppliers s ON s.id = p.supplier_id
                     LEFT JOIN shop_warehouses w ON w.id = p.warehouse_id
                     WHERE p.id = ? AND p.deleted_at IS NULL AND p.status = 'active' LIMIT 1",
                    [(int) $productId]
                ) ?: null;
            }

            if (!$product) {
                continue;
            }

            // The price is the shop's price now, not the one from when it went in the cart.
            $quantity = max(1, min((int) $product['stock_quantity'], (int) ($item['quantity'] ?? 1)));
            if ((int) $product['stock_quantity'] <= 0) continue;
            $unitPrice = (float) $product['price'];
            $lineTotal = $unitPrice * $quantity;
            $product['quantity'] = $quantity;
            $product['unit_price'] = $unitPrice;
            $product['line_total'] = $lineTotal;
            $product['image_urls'] = uthenga_shop_product_image_urls($product);
            $enriched[$productId] = $product;
        }

        return $enriched;
    }
}

if (!function_exists('uthenga_shop_has_alcohol')) {
    /** True when any product is for adults only. */
    function uthenga_shop_has_alcohol(array $products): bool {
        foreach ($products as $product) {
            if (!empty($product['requires_age_verification']) || in_array($product['category_slug'] ?? '', ['wine', 'beer', 'spirits', 'ciders-rtds'], true)) return true;
        }
        return false;
    }
}

if (!function_exists('uthenga_shop_cart_items')) {
    function uthenga_shop_cart_items(): array {
        $items = uthenga_shop_cart_state();
        return uthenga_shop_cart_enrich($items);
    }
}

if (!function_exists('uthenga_shop_cart_add')) {
    function uthenga_shop_cart_add(int $productId, int $quantity = 1): array {
        $product = uthenga_shop_product_by_id($productId);
        if (!$product) {
            return ['ok' => false, 'message' => 'Product not found.'];
        }

        if ((int) $product['stock_quantity'] <= 0) {
            return ['ok' => false, 'message' => 'This product is currently out of stock.'];
        }

        $items = uthenga_shop_cart_state();
        $quantity = max(1, $quantity);
        $current = (int) ($items[$productId]['quantity'] ?? 0);
        $items[$productId] = [
            'quantity' => min((int) $product['stock_quantity'], $current + $quantity),
            'unit_price' => (float) $product['price'],
            'added_at' => date('c'),
        ];
        uthenga_shop_cart_save_state($items);

        return ['ok' => true, 'message' => 'Added to cart.'];
    }
}

if (!function_exists('uthenga_shop_cart_update')) {
    function uthenga_shop_cart_update(int $productId, int $quantity): array {
        $items = uthenga_shop_cart_state();
        if ($quantity <= 0) {
            unset($items[$productId]);
            uthenga_shop_cart_save_state($items);
            return ['ok' => true, 'message' => 'Item removed.'];
        }

        $product = uthenga_shop_product_by_id($productId);
        if (!$product) {
            return ['ok' => false, 'message' => 'Product not found.'];
        }

        $items[$productId] = [
            'quantity' => min((int) $product['stock_quantity'], $quantity),
            'unit_price' => (float) $product['price'],
            'added_at' => $items[$productId]['added_at'] ?? date('c'),
        ];
        uthenga_shop_cart_save_state($items);

        return ['ok' => true, 'message' => 'Cart updated.'];
    }
}

if (!function_exists('uthenga_shop_cart_remove')) {
    function uthenga_shop_cart_remove(int $productId): void {
        $items = uthenga_shop_cart_state();
        unset($items[$productId]);
        uthenga_shop_cart_save_state($items);
    }
}

if (!function_exists('uthenga_shop_cart_clear')) {
    function uthenga_shop_cart_clear(): void {
        $_SESSION['shop_cart'] = [];
        if (uthenga_table_exists('shop_cart_items') && isLoggedIn()) {
            dbExecute('DELETE FROM shop_cart_items WHERE user_id = ? OR session_token = ?', [$_SESSION['user_id'], uthenga_shop_session_token()]);
        }
    }
}

if (!function_exists('uthenga_shop_cart_sync_from_db')) {
    function uthenga_shop_cart_sync_from_db(): void {
        if (!isLoggedIn() || !uthenga_table_exists('shop_cart_items')) {
            return;
        }

        $token = uthenga_shop_session_token();
        $userId = (string) ($_SESSION['user_id'] ?? '');
        $rows = dbQuery(
            'SELECT product_id, quantity, unit_price FROM shop_cart_items WHERE user_id = ? OR session_token = ?',
            [$userId !== '' ? $userId : null, $token]
        );

        if (empty($rows)) {
            return;
        }

        $items = uthenga_shop_cart_state();
        foreach ($rows as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $items[$productId] = [
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                'unit_price' => (float) ($row['unit_price'] ?? 0),
                'added_at' => date('c'),
            ];
        }

        $_SESSION['shop_cart'] = $items;
    }
}

if (!function_exists('uthenga_shop_product_by_id')) {
    function uthenga_shop_product_by_id(int $productId): ?array {
        if (!uthenga_table_exists('shop_products')) {
            foreach (uthenga_shop_default_catalog() as $product) {
                if ((int) $product['id'] === $productId) {
                    return $product;
                }
            }
            return null;
        }

        $product = dbQueryOne(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    s.name AS supplier_name, s.supplier_code AS supplier_code,
                    w.name AS warehouse_name, w.warehouse_code AS warehouse_code
             FROM shop_products p
             LEFT JOIN shop_categories c ON c.id = p.category_id
             LEFT JOIN shop_suppliers s ON s.id = p.supplier_id
             LEFT JOIN shop_warehouses w ON w.id = p.warehouse_id
             WHERE p.id = ? AND p.deleted_at IS NULL AND p.status = 'active'
             LIMIT 1",
            [$productId]
        );

        if ($product) {
            return $product;
        }

        foreach (uthenga_shop_default_catalog() as $defaultProduct) {
            if ((int) $defaultProduct['id'] === $productId) {
                return $defaultProduct;
            }
        }

        return null;
    }
}

if (!function_exists('uthenga_shop_order_number')) {
    function uthenga_shop_order_number(): string {
        return 'SO-' . strtoupper(bin2hex(random_bytes(5)));
    }
}

if (!function_exists('uthenga_shop_payment_reference')) {
    function uthenga_shop_payment_reference(): string {
        return 'SOP-' . strtoupper(bin2hex(random_bytes(5)));
    }
}

if (!function_exists('uthenga_shop_split_name')) {
    function uthenga_shop_split_name(string $fullName): array {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        $first = $parts[0] ?? 'Uthenga';
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : 'Customer';
        return [$first, $last];
    }
}

if (!function_exists('uthenga_shop_pay_online_ready')) {
    // "Pay Online" routes through the shared Uthenga Checkout (UthengaPaymentEngine),
    // which owns its own PayChangu credentials independently of the legacy
    // PAYCHANGU_* constants — it's offered whenever the shop has enabled any of
    // its real electronic methods (they now all funnel through the same checkout).
    function uthenga_shop_pay_online_ready(): bool {
        require_once __DIR__ . '/financial_controls.php';
        if (!uthenga_financial_callback_commit_allowed()) return false; // nobody should order on a method that cannot finish
        $settings = uthenga_shop_settings();
        return !empty($settings['bank_transfer_enabled']) || !empty($settings['tnm_mpamba_enabled'])
            || !empty($settings['airtel_money_enabled']) || !empty($settings['paychangu_enabled']);
    }
}

if (!function_exists('uthenga_shop_payment_methods')) {
    function uthenga_shop_payment_methods(): array {
        $settings = uthenga_shop_settings();
        return array_values(array_filter([
            'cash_on_delivery' => !empty($settings['cod_enabled']) ? 'Cash on Delivery' : null,
            'pay_online' => uthenga_shop_pay_online_ready() ? 'Pay Online (Bank / Airtel Money / Mpamba)' : null,
        ]));
    }
}

if (!function_exists('uthenga_shop_payment_methods_map')) {
    function uthenga_shop_payment_methods_map(): array {
        $settings = uthenga_shop_settings();
        return array_filter([
            'cash_on_delivery' => !empty($settings['cod_enabled']) ? 'Cash on Delivery' : null,
            'pay_online' => uthenga_shop_pay_online_ready() ? 'Pay Online (Bank / Airtel Money / Mpamba)' : null,
        ]);
    }
}

if (!function_exists('uthenga_shop_payment_method_label')) {
    function uthenga_shop_payment_method_label(string $method): string {
        return match ($method) {
            'cash_on_delivery' => 'Cash on Delivery',
            'pay_online' => 'Pay Online',
            // Retained for display of historical orders placed before this method was unified.
            'bank_transfer' => 'Bank Transfer',
            'tnm_mpamba' => 'TNM Mpamba',
            'airtel_money' => 'Airtel Money',
            'paychangu' => 'PayChangu',
            default => 'Cash on Delivery',
        };
    }
}

if (!function_exists('uthenga_shop_payment_method_state')) {
    function uthenga_shop_payment_method_state(string $method): array {
        $method = strtolower(trim($method));
        return match ($method) {
            // Real payment collection happens via UthengaPaymentEngine after this
            // order is created — it starts genuinely Pending, never a fake
            // "authorized"/"processing" state with no charge behind it.
            'pay_online' => [
                'order_payment_status' => 'pending',
                'payment_status' => 'pending',
                'provider' => 'Uthenga Checkout',
                'reference_prefix' => 'SHOP-',
            ],
            default => [
                'order_payment_status' => 'pending',
                'payment_status' => 'pending',
                'provider' => 'Cash on Delivery',
                'reference_prefix' => 'COD-',
            ],
        };
    }
}

if (!function_exists('uthenga_shop_payment_by_reference')) {
    function uthenga_shop_payment_by_reference(string $reference): ?array {
        if (!uthenga_table_exists('shop_payments') || trim($reference) === '') {
            return null;
        }

        $payment = dbQueryOne(
            "SELECT p.*, o.order_number, o.user_id, o.customer_name, o.customer_email, o.customer_phone, o.total_amount, o.currency, o.order_status, o.payment_status AS order_payment_status
             FROM shop_payments p
             INNER JOIN shop_orders o ON o.id = p.order_id
             WHERE p.payment_reference = ? OR p.id = ? LIMIT 1",
            [$reference, $reference]
        );

        return $payment ?: null;
    }
}

if (!function_exists('uthenga_shop_payment_by_order_id')) {
    function uthenga_shop_payment_by_order_id(int $orderId): ?array {
        if (!uthenga_table_exists('shop_payments') || $orderId <= 0) {
            return null;
        }

        $payment = dbQueryOne(
            "SELECT * FROM shop_payments WHERE order_id = ? ORDER BY id DESC LIMIT 1",
            [$orderId]
        );

        return $payment ?: null;
    }
}

if (!class_exists('UthengaShopShortage')) {
    final class UthengaShopShortage extends RuntimeException {}
}

if (!function_exists('uthenga_shop_check_move')) {
    /**
     * Whether staff may move an order to this step. Online orders wait for the verified payment.
     * Cash orders are paid at the door, so they can go out unpaid, but are only
     * delivered once someone says the cash was collected.
     */
    function uthenga_shop_check_move(array $order, string $status, bool $cashCollected = false): void {
        $now = strtolower((string) $order['order_status']);
        if ($now === 'cancelled' && $status !== 'cancelled') throw new RuntimeException('A cancelled order cannot be opened again. Its drinks are back in stock.');
        if ($now === 'delivered' && $status === 'cancelled') throw new RuntimeException('This order has been delivered, so it cannot be cancelled.');
        if (strtolower((string) $order['payment_status']) === 'paid') return;
        if ((string) $order['payment_method'] !== 'cash_on_delivery') {
            if (in_array($status, ['confirmed', 'preparing', 'assigned_to_rider', 'out_for_delivery', 'delivered'], true)) throw new RuntimeException('An unpaid order cannot be fulfilled. Verify payment through the authorised payment workflow.');
        } elseif ($status === 'delivered' && !$cashCollected) {
            throw new RuntimeException('Tick that the rider brought the cash, then mark it delivered.');
        }
    }
}

if (!function_exists('uthenga_shop_record_cash')) {
    /** The rider brought back the cash. Recorded against the person who says so. */
    function uthenga_shop_record_cash(array $order, string $staffId): void {
        if (dbExecuteAffected("UPDATE shop_orders SET payment_status = 'paid' WHERE id = ? AND payment_method = 'cash_on_delivery' AND payment_status <> 'paid'", [(int) $order['id']]) !== 1) return;
        dbExecute("UPDATE shop_payments SET payment_status = 'paid', paid_at = NOW(), gateway_payload = ? WHERE order_id = ? AND payment_method = 'cash_on_delivery'", [json_encode(['cash_recorded_by' => $staffId]), (int) $order['id']]);
        logAction('Shop cash collected', 'Order ' . $order['order_number'] . ': ' . uthenga_shop_money((float) $order['total_amount']) . ', recorded by ' . $staffId);
    }
}

if (!function_exists('uthenga_shop_move_order')) {
    /** Moves an order on one step, with everything that goes with it: cash, stock, the rider, and word to the customer. */
    function uthenga_shop_move_order(int $orderId, string $status, ?int $riderId, bool $cashCollected, string $staffId): void {
        if (!in_array($status, ['pending', 'confirmed', 'preparing', 'assigned_to_rider', 'out_for_delivery', 'delivered', 'cancelled'], true)) throw new RuntimeException('Choose what happens to the order.');
        $pdo = getDB();
        $pdo->beginTransaction();
        try {
            $order = dbQueryOne('SELECT * FROM shop_orders WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order) throw new RuntimeException('That order was not found.');
            uthenga_shop_check_move($order, $status, $cashCollected);
            if ($riderId && $riderId !== (int) $order['assigned_rider_id'] && !dbQueryOne("SELECT id FROM delivery_riders WHERE id = ? AND status = 'active'", [$riderId])) throw new RuntimeException('Choose a rider who still works with us.');
            if (in_array($status, ['assigned_to_rider', 'out_for_delivery'], true) && !$riderId) throw new RuntimeException('Choose who is taking it.');
            $stamp = ['confirmed' => 'confirmed_at', 'preparing' => 'prepared_at', 'assigned_to_rider' => 'dispatched_at', 'out_for_delivery' => 'dispatched_at', 'delivered' => 'delivered_at', 'cancelled' => 'cancelled_at'][$status] ?? null;
            dbExecute('UPDATE shop_orders SET order_status = ?, assigned_rider_id = ?, updated_at = NOW()' . ($stamp ? ", {$stamp} = COALESCE({$stamp}, NOW())" : '') . ' WHERE id = ?', [$status, $riderId, $orderId]);
            if ($status === 'cancelled' && $order['order_status'] !== 'cancelled') uthenga_shop_restore_stock($orderId);
            if ($status === 'delivered' && $cashCollected) uthenga_shop_record_cash($order, $staffId);
            if ($riderId && uthenga_table_exists('shop_deliveries')) {
                $trip = ['out_for_delivery' => 'out_for_delivery', 'delivered' => 'delivered', 'cancelled' => 'cancelled'][$status] ?? 'assigned';
                dbExecute(
                    'INSERT INTO shop_deliveries (order_id, rider_id, delivery_status, assigned_at, dispatched_at, delivered_at) VALUES (?, ?, ?, NOW(), IF(? IN (BINARY "out_for_delivery", BINARY "delivered"), NOW(), NULL), IF(? = BINARY "delivered", NOW(), NULL))
                     ON DUPLICATE KEY UPDATE rider_id = VALUES(rider_id), delivery_status = VALUES(delivery_status), dispatched_at = COALESCE(dispatched_at, VALUES(dispatched_at)), delivered_at = COALESCE(delivered_at, VALUES(delivered_at)), updated_at = NOW()',
                    [$orderId, $riderId, $trip, $trip, $trip]
                );
            }
            // A rider is busy only while they have something to deliver. One marked off work stays off.
            foreach (array_unique(array_filter([$riderId, (int) $order['assigned_rider_id']])) as $r) {
                dbExecute("UPDATE delivery_riders SET availability = IF((SELECT COUNT(*) FROM shop_orders WHERE assigned_rider_id = ? AND order_status IN ('assigned_to_rider', 'out_for_delivery')) > 0, 'busy', 'available') WHERE id = ? AND availability IN ('available', 'busy')", [$r, $r]);
            }
            $pdo->commit();
        } catch (Throwable $problem) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $problem;
        }
        if ($status === $order['order_status']) return;
        logAction('Drinks order changed', 'Order ' . $order['order_number'] . ': ' . strtolower(uthenga_shop_status_label($status)));
        $said = uthenga_shop_order_news($status);
        if ($said !== '' && !empty($order['user_id'])) uthenga_shop_notify_user((string) $order['user_id'], 'shop', 'Your drinks order', 'Order ' . $order['order_number'] . ' ' . $said);
    }
}

if (!function_exists('uthenga_shop_restore_stock')) {
    // Reverses the atomic decrement made at order-creation time when a "Pay
    // Online" order's payment never clears — mirrors the accommodation hold
    // release pattern (stock was reserved, not yet actually sold).
    function uthenga_shop_restore_stock(int $orderId): void {
        if ($orderId <= 0) {
            return;
        }
        $items = dbQuery('SELECT product_id, quantity FROM shop_order_items WHERE order_id = ?', [$orderId]);
        foreach ($items as $item) {
            dbExecute(
                'UPDATE shop_products SET stock_quantity = stock_quantity + ?, status = IF(status = "out_of_stock", "active", status) WHERE id = ?',
                [(int) $item['quantity'], (int) $item['product_id']]
            );
        }
    }
}

if (!function_exists('uthenga_shop_confirm_payment')) {
    function uthenga_shop_confirm_payment(array $order, array $payment = [], array $gatewayPayload = [], string $status = 'paid'): void {
        $orderId = (int) ($order['id'] ?? 0);
        if ($orderId <= 0) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        dbExecute(
            "UPDATE shop_orders
             SET payment_status = 'paid',
                 order_status = CASE WHEN order_status IN ('cancelled', 'delivered') THEN order_status ELSE 'confirmed' END,
                 confirmed_at = COALESCE(confirmed_at, NOW()),
                 updated_at = NOW()
             WHERE id = ?",
            [$orderId]
        );

        if (!empty($payment)) {
            $paymentId = (int) ($payment['id'] ?? 0);
            $paymentReference = (string) ($payment['payment_reference'] ?? '');
            $payloadJson = !empty($gatewayPayload) ? json_encode($gatewayPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

            if ($paymentId > 0) {
                dbExecute(
                    "UPDATE shop_payments
                     SET payment_status = ?,
                         paid_at = COALESCE(paid_at, ?),
                         gateway_payload = COALESCE(?, gateway_payload),
                         updated_at = NOW()
                     WHERE id = ?",
                    [$status === 'paid' ? 'paid' : $status, $now, $payloadJson, $paymentId]
                );
            } elseif ($paymentReference !== '') {
                dbExecute(
                    "UPDATE shop_payments
                     SET payment_status = ?,
                         paid_at = COALESCE(paid_at, ?),
                         gateway_payload = COALESCE(?, gateway_payload),
                         updated_at = NOW()
                     WHERE payment_reference = ?",
                    [$status === 'paid' ? 'paid' : $status, $now, $payloadJson, $paymentReference]
                );
            }
        }

        if (!empty($order['user_id'])) {
            uthenga_shop_notify_user((string) $order['user_id'], 'shop', 'Payment Confirmed', 'Your order ' . ($order['order_number'] ?? '') . ' has been paid successfully.');
        }
        uthenga_shop_notify_admins('Shop Payment Confirmed', 'Payment for order ' . ($order['order_number'] ?? '') . ' has been confirmed.');
    }
}

if (!function_exists('uthenga_shop_delivery_fee')) {
    function uthenga_shop_delivery_fee(float $subtotal): float {
        $settings = uthenga_shop_settings();
        $threshold = (float) ($settings['free_delivery_threshold_mwk'] ?? 0);
        if ($threshold > 0 && $subtotal >= $threshold) {
            return 0.0;
        }
        return (float) ($settings['delivery_fee_mwk'] ?? 0);
    }
}

if (!function_exists('uthenga_shop_tax_amount')) {
    function uthenga_shop_tax_amount(float $subtotal): float {
        $settings = uthenga_shop_settings();
        $rate = (float) ($settings['tax_rate_percent'] ?? 0);
        if ($rate <= 0) {
            return 0.0;
        }
        return round($subtotal * ($rate / 100), 2);
    }
}

if (!function_exists('uthenga_shop_order_totals')) {
    function uthenga_shop_order_totals(array $cartItems): array {
        $subtotal = 0.0;
        foreach ($cartItems as $item) {
            $subtotal += (float) ($item['line_total'] ?? 0);
        }

        $deliveryFee = uthenga_shop_delivery_fee($subtotal);
        $taxAmount = uthenga_shop_tax_amount($subtotal);
        $discountAmount = 0.0;
        $total = max(0, $subtotal + $deliveryFee + $taxAmount - $discountAmount);

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'total' => $total,
        ];
    }
}

/**
 * Creates a real shop_orders/shop_order_items/shop_payments record from the
 * given cart items and customer details — the exact same logic
 * shop-checkout.php's own form handler used to run inline, extracted so a
 * JSON API (api/shop/checkout.php) can drive the same real order-creation
 * path without duplicating it. Clears the cart on success; does not redirect
 * or render anything (caller's responsibility). Returns
 * ['success'=>bool, 'error'=>?string, 'order_number'=>?string, 'order_id'=>?int,
 *  'total'=>?float, 'payment_method'=>?string, 'requires_payment'=>?bool].
 */
if (!function_exists('uthenga_shop_create_order_from_cart')) {
    function uthenga_shop_create_order_from_cart(array $cartItems, array $details): array {
        if (empty($cartItems)) {
            return ['success' => false, 'error' => 'Your cart is empty.'];
        }
        // Checked here, not on the page, so no form or API can skip it.
        $isAlcohol = uthenga_shop_has_alcohol($cartItems);
        if ($isAlcohol && empty($details['age_confirmed'])) {
            return ['success' => false, 'error' => 'Alcohol is only for people aged 18 or over. Confirm your age to order it.'];
        }

        $customerName = trim((string) ($details['customer_name'] ?? ''));
        $customerEmail = trim((string) ($details['customer_email'] ?? ''));
        $customerPhone = trim((string) ($details['customer_phone'] ?? ''));
        $deliveryAddress = trim((string) ($details['delivery_address'] ?? ''));
        $deliveryInstructions = trim((string) ($details['delivery_instructions'] ?? ''));
        if ($isAlcohol) $deliveryInstructions = trim('Contains alcohol: check ID, 18+. ' . $deliveryInstructions);
        $preferredDeliveryTime = trim((string) ($details['preferred_delivery_time'] ?? ''));
        $paymentMethod = trim((string) ($details['payment_method'] ?? 'cash_on_delivery'));
        $userId = trim((string) ($details['user_id'] ?? ''));

        if (strlen($customerName) < 2) {
            return ['success' => false, 'error' => 'Please enter your full name.'];
        }
        if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Please enter a valid email address.'];
        }
        if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $customerPhone)) {
            return ['success' => false, 'error' => 'Please enter a valid phone number.'];
        }
        if (strlen($deliveryAddress) < 6) {
            return ['success' => false, 'error' => 'Please enter a full delivery address.'];
        }
        if (!in_array($paymentMethod, array_keys(uthenga_shop_payment_methods_map()), true)) {
            return ['success' => false, 'error' => 'Please choose a valid payment method.'];
        }

        $totals = uthenga_shop_order_totals($cartItems);
        $paymentState = uthenga_shop_payment_method_state($paymentMethod);
        $paymentReference = $paymentState['reference_prefix'] . strtoupper(bin2hex(random_bytes(4)));
        $orderNumber = uthenga_shop_order_number();
        $sessionToken = uthenga_shop_session_token();

        try {
            $ownsTransaction = uthenga_db_is_available() && !empty($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO && !$GLOBALS['pdo']->inTransaction();
            if ($ownsTransaction) {
                $GLOBALS['pdo']->beginTransaction();
            }

            dbExecute(
                'INSERT INTO shop_orders (order_number, user_id, customer_name, customer_email, customer_phone, delivery_address, delivery_instructions, preferred_delivery_time, subtotal, delivery_fee, discount_amount, tax_amount, total_amount, currency, payment_method, payment_status, order_status, fulfillment_status, session_token, placed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [
                    $orderNumber,
                    $userId !== '' ? $userId : null,
                    $customerName,
                    $customerEmail,
                    $customerPhone,
                    $deliveryAddress,
                    $deliveryInstructions !== '' ? $deliveryInstructions : null,
                    $preferredDeliveryTime !== '' ? $preferredDeliveryTime : null,
                    $totals['subtotal'],
                    $totals['delivery_fee'],
                    $totals['discount_amount'],
                    $totals['tax_amount'],
                    $totals['total'],
                    APP_CURRENCY,
                    $paymentMethod,
                    $paymentState['order_payment_status'],
                    'pending',
                    'pending',
                    $sessionToken,
                ]
            );

            $orderId = (int) dbLastId();
            foreach ($cartItems as $item) {
                dbExecute(
                    'INSERT INTO shop_order_items (order_id, product_id, product_name, sku, unit_price, quantity, line_total, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $orderId,
                        (int) ($item['id'] ?? 0),
                        (string) ($item['name'] ?? ''),
                        (string) ($item['sku'] ?? ''),
                        (float) ($item['unit_price'] ?? 0),
                        (int) ($item['quantity'] ?? 1),
                        (float) ($item['line_total'] ?? 0),
                        (uthenga_shop_product_image_urls($item)[0] ?? $item['primary_image_url'] ?? null),
                    ]
                );

                // Two people can want the last bottle. Only one of these updates can succeed.
                $wanted = (int) ($item['quantity'] ?? 1);
                if (dbExecuteAffected('UPDATE shop_products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?', [$wanted, (int) ($item['id'] ?? 0), $wanted]) !== 1) {
                    throw new UthengaShopShortage('Someone just bought some of the ' . ($item['name'] ?? 'drinks') . ' and there is not enough left. Check your cart and try again.');
                }
                dbExecute('UPDATE shop_products SET status = "out_of_stock" WHERE id = ? AND stock_quantity <= 0', [(int) ($item['id'] ?? 0)]);
            }

            dbExecute(
                'INSERT INTO shop_payments (order_id, payment_method, provider, payment_reference, amount, currency, payment_status, gateway_payload, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $orderId,
                    $paymentMethod,
                    $paymentState['provider'],
                    $paymentReference,
                    $totals['total'],
                    APP_CURRENCY,
                    $paymentState['payment_status'],
                    json_encode([
                        'method' => $paymentMethod,
                        'order_number' => $orderNumber,
                        'payment_reference' => $paymentReference,
                        'initial_state' => $paymentState,
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    null,
                ]
            );

            if ($userId !== '') {
                uthenga_shop_notify_user($userId, 'shop', 'Order Placed', 'Your order ' . $orderNumber . ' has been placed successfully.');
            }
            uthenga_shop_notify_admins('New Shop Order', 'Order ' . $orderNumber . ' has been placed by ' . $customerName . '.');

            if ($ownsTransaction && $GLOBALS['pdo']->inTransaction()) {
                $GLOBALS['pdo']->commit();
            }

            uthenga_shop_cart_clear();

            return [
                'success'          => true,
                'order_id'         => $orderId,
                'order_number'     => $orderNumber,
                'total'            => (float) $totals['total'],
                'payment_method'   => $paymentMethod,
                'requires_payment' => $paymentMethod === 'pay_online',
            ];
        } catch (UthengaShopShortage $e) {
            if ($GLOBALS['pdo']->inTransaction()) $GLOBALS['pdo']->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if (!empty($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO && $GLOBALS['pdo']->inTransaction()) {
                $GLOBALS['pdo']->rollBack();
            }
            error_log('[uthenga_shop_create_order_from_cart] ' . $e->getMessage());
            return ['success' => false, 'error' => 'Unable to place the order right now. Please try again.'];
        }
    }
}

if (!function_exists('uthenga_shop_pdf_ascii')) {
    function uthenga_shop_pdf_ascii(string $text): string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        }

        $text = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $text) ?: '';
        return $text;
    }
}

if (!function_exists('uthenga_shop_pdf_escape')) {
    function uthenga_shop_pdf_escape(string $text): string {
        $text = uthenga_shop_pdf_ascii($text);
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $text);
    }
}

if (!function_exists('uthenga_shop_pdf_wrap')) {
    function uthenga_shop_pdf_wrap(string $text, int $maxChars): array {
        $text = uthenga_shop_pdf_ascii($text);
        if ($text === '') {
            return [''];
        }

        $maxChars = max(20, $maxChars);
        $wrapped = wordwrap($text, $maxChars, "\n", true);
        return explode("\n", $wrapped);
    }
}

if (!function_exists('uthenga_shop_pdf_text_block')) {
    function uthenga_shop_pdf_text_block(array &$lines, float $x, float $y, string $text, int $fontSize = 11, string $font = 'F1'): float {
        $lines[] = sprintf('BT /%s %d Tf %.2f %.2f Td (%s) Tj ET', $font, $fontSize, $x, $y, uthenga_shop_pdf_escape($text));
        return $y - ($fontSize + 3);
    }
}

if (!function_exists('uthenga_shop_pdf_multiline_block')) {
    function uthenga_shop_pdf_multiline_block(array &$lines, float $x, float $y, string $text, int $fontSize = 11, int $maxChars = 80, string $font = 'F1'): float {
        $wrapped = uthenga_shop_pdf_wrap($text, $maxChars);
        foreach ($wrapped as $line) {
            $y = uthenga_shop_pdf_text_block($lines, $x, $y, $line, $fontSize, $font);
        }
        return $y;
    }
}

if (!function_exists('uthenga_shop_generate_receipt_pdf')) {
    function uthenga_shop_generate_receipt_pdf(array $order, array $items, ?array $payment = null, ?array $deliveryStatus = null, ?array $rider = null): string {
        $pageWidth = 595.28;
        $pageHeight = 841.89;
        $margin = 42.0;
        $yStart = $pageHeight - $margin;
        $pages = [];
        $lines = [];

        $newPage = static function () use (&$pages, &$lines): void {
            if (!empty($lines)) {
                $pages[] = $lines;
            }
            $lines = [];
        };

        $ensureSpace = static function (float &$y, float $needed) use (&$newPage, $margin): void {
            if ($y - $needed < $margin) {
                $newPage();
                $y = 800.0;
            }
        };

        $y = $yStart;
        $orderNumber = (string) ($order['order_number'] ?? 'SO-RECEIPT');
        $customerName = (string) ($order['customer_name'] ?? 'Customer');
        $paymentLabel = (string) (($payment['provider'] ?? $payment['payment_method'] ?? $order['payment_method'] ?? 'N/A'));
        $orderStatus = (string) ($order['order_status'] ?? 'pending');
        $paymentStatus = (string) ($order['payment_status'] ?? 'pending');
        $orderStatusLabel = uthenga_shop_status_label($orderStatus);
        $paymentStatusLabel = uthenga_shop_status_label($paymentStatus);
        $orderStatusHint = uthenga_shop_status_hint($orderStatus);
        $paymentStatusHint = uthenga_shop_status_hint($paymentStatus);

        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'UTHENGA SHOP RECEIPT', 18, 'F2');
        $y -= 4;
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Receipt No: ' . $orderNumber, 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Customer: ' . $customerName, 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Order Date: ' . (string) ($order['placed_at'] ?? date('Y-m-d H:i:s')), 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Payment Method: ' . $paymentLabel, 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Order Status: ' . $orderStatusLabel, 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Order Note: ' . $orderStatusHint, 10, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Payment Status: ' . $paymentStatusLabel, 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Payment Note: ' . $paymentStatusHint, 10, 'F1');
        $y -= 6;
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Order Summary', 13, 'F2');
        $y -= 2;

        foreach ($items as $item) {
            $label = (string) ($item['product_name'] ?? $item['name'] ?? 'Item');
            $quantity = (int) ($item['quantity'] ?? 1);
            $amount = uthenga_shop_money((float) ($item['line_total'] ?? 0));
            $leftText = $label . ' x ' . $quantity;
            $wrappedLeft = uthenga_shop_pdf_wrap($leftText, 48);
            $rowHeight = max(1, count($wrappedLeft)) * 14 + 2;
            $ensureSpace($y, $rowHeight + 8);

            $startY = $y;
            foreach ($wrappedLeft as $idx => $line) {
                $y = uthenga_shop_pdf_text_block($lines, $margin, $y, $line, 11, 'F1');
            }
            $rightY = $startY - 11;
            $lines[] = sprintf('BT /F2 11 Tf %.2f %.2f Td (%s) Tj ET', 500.0, $rightY, uthenga_shop_pdf_escape($amount));
            $y = min($y, $startY - $rowHeight);
        }

        $ensureSpace($y, 120);
        $y -= 4;
        $summaryRows = [
            'Subtotal' => uthenga_shop_money((float) ($order['subtotal'] ?? 0)),
            'Delivery Fee' => uthenga_shop_money((float) ($order['delivery_fee'] ?? 0)),
            'Tax' => uthenga_shop_money((float) ($order['tax_amount'] ?? 0)),
            'Discount' => '-' . uthenga_shop_money((float) ($order['discount_amount'] ?? 0)),
            'Total' => uthenga_shop_money((float) ($order['total_amount'] ?? 0)),
        ];

        foreach ($summaryRows as $label => $value) {
            $font = $label === 'Total' ? 'F2' : 'F1';
            $fontSize = $label === 'Total' ? 12 : 11;
            $y = uthenga_shop_pdf_text_block($lines, $margin, $y, $label, $fontSize, $font);
            $lines[] = sprintf('BT /%s %d Tf %.2f %.2f Td (%s) Tj ET', $font, $fontSize, 500.0, $y + $fontSize + 3, uthenga_shop_pdf_escape($value));
        }

        $ensureSpace($y, 110);
        $y -= 6;
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Delivery & Tracking', 13, 'F2');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Placed: ' . (string) ($order['placed_at'] ?? 'Pending'), 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Confirmed: ' . (string) ($order['confirmed_at'] ?? 'Pending'), 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Prepared: ' . (string) ($order['prepared_at'] ?? 'Pending'), 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Dispatched: ' . (string) ($order['dispatched_at'] ?? 'Pending'), 11, 'F1');
        $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Delivered: ' . (string) ($order['delivered_at'] ?? 'Pending'), 11, 'F1');

        $address = (string) ($order['delivery_address'] ?? '');
        if ($address !== '') {
            $ensureSpace($y, 56);
            $y -= 4;
            $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Delivery Address', 13, 'F2');
            $y = uthenga_shop_pdf_multiline_block($lines, $margin, $y, $address, 11, 72, 'F1');
        }

        if (!empty($order['delivery_instructions'])) {
            $ensureSpace($y, 42);
            $y -= 4;
            $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Instructions', 13, 'F2');
            $y = uthenga_shop_pdf_multiline_block($lines, $margin, $y, (string) $order['delivery_instructions'], 11, 72, 'F1');
        }

        if (!empty($order['preferred_delivery_time'])) {
            $ensureSpace($y, 24);
            $y -= 4;
            $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Preferred Time: ' . (string) $order['preferred_delivery_time'], 11, 'F1');
        }

        if ($rider && !empty($rider['name'])) {
            $ensureSpace($y, 34);
            $y -= 4;
            $y = uthenga_shop_pdf_text_block($lines, $margin, $y, 'Rider', 13, 'F2');
            $y = uthenga_shop_pdf_text_block($lines, $margin, $y, (string) $rider['name'], 11, 'F1');
            if (!empty($rider['phone_number'])) {
                $y = uthenga_shop_pdf_text_block($lines, $margin, $y, (string) $rider['phone_number'], 11, 'F1');
            }
            if (!empty($rider['bike_registration'])) {
                $y = uthenga_shop_pdf_text_block($lines, $margin, $y, (string) $rider['bike_registration'], 11, 'F1');
            }
        }

        $lines[] = sprintf('BT /F1 9 Tf %.2f %.2f Td (%s) Tj ET', $margin, 24.0, uthenga_shop_pdf_escape('Generated by Uthenga Shop'));
        $pages[] = $lines;

        $objects = [];
        $objectId = 1;
        $catalogId = $objectId++;
        $pagesId = $objectId++;
        $fontRegularId = $objectId++;
        $fontBoldId = $objectId++;
        $pageIds = [];
        $contentIds = [];

        foreach ($pages as $pageLines) {
            $pageIds[] = $objectId++;
            $contentIds[] = $objectId++;
        }

        $objects[$fontRegularId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[$fontBoldId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        foreach ($pages as $index => $pageLines) {
            $content = implode("\n", $pageLines);
            $contentStream = "BT\n/F1 11 Tf\nET\n" . $content;
            $contentLength = strlen($contentStream);
            $contentId = $contentIds[$index];
            $pageId = $pageIds[$index];
            $objects[$contentId] = "<< /Length {$contentLength} >>\nstream\n{$contentStream}\nendstream";
            $objects[$pageId] = '<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 ' . $pageWidth . ' ' . $pageHeight . "] /Resources << /Font << /F1 {$fontRegularId} 0 R /F2 {$fontBoldId} 0 R >> >> /Contents {$contentId} 0 R >>";
        }

        $kids = implode(' ', array_map(static fn($id) => $id . ' 0 R', $pageIds));
        $objects[$pagesId] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageIds) . ' >>';
        $objects[$catalogId] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= sprintf("%010d %05d f \n", 0, 65535);
        for ($i = 1; $i <= $maxId; $i++) {
            $offset = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d %05d n \n", $offset, 0);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . ' /Root ' . $catalogId . " 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF";

        return $pdf;
    }
}

if (!function_exists('uthenga_shop_order_news')) {
    /** What the customer is told when the shop moves an order on. */
    function uthenga_shop_order_news(string $status): string {
        return ['confirmed' => 'is confirmed.', 'preparing' => 'is being packed.', 'assigned_to_rider' => 'has a rider.', 'out_for_delivery' => 'is on its way. Have your ID ready if it has alcohol in it.', 'delivered' => 'has been delivered. Enjoy.', 'cancelled' => 'was cancelled.'][$status] ?? '';
    }
}

if (!function_exists('uthenga_shop_notify_user')) {
    function uthenga_shop_notify_user(string $userId, string $type, string $title, string $message): void {
        if (!uthenga_table_exists('notifications')) {
            return;
        }

        try {
            dbExecute(
                'INSERT INTO notifications (user_id, type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())',
                [$userId, $type, $title, $message]
            );
            uthenga_notices_soon();
        } catch (Throwable $e) {
            try {
                dbExecute(
                    'INSERT INTO notifications (user_id, message, is_read, created_at) VALUES (?, ?, 0, NOW())',
                    [$userId, $title . ': ' . $message]
                );
            } catch (Throwable $ignored) {
            }
        }
    }
}

if (!function_exists('uthenga_shop_notify_admins')) {
    function uthenga_shop_notify_admins(string $title, string $message): void {
        if (!uthenga_table_exists('notifications')) {
            return;
        }

        try {
            $admins = dbQuery("SELECT id FROM users WHERE role IN ('Administrator','Super Administrator')");
            foreach ($admins as $admin) {
                if (!empty($admin['id'])) {
                    uthenga_shop_notify_user((string) $admin['id'], 'shop', $title, $message);
                }
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('uthenga_shop_status_badge')) {
    function uthenga_shop_status_badge(string $status): string {
        $status = strtolower(trim($status));
        return match ($status) {
            'delivered', 'completed', 'paid', 'confirmed', 'active', 'authorized' => 'badge-approved',
            'cancelled', 'failed', 'refunded', 'inactive', 'archived' => 'badge-cancelled',
            'pending', 'draft', 'preparing', 'assigned', 'assigned_to_rider', 'out_for_delivery', 'busy' => 'badge-pending',
            default => 'badge-confirmed',
        };
    }
}

if (!function_exists('uthenga_shop_status_label')) {
    function uthenga_shop_status_label(string $status): string {
        $status = strtolower(trim($status));
        return match ($status) {
            'pending' => 'Pending',
            'processing' => 'Processing',
            'authorized' => 'Authorized',
            'paid' => 'Paid',
            'confirmed' => 'Confirmed',
            'preparing' => 'Preparing',
            'assigned', 'assigned_to_rider' => 'Assigned to Rider',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'failed' => 'Failed',
            'refunded' => 'Refunded',
            'partially_paid' => 'Partially Paid',
            'completed' => 'Completed',
            'draft' => 'Draft',
            default => ucwords(str_replace(['_', '-'], ' ', $status)),
        };
    }
}

if (!function_exists('uthenga_shop_status_hint')) {
    function uthenga_shop_status_hint(string $status): string {
        $status = strtolower(trim($status));
        return match ($status) {
            'pending' => 'Waiting for confirmation or payment clearance.',
            'processing' => 'Payment is being verified by the gateway.',
            'authorized' => 'Payment has been approved and is awaiting final capture or staff confirmation.',
            'paid' => 'Payment has been received.',
            'confirmed' => 'Order has been confirmed by the shop.',
            'preparing' => 'The order is being prepared for dispatch.',
            'assigned', 'assigned_to_rider' => 'A rider has been assigned.',
            'out_for_delivery' => 'The rider is currently on the way.',
            'delivered' => 'The order has been completed successfully.',
            'cancelled' => 'The order was cancelled.',
            'failed' => 'The payment attempt failed.',
            'refunded' => 'The payment was refunded.',
            'partially_paid' => 'Only part of the total has been paid so far.',
            default => 'Current system status.',
        };
    }
}

if (!function_exists('uthenga_shop_order_by_number')) {
    function uthenga_shop_order_by_number(string $orderNumber): ?array {
        if (!uthenga_table_exists('shop_orders')) {
            return null;
        }

        $order = dbQueryOne('SELECT * FROM shop_orders WHERE order_number = ? LIMIT 1', [$orderNumber]);
        return $order ?: null;
    }
}

if (!function_exists('uthenga_shop_order_items')) {
    function uthenga_shop_order_items(int $orderId): array {
        if (!uthenga_table_exists('shop_order_items')) {
            return [];
        }

        return dbQuery(
            'SELECT * FROM shop_order_items WHERE order_id = ? ORDER BY id ASC',
            [$orderId]
        );
    }
}

if (!function_exists('uthenga_shop_riders')) {
    function uthenga_shop_riders(bool $onlyAvailable = false): array {
        if (!uthenga_table_exists('delivery_riders')) {
            return [];
        }

        $sql = 'SELECT * FROM delivery_riders';
        if ($onlyAvailable) {
            $sql .= " WHERE status = 'active' AND availability = 'available'";
        }
        $sql .= ' ORDER BY name ASC';
        return dbQuery($sql);
    }
}

if (!function_exists('uthenga_shop_cancel_order')) {
    function uthenga_shop_cancel_order(int $orderId, string $userId = ''): array {
        $order = dbQueryOne('SELECT * FROM shop_orders WHERE id = ? LIMIT 1', [$orderId]);
        if (!$order) {
            return ['ok' => false, 'message' => 'Order not found.'];
        }

        if ($userId !== '' && (string) ($order['user_id'] ?? '') !== $userId) {
            return ['ok' => false, 'message' => 'You cannot cancel this order.'];
        }

        $status = strtolower((string) ($order['order_status'] ?? 'pending'));
        if (!in_array($status, ['pending', 'confirmed', 'preparing'], true)) {
            return ['ok' => false, 'message' => 'This order can no longer be cancelled.'];
        }
        // Cancelling does not send money back by itself, so a paid order needs a person.
        if (strtolower((string) $order['payment_status']) === 'paid') {
            return ['ok' => false, 'message' => 'You have paid for this order. Contact us to cancel it, so that we can send your money back.'];
        }

        if (dbExecuteAffected("UPDATE shop_orders SET order_status = 'cancelled', fulfillment_status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND order_status IN ('pending','confirmed','preparing')", [$orderId]) !== 1) {
            return ['ok' => false, 'message' => 'This order can no longer be cancelled.'];
        }
        uthenga_shop_restore_stock($orderId);

        if (!empty($order['user_id'])) {
            uthenga_shop_notify_user((string) $order['user_id'], 'shop', 'Order Cancelled', 'Your order ' . ($order['order_number'] ?? '') . ' has been cancelled.');
        }
        uthenga_shop_notify_admins('Order Cancelled', 'Order ' . ($order['order_number'] ?? '') . ' was cancelled by the customer or staff.');

        return ['ok' => true, 'message' => 'Order cancelled.'];
    }
}
