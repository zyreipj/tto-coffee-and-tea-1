-- DineFlow Phase 9, Part B: finding item, order and payment changes by date, for the reports.
-- The group of each order line (order_items.category_id) is already saved since 0024.
ALTER TABLE order_item_events ADD KEY IF NOT EXISTS order_item_events_status_date (to_status, created_at);

ALTER TABLE order_status_history ADD KEY IF NOT EXISTS order_status_history_status_date (to_status, changed_at);

ALTER TABLE payment_events ADD KEY IF NOT EXISTS payment_events_created_at (created_at);
