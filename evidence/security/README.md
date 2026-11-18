# Security review (17 Nov 2026)

Checklist: `docs/SECURITY.md`. Reviewed at commit `7dd7d1c` on staging (tag `staging-20261117-2146`). Each item says what was checked, how, and the result.

## Fixed during this review

| Finding | Risk | Fix |
|---|---|---|
| Every response sent `X-Powered-By: PHP/8.3.36` | Advertises the exact PHP version to anyone | `header_remove('X-Powered-By')` in `App::run()`. On staging, `/`, `/menu`, `/team/login` and the status endpoint now send no such header |
| A new password set by the owner didn't end the staff member's existing sessions | A sign-in made with an old or leaked password stayed active after a reset | The session keeps a fingerprint of the password hash (`Users::passwordFingerprint()`), checked on every request. A changed password, like a turned-off account, signs older sessions out. Test: new password, then the old session gets 303 |

| Hostinger's placeholder `/default.php` ("Coming soon") was served on staging (200) | A stray public page; it must never reach production | Deleted on 18 Nov 2026 with the Owner's approval, through Hostinger's file browser (DELETE 204). Staging `/default.php` is now 404, and `/` is still 200 |

Effect of the second fix: on deploy, everyone signed in was asked to sign in once more, because existing sessions had no fingerprint yet. Owner and staff sign-in were rechecked on staging afterwards: 303, then 200 on `/admin/summary` and `/staff`.

## ConstntDev Security tab

**Security review 1** was completed on the project's Security tab on 18 Nov 2026 at 12:07 PM: 18 areas, 16 passed, and 3 findings (all fixed: sessions, the PHP version header, `default.php`), with the summary above.

## 1. Forms check input on the server

All **16** POST routes were reviewed and tested. Each validates what's typed in its handler, never only in the browser:

| Route | Server checks |
|---|---|
| `POST /order` | name 1–60, Philippine mobile, pickup time from the offered slots, note ≤ 200, one-time key format; open/paused; cart re-priced from the database; 5 orders per address in 10 minutes |
| `POST /cart/add`, `/cart/update` | item exists, is shown and isn't sold out; hot/iced/blended and extras allowed for that item; quantity 1–20; 30 lines; note ≤ 120; open/paused |
| `POST /team/login` | rate limit 5 per email / 20 per address in 15 minutes; dummy hash for unknown emails (no timing leak) |
| `POST /team/setup` | 404 unless `SETUP_KEY` (32+ characters) is set; 5 wrong keys per session; owner fields validated; a second owner refused |
| `POST /staff/orders/{id}/status` | allowed changes only, and only from the status shown; reason 3–200 characters for cancelling |
| `POST /staff/products/{id}/sold-out`, `/staff/ordering` | item exists and is shown; on/off values only |
| `POST /admin/menu`, `/admin/menu/{id}` | name, description, price, group, options validated; photo checked by content (`fileinfo` + `getimagesize`), at most 8 MB, re-encoded as a random-named JPEG in `uploads/menu/`, where PHP can't run |
| `POST /admin/hours` | `HH:MM` times; closing at least an hour after opening |
| `POST /admin/team*` | name, email, password at least 12 characters; only staff accounts can be changed; the owner can't turn off their own account |

Also checked:
- **Output is escaped by default.** A scan of every `<?=` in the views found only `e()`, numbers, icons, CSRF fields or fixed internal values.
- **SQL uses prepared statements throughout.** The only SQL built from variables uses whole numbers or fixed constants, such as `LIMIT 8`, `IN (1,2)` built with `intval`, and the `sort_order` integer.
- **CSRF:** every POST is refused without a token before any handler runs (all 16 routes tested).
- **Roles on the server:** all 16 team routes send visitors to sign in, and all 11 owner-only routes refuse staff with 403 (tested route by route).
- **Prices never trusted from the browser; sold-out, hidden and closed checked at checkout.**
- **No open redirect:** the address after sign-in may only be `/staff...` or `/admin...`.

## 2. No secrets in the code or the repository

- **Full history scan of all 78 commits:** no `.env`, `config.php`, key files or token-like strings were ever committed. `public/app/src/Config.php` is the class that loads settings, not settings.
- `.gitignore` covers `.env`, `/config.php`, `/public/config.php` and `private/`.
- The tracked examples, `.env.example` and `scripts/config.example.php`, have blank `DB_PASS` and `SETUP_KEY`.
- The staging config is outside `public_html`, at `/home/u786398934/domains/dev.constntdev.com/private/tto-coffee-and-tea-1/config.php`. `/config.php` on the site gives 404.
- Test scripts read passwords from `%USERPROFILE%\.constntdev-secrets\` and never print them. Screenshots show no passwords.
- A test (`NO SECRETS IN THE REPOSITORY`) checks the tracked files and the example configs on every run.

## 3. HTTPS forced and security headers set (staging)

```
http://tto-coffee-and-tea-1.dev.constntdev.com/menu -> 301 -> https://.../menu
Strict-Transport-Security: max-age=31536000
Content-Security-Policy: default-src 'self'; script-src 'self' 'sha256-Du+OJKJSbdUgz5nrHeWWINvez6XKDDU/tyj/5c2uvwo='; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
X-Frame-Options: DENY
Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()
X-Robots-Tag: noindex, nofollow                (staging only)
Set-Cookie: tto_session=...; path=/; secure; HttpOnly; SameSite=Lax
Cache-Control: no-store                        (pages with a session; order pages and the status endpoint always)
X-Powered-By: (removed)
```

Private files and folders on staging:

```
403  /app/  /app/bootstrap.php  /app/src/Config.php  /app/routes.php  /app/views/pages/home.php
403  /migrations/  /migrations/0002_create_users.sql  /.env  /.git/config  /.htaccess  /phpinfo.php
403  /uploads/  /uploads/menu/          (no listing; PHP and scripts can't run in uploads)
404  /config.php  /scripts/  /tests/run.php  /docs/SECURITY.md  /composer.json
```

- Errors show the friendly 500 page; details appear only locally (`display_errors` is off outside local).
- The local test clock (`APP_FAKE_NOW`) is ignored outside local (tested).

## 4. Dependencies checked for known issues

- **No third-party code:** no Composer or npm packages, no vendor folders, and no scripts, styles or fonts loaded from other sites. The only external link is the "Open in Maps" button, a plain link.
- **Bundled files:** our own `tto.js`, `site.js` and `staff.js`, plus Fraunces and Source Sans 3 WOFF2 fonts (SIL Open Font License, unmodified Google Fonts subsets; no code).
- **Server runtime (Hostinger):** PHP **8.3.36**, confirmed from the staging response header before it was removed. php.net lists 8.3.36 as the current PHP 8.3 security release ("All PHP 8.3 users are encouraged to upgrade to this version"), which fixes the October 2026 vulnerabilities.
- **MariaDB 11.8** is managed and patched by Hostinger. Server versions are re-checked in "Pre-launch security check".

Sources: [PHP 8.3.36 release announcement](https://www.php.net/releases/8_3_36.php), [PHP 8 ChangeLog](https://www.php.net/ChangeLog-8.php).

## Automated security tests (`php tests/run.php`: 76 passed, 0 failed)

```
- every /admin route requires the owner; every /staff route requires staff or owner
- session cookie is Secure, HttpOnly and SameSite=Lax outside local development
- a POST without the CSRF token is refused before any handler runs
- STAFF IS REFUSED owner-only actions by direct POST (not just a hidden button)
- a turned-off staff member cannot sign in and is signed out at once
- signing out needs POST with CSRF; the next address after sign-in stays on this site
- the only inline script is the js flag allowed by its CSP hash
- security headers are set; staging/local is noindex, production is not
- ONLY IMAGE FILES can be uploaded, and they are resized
- a TAMPERED price from the browser is ignored: the order uses the database prices
- the customer gets an ORDER NUMBER and a private link to the order page; a guessed link is refused
- order rate limit: a 6th order from one address within 10 minutes waits
- ORDERS ARE REFUSED OUTSIDE OPENING HOURS, checked on the server
- setup page is a 404 unless config.php has a SETUP_KEY of 32+ characters; stops after 5 wrong keys
- EVERY FORM AND ACTION (POST) needs a CSRF token, checked on the server         (16 routes, all 403)
- EVERY TEAM ROUTE checks the role on the server: visitors sign in, staff are refused owner pages   (16 / 11 routes)
- signing out, turning an account off and SETTING A NEW PASSWORD all end existing sessions
- NO SECRETS IN THE REPOSITORY: config and .env are ignored, only examples with blank values are tracked
```

## Known limitations (for the pre-launch check and handover)

- **A static `robots.txt` (26 bytes) from the placeholder stage** sits in the staging folder. It blocks all crawlers, the same as the app on staging, but the web server serves it before the app's own `/robots.txt`. It must not be in the production folder, where the app's live-site rules should apply.
- **`/design/`, the design review copy, is on staging by design.** It must not be on the production site (`docs/SECURITY.md`, Before launch).
- **HSTS** is one year, without `includeSubDomains`, because the site is one subfolder of the shared `dev.constntdev.com` hub. Set it for the live domain at launch.
- **Polling limits are per session.** The order-page status check can't be limited by session when the visitor has none; it's a small read-only reply. Order placement is still limited by address.
- **Local development only:** PHP's updated Windows build 8.3.36-1 (12 Nov 2026, Brotli fix) isn't installed on this PC (the winget build is from 20 Oct). It doesn't affect staging or production.
- **Still to do in "Pre-launch security check":** database user permissions, file storage, server login (hPanel two-factor), secrets in the production config, rate limits on the live server, and `APP_URL` set to the live address.
