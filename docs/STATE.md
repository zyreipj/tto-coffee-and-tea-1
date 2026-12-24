# Project state

Updated 25 Dec 2026. History is in PROJECT-LOG.md.

- **Status:** Phase 1 approved. Phase 2 (roles, devices, activity records, customer accounts) is built, tested locally and approved; see [phases/PHASE-2.md](phases/PHASE-2.md). Phase 3 (catalog and public website) is built, tested locally and approved. Phase 4 (order engine and customer ordering) is built, tested locally and approved; see [phases/PHASE-4.md](phases/PHASE-4.md). Phase 5 (POS tablet) is planned, not approved and not built; see [phases/PHASE-5.md](phases/PHASE-5.md).
- **Last commit:** the latest on `dineflow`. Nothing pushed or deployed; `main` and the live site are unchanged.
- **Next step:** the Owner approves or changes the Phase 5 plan. Then build Part A. Write no Phase 5 code before that.

## Waiting on the Owner

1. Whether to also remove typed cancel reasons after 30 days, with the guest details.
2. The final privacy, terms and order policy wording (all marked drafts).
3. The Phase 5 plan: its three decisions and ten business questions. Refund, void and typed-reason rules (1, 2, 10) block Part C only. A service charge would change Part A. Receipt and tax rules block real use, not building.
4. Before anything goes online: whether SSH can be turned on in hPanel (D5), and a separate test address and database (D2).

## Warnings

- Routes name a permission, not a role. A new team route without one is public.
- Read sold out through `Menu` or `Menu\Availability`, never from `products.is_sold_out`; that column is only for the earlier code.
- Ordering checks use `is_shown` (item and group), not `is_active`.
- Create orders and change statuses only through `Order/OrderService`. Payments start in Phase 5, in centavos; see the money rules in PHASE-4.md.
- MariaDB has `innodb_snapshot_isolation` on: in a transaction, lock rows before the first plain read, or it can fail with "record has changed".
- Each new migration needs a script in `scripts/undo/` with the same name; a test checks it.
- Check that PHP sees the visitor's address, not the CDN's, before launch (V4). Sign-in limits depend on it.
- The live site is also the published case study. Never deploy DineFlow over it.
- Stage files by name; never `git commit -a`.
- The database user can only use `tto_local` and `tto_test`. To run tests in parts, see the note at the top of `tests/run.php`.
- When DineFlow first reaches Hostinger, check that `/sw.js` is served with `Cache-Control: no-cache`, not the 7-day rule for `.js` files.
