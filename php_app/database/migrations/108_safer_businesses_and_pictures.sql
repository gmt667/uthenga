-- Where a business is, the papers it signs up with, what the picture check decided, and what people report.
ALTER TABLE vendor_profiles
  ADD COLUMN IF NOT EXISTS gps_lat DECIMAL(9,6) NULL,
  ADD COLUMN IF NOT EXISTS gps_lng DECIMAL(9,6) NULL,
  ADD COLUMN IF NOT EXISTS id_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN IF NOT EXISTS face_agreed_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS opened_itself TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS papers_checked_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS papers_checked_by VARCHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS check_note VARCHAR(400) NULL,
  ADD INDEX IF NOT EXISTS by_id_hash (id_hash);

-- The files themselves are encrypted in storage/papers. mark is a keyed hash, so the same paper used twice is noticed.
CREATE TABLE IF NOT EXISTS uthenga_vendor_papers (
  id CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  vendor_id VARCHAR(64) NULL,
  kind VARCHAR(20) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  bytes INT UNSIGNED NOT NULL,
  mark CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  source VARCHAR(10) NOT NULL DEFAULT 'file',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_vendor (vendor_id, kind), KEY by_mark (mark)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- path is where the public would load the picture from. While it waits, the file sits in storage/pictures.
CREATE TABLE IF NOT EXISTS uthenga_pictures (
  path VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  grp CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  owner_id VARCHAR(64) NOT NULL,
  state ENUM('ok','held','refused') NOT NULL,
  why VARCHAR(200) NOT NULL DEFAULT '',
  scores VARCHAR(400) NOT NULL DEFAULT '',
  mark CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  look CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  decided_by VARCHAR(64) NULL,
  forgiven TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL,
  KEY by_state (state, created_at), KEY by_owner (owner_id, state), KEY by_mark (mark), KEY by_grp (grp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uthenga_reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  item_id VARCHAR(64) NOT NULL,
  reason VARCHAR(30) NOT NULL,
  words TEXT NULL,
  contact VARCHAR(190) NOT NULL DEFAULT '',
  user_id VARCHAR(64) NULL,
  from_mark CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  state ENUM('open','done') NOT NULL DEFAULT 'open',
  done_by VARCHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_state (state, created_at), KEY by_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
