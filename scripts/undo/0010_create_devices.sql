-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Every POS and kitchen device must be registered again afterwards.
DROP TABLE IF EXISTS devices;

DELETE FROM schema_migrations WHERE version = '0010_create_devices.sql';
