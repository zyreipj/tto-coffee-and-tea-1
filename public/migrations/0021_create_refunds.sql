-- DineFlow Phase 5, Part C: refunds, voids, payment method corrections, and a cashier's request to a
-- manager. Amounts are in centavos. Rows are never deleted. Typed notes are only in payment_events and
-- payment_requests and are removed after 30 days; the chosen reasons stay.
CREATE TABLE IF NOT EXISTS refunds (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    payment_id INT UNSIGNED NOT NULL,
    amount_centavos INT UNSIGNED NOT NULL,
    method VARCHAR(20) NOT NULL,
    reason VARCHAR(20) NOT NULL,
    idempotency_key CHAR(32) NOT NULL,
    refunded_by INT UNSIGNED NOT NULL,
    refunded_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY refunds_idempotency_unique (idempotency_key),
    KEY refunds_refunded_at (refunded_at),
    CONSTRAINT refunds_payment_fk FOREIGN KEY (payment_id) REFERENCES payments (id),
    CONSTRAINT refunds_refunded_by_fk FOREIGN KEY (refunded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- open_payment_id repeats payment_id while the request waits, so each payment has one open request.
CREATE TABLE IF NOT EXISTS payment_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    payment_id INT UNSIGNED NOT NULL,
    open_payment_id INT UNSIGNED NULL,
    kind ENUM('void', 'refund') NOT NULL,
    amount_centavos INT UNSIGNED NULL,
    reason VARCHAR(20) NOT NULL,
    note VARCHAR(200) NULL,
    status ENUM('open', 'approved', 'declined') NOT NULL DEFAULT 'open',
    requested_by INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NULL,
    requested_at DATETIME NOT NULL,
    decided_by INT UNSIGNED NULL,
    decided_at DATETIME NULL,
    UNIQUE KEY payment_requests_one_open (open_payment_id),
    KEY payment_requests_requested_at (requested_at),
    CONSTRAINT payment_requests_payment_fk FOREIGN KEY (payment_id) REFERENCES payments (id),
    CONSTRAINT payment_requests_requested_by_fk FOREIGN KEY (requested_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payment_events
    ADD COLUMN IF NOT EXISTS reason VARCHAR(20) NULL AFTER amount_centavos,
    ADD COLUMN IF NOT EXISTS detail VARCHAR(60) NULL AFTER reason,
    ADD COLUMN IF NOT EXISTS note VARCHAR(200) NULL AFTER detail;

INSERT IGNORE INTO permissions (code, name) VALUES
    ('payments.void', 'Void a payment'),
    ('payments.refund', 'Refund a payment');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT r.id, p.code FROM roles r JOIN permissions p ON p.code IN ('payments.void', 'payments.refund')
    WHERE r.code IN ('owner', 'manager');
