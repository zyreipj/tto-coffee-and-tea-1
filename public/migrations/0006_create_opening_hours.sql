-- Opening hours per day (docs/DATABASE.md, P3). Weekday 1 = Monday ... 7 = Sunday (ISO-8601).
-- Times are Manila time (Asia/Manila). Online ordering stops `last_order_minutes_before_close` before closing.
CREATE TABLE IF NOT EXISTS opening_hours (
    weekday TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    opens_at TIME NOT NULL,
    closes_at TIME NOT NULL,
    is_open TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL,
    CONSTRAINT chk_opening_hours_weekday CHECK (weekday BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The sample hours agreed for this demonstration project: Monday to Sunday, 7:00 AM to 9:00 PM.
INSERT IGNORE INTO opening_hours (weekday, opens_at, closes_at, is_open) VALUES
    (1, '07:00:00', '21:00:00', 1),
    (2, '07:00:00', '21:00:00', 1),
    (3, '07:00:00', '21:00:00', 1),
    (4, '07:00:00', '21:00:00', 1),
    (5, '07:00:00', '21:00:00', 1),
    (6, '07:00:00', '21:00:00', 1),
    (7, '07:00:00', '21:00:00', 1);
