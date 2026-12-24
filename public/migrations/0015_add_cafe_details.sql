-- DineFlow Phase 3: who may edit the café details, empty social links, and the home page picks by
-- item instead of by name (docs/phases/PHASE-3.md).
INSERT IGNORE INTO permissions (code, name) VALUES ('cafe.manage', 'Address, phone and social links');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT id, 'cafe.manage' FROM roles WHERE code = 'owner';

INSERT IGNORE INTO settings (name, value) VALUES
    ('cafe_facebook', ''),
    ('cafe_instagram', ''),
    ('cafe_tiktok', '');

INSERT IGNORE INTO settings (name, value)
    SELECT 'home_favourites', COALESCE(GROUP_CONCAT(id ORDER BY FIELD(name, 'Classic Spanish Latte', 'Caramel Macchiato', 'Strawberry Matcha', 'Classic Cinnamon Roll', 'Matcha Latte')), '')
    FROM products WHERE name IN ('Classic Spanish Latte', 'Caramel Macchiato', 'Strawberry Matcha', 'Classic Cinnamon Roll', 'Matcha Latte');

INSERT IGNORE INTO settings (name, value)
    SELECT 'home_take_home', COALESCE(GROUP_CONCAT(id ORDER BY FIELD(name, 'House Blend', 'Sunrise Arabica', 'Midnight Espresso', 'Breakfast Tea')), '')
    FROM products WHERE name IN ('House Blend', 'Sunrise Arabica', 'Midnight Espresso', 'Breakfast Tea');
