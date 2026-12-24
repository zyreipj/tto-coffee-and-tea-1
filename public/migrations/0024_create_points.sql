-- DineFlow Phase 7, Part A: points (docs/modules/LOYALTY.md). Each saved change of the rules is a new row
-- and nothing old is edited, so an order keeps the rules it was placed under. category_ids is a list
-- like "1,2,4". An empty expiry_months means points never expire.
CREATE TABLE IF NOT EXISTS loyalty_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    is_on TINYINT(1) NOT NULL,
    pesos_per_point INT UNSIGNED NOT NULL,
    minimum_order INT UNSIGNED NOT NULL DEFAULT 0,
    category_ids VARCHAR(1000) NOT NULL,
    expiry_months TINYINT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- balance is always the sum of the account's rows in loyalty_transactions. It can be below zero after a
-- refund. customer_id is emptied when the customer account is deleted; the row and its history stay.
CREATE TABLE IF NOT EXISTS loyalty_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NULL,
    balance INT NOT NULL DEFAULT 0,
    last_activity_at DATETIME NULL,
    closed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY loyalty_accounts_customer_unique (customer_id),
    CONSTRAINT loyalty_accounts_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rows are only added. source_key names what caused the row, such as "payment:12", "refund:5" or "void:12",
-- and can be there once, so the same payment, refund or void never counts twice. actor_id is a team member
-- only when actor_type is team, as in order_status_history.
CREATE TABLE IF NOT EXISTS loyalty_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    kind ENUM('collected', 'used', 'returned', 'taken_back', 'corrected', 'expired', 'closed') NOT NULL,
    points INT NOT NULL,
    reason VARCHAR(20) NULL,
    source_key VARCHAR(60) NOT NULL,
    actor_type ENUM('team', 'customer', 'system') NOT NULL,
    actor_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY loyalty_transactions_source_unique (source_key),
    KEY loyalty_transactions_account (account_id, id),
    KEY loyalty_transactions_order (order_id),
    KEY loyalty_transactions_created_at (created_at),
    CONSTRAINT loyalty_transactions_account_fk FOREIGN KEY (account_id) REFERENCES loyalty_accounts (id),
    CONSTRAINT loyalty_transactions_order_fk FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empty for guest orders and for orders placed before this phase: those never collect.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS loyalty_rules_id INT UNSIGNED NULL;

-- The menu group the item was in when it was ordered. Empty for older orders. Phase 9 uses it too.
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS category_id INT UNSIGNED NULL AFTER product_id;

-- Demo settings approved on 25 Dec 2026, not café policy, and switched off until someone turns points on.
INSERT INTO loyalty_rules (is_on, pesos_per_point, minimum_order, category_ids, expiry_months, created_at)
    SELECT 0, 20, 0, COALESCE(GROUP_CONCAT(id ORDER BY id), ''), 12, NOW() FROM categories
    HAVING (SELECT COUNT(*) FROM loyalty_rules) = 0;

INSERT IGNORE INTO permissions (code, name) VALUES
    ('loyalty.manage', 'Points rules'),
    ('loyalty.adjust', 'Look up and correct points');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT r.id, p.code FROM roles r JOIN permissions p ON p.code IN ('loyalty.manage', 'loyalty.adjust')
    WHERE r.code IN ('owner', 'manager');
