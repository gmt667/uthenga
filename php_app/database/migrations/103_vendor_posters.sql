-- Posters a business made with the poster maker in its dashboard.
CREATE TABLE IF NOT EXISTS uthenga_vendor_posters (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(64) NOT NULL,
  listing_id VARCHAR(64) NULL,
  title VARCHAR(160) NOT NULL DEFAULT '',
  image_url VARCHAR(400) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY vendor_posters_vendor (vendor_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
