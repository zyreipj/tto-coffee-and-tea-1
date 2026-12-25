-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Only makes finding changes by date slower. No record is touched, and the group saved with each order
-- line stays: it belongs to 0024.
ALTER TABLE order_item_events DROP KEY IF EXISTS order_item_events_status_date;

ALTER TABLE order_status_history DROP KEY IF EXISTS order_status_history_status_date;

ALTER TABLE payment_events DROP KEY IF EXISTS payment_events_created_at;

DELETE FROM schema_migrations WHERE version = '0027_add_report_fields.sql';
