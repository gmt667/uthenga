-- Festivals last more than one day, and stay listed until the last one.
ALTER TABLE uthenga_whats_on ADD COLUMN IF NOT EXISTS ends_on DATE NULL AFTER starts_on;
-- Lake of Stars did not take place in 2026: its organisers moved it to 2027 and have not given the days. The sample
-- listing said otherwise, so it is switched off. Nothing is deleted.
UPDATE listings SET is_active = 0 WHERE id = 'evt-1' AND title = 'Lake of Stars Festival 2026' AND JSON_UNQUOTE(JSON_EXTRACT(meta, '$.date')) = '2026-09-25';
INSERT IGNORE INTO uthenga_whats_on (id, kind, title, starts_on, ends_on, venue, city, about, seller, source, source_url, on_hero) VALUES
('miss-malawi-2027', 'music', 'Miss Malawi Grand Finale', '2027-02-27', NULL, 'Venue to be announced', 'Lilongwe', 'The final night of Miss Malawi. The finalists were picked at auditions in Mzuzu, Lilongwe and Blantyre, and the winner is Malawi''s entry for Miss World. The venue, the starting time and the ticket prices are not announced yet.', NULL, 'mwnation.com', 'https://mwnation.com/miss-malawi-selects-top-22-contestants/', 1),
('zomba-city-festival-2027', 'festival', 'Zomba City Festival', '2027-04-30', '2027-05-02', 'Several places in Zomba', 'Zomba', 'Three days of live music, art, theatre, poetry, fashion and dance around the old capital, over the Labour Day weekend. All ages are welcome. The programme is not out yet.', 'Pamsika', 'Zomba City Festival', 'http://zombacityfestival.com/', 1);
