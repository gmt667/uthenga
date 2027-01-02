-- The photos behind the headline on the home page. The office can change them on the Home page posters page.
CREATE TABLE IF NOT EXISTS uthenga_hero_photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  image_url VARCHAR(300) NOT NULL,
  phone_url VARCHAR(300) NOT NULL DEFAULT '',
  place VARCHAR(80) NOT NULL,
  credit VARCHAR(80) NOT NULL DEFAULT '',
  credit_url VARCHAR(300) NOT NULL DEFAULT '',
  licence VARCHAR(30) NOT NULL DEFAULT '',
  sort INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  updated_by VARCHAR(64) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hero_photo (image_url)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Real places in Malawi, free to use as long as the photographer and the licence are named. Only the first time,
-- so a photo the office deletes does not come back.
INSERT INTO uthenga_hero_photos (image_url, phone_url, place, credit, credit_url, licence, sort)
SELECT * FROM (
  SELECT 'assets/images/hero/likoma-boats.webp' a, 'assets/images/hero/likoma-boats-phone.webp' b, 'Likoma Island' c, 'GJU_Malawi' d, 'https://commons.wikimedia.org/wiki/File:Likoma_Island_boats.jpg' e, 'CC BY 4.0' f, 1 g
  UNION ALL SELECT 'assets/images/hero/kamuzu-stadium.webp', 'assets/images/hero/kamuzu-stadium-phone.webp', 'Kamuzu Stadium, Blantyre', 'Rockwurm', 'https://commons.wikimedia.org/wiki/File:Kamuzu_Stadium_w%C3%A4hrend_des_Spiels_Malawi_-_%C3%84gypten,_2008.jpg', 'CC BY-SA 3.0', 2
  UNION ALL SELECT 'assets/images/hero/mount-mulanje.webp', 'assets/images/hero/mount-mulanje-phone.webp', 'Mount Mulanje', 'David Davies', 'https://commons.wikimedia.org/wiki/File:Mount_Mulanje_(15073636534).jpg', 'CC BY-SA 2.0', 3
  UNION ALL SELECT 'assets/images/hero/open-road.webp', 'assets/images/hero/open-road-phone.webp', 'The road at Kabwanzi', 'Hansueli Krapf', 'https://commons.wikimedia.org/wiki/File:2010-10-21_12-32-59_Malawi_-_Kabwanzi.JPG', 'CC BY-SA 3.0', 4
  UNION ALL SELECT 'assets/images/hero/majete-elephant.webp', 'assets/images/hero/majete-elephant-phone.webp', 'Majete Wildlife Reserve', 'David Davies', 'https://commons.wikimedia.org/wiki/File:Elephant_at_Majete_wildlife_reserve.jpg', 'CC BY-SA 2.0', 5
  UNION ALL SELECT 'assets/images/hero/lake-sunset.webp', 'assets/images/hero/lake-sunset-phone.webp', 'Lake Malawi', 'Sébastien Bureau', 'https://commons.wikimedia.org/wiki/File:Crossroads_on_Malawi_Lake.jpg', 'CC BY-SA 4.0', 6
) first_photos WHERE NOT EXISTS (SELECT 1 FROM uthenga_hero_photos);
