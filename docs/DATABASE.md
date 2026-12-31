# Database: T'TO Coffee and Tea website with pickup ordering

> **DineFlow, from 24 Dec 2026:** migrations 0008 to 0012 add branches, roles, devices, activity records and customers. See [phases/PHASE-2.md](phases/PHASE-2.md). To go back, use `scripts/undo/`, newest first, after a backup. Backups, restoring and upgrading, step by step: [BACKUP.md](BACKUP.md).

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

The data the project stores, and the rules around it.

## Data to store

- **[Confirmed / Approved]** What is stored (from the approved ordering tasks): team users with a role (owner or staff); menu categories, products, hot/iced options and extras (oat milk, extra shot); opening hours per day and the "ordering paused" switch; orders with their items, chosen options and extras, totals, pickup time, customer name and phone, optional note, an unguessable public token for the order page, and a status history recording time and staff member. Order numbers look like **TTO-0001**.
- **[Confirmed / Approved]** The 25 approved items, descriptions, prices, groups and hot/iced rules are seeded exactly as supplied (`design/menu.json`, from Email 04 and the information pack): no price changes. Extras: oat milk +₱30, extra shot +₱40, for coffee and matcha drinks.
- **[Confirmed / Approved]** **P3. Tables** (approved by the Owner as Project Lead, 13 Nov 2026). (MariaDB 11.8, InnoDB, `utf8mb4_unicode_ci`, money stored as whole pesos in `INT UNSIGNED` because every approved price is a whole peso):

| Table | Key columns | Notes |
|---|---|---|
| `users` | id, name, email (unique), password_hash, role ENUM('owner','staff'), is_active, created_at, last_login_at | Owner adds and disables staff |
| `login_attempts` | id, email, ip, attempted_at, succeeded | For the login rate limit |
| `password_resets` | id, email, ip, user_id, token_hash, created_at, expires_at, used_at | The owner's reset requests (migration 0007, change request 19 Nov 2026): the limits, and a SHA-256 hash of the emailed token, never the token. Rows older than a day are removed |
| `categories` | id, slug, name, note, sort_order | drinks, beans ("250 g bags"), tea ("10 tea bags"), pastries |
| `products` | id, category_id, name, description, price, photo_path, photo_crop ENUM('center','bottom'), allows_hot, allows_iced, allows_blended, is_active (shown on the menu), is_sold_out, sort_order, updated_at | Cold brew iced only; frappe blended only |
| `extras` | id, name, price, is_active | Oat milk 30, Extra shot 40 |
| `product_extras` | product_id, extra_id | Which drinks allow which extras |
| `opening_hours` | weekday (1–7), opens_at, closes_at, is_open | Sample hours Mon–Sun 7:00–21:00 |
| `settings` | name, value, updated_at, updated_by | `ordering_paused`, `last_order_minutes_before_close` (30), `min_lead_minutes` (15), café details (sample address, phone) |
| `orders` | id, order_number (unique, TTO-0001…), public_token (32+ random bytes, hex, unique), status ENUM('new','preparing','ready','picked_up','cancelled'), customer_name, customer_phone, note, pickup_at, total, idempotency_key (unique), created_at, cancelled_reason, personal_data_removed_at | |
| `order_items` | id, order_id, product_id, product_name, unit_price, temperature ENUM('hot','iced','blended') NULL, quantity, note, line_total | Name and price copied at order time so later menu edits don't change past orders |
| `order_item_extras` | order_item_id, extra_id, extra_name, extra_price | Copied at order time |
| `order_status_history` | id, order_id, from_status, to_status, changed_by (user id), changed_at, reason | Every status change |
| `schema_migrations` | version, applied_at | Migration runner |

- **[Confirmed / Approved]** **P4. Keeping customer details** (approved by the Owner as Project Lead, 13 Nov 2026). Customer name, phone and notes are removed from an order 30 days after it's picked up or cancelled (set to "Removed", `personal_data_removed_at` filled); order numbers, items and totals stay for the daily summary. Done by a small cleanup that runs when a team member signs in (no cron needed).

## Who can see and change what

- **[Confirmed / Approved]** Customers: no account. They can read the public menu and their own order through the unguessable link only. They never see other orders or team screens.
- **[Confirmed / Approved]** Staff: read new and active orders (items, options, extras, note, pickup time, name, phone); change order status (new → preparing → ready → picked up, or cancel with a reason); mark items sold out and back; pause and resume ordering. Staff can't change prices, menu items, opening hours or team accounts, checked on the server.
- **[Confirmed / Approved]** Owner: everything staff can do, plus the menu editor (items, descriptions, prices, photos, hot/iced, extras, show/hide), opening hours, the daily summary and team accounts.

## Changes to the database

Every change to the database is a migration, tested on a copy before it's applied.

- **[Confirmed / Approved]** Migrations are numbered SQL files in the repository, applied in order by the migration runner and recorded in `schema_migrations`. Before applying one on staging or production, back up the database (Hostinger backup or an export).
