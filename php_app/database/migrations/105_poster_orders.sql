-- One line for each poster a business paid for. The price is the one in force that day.
-- work_key says what it covers: 'l:' and a listing, or 't:' and the name of something not listed.
CREATE TABLE IF NOT EXISTS uthenga_poster_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(64) NOT NULL,
  listing_id VARCHAR(64) NULL,
  work_key VARCHAR(180) NOT NULL,
  title VARCHAR(160) NOT NULL DEFAULT '',
  amount DECIMAL(14,2) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'charged',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  covers_until DATETIME NOT NULL,
  given_back_at DATETIME NULL,
  given_back_by VARCHAR(64) NULL,
  why VARCHAR(300) NULL,
  KEY by_vendor (vendor_id, status, covers_until),
  KEY by_day (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
