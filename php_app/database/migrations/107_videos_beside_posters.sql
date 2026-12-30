-- One YouTube video for anything with a poster. item_id is a listing, or something in uthenga_whats_on.
-- Only YouTube's own name for the video is kept; YouTube plays it.
CREATE TABLE IF NOT EXISTS uthenga_videos (
  item_id VARCHAR(64) NOT NULL PRIMARY KEY,
  youtube_id CHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  title VARCHAR(200) NOT NULL DEFAULT '',
  channel VARCHAR(120) NOT NULL DEFAULT '',
  vendor_id VARCHAR(64) NULL,
  added_by VARCHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_vendor (vendor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO uthenga_videos (item_id, youtube_id, title, channel)
SELECT id, 'cgaSnTnWOOE', 'Lebo Sekgobela - Lion of Judah', 'ZENZILE MOLO' FROM uthenga_whats_on WHERE id = 'lion-of-judah-2026';
