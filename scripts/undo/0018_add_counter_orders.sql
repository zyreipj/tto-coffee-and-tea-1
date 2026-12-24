-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Counter orders stay, and their history still says "pos". The tablet used is lost.
ALTER TABLE orders
    DROP COLUMN IF EXISTS device_id,
    DROP COLUMN IF EXISTS channel;

DELETE FROM schema_migrations WHERE version = '0018_add_counter_orders.sql';
