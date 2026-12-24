-- DineFlow Phase 3: a menu group can be hidden and can have a short text of its own.
-- Additive: the earlier code ignores both columns, so with it a hidden group shows again.
ALTER TABLE categories ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE categories ADD COLUMN IF NOT EXISTS intro VARCHAR(200) NOT NULL DEFAULT '';

UPDATE categories SET intro = 'One size. Hot or iced at the same price.' WHERE slug = 'drinks' AND intro = '';
