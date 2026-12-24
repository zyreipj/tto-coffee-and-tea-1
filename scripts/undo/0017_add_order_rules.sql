-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
DELETE FROM settings WHERE name = 'customer_can_cancel';

ALTER TABLE orders DROP COLUMN IF EXISTS order_type;

DELETE FROM schema_migrations WHERE version = '0017_add_order_rules.sql';
