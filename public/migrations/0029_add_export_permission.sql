-- DineFlow Phase 9, Part D: who may download report files. A demo default (docs/phases/PHASE-9.md):
-- only the owner, because a file can be passed on.
INSERT IGNORE INTO permissions (code, name) VALUES ('reports.export', 'Download reports');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT id, 'reports.export' FROM roles WHERE code = 'owner';
