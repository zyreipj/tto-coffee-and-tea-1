# Project state

Updated 24 Dec 2026. History is in PROJECT-LOG.md.

- **Status:** Phase 1 approved. Phase 2 (roles, devices, activity records, customer accounts) is built, tested locally and approved; see [phases/PHASE-2.md](phases/PHASE-2.md). The Phase 3 plan is approved; building.
- **Last commit:** the latest on `dineflow`. Nothing pushed or deployed; `main` and the live site are unchanged.
- **Next step:** build [Phase 3](phases/PHASE-3.md) (catalog and public website), Part A then Part B, then stop for the Owner's approval.

## Waiting on the Owner

1. The final privacy wording (`/privacy` is a marked draft).
2. Before anything goes online: whether SSH can be turned on in hPanel (D5), and a separate test address and database (D2).

## Warnings

- Routes name a permission, not a role. A new team route without one is public.
- Each new migration needs a script in `scripts/undo/` with the same name; a test checks it.
- Check that PHP sees the visitor's address, not the CDN's, before launch (V4). Sign-in limits depend on it.
- The live site is also the published case study. Never deploy DineFlow over it.
- Stage files by name; never `git commit -a`.
- The database user can only use `tto_local` and `tto_test`. To run tests in parts, see the note at the top of `tests/run.php`.
- When DineFlow first reaches Hostinger, check that `/sw.js` is served with `Cache-Control: no-cache`, not the 7-day rule for `.js` files.
