-- Café-wide settings (docs/DATABASE.md, P3). Values are text; the app casts them.
CREATE TABLE IF NOT EXISTS settings (
    name VARCHAR(64) NOT NULL PRIMARY KEY,
    value TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample café details agreed for this demonstration project (labelled "Sample" on the site).
INSERT IGNORE INTO settings (name, value) VALUES
    ('cafe_address', 'Sample St., Brgy. Sample, Santa Rosa, Laguna'),
    ('cafe_phone', '(sample) 0000 000 0000'),
    ('cafe_details_are_samples', '1'),
    ('ordering_paused', '0'),
    ('last_order_minutes_before_close', '30'),
    ('min_lead_minutes', '15');
