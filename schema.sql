-- MockMyData Database Schema (Premium Version)
-- Run this SQL in phpMyAdmin to initialize or update the database

CREATE DATABASE IF NOT EXISTS `mockmydata_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `mockmydata_db`;

-- Create api_endpoints table
CREATE TABLE IF NOT EXISTS `api_endpoints` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `endpoint_hash` VARCHAR(16) NOT NULL UNIQUE,
  `json_data` LONGTEXT NOT NULL,
  `delay_ms` INT NOT NULL DEFAULT 0,
  `http_status` INT NOT NULL DEFAULT 200,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `expires_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create rate_limits table
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `ip_address` VARCHAR(45) NOT NULL,
  `request_time` INT NOT NULL,
  KEY `ip_time_idx` (`ip_address`, `request_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- SQL COMMANDS TO MIGRATE AN EXISTING DATABASE:
-- If you already have the database running and want to keep your data,
-- open your database in phpMyAdmin, select the SQL tab, and execute:
--
-- ALTER TABLE api_endpoints ADD COLUMN delay_ms INT NOT NULL DEFAULT 0;
-- ALTER TABLE api_endpoints ADD COLUMN http_status INT NOT NULL DEFAULT 200;
-- ============================================================
