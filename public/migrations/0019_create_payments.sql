-- DineFlow Phase 5: payments. Amounts are in centavos (decision D9); order totals stay in whole pesos.
-- Payments are never deleted. live_order_id repeats order_id while the payment stands and is emptied
-- when it's voided, so the database itself allows only one live payment for each order.
CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    branch_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NOT NULL,
    live_order_id INT UNSIGNED NULL,
    method VARCHAR(20) NOT NULL,
    amount_centavos INT UNSIGNED NOT NULL,
    cash_given_centavos INT UNSIGNED NULL,
    change_centavos INT UNSIGNED NULL,
    reference VARCHAR(40) NULL,
    status ENUM('pending', 'paid', 'failed', 'voided') NOT NULL,
    idempotency_key CHAR(32) NOT NULL,
    taken_by INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NULL,
    paid_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY payments_one_live (live_order_id),
    UNIQUE KEY payments_idempotency_unique (idempotency_key),
    KEY payments_paid_at (branch_id, paid_at),
    CONSTRAINT payments_order_fk FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT payments_taken_by_fk FOREIGN KEY (taken_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What happened to each payment. Rows are only added.
CREATE TABLE IF NOT EXISTS payment_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    payment_id INT UNSIGNED NOT NULL,
    event VARCHAR(20) NOT NULL,
    amount_centavos INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    device_id INT UNSIGNED NULL,
    source VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT payment_events_payment_fk FOREIGN KEY (payment_id) REFERENCES payments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empty means "not recorded": orders finished before this phase are never marked paid afterwards.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid', 'pending', 'paid', 'partially_refunded', 'refunded', 'failed', 'voided') NULL AFTER total;

UPDATE orders SET payment_status = 'unpaid' WHERE status IN ('new', 'preparing', 'ready') AND payment_status IS NULL;
