-- MySQL schema for HABER site
CREATE DATABASE IF NOT EXISTS haber_site CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE haber_site;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS news (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  content TEXT NOT NULL,
  category VARCHAR(40) NOT NULL,
  image_path VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created_at (created_at),
  INDEX idx_category (category)
) ENGINE=InnoDB;

-- Create default admin user (change password after install!)
-- Password: admin123
INSERT INTO users (username, password_hash)
VALUES (
  'admin',
  '$2y$10$cHHs7X3Opj5ODqGD79nc2e1VXv8ZIXNsUG0K.dDeoycpvevXaUO5W'
)
ON DUPLICATE KEY UPDATE username=username;
