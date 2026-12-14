-- ฐานข้อมูลระบบจองและบันทึกการใช้งานอุปกรณ์ (MySQL / MariaDB)
CREATE DATABASE IF NOT EXISTS `lol_equipment_booking` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `lol_equipment_booking`;

CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL DEFAULT '',
  `admin_code` VARCHAR(50) DEFAULT '',
  `first_name` VARCHAR(80) DEFAULT '',
  `last_name` VARCHAR(80) DEFAULT '',
  `full_name` VARCHAR(120) NOT NULL,
  `user_type` VARCHAR(20) NOT NULL DEFAULT 'staff',
  `faculty` VARCHAR(150) DEFAULT '',
  `phone` VARCHAR(40) DEFAULT '',
  `email` VARCHAR(120) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `equipment` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(50) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(100) NOT NULL,
  `location` VARCHAR(150) DEFAULT '',
  `description` TEXT,
  `specifications` TEXT,
  `image_path` VARCHAR(255) DEFAULT '',
  `status` VARCHAR(20) NOT NULL DEFAULT 'available' COMMENT 'available, maintenance, disabled',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_code` VARCHAR(50) NOT NULL UNIQUE,
  `first_name` VARCHAR(80) DEFAULT '',
  `last_name` VARCHAR(80) DEFAULT '',
  `full_name` VARCHAR(150) NOT NULL,
  `user_type` VARCHAR(20) NOT NULL DEFAULT 'student',
  `department` VARCHAR(120) DEFAULT '',
  `phone` VARCHAR(40) DEFAULT '',
  `email` VARCHAR(120) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `equipment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `booking_date` VARCHAR(10) NOT NULL,
  `start_time` VARCHAR(5) NOT NULL,
  `end_time` VARCHAR(5) NULL DEFAULT '',
  `sample_type` VARCHAR(150) DEFAULT '',
  `sample_characteristic` VARCHAR(200) DEFAULT '',
  `sample_quantity` VARCHAR(50) DEFAULT '',
  `purpose` VARCHAR(255) DEFAULT '',
  `status` VARCHAR(20) NOT NULL DEFAULT 'confirmed' COMMENT 'confirmed, completed, cancelled',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_bookings_eq` FOREIGN KEY (`equipment_id`) REFERENCES `equipment`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usage_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `equipment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `booking_id` INT NULL,
  `use_date` VARCHAR(10) NOT NULL,
  `start_time` VARCHAR(5) NOT NULL,
  `end_time` VARCHAR(5) NULL,
  `duration_minutes` INT NOT NULL DEFAULT 0,
  `sample_type` VARCHAR(150) DEFAULT '',
  `sample_characteristic` VARCHAR(200) DEFAULT '',
  `sample_quantity` VARCHAR(50) DEFAULT '',
  `purpose` VARCHAR(255) DEFAULT '',
  `condition_note` VARCHAR(255) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_logs_eq` FOREIGN KEY (`equipment_id`) REFERENCES `equipment`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_logs_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
