-- ============================================================================
-- Inventory Management System - Complete MySQL Database Schema & Sample Data
-- Database: inventory_db
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `inventory_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `inventory_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `stock_transactions`;
DROP TABLE IF EXISTS `sale_items`;
DROP TABLE IF EXISTS `sales`;
DROP TABLE IF EXISTS `purchase_items`;
DROP TABLE IF EXISTS `purchases`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `suppliers`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users
-- Initial administrator account is created securely through setup.php
-- using PHP password_hash(). No plain-text or default passwords are stored here.
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `last_login` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. categories
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. suppliers
-- ----------------------------------------------------------------------------
CREATE TABLE `suppliers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `company_name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `city` VARCHAR(100) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_suppliers_name` (`name`),
  KEY `idx_suppliers_company` (`company_name`),
  KEY `idx_suppliers_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. products
-- ----------------------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sku` VARCHAR(60) NOT NULL,
  `barcode` VARCHAR(80) NULL DEFAULT NULL,
  `name` VARCHAR(180) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NULL DEFAULT NULL,
  `description` TEXT NULL,
  `purchase_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `quantity` INT NOT NULL DEFAULT 0,
  `min_stock_level` INT NOT NULL DEFAULT 10,
  `image` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_sku` (`sku`),
  UNIQUE KEY `uq_products_barcode` (`barcode`),
  KEY `idx_products_name` (`name`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_supplier` (`supplier_id`),
  KEY `idx_products_stock` (`quantity`, `min_stock_level`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_products_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. customers
-- ----------------------------------------------------------------------------
CREATE TABLE `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `email` VARCHAR(150) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_customers_name` (`name`),
  KEY `idx_customers_phone` (`phone`),
  KEY `idx_customers_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. purchases
-- ----------------------------------------------------------------------------
CREATE TABLE `purchases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(80) NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `purchase_date` DATE NOT NULL,
  `status` ENUM('pending', 'received', 'cancelled') NOT NULL DEFAULT 'pending',
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `notes` TEXT NULL,
  `created_by` INT UNSIGNED NULL DEFAULT NULL,
  `received_by` INT UNSIGNED NULL DEFAULT NULL,
  `received_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_purchases_reference` (`reference_number`),
  KEY `idx_purchases_supplier` (`supplier_id`),
  KEY `idx_purchases_date_status` (`purchase_date`, `status`),
  CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_purchases_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_purchases_received_by` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. purchase_items
-- ----------------------------------------------------------------------------
CREATE TABLE `purchase_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purchase_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_cost` DECIMAL(12,2) NOT NULL,
  `line_total` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_purchase_items_purchase` (`purchase_id`),
  KEY `idx_purchase_items_product` (`product_id`),
  CONSTRAINT `fk_purchase_items_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_purchase_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. sales
-- ----------------------------------------------------------------------------
CREATE TABLE `sales` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_number` VARCHAR(80) NOT NULL,
  `customer_id` INT UNSIGNED NULL DEFAULT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `sale_date` DATE NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `grand_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash', 'card', 'bank_transfer', 'mobile_payment', 'other') NOT NULL DEFAULT 'cash',
  `notes` TEXT NULL,
  `created_by` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sales_invoice` (`invoice_number`),
  KEY `idx_sales_customer` (`customer_id`),
  KEY `idx_sales_date` (`sale_date`),
  KEY `idx_sales_payment_method` (`payment_method`),
  CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_sales_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. sale_items
-- ----------------------------------------------------------------------------
CREATE TABLE `sale_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sale_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `selling_price` DECIMAL(12,2) NOT NULL,
  `line_total` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sale_items_sale` (`sale_id`),
  KEY `idx_sale_items_product` (`product_id`),
  CONSTRAINT `fk_sale_items_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sale_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. stock_transactions
-- Immutable audit trail of every stock movement.
-- ----------------------------------------------------------------------------
CREATE TABLE `stock_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `transaction_type` ENUM('stock_in', 'stock_out', 'adjustment', 'purchase', 'sale') NOT NULL,
  `quantity` INT NOT NULL,
  `previous_stock` INT NOT NULL,
  `new_stock` INT NOT NULL,
  `unit_price` DECIMAL(12,2) NULL DEFAULT NULL,
  `supplier_id` INT UNSIGNED NULL DEFAULT NULL,
  `reason` VARCHAR(255) NULL DEFAULT NULL,
  `reference_number` VARCHAR(100) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `transaction_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_stock_tx_product` (`product_id`),
  KEY `idx_stock_tx_type` (`transaction_type`),
  KEY `idx_stock_tx_date` (`transaction_date`),
  KEY `idx_stock_tx_ref` (`reference_number`),
  CONSTRAINT `fk_stock_tx_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_stock_tx_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_stock_tx_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. notifications
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type` ENUM('low_stock', 'out_of_stock', 'new_sale', 'new_purchase', 'stock_adjustment', 'system') NOT NULL DEFAULT 'system',
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) NULL DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_read_created` (`is_read`, `created_at`),
  KEY `idx_notifications_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. activity_logs
-- ----------------------------------------------------------------------------
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `module` VARCHAR(50) NOT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_user` (`user_id`),
  KEY `idx_activity_module` (`module`),
  KEY `idx_activity_created` (`created_at`),
  CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAFE SAMPLE DATA FOR TESTING
-- ============================================================================

INSERT INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Electronics', 'Laptops, monitors, audio devices, and computing accessories'),
(2, 'Office Furniture', 'Ergonomic chairs, standing desks, and storage cabinets'),
(3, 'Networking', 'Enterprise routers, switches, access points, and cabling'),
(4, 'Stationery & Supplies', 'Paper reams, toner cartridges, and daily office consumables'),
(5, 'Warehouse Equipment', 'Barcode scanners, label printers, and material handling tools');

INSERT INTO `suppliers` (`id`, `name`, `company_name`, `contact_person`, `phone`, `email`, `address`, `city`, `notes`) VALUES
(1, 'Apex Tech Wholesale', 'Apex Technology Distributors LLC', 'Daniel Brooks', '+1-555-201-4400', 'sales@apextechwholesale.example', '420 Commerce Park Dr', 'Austin', 'Primary supplier for computing hardware and monitors. Net-30 terms.'),
(2, 'Evergreen Workspace', 'Evergreen Ergonomics Inc.', 'Rachel Lin', '+1-555-309-8812', 'orders@evergreenworkspace.example', '1180 Industrial Blvd', 'Seattle', 'Bulk office furniture and ergonomic seating supplier.'),
(3, 'NetCore Logistics', 'NetCore Infrastructure Supply', 'Marcus Patel', '+1-555-412-9920', 'dispatch@netcorelogistics.example', '88 Fiber Way, Suite 210', 'Chicago', 'Networking gear and commercial cabling distributor.'),
(4, 'Summit Paper & Print', 'Summit Office Essentials Corp.', 'Hannah Morales', '+1-555-518-3375', 'accounts@summitpaper.example', '750 Meadow Lane', 'Denver', 'Fast-turnaround consumables and toner supplies.');

INSERT INTO `products` (`id`, `sku`, `barcode`, `name`, `category_id`, `supplier_id`, `description`, `purchase_price`, `selling_price`, `quantity`, `min_stock_level`, `image`) VALUES
(1, 'ELC-LP-1001', '890100100101', 'ProBook 15 Business Laptop', 1, 1, '15.6-inch FHD IPS display, 16GB RAM, 512GB NVMe SSD, aluminum chassis.', 680.00, 949.00, 24, 8, NULL),
(2, 'ELC-MN-1002', '890100100102', 'UltraSharp 27" 4K Monitor', 1, 1, '27-inch IPS 4K UHD monitor with USB-C 90W power delivery.', 290.00, 429.00, 18, 6, NULL),
(3, 'ELC-KB-1003', '890100100103', 'Mechanical Wireless Keyboard', 1, 1, 'Tactile quiet switches, Bluetooth 5.1 & 2.4GHz dual connectivity.', 48.00, 89.00, 6, 10, NULL),
(4, 'FUR-CH-2001', '890100200201', 'ErgoMesh Executive Chair', 2, 2, 'Breathable mesh back, 4D adjustable armrests, lumbar support.', 175.00, 299.00, 15, 5, NULL),
(5, 'FUR-DK-2002', '890100200202', 'Dual-Motor Standing Desk 60"', 2, 2, 'Electric height-adjustable desk frame with walnut laminated top.', 310.00, 495.00, 4, 5, NULL),
(6, 'NET-SW-3001', '890100300301', '24-Port Gigabit PoE+ Switch', 3, 3, 'Managed rackmount Layer 2 switch with 370W PoE budget.', 215.00, 340.00, 12, 4, NULL),
(7, 'NET-AP-3002', '890100300302', 'Wi-Fi 6E Ceiling Access Point', 3, 3, 'Tri-band enterprise wireless access point with PoE support.', 128.00, 199.00, 0, 6, NULL),
(8, 'STN-TN-4001', '890100400401', 'High-Yield Black Laser Toner', 4, 4, 'Genuine high-capacity cartridge rated for 8,000 pages.', 42.00, 74.00, 45, 15, NULL),
(9, 'STN-PP-4002', '890100400402', 'Premium A4 Copy Paper (Case/5 Reams)', 4, 4, '80gsm bright white multipurpose office paper, 2,500 sheets/case.', 22.50, 38.00, 68, 20, NULL),
(10, 'WHS-SC-5001', '890100500501', '2D Wireless Barcode Scanner', 5, 1, 'Rugged handheld 1D/2D QR scanner with USB charging cradle.', 64.00, 115.00, 5, 8, NULL);

INSERT INTO `customers` (`id`, `name`, `phone`, `email`, `address`) VALUES
(1, 'Northstar Consulting Group', '+1-555-610-2040', 'procurement@northstar.example', '900 Market Street, Suite 1400, San Francisco, CA'),
(2, 'Brightleaf Medical Clinic', '+1-555-720-3180', 'admin@brightleafclinic.example', '245 Oakridge Ave, Portland, OR'),
(3, 'Harborview Logistics Co.', '+1-555-830-4290', 'ops@harborview.example', '1500 Port Terminal Rd, Tacoma, WA'),
(4, 'Clara Bennett', '+1-555-940-5311', 'clara.bennett@mail.example', '312 Elm Street, Austin, TX');

INSERT INTO `purchases` (`id`, `reference_number`, `supplier_id`, `purchase_date`, `status`, `total_amount`, `notes`, `received_at`) VALUES
(1, 'PO-2026-0001', 1, DATE_SUB(CURDATE(), INTERVAL 14 DAY), 'received', 10532.00, 'Quarterly laptop and monitor replenishment', DATE_SUB(NOW(), INTERVAL 13 DAY)),
(2, 'PO-2026-0002', 4, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 'received', 2520.00, 'Bulk office paper and toner stock', DATE_SUB(NOW(), INTERVAL 8 DAY)),
(3, 'PO-2026-0003', 3, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'pending', 2560.00, 'Restocking Wi-Fi 6E access points', NULL);

INSERT INTO `purchase_items` (`purchase_id`, `product_id`, `quantity`, `unit_cost`, `line_total`) VALUES
(1, 1, 10, 680.00, 6800.00),
(1, 2, 10, 290.00, 2900.00),
(1, 10, 13, 64.00, 832.00),
(2, 8, 30, 42.00, 1260.00),
(2, 9, 56, 22.50, 1260.00),
(3, 7, 20, 128.00, 2560.00);

INSERT INTO `sales` (`id`, `invoice_number`, `customer_id`, `customer_name`, `sale_date`, `subtotal`, `discount`, `grand_total`, `payment_method`, `notes`) VALUES
(1, 'INV-2026-0001', 1, 'Northstar Consulting Group', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 4642.00, 150.00, 4492.00, 'bank_transfer', 'New hire workstation bundle'),
(2, 'INV-2026-0002', 2, 'Brightleaf Medical Clinic', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 1640.00, 0.00, 1640.00, 'card', 'Front desk printer supplies and monitors'),
(3, 'INV-2026-0003', 3, 'Harborview Logistics Co.', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 1710.00, 50.00, 1660.00, 'cash', 'Warehouse scanners and networking switch');

INSERT INTO `sale_items` (`sale_id`, `product_id`, `quantity`, `selling_price`, `line_total`) VALUES
(1, 1, 3, 949.00, 2847.00),
(1, 2, 3, 429.00, 1287.00),
(1, 3, 4, 89.00, 356.00),
(1, 9, 4, 38.00, 152.00),
(2, 2, 2, 429.00, 858.00),
(2, 8, 8, 74.00, 592.00),
(2, 9, 5, 38.00, 190.00),
(3, 6, 3, 340.00, 1020.00),
(3, 10, 6, 115.00, 690.00);

INSERT INTO `stock_transactions` (`product_id`, `transaction_type`, `quantity`, `previous_stock`, `new_stock`, `unit_price`, `supplier_id`, `reason`, `reference_number`, `notes`, `transaction_date`) VALUES
(1, 'purchase', 10, 17, 27, 680.00, 1, 'Purchase received', 'PO-2026-0001', 'Received in good condition', DATE_SUB(NOW(), INTERVAL 13 DAY)),
(2, 'purchase', 10, 13, 23, 290.00, 1, 'Purchase received', 'PO-2026-0001', 'Received in good condition', DATE_SUB(NOW(), INTERVAL 13 DAY)),
(8, 'purchase', 30, 23, 53, 42.00, 4, 'Purchase received', 'PO-2026-0002', 'Quarterly consumables restock', DATE_SUB(NOW(), INTERVAL 8 DAY)),
(9, 'purchase', 56, 21, 77, 22.50, 4, 'Purchase received', 'PO-2026-0002', 'Pallet delivery verified', DATE_SUB(NOW(), INTERVAL 8 DAY)),
(1, 'sale', 3, 27, 24, 949.00, NULL, 'Customer sale', 'INV-2026-0001', 'Fulfilled for Northstar Consulting Group', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(2, 'sale', 3, 23, 20, 429.00, NULL, 'Customer sale', 'INV-2026-0001', 'Fulfilled for Northstar Consulting Group', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(3, 'sale', 4, 10, 6, 89.00, NULL, 'Customer sale', 'INV-2026-0001', 'Stock fell below minimum threshold', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(2, 'sale', 2, 20, 18, 429.00, NULL, 'Customer sale', 'INV-2026-0002', 'Fulfilled for Brightleaf Medical Clinic', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(8, 'sale', 8, 53, 45, 74.00, NULL, 'Customer sale', 'INV-2026-0002', 'Fulfilled for Brightleaf Medical Clinic', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(7, 'stock_out', 4, 4, 0, 128.00, NULL, 'Internal IT deployment', 'OUT-2026-0012', 'Installed across Warehouse B', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(5, 'adjustment', -1, 5, 4, 310.00, NULL, 'Damaged unit removed during cycle count', 'ADJ-2026-0004', 'Scratched tabletop written off', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(6, 'sale', 3, 15, 12, 340.00, NULL, 'Customer sale', 'INV-2026-0003', 'Fulfilled for Harborview Logistics Co.', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(10, 'sale', 6, 11, 5, 115.00, NULL, 'Customer sale', 'INV-2026-0003', 'Low stock threshold reached', DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO `notifications` (`type`, `title`, `message`, `link`, `is_read`) VALUES
('out_of_stock', 'Out of Stock: Wi-Fi 6E Ceiling Access Point', 'Product NET-AP-3002 has 0 units available. Pending PO-2026-0003 awaiting receipt.', 'products/view.php?id=7', 0),
('low_stock', 'Low Stock: Mechanical Wireless Keyboard', 'Product ELC-KB-1003 has 6 units remaining (minimum level: 10).', 'products/view.php?id=3', 0),
('low_stock', 'Low Stock: Dual-Motor Standing Desk 60"', 'Product FUR-DK-2002 has 4 units remaining (minimum level: 5).', 'products/view.php?id=5', 0),
('low_stock', 'Low Stock: 2D Wireless Barcode Scanner', 'Product WHS-SC-5001 has 5 units remaining (minimum level: 8).', 'products/view.php?id=10', 0),
('new_purchase', 'New Pending Purchase: PO-2026-0003', 'Purchase order PO-2026-0003 for $2,560.00 was created for NetCore Logistics.', 'purchases/view.php?id=3', 0),
('new_sale', 'New Sale Recorded: INV-2026-0003', 'Invoice INV-2026-0003 for $1,660.00 recorded for Harborview Logistics Co.', 'sales/invoice.php?id=3', 1);
