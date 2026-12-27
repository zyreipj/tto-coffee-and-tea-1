-- DineFlow Phase 8, Part C: news and emails (docs/modules/MESSAGES.md, "News" and "Emails"). News is written once: it can be
-- ended, but not changed. It is shown until the end of last_day. form_key makes sending the form twice publish it once.
-- emailed_at is when its emails were put on the list, which happens once.
CREATE TABLE IF NOT EXISTS news (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(60) NOT NULL,
    body VARCHAR(300) NOT NULL,
    last_day DATE NOT NULL,
    form_key CHAR(32) NOT NULL,
    published_at DATETIME NOT NULL,
    published_by INT UNSIGNED NULL,
    ended_at DATETIME NULL,
    emailed_at DATETIME NULL,
    UNIQUE KEY news_form_key_unique (form_key),
    KEY news_last_day (last_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The list of optional emails. It holds no address: that is read when the email is sent. event_key can be there once for each
-- customer, like "news:3" or "points_ending:2027-01-14", so nobody gets the same email twice. A row goes from "waiting" to
-- "sending" before the mail server is called, and is never sent again after that, unless the server clearly didn't take it.
-- unknown: the connection broke halfway. dropped: not sent, because the customer stopped it, the news ended or it was too late.
-- When an account is deleted its waiting emails go too. The others stay for the totals, without the customer.
CREATE TABLE IF NOT EXISTS email_deliveries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NULL,
    kind ENUM('news', 'reminder') NOT NULL,
    news_id INT UNSIGNED NULL,
    event_key VARCHAR(80) NOT NULL,
    last_day DATE NOT NULL,
    state ENUM('waiting', 'sending', 'sent', 'failed', 'unknown', 'dropped') NOT NULL DEFAULT 'waiting',
    tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    changed_at DATETIME NOT NULL,
    UNIQUE KEY email_deliveries_event_unique (customer_id, event_key),
    KEY email_deliveries_waiting (state, kind, last_day),
    KEY email_deliveries_news (news_id, state, tries),
    KEY email_deliveries_changed_at (changed_at),
    CONSTRAINT email_deliveries_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT email_deliveries_news_fk FOREIGN KEY (news_id) REFERENCES news (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every change of a customer's choice: when, on which page, and the words that were next to the box or button. Nothing is made
-- up for answers from before this phase; those keep their date in customers.marketing_changed_at. Deleted with the account.
CREATE TABLE IF NOT EXISTS consent_changes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    choice VARCHAR(20) NOT NULL,
    is_on TINYINT(1) NOT NULL,
    place ENUM('registering', 'messages_page', 'stop_link') NOT NULL,
    wording VARCHAR(400) NOT NULL,
    changed_at DATETIME NOT NULL,
    KEY consent_changes_customer (customer_id, id),
    CONSTRAINT consent_changes_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Two more choices, off until the customer ticks them. "News by email" stays marketing_opt_in, with today's answers.
ALTER TABLE customers ADD COLUMN IF NOT EXISTS news_in_account TINYINT(1) NOT NULL DEFAULT 0 AFTER points_messages;

ALTER TABLE customers ADD COLUMN IF NOT EXISTS reminder_emails TINYINT(1) NOT NULL DEFAULT 0 AFTER news_in_account;

-- The code in this customer's links to stop emails. Made with the first optional email.
ALTER TABLE customers ADD COLUMN IF NOT EXISTS stop_code CHAR(32) NULL AFTER reminder_emails;

ALTER TABLE customers ADD UNIQUE KEY IF NOT EXISTS customers_stop_code_unique (stop_code);

-- Optional emails for the whole café: off until the owner switches them on (approved 25 Dec 2026).
INSERT IGNORE INTO settings (name, value) VALUES ('optional_emails', '0');

-- A demo default (docs/phases/PHASE-8.md, question 6): only the owner, because a sent email can't be taken back.
INSERT IGNORE INTO permissions (code, name) VALUES ('news.manage', 'News and emails');

INSERT IGNORE INTO role_permissions (role_id, permission_code)
    SELECT id, 'news.manage' FROM roles WHERE code = 'owner';
