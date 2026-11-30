-- Zoloverse Migration: Create team_members table (MySQL / MariaDB)
-- Safe to run on existing local XAMPP or Hostinger databases without touching existing tables.

CREATE TABLE IF NOT EXISTS team_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    slug VARCHAR(180) NOT NULL UNIQUE,
    designation VARCHAR(150) NOT NULL,
    department VARCHAR(120) DEFAULT NULL,
    short_bio VARCHAR(600) NOT NULL,
    full_bio TEXT DEFAULT NULL,
    profile_image VARCHAR(500) NOT NULL,
    whatsapp_url VARCHAR(500) DEFAULT NULL,
    instagram_url VARCHAR(500) DEFAULT NULL,
    facebook_url VARCHAR(500) DEFAULT NULL,
    linkedin_url VARCHAR(500) DEFAULT NULL,
    display_order INT NOT NULL DEFAULT 0,
    image_position ENUM('auto', 'left', 'right') NOT NULL DEFAULT 'auto',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('Draft', 'Published', 'Unpublished') NOT NULL DEFAULT 'Published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_team_status_order (status, display_order, id),
    INDEX idx_team_featured (is_featured)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
