-- The drinks shop's starting shelves. Prices marked checked are the maker's published retail
-- prices (Castel Malawi RRP, December 2025; Sobo squash, November 2025). The rest are estimates
-- that the shop must confirm. Nothing already on the shelves is changed.
INSERT IGNORE INTO shop_categories (name, slug, sort_order, is_active) VALUES
  ('Wine','wine',10,1),('Beer','beer',20,1),('Spirits','spirits',30,1),('Soft Drinks','soft-drinks',40,1),
  ('Water','water',50,1),('Juice','juice',60,1),('Energy Drinks','energy-drinks',70,1),('Ciders & RTDs','ciders-rtds',80,1);

INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-KK-330', 'Kuche Kuche 330ml', 'kuche-kuche-330ml', 'Kuche Kuche', '330ml bottle', 2800, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-KK-330' OR p.name = 'Kuche Kuche 330ml' OR p.slug = 'kuche-kuche-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CASTEL-330', 'Castel Beer 330ml', 'castel-beer-330ml', 'Castel', '330ml bottle', 2600, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CASTEL-330' OR p.name = 'Castel Beer 330ml' OR p.slug = 'castel-beer-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-DOPPEL-330', 'Doppel Munich 330ml', 'doppel-munich-330ml', 'Doppel', '330ml bottle', 2600, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-DOPPEL-330' OR p.name = 'Doppel Munich 330ml' OR p.slug = 'doppel-munich-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-SAPITWA-330', 'Sapitwa 330ml', 'sapitwa-330ml', 'Sapitwa', '330ml bottle', 2500, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-SAPITWA-330' OR p.name = 'Sapitwa 330ml' OR p.slug = 'sapitwa-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CGREEN-330', 'Carlsberg Green 330ml', 'carlsberg-green-330ml', 'Carlsberg', '330ml bottle', 3200, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CGREEN-330' OR p.name = 'Carlsberg Green 330ml' OR p.slug = 'carlsberg-green-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CSPEC-330', 'Carlsberg Special Brew 330ml', 'carlsberg-special-brew-330ml', 'Carlsberg', '330ml bottle', 3200, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CSPEC-330' OR p.name = 'Carlsberg Special Brew 330ml' OR p.slug = 'carlsberg-special-brew-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CSPEC-640', 'Carlsberg Special Brew 640ml', 'carlsberg-special-brew-640ml', 'Carlsberg', '640ml bottle', 4200, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CSPEC-640' OR p.name = 'Carlsberg Special Brew 640ml' OR p.slug = 'carlsberg-special-brew-640ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CHILL-330', 'Carlsberg Chill 330ml', 'carlsberg-chill-330ml', 'Carlsberg', '330ml bottle', 3700, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CHILL-330' OR p.name = 'Carlsberg Chill 330ml' OR p.slug = 'carlsberg-chill-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-HEIN-330', 'Heineken 330ml', 'heineken-330ml', 'Heineken', '330ml bottle', 5500, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-HEIN-330' OR p.name = 'Heineken 330ml' OR p.slug = 'heineken-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CLITE-340', 'Castle Lite 340ml', 'castle-lite-340ml', 'Castle', '340ml bottle', 5000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CLITE-340' OR p.name = 'Castle Lite 340ml' OR p.slug = 'castle-lite-340ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'BEER-CHIBUKU-1L', 'Chibuku Shake Shake 1L', 'chibuku-shake-shake-1l', 'Chibuku', '1L carton', 1200, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CHIBUKU-1L' OR p.name = 'Chibuku Shake Shake 1L' OR p.slug = 'chibuku-shake-shake-1l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'CIDER-POMME-330', 'Pomme Breeze 330ml', 'pomme-breeze-330ml', 'Pomme Breeze', '330ml bottle', 3500, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-POMME-330' OR p.name = 'Pomme Breeze 330ml' OR p.slug = 'pomme-breeze-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'CIDER-HDRY-330', 'Hunter''s Dry 330ml', 'hunters-dry-330ml', 'Hunter''s', '330ml bottle', 5000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-HDRY-330' OR p.name = 'Hunter''s Dry 330ml' OR p.slug = 'hunters-dry-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'CIDER-HGOLD-330', 'Hunter''s Gold 330ml', 'hunters-gold-330ml', 'Hunter''s', '330ml bottle', 5000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-HGOLD-330' OR p.name = 'Hunter''s Gold 330ml' OR p.slug = 'hunters-gold-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'CIDER-SAVANNA-330', 'Savanna Dry 330ml', 'savanna-dry-330ml', 'Savanna', '330ml bottle', 5500, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-SAVANNA-330' OR p.name = 'Savanna Dry 330ml' OR p.slug = 'savanna-dry-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'CIDER-SMICE-300', 'Smirnoff Ice 300ml', 'smirnoff-ice-300ml', 'Smirnoff', '300ml bottle', 5000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-SMICE-300' OR p.name = 'Smirnoff Ice 300ml' OR p.slug = 'smirnoff-ice-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'VODKA-MW-330', 'Malawi Vodka 330ml', 'malawi-vodka-330ml', 'Malawi Vodka', '330ml bottle', 7000, 24, 6, 1, 'active', 1 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'VODKA-MW-330' OR p.name = 'Malawi Vodka 330ml' OR p.slug = 'malawi-vodka-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'GIN-GORDONS-750', 'Gordon''s Dry Gin 750ml', 'gordons-dry-gin-750ml', 'Gordon''s', '750ml bottle', 45000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'GIN-GORDONS-750' OR p.name = 'Gordon''s Dry Gin 750ml' OR p.slug = 'gordons-dry-gin-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'VODKA-SMIRNOFF-750', 'Smirnoff Vodka 750ml', 'smirnoff-vodka-750ml', 'Smirnoff', '750ml bottle', 40000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'VODKA-SMIRNOFF-750' OR p.name = 'Smirnoff Vodka 750ml' OR p.slug = 'smirnoff-vodka-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WHISKY-JAMESON-750', 'Jameson Irish Whiskey 750ml', 'jameson-irish-whiskey-750ml', 'Jameson', '750ml bottle', 85000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JAMESON-750' OR p.name = 'Jameson Irish Whiskey 750ml' OR p.slug = 'jameson-irish-whiskey-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WHISKY-JWRED-750', 'Johnnie Walker Red Label 750ml', 'johnnie-walker-red-label-750ml', 'Johnnie Walker', '750ml bottle', 65000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JWRED-750' OR p.name = 'Johnnie Walker Red Label 750ml' OR p.slug = 'johnnie-walker-red-label-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'LIQ-AMARULA-750', 'Amarula Cream 750ml', 'amarula-cream-750ml', 'Amarula', '750ml bottle', 48000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'LIQ-AMARULA-750' OR p.name = 'Amarula Cream 750ml' OR p.slug = 'amarula-cream-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'RUM-CAPTAIN-750', 'Captain Morgan Spiced Rum 750ml', 'captain-morgan-spiced-rum-750ml', 'Captain Morgan', '750ml bottle', 45000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'RUM-CAPTAIN-750' OR p.name = 'Captain Morgan Spiced Rum 750ml' OR p.slug = 'captain-morgan-spiced-rum-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WINE-4STREET-750', '4th Street Sweet Red 750ml', '4th-street-sweet-red-750ml', '4th Street', '750ml bottle', 15000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'wine' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WINE-4STREET-750' OR p.name = '4th Street Sweet Red 750ml' OR p.slug = '4th-street-sweet-red-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WINE-4COUSINS-750', 'Four Cousins Sweet Rose 750ml', 'four-cousins-sweet-rose-750ml', 'Four Cousins', '750ml bottle', 15000, 24, 6, 1, 'active', 0 FROM shop_categories c
WHERE c.slug = 'wine' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WINE-4COUSINS-750' OR p.name = 'Four Cousins Sweet Rose 750ml' OR p.slug = 'four-cousins-sweet-rose-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-COKE-300', 'Coca-Cola 300ml', 'coca-cola-300ml', 'Coca-Cola', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-COKE-300' OR p.name = 'Coca-Cola 300ml' OR p.slug = 'coca-cola-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-PASSION-300', 'Fanta Passion 300ml', 'fanta-passion-300ml', 'Fanta', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-PASSION-300' OR p.name = 'Fanta Passion 300ml' OR p.slug = 'fanta-passion-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-PINE-300', 'Fanta Pineapple 300ml', 'fanta-pineapple-300ml', 'Fanta', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-PINE-300' OR p.name = 'Fanta Pineapple 300ml' OR p.slug = 'fanta-pineapple-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-CHERRY-300', 'Cherry Plum 300ml', 'cherry-plum-300ml', 'Sobo', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-CHERRY-300' OR p.name = 'Cherry Plum 300ml' OR p.slug = 'cherry-plum-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-COCOPINA-300', 'Cocopina 300ml', 'cocopina-300ml', 'Sobo', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-COCOPINA-300' OR p.name = 'Cocopina 300ml' OR p.slug = 'cocopina-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-GINGER-300', 'Ginger Ale 300ml', 'ginger-ale-300ml', 'Coca-Cola', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-GINGER-300' OR p.name = 'Ginger Ale 300ml' OR p.slug = 'ginger-ale-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-TONIC-300', 'Tonic Water 300ml', 'tonic-water-300ml', 'Schweppes', '300ml bottle', 1200, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-TONIC-300' OR p.name = 'Tonic Water 300ml' OR p.slug = 'tonic-water-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SODA-SODAW-300', 'Soda Water 300ml', 'soda-water-300ml', 'Schweppes', '300ml bottle', 1000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SODA-SODAW-300' OR p.name = 'Soda Water 300ml' OR p.slug = 'soda-water-300ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'SQUASH-SOBO-2L', 'Sobo Orange Squash 2L', 'sobo-orange-squash-2l', 'Sobo', '2L bottle', 10000, 24, 6, 0, 'active', 1 FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SQUASH-SOBO-2L' OR p.name = 'Sobo Orange Squash 2L' OR p.slug = 'sobo-orange-squash-2l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-QUENCH-500', 'Quench Water 500ml', 'quench-water-500ml', 'Quench', '500ml bottle', 600, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-QUENCH-500' OR p.name = 'Quench Water 500ml' OR p.slug = 'quench-water-500ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-QUENCH-1500', 'Quench Water 1.5L', 'quench-water-1-5l', 'Quench', '1.5L bottle', 1500, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-QUENCH-1500' OR p.name = 'Quench Water 1.5L' OR p.slug = 'quench-water-1-5l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'WATER-SPARK-500', 'Sparkling Water 500ml', 'sparkling-water-500ml', NULL, '500ml bottle', 1800, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-SPARK-500' OR p.name = 'Sparkling Water 500ml' OR p.slug = 'sparkling-water-500ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'JUICE-ORANGE-1L', 'Orange Juice 1L', 'orange-juice-1l', NULL, '1L carton', 5000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'juice' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'JUICE-ORANGE-1L' OR p.name = 'Orange Juice 1L' OR p.slug = 'orange-juice-1l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'JUICE-MANGO-1L', 'Mango Juice 1L', 'mango-juice-1l', NULL, '1L carton', 5000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'juice' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'JUICE-MANGO-1L' OR p.name = 'Mango Juice 1L' OR p.slug = 'mango-juice-1l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked)
SELECT c.id, 'ENERGY-REDBULL-250', 'Red Bull 250ml', 'red-bull-250ml', 'Red Bull', '250ml can', 5000, 24, 6, 0, 'active', 0 FROM shop_categories c
WHERE c.slug = 'energy-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'ENERGY-REDBULL-250' OR p.name = 'Red Bull 250ml' OR p.slug = 'red-bull-250ml') LIMIT 1;
