-- ============================================================
-- Migration 006: Phase 1 Normalization (3NF Cleanup)
-- Run AFTER schema.sql and migrations 001–005 in phpMyAdmin:
--   mysql -u root lagunafinds < 006_normalization.sql
-- Safe to re-run (all steps guarded with INFORMATION_SCHEMA).
--
-- Changes:
--   1. product_images: add is_primary flag, migrate products.image_url,
--      and drop redundant products.image_url
--   2. products: backfill category_id, drop redundant products.category
--   3. wishlists: link strictly via product_id (NOT NULL FK) and drop
--      stale duplicated columns (product_key, name, town, price, img)
--   4. orders: add voucher_id FK -> vouchers(id) and backfill
--   5. notifications: replace role ENUM with role_id FK -> roles(id)
-- ============================================================

USE lagunafinds;

-- ------------------------------------------------------------
-- 1. Merge products.image_url into product_images (is_primary)
-- ------------------------------------------------------------
ALTER TABLE product_images
  ADD COLUMN IF NOT EXISTS is_primary TINYINT(1) NOT NULL DEFAULT 0 AFTER image_url;

SET @pi_idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_images' AND INDEX_NAME = 'idx_product_primary'
);
SET @sql := IF(@pi_idx = 0,
  'ALTER TABLE product_images ADD INDEX idx_product_primary (product_id, is_primary, sort_order)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_prod_img := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'image_url'
);
SET @sql := IF(@has_prod_img > 0,
  'INSERT INTO product_images (product_id, image_url, is_primary, sort_order)
   SELECT p.id, p.image_url, 1, 0
   FROM products p
   WHERE p.image_url IS NOT NULL AND TRIM(p.image_url) <> ""
     AND NOT EXISTS (
       SELECT 1 FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1
     )',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_prod_img > 0,
  'ALTER TABLE products DROP COLUMN image_url',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 2. Drop redundant products.category VARCHAR (rely on category_id FK)
-- ------------------------------------------------------------
SET @has_prod_cat := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'category'
);
SET @sql := IF(@has_prod_cat > 0,
  'UPDATE products p
   INNER JOIN categories c ON LOWER(p.category) = LOWER(c.name)
   SET p.category_id = c.id
   WHERE p.category_id IS NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @cat_idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_category'
);
SET @sql := IF(@cat_idx > 0, 'ALTER TABLE products DROP INDEX idx_category', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_prod_cat > 0, 'ALTER TABLE products DROP COLUMN category', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 3. Normalize wishlists (strict FK to products, drop copied fields)
-- ------------------------------------------------------------
SET @has_wl_name := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wishlists' AND COLUMN_NAME = 'name'
);
SET @sql := IF(@has_wl_name > 0,
  'UPDATE wishlists w
   INNER JOIN products p ON LOWER(p.name) = LOWER(w.name)
   SET w.product_id = p.id
   WHERE w.product_id IS NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Remove orphaned legacy wishlist rows that do not map to any real DB product
DELETE FROM wishlists WHERE product_id IS NULL;

-- Deduplicate before creating unique keys on (user_id, product_id) and (guest_token, product_id)
DELETE w1 FROM wishlists w1
INNER JOIN wishlists w2
  ON w1.id > w2.id
 AND w1.product_id = w2.product_id
 AND ((w1.user_id IS NOT NULL AND w1.user_id = w2.user_id)
   OR (w1.guest_token IS NOT NULL AND w1.guest_token = w2.guest_token));

-- Replace old nullable product_id FK (ON DELETE SET NULL) with NOT NULL + ON DELETE CASCADE
SET @old_wl_fk := (
  SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'wishlists'
    AND COLUMN_NAME = 'product_id'
    AND REFERENCED_TABLE_NAME = 'products'
    AND CONSTRAINT_NAME <> 'fk_wishlists_product'
  LIMIT 1
);
SET @sql := IF(@old_wl_fk IS NOT NULL,
  CONCAT('ALTER TABLE wishlists DROP FOREIGN KEY `', @old_wl_fk, '`'),
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE wishlists
  MODIFY COLUMN product_id INT UNSIGNED NOT NULL;

SET @new_wl_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wishlists' AND CONSTRAINT_NAME = 'fk_wishlists_product'
);
SET @sql := IF(@new_wl_fk = 0,
  'ALTER TABLE wishlists ADD CONSTRAINT fk_wishlists_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Add new unique indexes BEFORE dropping uq_user_item so the user_id FK always has a backing index
SET @uq_up := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wishlists' AND INDEX_NAME = 'uq_wishlist_user_product'
);
SET @sql := IF(@uq_up = 0,
  'ALTER TABLE wishlists ADD UNIQUE KEY uq_wishlist_user_product (user_id, product_id)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @uq_gp := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wishlists' AND INDEX_NAME = 'uq_wishlist_guest_product'
);
SET @sql := IF(@uq_gp = 0,
  'ALTER TABLE wishlists ADD UNIQUE KEY uq_wishlist_guest_product (guest_token, product_id)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Now safe to drop old unique indexes
SET @uq1 := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wishlists' AND INDEX_NAME = 'uq_user_item'
);
SET @sql := IF(@uq1 > 0, 'ALTER TABLE wishlists DROP INDEX uq_user_item', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @uq2 := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wishlists' AND INDEX_NAME = 'uq_guest_item'
);
SET @sql := IF(@uq2 > 0, 'ALTER TABLE wishlists DROP INDEX uq_guest_item', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Drop redundant legacy columns from wishlists
ALTER TABLE wishlists
  DROP COLUMN IF EXISTS product_key,
  DROP COLUMN IF EXISTS name,
  DROP COLUMN IF EXISTS town,
  DROP COLUMN IF EXISTS price,
  DROP COLUMN IF EXISTS img;

-- ------------------------------------------------------------
-- 4. Link orders.voucher_id FK -> vouchers(id)
-- ------------------------------------------------------------
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS voucher_id INT UNSIGNED DEFAULT NULL AFTER discount;

UPDATE orders o
INNER JOIN vouchers v ON UPPER(o.voucher_code) = UPPER(v.code)
SET o.voucher_id = v.id
WHERE o.voucher_id IS NULL AND o.voucher_code IS NOT NULL;

SET @ord_v_idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_voucher_id'
);
SET @sql := IF(@ord_v_idx = 0, 'ALTER TABLE orders ADD INDEX idx_orders_voucher_id (voucher_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ord_v_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND CONSTRAINT_NAME = 'fk_orders_voucher'
);
SET @sql := IF(@ord_v_fk = 0,
  'ALTER TABLE orders ADD CONSTRAINT fk_orders_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 5. Normalize notifications.role ENUM -> notifications.role_id FK
-- ------------------------------------------------------------
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS role_id TINYINT UNSIGNED DEFAULT NULL AFTER user_id;

SET @has_notif_role := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'role'
);
SET @sql := IF(@has_notif_role > 0,
  'UPDATE notifications n
   INNER JOIN roles r ON r.slug = n.role
   SET n.role_id = r.id
   WHERE n.role_id IS NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE notifications n
INNER JOIN users u ON u.id = n.user_id
SET n.role_id = u.role_id
WHERE n.role_id IS NULL;

SET @sql := IF(@has_notif_role > 0,
  'ALTER TABLE notifications DROP COLUMN role',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @notif_r_idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND INDEX_NAME = 'idx_notifications_role_id'
);
SET @sql := IF(@notif_r_idx = 0, 'ALTER TABLE notifications ADD INDEX idx_notifications_role_id (role_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @notif_r_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND CONSTRAINT_NAME = 'fk_notifications_role'
);
SET @sql := IF(@notif_r_fk = 0,
  'ALTER TABLE notifications ADD CONSTRAINT fk_notifications_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
