-- DineFlow Phase 9, Part C: who may read the activity records. A demo default (docs/phases/PHASE-9.md):
-- only the owner, because the records include the manager's own changes.
INSERT IGNORE INTO permissions (code, name) VALUES ('activity.view', 'Activity records');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT id, 'activity.view' FROM roles WHERE code = 'owner';
