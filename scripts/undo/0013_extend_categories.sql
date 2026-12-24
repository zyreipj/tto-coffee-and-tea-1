-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Items in a hidden group are hidden one by one first, so they don't come back onto the menu.
UPDATE products SET is_active = 0 WHERE category_id IN (SELECT id FROM categories WHERE is_active = 0);

ALTER TABLE categories DROP COLUMN IF EXISTS intro;

ALTER TABLE categories DROP COLUMN IF EXISTS is_active;

DELETE FROM schema_migrations WHERE version = '0013_extend_categories.sql';
