-- ============================================================
-- LagunaFinds — Consolidated Normalized MySQL Schema (17 Tables)
-- Combines base schema + migrations 001 through 011.
-- Ready for clean installation, submission, and ERD generation
-- in MySQL Workbench (Database -> Reverse Engineer) or phpMyAdmin Designer.
--
-- WARNING: Drops and recreates all tables in `lagunafinds`.
-- To upgrade an existing database WITHOUT losing data, run
-- migrations 001 through 006 incrementally instead.
-- ============================================================

CREATE DATABASE IF NOT EXISTS lagunafinds
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE lagunafinds;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS user_roles;
DROP TABLE IF EXISTS heritage_landmarks;
DROP TABLE IF EXISTS laguna_history_events;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS wishlists;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS deliveries;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS vouchers;
DROP TABLE IF EXISTS cart_items;
DROP TABLE IF EXISTS product_images;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS roles;
DROP TABLE IF EXISTS municipalities;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. Municipalities of Laguna (reference table — 29 towns/cities)
-- ------------------------------------------------------------
CREATE TABLE municipalities (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name              VARCHAR(60)  NOT NULL UNIQUE,
  classification    ENUM('city','municipality') NOT NULL DEFAULT 'municipality',
  town_tag          ENUM('heritage','crafts','delicacies','general') NOT NULL DEFAULT 'general',
  founded_year      VARCHAR(20)  DEFAULT NULL,
  tagline           VARCHAR(180) DEFAULT NULL,
  signature_product VARCHAR(120) DEFAULT NULL,
  products          TEXT         DEFAULT NULL,
  local_history     TEXT         DEFAULT NULL,
  image_url         VARCHAR(255) DEFAULT NULL,
  created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 2. Roles (1=Admin, 2=Seller, 3=User, 4=Rider)
-- ------------------------------------------------------------
CREATE TABLE roles (
  id   TINYINT UNSIGNED PRIMARY KEY,
  name VARCHAR(30) NOT NULL UNIQUE,
  slug VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 3. Categories (lookup table for standardized product grouping)
-- ------------------------------------------------------------
CREATE TABLE categories (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(60) NOT NULL UNIQUE,
  slug       VARCHAR(60) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 4. Users (buyers, sellers, riders, admins)
-- ------------------------------------------------------------
CREATE TABLE users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name      VARCHAR(60)  NOT NULL,
  last_name       VARCHAR(60)  NOT NULL,
  username        VARCHAR(50)  NOT NULL UNIQUE,
  email           VARCHAR(120) NOT NULL UNIQUE,
  phone           VARCHAR(20)  DEFAULT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  role_id         TINYINT UNSIGNED NOT NULL DEFAULT 3,
  municipality_id INT UNSIGNED DEFAULT NULL,
  address         VARCHAR(255) DEFAULT NULL,
  vehicle_type    VARCHAR(40)  DEFAULT NULL,
  vehicle_id      VARCHAR(60)  DEFAULT NULL,
  shop_name       VARCHAR(120) DEFAULT NULL,
  pickup_address  VARCHAR(255) DEFAULT NULL,
  maker_story     TEXT         DEFAULT NULL,
  avatar_url      VARCHAR(255) DEFAULT NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  approval_status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved',
  seller_status   ENUM('none','pending','verified','rejected') NOT NULL DEFAULT 'none',
  is_available    TINYINT(1)   NOT NULL DEFAULT 1,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_users_role_id (role_id),
  INDEX idx_users_municipality_id (municipality_id),
  CONSTRAINT fk_users_role         FOREIGN KEY (role_id)         REFERENCES roles(id)          ON DELETE RESTRICT,
  CONSTRAINT fk_users_municipality FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 5. Products (normalized: category_id FK, photos in product_images)
-- ------------------------------------------------------------
CREATE TABLE products (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  seller_id       INT UNSIGNED NOT NULL,
  municipality_id INT UNSIGNED NOT NULL,
  category_id     INT UNSIGNED DEFAULT NULL,
  name            VARCHAR(160) NOT NULL,
  description     TEXT         DEFAULT NULL,
  price           DECIMAL(10,2) NOT NULL,
  stock           INT UNSIGNED NOT NULL DEFAULT 0,
  badge           VARCHAR(40)  DEFAULT NULL,
  bg_gradient     VARCHAR(120) DEFAULT NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  deleted_at      TIMESTAMP NULL DEFAULT NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_products_seller_id (seller_id),
  INDEX idx_products_municipality_id (municipality_id),
  INDEX idx_products_category_id (category_id),
  CONSTRAINT fk_products_seller       FOREIGN KEY (seller_id)       REFERENCES users(id)          ON DELETE CASCADE,
  CONSTRAINT fk_products_municipality FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE RESTRICT,
  CONSTRAINT fk_products_category     FOREIGN KEY (category_id)     REFERENCES categories(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6. Product Images (single source of truth for cover & gallery photos)
-- ------------------------------------------------------------
CREATE TABLE product_images (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  image_url   VARCHAR(255) NOT NULL,
  is_primary  TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_product_primary (product_id, is_primary, sort_order),
  CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 7. Cart Items (per-user shopping cart)
-- ------------------------------------------------------------
CREATE TABLE cart_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  quantity    INT UNSIGNED NOT NULL DEFAULT 1,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_user_product (user_id, product_id),
  CONSTRAINT fk_cart_items_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_cart_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 8. Vouchers / Promo Codes
-- ------------------------------------------------------------
CREATE TABLE vouchers (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code           VARCHAR(40)  NOT NULL UNIQUE,
  description    VARCHAR(200) NOT NULL,
  discount_type  ENUM('percent','fixed') NOT NULL DEFAULT 'fixed',
  discount_value DECIMAL(10,2) NOT NULL,
  min_spend      DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_discount   DECIMAL(10,2) DEFAULT NULL,
  usage_limit    INT UNSIGNED  DEFAULT NULL,
  used_count     INT UNSIGNED  NOT NULL DEFAULT 0,
  expires_at     DATETIME      DEFAULT NULL,
  is_active      TINYINT(1)    NOT NULL DEFAULT 1,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 9. Orders (with voucher_id FK + historical receipt snapshots)
-- ------------------------------------------------------------
CREATE TABLE orders (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number     VARCHAR(20)  NOT NULL UNIQUE,
  buyer_id         INT UNSIGNED NOT NULL,
  status           ENUM('pending','confirmed','packed','out_for_delivery','delivered','cancelled')
                   NOT NULL DEFAULT 'pending',
  fulfillment      ENUM('pickup','rider','courier') NOT NULL DEFAULT 'pickup',
  payment_method   ENUM('cod','gcash') NOT NULL DEFAULT 'cod',
  payment_receipt  VARCHAR(255) DEFAULT NULL,
  delivery_address VARCHAR(255) DEFAULT NULL,
  contact_name     VARCHAR(120) DEFAULT NULL,
  contact_phone    VARCHAR(25)  DEFAULT NULL,
  delivery_notes   TEXT         DEFAULT NULL,
  subtotal         DECIMAL(10,2) NOT NULL DEFAULT 0,
  delivery_fee     DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount         DECIMAL(10,2) NOT NULL DEFAULT 0,
  voucher_id       INT UNSIGNED DEFAULT NULL,
  voucher_code     VARCHAR(40)  DEFAULT NULL,
  total            DECIMAL(10,2) NOT NULL DEFAULT 0,
  placed_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_orders_buyer_id (buyer_id),
  INDEX idx_orders_status (status),
  INDEX idx_orders_voucher_id (voucher_id),
  CONSTRAINT fk_orders_buyer   FOREIGN KEY (buyer_id)   REFERENCES users(id)    ON DELETE RESTRICT,
  CONSTRAINT fk_orders_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 10. Order Items (line items with historical unit_price snapshot)
-- ------------------------------------------------------------
CREATE TABLE order_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  quantity    INT UNSIGNED NOT NULL,
  unit_price  DECIMAL(10,2) NOT NULL,
  INDEX idx_order_items_order_id (order_id),
  INDEX idx_order_items_product_id (product_id),
  CONSTRAINT fk_order_items_order   FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 11. Deliveries (1:1 rider fulfillment assignment per order)
-- ------------------------------------------------------------
CREATE TABLE deliveries (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id     INT UNSIGNED NOT NULL,
  rider_id     INT UNSIGNED DEFAULT NULL,
  status       ENUM('assigned','picked_up','in_transit','delivered') NOT NULL DEFAULT 'assigned',
  assigned_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  delivered_at TIMESTAMP NULL DEFAULT NULL,
  proof_photo  VARCHAR(255) DEFAULT NULL,
  proof_pin    VARCHAR(10)  DEFAULT NULL,
  notes        TEXT         DEFAULT NULL,
  UNIQUE KEY uq_deliveries_order (order_id),
  INDEX idx_deliveries_rider_id (rider_id),
  CONSTRAINT fk_deliveries_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_deliveries_rider FOREIGN KEY (rider_id) REFERENCES users(id)  ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 12. Reviews (product ratings & verified buyer feedback)
-- ------------------------------------------------------------
CREATE TABLE reviews (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  order_id    INT UNSIGNED DEFAULT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  comment     TEXT         DEFAULT NULL,
  photo_url   TEXT         DEFAULT NULL,
  is_verified TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reviews_product_id (product_id),
  INDEX idx_reviews_user_id (user_id),
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_reviews_order   FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 13. Wishlists (normalized: strictly linked to products via FK)
-- ------------------------------------------------------------
CREATE TABLE wishlists (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED DEFAULT NULL,
  guest_token VARCHAR(64)  DEFAULT NULL,
  product_id  INT UNSIGNED NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wishlists_guest (guest_token),
  UNIQUE KEY uq_wishlist_user_product (user_id, product_id),
  UNIQUE KEY uq_wishlist_guest_product (guest_token, product_id),
  CONSTRAINT fk_wishlists_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_wishlists_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 14. Notifications (per user & normalized role_id FK)
-- ------------------------------------------------------------
CREATE TABLE notifications (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED DEFAULT NULL,
  role_id     TINYINT UNSIGNED DEFAULT NULL,
  title       VARCHAR(160) NOT NULL,
  body        TEXT         DEFAULT NULL,
  link        VARCHAR(255) DEFAULT NULL,
  is_read     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_user (user_id, is_read),
  INDEX idx_notifications_role_id (role_id),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 15. Laguna History Events (provincial timeline linked to towns & admin)
-- ------------------------------------------------------------
CREATE TABLE laguna_history_events (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  era             ENUM('spanish','rizal','revolution','crafts') NOT NULL DEFAULT 'spanish',
  year_label      VARCHAR(60)  NOT NULL,
  title           VARCHAR(160) NOT NULL,
  description     TEXT         NOT NULL,
  municipality_id INT UNSIGNED DEFAULT NULL,
  sort_order      INT UNSIGNED NOT NULL DEFAULT 0,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by      INT UNSIGNED DEFAULT NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_history_era_sort (era, is_active, sort_order),
  INDEX idx_history_municipality (municipality_id),
  INDEX idx_history_created_by (created_by),
  CONSTRAINT fk_history_municipality FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE SET NULL,
  CONSTRAINT fk_history_created_by   FOREIGN KEY (created_by)      REFERENCES users(id)          ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 16. Heritage Landmarks (featured landmarks linked to towns & admin)
-- ------------------------------------------------------------
CREATE TABLE heritage_landmarks (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  municipality_id INT UNSIGNED NOT NULL,
  name            VARCHAR(120) NOT NULL,
  subtitle        VARCHAR(140) DEFAULT NULL,
  description     TEXT         DEFAULT NULL,
  image_url       VARCHAR(255) DEFAULT NULL,
  is_featured     TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order      INT UNSIGNED NOT NULL DEFAULT 0,
  created_by      INT UNSIGNED DEFAULT NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_landmarks_featured (is_featured, sort_order),
  INDEX idx_landmarks_municipality (municipality_id),
  INDEX idx_landmarks_created_by (created_by),
  CONSTRAINT fk_landmarks_municipality FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE RESTRICT,
  CONSTRAINT fk_landmarks_created_by   FOREIGN KEY (created_by)      REFERENCES users(id)          ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 17. User Roles (3NF multi-role junction table for RBAC & Account Switching)
-- ------------------------------------------------------------
CREATE TABLE user_roles (
  user_id    INT UNSIGNED     NOT NULL,
  role_id    TINYINT UNSIGNED NOT NULL,
  granted_at TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role_id),
  INDEX idx_user_roles_role (role_id),
  CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- SEED DATA
-- ============================================================

INSERT INTO municipalities (name, signature_product, products) VALUES
  ('Alaminos', 'Kakanin / Espasol', 'Espasol, Rice Cakes, Kakanin'),
  ('Biñan', 'Furniture & Handicrafts', 'Furniture, Handicrafts, Local Delicacies'),
  ('Bay', 'Monay Ba-i', 'Monay Ba-i Bread, Buko Pie, Local Baked Goods'),
  ('Calamba', 'Coffee & Freshwater Fish', 'Coffee, Bangus, Local Delicacies'),
  ('Calauan', 'Pineapple Products', 'Piñatuyo, Piñachampoy, Piñapie, Piña Putoseko, Piñube, Piña Atchara'),
  ('Cabuyao', 'Fish & Food Products', 'Fresh Fish, Local Delicacies, Processed Foods'),
  ('Cavinti', 'Sambalilo & Pandan Handicrafts', 'Sambalilo Hats, Pandan Mats, Woven Baskets'),
  ('Famy', 'Bamboo Handicrafts', 'Salakot, Bilao, Baskets, Fans (Pamaypay)'),
  ('Kalayaan', 'Kamoteng Kahoy (Cassava)', 'Cassava Cake, Cassava Suman, Cassava Chips'),
  ('Liliw', 'Footwear / Tsinelas', 'Handmade Slippers, Sandals, Leather Shoes'),
  ('Los Baños', 'Buko Pie', 'Buko Pie, Espasol, Fresh Tilapia'),
  ('Luisiana', 'Pandan Handicrafts', 'Bayong, Banig, Pandan Hats, Handbags, Baskets'),
  ('Lumban', 'Embroidery / Burdang Lumban', 'Barong Tagalog, Filipiniana Dresses, Terno, Wedding Gowns, Tablecloths'),
  ('Mabitac', 'Rattan & Natural Fiber Crafts', 'Bubo (Fish Traps), Rattan Furniture, Abaca Products, Toothpicks'),
  ('Magdalena', 'Bamboo Handicrafts', 'Bamboo Baskets, Furniture, Decorations, Accessories'),
  ('Majayjay', 'Mountain Coffee', 'Arabica Coffee, Citrus Fruits'),
  ('Nagcarlan', 'Underground Cemetery & Local Delicacies', 'Local Kakanin, Rice, Agricultural Products'),
  ('Paete', 'Woodcarving & Papier-Mâché', 'Wooden Figures, Religious Images, Souvenirs'),
  ('Pagsanjan', 'Banig Mats & Handicrafts', 'Banig Mats, Woven Products, Local Delicacies'),
  ('Pakil', 'Kayas Wood Shavings', 'Kayas, Birhen-Birhenan Cookies, Kakanin (Espasol, Bibingka, Puto Bumbong)'),
  ('Pangil', 'Tinuto & Woven Crafts', 'Tinuto, Yema Cakes, Cassava Cakes, Sawali, Bamboo Crafts'),
  ('Pila', 'Salted Duck Eggs & Kesong Puti', 'Itlog na Maalat, Kesong Puti, Bibingka, Puto'),
  ('Rizal', 'Lanzones & Homemade Sweets', 'Lanzones, Rambutan, Meringue, Walis Tingting, Coconut Products'),
  ('San Pablo', 'Furniture', 'Furniture, Local Delicacies'),
  ('San Pedro', 'Coffee & Agribusiness', 'Coffee, Agricultural Products, Local Delicacies'),
  ('Santa Cruz', 'Kesong Puti', 'Kesong Puti, Bibingka de Macapuno, Uraro'),
  ('Santa Rosa', 'Footwear & Furniture', 'Footwear, Furniture, Industrial Products'),
  ('Siniloan', 'Ginataang Bayuko & Native Delicacies', 'Ginataang Bayuko, Yapyap Dishes, Kalamay, Puto, Latik'),
  ('Victoria', 'Duck Products', 'Kinulob na Itik, Itlog na Pula, Balut, Penoy');

INSERT INTO roles (id, name, slug) VALUES
  (1, 'Admin',  'admin'),
  (2, 'Seller', 'seller'),
  (3, 'User',   'buyer'),
  (4, 'Rider',  'rider');

INSERT INTO categories (name, slug) VALUES
  ('Woodcarving',             'woodcarving'),
  ('Embroidery / Barong',     'embroidery'),
  ('Footwear / Tsinelas',     'footwear'),
  ('Pasalubong & Delicacies', 'pasalubong'),
  ('Handicrafts',             'handicrafts'),
  ('Local Agri Products',     'agri');

-- Demo accounts (password for all: demo1234)
INSERT INTO users
  (first_name, last_name, username, email, phone, password_hash, role_id, municipality_id, address, vehicle_type, vehicle_id, shop_name, pickup_address, maker_story)
VALUES
  (
    'LagunaFinds', 'Admin', 'admin', 'admin@lagunafinds.com', '09170000001',
    '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe',
    1, 26, 'Capitol Compound, Santa Cruz, Laguna', NULL, NULL, NULL, NULL, NULL
  ),
  (
    'Arturo', 'Mendoza', 'seller', 'seller@lagunafinds.com', '09170000002',
    '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe',
    2, 18, '123 Rizal St, Paete, Laguna', NULL, NULL,
    'Mang Arturo''s Woodcraft', '123 Rizal St, Paete, Laguna',
    'Three generations of traditional Paete woodcarving craftsmanship.'
  ),
  (
    'Juan', 'Dela Cruz', 'buyer', 'buyer@lagunafinds.com', '09170000003',
    '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe',
    3, 26, '45 P. Burgos St, Santa Cruz, Laguna', NULL, NULL, NULL, NULL, NULL
  ),
  (
    'Mark', 'Villanueva', 'rider', 'rider@lagunafinds.com', '09170000004',
    '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe',
    4, 11, '88 Lopez Ave, Los Baños, Laguna', 'motorcycle', 'MC 1234', NULL, NULL, NULL
  );

-- Seed multi-role RBAC eligibility & verified seller status for demo accounts
UPDATE users SET seller_status = 'verified' WHERE username = 'seller';

INSERT INTO user_roles (user_id, role_id)
SELECT id, 1 FROM users WHERE username = 'admin'
UNION ALL
SELECT id, 3 FROM users WHERE username = 'seller'
UNION ALL
SELECT id, 2 FROM users WHERE username = 'seller'
UNION ALL
SELECT id, 3 FROM users WHERE username = 'buyer'
UNION ALL
SELECT id, 3 FROM users WHERE username = 'rider'
UNION ALL
SELECT id, 4 FROM users WHERE username = 'rider';

INSERT INTO vouchers
  (code, description, discount_type, discount_value, min_spend, max_discount, usage_limit, expires_at, is_active)
VALUES
  ('LAGUNA10',  '10% off your LagunaFinds order',                'percent', 10.00, 0.00,   300.00, NULL, '2027-12-31 23:59:59', 1),
  ('LAGUNA20',  '20% off orders ₱500 and up (max ₱400 off)',     'percent', 20.00, 500.00, 400.00, NULL, '2027-12-31 23:59:59', 1),
  ('WELCOME50', '₱50 off on orders ₱200 and up',                 'fixed',   50.00, 200.00, NULL,   NULL, '2027-12-31 23:59:59', 1),
  ('PASKO15',   '15% seasonal discount (max ₱350 off)',          'percent', 15.00, 300.00, 350.00, NULL, '2027-12-31 23:59:59', 1);

-- Seed sample Laguna products
SET @seller_id = (SELECT id FROM users WHERE role_id = 2 ORDER BY id ASC LIMIT 1);
SET @buyer_id  = (SELECT id FROM users WHERE role_id = 3 ORDER BY id ASC LIMIT 1);

INSERT INTO products (seller_id, municipality_id, category_id, name, description, price, stock, badge, bg_gradient, is_active)
SELECT @seller_id, m.id, c.id, s.name, s.description, s.price, s.stock, s.badge, s.bg_gradient, 1
FROM (
  SELECT 'Paete' AS muni, 'Woodcarving' AS cat, 'Hand-Carved Wooden Figure' AS name,
         'Authentic hand-carved batikuling hardwood figurine crafted by Paete master carvers. Smooth natural oil finish ideal for home display or heirloom gifting.' AS description,
         450.00 AS price, 24 AS stock, 'New' AS badge,
         'linear-gradient(135deg,#c8a87a,#e8d5b0)' AS bg_gradient
  UNION ALL
  SELECT 'Los Baños', 'Local Agri Products', 'Fresh Tilapia Pack (1 kg)',
         'Freshly harvested Laguna de Bay tilapia cleaned and chilled on the day of delivery from Los Baños fisherfolk cooperatives.',
         180.00, 35, NULL,
         'linear-gradient(135deg,#b8d4ba,#7a9e7e)'
  UNION ALL
  SELECT 'Bay', 'Pasalubong & Delicacies', 'Classic Buko Pie (9-inch)',
         'Warm golden pastry filled with tender young Laguna coconut strips and rich creamy custard, baked fresh daily in Bay.',
         220.00, 40, 'Best Seller',
         'linear-gradient(135deg,#e8c87a,#f5e4a8)'
  UNION ALL
  SELECT 'Lumban', 'Embroidery / Barong', 'Hand-Embroidered Table Runner',
         'Fine traditional Burdang Lumban calado embroidery on woven piña-organza fabric, handcrafted by local artisans.',
         680.00, 14, NULL,
         'linear-gradient(135deg,#c8a0c0,#e8d0e4)'
  UNION ALL
  SELECT 'Liliw', 'Footwear / Tsinelas', 'Handmade Leather Tsinelas',
         'Durable cushioned abaca-and-leather slippers lovingly hand-stitched along Gat Tayaw Street in Liliw, Laguna.',
         350.00, 50, 'Local Fave',
         'linear-gradient(135deg,#d4b896,#f0d8bc)'
  UNION ALL
  SELECT 'Santa Cruz', 'Pasalubong & Delicacies', 'Sta. Cruz Kesong Puti (250g)',
         'Soft, lightly salted fresh carabao milk white cheese wrapped in banana leaves—the proud delicacy of Santa Cruz.',
         165.00, 30, NULL,
         'linear-gradient(135deg,#a0b8e8,#d0ddf5)'
  UNION ALL
  SELECT 'Majayjay', 'Local Agri Products', 'Mt. Banahaw Arabica Coffee (200g)',
         'Single-origin medium-roast Arabica coffee beans grown on the cool highlands of Majayjay at the foot of Mount Banahaw.',
         320.00, 28, NULL,
         'linear-gradient(135deg,#7a5240,#c8a090)'
  UNION ALL
  SELECT 'Pakil', 'Handicrafts', 'Handmade Kayas & Parol Decor',
         'Intricate hand-shaved kayas woodcraft star lantern crafted by Pakil heritage artisans for festive home displays.',
         380.00, 18, 'New',
         'linear-gradient(135deg,#5a8e68,#a0c8a8)'
  UNION ALL
  SELECT 'Pangil', 'Handicrafts', 'Woven Pandan Bayong Basket',
         'Sturdy eco-friendly handwoven bayong made from sun-dried pandan leaves by Pangil weaving collectives.',
         290.00, 22, NULL,
         'linear-gradient(135deg,#c8c080,#e8e0a8)'
  UNION ALL
  SELECT 'Nagcarlan', 'Pasalubong & Delicacies', 'Traditional Espasol (12 pcs)',
         'Soft toasted glutinous rice rolls cooked in coconut milk and dusted with roasted rice flour, freshly made in Nagcarlan.',
         120.00, 60, NULL,
         'linear-gradient(135deg,#8e7a5a,#c8b090)'
  UNION ALL
  SELECT 'Pagsanjan', 'Handicrafts', 'Handwoven Banig Mat',
         'Breathable handwoven natural fiber sleeping and decor mat crafted using generations-old Pagsanjan weaving patterns.',
         540.00, 16, 'Heritage',
         'linear-gradient(135deg,#4a7a8a,#8ab8c8)'
  UNION ALL
  SELECT 'Lumban', 'Embroidery / Barong', 'Barong Tagalog (Hand-Embroidered)',
         'Heirloom-grade hand-embroidered Barong Tagalog featuring intricate Burdang Lumban motifs on breathable jusi-piña blend.',
         2800.00, 8, 'Heritage',
         'linear-gradient(135deg,#9a7a9a,#c8a8c8)'
) AS s
INNER JOIN municipalities m ON m.name = s.muni
INNER JOIN categories c ON c.name = s.cat;

SET @first_prod = (SELECT id FROM products ORDER BY id ASC LIMIT 1);

INSERT INTO reviews (product_id, user_id, order_id, rating, comment, is_verified)
SELECT @first_prod, @buyer_id, NULL, 5,
       'Super ganda ng carving! Napakalinis ng detalye at maayos ang packaging pagdating. Authentic Paete craftsmanship talaga.',
       1
WHERE @first_prod IS NOT NULL AND @buyer_id IS NOT NULL;
