-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
ALTER TABLE orders DROP FOREIGN KEY IF EXISTS orders_branch_fk;

ALTER TABLE orders DROP COLUMN IF EXISTS branch_id;

DROP TABLE IF EXISTS branches;

DELETE FROM schema_migrations WHERE version = '0008_create_branches.sql';
