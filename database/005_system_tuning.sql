-- ============================================================
-- Migration 005: System Tuning — Product Soft Delete & Category FK
-- Run AFTER schema.sql and 001–004 migrations in phpMyAdmin:
--   mysql -u root lagunafinds < 005_system_tuning.sql
-- Safe to re-run.
-- ============================================================

USE lagunafinds;

-- 1. Add category_id and deleted_at (soft-delete) to products
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS category_id INT UNSIGNED DEFAULT NULL AFTER municipality_id,
  ADD COLUMN IF NOT EXISTS deleted_at  TIMESTAMP NULL DEFAULT NULL AFTER is_active;

-- 2. Backfill category_id from existing categories table
UPDATE products p
INNER JOIN categories c ON LOWER(p.category) = LOWER(c.name)
SET p.category_id = c.id
WHERE p.category_id IS NULL;

-- 3. Add index & foreign key on products.category_id (idempotent)
SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_category_id'
);
SET @sql_idx := IF(@idx_exists = 0, 'ALTER TABLE products ADD INDEX idx_products_category_id (category_id)', 'SELECT 1');
PREPARE stmt FROM @sql_idx; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND CONSTRAINT_NAME = 'fk_products_category'
);
SET @sql_fk := IF(@fk_exists = 0,
  'ALTER TABLE products ADD CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql_fk; EXECUTE stmt; DEALLOCATE PREPARE stmt;
