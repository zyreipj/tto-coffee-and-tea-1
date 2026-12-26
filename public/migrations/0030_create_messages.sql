-- DineFlow Phase 8, Part A: messages in the customer's account (docs/modules/MESSAGES.md). A row holds a kind and
-- a few details; Message/MessageText makes the words when the page is shown. event_key can be there once for each
-- customer, like "order:12" or "card:3", so the same event never makes two messages, and an order keeps one
-- line. happened_at is the last change, in Manila time. version goes up with every change, so a page that was
-- opened just before one doesn't mark the new state as read. An empty read_at means unread.
-- Nothing is made up for orders from before this phase.
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    kind VARCHAR(30) NOT NULL,
    event_key VARCHAR(80) NOT NULL,
    details VARCHAR(1000) NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    happened_at DATETIME NOT NULL,
    read_at DATETIME NULL,
    UNIQUE KEY notifications_event_unique (customer_id, event_key),
    KEY notifications_customer (customer_id, happened_at),
    KEY notifications_unread (customer_id, read_at),
    KEY notifications_happened_at (happened_at),
    CONSTRAINT notifications_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
    CONSTRAINT notifications_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Messages about points, stickers and rewards: on until the customer switches them off (approved 25 Dec 2026).
ALTER TABLE customers ADD COLUMN IF NOT EXISTS points_messages TINYINT(1) NOT NULL DEFAULT 1 AFTER marketing_changed_at;
