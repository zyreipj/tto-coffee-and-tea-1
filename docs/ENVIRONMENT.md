# T'TO Coffee and Tea — Environment & Architecture Assessment

Status: **APPROVED** by the ConstntDev Owner in chat, 2026-11-13 ("Approve PHP + MariaDB"). Hostinger site and database not yet created.
No secrets in this file. Facts marked *Verified* were read from the Hostinger API or the ConstntDev repo on 2026-11-13.

## 1. What the existing Hostinger account offers (Verified)

| Item | Finding |
|---|---|
| Plan | One active order, `hostinger_business` (account `u786398934`), shared with the ConstntDev apps and church sites |
| Websites | 8 today: constntdev.com (main), app. and staging.constntdev.com (Node.js), 5 church sites (WordPress/other) |
| PHP | 7.3–8.5 supported per site (constntdev.com runs 8.1). Enabled: `pdo`, `nd_pdo_mysql`, `mysqlnd`, `gd`, `imagick`, `fileinfo`, `intl`, `mbstring`, `opcache`, `zip`. `exec`/`shell_exec`/`proc_open` disabled. memory_limit up to 2048M; max_execution_time up to 360s |
| Node.js | Supported: two Next.js apps already run here (Node 22, built on Hostinger from GitHub) |
| Database | MariaDB **11.8.9** (Verified on staging). 15 databases exist, each capped at **3 GB**. App connects to `127.0.0.1:3306`; the `srv593.hstgr.io` host is for outside access only |
| Cron | Available (account cron list readable; none set) |
| SSH | Available when the Owner enables it in hPanel (used before for backups) |
| SSL | Hostinger certificate issued per site (staging/app have it) |
| DNS | constntdev.com uses Hostinger nameservers (`ns1/ns2.dns-parking.com`). Creating a site as its own website adds only its own records (as happened for `staging.`) |
| Backups | Hostinger backups cover `public_html` and databases; folders outside `public_html` are not included (ConstntDev DEPLOYMENT notes) |
| Mail | Hostinger mail on constntdev.com (SMTP available to apps) |

**Staging address (Owner decision 2026-11-13): `tto-coffee-and-tea-1.dev.constntdev.com`**, following ConstntDev's convention (project code in lower case + `.dev.constntdev.com`), replacing the brief's `ttocoffeeandtea.dev.staging.constntdev.com`. Not created yet. It can be created as its own website on this plan, the same way `staging.constntdev.com` was. That adds DNS records for this name only. **Not created yet — needs your go-ahead.**

## 2. Options considered

| | A. PHP 8.3 + MariaDB (recommended) | B. Next.js (Node) + MariaDB |
|---|---|---|
| Fits this plan | Yes, natively; no build server, no extra process | Yes, but a third long-running Node app on a shared plan |
| Deploy | `hosting_deploy` of a folder: complete when the call returns | GitHub build on Hostinger; build failures possible (Decisions 094/095) |
| Backups | Code and uploads inside `public_html` → covered by Hostinger backups | Build folder replaced each deploy; uploads must live outside → manual backup (as ConstntDev does) |
| Portability for the café | Runs on almost any cheap shared host if T'TO later moves | Needs Node hosting |
| Maintenance | Low: few dependencies | Higher: framework upgrades, build tooling |
| Fit for future DineFlow clients | Strong: deploys on client-owned basic hosting | Needs Node-capable plans |

Not used: PostgreSQL (prohibited), Redis, websockets, Docker, VPS, paid third-party services.

## 3. Recommendation

**PHP 8.3 + MariaDB 11.8, server-rendered pages with a small amount of plain JavaScript, no framework build step.**

- Composer used locally only for a few small, well-known libraries if needed; `vendor/` deployed with the code (no shell exec on the server).
- PDO with prepared statements; `utf8mb4` / `utf8mb4_unicode_ci`; version-controlled SQL migration files run by a small PHP migration script.
- Menu data lives in the database (categories, products, options, availability), managed in the owner screens, never hardcoded in pages.
- Staff order screen refreshes by polling every few seconds (no websockets on shared hosting). Fine for one café's volume.
- "Order ready": the customer gets an order page link with live status (new → preparing → ready). No SMS (third-party cost). Email notice only if the customer gives an email (optional).
- Sessions: secure, HttpOnly, SameSite=Lax cookies set by the app (the server default is HttpOnly Off, SameSite None). CSRF tokens on every form; password hashing with `password_hash`.
- Uploads (menu photos): images only, type checked with `fileinfo`, resized with GD/Imagick, stored under the site's own folder (covered by backups).
- Cron (optional): nightly cleanup of abandoned carts; the daily sales summary is computed on request, so no cron needed.

## 4. Staging deployment plan (after approval)

1. Create website `tto-coffee-and-tea-1.dev.constntdev.com` as its own site (own folder under `/home/u786398934/domains/`), PHP 8.3. Check the folder is **not** inside `constntdev.com/public_html`.
2. Create a separate database and user for it (assigned only to this site). The Owner sets or sees the password; Claude never stores it in the repo.
3. Config file with DB credentials **outside the web root** (e.g. one level above `public_html`), never committed.
4. SSL on; `noindex` on staging; deploy with `hosting_deploy` from the project's `public/` build folder.
5. Verify: HTTPS, DB connection, menu loads, test order end to end, then mark staging live.

## 5. Limits and compatibility notes

- Shared plan resources are shared with ConstntDev production: keep the app light (no heavy background jobs).
- Polling instead of push; status updates may take a few seconds to appear.
- No SMS or online payment in the first version (matches approved scope: pay at pickup).
- MariaDB on Windows (local dev) lower-cases table names; Hostinger is case-sensitive → use lower-case snake_case table names from the start.
- **No separate domain (Owner decision, 13 Nov 2026):** T'TO is a case study, so it stays on a CONSTNTDEV address, hosted by CONSTNTDEV as it is now. constntdev.com: registrar Hostinger, DNS controlled by CONSTNTDEV.

## 6. Cost

Uses the existing Business plan, its existing database allowance and the free SSL. **No new hosting plan, VPS, database service or subscription is needed.**

## 7. Environment variables / config keys (names only)

`DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`, `APP_ENV=staging`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM`, and `REFERRAL_KEY` once invitations are used (DineFlow Phase 8). News and reminder emails also need the `MAIL_*` values, and stay switched off until the owner turns them on at `/admin/news`. Stored in a server config file outside the web root.


## 8. Staging as built (2026-11-13)

| Item | Value |
|---|---|
| Hub website | `dev.constntdev.com` — its **own website** (addon), folder `/home/u786398934/domains/dev.constntdev.com/public_html`, PHP **8.3.36**, lifetime SSL (hssl) active, HTTPS redirect on, CDN on, `robots.txt` = Disallow all, Hostinger "Coming soon" placeholder (noindex) |
| T'TO staging | `https://tto-coffee-and-tea-1.dev.constntdev.com` — **subdomain of the hub**, folder `/home/u786398934/domains/dev.constntdev.com/public_html/tto-coffee-and-tea-1`, own Let's Encrypt-style certificate (CN = this name, valid to 10 Feb 2027), HTTP→HTTPS 301, `robots.txt` Disallow all (CDN may serve a cached 404 for a while), placeholder page noindex |
| Database | `u786398934_ttostg` / user `u786398934_ttostg` on the hub website — **created by the Owner in hPanel** (Owner keeps the password; Claude never sees it). Connect from the app on `127.0.0.1:3306`. |

**Why a hub:** Hostinger's website-creation API accepts at most one subdomain level, so `projectcode.dev.constntdev.com` (Decision 082) can't be its own website; it's a subdomain of the `dev.constntdev.com` website. Consequences: PHP version and PHP settings are shared by all project subdomains under the hub; each project keeps its own folder and its own database. Future client staging sites follow the same pattern.

**History:** a `dev` subdomain had first been created under `constntdev.com` in hPanel (folder inside `constntdev.com/public_html/dev`, PHP 8.1 EOL). With the Owner's approval it was removed (it held only Hostinger's `default.php`, which was left in place because nothing in `constntdev.com/public_html` is deleted) and `dev.constntdev.com` was recreated as its own website.

**Config file (planned):** `/home/u786398934/domains/dev.constntdev.com/private/tto-coffee-and-tea-1/config.php` — outside `public_html`, so it can't be downloaded. The Owner writes the DB password into it; it is never in the repository.

## 9. Hosting confirmation (2026-11-13)

Confirmed on the project's Hosting tab (CONSTNTDEV hosting, Hostinger Business, fits). No compatibility test (not client-owned hosting). Deployment: CONSTNTDEV deploys directly to its own Hostinger account — no client access. Nothing purchased, so no purchase/renewal term is recorded yet.
