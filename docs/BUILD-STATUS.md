# Build status: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

Kept up to date by the developer as work is done.

## Done

- **Build the foundation** (15 Nov 2026, commits 06d9c19 and fe354e9, staging deploy tag `staging-20261115-2109`; approved 15 Nov 2026, 9:20 PM):
  - PHP 8.3 front controller (`public/index.php`), router, responses, plain-PHP views with escaping by default.
  - Config loading: `config.php` outside `public_html` on the server, or the git-ignored `.env` locally. With no config the app runs as non-production (noindex).
  - Security headers on every response: CSP with no `unsafe-inline` (the one inline script is allowed by its hash), nosniff, Referrer-Policy, X-Frame-Options and `frame-ancestors 'none'`, Permissions-Policy, HSTS, and X-Robots-Tag noindex outside production. `.htaccess` blocks `app/`, `migrations/` and dotfiles.
  - Shared layout from the approved designs: header with nav, open/closed chip, Order button and phone menu; footer; skip link. The approved `tto.css` and `tto.js` are unchanged. Build-only additions are in `site.css` and `site.js`.
  - Self-hosted Fraunces and Source Sans 3 (OFL, Latin and Latin Extended for ₱). Web copies of the approved photos and logos (P9).
  - Home hero, approved 404 page, error page.
  - Migration runner and migration 0001 (`settings` with the sample café details). The runner is now `php scripts/migrate.php` (see Known limitations).
  - Tests (`php tests/run.php`); local server (`scripts/local-server.php`, `.claude/launch.json` "tto-local").

- **Build staff and owner accounts and permissions** (commits f51b97d, 88aa975, 13b79ee; staging tag `staging-20261115-2137`): sign-in for owner and staff, CSRF on every POST, roles checked on the server, login rate limit, owner manages staff (`/admin/team`). Command-line tools: `scripts/create-user.php`, `scripts/migrate.php`. One-time setup page `/team/setup` (Owner decision 15 Nov 2026; not in the P5 route list, so add it at the next package review), live only while `config.php` has SETUP_KEY. Live on staging (setup run 16 Nov; SETUP_KEY removed). Approved 16 Nov 2026, 11:08 PM.

- **Build the menu data and the owner's menu editor** (commit 85583c2; staging tag `staging-20261116-2312`; approved 16 Nov 2026, 11:29 PM): menu tables plus a seed of the 25 approved items generated from `design/menu.json` (`scripts/build-menu-seed.py`); public `/menu` read from the database; owner-only `/admin/menu` (edit, add, hide, sold out, photo upload checked by content and resized to 900 px into `public/uploads/menu/`). Staging has a hidden test item "Upload test (hidden)" (#26).

- **Build pickup ordering** (commit 9fb5008; staging tag `staging-20261116-2337`; approved 17 Nov 2026):
  - Cart in the session that stores only choices; names and prices always come from the database.
  - Hot/iced/blended and extras are checked against the menu. Sold-out and hidden items are refused, and an item sold out after adding blocks checkout.
  - Checkout takes name, Philippine mobile number, a 15-minute pickup slot (from now + 15 min until 8:30 PM) and a note. No online payment: pay at pickup.
  - Orders are numbered TTO-0001 and up, with a private order page link (64-character token). A double submit makes one order (idempotency key). The limits are 20 per line, 30 lines, and 5 orders per address in 10 minutes (P7).
  - Migration 0005 adds `orders`, `order_items`, `order_item_extras`, `order_status_history` and `order_attempts`. It is applied on staging.
  - `APP_FAKE_NOW` (local only) lets the flow be tried at any hour.
  - Removing customer details after 30 days (P4) was added by "Build the daily orders and sales summary".

- **Build opening hours and the pause-ordering switch** (commit eef804b; staging tag `staging-20261117-0027`; migration 0006 applied on staging; approved 17 Nov 2026):
  - Migration 0006 adds `opening_hours` (weekday 1 to 7, opens, closes, open), seeded with the sample hours. `ordering_paused` and the 30-minute last order already existed in `settings`.
  - `Tto\Cafe\Ordering::state()` and `isOrderingOpen()` decide open, paused or closed in Manila time. They're used by the header chip, the menu (Add buttons off, notice saying when ordering reopens), the order page, and on the server by adding to the order and by checkout.
  - The owner edits the hours at `/admin/hours` (new Opening hours tab); it refuses closing before opening or open for less than an hour. Staff and the owner pause and resume with one switch on `/staff` (POST `/staff/ordering`). Both record who made the change.
  - Pickup times come from the day's hours.
  - The pause stays on until someone turns it off.

- **Build the staff order screen** (commit 8765030; staging tag `staging-20261117-2021`; approved 17 Nov 2026):
  - `/staff` shows New, Being prepared and Ready for pickup. Each order shows items with options, extras and notes, the order note, pickup time, name, phone (tap to call), the total to pay, and who moved it last and when.
  - It polls `/staff/orders.json` every 5 s while the tab is visible. A change cursor means the board is sent only when something changed, and more than one poll a second is refused (P7).
  - New orders get the "Just in" slide-in and glow, a screen-reader announcement, the count in the tab title, and an optional sound that staff turn on with one tap.
  - `POST /staff/orders/{id}/status` allows only new → preparing → ready → picked up, or cancel with a reason, and only from the status the screen showed, so two devices can't move an order twice. Each change is recorded with time and staff member.
  - The sold-out list (`POST /staff/products/{id}/sold-out`) and the pause switch are on the same screen. Actions work without reloading, and also as plain forms.
  - Staging has two test orders: TTO-0001 (picked up) and TTO-0002 (cancelled).
  - The P4 cleanup was added by "Build the daily orders and sales summary".

- **Build the customer order status page** (commit aa9a475; staging tag `staging-20261117-2038`; approved 17 Nov 2026):
  - `GET /order/{token}/status.json` returns only `{status, updated_at}`, refuses more than one check a second per session, and never starts a session.
  - The order page checks every 10 s while visible, swaps in the new status and announces it, then stops at picked up or cancelled. The page is sent with `Cache-Control: no-store, private`.
  - Picked-up and cancelled states (with the staff's reason) were added. The café phone now comes from `settings`.
  - The page shows the first name only: no surname, phone, café note or staff names. It also works without a name after the P4 removal.

- **Build the daily orders and sales summary** (commit b3ec0f7; staging tag `staging-20261117-2051`; approved 17 Nov 2026):
  - Owner-only `/admin/summary?day=YYYY-MM-DD` (default today; Manila midnight to midnight) has its own Daily summary tab.
  - It shows sales from picked-up orders, orders placed (excluding cancelled), average order, cancelled orders with reasons, still-open orders and the top 8 items, all computed from stored orders.
  - Previous day, next day and today links; a future or invalid date shows today.
  - **P4 is now built:** customer name, phone, order note and item notes are removed 30 days after pickup or cancellation, when a team member signs in (`Orders::removeOldCustomerDetails()`).

- **Build the pages** (commit 5804a27; staging tag `staging-20261117-2108`; approved 17 Nov 2026):
  - Full Home, plus `/about` and `/visit` from the approved designs, with the approved text.
  - `Tto\Cafe\Details` gives the address, phone and hours from `settings` and the owner's opening hours to Home, Visit us and the footer.
  - The featured items on Home come from the menu database and use the shared Add button partial (`partials/add-button.php`), the same one the menu uses.
  - The map is town level with an "Open in Maps" link, as approved.

- **Build the form and the search basics** (commit 30075d0; staging tag `staging-20261117-2127`; approved 17 Nov 2026):
  - **Search basics:** each public page has its own title, description, canonical URL and Open Graph / Twitter card tags. The sharing image is 1200 × 630 (`assets/img/share/tto-share.jpg`).
  - `absolute_url()` builds addresses from `APP_URL`.
  - Order links, error pages and team screens are noindex even in production.
  - `/sitemap.xml` lists the five public pages. The production `robots.txt` disallows order, cart and team paths and names the sitemap; staging still blocks everything.
  - **No contact form** (Owner decision, 17 Nov 2026): it isn't in the signed site map and P6 says no email; the form criteria are marked not applicable on the task.
  - **For launch:** set `APP_URL` to the live address in the production `config.php`.

- **Security review** (commit 7dd7d1c; staging tag `staging-20261117-2146`; approved 18 Nov 2026): the checklist in `docs/SECURITY.md` was gone through item by item; report in `evidence/security/README.md`.
  - **Fixed:** the PHP version header is removed; a new password set by the owner now ends the staff member's existing sessions (password fingerprint in the session).
  - Security tests now run across all routes: CSRF on all 16 POST routes, role checks on all 16 team routes, sessions ending, and no secrets tracked.
  - Hostinger's `/default.php` placeholder was deleted from staging with the Owner's approval (18 Nov 2026). ConstntDev Security tab: review 1 completed (16 passed, 3 findings, all fixed).
  - **Known limitations:** `/design/` stays off production; a static `robots.txt` in the staging folder must not reach production; HSTS to set for the live domain; pre-launch items listed in the report.

Before the build (Planning and Design, for reference):

- Staging site and database created; robots.txt Disallow all; placeholder page.
- Approved page designs (`design/`), screenshots (`evidence/designs/`) and a design review copy on staging at `/design/`.

## In progress

- **Final website (Owner decision, 19 Nov 2026):** the current site, https://tto-coffee-and-tea-1.dev.constntdev.com (code `fd8e6f0`), is the final website for the case study. There's no separate production launch. Launch tasks closed; Handover closed with short real versions (client guide, technical notes, handover marked not applicable). All 32 tasks done (Final confirmation approved by the client, 19 Nov). Project completed in ConstntDev on 19 Nov 2026; the unused ttocoffeeandtea.constntdev.com website was removed.

- **Pre-launch security check** (approved 19 Nov 2026):
  - Run 1 on the client-approved release `4977b91` scored 4 of 5. Rate limits failed.
  - The fix, approved by the Owner: 10 requests a second per visitor address on the cart and order status routes (`RateLimit.php`, staging tag `staging-20261119-0117`).
  - Run 2 on `e583989` scored 5 of 5.
- **Client review on staging:** approved by the client (Mika's sign-off, 19 Nov). Quality and client review is complete.

- **Test ordering end to end** (on staging; approved 19 Nov 2026): test record in `evidence/ordering-e2e/README.md`.
  - 31 recorded cases, all passing:
    - **Customer:** closed and paused ordering, menu, options, server-side totals, form errors, sending twice, sold out, the status page.
    - **Staff:** the status flow and cancelling.
    - **Owner:** menu, price and hours edits.
    - **Daily summary and permissions.**
  - Orders placed by hand at phone size (TTO-0007) and computer size (TTO-0008).
  - **Fixed:** after a refused checkout, the cursor now goes after the kept text in the field (`site.js`, deployed to staging and re-tested).

## Done in Quality and client review

- **Test the site** (release `staging-20261118-1330`, commit 1fc01f6; approved 18 Nov 2026): report in `evidence/testing/README.md`.
  - **Checked:** a link crawl (159 links and files, all OK); a real order on staging at phone size, start to finish; earlier criteria rechecked; Chrome and Edge at 375, 768 and 1280 px (no sideways scroll); Lighthouse accessibility 100 on every page; keyboard sweeps with the skip link first and visible focus everywhere; Lighthouse performance 80–99.
  - **Fixed:** smaller image copies for phones (thumbnails, hero, section photos, badge, favicon); footer heading order; focus outline on the time and date pickers; checkout errors brought into view.
  - ConstntDev Testing tab: test run 1 against the recorded staging release.

## Known limitations

- **Deviation from P1 (where the migration runner lives):** `public/migrations/run.php` was removed by the AVG antivirus on this PC after it ran, and AVG then blocked recreating that file. The command-line runner is `scripts/migrate.php` instead. The SQL files stay in `public/migrations/`, as approved. The runner is command-line only either way (staging has no shell).
- **Fixed on 15 Nov:** `.gitignore`'s `config.php` rule also matched `public/app/src/Config.php` (git on Windows ignores case), so the first foundation commits were missing that class. Staging was unaffected because files are uploaded from the working folder. The rule now matches only the lower-case server config files.

- The header chip now uses the owner's hours from the database (sample hours Mon–Sun 7:00 AM to 9:00 PM until the owner changes them).
- The database isn't used yet. The local database (`scripts/setup-local-db.ps1`, run by the Owner) and the staging `config.php` (written by the Owner) are needed before "Build staff and owner accounts and permissions". The migration test is skipped until the local test database exists.
- Hostinger's placeholder `default.php` is still in the staging folder. `index.php` takes precedence, and nothing in the folder was deleted.
