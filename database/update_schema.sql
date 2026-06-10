-- BeU Delivery – Schema Update / Patch
-- Run this after the main schema.sql if upgrading an existing DB

SET FOREIGN_KEY_CHECKS = 0;

-- ── store_images table ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `store_images` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `merchant_id` INT NOT NULL,
  `image_path` VARCHAR(500) NOT NULL,
  `display_order` INT DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`merchant_id`) ON DELETE CASCADE,
  INDEX `idx_merchant_images` (`merchant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── store_hours table ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `store_hours` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `merchant_id` INT NOT NULL,
  `day_of_week` TINYINT NOT NULL COMMENT '0=Sunday … 6=Saturday',
  `open_time` TIME DEFAULT NULL,
  `close_time` TIME DEFAULT NULL,
  `is_closed` TINYINT(1) DEFAULT 0,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`merchant_id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_merchant_day` (`merchant_id`, `day_of_week`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── payout_history table ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payout_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `merchant_id` INT NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `payout_date` DATE NOT NULL,
  `status` ENUM('pending','processing','completed','failed') DEFAULT 'pending',
  `reference` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`merchant_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Add missing columns ───────────────────────────────────────────────────────
-- merchant_earnings: add transaction_date if missing
ALTER TABLE `merchant_earnings`
  ADD COLUMN IF NOT EXISTS `transaction_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS `delivery_fee_earned` DECIMAL(10,2) DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `gross_amount` DECIMAL(10,2) DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `commission_fee` DECIMAL(10,2) DEFAULT 0.00;

-- Sync gross_amount / commission_fee from existing columns if 0
UPDATE `merchant_earnings`
SET gross_amount   = order_amount,
    commission_fee = commission_amount
WHERE gross_amount = 0;

-- transactions: add updated_at if missing
ALTER TABLE `transactions`
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- orders: add order_number column if missing
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `order_number` VARCHAR(50) UNIQUE;

-- fill any NULL order_numbers
UPDATE `orders` SET `order_number` = CONCAT('ORD-', LPAD(id, 6, '0')) WHERE `order_number` IS NULL;

-- merchants: add total_orders if missing
ALTER TABLE `merchants`
  ADD COLUMN IF NOT EXISTS `total_orders` INT DEFAULT 0;

-- merchant_reviews: fix wrong usage (used for admin review table, not customer reviews)
-- Add admin-review columns
ALTER TABLE `merchant_reviews`
  ADD COLUMN IF NOT EXISTS `status` ENUM('pending','approved','rejected') DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS `admin_comments` TEXT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `reviewed_at` DATETIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `reviewed_by` INT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `verification_score` INT DEFAULT NULL;

SET FOREIGN_KEY_CHECKS = 1;

-- ── Default admin user (password: Admin@123) ─────────────────────────────────
INSERT IGNORE INTO `users` (phone, email, first_name, last_name, password_hash, user_type, is_verified, is_active, agreed_to_terms)
VALUES ('+251911000001', 'admin@beudelivery.com', 'Admin', 'BeU',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'admin', 1, 1, 1);

-- Ensure admin has admin role
INSERT IGNORE INTO `user_roles` (user_id, role_id)
SELECT u.id, r.id FROM users u, roles r
WHERE u.email = 'admin@beudelivery.com' AND r.name = 'admin';
