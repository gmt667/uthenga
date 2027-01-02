-- Which league or cup a match belongs to, so people can look at one competition at a time.
ALTER TABLE uthenga_whats_on ADD COLUMN IF NOT EXISTS competition VARCHAR(20) NULL AFTER versus;
ALTER TABLE tie_events_events ADD COLUMN IF NOT EXISTS competition VARCHAR(20) NULL;
UPDATE uthenga_whats_on SET competition = 'fdh' WHERE competition IS NULL AND kind = 'football' AND about LIKE 'FDH Bank Premiership%';
-- Resorts and camps are kinds of place to stay too.
ALTER TABLE tie_accommodation_properties MODIFY property_type ENUM('HOTEL','LODGE','GUESTHOUSE','HOSTEL','SERVICED_APARTMENT','RESORT','CAMP') NOT NULL DEFAULT 'HOTEL';
-- The first final of Malawi's new national cup. The day is announced; the ground is not.
INSERT IGNORE INTO uthenga_whats_on (id, kind, title, competition, starts_on, venue, city, about, source, source_url)
VALUES ('fa-cup-final-2027', 'football', 'Presidential FA Cup Final', 'facup', '2027-03-20', 'Ground to be announced', '', 'The first final of Malawi''s new national cup, open to clubs from every level. The ground, the teams and the ticket prices are not announced yet.', 'nyasabigbullets.com and nyasatimes.com', 'https://nyasabigbullets.com/news/fam-introduces-fa-cup-bullets-to-enter-at-round-of-32');
