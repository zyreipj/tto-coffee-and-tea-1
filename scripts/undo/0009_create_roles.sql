-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Managers and kitchen staff go back to plain "staff", which can open the order screen.
DROP TABLE IF EXISTS user_roles;

DROP TABLE IF EXISTS role_permissions;

DROP TABLE IF EXISTS permissions;

DROP TABLE IF EXISTS roles;

DELETE FROM schema_migrations WHERE version = '0009_create_roles.sql';
