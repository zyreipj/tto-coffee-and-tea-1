-- DineFlow Phase 6, Part A: each order line has its own preparation status, and the order's status
-- follows from its lines. The versions go up with every change, so an old screen can't overwrite a newer one.
-- An empty prep_status means the order finished before this phase.
ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS prep_status ENUM('queued', 'preparing', 'ready', 'cancelled') NULL DEFAULT 'queued',
    ADD COLUMN IF NOT EXISTS prep_version INT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE orders ADD COLUMN IF NOT EXISTS prep_version INT UNSIGNED NOT NULL DEFAULT 0;

-- Items of open orders match their order.
UPDATE order_items i JOIN orders o ON o.id = i.order_id
    SET i.prep_status = IF(o.status = 'new', 'queued', o.status)
    WHERE o.status IN ('new', 'preparing', 'ready') AND (i.prep_status IS NULL OR i.prep_status <> 'cancelled');

UPDATE order_items i JOIN orders o ON o.id = i.order_id
    SET i.prep_status = NULL
    WHERE o.status IN ('picked_up', 'cancelled') AND i.prep_status IN ('queued', 'preparing');

-- One row for each change of a line. Rows are only added. actor_id is a team member only when
-- actor_type is team, as in order_status_history.
CREATE TABLE IF NOT EXISTS order_item_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    order_item_id INT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    actor_type ENUM('team', 'customer', 'system') NOT NULL,
    actor_id INT UNSIGNED NULL,
    device_id INT UNSIGNED NULL,
    source VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY order_item_events_order (order_id, id),
    KEY order_item_events_item (order_item_id, id),
    CONSTRAINT order_item_events_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT order_item_events_item_fk FOREIGN KEY (order_item_id) REFERENCES order_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demo settings approved on 25 Dec 2026, not café policy. Edited on Opening hours.
INSERT IGNORE INTO settings (name, value) VALUES
    ('kitchen_waiting_minutes', '10'),
    ('kitchen_late_minutes', '15'),
    ('kitchen_due_soon_minutes', '10');
