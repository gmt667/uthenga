-- Real shelf prices. Every price here was seen online on 2 January 2027, on Castel Malawi's own pages or in the
-- shops listed on market-forummw.com (Sana, Chipiku, Shopwise, Game, Food Lovers, Ware House Liquor Store). Where
-- several shops sell the drink it is the middle price. A price the office has already changed is left alone.
ALTER TABLE shop_products ADD COLUMN IF NOT EXISTS price_source VARCHAR(200) NULL AFTER price_checked;
ALTER TABLE shop_products ADD COLUMN IF NOT EXISTS image_note VARCHAR(120) NULL AFTER image_credit_url;

UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-KK-330' AND price = 2800;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-CASTEL-330' AND price = 2600;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-DOPPEL-330' AND price = 2600;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-CGREEN-330' AND price = 3200;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-CARL-GREEN-640' AND price = 4200;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-CSPEC-330' AND price = 3200;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-CSPEC-640' AND price = 4200;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BEER-CHILL-330' AND price = 3700;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'CIDER-POMME-330' AND price = 3000;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'GIN-MW-750' AND price = 27230;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'GIN-MW-330' AND price = 7060;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'VODKA-MW-750' AND price = 25210;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'VODKA-MW-330' AND price = 7060;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BRANDY-MW-750' AND price = 35300;
UPDATE shop_products SET price_checked = 1, price_source = 'Castel Malawi recommended price, 2 January 2027' WHERE sku = 'BRANDY-MW-330' AND price = 12100;
UPDATE shop_products SET price = 8725, compare_at_price = NULL, price_checked = 1, price_source = 'Chipiku Plus, 2 January 2027' WHERE sku = 'BEER-HEIN-330' AND price = 5500;
UPDATE shop_products SET price = 6620, compare_at_price = NULL, price_checked = 1, price_source = 'One of a 6 pack at K39,700, Ware House Liquor Store, Blantyre, 2 January 2027' WHERE sku = 'BEER-CLITE-340' AND price = 5000;
UPDATE shop_products SET price = 5880, compare_at_price = NULL, price_checked = 1, price_source = 'One of a 6 pack at K35,250, Ware House Liquor Store, Blantyre, 2 January 2027' WHERE sku = 'CIDER-HDRY-330' AND price = 5000;
UPDATE shop_products SET price = 5880, compare_at_price = NULL, price_checked = 1, price_source = 'One of a 6 pack at K35,250, Ware House Liquor Store, Blantyre, 2 January 2027' WHERE sku = 'CIDER-HGOLD-330' AND price = 5000;
UPDATE shop_products SET price = 8725, compare_at_price = NULL, price_checked = 1, price_source = 'Chipiku Plus, 2 January 2027' WHERE sku = 'RTD-BRUTAL-FRUIT' AND price = 18900;
UPDATE shop_products SET price = 31140, compare_at_price = NULL, price_checked = 1, price_source = 'Ware House Liquor Store, Blantyre, 2 January 2027' WHERE sku = 'GIN-GORDONS-750' AND price = 45000;
UPDATE shop_products SET price = 71000, compare_at_price = NULL, price_checked = 1, price_source = 'Chipiku Plus, 2 January 2027' WHERE sku = 'VODKA-SMIRNOFF-750' AND price = 40000;
UPDATE shop_products SET price = 64625, compare_at_price = NULL, price_checked = 1, price_source = 'Ware House Liquor Store, Blantyre, 2 January 2027' WHERE sku = 'LIQ-AMARULA-750' AND price = 48000;
UPDATE shop_products SET price = 5500, compare_at_price = NULL, price_checked = 1, price_source = 'Coca-Cola Beverages Malawi recommended price; Sana sells it at K5,495, 2 January 2027' WHERE sku = 'SODA-COKE-2L' AND price = 5200;
UPDATE shop_products SET price = 980, compare_at_price = NULL, price_checked = 1, price_source = 'Chipiku and Game, 2 January 2027' WHERE sku = 'SODA-COKE-300' AND price = 1000;
UPDATE shop_products SET price = 980, compare_at_price = NULL, price_checked = 1, price_source = 'Middle of 3 shop prices, K978 to K1,168, 2 January 2027' WHERE sku = 'SODA-FANTA-300' AND price = 1800;
UPDATE shop_products SET price = 1170, compare_at_price = NULL, price_checked = 1, price_source = 'Middle of 6 shop prices, K999 to K1,350, 2 January 2027' WHERE sku = 'SODA-PASSION-300' AND price = 1000;
UPDATE shop_products SET price = 1170, compare_at_price = NULL, price_checked = 1, price_source = 'Middle of 4 shop prices, K1,165 to K1,199, 2 January 2027' WHERE sku = 'SODA-PINE-300' AND price = 1000;
UPDATE shop_products SET price = 1350, compare_at_price = NULL, price_checked = 1, price_source = 'Ekhaya Farm Foods, 2 January 2027' WHERE sku = 'SODA-SPRITE-300' AND price = 1800;
UPDATE shop_products SET price = 1000, compare_at_price = NULL, price_checked = 1, price_source = 'Middle of 7 shop prices, K870 to K1,350, 2 January 2027' WHERE sku = 'SODA-CHERRY-300' AND price = 1000;
UPDATE shop_products SET price = 1020, compare_at_price = NULL, price_checked = 1, price_source = 'Middle of 6 shop prices, K995 to K1,168, 2 January 2027' WHERE sku = 'SODA-COCOPINA-300' AND price = 1000;
UPDATE shop_products SET price = 11400, compare_at_price = NULL, price_checked = 1, price_source = 'Middle of 13 shop prices, K9,995 to K11,950, 2 January 2027' WHERE sku = 'SQUASH-SOBO-2L' AND price = 10000;
UPDATE shop_products SET price = 650, compare_at_price = NULL, price_checked = 1, price_source = 'Shopwise, 2 January 2027' WHERE sku = 'WATER-NYIKA-500' AND price = 1000;
UPDATE shop_products SET price = 570, compare_at_price = NULL, price_checked = 1, price_source = 'Game, K550 and K590, 2 January 2027' WHERE sku = 'WATER-QUENCH-500' AND price = 600;
UPDATE shop_products SET price = 850, compare_at_price = NULL, price_checked = 1, price_source = 'Add 2 Cart Malawi, 2 January 2027' WHERE sku = 'WATER-COOL-300' AND price = 850;

UPDATE shop_products SET name = 'Sobo Ginger 300ml', brand = 'Sobo', price = 910, price_checked = 1, price_source = 'Middle of 4 shop prices, K870 to K995, 2 January 2027' WHERE sku = 'SODA-GINGER-300' AND name = 'Ginger Ale 300ml' AND price = 1000;
UPDATE shop_products SET name = 'Enjoy Orange Juice 1L', brand = 'Enjoy', price = 2920, price_checked = 1, price_source = 'Middle of 6 shop prices, K2,835 to K2,949, 2 January 2027' WHERE sku = 'JUICE-ORANGE-1L' AND name = 'Orange Juice 1L' AND price = 5000;
UPDATE shop_products SET name = 'Enjoy Mango Juice 1L', brand = 'Enjoy', price = 2940, price_checked = 1, price_source = 'Middle of 10 shop prices, K2,895 to K3,550, 2 January 2027' WHERE sku = 'JUICE-MANGO-1L' AND name = 'Mango Juice 1L' AND price = 5000;

-- Drinks from outside Malawi that shops here sell, and a few local ones that were missing.
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-HEIN-6', 'Heineken 6 Pack', 'heineken-6-pack', 'Heineken', '6 pack', 39700, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-HEIN-6' OR p.name = 'Heineken 6 Pack' OR p.slug = 'heineken-6-pack') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-WINDHOEK-330', 'Windhoek Lager 330ml', 'windhoek-lager-330ml', 'Windhoek', '330ml bottle', 8725, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-WINDHOEK-330' OR p.name = 'Windhoek Lager 330ml' OR p.slug = 'windhoek-lager-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-AMSTEL-330', 'Amstel Lager 330ml', 'amstel-lager-330ml', 'Amstel', '330ml bottle', 9000, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-AMSTEL-330' OR p.name = 'Amstel Lager 330ml' OR p.slug = 'amstel-lager-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-BUD-330', 'Budweiser 330ml', 'budweiser-330ml', 'Budweiser', '330ml bottle', 8725, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-BUD-330' OR p.name = 'Budweiser 330ml' OR p.slug = 'budweiser-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-MILLER-330', 'Miller 330ml', 'miller-330ml', 'Miller', '330ml bottle', 8725, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-MILLER-330' OR p.name = 'Miller 330ml' OR p.slug = 'miller-330ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-CFREE-340', 'Castle Free Alcohol Free 340ml', 'castle-free-alcohol-free-340ml', 'Castle', '340ml bottle', 8725, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'beer' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-CFREE-340' OR p.name = 'Castle Free Alcohol Free 340ml' OR p.slug = 'castle-free-alcohol-free-340ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'BEER-FFISH-6', 'Flying Fish Pressed Lemon 6 Pack', 'flying-fish-pressed-lemon-6-pack', 'Flying Fish', '6 pack', 39700, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'BEER-FFISH-6' OR p.name = 'Flying Fish Pressed Lemon 6 Pack' OR p.slug = 'flying-fish-pressed-lemon-6-pack') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'CIDER-HDRY-6', 'Hunter''s Dry 6 Pack', 'hunters-dry-6-pack', 'Hunter''s', '6 pack', 35250, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-HDRY-6' OR p.name = 'Hunter''s Dry 6 Pack' OR p.slug = 'hunters-dry-6-pack') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'CIDER-HGOLD-6', 'Hunter''s Gold 6 Pack', 'hunters-gold-6-pack', 'Hunter''s', '6 pack', 35250, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-HGOLD-6' OR p.name = 'Hunter''s Gold 6 Pack' OR p.slug = 'hunters-gold-6-pack') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'CIDER-STRONGBOW-440', 'Strongbow Gold Apple 440ml', 'strongbow-gold-apple-440ml', 'Strongbow', '440ml can', 10335, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'ciders-rtds' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'CIDER-STRONGBOW-440' OR p.name = 'Strongbow Gold Apple 440ml' OR p.slug = 'strongbow-gold-apple-440ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-JACK-750', 'Jack Daniel''s Old No. 7 750ml', 'jack-daniels-old-no-7-750ml', 'Jack Daniel''s', '750ml bottle', 122920, 24, 6, 1, 'active', 1, 'Between K114,238 at Chipiku Plus and K131,600 at Ware House Liquor Store, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JACK-750' OR p.name = 'Jack Daniel''s Old No. 7 750ml' OR p.slug = 'jack-daniels-old-no-7-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-JSTOUT-750', 'Jameson Stout Edition 750ml', 'jameson-stout-edition-750ml', 'Jameson', '750ml bottle', 116325, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JSTOUT-750' OR p.name = 'Jameson Stout Edition 750ml' OR p.slug = 'jameson-stout-edition-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-JIPA-750', 'Jameson IPA Edition 750ml', 'jameson-ipa-edition-750ml', 'Jameson', '750ml bottle', 116525, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JIPA-750' OR p.name = 'Jameson IPA Edition 750ml' OR p.slug = 'jameson-ipa-edition-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-JBLACK-750', 'Jameson Black Barrel 750ml', 'jameson-black-barrel-750ml', 'Jameson', '750ml bottle', 199750, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JBLACK-750' OR p.name = 'Jameson Black Barrel 750ml' OR p.slug = 'jameson-black-barrel-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-JB-700', 'J&B Rare Scotch Whisky 700ml', 'jandb-rare-scotch-whisky-700ml', 'J&B', '700ml bottle', 66390, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-JB-700' OR p.name = 'J&B Rare Scotch Whisky 700ml' OR p.slug = 'jandb-rare-scotch-whisky-700ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-GRANTS-1L', 'Grant''s Scotch Whisky 1L', 'grants-scotch-whisky-1l', 'Grant''s', '1L bottle', 55225, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-GRANTS-1L' OR p.name = 'Grant''s Scotch Whisky 1L' OR p.slug = 'grants-scotch-whisky-1l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-3SHIPS-750', 'Three Ships Whisky 750ml', 'three-ships-whisky-750ml', 'Three Ships', '750ml bottle', 58630, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-3SHIPS-750' OR p.name = 'Three Ships Whisky 750ml' OR p.slug = 'three-ships-whisky-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-SINGLETON-750', 'Singleton of Dufftown 12 Year Old 750ml', 'singleton-of-dufftown-12-year-old-750ml', 'The Singleton', '750ml bottle', 186385, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-SINGLETON-750' OR p.name = 'Singleton of Dufftown 12 Year Old 750ml' OR p.slug = 'singleton-of-dufftown-12-year-old-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WHISKY-LASANTA-750', 'Glenmorangie Lasanta 12 Year Old 750ml', 'glenmorangie-lasanta-12-year-old-750ml', 'Glenmorangie', '750ml bottle', 221945, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WHISKY-LASANTA-750' OR p.name = 'Glenmorangie Lasanta 12 Year Old 750ml' OR p.slug = 'glenmorangie-lasanta-12-year-old-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'VODKA-ABSOLUT-750', 'Absolut Vodka 750ml', 'absolut-vodka-750ml', 'Absolut', '750ml bottle', 129795, 24, 6, 1, 'active', 1, 'Chipiku Plus, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'VODKA-ABSOLUT-750' OR p.name = 'Absolut Vodka 750ml' OR p.slug = 'absolut-vodka-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'VODKA-S1818-750', 'Smirnoff 1818 Vodka 750ml', 'smirnoff-1818-vodka-750ml', 'Smirnoff', '750ml bottle', 35250, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'VODKA-S1818-750' OR p.name = 'Smirnoff 1818 Vodka 750ml' OR p.slug = 'smirnoff-1818-vodka-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'GIN-GPINK-750', 'Gordon''s Pink Berry Gin 750ml', 'gordons-pink-berry-gin-750ml', 'Gordon''s', '750ml bottle', 28790, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'GIN-GPINK-750' OR p.name = 'Gordon''s Pink Berry Gin 750ml' OR p.slug = 'gordons-pink-berry-gin-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'GIN-TANQUERAY-1L', 'Tanqueray London Dry Gin 1L', 'tanqueray-london-dry-gin-1l', 'Tanqueray', '1L bottle', 79900, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'GIN-TANQUERAY-1L' OR p.name = 'Tanqueray London Dry Gin 1L' OR p.slug = 'tanqueray-london-dry-gin-1l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'GIN-BEEFEATER-750', 'Beefeater London Dry Gin 750ml', 'beefeater-london-dry-gin-750ml', 'Beefeater', '750ml bottle', 65550, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'GIN-BEEFEATER-750' OR p.name = 'Beefeater London Dry Gin 750ml' OR p.slug = 'beefeater-london-dry-gin-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'GIN-STRETTONS-750', 'Stretton''s Triple Berry Gin 750ml', 'strettons-triple-berry-gin-750ml', 'Stretton''s', '750ml bottle', 30430, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'GIN-STRETTONS-750' OR p.name = 'Stretton''s Triple Berry Gin 750ml' OR p.slug = 'strettons-triple-berry-gin-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'RUM-BACARDI-750', 'Bacardi Carta Blanca Rum 750ml', 'bacardi-carta-blanca-rum-750ml', 'Bacardi', '750ml bottle', 51700, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'RUM-BACARDI-750' OR p.name = 'Bacardi Carta Blanca Rum 750ml' OR p.slug = 'bacardi-carta-blanca-rum-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'LIQ-MALIBU-750', 'Malibu Coconut Liqueur 750ml', 'malibu-coconut-liqueur-750ml', 'Malibu', '750ml bottle', 68150, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'LIQ-MALIBU-750' OR p.name = 'Malibu Coconut Liqueur 750ml' OR p.slug = 'malibu-coconut-liqueur-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'TEQUILA-OLGOLD-750', 'Olmeca Gold Tequila 750ml', 'olmeca-gold-tequila-750ml', 'Olmeca', '750ml bottle', 104575, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'TEQUILA-OLGOLD-750' OR p.name = 'Olmeca Gold Tequila 750ml' OR p.slug = 'olmeca-gold-tequila-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'TEQUILA-OLSILVER-750', 'Olmeca Silver Tequila 750ml', 'olmeca-silver-tequila-750ml', 'Olmeca', '750ml bottle', 104575, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'spirits' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'TEQUILA-OLSILVER-750' OR p.name = 'Olmeca Silver Tequila 750ml' OR p.slug = 'olmeca-silver-tequila-750ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WINE-4CRED-1500', 'Four Cousins Natural Sweet Red 1.5L', 'four-cousins-natural-sweet-red-1-5l', 'Four Cousins', '1.5L bottle', 26910, 24, 6, 1, 'active', 1, 'Ware House Liquor Store, Blantyre, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'wine' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WINE-4CRED-1500' OR p.name = 'Four Cousins Natural Sweet Red 1.5L' OR p.slug = 'four-cousins-natural-sweet-red-1-5l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'SQUASH-SOBOP-2L', 'Sobo Pineapple Squash 2L', 'sobo-pineapple-squash-2l', 'Sobo', '2L bottle', 11400, 24, 6, 0, 'active', 1, 'Middle of 9 shop prices, K9,995 to K11,950, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'soft-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'SQUASH-SOBOP-2L' OR p.name = 'Sobo Pineapple Squash 2L' OR p.slug = 'sobo-pineapple-squash-2l') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'WATER-NAMADZI-500', 'Namadzi Water 500ml', 'namadzi-water-500ml', 'Namadzi', '500ml bottle', 420, 24, 6, 0, 'active', 1, 'Shopwise, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'water' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'WATER-NAMADZI-500' OR p.name = 'Namadzi Water 500ml' OR p.slug = 'namadzi-water-500ml') LIMIT 1;
INSERT INTO shop_products (category_id, sku, name, slug, brand, unit_label, price, stock_quantity, low_stock_threshold, requires_age_verification, status, price_checked, price_source)
SELECT c.id, 'ENERGY-DRAGON-500', 'Dragon Energy Drink 500ml', 'dragon-energy-drink-500ml', 'Dragon', '500ml can', 3750, 24, 6, 0, 'active', 1, 'Between K3,198 at Chipiku Plus and K4,295 at Sana, 2 January 2027' FROM shop_categories c
WHERE c.slug = 'energy-drinks' AND NOT EXISTS (SELECT 1 FROM shop_products p WHERE p.sku = 'ENERGY-DRAGON-500' OR p.name = 'Dragon Energy Drink 500ml' OR p.slug = 'dragon-energy-drink-500ml') LIMIT 1;
