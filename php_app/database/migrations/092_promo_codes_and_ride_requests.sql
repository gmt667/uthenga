-- Promo codes belong to the business that made them, and say exactly what they take off.
ALTER TABLE events_marketing_promocodes ADD COLUMN IF NOT EXISTS vendor_id VARCHAR(30) NULL;
ALTER TABLE events_marketing_promocodes ADD COLUMN IF NOT EXISTS percent_off DECIMAL(5,2) NULL;
ALTER TABLE events_marketing_promocodes ADD COLUMN IF NOT EXISTS amount_off DECIMAL(12,2) NULL;
ALTER TABLE events_marketing_promocodes ADD COLUMN IF NOT EXISTS ends_on DATE NULL;

-- Who is driving, once the office has confirmed a request.
ALTER TABLE airport_transfers ADD COLUMN IF NOT EXISTS driver_name VARCHAR(120) NULL;
ALTER TABLE airport_transfers ADD COLUMN IF NOT EXISTS driver_phone VARCHAR(40) NULL;
ALTER TABLE airport_transfers ADD COLUMN IF NOT EXISTS office_note VARCHAR(500) NULL;
ALTER TABLE car_rental_bookings ADD COLUMN IF NOT EXISTS driver_name VARCHAR(120) NULL;
ALTER TABLE car_rental_bookings ADD COLUMN IF NOT EXISTS driver_phone VARCHAR(40) NULL;
ALTER TABLE car_rental_bookings ADD COLUMN IF NOT EXISTS office_note VARCHAR(500) NULL;

-- An offer or a season remembers the prices it replaced, so ending it puts them back.
CREATE TABLE IF NOT EXISTS tie_accommodation_price_changes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id VARCHAR(64) NOT NULL,
  source_kind VARCHAR(12) NOT NULL,
  source_id VARCHAR(64) NOT NULL,
  room_type_id BIGINT UNSIGNED NOT NULL,
  stay_date DATE NOT NULL,
  rate_before DECIMAL(15,2) NULL,
  rate_after DECIMAL(15,2) NOT NULL,
  UNIQUE KEY uq_price_change (source_kind, source_id, room_type_id, stay_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The starter rooms were named after the module that made them.
UPDATE room_types SET room_name = SUBSTRING(room_name, 10) WHERE room_name LIKE 'TIE Demo %';
