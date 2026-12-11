-- ============================================================
-- Migration 008: Heritage History & Towns CMS (16-Table 3NF Extension)
-- Compatible with Aiven MySQL 8.0+ AND XAMPP MariaDB 10.4+
-- Safe to re-run (idempotent, preserves existing data & edits)
-- ============================================================

USE lagunafinds;

-- ------------------------------------------------------------
-- 1. Safely add classification, town_tag & local_history to `municipalities`
--    (Works on both MySQL 8 and MariaDB 10.4 without duplicate-column errors)
-- ------------------------------------------------------------
DELIMITER $$

DROP PROCEDURE IF EXISTS _lf_mig008_add_muni_cols$$
CREATE PROCEDURE _lf_mig008_add_muni_cols()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'municipalities' AND COLUMN_NAME = 'classification'
  ) THEN
    ALTER TABLE municipalities
      ADD COLUMN classification ENUM('city','municipality') NOT NULL DEFAULT 'municipality' AFTER name;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'municipalities' AND COLUMN_NAME = 'town_tag'
  ) THEN
    ALTER TABLE municipalities
      ADD COLUMN town_tag ENUM('heritage','crafts','delicacies','general') NOT NULL DEFAULT 'general' AFTER classification;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'municipalities' AND COLUMN_NAME = 'local_history'
  ) THEN
    ALTER TABLE municipalities
      ADD COLUMN local_history TEXT DEFAULT NULL AFTER products;
  END IF;
END$$

DELIMITER ;
CALL _lf_mig008_add_muni_cols();
DROP PROCEDURE IF EXISTS _lf_mig008_add_muni_cols;


-- ------------------------------------------------------------
-- 2. New Table 15: `laguna_history_events` (Provincial Timeline)
--    FK -> municipalities(id), users(id)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS laguna_history_events (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  era             ENUM('spanish','rizal','revolution','crafts') NOT NULL DEFAULT 'spanish',
  year_label      VARCHAR(60)  NOT NULL,
  title           VARCHAR(160) NOT NULL,
  description     TEXT         NOT NULL,
  municipality_id INT UNSIGNED DEFAULT NULL,
  sort_order      INT UNSIGNED NOT NULL DEFAULT 0,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by      INT UNSIGNED DEFAULT NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_history_era_sort (era, is_active, sort_order),
  INDEX idx_history_municipality (municipality_id),
  INDEX idx_history_created_by (created_by),
  CONSTRAINT fk_history_municipality FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE SET NULL,
  CONSTRAINT fk_history_created_by   FOREIGN KEY (created_by)      REFERENCES users(id)          ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- 3. New Table 16: `heritage_landmarks` (Featured Landmarks)
--    FK -> municipalities(id), users(id)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS heritage_landmarks (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  municipality_id INT UNSIGNED NOT NULL,
  name            VARCHAR(120) NOT NULL,
  subtitle        VARCHAR(140) DEFAULT NULL,
  description     TEXT         DEFAULT NULL,
  image_url       VARCHAR(255) DEFAULT NULL,
  is_featured     TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order      INT UNSIGNED NOT NULL DEFAULT 0,
  created_by      INT UNSIGNED DEFAULT NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_landmarks_featured (is_featured, sort_order),
  INDEX idx_landmarks_municipality (municipality_id),
  INDEX idx_landmarks_created_by (created_by),
  CONSTRAINT fk_landmarks_municipality FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE RESTRICT,
  CONSTRAINT fk_landmarks_created_by   FOREIGN KEY (created_by)      REFERENCES users(id)          ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- 4. Seed Classification, Town Tags & Local History for all 29 Towns
--    (Preserves any custom history already edited by Admin)
-- ------------------------------------------------------------
SET SQL_SAFE_UPDATES = 0;

UPDATE municipalities SET classification = 'city'
WHERE name IN ('Biñan', 'Cabuyao', 'Calamba', 'San Pablo', 'San Pedro', 'Santa Rosa');

UPDATE municipalities SET town_tag = 'crafts'
WHERE name IN ('Paete', 'Lumban', 'Liliw', 'Luisiana', 'Cavinti', 'Famy', 'Mabitac', 'Magdalena', 'Pakil', 'Pangil', 'Pagsanjan', 'San Pablo', 'Santa Rosa');

UPDATE municipalities SET town_tag = 'heritage'
WHERE name IN ('Calamba', 'Pila', 'Nagcarlan', 'Bay', 'Santa Cruz', 'Biñan') AND town_tag = 'general';

UPDATE municipalities SET town_tag = 'delicacies'
WHERE name IN ('Alaminos', 'Calauan', 'Cabuyao', 'Kalayaan', 'Los Baños', 'Majayjay', 'Rizal', 'San Pedro', 'Siniloan', 'Victoria') AND town_tag = 'general';

UPDATE municipalities SET local_history = 'Traditional kakanin making and coconut processing are among the earliest culinary traditions of Alaminos, Laguna. Generations of local families have preserved the slow-cooked recipe for espasol made from toasted glutinous rice flour and fresh coconut milk, celebrated alongside the town\'s annual CoRambLan Festival.'
WHERE name = 'Alaminos' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Biñan is one of Laguna\'s thriving component cities, renowned for its historic plaza, traditional heritage houses, local furniture craftsmanship, and the beloved Classic Puto Biñan steamed daily by generations of family kitchens.'
WHERE name = 'Biñan' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Bay (pronounced Ba-i) was the earliest provincial capital of Laguna in 1571 and gave Laguna de Bay its name. Known for traditional community baking, local residents have long crafted the famous dense and flavorful Monay Ba-i bread.'
WHERE name = 'Bay' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Calamba is one of Laguna\'s oldest and largest cities, famously known as the birthplace of Philippine national hero Dr. José Rizal, born on June 19, 1861 at the historic Rizal ancestral house. Framed by Mt. Makiling and Laguna de Bay, Calamba blends revolutionary heritage with hot-spring resorts, coffee roasters, and lakeside delicacies.'
WHERE name = 'Calamba' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Recognized as the Pineapple Capital of Laguna, Calauan is celebrated for its exceptionally sweet pineapples transformed by local farmers and artisans into piñatuyo, piñachampoy, piñapie, and piña atchara, honored every year during the Pinya Festival.'
WHERE name = 'Calauan' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Cabuyao is a vibrant component city along Laguna de Bay known for its lakeside heritage, bustling local food kitchens producing classic kakanin and cassava cakes, and thriving enterprise corridor.'
WHERE name = 'Cabuyao' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Cavinti is famed for traditional sambalilo hat and pandan mat weaving crafted from abundant upland pandan foliage. Celebrated during the Sambalilo Festival, Cavinti\'s weavers preserve intricate hand-weaving skills passed across generations.'
WHERE name = 'Cavinti' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Long before Famy became an independent municipality in 1910, its residents crafted practical bamboo salakot, bilao, fans, and baskets — a living artisanal tradition celebrated each year at the Kawayan Festival.'
WHERE name = 'Famy' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Kalayaan\'s agricultural heritage revolves around cassava (kamoteng kahoy), inspiring dozens of native Filipino delicacies from nilupak na ube to cassava cake and suman, celebrated annually in the Kamoteng Kahoy Festival.'
WHERE name = 'Kalayaan' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Widely known as the Footwear Capital of Southern Luzon, Liliw\'s famous slipper and shoe industry began in 1931 along Gat Tayaw Street, where family workshops still craft durable, colorful tsinelas and leather sandals by hand.'
WHERE name = 'Liliw' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Nestled at the foot of Mount Makiling, Los Baños became the birthplace of the iconic Original Buko Pie in the early 1960s, turning abundant Laguna young coconuts into the province\'s most famous pasalubong alongside its historic university and thermal springs.'
WHERE name = 'Los Baños' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Luisiana is known as the Home of Pandan Handicrafts. For generations, artisans have practiced paglalala — weaving dried pandan leaves into sturdy bayong, banig mats, hats, and modern woven handbags.'
WHERE name = 'Luisiana' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Lumban is celebrated as the Embroidery Capital of the Philippines, home to Burdang Lumban — delicate hand-embroidered piña and jusi Barong Tagalog and Filipiniana masterpieces crafted by generations of local burdaderas.'
WHERE name = 'Lumban' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Mabitac is known for resourceful natural-fiber craftsmanship using rattan, abaca, bamboo, and malapapaya wood to produce traditional fish traps (bubo), woven furniture, and eco-friendly household wares.'
WHERE name = 'Mabitac' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Magdalena preserves a proud tradition of handmade bamboo craftsmanship — shaping locally harvested bamboo into baskets, furniture, and decorative home pieces rooted in eastern Laguna heritage.'
WHERE name = 'Magdalena' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Set in the cool volcanic foothills of Mt. Banahaw, Majayjay is prized for its centuries-old stone church, crisp highland vegetables, single-origin mountain coffee, and traditional lambanog.'
WHERE name = 'Majayjay' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Nagcarlan is famous for its 1878 Underground Cemetery — a historic meeting place of Katipuneros during the Philippine Revolution — as well as its rich upland harvests, espasol, and crispy shing-a-ling delicacies.'
WHERE name = 'Nagcarlan' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Named after the chisel ("paet"), Paete is the Woodcarving Capital of the Philippines. Since 1580, generations of master artisans have sculpted intricate hardwood reliefs, religious santos, and colorful papier-mâché taka figures.'
WHERE name = 'Paete' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Pagsanjan is renowned for its dramatic gorge and waterfalls navigated by skilled boatmen (bangkeros), historic town arch, woven banig mats, and beloved heritage halo-halo kitchens.'
WHERE name = 'Pagsanjan' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Founded in 1676 between the Sierra Madre and Laguna de Bay, Pakil is famous for delicate kayas wood-shaving folk art, birhen-birhenan cookies, and the centuries-old Turumba Festival.'
WHERE name = 'Pakil' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Founded in 1579 and home to one of Laguna\'s oldest stone churches, Pangil is celebrated for its heritage dish tinuto, sawali bamboo weaving, and scenic Sierra Madre waterfalls.'
WHERE name = 'Pangil' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Granted the royal title La Noble Villa de Pila and declared a National Historical Landmark, Pila preserves a remarkable Spanish-colonial plaza and ancestral houses alongside its salted duck eggs and kesong puti.'
WHERE name = 'Pila' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Founded in 1919 in honor of Dr. José Rizal at the foothills of Mt. Banahaw and Mt. San Cristobal, Rizal is a tranquil upland town celebrated for sweet lanzones, rambutan, meringue, and hand-tied walis tingting.'
WHERE name = 'Rizal' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Known as the City of Seven Lakes, San Pablo blends lush volcanic crater lakes with coconut-based furniture craftsmanship and classic southern Laguna culinary traditions like kulawo.'
WHERE name = 'San Pablo' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Serving as Laguna\'s northern gateway to Metro Manila, San Pedro is celebrated for its sampaguita heritage, local coffee roasters, and classic bakeries famous for mamon and pancit.'
WHERE name = 'San Pedro' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Founded in 1602, Santa Cruz is the provincial capital of Laguna, renowned for its lakeside trade heritage, fresh carabao-milk kesong puti, bibingka de macapuno, and the annual Kesong Puti Festival.'
WHERE name = 'Santa Cruz' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Santa Rosa bridges historic Spanish-era heritage houses and arches with modern enterprise, supporting generations of local footwear makers, furniture workshops, and beloved family eateries.'
WHERE name = 'Santa Rosa' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Located in eastern Laguna near Mt. Romelo and Buruwisan Falls, Siniloan preserves rich culinary traditions including ginataang bayuko, yapyap dishes, kalamay, and native suman.'
WHERE name = 'Siniloan' AND (local_history IS NULL OR local_history = '');

UPDATE municipalities SET local_history = 'Established in 1949 along the southern shore of Laguna de Bay, Victoria is celebrated as the Duck-Raising Capital of the Philippines, famous for kinulob na itik, itlog na pula, balut, and its vibrant Itik Festival.'
WHERE name = 'Victoria' AND (local_history IS NULL OR local_history = '');

SET SQL_SAFE_UPDATES = 1;


-- ------------------------------------------------------------
-- 5. Seed Initial Provincial History Timeline Events (only if empty)
-- ------------------------------------------------------------
INSERT INTO laguna_history_events (era, year_label, title, description, municipality_id, sort_order, is_active, created_by)
SELECT src.era, src.year_label, src.title, src.description, m.id, src.sort_order, 1,
       (SELECT id FROM users ORDER BY id ASC LIMIT 1)
FROM (
  SELECT 'spanish'    AS era, 'Pre-1571 · Pre-Colonial Roots'    AS year_label, 'Early Settlements Along Laguna de Bay'                AS title, 'Long before Spanish arrival, prosperous Tagalog lakeside communities thrived around Bay, Pila, and Lumban — trading pottery, woven mats, rice, and freshwater fish across the largest lake in the Philippines.' AS description, 'Bay'        AS muni_name, 1 AS sort_order
  UNION ALL
  SELECT 'spanish',           '1571 · Founding of La Laguna',                   'Founding of La Provincia de la Laguna',               'Organized in 1571 by Juan de Salcedo with Bay as its earliest capital, lakeside towns flourished around stone churches, ancestral bahay-na-bato plazas, and Franciscan missions — establishing Paete, Pila, Nagcarlan, and Liliw.', 'Pila', 2
  UNION ALL
  SELECT 'rizal',             'June 19, 1861 · Calamba',                        'Birth of Dr. José Rizal in Calamba',                  'Philippine national hero Dr. José Protacio Rizal was born in Calamba in the iconic two-story Rizal ancestral house. The town''s lakeside life, Mt. Makiling backdrop, and local agrarian struggles inspired his lifelong writings.', 'Calamba', 3
  UNION ALL
  SELECT 'revolution',        '1896 – 1898 · Philippine Revolution',            'Revolutionary & Colonial Heritage',                   'Laguna was one of the first eight provinces to rise in the 1896 Philippine Revolution, represented by one of the eight rays of the Philippine flag. Historic plazas in Pila and the Underground Cemetery in Nagcarlan served as secret meeting grounds of Katipuneros.', 'Nagcarlan', 4
  UNION ALL
  SELECT 'crafts',            '1931 – 1960s · Rise of Local Industries',        'Golden Age of Tsinelas, Buko Pie & Burdang Lumban',   'Liliw''s iconic slipper-making began in 1931 along Gat Tayaw Street, Lumban''s hand-embroidered piña Barong Tagalog gained national acclaim, and Los Baños introduced the Original Buko Pie in the early 1960s — turning Laguna into Southern Luzon''s pasalubong capital.', 'Liliw', 5
  UNION ALL
  SELECT 'crafts',            'Today · Living Heritage',                        'Living Artisan Traditions Across Laguna',             'From Paete''s multi-generation woodcarvers and Biñan''s classic puto makers to Santa Cruz''s fresh kesong puti and Calauan''s sweet pineapples, Laguna''s towns keep centuries of craft alive through verified local workshops on LagunaFinds.', 'Paete', 6
) AS src
LEFT JOIN municipalities m ON m.name = src.muni_name
WHERE NOT EXISTS (SELECT 1 FROM laguna_history_events LIMIT 1);


-- ------------------------------------------------------------
-- 6. Seed Initial Featured Heritage Landmarks (only if empty)
-- ------------------------------------------------------------
INSERT INTO heritage_landmarks (municipality_id, name, subtitle, description, image_url, is_featured, sort_order, created_by)
SELECT m.id, src.name, src.subtitle, src.description, src.image_url, 1, src.sort_order,
       (SELECT id FROM users ORDER BY id ASC LIMIT 1)
FROM (
  SELECT 'Calamba' AS muni_name, 'Rizal Shrine · Calamba'  AS name, 'National Hero Birthplace · Est. 1861' AS subtitle, 'Reconstructed Spanish-colonial bahay-na-bato ancestral house where Dr. José Rizal was born and spent his childhood.' AS description, 'assets/images/heritage/rizal-shrine.jpg'        AS image_url, 1 AS sort_order
  UNION ALL
  SELECT 'Pila',                 'Pila Heritage Plaza',             'Spanish-Era Town Center',             'Declared a National Historical Landmark preserving 19th-century ancestral houses and the Diocesan Shrine of San Antonio de Padua.', 'assets/images/heritage/pila-heritage-plaza.jpg', 2
  UNION ALL
  SELECT 'Paete',                'Paete Craft Heritage',            'Woodcarving Capital · Est. 1580',     'Multi-generational artisan workshops where master sculptors carve batikuling hardwood reliefs, santos, and colorful taka.',         'assets/images/heritage/paete-craft-heritage.jpg', 3
) AS src
INNER JOIN municipalities m ON m.name = src.muni_name
WHERE NOT EXISTS (SELECT 1 FROM heritage_landmarks LIMIT 1);
