-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Removing the permission also removes it from the roles. The records of earlier downloads stay.
DELETE FROM permissions WHERE code = 'reports.export';

DELETE FROM schema_migrations WHERE version = '0029_add_export_permission.sql';
