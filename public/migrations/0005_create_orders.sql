-- Orders (docs/DATABASE.md, P3). Item names and prices are copied at order time so later menu
-- edits never change past orders. Money in whole pesos.
CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(20) NULL,
    public_token CHAR(64) NOT NULL,
    status ENUM('new', 'preparing', 'ready', 'picked_up', 'cancelled') NOT NULL DEFAULT 'new',
    customer_name VARCHAR(60) NOT NULL,
    customer_phone VARCHAR(20) NOT NULL,
    note VARCHAR(200) NOT NULL DEFAULT '',
    pickup_at DATETIME NOT NULL,
    total INT UNSIGNED NOT NULL,
    idempotency_key CHAR(32) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_reason VARCHAR(200) NULL,
    personal_data_removed_at DATETIME NULL,
    UNIQUE KEY orders_number_unique (order_number),
    UNIQUE KEY orders_token_unique (public_token),
    UNIQUE KEY orders_idempotency_unique (idempotency_key),
    KEY orders_status_pickup (status, pickup_at),
    KEY orders_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    product_name VARCHAR(100) NOT NULL,
    unit_price INT UNSIGNED NOT NULL,
    temperature ENUM('hot', 'iced', 'blended') NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    note VARCHAR(120) NOT NULL DEFAULT '',
    line_total INT UNSIGNED NOT NULL,
    KEY order_items_order (order_id),
    CONSTRAINT order_items_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT order_items_product_fk FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_item_extras (
    order_item_id INT UNSIGNED NOT NULL,
    extra_id INT UNSIGNED NULL,
    extra_name VARCHAR(60) NOT NULL,
    extra_price INT UNSIGNED NOT NULL,
    KEY order_item_extras_item (order_item_id),
    CONSTRAINT order_item_extras_item_fk FOREIGN KEY (order_item_id) REFERENCES order_items (id) ON DELETE CASCADE,
    CONSTRAINT order_item_extras_extra_fk FOREIGN KEY (extra_id) REFERENCES extras (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    changed_by INT UNSIGNED NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reason VARCHAR(200) NULL,
    KEY order_status_history_order (order_id, changed_at),
    CONSTRAINT order_status_history_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Order submissions per visitor, for the order rate limit (docs/API.md, P7).
CREATE TABLE IF NOT EXISTS order_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY order_attempts_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
