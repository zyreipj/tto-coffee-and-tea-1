-- DineFlow Phase 2: one T'TO branch, so devices, orders and staff access can link to it.
-- Additive: the earlier code still works (it leaves orders.branch_id empty).
CREATE TABLE IF NOT EXISTS branches (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(100) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY branches_code_unique (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO branches (code, name, is_default) VALUES ('santa-rosa', 'T''TO Santa Rosa', 1);

ALTER TABLE orders ADD COLUMN IF NOT EXISTS branch_id INT UNSIGNED NULL AFTER id;

ALTER TABLE orders ADD CONSTRAINT orders_branch_fk FOREIGN KEY IF NOT EXISTS (branch_id) REFERENCES branches (id);

UPDATE orders SET branch_id = (SELECT id FROM branches WHERE is_default = 1 LIMIT 1) WHERE branch_id IS NULL;
