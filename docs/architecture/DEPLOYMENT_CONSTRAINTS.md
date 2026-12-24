# Deployment constraints (DineFlow)

24 Dec 2026. "Verified" was read from the Hostinger API or the live site that day, read-only. No secret values are recorded here.

## Verified

| Item | Finding |
|---|---|
| Plan | Hostinger Business, active, one order. **Shared** with CONSTNTDEV's own apps and other sites |
| Live site | `tto-coffee-and-tea-1.dev.constntdev.com`, a subdomain folder of the `dev.constntdev.com` site |
| Neighbours | Another project now uses the same hub. PHP version and settings are shared, so changes affect both |
| PHP | 8.3.38; versions 7.3 to 8.5 available. 512 MB memory and 300 s run time by default |
| Extensions on | pdo_mysql, gd, imagick, intl, mbstring, fileinfo, bcmath, opcache, zip, curl, openssl |
| Off | `exec`, `shell_exec`, `proc_open`, `system`, `popen`; Swoole and APCu extensions |
| Databases | 3 GB limit each. Live T'TO database uses 2 MB |
| Unused database | `u786398934_ttoprod` (1 MB, not assigned to a site) remains from the cancelled production launch. Contents not inspected |
| Cron | Works on this account; another project runs a PHP script by cron |
| Node.js | Used by two other sites on the account, so available, but not needed |
| HTTPS | Active, with HTTP redirected. Certificate shown as lasting to 10 Feb 2027 |
| CDN | On. App pages are not cached; static files may be, for up to 7 days |
| Search | noindex, and robots.txt blocks everything |

## Constraints for the design

1. **No WebSocket server or queue worker.** Shared PHP hosting offers no dependable long-running process. Use polling and cron.
2. **Never use whole-site deploy on the hub.** It would overwrite every project under `dev.constntdev.com`.
3. **Secrets stay outside `public_html`.** `Config.php` has the path `private/tto-coffee-and-tea-1/config.php` written in, so a second environment needs that path made adjustable, or a separate website with the same private folder name.
4. **One subdomain level** per website through the API, which is why the hub exists.
5. **`.json` files are blocked** by `.htaccess`. Routes ending in `.json` still work.

## Deployment method: needs a decision

The documented upload API was reported unavailable on 20 Nov, and the last release was uploaded by hand as a zip.

| Option | For | Against |
|---|---|---|
| **SSH + rsync** (preferred if enabled) | Repeatable; also runs migrations and backups | The Owner must enable SSH |
| Hostinger Git deploy | Pulls a branch; offered by the API | Deploys the repository root, but the app is in `public/`; needs a deploy key and a layout check |
| Zip through File Manager | Works today | Manual and easy to misplace; no migration step |

Migrations have the same gap: earlier ones ran through a one-time setup page, and the latest by hand in phpMyAdmin.

## Recommended environments

| Environment | Use | State |
|---|---|---|
| Local | Development and tests | Ready |
| New DineFlow staging address, own database | Phases 1 to 11 | **To be created with the Owner's approval**; no purchase expected |
| Current live site | Published case study | Leave unchanged |

## Open verification items

| # | Item | How to settle it |
|---|---|---|
| V1 | Is SSH enabled? | hPanel |
| V2 | Backup frequency, retention and coverage. Existing notes say `public_html` and databases only | hPanel, then a restore rehearsal |
| V3 | Is migration 0007 recorded on the live database? | phpMyAdmin, read-only |
| V4 | Does PHP receive the visitor's IP or the CDN's? Limits depend on it | Small check on the new staging site |
| V5 | CPU, process and database connection limits | hPanel resource page |
| V6 | Does the certificate renew by itself before 10 Feb 2027? | hPanel, January |
| V7 | Exact MariaDB version now | phpMyAdmin |
| V8 | Is outgoing mail reliable enough for customer accounts? | Test on staging |

Reading a single server file through the API was refused by a bot check, and was not retried. Sizes were compared instead.
