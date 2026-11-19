-- Password reset by email for the owner (change request, 19 Nov 2026; docs/SECURITY.md, P6).
-- Every request is kept for an hour for the limits; only a hash of the emailed token is stored.
CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    user_id INT UNSIGNED NULL,
    token_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    used_at DATETIME NULL,
    UNIQUE KEY password_resets_token (token_hash),
    KEY password_resets_email_time (email, created_at),
    KEY password_resets_ip_time (ip, created_at),
    CONSTRAINT password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
