-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Removes the social links and home page picks. The address and phone stay as last saved.
DELETE FROM settings WHERE name IN ('cafe_facebook', 'cafe_instagram', 'cafe_tiktok', 'home_favourites', 'home_take_home');

DELETE FROM permissions WHERE code = 'cafe.manage';

DELETE FROM schema_migrations WHERE version = '0015_add_cafe_details.sql';
