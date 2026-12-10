-- ============================================================
-- Migration 002: Checkout Metadata Columns & Vouchers Table
-- Run AFTER schema.sql and 001_storefront.sql in phpMyAdmin:
--   mysql -u root lagunafinds < 002_checkout_vouchers.sql
-- Safe to re-run (uses IF NOT EXISTS and INSERT IGNORE).
-- ============================================================

USE lagunafinds;

-- ------------------------------------------------------------
-- 1. Checkout & payment columns on orders
-- ------------------------------------------------------------
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS payment_method  ENUM('cod','gcash') NOT NULL DEFAULT 'cod' AFTER fulfillment,
  ADD COLUMN IF NOT EXISTS payment_receipt VARCHAR(255) DEFAULT NULL AFTER payment_method,
  ADD COLUMN IF NOT EXISTS contact_name    VARCHAR(120) DEFAULT NULL AFTER delivery_address,
  ADD COLUMN IF NOT EXISTS contact_phone   VARCHAR(25)  DEFAULT NULL AFTER contact_name,
  ADD COLUMN IF NOT EXISTS delivery_notes  TEXT         DEFAULT NULL AFTER contact_phone,
  ADD COLUMN IF NOT EXISTS voucher_code    VARCHAR(40)  DEFAULT NULL AFTER discount;

-- ------------------------------------------------------------
-- 2. Vouchers / Promo Codes table
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS vouchers (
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

INSERT IGNORE INTO vouchers
  (code, description, discount_type, discount_value, min_spend, max_discount, usage_limit, expires_at, is_active)
VALUES
  ('LAGUNA10',  '10% off your LagunaFinds order',                'percent', 10.00, 0.00,   300.00, NULL, '2027-12-31 23:59:59', 1),
  ('LAGUNA20',  '20% off orders ₱500 and up (max ₱400 off)',     'percent', 20.00, 500.00, 400.00, NULL, '2027-12-31 23:59:59', 1),
  ('WELCOME50', '₱50 off on orders ₱200 and up',                 'fixed',   50.00, 200.00, NULL,   NULL, '2027-12-31 23:59:59', 1),
  ('PASKO15',   '15% seasonal discount (max ₱350 off)',          'percent', 15.00, 300.00, 350.00, NULL, '2027-12-31 23:59:59', 1);
