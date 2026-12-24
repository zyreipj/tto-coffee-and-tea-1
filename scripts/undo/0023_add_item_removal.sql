-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Both columns are removed only when no item was ever taken off an order, because they explain why a
-- total or a refund is what it is. Otherwise they stay, unused by the earlier code.
SET @nothing = (SELECT COUNT(*) = 0 FROM order_item_events WHERE reason IS NOT NULL);

SET @undo = IF(@nothing, 'ALTER TABLE refunds DROP COLUMN IF EXISTS order_item_id', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE order_item_events DROP COLUMN IF EXISTS reason', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM schema_migrations WHERE version = '0023_add_item_removal.sql';
