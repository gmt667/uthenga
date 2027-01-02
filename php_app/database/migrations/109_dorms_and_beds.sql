-- A dorm is sold by the bed: total_rooms then counts beds, and dorms times beds_each makes that number.
ALTER TABLE room_types
  ADD COLUMN IF NOT EXISTS sold_by ENUM('room','bed') NOT NULL DEFAULT 'room',
  ADD COLUMN IF NOT EXISTS dorms SMALLINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS beds_each SMALLINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS sleeps_who ENUM('any','women','men') NOT NULL DEFAULT 'any';
-- The sample hostel shows how a dorm looks.
UPDATE room_types SET sold_by = 'bed', dorms = 1, beds_each = total_rooms, max_occupancy = 1 WHERE listing_id = 'smp-stay-bay' AND room_name = 'Dorm bed' AND sold_by = 'room' AND total_rooms >= 2;
