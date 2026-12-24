-- DineFlow Phase 2: registered POS and kitchen devices. Only a hash of the device's token is stored.
CREATE TABLE IF NOT EXISTS devices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    branch_id INT UNSIGNED NOT NULL,
    type ENUM('pos', 'kds') NOT NULL,
    name VARCHAR(60) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    registered_by INT UNSIGNED NULL,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NULL,
    revoked_at DATETIME NULL,
    revoked_by INT UNSIGNED NULL,
    UNIQUE KEY devices_token_unique (token_hash),
    KEY devices_branch (branch_id, revoked_at),
    CONSTRAINT devices_branch_fk FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT devices_registered_by_fk FOREIGN KEY (registered_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT devices_revoked_by_fk FOREIGN KEY (revoked_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
