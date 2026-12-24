-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Payment records are never deleted: the tables and orders.payment_status are removed only when no
-- payment was ever recorded. Otherwise they stay (the earlier code ignores them) and are used again
-- after the next upgrade.
SET @no_payments = (SELECT COUNT(*) = 0 FROM payments);

SET @undo = IF(@no_payments, 'ALTER TABLE orders DROP COLUMN IF EXISTS payment_status', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@no_payments, 'DROP TABLE IF EXISTS payment_events, payments', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM schema_migrations WHERE version = '0019_create_payments.sql';
