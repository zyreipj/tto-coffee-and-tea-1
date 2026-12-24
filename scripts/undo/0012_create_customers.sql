-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Removes every customer account for good. Their orders stay, without the link to the account.
ALTER TABLE orders DROP FOREIGN KEY IF EXISTS orders_customer_fk;

ALTER TABLE orders DROP COLUMN IF EXISTS customer_id;

DROP TABLE IF EXISTS customer_attempts;

DROP TABLE IF EXISTS customer_links;

DROP TABLE IF EXISTS customers;

DELETE FROM schema_migrations WHERE version = '0012_create_customers.sql';
