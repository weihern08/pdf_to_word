-- Database: synergy1_weihern_pdf_to_word
-- The app also creates this table automatically on first connection.

CREATE TABLE IF NOT EXISTS conversions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token CHAR(32) NULL UNIQUE,
    original_filename VARCHAR(255) NOT NULL,
    download_filename VARCHAR(255) NULL,
    stored_filename VARCHAR(64) NULL,
    size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('success', 'downloaded', 'expired', 'failed') NOT NULL DEFAULT 'success',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    downloaded_at TIMESTAMP NULL DEFAULT NULL,
    expires_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_status_expires (status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
