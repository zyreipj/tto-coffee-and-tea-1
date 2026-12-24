-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Refunds, requests and their reasons are never deleted: the tables and columns are removed only when
-- nothing was ever voided, refunded, corrected or asked. Otherwise they stay, unused by the earlier code.
SET @nothing = (SELECT (SELECT COUNT(*) FROM refunds) + (SELECT COUNT(*) FROM payment_requests) + (SELECT COUNT(*) FROM payment_events WHERE event <> 'paid') = 0);

SET @undo = IF(@nothing, 'DROP TABLE IF EXISTS refunds, payment_requests', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE payment_events DROP COLUMN IF EXISTS reason, DROP COLUMN IF EXISTS detail, DROP COLUMN IF EXISTS note', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM permissions WHERE code IN ('payments.void', 'payments.refund');

DELETE FROM schema_migrations WHERE version = '0021_create_refunds.sql';
