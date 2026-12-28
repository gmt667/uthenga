-- One settings document per event organiser (general, operations, communications,
-- financial, security, data privacy), validated by UthengaSettings.
CREATE TABLE IF NOT EXISTS tie_events_vendor_settings (
  vendor_id   VARCHAR(30) NOT NULL PRIMARY KEY,
  settings    LONGTEXT NOT NULL,
  updated_by  VARCHAR(30) NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
