# Project state

Updated 24 Dec 2026. History is in PROJECT-LOG.md.

- **Status:** DineFlow Phase 1 built and tested locally on branch `dineflow`. Waiting for the Owner's approval.
- **Last commit:** the latest on `dineflow`. Nothing pushed or deployed; `main` and the live site are unchanged.
- **Next step after approval:** Phase 2 (roles, permissions, customer sign-in, devices). Re-read its part of the master plan first.

## Waiting on the Owner

1. Approve Phase 1.
2. Check in hPanel whether SSH can be turned on (decides D5).
3. Approve a separate test address and database (D2).
4. Set the rule for how long member details are kept (D7).

## Warnings

- The live site is also the published case study. Never deploy DineFlow over it.
- Stage files by name; never `git commit -a`.
- The database user can only use `tto_local` and `tto_test`. To run tests in parts, see the note at the top of `tests/run.php`.
- When DineFlow first reaches Hostinger, check that `/sw.js` is served with `Cache-Control: no-cache`, not the 7-day rule for `.js` files.
