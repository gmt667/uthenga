-- More of the waters people ask for. The makers do not publish shop prices, so every price here is an
-- estimate the shop must confirm in admin/shop-prices.php. Red Deer waits, unseen, for its price.
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-DZALA-500', 'Dzalanyama Water 500ml', 'dzalanyama-water-500ml', 'Dzalanyama', '500ml bottle', 'Bottled in Lilongwe by Lilongwe Water Board.', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-DZALA-500' OR p.name = 'Dzalanyama Water 500ml' OR p.slug = 'dzalanyama-water-500ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-NYIKA-500', 'Nyika Water 500ml', 'nyika-water-500ml', 'Nyika', '500ml bottle', 'Still water from Universal Industries.', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-NYIKA-500' OR p.name = 'Nyika Water 500ml' OR p.slug = 'nyika-water-500ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-NYIKA-2L', 'Nyika Water 2L', 'nyika-water-2l', 'Nyika', '2L bottle', 'Still water from Universal Industries.', 2500, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-NYIKA-2L' OR p.name = 'Nyika Water 2L' OR p.slug = 'nyika-water-2l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-NYIKA-5L', 'Nyika Water 5L', 'nyika-water-5l', 'Nyika', '5L bottle', 'Still water from Universal Industries.', 4500, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-NYIKA-5L' OR p.name = 'Nyika Water 5L' OR p.slug = 'nyika-water-5l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-COOL-300', 'Cool Drop Water 300ml', 'cool-drop-water-300ml', 'Cool Drop', '300ml bottle', 'Purified still water, bottled at Six Miles, Lilongwe.', 850, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-COOL-300' OR p.name = 'Cool Drop Water 300ml' OR p.slug = 'cool-drop-water-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-COOL-500', 'Cool Drop Water 500ml', 'cool-drop-water-500ml', 'Cool Drop', '500ml bottle', 'Purified still water, bottled at Six Miles, Lilongwe.', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-COOL-500' OR p.name = 'Cool Drop Water 500ml' OR p.slug = 'cool-drop-water-500ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-COOL-1L', 'Cool Drop Water 1L', 'cool-drop-water-1l', 'Cool Drop', '1L bottle', 'Purified still water, bottled at Six Miles, Lilongwe.', 1600, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-COOL-1L' OR p.name = 'Cool Drop Water 1L' OR p.slug = 'cool-drop-water-1l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-COOL-5L', 'Cool Drop Water 5L', 'cool-drop-water-5l', 'Cool Drop', '5L bottle', 'Purified still water, bottled at Six Miles, Lilongwe.', 4500, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-COOL-5L' OR p.name = 'Cool Drop Water 5L' OR p.slug = 'cool-drop-water-5l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, short_description, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SPIRIT-REDDEER', 'Red Deer', 'red-deer', 'Red Deer', 'bottle', NULL, 0, 0, 6, 1, 'draft', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SPIRIT-REDDEER' OR p.name = 'Red Deer' OR p.slug = 'red-deer') LIMIT 1;
