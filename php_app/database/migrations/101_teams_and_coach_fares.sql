-- Malawian teams for sports events, coach fares and timetables, and posters the owner supplied.
-- Badges are drawn from two colours and the initials until the office uploads a team's own logo.
CREATE TABLE IF NOT EXISTS uthenga_teams (
  id VARCHAR(60) NOT NULL PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  sport ENUM('football','netball','basketball','other') NOT NULL,
  league VARCHAR(80) NOT NULL,
  initials VARCHAR(4) NOT NULL,
  colour_a CHAR(7) NOT NULL DEFAULT '#0a3d91',
  colour_b CHAR(7) NOT NULL DEFAULT '#ffffff',
  logo_url VARCHAR(500) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  updated_by VARCHAR(30) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tie_events_events ADD COLUMN IF NOT EXISTS teams TEXT NULL;

CREATE TABLE IF NOT EXISTS uthenga_coach_fares (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  coach_id VARCHAR(60) NOT NULL,
  town_from VARCHAR(60) NOT NULL,
  town_to VARCHAR(60) NOT NULL,
  fare DECIMAL(12,2) NOT NULL,
  child DECIMAL(12,2) NULL,
  fare_return DECIMAL(12,2) NULL,
  child_return DECIMAL(12,2) NULL,
  UNIQUE KEY uq_coach_fare (coach_id, town_from, town_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uthenga_coach_times (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  coach_id VARCHAR(60) NOT NULL,
  town_from VARCHAR(60) NOT NULL,
  town_to VARCHAR(60) NOT NULL,
  via VARCHAR(60) NULL,
  leaves TIME NOT NULL,
  UNIQUE KEY uq_coach_time (coach_id, town_from, town_to, leaves)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uthenga_coach_offices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  coach_id VARCHAR(60) NOT NULL,
  town VARCHAR(60) NOT NULL,
  place VARCHAR(200) NOT NULL,
  phone VARCHAR(40) NULL,
  UNIQUE KEY uq_coach_office (coach_id, town)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO uthenga_teams (id, name, sport, league, initials, colour_a, colour_b, sort_order) VALUES
  ('flames', 'Malawi Flames', 'football', 'National teams', 'FLA', '#c8102e', '#111111', 1),
  ('scorchers', 'Malawi Scorchers', 'football', 'National teams', 'SCO', '#c8102e', '#ffffff', 2),
  ('malawi-u20', 'Malawi Under-20', 'football', 'National teams', 'U20', '#1f8a3b', '#c8102e', 3),
  ('malawi-u20-women', 'Malawi Under-20 women', 'football', 'National teams', 'U20', '#c8102e', '#ffd23f', 4),
  ('malawi-u17', 'Malawi Under-17', 'football', 'National teams', 'U17', '#111111', '#1f8a3b', 5),
  ('malawi-beach-soccer', 'Malawi beach soccer', 'football', 'National teams', 'BS', '#f0a500', '#c8102e', 6),
  ('queens', 'Malawi Queens', 'netball', 'National teams', 'QUE', '#c8102e', '#111111', 7),
  ('malawi-basketball-men', 'Malawi basketball, men', 'basketball', 'National teams', 'MW', '#c8102e', '#1f8a3b', 8),
  ('malawi-basketball-women', 'Malawi basketball, women', 'basketball', 'National teams', 'MW', '#1f8a3b', '#ffffff', 9),
  ('blue-eagles', 'Blue Eagles', 'football', 'FDH Bank Premiership', 'BE', '#0a3d91', '#7fd1ff', 10),
  ('chitipa-united', 'Chitipa United', 'football', 'FDH Bank Premiership', 'CU', '#0b7a3b', '#ffd23f', 11),
  ('civil-service-united', 'Civil Service United', 'football', 'FDH Bank Premiership', 'CSU', '#0f6e84', '#ffffff', 12),
  ('creck-sporting', 'Creck Sporting', 'football', 'FDH Bank Premiership', 'CS', '#5b2a86', '#ffcf5c', 13),
  ('dedza-dynamos', 'Dedza Dynamos', 'football', 'FDH Bank Premiership', 'DD', '#e4622a', '#ffffff', 14),
  ('ekhaya-fc', 'Ekhaya FC', 'football', 'FDH Bank Premiership', 'EK', '#111f6b', '#ff6a13', 15),
  ('fcb-nyasa-big-bullets', 'FCB Nyasa Big Bullets', 'football', 'FDH Bank Premiership', 'NBB', '#c4161c', '#ffffff', 16),
  ('kamuzu-barracks', 'Kamuzu Barracks', 'football', 'FDH Bank Premiership', 'KB', '#4b5320', '#ffd23f', 17),
  ('karonga-united', 'Karonga United', 'football', 'FDH Bank Premiership', 'KU', '#00796b', '#ffffff', 18),
  ('luanar-mitundu', 'Luanar Mitundu', 'football', 'FDH Bank Premiership', 'LM', '#2e7d32', '#ffffff', 19),
  ('mafco', 'MAFCO', 'football', 'FDH Bank Premiership', 'MAF', '#6b4f1d', '#ffe14d', 20),
  ('masters-fc', 'Masters FC', 'football', 'FDH Bank Premiership', 'MFC', '#1f2a44', '#5cb8fa', 21),
  ('mighty-wanderers', 'Mighty Wanderers', 'football', 'FDH Bank Premiership', 'MW', '#0050b5', '#ffffff', 22),
  ('moyale-barracks', 'Moyale Barracks', 'football', 'FDH Bank Premiership', 'MOY', '#111111', '#c8102e', 23),
  ('red-lions', 'Red Lions', 'football', 'FDH Bank Premiership', 'RL', '#a30d1a', '#ffd23f', 24),
  ('silver-strikers', 'Silver Strikers', 'football', 'FDH Bank Premiership', 'SS', '#5f6f7f', '#ffffff', 25),
  ('ascent-soccer', 'Ascent Soccer Academy', 'football', 'NBM Women''s Premiership', 'ASC', '#ff6a13', '#111f6b', 26),
  ('civil-service-women', 'Civil Service Women', 'football', 'NBM Women''s Premiership', 'CSW', '#0f6e84', '#ffffff', 27),
  ('bullets-women', 'FCB Nyasa Big Bullets Women', 'football', 'NBM Women''s Premiership', 'NBB', '#c4161c', '#ffffff', 28),
  ('ntopwa-women', 'Kukoma Ntopwa Women', 'football', 'NBM Women''s Premiership', 'NTO', '#8a1f6a', '#ffe08a', 29),
  ('mdf-lioness', 'MDF Lioness', 'football', 'NBM Women''s Premiership', 'MDF', '#4b5320', '#ffffff', 30),
  ('wanderers-queens', 'Mighty Wanderers Queens', 'football', 'NBM Women''s Premiership', 'MWQ', '#0050b5', '#ffffff', 31),
  ('mk-academy', 'MK Academy', 'football', 'NBM Women''s Premiership', 'MK', '#0b7a3b', '#ffffff', 32),
  ('moyale-sisters', 'Moyale Sisters', 'football', 'NBM Women''s Premiership', 'MOY', '#111111', '#c8102e', 33),
  ('silver-strikers-ladies', 'Silver Strikers Ladies', 'football', 'NBM Women''s Premiership', 'SSL', '#5f6f7f', '#ffffff', 34),
  ('topik-sisters', 'Topik Sisters', 'football', 'NBM Women''s Premiership', 'TOP', '#00796b', '#ffe14d', 35),
  ('blue-eagles-netball', 'Blue Eagles Netball', 'netball', 'FDH Premier Netball League', 'BE', '#0a3d91', '#7fd1ff', 36),
  ('civonets', 'Civonets', 'netball', 'FDH Premier Netball League', 'CIV', '#0f6e84', '#ffffff', 37),
  ('flc-netball', 'FLC Netball Club', 'netball', 'FDH Premier Netball League', 'FLC', '#5b2a86', '#ffffff', 38),
  ('giants-nc', 'Giants NC', 'netball', 'FDH Premier Netball League', 'GNC', '#111111', '#ffd23f', 39),
  ('kia-atlas', 'KIA Atlas', 'netball', 'FDH Premier Netball League', 'KIA', '#c4161c', '#ffffff', 40),
  ('kukoma-diamonds', 'Kukoma Diamonds', 'netball', 'FDH Premier Netball League', 'KD', '#e0701a', '#ffffff', 41),
  ('lioness-netball', 'Lioness Netball', 'netball', 'FDH Premier Netball League', 'LIO', '#4b5320', '#ffd23f', 42),
  ('mafco-soldiers', 'MAFCO Soldiers', 'netball', 'FDH Premier Netball League', 'MAF', '#6b4f1d', '#ffe14d', 43),
  ('pacers', 'Pacers', 'netball', 'FDH Premier Netball League', 'PAC', '#111f6b', '#ff6a13', 44),
  ('prison-queens', 'Prison Queens', 'netball', 'FDH Premier Netball League', 'PQ', '#6d3b1f', '#ffffff', 45),
  ('tigresses', 'Tigresses', 'netball', 'FDH Premier Netball League', 'TIG', '#f0a500', '#111111', 46),
  ('vanessa-sisters', 'Vanessa Sisters', 'netball', 'FDH Premier Netball League', 'VAN', '#8a1f6a', '#ffffff', 47),
  ('airforce-falcons', 'Airforce Falcons', 'netball', 'More netball clubs', 'AF', '#0a66a8', '#ffffff', 48),
  ('ekwendeni-resource', 'Ekwendeni Resource', 'netball', 'More netball clubs', 'ER', '#2e7d32', '#ffffff', 49),
  ('genius-netball', 'Genius', 'netball', 'More netball clubs', 'GEN', '#5b2a86', '#ffcf5c', 50),
  ('karonga-queens', 'Karonga Queens', 'netball', 'More netball clubs', 'KQ', '#00796b', '#ffffff', 51),
  ('mzimba-queens', 'Mzimba Queens', 'netball', 'More netball clubs', 'MQ', '#0b7a3b', '#ffffff', 52),
  ('mzuzu-queens', 'Mzuzu Queens', 'netball', 'More netball clubs', 'MZQ', '#1f2a44', '#5cb8fa', 53),
  ('thunder-queens', 'Thunder Queens', 'netball', 'More netball clubs', 'TQ', '#111f6b', '#ffe14d', 54);

-- Sososo: fares from 3 April 2026; a return ticket takes MK 10,000 off. Kwezy: its printed list.
INSERT IGNORE INTO uthenga_coach_fares (coach_id, town_from, town_to, fare, child, fare_return, child_return) VALUES
  ('coach-sososo', 'Blantyre', 'Ntcheu', 60000, NULL, NULL, NULL),
  ('coach-sososo', 'Blantyre', 'Lilongwe', 75000, NULL, NULL, NULL),
  ('coach-sososo', 'Blantyre', 'Kasungu', 120000, NULL, NULL, NULL),
  ('coach-sososo', 'Blantyre', 'Jenda', 130000, NULL, NULL, NULL),
  ('coach-sososo', 'Blantyre', 'Mzimba', 140000, NULL, NULL, NULL),
  ('coach-sososo', 'Blantyre', 'Mzuzu', 140000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Ntcheu', 60000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Blantyre', 75000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Kasungu', 60000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Jenda', 75000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Mzimba', 85000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Mzuzu', 85000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Phwezi', 125000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Uliwa', 135000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Chitimba', 135000, NULL, NULL, NULL),
  ('coach-sososo', 'Lilongwe', 'Karonga', 140000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Mzimba', 55000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Jenda', 65000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Kasungu', 75000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Lilongwe', 85000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Ntcheu', 130000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Blantyre', 140000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Phwezi', 55000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Uliwa', 65000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Chitimba', 65000, NULL, NULL, NULL),
  ('coach-sososo', 'Mzuzu', 'Karonga', 75000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Uliwa', 45000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Phwezi', 60000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Mzuzu', 70000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Mzimba turn-off', 100000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Jenda', 120000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Kasungu', 130000, NULL, NULL, NULL),
  ('coach-sososo', 'Karonga', 'Lilongwe', 140000, NULL, NULL, NULL),
  ('coach-kwezy', 'Blantyre', 'Kasungu', 50000, 40000, 90000, 70000),
  ('coach-kwezy', 'Blantyre', 'Lilongwe', 40000, 35000, 70000, 60000),
  ('coach-kwezy', 'Kasungu', 'Blantyre', 50000, 40000, 90000, 70000),
  ('coach-kwezy', 'Kasungu', 'Lilongwe', 25000, 20000, 45000, 40000),
  ('coach-kwezy', 'Lilongwe', 'Blantyre', 40000, 35000, 70000, 60000),
  ('coach-kwezy', 'Lilongwe', 'Kasungu', 25000, 20000, 45000, 40000),
  ('coach-kwezy', 'Blantyre', 'Mangochi', 35500, 28000, 60000, 50000),
  ('coach-kwezy', 'Blantyre', 'Nkhata Bay', 78000, 65000, 140000, 120000),
  ('coach-kwezy', 'Kasungu', 'Nkhata Bay', 40000, 35000, 70000, 60000),
  ('coach-kwezy', 'Lilongwe', 'Nkhata Bay', 50000, 40000, 90000, 70000),
  ('coach-kwezy', 'Mangochi', 'Blantyre', 35500, 28000, 60000, 50000),
  ('coach-kwezy', 'Nkhata Bay', 'Blantyre', 78000, 65000, 140000, 120000),
  ('coach-kwezy', 'Nkhata Bay', 'Kasungu', 40000, 35000, 70000, 60000),
  ('coach-kwezy', 'Nkhata Bay', 'Lilongwe', 50000, 40000, 90000, 70000),
  ('coach-kwezy', 'Lilongwe', 'Mangochi', 40000, 35000, 70000, 60000),
  ('coach-kwezy', 'Mangochi', 'Lilongwe', 40000, 35000, 70000, 60000);

INSERT IGNORE INTO uthenga_coach_times (coach_id, town_from, town_to, via, leaves) VALUES
  ('coach-sososo', 'Blantyre', 'Mzuzu', 'Lilongwe', '07:00'),
  ('coach-sososo', 'Blantyre', 'Lilongwe', NULL, '13:30'),
  ('coach-sososo', 'Lilongwe', 'Karonga', 'Mzuzu', '07:00'),
  ('coach-sososo', 'Lilongwe', 'Mzuzu', NULL, '12:00'),
  ('coach-sososo', 'Lilongwe', 'Blantyre', NULL, '07:00'),
  ('coach-sososo', 'Lilongwe', 'Blantyre', NULL, '13:00'),
  ('coach-sososo', 'Mzuzu', 'Blantyre', 'Lilongwe', '07:00'),
  ('coach-sososo', 'Mzuzu', 'Lilongwe', NULL, '12:00'),
  ('coach-sososo', 'Karonga', 'Lilongwe', 'Mzuzu', '07:00'),
  ('coach-kwezy', 'Blantyre', 'Mangochi', NULL, '08:00'),
  ('coach-kwezy', 'Mangochi', 'Blantyre', NULL, '14:30');

INSERT IGNORE INTO uthenga_coach_offices (coach_id, town, place, phone) VALUES
  ('coach-sososo', 'Blantyre', 'Beside the Petroda filling station, next to the clock tower', NULL),
  ('coach-sososo', 'Lilongwe', 'Grand Business Park, off the bypass road', NULL),
  ('coach-sososo', 'Mzuzu', 'New Coaches Terminal, next to the clock tower', NULL),
  ('coach-sososo', 'Karonga', 'By the Sikumbawa building, next to the bus depot', NULL),
  ('coach-kwezy', 'Blantyre', 'Old Shire Bus Lines premises, opposite the Trade Fair grounds. Coaches leave at 07:30 and 13:00', '0886 780 355'),
  ('coach-kwezy', 'Lilongwe', 'Gateway Mall. Coaches leave at 07:30 and 13:00', '0886 780 356'),
  ('coach-kwezy', 'Nkhata Bay', 'Imperial Food Court. Coaches leave at 06:30 and 13:00', '0882 946 650'),
  ('coach-kwezy', 'Mangochi', 'Mpondasi, at the Total filling station', '0886 240 840');

UPDATE uthenga_whats_on SET venue = 'Blantyre, Lilongwe, Kasungu, Mzuzu, Karonga', price_from = 45000, about = 'Coaches between Blantyre, Lilongwe, Mzuzu and Karonga, stopping at Ntcheu, Kasungu, Jenda, Mzimba, Phwezi, Chitimba and Uliwa. Fares from 3 April 2026. A return ticket is MK 10,000 less than two singles.', phone = '0994 193 745' WHERE id = 'coach-sososo';
UPDATE uthenga_whats_on SET venue = 'Blantyre, Lilongwe, Kasungu, Mangochi, Nkhata Bay', price_from = 25000, about = 'Coaches between Blantyre, Lilongwe, Kasungu, Mangochi and Nkhata Bay. Children pay less, and a return costs less than two singles.', image_url = 'assets/images/coaches/kwezy.webp' WHERE id = 'coach-kwezy';
UPDATE uthenga_whats_on SET image_url = 'assets/images/posters/ump-awards-2026.webp', about = 'The gala night, 18:00 to 22:30. Gibo Pearson, Miracle Chinga, Mazani, Trinket, Lion Yard, Toza Matafale, Trumel, Jah Blessings and The Chitoliro perform.' WHERE id = 'ump-awards-2026' AND image_url IS NULL;

INSERT IGNORE INTO uthenga_whats_on (id, kind, title, starts_on, starts_at, venue, city, price_from, prices, about, image_url, on_hero, is_active) VALUES
  ('the-hive-xperience', 'music', 'The Hive Xperience', '2026-12-26', NULL, 'BICC', 'Lilongwe', 30000, 'Standard MK 30,000. VIP MK 80,000. At the door MK 40,000.', 'Saint, Teddy Makadi, Maggie, Kadrum, Merchah, Joe Kellz and Rei, live.', 'assets/images/posters/the-hive-xperience.webp', 1, 1),
  ('dj-snow-birthday-bash', 'music', 'DJ Snow''s Birthday Bash', '2026-12-21', '20:00', 'Mwanje 7, Kawale', 'Lilongwe', 10000, 'MK 10,000.', 'From 20:00 till late.', 'assets/images/posters/dj-snow-birthday-bash.webp', 1, 1),
  ('theresa-phondo-live', 'gospel', 'Theresa Phondo Live in Concert', '2026-10-31', '16:00', 'BICC Amphitheatre', 'Lilongwe', 35000, 'Standard MK 35,000. On the day MK 40,000. VIP MK 100,000.', 'With Pompi, Ada Ehi, Esther Chitheka, Paul Kachala, Praise Umali and Beracah.', 'assets/images/posters/theresa-phondo.webp', 1, 1);
