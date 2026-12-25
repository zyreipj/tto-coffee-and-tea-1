-- DineFlow Phase 7, Part C: sticker campaigns (docs/modules/LOYALTY.md). A full card gives reward_id, one of
-- the rewards in loyalty_rewards, without points. The three dates are empty until the campaign is turned on,
-- or all filled in. Once someone joined, only the texts change and the last two dates can move later.
-- give "per_order": one sticker for an order of at least minimum_order pesos with an item of category_ids.
-- give "per_item": one for each such item, at most most_per_order.
CREATE TABLE IF NOT EXISTS sticker_campaigns (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    description VARCHAR(200) NOT NULL DEFAULT '',
    is_on TINYINT(1) NOT NULL DEFAULT 0,
    first_day DATE NULL,
    last_day DATE NULL,
    reward_last_day DATE NULL,
    stopped_at DATETIME NULL,
    give ENUM('per_order', 'per_item') NOT NULL,
    minimum_order INT UNSIGNED NOT NULL DEFAULT 0,
    most_per_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
    category_ids VARCHAR(1000) NOT NULL,
    needed TINYINT UNSIGNED NOT NULL,
    most_cards TINYINT UNSIGNED NOT NULL DEFAULT 1,
    reward_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT sticker_campaigns_reward_fk FOREIGN KEY (reward_id) REFERENCES loyalty_rewards (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A points account that joined a campaign. stickers is always the sum of its rows in sticker_transactions,
-- for all its cards together.
CREATE TABLE IF NOT EXISTS campaign_enrollments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    stickers INT NOT NULL DEFAULT 0,
    joined_at DATETIME NOT NULL,
    UNIQUE KEY campaign_enrollments_unique (campaign_id, account_id),
    KEY campaign_enrollments_account (account_id),
    CONSTRAINT campaign_enrollments_campaign_fk FOREIGN KEY (campaign_id) REFERENCES sticker_campaigns (id),
    CONSTRAINT campaign_enrollments_account_fk FOREIGN KEY (account_id) REFERENCES loyalty_accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rows are only added, like loyalty_transactions. source_key can be there once for each enrollment, so the
-- same payment, refund or void never counts twice.
CREATE TABLE IF NOT EXISTS sticker_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    enrollment_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    kind ENUM('collected', 'taken_back', 'corrected', 'closed') NOT NULL,
    stickers INT NOT NULL,
    reason VARCHAR(20) NULL,
    source_key VARCHAR(60) NOT NULL,
    actor_type ENUM('team', 'customer', 'system') NOT NULL,
    actor_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY sticker_transactions_source_unique (enrollment_id, source_key),
    KEY sticker_transactions_order (order_id),
    KEY sticker_transactions_created_at (created_at),
    CONSTRAINT sticker_transactions_enrollment_fk FOREIGN KEY (enrollment_id) REFERENCES campaign_enrollments (id),
    CONSTRAINT sticker_transactions_order_fk FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row for each card that was ever full. "withdrawn": it lost a sticker before its reward was used, and is
-- "ready" again once it's full. "closed": the customer account was deleted.
CREATE TABLE IF NOT EXISTS sticker_rewards (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    enrollment_id INT UNSIGNED NOT NULL,
    card_number TINYINT UNSIGNED NOT NULL,
    status ENUM('ready', 'used', 'withdrawn', 'closed') NOT NULL DEFAULT 'ready',
    created_at DATETIME NOT NULL,
    changed_at DATETIME NOT NULL,
    UNIQUE KEY sticker_rewards_card_unique (enrollment_id, card_number),
    CONSTRAINT sticker_rewards_enrollment_fk FOREIGN KEY (enrollment_id) REFERENCES campaign_enrollments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The full card a reward came from. Empty for a reward bought with points.
ALTER TABLE reward_redemptions ADD COLUMN IF NOT EXISTS sticker_reward_id INT UNSIGNED NULL AFTER reward_id;

-- Filled in by the database only while the reward is used, so a card can't be used on two orders at once.
ALTER TABLE reward_redemptions ADD COLUMN IF NOT EXISTS live_sticker_reward_id INT UNSIGNED AS (IF(status = 'used', sticker_reward_id, NULL)) STORED;

ALTER TABLE reward_redemptions ADD UNIQUE KEY IF NOT EXISTS reward_redemptions_live_card_unique (live_sticker_reward_id);

ALTER TABLE reward_redemptions ADD CONSTRAINT reward_redemptions_card_fk FOREIGN KEY IF NOT EXISTS (sticker_reward_id) REFERENCES sticker_rewards (id);

ALTER TABLE reward_codes ADD COLUMN IF NOT EXISTS sticker_reward_id INT UNSIGNED NULL AFTER reward_id;

ALTER TABLE reward_codes ADD CONSTRAINT reward_codes_card_fk FOREIGN KEY IF NOT EXISTS (sticker_reward_id) REFERENCES sticker_rewards (id);

-- The campaigns this order gives stickers for, like "1,2": the ones its customer had joined and that were
-- running when it was placed. Later changes of a campaign's dates don't change it.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS campaign_ids VARCHAR(1000) NOT NULL DEFAULT '';

-- Demo campaign approved on 25 Dec 2026, not café policy, and switched off until someone turns it on.
INSERT INTO sticker_campaigns (name, description, give, most_per_order, category_ids, needed, most_cards, reward_id, created_at)
    SELECT 'Eight drinks, one free', 'Collect a sticker for every drink. A full card gives you a free one.', 'per_item', 4, r.category_ids, 8, 1, r.id, NOW()
    FROM loyalty_rewards r WHERE r.kind = 'free_item' AND r.amount = 165 AND NOT EXISTS (SELECT 1 FROM sticker_campaigns) ORDER BY r.id LIMIT 1;
