-- ============================================================
-- Migration 001: Public Storefront Enhancements & Seed Data
-- Run AFTER schema.sql in phpMyAdmin or MySQL CLI:
--   mysql -u root lagunafinds < 001_storefront.sql
-- Safe to re-run (uses IF NOT EXISTS and guards against duplicate seeds).
-- ============================================================

USE lagunafinds;

-- ------------------------------------------------------------
-- 1. Categories reference table (used by Catalog filters & Admin CMS)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(60) NOT NULL UNIQUE,
  slug       VARCHAR(60) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name, slug) VALUES
  ('Woodcarving',             'woodcarving'),
  ('Embroidery / Barong',     'embroidery'),
  ('Footwear / Tsinelas',     'footwear'),
  ('Pasalubong & Delicacies', 'pasalubong'),
  ('Handicrafts',             'handicrafts'),
  ('Local Agri Products',     'agri');

-- ------------------------------------------------------------
-- 2. Optional storefront display columns on products & reviews
-- ------------------------------------------------------------
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS badge       VARCHAR(40)  DEFAULT NULL AFTER category,
  ADD COLUMN IF NOT EXISTS bg_gradient VARCHAR(120) DEFAULT NULL AFTER image_url;

ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS photo_url   TEXT         DEFAULT NULL AFTER comment;

-- ------------------------------------------------------------
-- 3. Seed sample Laguna products (only if products table is empty)
--    Assigned to the seeded Seller account (seller@lagunafinds.com)
-- ------------------------------------------------------------
SET @seller_id = (SELECT id FROM users WHERE role_id = 2 ORDER BY id ASC LIMIT 1);
SET @buyer_id  = (SELECT id FROM users WHERE role_id = 3 ORDER BY id ASC LIMIT 1);

INSERT INTO products (seller_id, municipality_id, name, description, price, stock, category, badge, image_url, bg_gradient, is_active)
SELECT @seller_id, m.id, s.name, s.description, s.price, s.stock, s.category, s.badge, NULL, s.bg_gradient, 1
FROM (
  SELECT 'Paete' AS muni, 'Hand-Carved Wooden Figure' AS name,
         'Authentic hand-carved batikuling hardwood figurine crafted by Paete master carvers. Smooth natural oil finish ideal for home display or heirloom gifting.' AS description,
         450.00 AS price, 24 AS stock, 'Woodcarving' AS category, 'New' AS badge,
         'linear-gradient(135deg,#c8a87a,#e8d5b0)' AS bg_gradient
  UNION ALL
  SELECT 'Los Baños', 'Fresh Tilapia Pack (1 kg)',
         'Freshly harvested Laguna de Bay tilapia cleaned and chilled on the day of delivery from Los Baños fisherfolk cooperatives.',
         180.00, 35, 'Local Agri Products', NULL,
         'linear-gradient(135deg,#b8d4ba,#7a9e7e)'
  UNION ALL
  SELECT 'Bay', 'Classic Buko Pie (9-inch)',
         'Warm golden pastry filled with tender young Laguna coconut strips and rich creamy custard, baked fresh daily in Bay.',
         220.00, 40, 'Pasalubong & Delicacies', 'Best Seller',
         'linear-gradient(135deg,#e8c87a,#f5e4a8)'
  UNION ALL
  SELECT 'Lumban', 'Hand-Embroidered Table Runner',
         'Fine traditional Burdang Lumban calado embroidery on woven piña-organza fabric, handcrafted by local artisans.',
         680.00, 14, 'Embroidery / Barong', NULL,
         'linear-gradient(135deg,#c8a0c0,#e8d0e4)'
  UNION ALL
  SELECT 'Liliw', 'Handmade Leather Tsinelas',
         'Durable cushioned abaca-and-leather slippers lovingly hand-stitched along Gat Tayaw Street in Liliw, Laguna.',
         350.00, 50, 'Footwear / Tsinelas', 'Local Fave',
         'linear-gradient(135deg,#d4b896,#f0d8bc)'
  UNION ALL
  SELECT 'Santa Cruz', 'Sta. Cruz Kesong Puti (250g)',
         'Soft, lightly salted fresh carabao milk white cheese wrapped in banana leaves—the proud delicacy of Santa Cruz.',
         165.00, 30, 'Pasalubong & Delicacies', NULL,
         'linear-gradient(135deg,#a0b8e8,#d0ddf5)'
  UNION ALL
  SELECT 'Majayjay', 'Mt. Banahaw Arabica Coffee (200g)',
         'Single-origin medium-roast Arabica coffee beans grown on the cool highlands of Majayjay at the foot of Mount Banahaw.',
         320.00, 28, 'Local Agri Products', NULL,
         'linear-gradient(135deg,#7a5240,#c8a090)'
  UNION ALL
  SELECT 'Pakil', 'Handmade Kayas & Parol Decor',
         'Intricate hand-shaved kayas woodcraft star lantern crafted by Pakil heritage artisans for festive home displays.',
         380.00, 18, 'Handicrafts', 'New',
         'linear-gradient(135deg,#5a8e68,#a0c8a8)'
  UNION ALL
  SELECT 'Pangil', 'Woven Pandan Bayong Basket',
         'Sturdy eco-friendly handwoven bayong made from sun-dried pandan leaves by Pangil weaving collectives.',
         290.00, 22, 'Handicrafts', NULL,
         'linear-gradient(135deg,#c8c080,#e8e0a8)'
  UNION ALL
  SELECT 'Nagcarlan', 'Traditional Espasol (12 pcs)',
         'Soft toasted glutinous rice rolls cooked in coconut milk and dusted with roasted rice flour, freshly made in Nagcarlan.',
         120.00, 60, 'Pasalubong & Delicacies', NULL,
         'linear-gradient(135deg,#8e7a5a,#c8b090)'
  UNION ALL
  SELECT 'Pagsanjan', 'Handwoven Banig Mat',
         'Breathable handwoven natural fiber sleeping and decor mat crafted using generations-old Pagsanjan weaving patterns.',
         540.00, 16, 'Handicrafts', 'Heritage',
         'linear-gradient(135deg,#4a7a8a,#8ab8c8)'
  UNION ALL
  SELECT 'Lumban', 'Barong Tagalog (Hand-Embroidered)',
         'Heirloom-grade hand-embroidered Barong Tagalog featuring intricate Burdang Lumban motifs on breathable jusi-piña blend.',
         2800.00, 8, 'Embroidery / Barong', 'Heritage',
         'linear-gradient(135deg,#9a7a9a,#c8a8c8)'
) AS s
INNER JOIN municipalities m ON m.name = s.muni
WHERE @seller_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM products LIMIT 1);

-- ------------------------------------------------------------
-- 4. Seed sample reviews (only if reviews table is empty)
-- ------------------------------------------------------------
SET @first_prod = (SELECT id FROM products ORDER BY id ASC LIMIT 1);

INSERT INTO reviews (product_id, user_id, order_id, rating, comment, is_verified)
SELECT @first_prod, @buyer_id, NULL, 5,
       'Super ganda ng carving! Napakalinis ng detalye at maayos ang packaging pagdating. Authentic Paete craftsmanship talaga.',
       1
WHERE @first_prod IS NOT NULL
  AND @buyer_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM reviews LIMIT 1);
