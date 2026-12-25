-- DineFlow Phase 7, Part B: rewards (docs/modules/LOYALTY.md). Amounts are whole pesos, like order totals.
-- money_off takes "amount" off an order of at least minimum_order. free_item pays for one item of
-- category_ids ("1,2"), up to "amount". Once a reward was used, only its name and is_shown change.
CREATE TABLE IF NOT EXISTS loyalty_rewards (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    kind ENUM('money_off', 'free_item') NOT NULL,
    points INT UNSIGNED NOT NULL,
    amount INT UNSIGNED NOT NULL,
    minimum_order INT UNSIGNED NOT NULL DEFAULT 0,
    category_ids VARCHAR(1000) NOT NULL DEFAULT '',
    is_shown TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A reward used on an order, copied as it was that day. One for each order, made with the order. discount
-- is what it took off then. order_item_id is the item a free_item reward paid for. status "lost": the
-- order was cancelled after the customer account was deleted, so nothing could be given back.
-- returned_payment_id is filled in when the free item was taken off a paid order.
CREATE TABLE IF NOT EXISTS reward_redemptions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    branch_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    reward_id INT UNSIGNED NOT NULL,
    order_item_id INT UNSIGNED NULL,
    name VARCHAR(60) NOT NULL,
    kind ENUM('money_off', 'free_item') NOT NULL,
    points INT UNSIGNED NOT NULL,
    amount INT UNSIGNED NOT NULL,
    discount INT UNSIGNED NOT NULL,
    status ENUM('used', 'returned', 'lost') NOT NULL DEFAULT 'used',
    created_at DATETIME NOT NULL,
    returned_at DATETIME NULL,
    returned_payment_id INT UNSIGNED NULL,
    UNIQUE KEY reward_redemptions_order_unique (order_id),
    KEY reward_redemptions_item (order_item_id),
    KEY reward_redemptions_created_at (created_at),
    CONSTRAINT reward_redemptions_order_fk FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT reward_redemptions_account_fk FOREIGN KEY (account_id) REFERENCES loyalty_accounts (id),
    CONSTRAINT reward_redemptions_reward_fk FOREIGN KEY (reward_id) REFERENCES loyalty_rewards (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The one-time code a customer shows at the counter. One for each account: a new code replaces the old
-- one, and the row goes when it's used. code_hash is emptied when a cashier (claimed_by) types the code.
CREATE TABLE IF NOT EXISTS reward_codes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL,
    reward_id INT UNSIGNED NOT NULL,
    code_hash CHAR(64) NULL,
    claimed_by INT UNSIGNED NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY reward_codes_account_unique (account_id),
    UNIQUE KEY reward_codes_hash_unique (code_hash),
    CONSTRAINT reward_codes_account_fk FOREIGN KEY (account_id) REFERENCES loyalty_accounts (id),
    CONSTRAINT reward_codes_reward_fk FOREIGN KEY (reward_id) REFERENCES loyalty_rewards (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What a reward takes off, in whole pesos. "total" stays the amount to pay: items minus discount.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS discount INT UNSIGNED NOT NULL DEFAULT 0 AFTER total;

-- Demo rewards approved on 25 Dec 2026, not café policy. Nobody can use them until points are collected.
INSERT INTO loyalty_rewards (name, kind, points, amount, minimum_order, category_ids, created_at)
    SELECT r.name, r.kind, r.points, r.amount, r.minimum_order, r.category_ids, NOW() FROM (
        SELECT 1 AS n, '₱50 off' AS name, 'money_off' AS kind, 100 AS points, 50 AS amount, 200 AS minimum_order, '' AS category_ids
        UNION ALL SELECT 2, 'Free drink', 'free_item', 300, 165, 0, CAST(id AS CHAR) FROM categories WHERE slug = 'drinks'
    ) r WHERE NOT EXISTS (SELECT 1 FROM loyalty_rewards) ORDER BY r.n;
