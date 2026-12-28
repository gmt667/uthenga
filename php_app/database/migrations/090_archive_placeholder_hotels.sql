-- The hotel console used to give every new accommodation business an invented
-- "Sunrise Hotel & Luxury Suites" with invented guests. Take those out of use.
-- Archived, not deleted, and only where no public listing stands behind them.
UPDATE room_types r
  JOIN tie_accommodation_properties p ON p.id = r.property_id
  SET r.is_active = 0
  WHERE p.email = 'info@sunrisehotel.mw' AND p.name = 'Sunrise Hotel & Luxury Suites'
    AND NOT EXISTS (SELECT 1 FROM listings l WHERE l.id = p.listing_id);

UPDATE tie_accommodation_properties p
  SET p.status = 'ARCHIVED'
  WHERE p.email = 'info@sunrisehotel.mw' AND p.name = 'Sunrise Hotel & Luxury Suites'
    AND NOT EXISTS (SELECT 1 FROM listings l WHERE l.id = p.listing_id);
