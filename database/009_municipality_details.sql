-- ============================================================
-- Migration 009: Municipality Founded Year & Tagline Details
-- Compatible with Aiven MySQL 8.0+ AND XAMPP MariaDB 10.4+
-- Safe to re-run (idempotent, preserves existing Admin edits)
-- ============================================================

USE lagunafinds;

-- ------------------------------------------------------------
-- 1. Safely add `founded_year` & `tagline` to `municipalities`
-- ------------------------------------------------------------
DELIMITER $$

DROP PROCEDURE IF EXISTS _lf_mig009_add_muni_details$$
CREATE PROCEDURE _lf_mig009_add_muni_details()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'municipalities' AND COLUMN_NAME = 'founded_year'
  ) THEN
    ALTER TABLE municipalities
      ADD COLUMN founded_year VARCHAR(20) DEFAULT NULL AFTER town_tag;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'municipalities' AND COLUMN_NAME = 'tagline'
  ) THEN
    ALTER TABLE municipalities
      ADD COLUMN tagline VARCHAR(180) DEFAULT NULL AFTER founded_year;
  END IF;
END$$

DELIMITER ;
CALL _lf_mig009_add_muni_details();
DROP PROCEDURE IF EXISTS _lf_mig009_add_muni_details;

-- ------------------------------------------------------------
-- 2. Seed Founded Year & Tagline for all 29 Laguna Towns & Cities
--    (Preserves any custom values already edited by Admin)
-- ------------------------------------------------------------
SET SQL_SAFE_UPDATES = 0;

UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1873'), tagline = COALESCE(NULLIF(tagline,''), 'Home of Slow-Cooked Espasol & Coconut Delicacies') WHERE name = 'Alaminos';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1571'), tagline = COALESCE(NULLIF(tagline,''), 'First Provincial Capital of Laguna & Home of Monay Ba-i') WHERE name = 'Bay';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1747'), tagline = COALESCE(NULLIF(tagline,''), 'Heritage Plaza City & Home of Classic Puto Biñan') WHERE name = 'Biñan';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1571'), tagline = COALESCE(NULLIF(tagline,''), 'Lakeside Enterprise City & Traditional Kakanin Kitchens') WHERE name = 'Cabuyao';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1742'), tagline = COALESCE(NULLIF(tagline,''), 'Birthplace of Dr. José Rizal & Hot Spring Capital of the Philippines') WHERE name = 'Calamba';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1812'), tagline = COALESCE(NULLIF(tagline,''), 'Pineapple Capital of Laguna & Sweet Tropical Harvests') WHERE name = 'Calauan';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1619'), tagline = COALESCE(NULLIF(tagline,''), 'Highland Falls & Heritage Pandan Sambalilo Weavers') WHERE name = 'Cavinti';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1910'), tagline = COALESCE(NULLIF(tagline,''), 'Eastern Laguna Bamboo Artisans & Kawayan Craftsmanship') WHERE name = 'Famy';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1678'), tagline = COALESCE(NULLIF(tagline,''), 'Upland Cassava Delicacies & Lakeside Heritage') WHERE name = 'Kalayaan';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1571'), tagline = COALESCE(NULLIF(tagline,''), 'Footwear Capital of Southern Luzon Along Gat Tayaw Street') WHERE name = 'Liliw';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1615'), tagline = COALESCE(NULLIF(tagline,''), 'Birthplace of Original Buko Pie & Thermal Springs of Mt. Makiling') WHERE name = 'Los Baños';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1854'), tagline = COALESCE(NULLIF(tagline,''), 'Little Baguio of Laguna & Home of Pandan Handicrafts') WHERE name = 'Luisiana';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1578'), tagline = COALESCE(NULLIF(tagline,''), 'Embroidery Capital of the Philippines & Burdang Lumban Barong') WHERE name = 'Lumban';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1611'), tagline = COALESCE(NULLIF(tagline,''), 'Historic Eastern Town of Natural-Fiber & Rattan Crafts') WHERE name = 'Mabitac';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1820'), tagline = COALESCE(NULLIF(tagline,''), 'Little Hollywood of Laguna & Handmade Bamboo Crafts') WHERE name = 'Magdalena';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1571'), tagline = COALESCE(NULLIF(tagline,''), 'Cool Foothills of Mt. Banahaw, Stone Church & Mountain Coffee') WHERE name = 'Majayjay';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1578'), tagline = COALESCE(NULLIF(tagline,''), 'Home of the 1878 Underground Cemetery & Upland Delicacies') WHERE name = 'Nagcarlan';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1580'), tagline = COALESCE(NULLIF(tagline,''), 'Woodcarving Capital of the Philippines & Artisan Taka Heritage') WHERE name = 'Paete';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1668'), tagline = COALESCE(NULLIF(tagline,''), 'Gateway to Pagsanjan Gorge, Historic Arch & Heritage Kitchens') WHERE name = 'Pagsanjan';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1676'), tagline = COALESCE(NULLIF(tagline,''), 'Home of Delicate Kayas Folk Art & the Turumba Festival') WHERE name = 'Pakil';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1579'), tagline = COALESCE(NULLIF(tagline,''), 'Centuries-Old Stone Church, Sawali Weaving & Heritage Tinuto') WHERE name = 'Pangil';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1578'), tagline = COALESCE(NULLIF(tagline,''), 'La Noble Villa de Pila — National Historical Landmark Plaza') WHERE name = 'Pila';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1919'), tagline = COALESCE(NULLIF(tagline,''), 'Tranquil Foothill Town of Sweet Lanzones & Native Treats') WHERE name = 'Rizal';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1586'), tagline = COALESCE(NULLIF(tagline,''), 'City of Seven Lakes, Coconut Crafts & Southern Laguna Cuisine') WHERE name = 'San Pablo';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1725'), tagline = COALESCE(NULLIF(tagline,''), 'Sampaguita Capital & Northern Gateway of Laguna') WHERE name = 'San Pedro';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1602'), tagline = COALESCE(NULLIF(tagline,''), 'Provincial Capital of Laguna & Home of Fresh Kesong Puti') WHERE name = 'Santa Cruz';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1792'), tagline = COALESCE(NULLIF(tagline,''), 'Lion City of South Luzon Blending Heritage Arches & Local Makers') WHERE name = 'Santa Rosa';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1583'), tagline = COALESCE(NULLIF(tagline,''), 'Sierra Madre Waterfalls & Eastern Laguna Culinary Traditions') WHERE name = 'Siniloan';
UPDATE municipalities SET founded_year = COALESCE(NULLIF(founded_year,''), '1949'), tagline = COALESCE(NULLIF(tagline,''), 'Duck-Raising Capital of the Philippines & Itik Festival Home') WHERE name = 'Victoria';

SET SQL_SAFE_UPDATES = 1;
