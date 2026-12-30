-- Where a note leads when it is tapped, and whether phones and computers have been told about it.
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS path VARCHAR(200) NOT NULL DEFAULT '';
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS rung_at DATETIME NULL;
UPDATE notifications SET rung_at = created_at WHERE rung_at IS NULL;
ALTER TABLE notifications ADD INDEX IF NOT EXISTS to_ring (rung_at, created_at);
-- Phones and computers whose owner asked to be told when Uthenga is closed.
CREATE TABLE IF NOT EXISTS uthenga_push_devices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id VARCHAR(30) NOT NULL,
  endpoint VARCHAR(900) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh VARCHAR(120) NOT NULL,
  auth VARCHAR(40) NOT NULL,
  device CHAR(32) NOT NULL,
  label VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_ok_at DATETIME NULL,
  fails TINYINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY one_endpoint (endpoint_hash),
  KEY by_user (user_id),
  KEY by_device (device)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
