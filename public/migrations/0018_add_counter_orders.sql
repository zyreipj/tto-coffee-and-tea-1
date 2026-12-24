-- DineFlow Phase 5: where an order was made (website or pos) and, at the counter, on which tablet.
-- Until now every order came from the website.
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS channel VARCHAR(20) NOT NULL DEFAULT 'website' AFTER order_type,
    ADD COLUMN IF NOT EXISTS device_id INT UNSIGNED NULL AFTER channel;
