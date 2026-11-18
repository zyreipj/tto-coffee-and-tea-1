# Architecture: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

How the project is put together, and the environment it runs in.

## Target environment

- **[Confirmed / Approved]** Kind of project: PHP site
- **[Confirmed / Approved]** Hosted on: Hostinger Business web hosting (CONSTNTDEV's account) (CONSTNTDEV hosting)
- **[Confirmed / Approved]** Needs: **PHP 8.3** (the draft said 8.2 or newer; the approved architecture is PHP 8.3, and the staging hub runs PHP 8.3.36). Extensions available: pdo, pdo_mysql, mysqlnd, gd, imagick, fileinfo, intl, mbstring, opcache, zip. `exec`, `shell_exec` and `proc_open` are disabled.
- **[Confirmed / Approved]** Needs: MySQL or MariaDB database: **MariaDB 11.8** (11.8.9 verified on the server), `utf8mb4` / `utf8mb4_unicode_ci`, connection to `127.0.0.1:3306` from the app.
- **[Confirmed / Approved]** Needs: SSL (certificate active on staging, HTTP→HTTPS redirect on).
- **[Not Applicable]** Needs: Email sending. Nothing in the approved scope sends email: customers give only name and phone, and order status is shown on the order page. See P6.

Build and test to this environment, with the same versions locally and on staging.

Source: `docs/ENVIRONMENT.md`, approved by the Owner on 13 Nov 2026 ("Approve PHP + MariaDB"). PostgreSQL is not used (project rule).

### What discovery recorded about the hosting

- **[Confirmed / Approved]** Hosting

> No website and no domain. Only a Facebook page, used for the menu and announcements. Doesn't know about hosting and wants CONSTNTDEV's advice.

## Technology and development notes

- **[Confirmed / Approved]** Server-rendered PHP 8.3 pages with a small amount of plain JavaScript; **no framework and no build step**. Composer only locally and only if a small, well-known library is really needed, with `vendor/` deployed with the code (no shell on the server).
- **[Confirmed / Approved]** PDO with prepared statements for every query. Version-controlled SQL migration files run by a small PHP migration script.
- **[Confirmed / Approved]** The menu lives in the database (categories, products, hot/iced options, extras, availability) and is managed in the owner screens; pages never hardcode menu text or prices.
- **[Confirmed / Approved]** Lower-case snake_case table and column names (the server's MariaDB is case-sensitive for table names).
- **[Confirmed / Approved]** The staff order screen and the customer order page refresh by **polling** a small JSON endpoint every few seconds (no websockets on shared hosting).
- **[Confirmed / Approved]** Sessions: Secure, HttpOnly, SameSite=Lax cookies set by the app (the server default is HttpOnly off). CSRF token on every form. Passwords with `password_hash`. Login rate limit.
- **[Confirmed / Approved]** Times and day boundaries in the café's time zone, **Asia/Manila**.
- **[Confirmed / Approved]** Uploads (menu photos): images only, type checked with `fileinfo`, resized with GD or Imagick, stored inside the site folder so Hostinger backups cover them.
- **[Confirmed / Approved]** The front end reuses the approved design system: `design/pages/tto.css` and `design/pages/tto.js` become the site's stylesheet and script, and the page markup follows `design/pages/*.html`.
- Sources for the bullets above: `docs/ENVIRONMENT.md` §3 (approved) and the instructions on the approved ordering tasks in CONSTNTDEV (`docs/ordering-tasks.json`).

## Addresses

- **[Confirmed / Approved]** Repository: https://github.com/zyreipj/tto-coffee-and-tea-1
- **[Confirmed / Approved]** Staging: https://tto-coffee-and-tea-1.dev.constntdev.com (a subdomain of the `dev.constntdev.com` hub website; folder `/home/u786398934/domains/dev.constntdev.com/public_html/tto-coffee-and-tea-1`; robots.txt Disallow all; noindex). The design review copy lives at `/design/` and is removed or kept out of the app's routes when the app is deployed.
- **[Confirmed / Approved]** Staging database: `u786398934_ttostg` (user `u786398934_ttostg`), created by the Owner; the password is only on the server.
- **[Confirmed / Approved]** Live: https://ttocoffeeandtea.constntdev.com (Owner, 19 Nov 2026): its own website on CONSTNTDEV's Hostinger Business plan, folder `/home/u786398934/domains/ttocoffeeandtea.constntdev.com/public_html`, config in `domains/ttocoffeeandtea.constntdev.com/private/tto-coffee-and-tea-1/config.php`. Kept out of search (noindex everywhere; `SEARCH_INDEXING` off).

## Major parts

- **[Confirmed / Approved]** **P1. Code layout** (approved by the Owner as Project Lead, 13 Nov 2026). One repository with:
  - `public/`: everything that is deployed to the site folder. `index.php` (front controller and router), `.htaccess` (rewrite to `index.php`, deny `app/`, `migrations/` and dotfiles, security headers), `assets/` (CSS, JS, fonts, icons, images) and `uploads/menu/` (owner-uploaded photos; PHP execution disabled there by its own `.htaccess`).
  - `public/app/`: PHP code that must never be served directly (controllers, views, models, helpers), protected by `.htaccess` (`Require all denied`) and by a guard at the top of each file.
  - `public/migrations/`: numbered SQL files plus the migration runner, also denied by `.htaccess`.
  - `tests/`: PHP test scripts run locally (no server access needed).
  - Reason: Hostinger's file upload API can only write inside `public_html`, and the staging site's document root is its own folder there, so app code sits beside the web root but is denied to visitors. The database password is the exception: it stays **outside** `public_html` (next bullet).
- **[Confirmed / Approved]** Configuration: `/home/u786398934/domains/dev.constntdev.com/private/tto-coffee-and-tea-1/config.php`, outside `public_html`, written by the Owner, never in the repository. The app reads its path from a constant with a safe fallback to a local `.env`-style file for development (`.env` is git-ignored; only `.env.example` is committed).
- **[Confirmed / Approved]** **P2. Request flow** (approved by the Owner as Project Lead, 13 Nov 2026). `public/index.php` → small router (method + path) → controller → view template (plain PHP with output escaping by default). JSON endpoints for the polling screens and the cart return `application/json` and the same security checks as pages.

How the parts connect:

```
Customer phone/browser ──HTTPS──> public/index.php ──> app/ (router, controllers, views)
                                        │                     │
Staff/owner phone or tablet ──HTTPS──┘                     PDO
   (polls /staff/orders.json every few s)                     │
                                                   MariaDB u786398934_ttostg
                                                   (menu, orders, users, settings)
Owner photo uploads ──> public/uploads/menu/ (images only, resized)
Config with DB password ──> private/tto-coffee-and-tea-1/config.php (outside public_html)
```
