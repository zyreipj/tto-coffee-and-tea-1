-- DineFlow Phase 8, Part B: Share the Good (docs/modules/LOYALTY.md, "Invitations"). Each saved change of the rules is a
-- new row, like loyalty_rules, and an invitation keeps the rules its friend registered under.
CREATE TABLE IF NOT EXISTS referral_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    is_on TINYINT(1) NOT NULL,
    friend_points INT UNSIGNED NOT NULL,
    inviter_points INT UNSIGNED NOT NULL,
    minimum_order INT UNSIGNED NOT NULL,
    days SMALLINT UNSIGNED NOT NULL,
    monthly_limit SMALLINT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The code in a customer's link. It is deleted with the customer's account, so the link stops.
CREATE TABLE IF NOT EXISTS referral_codes (
    account_id INT UNSIGNED NOT NULL PRIMARY KEY,
    code CHAR(8) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY referral_codes_code_unique (code),
    CONSTRAINT referral_codes_account_fk FOREIGN KEY (account_id) REFERENCES loyalty_accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row for each friend who registered with a code: a customer is invited once, by one person. It names points
-- accounts, never people. order_id is the order it counts for now; the points say what both got for it. A
-- friend's account is always newer than the one that invited, and locks are taken in that order, newest first.
CREATE TABLE IF NOT EXISTS referrals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    branch_id INT UNSIGNED NOT NULL,
    inviter_account_id INT UNSIGNED NOT NULL,
    friend_account_id INT UNSIGNED NOT NULL,
    rules_id INT UNSIGNED NOT NULL,
    registered_at DATETIME NOT NULL,
    last_day DATE NOT NULL,
    state ENUM('open', 'counted', 'refused') NOT NULL DEFAULT 'open',
    refused_for ENUM('phone', 'repeat') NULL,
    order_id INT UNSIGNED NULL,
    counted_at DATETIME NULL,
    friend_points INT UNSIGNED NOT NULL DEFAULT 0,
    inviter_points INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY referrals_friend_unique (friend_account_id),
    KEY referrals_inviter (inviter_account_id, state, counted_at),
    KEY referrals_state (state),
    KEY referrals_registered_at (registered_at),
    CONSTRAINT referrals_newer_friend CHECK (friend_account_id > inviter_account_id),
    CONSTRAINT referrals_inviter_fk FOREIGN KEY (inviter_account_id) REFERENCES loyalty_accounts (id),
    CONSTRAINT referrals_friend_fk FOREIGN KEY (friend_account_id) REFERENCES loyalty_accounts (id),
    CONSTRAINT referrals_rules_fk FOREIGN KEY (rules_id) REFERENCES referral_rules (id),
    CONSTRAINT referrals_order_fk FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A scrambled code of the email address of a rewarded friend who deleted their account (decision 4). Without the key in
-- the server settings nobody can tell whose it is. Rows are deleted after 12 months.
CREATE TABLE IF NOT EXISTS referral_repeats (
    scrambled CHAR(64) NOT NULL PRIMARY KEY,
    created_at DATETIME NOT NULL,
    KEY referral_repeats_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Whether this customer was invited, so an order of anyone else needs no look at the invitations.
ALTER TABLE loyalty_accounts ADD COLUMN IF NOT EXISTS invited TINYINT(1) NOT NULL DEFAULT 0 AFTER balance;

-- The code travels with the emailed link, because that often opens in another browser.
ALTER TABLE customer_links ADD COLUMN IF NOT EXISTS referral_code CHAR(8) NULL AFTER purpose;

-- Wrong invitation codes, for the limit on guessing. The email stays empty.
ALTER TABLE customer_attempts MODIFY kind ENUM('sign_in', 'link', 'code') NOT NULL;

ALTER TABLE loyalty_transactions MODIFY kind ENUM('collected', 'used', 'returned', 'taken_back', 'corrected', 'expired', 'closed', 'invitation', 'invitation_taken_back') NOT NULL;

-- After an undo the points for invitations stayed as corrections: this turns them back.
UPDATE loyalty_transactions SET kind = IF(points > 0, 'invitation', 'invitation_taken_back'), reason = NULL WHERE kind = 'corrected' AND reason = 'invitation';

-- Demo settings approved on 25 Dec 2026, not café policy, and switched off until someone turns invitations on.
INSERT INTO referral_rules (is_on, friend_points, inviter_points, minimum_order, days, monthly_limit, created_at)
    SELECT 0, 50, 50, 200, 30, 5, NOW() FROM DUAL WHERE (SELECT COUNT(*) FROM referral_rules) = 0;
