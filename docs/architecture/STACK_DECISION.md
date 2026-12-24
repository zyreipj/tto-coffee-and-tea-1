# Stack decision (DineFlow)

24 Dec 2026. Status: **[Confirmed / Approved]** by the Owner on 24 Dec 2026 ([decision log](../decisions/DECISION_LOG.md)).

## Decision

Keep the current stack and extend it as one application: **PHP 8.3, MariaDB 11.8, server-rendered pages, plain JavaScript, no framework, no build step.** No new dependency is needed for Phases 1 to 3.

## Why

- It works: 85 passing tests, deployed, already security-reviewed.
- It fits Hostinger natively, and pages answer in about 0.2 seconds.
- The core order logic is what DineFlow needs. A rewrite would risk it for no functional gain.

| Option | Verdict |
|---|---|
| **Extend PHP app** | Recommended. Smallest change, lowest hosting risk |
| Move to Laravel | Useful conventions, but a full port, Composer deployment and re-testing |
| Move to Next.js | Possible on this plan, but a rewrite, plus another long-running process on a shared account |
| Separate apps per surface | Rejected. Duplicates rules the brief wants in one place |

## What is retained

Router and role gate, CSRF, sessions, config loading, migrations, order and cart services, menu, photo pipeline, design tokens, test runner.

## Approach by topic

**Structure.** Route areas in one app: `/` (site), `/account` (customer), `/pos`, `/kds`, `/admin`. Existing URLs stay valid. Shared services hold the rules; screens never recalculate prices or points.

**Database.** Additive, numbered SQL migrations. New nullable columns first, then backfill, then constraints. Existing orders are kept. Money in new financial tables in centavos, if approved (D9).

**Real-time.** Polling with a change cursor, as the staff board does now:

| Screen | Interval | Expected delay |
|---|---|---|
| KDS | 3 s | Up to about 3 to 4 s |
| POS | 5 s | Up to about 5 to 6 s |
| Customer order | 10 s | Up to about 11 s |

This is near-live, not instant, and will be described that way. A hosted real-time service can be added later if needed; it would be a third party with possible cost.

**Sign-in and permissions.** Team and customer accounts are kept apart, with separate session keys. Roles map to named permissions checked per route on the server, replacing the fixed ENUM. Devices hold a revocable random token, stored only as a hash. Staff PINs, if wanted, only unlock an already registered device.

**Orders and payments.** One order service for web and POS. Payment status is separate from order status. Item status drives order readiness inside one transaction, with a version number to refuse stale updates. Unique keys guard orders, payments, points and rewards.

**Loyalty.** An append-only ledger is the truth; any stored balance must reconcile to it. Rules are data, not code.

**PWA.** Manifest plus a small service worker for the shell and an offline page. Notes from the audit:
- Name it `manifest.webmanifest`: `.htaccess` blocks `.json` files.
- Never cache pages with personal data.
- Final order and payment need a connection in the first release.
- Camera access must be allowed for the POS route only, if QR scanning is built.

**Files.** Continue with local image storage and re-encoding. No cloud storage needed.

**Testing.** Keep the runner. Add permission, concurrency, idempotency and ledger reconciliation tests, and browser checks at phone and tablet-landscape sizes. Running test files in parallel would need one database per worker, because they share `tto_test`.

## Risks and trade-offs

| Risk | Response |
|---|---|
| No framework means more hand-written code as modules grow | Keep modules small; revisit after Phase 4 |
| Shared hosting limits are unknown under POS/KDS load | Measure on the new environment before Phase 6 |
| No long-running worker | Do work in the request; use cron only for clean-up and expiry |
| Schema changes on live data | Separate environment, backup and restore rehearsal first |
| Scope is far larger than the first release | One phase at a time, each approved |
