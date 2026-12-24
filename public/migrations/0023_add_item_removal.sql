-- DineFlow Phase 6, Part B: one item taken off an order. The chosen reason (never typed text) is kept
-- with who and when; when the order was paid, the refund says which item it was for.
ALTER TABLE order_item_events ADD COLUMN IF NOT EXISTS reason VARCHAR(20) NULL AFTER to_status;

ALTER TABLE refunds ADD COLUMN IF NOT EXISTS order_item_id INT UNSIGNED NULL AFTER payment_id;
