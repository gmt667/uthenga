-- Trips that run every week are written once; the trips themselves are made from this, a few weeks ahead.
CREATE TABLE IF NOT EXISTS tie_bus_timetable (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(30) NOT NULL,
  listing_id VARCHAR(30) NOT NULL,
  leaves TIME NOT NULL,
  days VARCHAR(20) NOT NULL,
  vehicle_id CHAR(36) NULL,
  driver_id CHAR(36) NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  filled_to DATE NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_vendor (vendor_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
ALTER TABLE tie_bus_departures
  ADD COLUMN IF NOT EXISTS timetable_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS timetable_day DATE NULL,
  ADD UNIQUE INDEX IF NOT EXISTS one_trip_a_day (timetable_id, timetable_day);
