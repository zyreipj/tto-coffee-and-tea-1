-- DineFlow Phase 2: roles and permissions. The starting permissions are demo defaults approved on
-- 24 Dec 2026 (docs/phases/PHASE-2.md); the final list is an open business decision.
-- users.role stays: the earlier code reads it, and the app keeps it in step.
CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(60) NOT NULL,
    summary VARCHAR(200) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL,
    UNIQUE KEY roles_code_unique (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
    code VARCHAR(40) NOT NULL PRIMARY KEY,
    name VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_code VARCHAR(40) NOT NULL,
    PRIMARY KEY (role_id, permission_code),
    CONSTRAINT role_permissions_role_fk FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT role_permissions_permission_fk FOREIGN KEY (permission_code) REFERENCES permissions (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One role per person and branch.
CREATE TABLE IF NOT EXISTS user_roles (
    user_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, branch_id),
    CONSTRAINT user_roles_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT user_roles_branch_fk FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT user_roles_role_fk FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO roles (code, name, summary, sort_order) VALUES
    ('owner', 'Owner', 'Everything, including team accounts', 1),
    ('manager', 'Manager', 'Orders, menu, prices, hours, summary and devices', 2),
    ('cashier', 'Cashier', 'POS, kitchen screen, orders, sold out, pause ordering', 3),
    ('kitchen', 'Kitchen', 'Kitchen screen only', 4);

INSERT IGNORE INTO permissions (code, name) VALUES
    ('pos.use', 'Use the POS'),
    ('kds.use', 'Use the kitchen screen'),
    ('orders.manage', 'Online orders, sold out and pausing'),
    ('menu.manage', 'Menu and prices'),
    ('hours.manage', 'Opening hours'),
    ('reports.view', 'Overview and daily summary'),
    ('devices.manage', 'Register and revoke devices'),
    ('team.manage', 'Team accounts and roles');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT r.id, p.code FROM roles r JOIN permissions p
    WHERE r.code = 'owner'
       OR (r.code = 'manager' AND p.code <> 'team.manage')
       OR (r.code = 'cashier' AND p.code IN ('pos.use', 'kds.use', 'orders.manage'))
       OR (r.code = 'kitchen' AND p.code = 'kds.use');

-- The owner stays Owner; existing staff become Cashier (decision D8). Passwords don't change.
INSERT IGNORE INTO user_roles (user_id, branch_id, role_id)
    SELECT u.id, b.id, r.id FROM users u
    JOIN branches b ON b.is_default = 1
    JOIN roles r ON r.code = IF(u.role = 'owner', 'owner', 'cashier');
