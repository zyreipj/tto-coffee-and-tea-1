-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Removing the permission also removes it from the roles. The activity records stay.
DELETE FROM permissions WHERE code = 'activity.view';

DELETE FROM schema_migrations WHERE version = '0028_add_activity_permission.sql';
