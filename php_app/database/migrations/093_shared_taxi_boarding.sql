-- A shared taxi has a picture, and each booking is boarded once.
ALTER TABLE ride_sharing_trips ADD COLUMN IF NOT EXISTS image_url VARCHAR(500) NULL;
ALTER TABLE ride_sharing_bookings ADD COLUMN IF NOT EXISTS boarded_at DATETIME NULL;
ALTER TABLE ride_sharing_bookings ADD COLUMN IF NOT EXISTS boarded_by VARCHAR(30) NULL;
