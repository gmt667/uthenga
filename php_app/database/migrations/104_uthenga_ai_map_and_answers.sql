-- Places in Malawi for Uthenga AI, filled by scripts/build_map.php from OpenStreetMap (ODbL).
-- One row for every name a place goes by; rows of the same place share osm_ref.
CREATE TABLE IF NOT EXISTS uthenga_map_places (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  osm_ref VARCHAR(24) NOT NULL,
  name VARCHAR(160) NOT NULL,
  search_name VARCHAR(160) NOT NULL,
  kind VARCHAR(24) NOT NULL,
  weight TINYINT UNSIGNED NOT NULL DEFAULT 0,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  town VARCHAR(80) NOT NULL DEFAULT '',
  phone VARCHAR(60) NOT NULL DEFAULT '',
  is_alias TINYINT(1) NOT NULL DEFAULT 0,
  KEY map_search (search_name),
  KEY map_kind (kind, lat, lng)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What people asked Uthenga AI about a listing that its owner had not written down, and the owner's answer.
-- listing_id '' is an answer about everything the business sells.
CREATE TABLE IF NOT EXISTS uthenga_listing_answers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(30) NOT NULL,
  listing_id VARCHAR(30) NOT NULL DEFAULT '',
  question VARCHAR(240) NOT NULL,
  topic CHAR(16) NOT NULL,
  answer VARCHAR(600) NULL,
  times INT UNSIGNED NOT NULL DEFAULT 1,
  asked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  answered_at DATETIME NULL,
  UNIQUE KEY one_topic (vendor_id, listing_id, topic),
  KEY by_listing (listing_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
