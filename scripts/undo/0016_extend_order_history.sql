-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Statuses, times, team members and reasons stay. Who else made a change, and from where, is lost.
ALTER TABLE order_status_history
    DROP COLUMN IF EXISTS source,
    DROP COLUMN IF EXISTS actor_type;

DELETE FROM schema_migrations WHERE version = '0016_extend_order_history.sql';
