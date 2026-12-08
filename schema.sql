CREATE DATABASE IF NOT EXISTS charity_fundraising
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE charity_fundraising;

CREATE TABLE IF NOT EXISTS users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'donor') NOT NULL DEFAULT 'donor',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS charities (
    charity_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    registration_no VARCHAR(80) NOT NULL UNIQUE,
    contact_email VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS campaigns (
    campaign_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    charity_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    target_amount DECIMAL(12, 2) NOT NULL,
    end_date DATE NOT NULL,
    CONSTRAINT chk_campaign_target CHECK (target_amount > 0),
    CONSTRAINT fk_campaign_charity FOREIGN KEY (charity_id)
        REFERENCES charities (charity_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS donations (
    donation_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NOT NULL,
    donor_name VARCHAR(100) NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    donated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_donation_amount CHECK (amount > 0),
    CONSTRAINT fk_donation_campaign FOREIGN KEY (campaign_id)
        REFERENCES campaigns (campaign_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_donations_campaign (campaign_id),
    INDEX idx_donations_donor (donor_name)
) ENGINE=InnoDB;
