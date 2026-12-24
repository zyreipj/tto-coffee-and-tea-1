# Project state

Updated 24 Dec 2026. History is in PROJECT-LOG.md.

- **Status:** Phase 1 approved. Phase 2 is planned in [phases/PHASE-2.md](phases/PHASE-2.md), not started.
- **Last commit:** the latest on `dineflow`. Nothing pushed or deployed; `main` and the live site are unchanged.
- **Next step:** on the Owner's go-ahead, build Phase 2 Part A (roles, devices, activity records), then Part B (customer accounts).

## Waiting on the Owner

1. Go-ahead for Phase 2 and its starting permissions.
2. The rule for how long member details are kept (D7), before Part B.
3. Before anything goes online: whether SSH can be turned on in hPanel (D5), and a separate test address and database (D2).

## Warnings

- The live site is also the published case study. Never deploy DineFlow over it.
- Stage files by name; never `git commit -a`.
- The database user can only use `tto_local` and `tto_test`. To run tests in parts, see the note at the top of `tests/run.php`.
- When DineFlow first reaches Hostinger, check that `/sw.js` is served with `Cache-Control: no-cache`, not the 7-day rule for `.js` files.
