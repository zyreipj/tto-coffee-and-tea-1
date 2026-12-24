-- DineFlow Phase 2: activity records. The app only ever adds rows. No foreign key to users or
-- customers on purpose: a record must outlive what it describes.
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    branch_id INT UNSIGNED NULL,
    actor_type ENUM('team', 'customer', 'system') NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    subject_type VARCHAR(20) NULL,
    subject_id INT UNSIGNED NULL,
    details TEXT NULL,
    KEY audit_logs_time (created_at),
    KEY audit_logs_action (action, created_at),
    KEY audit_logs_subject (subject_type, subject_id),
    KEY audit_logs_actor (actor_type, actor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
