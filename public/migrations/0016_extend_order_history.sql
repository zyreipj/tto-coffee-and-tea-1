-- DineFlow Phase 4: each status change also says who made it (team, customer or system) and from
-- which screen. Empty means the earlier code wrote the row, so it isn't known.
ALTER TABLE order_status_history
    ADD COLUMN IF NOT EXISTS actor_type ENUM('team', 'customer', 'system') NULL AFTER changed_by,
    ADD COLUMN IF NOT EXISTS source VARCHAR(20) NULL AFTER actor_type;

-- Until now every order came from the website, and every later change from the orders screen.
UPDATE order_status_history SET actor_type = 'customer', source = 'website'
    WHERE from_status IS NULL AND changed_by IS NULL AND actor_type IS NULL;

UPDATE order_status_history SET actor_type = 'team', source = 'orders_screen'
    WHERE from_status IS NOT NULL AND changed_by IS NOT NULL AND actor_type IS NULL;
