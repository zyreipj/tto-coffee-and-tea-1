-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Removes the activity records for good.
DROP TABLE IF EXISTS audit_logs;

DELETE FROM schema_migrations WHERE version = '0011_create_audit_logs.sql';
