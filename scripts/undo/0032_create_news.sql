-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Lost: the news, the list of emails (so waiting emails are never sent), the saved changes of choices, and who chose news in the
-- account or reminder emails. Who wants news by email stays. Upgrading again starts with emails switched off. The activity
-- records stay.
DELETE FROM notifications WHERE kind = 'news';

DROP TABLE IF EXISTS email_deliveries, consent_changes, news;

ALTER TABLE customers DROP KEY IF EXISTS customers_stop_code_unique;

ALTER TABLE customers DROP COLUMN IF EXISTS stop_code, DROP COLUMN IF EXISTS reminder_emails, DROP COLUMN IF EXISTS news_in_account;

DELETE FROM settings WHERE name = 'optional_emails';

DELETE FROM permissions WHERE code = 'news.manage';

DELETE FROM schema_migrations WHERE version = '0032_create_news.sql';
