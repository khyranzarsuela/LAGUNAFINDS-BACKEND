-- ============================================================
-- Migration 011: Strict Multi-Role RBAC & Account Switching
-- Compatible with Aiven MySQL 8.0+ AND XAMPP MariaDB 10.4+
-- Safe to re-run (idempotent; preserves all existing data)
-- ============================================================

USE lagunafinds;

-- 1. Junction table for multi-role eligibility (3NF)
--    Admins:  [1]        (Admin only — no account switching)
--    Buyers:  [3]        (Buyer only)
--    Sellers: [3, 2]     (Can switch between Buyer & Seller)
--    Riders:  [3, 4]     (Can switch between Buyer & Rider)
CREATE TABLE IF NOT EXISTS user_roles (
  user_id    INT UNSIGNED     NOT NULL,
  role_id    TINYINT UNSIGNED NOT NULL,
  granted_at TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role_id),
  INDEX idx_user_roles_role (role_id),
  CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 2. Add seller_status column to users (tracks Buyer -> Shop Registration flow)
DELIMITER $$

DROP PROCEDURE IF EXISTS _lf_mig011_add_seller_status$$
CREATE PROCEDURE _lf_mig011_add_seller_status()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'seller_status'
  ) THEN
    IF EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'approval_status'
    ) THEN
      ALTER TABLE users
        ADD COLUMN seller_status ENUM('none','pending','verified','rejected') NOT NULL DEFAULT 'none' AFTER approval_status;
    ELSE
      ALTER TABLE users
        ADD COLUMN seller_status ENUM('none','pending','verified','rejected') NOT NULL DEFAULT 'none' AFTER is_active;
    END IF;
  END IF;
END$$

DELIMITER ;
CALL _lf_mig011_add_seller_status();
DROP PROCEDURE IF EXISTS _lf_mig011_add_seller_status;

-- 3. Backfill user_roles & seller_status for all existing accounts
SET SQL_SAFE_UPDATES = 0;

-- Admins: strictly Admin role only
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT id, 1 FROM users WHERE role_id = 1;

-- Buyers: Buyer role
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT id, 3 FROM users WHERE role_id = 3;

-- Active Sellers: Buyer + Seller roles, seller_status = 'verified'
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT id, 3 FROM users WHERE role_id = 2 AND is_active = 1;

INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT id, 2 FROM users WHERE role_id = 2 AND is_active = 1;

UPDATE users
SET seller_status = 'verified'
WHERE role_id = 2 AND is_active = 1 AND seller_status = 'none';

-- Pending / inactive Sellers: mark seller_status = 'pending' if not rejected
UPDATE users
SET seller_status = 'pending'
WHERE role_id = 2 AND is_active = 0 AND seller_status = 'none';

-- Active Riders: Buyer + Rider roles
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT id, 3 FROM users WHERE role_id = 4 AND is_active = 1;

INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT id, 4 FROM users WHERE role_id = 4 AND is_active = 1;

SET SQL_SAFE_UPDATES = 1;
