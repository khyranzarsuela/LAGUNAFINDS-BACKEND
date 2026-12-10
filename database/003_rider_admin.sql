-- ============================================================
-- Migration 003: Rider Availability & Proof-of-Delivery Columns
-- Run AFTER schema.sql, 001_storefront.sql, and 002_checkout_vouchers.sql:
--   mysql -u root lagunafinds < 003_rider_admin.sql
-- Safe to re-run (uses IF NOT EXISTS).
-- ============================================================

USE lagunafinds;

-- Rider online/offline availability flag
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_available TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active;

-- Proof of delivery & rider delivery notes
ALTER TABLE deliveries
  ADD COLUMN IF NOT EXISTS proof_photo VARCHAR(255) DEFAULT NULL AFTER delivered_at,
  ADD COLUMN IF NOT EXISTS proof_pin   VARCHAR(10)  DEFAULT NULL AFTER proof_photo,
  ADD COLUMN IF NOT EXISTS notes       TEXT         DEFAULT NULL AFTER proof_pin;
