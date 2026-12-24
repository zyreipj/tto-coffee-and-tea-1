-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- The old mark is set to match today. From then on, someone has to switch it back by hand.
UPDATE products p
    LEFT JOIN product_availability a ON a.product_id = p.id
        AND a.branch_id = (SELECT id FROM branches WHERE is_default = 1 LIMIT 1)
        AND a.sold_out_on = DATE(UTC_TIMESTAMP() + INTERVAL 8 HOUR)
    SET p.is_sold_out = (a.product_id IS NOT NULL);

DROP TABLE IF EXISTS product_availability;

DELETE FROM schema_migrations WHERE version = '0014_create_product_availability.sql';
