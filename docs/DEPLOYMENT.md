# Deployment: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

How the project reaches staging and the live site.

## Method

- **[Confirmed / Approved]** Staging: `https://tto-coffee-and-tea-1.dev.constntdev.com`, a subdomain folder of the `dev.constntdev.com` hub website. Hostinger's whole-site deploy (`hosting_deploy`) must **not** be used on the hub, because it would replace the hub and every project folder under it.
- **[Confirmed / Approved]** **P8. Deploying files** (approved by the Owner as Project Lead, 13 Nov 2026). Copy the contents of `public/` into `public_html/tto-coffee-and-tea-1/` with Hostinger's file upload API (TUS), file by file, the same way the robots.txt file and the design review copy were uploaded. The placeholder page and robots.txt stay until the app replaces the home page; robots.txt keeps `Disallow: /` on staging. If the Owner later enables SSH, `rsync` over SSH may replace the upload script.
- **[Confirmed / Approved]** Production: decided at the Launch stage ("Prepare production and re-check the hosting"). It stays on CONSTNTDEV hosting and a CONSTNTDEV web address; the exact address is still to decide (ARCHITECTURE.md). Production deploys need the Owner's approval.

## Settings

Settings and secrets are set on the hosting, never in the repository. List each setting by name here.

- **[Confirmed / Approved]** `config.php` outside `public_html` (`/home/u786398934/domains/dev.constntdev.com/private/tto-coffee-and-tea-1/config.php`), written by the Owner. Settings by name: `DB_HOST` (127.0.0.1), `DB_PORT` (3306), `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENV` (staging or production), `APP_URL`, `APP_TIMEZONE` (Asia/Manila), `SESSION_NAME`, and for the owner's password reset email `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM` (change request, 19 Nov 2026). DineFlow Phase 8 adds `REFERRAL_KEY`, 32 or more random characters, needed only before invitations are turned on; it isn't set on the hosting yet, and must stay the same afterwards. Local development uses a git-ignored `.env`; `.env.example` lists the names with no values.

## Rolling back

> **DineFlow, from 1 Jan 2027:** follow [BACKUP.md](BACKUP.md) for backups, upgrades and going back to a backup.

- **[Confirmed / Approved]** **P8 (continued)** (approved by the Owner as Project Lead, 13 Nov 2026). Every deploy is tagged in git (`staging-YYYYMMDD-HHMM`). To roll back, upload the files from the previous tag. Migrations only add tables or columns while the café is live; a migration that changes or removes data is applied only after a database export, which is restored if the deploy is rolled back.
