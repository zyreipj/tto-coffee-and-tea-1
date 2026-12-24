-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Removing the permission also removes it from the roles.
DELETE FROM permissions WHERE code = 'payments.view';

DELETE FROM schema_migrations WHERE version = '0020_add_payment_history_permission.sql';
