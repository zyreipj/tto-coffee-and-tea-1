# Repository audit (DineFlow Phase 0)

Audited 24 Dec 2026 against `TTO_Coffee_and_Tea_DineFlow_Master_Project_Plan.md` ("the brief"). Documentation only: no application code, database, dependency or hosting change was made.

Status: **[Confirmed / Approved]** by the Owner on 24 Dec 2026 ([decision log](../decisions/DECISION_LOG.md)). Companion files: [features](EXISTING_FEATURE_INVENTORY.md), [assets](ASSET_INVENTORY.md), [stack](../architecture/STACK_DECISION.md), [deployment](../architecture/DEPLOYMENT_CONSTRAINTS.md).

## 1. Summary

- The project is **not empty**. It is a finished, tested and deployed café website with pickup ordering, a staff order board and owner screens.
- It is a sound base for DineFlow: one order model, server-side prices, item snapshots, idempotent order creation, CSRF, role checks on routes and status history all exist.
- Largely missing: customer accounts, payments, POS, item-level kitchen status, loyalty, stickers, referrals, notifications, devices, fine-grained permissions, an audit log and period reports.
- Recommendation: **keep PHP 8.3 + MariaDB and extend**. No migration is justified.
- Two things need settling before any code: **scope authorization** and **a separate environment** (section 8).

## 2. Git state

| Item | Finding |
|---|---|
| Branch / HEAD | `main` at `f26e337`, 122 commits. Remote: private GitHub repository `zyreipj/tto-coffee-and-tea-1` |
| Working tree at start | Clean, except the untracked brief itself |
| Last application change | `fe84ddb` (20 Nov 2026), owner password reset. Later commits are documents and evidence |
| Releases | Tags `staging-YYYYMMDD-HHMM`; latest `staging-20261120-0109` |
| Deployed = repository? | Yes, as far as checked: all 67 files in `app/`, the 7 SQL files and `.htaccess` match by size, and 6 CSS/JS files match by content |
| Known history incident | A staging secret was once pushed, then removed from `main`; the password was rotated (PROJECT-LOG, 19 Nov). Rule: never `git commit -a` |

## 3. Stack and versions

| Part | Local | Server |
|---|---|---|
| PHP | 8.3.36 | 8.3.38 |
| MariaDB | 11.8.2 | 11.8.9 (recorded 13 Nov; not re-read) |
| Framework, Composer, npm, build step | None | None |
| Front end | Server-rendered PHP views, 3 CSS files, 3 plain JS files | Same |
| Tests | Own runner, `php tests/run.php` | Not run on the server |
| Lint / format / CI | None configured | None |

There are no package manifests or lockfiles, by design.

## 4. Application architecture

```
public/index.php -> App::handle -> Router (app/routes.php) -> CSRF check -> role check -> controller -> view or JSON
app/src: Auth, Cafe, Http, Mail, Menu, Order, Pages, Staff, Team, View (namespace Tto\)
app/views: layouts (site, app), pages (customer), team, admin, partials
migrations: 0001 to 0007, plain SQL, tracked in schema_migrations
```

- 38 class files, small and single-purpose. Controllers are thin; order rules sit in `Cart`, `Orders`, `Board` and `Ordering`.
- 37 routes: public, `/team/*`, `/staff/*` (owner and staff), `/admin/*` (owner).
- Settings names: `APP_ENV`, `APP_URL`, `APP_TIMEZONE`, `SESSION_NAME`, `DB_*`, `MAIL_*`, optional `SEARCH_INDEXING`, `RATE_LIMIT_DIR`, `SETUP_KEY`, `APP_FAKE_NOW` (local only). Values live in a server file outside `public_html`, or a git-ignored `.env`.

## 5. Database

14 tables plus the migration record (`schema_migrations`). InnoDB, `utf8mb4_unicode_ci`, foreign keys, whole pesos in `INT UNSIGNED`.

| Area | Tables |
|---|---|
| Settings | `settings`, `opening_hours` |
| Team | `users`, `login_attempts`, `password_resets` |
| Catalog | `categories`, `products`, `extras`, `product_extras` |
| Orders | `orders`, `order_items`, `order_item_extras`, `order_status_history`, `order_attempts` |
| Migrations | `schema_migrations` |

The local database has all 7 migrations applied. On the live site, 0007 was applied by hand in phpMyAdmin, so whether `schema_migrations` records it there is **unverified**.

### Mapping to the brief's logical entities

| Brief | Today | Work needed |
|---|---|---|
| `business_settings` | `settings` | Reuse |
| `branches` | None | New table, one seeded branch; `branch_id` on branch-owned records |
| `users`, `roles`, `permissions`, `user_roles` | `users.role` ENUM owner/staff | New role and permission tables; migrate existing users |
| `customer_profiles` | None; name and phone sit on each order | New, separate from team users |
| `devices`, `device_sessions` | None | New |
| `product_variants`, modifiers | Three temperature flags; `extras` | Extend. Keep existing data valid |
| `product_images`, `product_availability` | `photo_path`, `is_sold_out` | One photo is enough now; availability becomes per branch |
| `orders`, items, modifiers, history | Exist | Extend (section 6) |
| `payments`, `payment_events`, `refunds`, `receipts` | None | New |
| Loyalty, stickers, rewards, referrals, notifications | None | New |
| `audit_logs` | None; only order status changes are logged | New |

## 6. Technical debt and limits that affect DineFlow

Ordered by impact.

1. **Orders assume an online pickup customer.** `customer_name`, `customer_phone` and `pickup_at` are NOT NULL, and there is no source, order type, branch, customer or cashier column. Walk-in sales can't be stored cleanly.
2. **No payment record.** "Picked up" is treated as a sale in the daily summary. DineFlow must separate payment from fulfilment, and define how old orders are reported.
3. **Status is per order only.** The all-items-ready rule needs item status, item history and a version for stale-screen protection. The existing guarded update (`WHERE status = ?`) is a good pattern to reuse.
4. **Privacy rule conflicts with accounts.** Customer details are erased 30 days after an order (approved rule P4). Order history and loyalty need a new retention decision.
5. **Price changes are not shown before submitting.** Checkout charges the current database price, which is safe, but does not tell the customer if it changed since they last saw the total. The brief requires confirmation.
6. **Migrations have no transaction or rollback.** MariaDB commits DDL immediately, so a failure midway leaves a partly applied file. New ones must be additive, small and preceded by a backup.
7. **Limits are per IP address.** 5 online orders per 10 minutes and 20 failed sign-ins per 15 minutes are shared by everyone on the café's Wi-Fi. POS orders need their own staff/device limits. Whether PHP sees the visitor's address or the CDN's is also **unverified**.
8. **Camera is blocked** by the `Permissions-Policy` header, so a POS could not scan a customer QR code without a scoped exception.
9. **"Sold out today" does not reset.** It stays until someone changes it.
10. **No screens for categories or extras.** Adding a category or changing an extra's price needs SQL.
11. **Board queries grow with items.** Items and extras load one query at a time. Fine now; batch them for the KDS.
12. **Database failure is masked.** Settings fall back to defaults silently (already noted in PROJECT-LOG).

### Document drift

- `BUILD-STATUS.md` still says the database isn't used and that `default.php` is on the server. Both are out of date.
- `DEPLOYMENT.md` describes an upload API that the log says is no longer offered.
- `ARCHITECTURE.md` says no email is sent; password reset email was added later.

## 7. Tests and checks run

| Check | Result |
|---|---|
| `php tests/run.php` | **85 passed, 0 failed, 0 skipped** |
| `php -l` on every tracked PHP file | No syntax errors |
| `scripts/migrate.php --status` (local) | 7 of 7 applied |
| Live pages | Home, menu, about, visit, order, sign-in: 200. `/staff` and `/admin/summary` redirect to sign-in. `/app` and `/migrations` files: 403. `/team/setup`: 404 |
| Build | Not applicable |

The test run rebuilds only the separate `tto_test` database. Not done: placing an order or signing in on the live site, load testing, a backup restore.

## 8. Risks and decisions for the Owner

| # | Decision | Recommendation |
|---|---|---|
| D1 | **Scope.** `CLAUDE.md` and `PRODUCT.md` exclude loyalty and other DineFlow parts, and require a CONSTNTDEV change request. That project is Completed and read-only | Open a new CONSTNTDEV project for DineFlow, or record your approval of the brief as a scope decision, before Phase 1 |
| D2 | **Environment.** The only deployed site is also the published case study | Leave it untouched. Build on a branch and deploy to a second address with its own database |
| D3 | **Stack** | Keep PHP + MariaDB |
| D4 | **POS/KDS updates** | Polling every 3 to 5 seconds, described as such |
| D5 | **Deployment and migration method** | Choose SSH, Hostinger Git deploy or zip upload before Phase 2 |
| D6 | **Customer sign-in** | Email and password, with reset by email; keep guest checkout |
| D7 | **Data retention** for customers with accounts | Keep the 30-day rule for guests; define a rule for members |
| D8 | **Roles.** What existing "staff" users become | Cashier, with kitchen permission added |
| D9 | **Money.** Whole pesos can't hold percentage discounts or tax exactly | Store centavos in new financial tables; decide before Phase 4 |
| D10 | **Documents.** The brief adds folders beside an approved flat `docs/` package | Keep the existing package as history; put DineFlow documents in the new folders |

Business values in the brief's section 16 (tax, refund policy, point ratios, sticker rules, referral reward and so on) stay pending. Demo defaults will be labelled and editable.

## 9. Recommended sequence

The brief's order works. What already exists makes some phases much smaller:

| Phase | Real work here |
|---|---|
| Before 1 | D1 and D2 settled; branch, second address and database ready |
| 1 Foundation | Route areas and layouts for customer, POS, KDS, admin; tablet components; PWA shell. Tokens, fonts, brand and test runner exist |
| 2 Database, roles, devices | Mostly new: branches, permissions, devices, audit log, customer accounts |
| 3 Catalog and website | Mostly done: add category and modifier management, configurable social links, policy pages |
| 4 Order engine | Extend orders and the state machine; put the **payment tables here**, so POS builds on them; price-change confirmation; order history |
| 5 POS | New |
| 6 KDS | New screen; reuses board polling |
| 7, 8 Loyalty, referral, notifications | New |
| 9 Reports and audit viewer | Extend the daily summary |
| 10, 11 QA and deployment | Extend existing test and evidence practice; first tested restore |

## 10. Phase 0 exit criteria

- Audit documents complete: **yes**.
- No existing work overwritten: **yes** (five new files only).
- Implementation sequence agreed: **yes**, 24 Dec 2026.
