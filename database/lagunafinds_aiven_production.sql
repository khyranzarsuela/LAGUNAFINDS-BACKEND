-- ============================================================
-- LagunaFinds — Single-Import Production Dump for Aiven MySQL 8
-- Includes:
--   * All 14 normalized tables (inline PRIMARY KEYs for Aiven sql_require_primary_key=ON)
--   * 100% of your latest data (29 municipalities with photos, 6 users,
--     products, product_images, orders, order_items, deliveries, notifications, vouchers)
--   * All 4 Views, 5 Triggers, and 4 Stored Procedures (no root@localhost DEFINER)
--
-- Safe to run in ONE click in MySQL Workbench on Aiven or phpMyAdmin!
-- ============================================================

CREATE DATABASE IF NOT EXISTS lagunafinds
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE lagunafinds;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;

-- Clean slate (views, procedures, tables)
DROP VIEW IF EXISTS vw_low_stock_products;
DROP VIEW IF EXISTS vw_municipality_sales;
DROP VIEW IF EXISTS vw_product_catalog;
DROP VIEW IF EXISTS vw_rider_delivery_summary;

DROP TABLE IF EXISTS wishlists;
DROP TABLE IF EXISTS notifications;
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

-- ============================================================
-- 1. TABLE DEFINITIONS (with inline PRIMARY KEYs & FKs)
-- ============================================================

CREATE TABLE `municipalities` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `signature_product` varchar(120) DEFAULT NULL,
  `products` text DEFAULT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `roles` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `name` varchar(30) NOT NULL,
  `slug` varchar(30) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `first_name` varchar(60) NOT NULL,
  `last_name` varchar(60) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(120) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role_id` tinyint(3) UNSIGNED NOT NULL DEFAULT 3,
  `municipality_id` int(10) UNSIGNED DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `vehicle_type` varchar(40) DEFAULT NULL,
  `vehicle_id` varchar(60) DEFAULT NULL,
  `shop_name` varchar(120) DEFAULT NULL,
  `pickup_address` varchar(255) DEFAULT NULL,
  `maker_story` text DEFAULT NULL,
  `avatar_url` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_role_id` (`role_id`),
  KEY `municipality_id` (`municipality_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_users_municipality` FOREIGN KEY (`municipality_id`) REFERENCES `municipalities` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id` int(10) UNSIGNED NOT NULL,
  `municipality_id` int(10) UNSIGNED NOT NULL,
  `category_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `badge` varchar(40) DEFAULT NULL,
  `bg_gradient` varchar(120) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_municipality` (`municipality_id`),
  KEY `seller_id` (`seller_id`),
  KEY `idx_products_category_id` (`category_id`),
  CONSTRAINT `fk_products_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_products_municipality` FOREIGN KEY (`municipality_id`) REFERENCES `municipalities` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_images` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` int(10) UNSIGNED NOT NULL,
  `image_url` varchar(255) NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_product_primary` (`product_id`,`is_primary`,`sort_order`),
  CONSTRAINT `fk_product_images_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cart_items` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_product` (`user_id`,`product_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `fk_cart_items_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vouchers` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `description` varchar(200) NOT NULL,
  `discount_type` enum('percent','fixed') NOT NULL DEFAULT 'fixed',
  `discount_value` decimal(10,2) NOT NULL,
  `min_spend` decimal(10,2) NOT NULL DEFAULT 0.00,
  `max_discount` decimal(10,2) DEFAULT NULL,
  `usage_limit` int(10) UNSIGNED DEFAULT NULL,
  `used_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` varchar(20) NOT NULL,
  `buyer_id` int(10) UNSIGNED NOT NULL,
  `status` enum('pending','confirmed','packed','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `fulfillment` enum('pickup','rider','courier') NOT NULL DEFAULT 'pickup',
  `payment_method` enum('cod','gcash') NOT NULL DEFAULT 'cod',
  `payment_receipt` varchar(255) DEFAULT NULL,
  `delivery_address` varchar(255) DEFAULT NULL,
  `contact_name` varchar(120) DEFAULT NULL,
  `contact_phone` varchar(25) DEFAULT NULL,
  `delivery_notes` text DEFAULT NULL,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `voucher_id` int(10) UNSIGNED DEFAULT NULL,
  `voucher_code` varchar(40) DEFAULT NULL,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `placed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `idx_buyer` (`buyer_id`),
  KEY `idx_status` (`status`),
  KEY `idx_orders_voucher_id` (`voucher_id`),
  CONSTRAINT `fk_orders_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_orders_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `vouchers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_items` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `deliveries` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` int(10) UNSIGNED NOT NULL,
  `rider_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('assigned','picked_up','in_transit','delivered') NOT NULL DEFAULT 'assigned',
  `assigned_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `proof_photo` varchar(255) DEFAULT NULL,
  `proof_pin` varchar(10) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order` (`order_id`),
  KEY `rider_id` (`rider_id`),
  CONSTRAINT `fk_deliveries_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_deliveries_rider` FOREIGN KEY (`rider_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reviews` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED DEFAULT NULL,
  `rating` tinyint(3) UNSIGNED NOT NULL,
  `comment` text DEFAULT NULL,
  `photo_url` text DEFAULT NULL,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `user_id` (`user_id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `wishlists` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `guest_token` varchar(64) DEFAULT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wishlist_user_product` (`user_id`,`product_id`),
  UNIQUE KEY `uq_wishlist_guest_product` (`guest_token`,`product_id`),
  KEY `idx_guest` (`guest_token`),
  KEY `fk_wishlists_product` (`product_id`),
  CONSTRAINT `fk_wishlists_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wishlists_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `role_id` tinyint(3) UNSIGNED DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `body` text DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`,`is_read`),
  KEY `idx_notifications_role_id` (`role_id`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 2. LATEST DATA (inserted BEFORE triggers so stock/counts stay exact)
-- ============================================================

INSERT INTO `roles` (`id`, `name`, `slug`) VALUES
(1, 'Admin', 'admin'),
(2, 'Seller', 'seller'),
(3, 'User', 'buyer'),
(4, 'Rider', 'rider');

INSERT INTO `categories` (`id`, `name`, `slug`, `created_at`) VALUES
(1, 'Woodcarving', 'woodcarving', '2026-12-07 13:26:56'),
(2, 'Embroidery / Barong', 'embroidery', '2026-12-07 13:26:56'),
(3, 'Footwear / Tsinelas', 'footwear', '2026-12-07 13:26:56'),
(4, 'Pasalubong & Delicacies', 'pasalubong', '2026-12-07 13:26:56'),
(5, 'Handicrafts', 'handicrafts', '2026-12-07 13:26:56'),
(6, 'Local Agri Products', 'agri', '2026-12-07 13:26:56');

INSERT INTO `municipalities` (`id`, `name`, `signature_product`, `products`, `image_url`, `created_at`) VALUES
(1, 'Alaminos', 'Kakanin / Espasol', 'Espasol, Rice Cakes, Kakanin', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_170205_f2d108f5ae4e.jpg', '2026-12-07 12:29:19'),
(2, 'Biñan', 'Local Delicacies', 'Furniture, Handicrafts, Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153220_5c4190236caf.jpg', '2026-12-07 12:29:19'),
(3, 'Bay', 'Monay Ba-i', 'Monay Ba-i Bread, Buko Pie, Local Baked Goods', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171728_d7606b037f2a.jpg', '2026-12-07 12:29:19'),
(4, 'Calamba', 'Local Delicacies', 'Coffee, Bangus, Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153333_22f31743ee7e.jpg', '2026-12-07 12:29:19'),
(5, 'Calauan', 'Pineapple Products', 'Piñatuyo, Piñachampoy, Piñapie, Piña Putoseko, Piñube, Piña Atchara', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171747_c8c5e837f7a3.jpg', '2026-12-07 12:29:19'),
(6, 'Cabuyao', 'Local Delicacies', 'Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153653_d887f7ec9b5d.jpg', '2026-12-07 12:29:19'),
(7, 'Cavinti', 'Sambalilo & Pandan Handicrafts', 'Sambalilo Hats, Pandan Mats, Woven Baskets', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171757_ff5b9a995d44.jpg', '2026-12-07 12:29:19'),
(8, 'Famy', 'Bamboo Handicrafts', 'Salakot, Bilao, Baskets, Fans (Pamaypay)', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171834_2024b7a7718d.jpg', '2026-12-07 12:29:19'),
(9, 'Kalayaan', 'Nilupak na Ube', 'Cassava Cake, Cassava Suman, Cassava Chips', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153342_eed9699b48a5.jpg', '2026-12-07 12:29:19'),
(10, 'Liliw', 'Footwear / Tsinelas', 'Handmade Slippers, Sandals, Leather Shoes', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171849_79af10a0f291.jpg', '2026-12-07 12:29:19'),
(11, 'Los Baños', 'Buko Pie', 'Buko Pie, Espasol, Fresh Tilapia', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171901_0ddce50d1bf8.jpg', '2026-12-07 12:29:19'),
(12, 'Luisiana', 'Pandan Handicrafts', 'Bayong, Banig, Pandan Hats, Handbags, Baskets', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171916_40ad3104abe4.jpg', '2026-12-07 12:29:19'),
(13, 'Lumban', 'Embroidery / Burdang Lumban', 'Barong Tagalog, Filipiniana Dresses, Terno, Wedding Gowns, Tablecloths', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261207_171927_477e7222ccfb.jpg', '2026-12-07 12:29:19'),
(14, 'Mabitac', 'Rattan & Natural Fiber Crafts', 'Bubo (Fish Traps), Rattan Furniture, Abaca Products, Toothpicks', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143801_0e517aa1ae6d.jpg', '2026-12-07 12:29:19'),
(15, 'Magdalena', 'Bamboo Handicrafts', 'Bamboo Baskets, Furniture, Decorations, Accessories', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143823_30a55f9cea45.jpg', '2026-12-07 12:29:19'),
(16, 'Majayjay', 'Highlands Vegetables', 'Vegetables, Lambanog', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153412_4a49e99e7b04.jpg', '2026-12-07 12:29:19'),
(17, 'Nagcarlan', 'Local Delicacies', 'Espasol, Shing-a-ling', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153449_9b23567ae601.jpg', '2026-12-07 12:29:19'),
(18, 'Paete', 'Woodcarving & Papier-Mâché', 'Wooden Figures, Religious Images, Souvenirs', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153524_0f1a0a7de1da.jpg', '2026-12-07 12:29:19'),
(19, 'Pagsanjan', 'Halo Halo', 'Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153549_c6291428663f.jpg', '2026-12-07 12:29:19'),
(20, 'Pakil', 'Kayas Wood Shavings', 'Kayas, Birhen-Birhenan Cookies, Kakanin (Espasol, Bibingka, Puto Bumbong)', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143853_b17c9845edcb.png', '2026-12-07 12:29:19'),
(21, 'Pangil', 'Tinuto & Woven Crafts', 'Tinuto, Yema Cakes, Cassava Cakes, Sawali, Bamboo Crafts', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143911_54af79dcc07d.jpg', '2026-12-07 12:29:19'),
(22, 'Pila', 'Salted Duck Eggs & Kesong Puti', 'Itlog na Maalat, Kesong Puti, Bibingka, Puto', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143921_a2482ea3f187.png', '2026-12-07 12:29:19'),
(23, 'Rizal', 'Lanzones & Homemade Sweets', 'Lanzones, Rambutan, Meringue, Walis Tingting, Coconut Products', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143933_35801570a6fa.png', '2026-12-07 12:29:19'),
(24, 'San Pablo', 'Local Delicacies', 'Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153613_786b75ea76d7.jpg', '2026-12-07 12:29:19'),
(25, 'San Pedro', 'Local Delicacies', 'Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153752_a017ac7fadb7.jpg', '2026-12-07 12:29:19'),
(26, 'Santa Cruz', 'Kesong Puti', 'Kesong Puti, Bibingka de Macapuno, Uraro', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_143953_ca2e92cbbded.png', '2026-12-07 12:29:19'),
(27, 'Santa Rosa', 'Local Delicacies', 'Local Delicacies', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_153821_c655ff6af057.jpg', '2026-12-07 12:29:19'),
(28, 'Siniloan', 'Ginataang Bayuko & Native Delicacies', 'Ginataang Bayuko, Yapyap Dishes, Kalamay, Puto, Latik', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_144004_04733c60ae6c.png', '2026-12-07 12:29:19'),
(29, 'Victoria', 'Duck Products', 'Kinulob na Itik, Itlog na Pula, Balut, Penoy', '/LAGUNAFINDS-BACKEND/uploads/municipalities/20261209_144015_7dd465685352.png', '2026-12-07 12:29:19');

INSERT INTO `users` (`id`, `first_name`, `last_name`, `username`, `email`, `phone`, `password_hash`, `role_id`, `municipality_id`, `address`, `vehicle_type`, `vehicle_id`, `shop_name`, `pickup_address`, `maker_story`, `avatar_url`, `is_active`, `is_available`, `created_at`, `updated_at`) VALUES
(1, 'LagunaFinds', 'Admin', 'admin', 'admin@lagunafinds.com', '09170000001', '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe', 1, 26, 'Capitol Compound, Santa Cruz, Laguna', NULL, NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-07 12:29:19', '2026-12-07 12:29:19'),
(2, 'Arturo', 'Mendoza', 'seller', 'seller@lagunafinds.com', '09170000002', '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe', 2, 18, '123 Rizal St, Paete, Laguna', NULL, NULL, 'Mang Arturo\'s Woodcraft', '123 Rizal St, Paete, Laguna', 'Three generations of traditional Paete woodcarving craftsmanship.', NULL, 1, 1, '2026-12-07 12:29:19', '2026-12-07 12:29:19'),
(3, 'Juan', 'Dela Cruz', 'buyer', 'buyer@lagunafinds.com', '09170000003', '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe', 3, 26, '45 P. Burgos St, Santa Cruz, Laguna', NULL, NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-07 12:29:19', '2026-12-07 12:29:19'),
(4, 'Mark', 'Villanueva', 'rider', 'rider@lagunafinds.com', '09170000004', '$2y$10$.SUO9.b2i7QZhIkxm9zvvOmZXImKY590ZZ0QEEZ5Gn/nunk/F8UXe', 4, 11, '88 Lopez Ave, Los Baños, Laguna', 'motorcycle', 'MC 1234', NULL, NULL, NULL, NULL, 1, 1, '2026-12-07 12:29:19', '2026-12-10 17:28:42'),
(5, 'Juan', 'Dela Cruz', 'juandelacruz', 'khyranzarsuela@gmail.com', '09399495911', '$2y$10$RperU2LUw65N7JYzP7McWO6jh4D.A/VC9KsQYjkQlxA9.nYYWD50W', 3, 2, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-07 12:30:54', '2026-12-07 12:30:54'),
(6, 'Shean', 'Dominges', 'shean', 'sample@gmail.com', '09388484323', '$2y$10$G3j/FRY7PKPzOdYYOy7yaOIP5/Ugq.UFWHWUIewC4jJsO9qopRA6.', 2, 2, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-10 15:14:47', '2026-12-10 15:14:47');

INSERT INTO `products` (`id`, `seller_id`, `municipality_id`, `category_id`, `name`, `description`, `price`, `stock`, `badge`, `bg_gradient`, `is_active`, `deleted_at`, `created_at`, `updated_at`) VALUES
(1, 2, 18, 1, 'Hand-Carved Wooden Figure', 'Authentic hand-carved batikuling hardwood figurine crafted by Paete master carvers. Smooth natural oil finish ideal for home display or heirloom gifting.', 450.00, 16, 'New', 'linear-gradient(135deg,#c8a87a,#e8d5b0)', 1, NULL, '2026-12-07 13:26:56', '2026-12-10 15:05:13'),
(2, 2, 11, 6, 'Fresh Tilapia Pack (1 kg)', 'Freshly harvested Laguna de Bay tilapia cleaned and chilled on the day of delivery from Los Baños fisherfolk cooperatives.', 180.00, 0, NULL, 'linear-gradient(135deg,#b8d4ba,#7a9e7e)', 0, '2026-12-09 14:55:42', '2026-12-07 13:26:56', '2026-12-09 14:55:42'),
(3, 2, 3, 4, 'Classic Buko Pie (9-inch)', 'Warm golden pastry filled with tender young Laguna coconut strips and rich creamy custard, baked fresh daily in Bay.', 220.00, 0, 'Best Seller', 'linear-gradient(135deg,#e8c87a,#f5e4a8)', 0, '2026-12-09 14:55:48', '2026-12-07 13:26:56', '2026-12-09 14:55:48'),
(4, 2, 13, 2, 'Hand-Embroidered Table Runner', 'Fine traditional Burdang Lumban calado embroidery on woven piña-organza fabric, handcrafted by local artisans.', 680.00, 0, NULL, 'linear-gradient(135deg,#c8a0c0,#e8d0e4)', 0, '2026-12-09 14:56:57', '2026-12-07 13:26:56', '2026-12-09 14:56:57'),
(7, 2, 16, 6, 'Mt. Banahaw Arabica Coffee (200g)', 'Single-origin medium-roast Arabica coffee beans grown on the cool highlands of Majayjay at the foot of Mount Banahaw.', 320.00, 0, NULL, 'linear-gradient(135deg,#7a5240,#c8a090)', 0, '2026-12-09 14:57:06', '2026-12-07 13:26:56', '2026-12-09 14:57:06'),
(13, 6, 2, 4, 'Classic Puto Biñan', 'A classic Puto Biñan, sweet and chessy puto', 140.00, 7, NULL, NULL, 1, NULL, '2026-12-10 15:18:08', '2026-12-10 17:14:14');

INSERT INTO `product_images` (`id`, `product_id`, `image_url`, `is_primary`, `sort_order`) VALUES
(1, 1, '/LAGUNAFINDS-BACKEND/uploads/products/20261209_154142_4008e8adee84.jpg', 1, 0),
(2, 13, '/LAGUNAFINDS-BACKEND/uploads/products/20261210_161711_a1a297666326.jpg', 1, 0),
(3, 13, '/LAGUNAFINDS-BACKEND/uploads/products/20261210_161725_080adf73fd2f.jpg', 0, 1);

INSERT INTO `cart_items` (`id`, `user_id`, `product_id`, `quantity`, `created_at`, `updated_at`) VALUES
(22, 1, 1, 6, '2026-12-10 16:01:46', '2026-12-10 16:01:46'),
(26, 4, 1, 12, '2026-12-10 16:24:56', '2026-12-10 16:24:56');

INSERT INTO `vouchers` (`id`, `code`, `description`, `discount_type`, `discount_value`, `min_spend`, `max_discount`, `usage_limit`, `used_count`, `expires_at`, `is_active`, `created_at`) VALUES
(1, 'LAGUNA10', '10% off your LagunaFinds order', 'percent', 10.00, 0.00, 300.00, NULL, 1, '2027-12-31 23:59:59', 1, '2026-12-07 13:35:10'),
(2, 'LAGUNA20', '20% off orders ₱500 and up (max ₱400 off)', 'percent', 20.00, 500.00, 400.00, NULL, 0, '2027-12-31 23:59:59', 1, '2026-12-07 13:35:10'),
(3, 'WELCOME50', '₱50 off on orders ₱200 and up', 'fixed', 50.00, 200.00, NULL, NULL, 0, '2027-12-31 23:59:59', 1, '2026-12-07 13:35:10'),
(4, 'PASKO15', '15% seasonal discount (max ₱350 off)', 'percent', 15.00, 300.00, 350.00, NULL, 0, '2027-12-31 23:59:59', 1, '2026-12-07 13:35:10');

INSERT INTO `orders` (`id`, `order_number`, `buyer_id`, `status`, `fulfillment`, `payment_method`, `payment_receipt`, `delivery_address`, `contact_name`, `contact_phone`, `delivery_notes`, `subtotal`, `delivery_fee`, `discount`, `voucher_id`, `voucher_code`, `total`, `placed_at`) VALUES
(1, 'LF-2026-C50369', 5, 'delivered', 'rider', 'cod', NULL, 'BLK Binan, Laguna', 'Juan Dela Cruz', '09399495911', NULL, 1400.00, 80.00, 140.00, 1, 'LAGUNA10', 1340.00, '2026-12-07 13:37:41'),
(2, 'LF-2026-F2433E', 3, 'delivered', 'rider', 'cod', NULL, '45 P. Burgos St, Santa Cruz, Laguna, Santa Cruz, Laguna', 'Juan Dela Cruz', '09170000003', NULL, 450.00, 80.00, 0.00, NULL, NULL, 530.00, '2026-12-09 15:31:41'),
(3, 'LF-2026-BAAB72', 3, 'delivered', 'rider', 'cod', NULL, '45 P. Burgos St, Santa Cruz, Laguna, Santa Cruz, Laguna', 'Juan Dela Cruz', '09170000003', NULL, 450.00, 80.00, 0.00, NULL, NULL, 530.00, '2026-12-09 15:32:32'),
(4, 'LF-2026-59AECA', 3, 'pending', 'rider', 'cod', NULL, '45 P. Burgos St, Santa Cruz, Laguna, Santa Cruz, Laguna', 'Juan Dela Cruz', '09170000003', NULL, 2700.00, 80.00, 0.00, NULL, NULL, 2780.00, '2026-12-10 15:05:13'),
(5, 'LF-2026-FAA8A2', 3, 'pending', 'rider', 'cod', NULL, '45 P. Burgos St, Santa Cruz, Laguna, Santa Cruz, Laguna', 'Juan Dela Cruz', '09170000003', NULL, 280.00, 80.00, 0.00, NULL, NULL, 360.00, '2026-12-10 15:53:05'),
(6, 'LF-2026-8AEED9', 3, 'pending', 'rider', 'cod', NULL, '45 P. Burgos St, Santa Cruz, Laguna, Santa Cruz, Laguna', 'Juan Dela Cruz', '09170000003', NULL, 140.00, 80.00, 0.00, NULL, NULL, 220.00, '2026-12-10 17:14:14');

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `quantity`, `unit_price`) VALUES
(1, 1, 3, 1, 220.00),
(2, 1, 2, 1, 180.00),
(3, 1, 4, 1, 680.00),
(4, 1, 7, 1, 320.00),
(5, 2, 1, 1, 450.00),
(6, 3, 1, 1, 450.00),
(7, 4, 1, 6, 450.00),
(8, 5, 13, 2, 140.00),
(9, 6, 13, 1, 140.00);

INSERT INTO `deliveries` (`id`, `order_id`, `rider_id`, `status`, `assigned_at`, `delivered_at`, `proof_photo`, `proof_pin`, `notes`) VALUES
(1, 1, 4, 'delivered', '2026-12-09 14:56:21', '2026-12-09 14:56:29', NULL, NULL, NULL),
(2, 2, 4, 'delivered', '2026-12-09 15:33:26', '2026-12-09 15:33:38', NULL, NULL, NULL),
(3, 3, 4, 'delivered', '2026-12-09 15:33:12', '2026-12-10 15:06:44', NULL, NULL, 'Buyer unreachable at address'),
(4, 4, NULL, 'assigned', '2026-12-10 15:05:13', NULL, NULL, NULL, NULL),
(5, 5, NULL, 'assigned', '2026-12-10 15:53:05', NULL, NULL, NULL, NULL),
(6, 6, NULL, 'assigned', '2026-12-10 17:14:14', NULL, NULL, NULL, NULL);

INSERT INTO `reviews` (`id`, `product_id`, `user_id`, `order_id`, `rating`, `comment`, `photo_url`, `is_verified`, `created_at`) VALUES
(1, 1, 3, NULL, 5, 'Super ganda ng carving! Napakalinis ng detalye at maayos ang packaging pagdating. Authentic Paete craftsmanship talaga.', NULL, 1, '2026-12-07 13:26:56');

INSERT INTO `notifications` (`id`, `user_id`, `role_id`, `title`, `body`, `link`, `is_read`, `created_at`) VALUES
(1, 5, 3, 'Order Placed (LF-2026-C50369)', 'Your order totaling ₱1,340.00 has been received and is pending seller confirmation.', 'pages/users/userTransactions.html', 0, '2026-12-07 13:37:41'),
(2, 2, 2, 'New Order (LF-2026-C50369)', 'Juan Dela Cruz placed a new order containing your product(s).', 'pages/sellers/sellerDashboard.html', 1, '2026-12-07 13:37:41'),
(3, 5, 3, 'Rider Assigned (LF-2026-C50369)', 'Mark Villanueva has been assigned to deliver your order.', 'pages/users/userTransactions.html', 0, '2026-12-09 14:56:21'),
(4, 5, 3, 'Out for Delivery (LF-2026-C50369)', 'Your rider has picked up your order and is on the way!', 'pages/users/userTransactions.html', 0, '2026-12-09 14:56:22'),
(5, 5, 3, 'Order Delivered (LF-2026-C50369)', 'Your order has been delivered! You can now leave a verified review.', 'pages/users/userTransactions.html', 0, '2026-12-09 14:56:29'),
(6, 3, 3, 'Order Placed (LF-2026-F2433E)', 'Your order totaling ₱530.00 has been received and is pending seller confirmation.', 'pages/users/userTransactions.html', 1, '2026-12-09 15:31:41'),
(7, 2, 2, 'New Order (LF-2026-F2433E)', 'Juan Dela Cruz placed a new order containing your product(s).', 'pages/sellers/sellerDashboard.html', 1, '2026-12-09 15:31:41'),
(8, 3, 3, 'Order Placed (LF-2026-BAAB72)', 'Your order totaling ₱530.00 has been received and is pending seller confirmation.', 'pages/users/userTransactions.html', 1, '2026-12-09 15:32:32'),
(9, 2, 2, 'New Order (LF-2026-BAAB72)', 'Juan Dela Cruz placed a new order containing your product(s).', 'pages/sellers/sellerDashboard.html', 1, '2026-12-09 15:32:32'),
(10, 3, 3, 'Rider Assigned (LF-2026-BAAB72)', 'Mark Villanueva has been assigned to deliver your order.', 'pages/users/userTransactions.html', 1, '2026-12-09 15:33:12'),
(11, 3, 3, 'Rider Assigned (LF-2026-F2433E)', 'Mark Villanueva has been assigned to deliver your order.', 'pages/users/userTransactions.html', 1, '2026-12-09 15:33:26'),
(12, 3, 3, 'Delivery Attempted (LF-2026-BAAB72)', 'Buyer unreachable at address', 'pages/users/userTransactions.html', 1, '2026-12-09 15:33:29'),
(13, 3, 3, 'Out for Delivery (LF-2026-F2433E)', 'Your rider has picked up your order and is on the way!', 'pages/users/userTransactions.html', 1, '2026-12-09 15:33:34'),
(14, 3, 3, 'Order Delivered (LF-2026-F2433E)', 'Your order has been delivered! You can now leave a verified review.', 'pages/users/userTransactions.html', 1, '2026-12-09 15:33:39'),
(15, 3, 3, 'Order Placed (LF-2026-59AECA)', 'Your order totaling ₱2,780.00 has been received and is pending seller confirmation.', 'pages/users/userTransactions.html', 1, '2026-12-10 15:05:13'),
(16, 2, 2, 'New Order (LF-2026-59AECA)', 'Juan Dela Cruz placed a new order containing your product(s).', 'pages/sellers/sellerDashboard.html', 1, '2026-12-10 15:05:13'),
(17, 3, 3, 'Out for Delivery (LF-2026-BAAB72)', 'Your rider has picked up your order and is on the way!', 'pages/users/userTransactions.html', 1, '2026-12-10 15:06:40'),
(18, 3, 3, 'Order Delivered (LF-2026-BAAB72)', 'Your order has been delivered! You can now leave a verified review.', 'pages/users/userTransactions.html', 1, '2026-12-10 15:06:44'),
(19, 3, 3, 'Order Placed (LF-2026-FAA8A2)', 'Your order totaling ₱360.00 has been received and is pending seller confirmation.', 'pages/users/userTransactions.html', 1, '2026-12-10 15:53:05'),
(20, 6, 2, 'New Order (LF-2026-FAA8A2)', 'Juan Dela Cruz placed a new order containing your product(s).', 'pages/sellers/sellerDashboard.html#orders', 0, '2026-12-10 15:53:05'),
(21, 3, 3, 'Order Placed (LF-2026-8AEED9)', 'Your order totaling PHP 220.00 has been received and is pending seller confirmation.', 'pages/users/userTransactions.html', 1, '2026-12-10 17:14:14'),
(22, 6, 2, 'New Order (LF-2026-8AEED9)', 'Juan Dela Cruz placed a new order containing your product(s).', 'pages/sellers/sellerDashboard.html#orders', 0, '2026-12-10 17:14:14');

SET FOREIGN_KEY_CHECKS = 1;


-- ============================================================
-- 3. VIEWS (No DEFINER — compatible with Aiven MySQL 8 & MariaDB)
-- ============================================================

CREATE VIEW `vw_product_catalog` AS
SELECT
  p.id,
  p.seller_id,
  p.municipality_id,
  p.category_id,
  p.name,
  p.description,
  p.price,
  p.stock,
  c.name AS category,
  c.slug AS category_slug,
  p.badge,
  p.bg_gradient,
  p.is_active,
  p.created_at,
  (
    SELECT pi.image_url
    FROM product_images pi
    WHERE pi.product_id = p.id
    ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
    LIMIT 1
  ) AS image_url,
  m.name AS municipality_name,
  u.shop_name,
  TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS seller_name,
  COALESCE((SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.product_id = p.id), 0) AS avg_rating,
  (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id) AS review_count
FROM products p
INNER JOIN municipalities m ON m.id = p.municipality_id
INNER JOIN users u ON u.id = p.seller_id
LEFT JOIN categories c ON c.id = p.category_id
WHERE p.is_active = 1
  AND p.deleted_at IS NULL;

CREATE VIEW `vw_low_stock_products` AS
SELECT
  p.id,
  p.seller_id,
  p.name,
  p.stock,
  m.name AS municipality_name,
  COALESCE(NULLIF(u.shop_name, ''), TRIM(CONCAT(u.first_name, ' ', u.last_name))) AS seller_name,
  CASE
    WHEN p.stock = 0 THEN 'Out of Stock'
    ELSE 'Low Stock'
  END AS stock_status
FROM products p
INNER JOIN municipalities m ON m.id = p.municipality_id
INNER JOIN users u ON u.id = p.seller_id
WHERE p.is_active = 1
  AND p.deleted_at IS NULL
  AND p.stock <= 5;

CREATE VIEW `vw_municipality_sales` AS
SELECT
  m.id AS municipality_id,
  m.name,
  COUNT(DISTINCT CASE WHEN p.is_active = 1 AND p.deleted_at IS NULL THEN p.id END) AS product_count,
  COUNT(DISTINCT o.id) AS order_count,
  COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.quantity ELSE 0 END), 0) AS units_sold,
  COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.quantity * oi.unit_price ELSE 0 END), 0) AS sales
FROM municipalities m
LEFT JOIN products p ON p.municipality_id = m.id
LEFT JOIN order_items oi ON oi.product_id = p.id
LEFT JOIN orders o ON o.id = oi.order_id AND o.status <> 'cancelled'
GROUP BY m.id, m.name;

CREATE VIEW `vw_rider_delivery_summary` AS
SELECT
  d.id AS delivery_id,
  d.order_id,
  d.rider_id,
  d.status AS delivery_status,
  d.assigned_at,
  d.delivered_at,
  d.proof_photo,
  d.proof_pin,
  d.notes,
  o.order_number,
  o.status AS order_status,
  o.fulfillment,
  o.payment_method,
  o.delivery_address,
  o.contact_name,
  o.contact_phone,
  o.delivery_notes,
  o.delivery_fee,
  o.total,
  o.placed_at,
  TRIM(CONCAT(b.first_name, ' ', b.last_name)) AS buyer_name,
  b.phone AS buyer_phone,
  TRIM(CONCAT(r.first_name, ' ', r.last_name)) AS rider_name
FROM deliveries d
INNER JOIN orders o ON o.id = d.order_id
INNER JOIN users b ON b.id = o.buyer_id
LEFT JOIN users r ON r.id = d.rider_id;


-- ============================================================
-- 4. TRIGGERS (No DEFINER)
-- ============================================================

DELIMITER $$

DROP TRIGGER IF EXISTS `trg_product_before_insert_validate`$$
CREATE TRIGGER `trg_product_before_insert_validate`
BEFORE INSERT ON `products`
FOR EACH ROW
BEGIN
  IF TRIM(COALESCE(NEW.name, '')) = '' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product name cannot be empty.';
  END IF;
  IF NEW.price <= 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product price must be greater than zero.';
  END IF;
END$$

DROP TRIGGER IF EXISTS `trg_product_before_update_validate`$$
CREATE TRIGGER `trg_product_before_update_validate`
BEFORE UPDATE ON `products`
FOR EACH ROW
BEGIN
  IF TRIM(COALESCE(NEW.name, '')) = '' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product name cannot be empty.';
  END IF;
  IF NEW.price <= 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product price must be greater than zero.';
  END IF;
END$$

DROP TRIGGER IF EXISTS `trg_order_voucher_after_insert`$$
CREATE TRIGGER `trg_order_voucher_after_insert`
AFTER INSERT ON `orders`
FOR EACH ROW
BEGIN
  IF NEW.voucher_id IS NOT NULL THEN
    UPDATE vouchers
    SET used_count = used_count + 1
    WHERE id = NEW.voucher_id;
  END IF;
END$$

DROP TRIGGER IF EXISTS `trg_order_item_after_insert`$$
CREATE TRIGGER `trg_order_item_after_insert`
AFTER INSERT ON `order_items`
FOR EACH ROW
BEGIN
  DECLARE v_stock INT UNSIGNED DEFAULT 0;
  DECLARE v_new_stock INT UNSIGNED DEFAULT 0;
  DECLARE v_seller_id INT UNSIGNED DEFAULT 0;
  DECLARE v_prod_name VARCHAR(160) DEFAULT '';
  DECLARE v_order_number VARCHAR(20) DEFAULT '';
  DECLARE v_err VARCHAR(255) DEFAULT '';

  SELECT stock, seller_id, name
    INTO v_stock, v_seller_id, v_prod_name
  FROM products
  WHERE id = NEW.product_id
  FOR UPDATE;

  IF v_stock < NEW.quantity THEN
    SET v_err = CONCAT('Insufficient stock for "', v_prod_name, '" (only ', v_stock, ' left).');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
  END IF;

  SET v_new_stock = v_stock - NEW.quantity;

  UPDATE products
  SET stock = v_new_stock
  WHERE id = NEW.product_id;

  SELECT order_number INTO v_order_number
  FROM orders
  WHERE id = NEW.order_id;

  IF v_new_stock = 0 THEN
    INSERT INTO notifications (user_id, role_id, title, body, link)
    VALUES (
      v_seller_id,
      2,
      'Out of Stock — Restock Needed',
      CONCAT('"', v_prod_name, '" sold out after order ', v_order_number, '. Please restock soon.'),
      'pages/sellers/sellerDashboard.html#products'
    );
  ELSEIF v_new_stock <= 5 THEN
    INSERT INTO notifications (user_id, role_id, title, body, link)
    VALUES (
      v_seller_id,
      2,
      CONCAT('Low Stock Alert (', v_new_stock, ' left)'),
      CONCAT('"', v_prod_name, '" now has only ', v_new_stock, ' item(s) remaining after order ', v_order_number, '.'),
      'pages/sellers/sellerDashboard.html#products'
    );
  END IF;
END$$

DROP TRIGGER IF EXISTS `trg_order_cancelled_restock`$$
CREATE TRIGGER `trg_order_cancelled_restock`
AFTER UPDATE ON `orders`
FOR EACH ROW
BEGIN
  IF OLD.status <> 'cancelled' AND NEW.status = 'cancelled' THEN
    UPDATE products p
    INNER JOIN order_items oi ON oi.product_id = p.id
    SET p.stock = p.stock + oi.quantity
    WHERE oi.order_id = NEW.id;
  END IF;
END$$


-- ============================================================
-- 5. STORED PROCEDURES (No DEFINER)
-- ============================================================

DROP PROCEDURE IF EXISTS `sp_place_order`$$
CREATE PROCEDURE `sp_place_order`(
  IN p_buyer_id         INT UNSIGNED,
  IN p_fulfillment      VARCHAR(20),
  IN p_payment_method   VARCHAR(20),
  IN p_payment_receipt  VARCHAR(255),
  IN p_delivery_address VARCHAR(255),
  IN p_contact_name     VARCHAR(120),
  IN p_contact_phone    VARCHAR(25),
  IN p_delivery_notes   TEXT,
  IN p_voucher_code     VARCHAR(40),
  IN p_delivery_fee     DECIMAL(10,2),
  IN p_order_number     VARCHAR(20)
)
BEGIN
  DECLARE v_done            INT DEFAULT 0;
  DECLARE v_cart_count      INT DEFAULT 0;
  DECLARE v_pid             INT UNSIGNED DEFAULT 0;
  DECLARE v_qty             INT UNSIGNED DEFAULT 0;
  DECLARE v_price           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_stock           INT UNSIGNED DEFAULT 0;
  DECLARE v_active          TINYINT(1) DEFAULT 0;
  DECLARE v_deleted_at      DATETIME DEFAULT NULL;
  DECLARE v_prod_name       VARCHAR(160) DEFAULT '';
  DECLARE v_subtotal        DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_discount        DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_total           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_voucher_id      INT UNSIGNED DEFAULT NULL;
  DECLARE v_applied_code    VARCHAR(40) DEFAULT NULL;
  DECLARE v_v_type          VARCHAR(20) DEFAULT NULL;
  DECLARE v_v_val           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_v_min           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_v_max           DECIMAL(10,2) DEFAULT NULL;
  DECLARE v_v_limit         INT UNSIGNED DEFAULT NULL;
  DECLARE v_v_used          INT UNSIGNED DEFAULT 0;
  DECLARE v_v_expires       DATETIME DEFAULT NULL;
  DECLARE v_v_active        TINYINT(1) DEFAULT 0;
  DECLARE v_order_id        INT UNSIGNED DEFAULT 0;
  DECLARE v_err             VARCHAR(255) DEFAULT '';

  DECLARE cur_cart CURSOR FOR
    SELECT ci.product_id, ci.quantity
    FROM cart_items ci
    WHERE ci.user_id = p_buyer_id
    ORDER BY ci.id ASC;

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT COUNT(*) INTO v_cart_count
  FROM cart_items
  WHERE user_id = p_buyer_id;

  IF v_cart_count = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Your cart is empty.';
  END IF;

  SET v_done = 0;
  OPEN cur_cart;
  read_cart: LOOP
    FETCH cur_cart INTO v_pid, v_qty;
    IF v_done = 1 THEN
      LEAVE read_cart;
    END IF;

    SET v_active = 0;
    SET v_deleted_at = NULL;
    SET v_stock = 0;
    SET v_price = 0.00;
    SET v_prod_name = '';

    SELECT name, price, stock, is_active, deleted_at
      INTO v_prod_name, v_price, v_stock, v_active, v_deleted_at
    FROM products
    WHERE id = v_pid
    FOR UPDATE;

    IF v_prod_name = '' OR v_active = 0 OR v_deleted_at IS NOT NULL THEN
      CLOSE cur_cart;
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'One of the products in your cart is no longer available.';
    END IF;

    IF v_stock < v_qty THEN
      CLOSE cur_cart;
      SET v_err = CONCAT('Insufficient stock for "', v_prod_name, '" (only ', v_stock, ' left).');
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
    END IF;

    SET v_subtotal = v_subtotal + ROUND(v_price * v_qty, 2);
  END LOOP;
  CLOSE cur_cart;

  SET v_subtotal = ROUND(v_subtotal, 2);

  IF TRIM(COALESCE(p_voucher_code, '')) <> '' THEN
    SET v_voucher_id = NULL;
    SELECT id, code, discount_type, discount_value, min_spend, max_discount,
           usage_limit, used_count, expires_at, is_active
      INTO v_voucher_id, v_applied_code, v_v_type, v_v_val, v_v_min, v_v_max,
           v_v_limit, v_v_used, v_v_expires, v_v_active
    FROM vouchers
    WHERE UPPER(code) = UPPER(TRIM(p_voucher_code))
    LIMIT 1
    FOR UPDATE;

    IF v_voucher_id IS NULL OR v_v_active = 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid or inactive promo code.';
    END IF;

    IF v_v_expires IS NOT NULL AND v_v_expires < NOW() THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Promo code has expired.';
    END IF;

    IF v_v_limit IS NOT NULL AND v_v_used >= v_v_limit THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Promo code redemption limit reached.';
    END IF;

    IF v_subtotal < v_v_min THEN
      SET v_err = CONCAT('Minimum spend of PHP ', FORMAT(v_v_min, 2), ' required for ', v_applied_code, '.');
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
    END IF;

    IF v_v_type = 'percent' THEN
      SET v_discount = v_subtotal * (v_v_val / 100.0);
      IF v_v_max IS NOT NULL AND v_discount > v_v_max THEN
        SET v_discount = v_v_max;
      END IF;
    ELSE
      SET v_discount = v_v_val;
    END IF;

    IF v_discount > v_subtotal THEN
      SET v_discount = v_subtotal;
    END IF;
    IF v_discount < 0 THEN
      SET v_discount = 0.00;
    END IF;
    SET v_discount = ROUND(v_discount, 2);
  END IF;

  SET v_total = ROUND(GREATEST(0.00, v_subtotal + COALESCE(p_delivery_fee, 0.00) - v_discount), 2);

  INSERT INTO orders (
    order_number, buyer_id, status, fulfillment, payment_method, payment_receipt,
    delivery_address, contact_name, contact_phone, delivery_notes,
    subtotal, delivery_fee, discount, voucher_id, voucher_code, total
  ) VALUES (
    p_order_number, p_buyer_id, 'pending', p_fulfillment, p_payment_method,
    NULLIF(TRIM(COALESCE(p_payment_receipt, '')), ''),
    NULLIF(TRIM(COALESCE(p_delivery_address, '')), ''),
    p_contact_name,
    NULLIF(TRIM(COALESCE(p_contact_phone, '')), ''),
    NULLIF(TRIM(COALESCE(p_delivery_notes, '')), ''),
    v_subtotal, COALESCE(p_delivery_fee, 0.00), v_discount, v_voucher_id, v_applied_code, v_total
  );
  SET v_order_id = LAST_INSERT_ID();

  SET v_done = 0;
  OPEN cur_cart;
  insert_items: LOOP
    FETCH cur_cart INTO v_pid, v_qty;
    IF v_done = 1 THEN
      LEAVE insert_items;
    END IF;

    SELECT price INTO v_price
    FROM products
    WHERE id = v_pid;

    INSERT INTO order_items (order_id, product_id, quantity, unit_price)
    VALUES (v_order_id, v_pid, v_qty, v_price);
  END LOOP;
  CLOSE cur_cart;

  IF p_fulfillment = 'rider' THEN
    INSERT INTO deliveries (order_id, rider_id, status)
    VALUES (v_order_id, NULL, 'assigned');
  END IF;

  DELETE FROM cart_items WHERE user_id = p_buyer_id;
  DELETE ci FROM cart_items ci
  INNER JOIN products p ON p.id = ci.product_id
  WHERE p.stock = 0;

  INSERT INTO notifications (user_id, role_id, title, body, link)
  VALUES (
    p_buyer_id,
    3,
    CONCAT('Order Placed (', p_order_number, ')'),
    CONCAT('Your order totaling PHP ', FORMAT(v_total, 2), ' has been received and is pending seller confirmation.'),
    'pages/users/userTransactions.html'
  );

  INSERT INTO notifications (user_id, role_id, title, body, link)
  SELECT DISTINCT
    p.seller_id,
    2,
    CONCAT('New Order (', p_order_number, ')'),
    CONCAT(p_contact_name, ' placed a new order containing your product(s).'),
    'pages/sellers/sellerDashboard.html#orders'
  FROM order_items oi
  INNER JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = v_order_id;

  COMMIT;

  SELECT
    v_order_id     AS order_id,
    p_order_number AS order_number,
    v_subtotal     AS subtotal,
    v_discount     AS discount,
    v_total        AS total,
    v_applied_code AS voucher_code;
END$$

DROP PROCEDURE IF EXISTS `sp_cancel_order`$$
CREATE PROCEDURE `sp_cancel_order`(
  IN p_order_id INT UNSIGNED,
  IN p_buyer_id INT UNSIGNED
)
BEGIN
  DECLARE v_owner_id     INT UNSIGNED DEFAULT NULL;
  DECLARE v_status       VARCHAR(30) DEFAULT NULL;
  DECLARE v_order_number VARCHAR(20) DEFAULT '';
  DECLARE v_not_found    TINYINT(1) DEFAULT 0;
  DECLARE v_err          VARCHAR(255) DEFAULT '';

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT buyer_id, status, order_number
    INTO v_owner_id, v_status, v_order_number
  FROM orders
  WHERE id = p_order_id
  FOR UPDATE;

  IF v_owner_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order not found.';
  END IF;

  IF v_owner_id <> p_buyer_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You are not allowed to cancel another buyer''s order.';
  END IF;

  IF v_status = 'cancelled' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This order is already cancelled.';
  END IF;

  IF v_status NOT IN ('pending', 'confirmed') THEN
    SET v_err = CONCAT('Cannot cancel order ', v_order_number, ' because it is already ', REPLACE(v_status, '_', ' '), '.');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
  END IF;

  UPDATE orders
  SET status = 'cancelled'
  WHERE id = p_order_id;

  DELETE FROM deliveries
  WHERE order_id = p_order_id
    AND status = 'assigned';

  INSERT INTO notifications (user_id, role_id, title, body, link)
  VALUES (
    p_buyer_id,
    3,
    CONCAT('Order Cancelled (', v_order_number, ')'),
    'Your order was cancelled and product stock has been automatically restored.',
    'pages/users/userTransactions.html'
  );

  INSERT INTO notifications (user_id, role_id, title, body, link)
  SELECT DISTINCT
    p.seller_id,
    2,
    CONCAT('Order Cancelled (', v_order_number, ')'),
    CONCAT('The buyer cancelled order ', v_order_number, '. Product stock has been returned automatically.'),
    'pages/sellers/sellerDashboard.html#orders'
  FROM order_items oi
  INNER JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = p_order_id;

  COMMIT;

  SELECT p_order_id AS order_id, v_order_number AS order_number, 'cancelled' AS status;
END$$

DROP PROCEDURE IF EXISTS `sp_claim_delivery`$$
CREATE PROCEDURE `sp_claim_delivery`(
  IN p_order_id INT UNSIGNED,
  IN p_rider_id INT UNSIGNED
)
BEGIN
  DECLARE v_rider_active    TINYINT(1) DEFAULT 0;
  DECLARE v_rider_available TINYINT(1) DEFAULT 0;
  DECLARE v_rider_name      VARCHAR(125) DEFAULT '';
  DECLARE v_del_id          INT UNSIGNED DEFAULT NULL;
  DECLARE v_existing_rider  INT UNSIGNED DEFAULT NULL;
  DECLARE v_buyer_id        INT UNSIGNED DEFAULT NULL;
  DECLARE v_order_number    VARCHAR(20) DEFAULT '';
  DECLARE v_order_status    VARCHAR(30) DEFAULT '';
  DECLARE v_not_found       TINYINT(1) DEFAULT 0;

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT is_active, is_available, TRIM(CONCAT(first_name, ' ', last_name))
    INTO v_rider_active, v_rider_available, v_rider_name
  FROM users
  WHERE id = p_rider_id AND role_id = 4
  FOR UPDATE;

  IF v_rider_active = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Your rider account is not active.';
  END IF;

  IF v_rider_available = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Switch your availability to ONLINE before claiming deliveries.';
  END IF;

  SELECT d.id, d.rider_id, o.buyer_id, o.order_number, o.status
    INTO v_del_id, v_existing_rider, v_buyer_id, v_order_number, v_order_status
  FROM deliveries d
  INNER JOIN orders o ON o.id = d.order_id
  WHERE d.order_id = p_order_id
  FOR UPDATE;

  IF v_del_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Delivery record does not exist.';
  END IF;

  IF v_order_status = 'cancelled' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot claim a cancelled order.';
  END IF;

  IF v_existing_rider IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This delivery has already been claimed by another rider.';
  END IF;

  UPDATE deliveries
  SET rider_id = p_rider_id,
      status = 'assigned',
      assigned_at = NOW()
  WHERE id = v_del_id;

  INSERT INTO notifications (user_id, role_id, title, body, link)
  VALUES (
    v_buyer_id,
    3,
    CONCAT('Rider Assigned (', v_order_number, ')'),
    CONCAT(v_rider_name, ' has been assigned to deliver your order.'),
    'pages/users/userTransactions.html'
  );

  COMMIT;

  SELECT p_order_id AS order_id, v_order_number AS order_number, p_rider_id AS rider_id;
END$$

DROP PROCEDURE IF EXISTS `sp_restock_product`$$
CREATE PROCEDURE `sp_restock_product`(
  IN p_product_id INT UNSIGNED,
  IN p_seller_id  INT UNSIGNED,
  IN p_add_qty    INT
)
BEGIN
  DECLARE v_owner_id  INT UNSIGNED DEFAULT NULL;
  DECLARE v_prod_name VARCHAR(160) DEFAULT '';
  DECLARE v_new_stock INT UNSIGNED DEFAULT 0;
  DECLARE v_not_found TINYINT(1) DEFAULT 0;

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF p_add_qty IS NULL OR p_add_qty <= 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Restock quantity must be greater than zero.';
  END IF;

  START TRANSACTION;

  SELECT seller_id, name, stock + p_add_qty
    INTO v_owner_id, v_prod_name, v_new_stock
  FROM products
  WHERE id = p_product_id
    AND deleted_at IS NULL
  FOR UPDATE;

  IF v_owner_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Product not found.';
  END IF;

  IF v_owner_id <> p_seller_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You can only restock your own products.';
  END IF;

  UPDATE products
  SET stock = v_new_stock,
      is_active = 1
  WHERE id = p_product_id;

  COMMIT;

  SELECT p_product_id AS product_id, v_prod_name AS name, v_new_stock AS stock;
END$$

DELIMITER ;
