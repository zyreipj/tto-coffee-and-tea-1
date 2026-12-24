-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Points are never deleted: the tables and columns are removed only when no points were ever given.
-- Otherwise they stay, unused by the earlier code. The saved rules go with the tables.
SET @nothing = (SELECT COUNT(*) = 0 FROM loyalty_transactions);

SET @undo = IF(@nothing, 'DROP TABLE IF EXISTS loyalty_transactions, loyalty_accounts, loyalty_rules', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE orders DROP COLUMN IF EXISTS loyalty_rules_id', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE order_items DROP COLUMN IF EXISTS category_id', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM permissions WHERE code IN ('loyalty.manage', 'loyalty.adjust');

DELETE FROM schema_migrations WHERE version = '0024_create_points.sql';
