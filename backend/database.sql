-- ============================================
-- Daqeeqa Car — Database Schema
-- استورد هذا الملف من phpMyAdmin في Hostinger
-- ============================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- ===== Cars =====
CREATE TABLE IF NOT EXISTS `cars` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `brand` VARCHAR(100) NOT NULL,
    `model` VARCHAR(100) NOT NULL,
    `year` INT NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `finance_price` DECIMAL(10,2) NULL,
    `color` VARCHAR(50) NULL,
    `transmission` ENUM('manual', 'automatic') DEFAULT 'automatic',
    `fuel_type` VARCHAR(50) NULL,
    `mileage` INT DEFAULT 0,
    `description` TEXT NULL,
    `specifications` JSON NULL,
    `status` ENUM('available', 'sold', 'reserved') DEFAULT 'available',
    `is_featured` BOOLEAN DEFAULT FALSE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`),
    INDEX `idx_brand` (`brand`),
    INDEX `idx_featured` (`is_featured`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Car Images =====
CREATE TABLE IF NOT EXISTS `car_images` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `car_id` INT NOT NULL,
    `image_url` VARCHAR(500) NOT NULL,
    `is_primary` BOOLEAN DEFAULT FALSE,
    `display_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`car_id`) REFERENCES `cars`(`id`) ON DELETE CASCADE,
    INDEX `idx_car` (`car_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Finance Entities =====
CREATE TABLE IF NOT EXISTS `finance_entities` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(200) NOT NULL,
    `logo_url` VARCHAR(500) NULL,
    `contact_phone` VARCHAR(50) NULL,
    `notes` TEXT NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    `display_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Agent Settings (Key/Value) =====
CREATE TABLE IF NOT EXISTS `agent_settings` (
    `setting_key` VARCHAR(100) PRIMARY KEY,
    `setting_value` TEXT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Admin Users =====
CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) UNIQUE NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NULL,
    `role` ENUM('super_admin', 'admin', 'editor') DEFAULT 'admin',
    `last_login` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Activity Log =====
CREATE TABLE IF NOT EXISTS `activity_log` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) NULL,
    `entity_id` INT NULL,
    `details` JSON NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Leads =====
CREATE TABLE IF NOT EXISTS `leads` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `car_id` INT NULL,
    `customer_name` VARCHAR(100) NOT NULL,
    `customer_phone` VARCHAR(50) NOT NULL,
    `message` TEXT NULL,
    `status` ENUM('new', 'contacted', 'qualified', 'closed') DEFAULT 'new',
    `source` VARCHAR(50) DEFAULT 'website',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`car_id`) REFERENCES `cars`(`id`) ON DELETE SET NULL,
    INDEX `idx_status` (`status`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================
-- Default Admin User
-- Username: admin
-- Password: Daqeeqa@2025 (غيّرها بعد أول تسجيل دخول!)
-- ============================================
INSERT INTO `admin_users` (`username`, `password_hash`, `full_name`, `role`)
VALUES (
    'admin',
    '$2b$10$5ZW2iPUfu.KM1ee49pHLFuvWDhNSCbTOEz5vfKoJlDFMeYgZWakfq',
    'المدير العام',
    'super_admin'
);
-- ✅ كلمة السر الافتراضية: Daqeeqa@2025
-- ⚠️ غيّرها فوراً بعد أول تسجيل دخول!

-- ============================================
-- Default Settings
-- ============================================
INSERT INTO `agent_settings` (`setting_key`, `setting_value`) VALUES
('agent_name', 'دقيقة كار'),
('agent_phone', '+966500000000'),
('agent_whatsapp', '+966500000000'),
('agent_email', 'info@daqeeqa-car.online'),
('agent_address', 'الرياض، المملكة العربية السعودية'),
('working_hours', 'السبت - الخميس: 9 صباحاً - 10 مساءً'),
('social_links', '{"twitter":"","instagram":"","snapchat":"","tiktok":""}');

-- ============================================
-- Sample Finance Entities
-- ============================================
INSERT INTO `finance_entities` (`name`, `contact_phone`, `is_active`, `display_order`) VALUES
('شركة الراجحي للتمويل', '920003344', 1, 1),
('شركة الأهلي تمويل', '920001000', 1, 2),
('شركة الإنماء للتمويل', '920018000', 1, 3);
