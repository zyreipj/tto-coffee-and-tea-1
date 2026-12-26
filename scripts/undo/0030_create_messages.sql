-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Only the messages, and who switched points messages off, are lost. Orders, points and stickers have their own records.
DROP TABLE IF EXISTS notifications;

ALTER TABLE customers DROP COLUMN IF EXISTS points_messages;

DELETE FROM schema_migrations WHERE version = '0030_create_messages.sql';
