-- DineFlow Phase 4: the order type (pickup is the only one offered) and the owner's switch for
-- customers cancelling online. It starts off: the cancellation policy isn't decided yet.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS order_type VARCHAR(20) NOT NULL DEFAULT 'pickup' AFTER status;

INSERT IGNORE INTO settings (name, value) VALUES ('customer_can_cancel', '0');
