-- DineFlow Phase 3: "sold out today" keeps its date (Manila), so it ends by itself at midnight.
-- One row per item and branch. products.is_sold_out stays, for the earlier code.
CREATE TABLE IF NOT EXISTS product_availability (
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL,
    sold_out_on DATE NOT NULL,
    PRIMARY KEY (product_id, branch_id),
    CONSTRAINT product_availability_product_fk FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT product_availability_branch_fk FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Items marked sold out now count as sold out today.
INSERT IGNORE INTO product_availability (product_id, branch_id, sold_out_on)
    SELECT p.id, b.id, DATE(UTC_TIMESTAMP() + INTERVAL 8 HOUR) FROM products p
    JOIN branches b ON b.is_default = 1
    WHERE p.is_sold_out = 1;
