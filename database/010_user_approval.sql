-- ============================================================
-- Migration 010: Admin Seller & Rider Account Approval Status
-- Compatible with Aiven MySQL 8.0+ AND XAMPP MariaDB 10.4+
-- Safe to re-run (idempotent; existing accounts stay 'approved')
-- ============================================================

USE lagunafinds;

DELIMITER $$

DROP PROCEDURE IF EXISTS _lf_mig010_add_user_approval$$
CREATE PROCEDURE _lf_mig010_add_user_approval()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'approval_status'
  ) THEN
    ALTER TABLE users
      ADD COLUMN approval_status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved' AFTER is_active;
  END IF;
END$$

DELIMITER ;
CALL _lf_mig010_add_user_approval();
DROP PROCEDURE IF EXISTS _lf_mig010_add_user_approval;
