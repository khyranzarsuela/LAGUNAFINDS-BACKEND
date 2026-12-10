-- ============================================================
-- Migration 004: Municipality Images (`municipalities.image_url`)
-- Run AFTER schema.sql in phpMyAdmin or MySQL CLI:
--   mysql -u root lagunafinds < 004_municipality_images.sql
-- Safe to re-run (uses IF NOT EXISTS).
-- ============================================================

USE lagunafinds;

ALTER TABLE municipalities
  ADD COLUMN IF NOT EXISTS image_url VARCHAR(255) DEFAULT NULL AFTER products;
