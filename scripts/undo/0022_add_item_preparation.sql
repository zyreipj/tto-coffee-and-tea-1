-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Order statuses, their history and the activity records stay. Which item was started or ready when is lost.
-- If an item was ever taken off an order, 0023's undo keeps its reason column, and everything stays here
-- too, because those records explain money. The earlier code ignores them.
SET @kept = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_item_events' AND COLUMN_NAME = 'reason');

SET @undo = IF(@kept = 0, 'DROP TABLE IF EXISTS order_item_events', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@kept = 0, 'ALTER TABLE order_items DROP COLUMN IF EXISTS prep_status, DROP COLUMN IF EXISTS prep_version', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@kept = 0, 'ALTER TABLE orders DROP COLUMN IF EXISTS prep_version', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM settings WHERE name IN ('kitchen_waiting_minutes', 'kitchen_late_minutes', 'kitchen_due_soon_minutes');

DELETE FROM schema_migrations WHERE version = '0022_add_item_preparation.sql';
