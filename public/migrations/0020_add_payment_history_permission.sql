-- DineFlow Phase 5: who may see every payment. A demo default (docs/phases/PHASE-5.md); cashiers see
-- today's payments on the POS with pos.use.
INSERT IGNORE INTO permissions (code, name) VALUES ('payments.view', 'All payments, any day');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT id, 'payments.view' FROM roles WHERE code IN ('owner', 'manager');
