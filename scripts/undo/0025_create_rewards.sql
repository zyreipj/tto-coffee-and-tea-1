-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Before undoing the code too: finish or cancel open orders that have a reward. The earlier code reads the
-- right total, but taking an item off would use the menu price.
-- A used reward explains an order's total, so everything is removed only when no reward was ever used.
-- Otherwise it stays, unused by the earlier code. Codes that weren't used yet end.
DELETE FROM reward_codes;

SET @nothing = (SELECT COUNT(*) = 0 FROM reward_redemptions);

SET @undo = IF(@nothing, 'DROP TABLE IF EXISTS reward_codes, reward_redemptions, loyalty_rewards', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE orders DROP COLUMN IF EXISTS discount', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM schema_migrations WHERE version = '0025_create_rewards.sql';
