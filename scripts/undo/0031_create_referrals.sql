-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Points are never deleted: when points were given for invitations, their rows become corrections with the same points
-- and dates, because the earlier code can't show the new kinds, and the invitations and rules stay, unused. Upgrading again
-- turns the rows back. When none were ever given, everything goes, also the friends who registered with a code.
-- The scrambled email codes always go, because the earlier code doesn't delete them after 12 months.
SET @nothing = (SELECT COUNT(*) = 0 FROM loyalty_transactions WHERE kind IN ('invitation', 'invitation_taken_back') OR kind = 'corrected' AND reason = 'invitation');

UPDATE loyalty_transactions SET kind = 'corrected', reason = 'invitation' WHERE kind IN ('invitation', 'invitation_taken_back');

ALTER TABLE loyalty_transactions MODIFY kind ENUM('collected', 'used', 'returned', 'taken_back', 'corrected', 'expired', 'closed') NOT NULL;

DELETE FROM customer_attempts WHERE kind = 'code';

ALTER TABLE customer_attempts MODIFY kind ENUM('sign_in', 'link') NOT NULL;

ALTER TABLE customer_links DROP COLUMN IF EXISTS referral_code;

DROP TABLE IF EXISTS referral_repeats;

SET @undo = IF(@nothing, 'DELETE FROM notifications WHERE kind IN (''invitation'', ''invited'')', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'DROP TABLE IF EXISTS referrals, referral_codes, referral_rules', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE loyalty_accounts DROP COLUMN IF EXISTS invited', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM schema_migrations WHERE version = '0031_create_referrals.sql';
