# Test results

Real results, including what failed on the way. How everything is checked: [TEST_PLAN.md](TEST_PLAN.md).

## Part A: baseline (30 Dec 2026)

PHP 8.3.36, MariaDB 11.8.2 and Node 24.18 on Windows 10, on branch `dineflow`. All runs used the same files.

| Run | Code check | Full suite | Time |
|---|---|---|---|
| 1 | 243 PHP files and 10 scripts, 0 with a mistake | 290 passed, 0 failed, 0 skipped | 21 min |
| 2 | 243 PHP files and 10 scripts, 0 with a mistake | 290 passed, 0 failed, 0 skipped | 29 min |
| 3 | 243 PHP files and 10 scripts, 0 with a mistake | 290 passed, 0 failed, 0 skipped | 29 min |
| 4 | 243 PHP files and 10 scripts, 0 with a mistake | 290 passed, 0 failed, 0 skipped | 29 min |
| 5 | 243 PHP files and 10 scripts, 0 with a mistake | 290 passed, 0 failed, 0 skipped | 29 min |
| Extra | Not run again: same files as run 1 | 290 passed, 0 failed, 0 skipped | 18 min |

Runs 1 to 5 were each a complete run on its own empty database, on a separate throwaway database server. To save time, runs 2 to 5 ran at the same time and started during run 1, so the computer was busier than usual. The extra run used the ordinary command and `tto_test`.

### The checks that failed by chance

A page's random codes were made new 500 times, and each page was checked in the old and the new way.

| Check | New way | Old way on the same pages |
|---|---|---|
| "A REWARD AT THE COUNTER", looking for "400" | 500 of 500 passed | Two rounds: 14 and 7 of 500 would have failed |
| "MESSAGES KEEP SECRETS", looking for "555" and "0917" | 500 of 500 passed | 20 of 500 would have failed |

**They still fail when they should.** In a copy of the site, the real balance and phone numbers were put on the pages. All 9 changed checks passed before that, and all 9 failed with it. The status answer, which the order page asks for, was tried the same way and was caught too.

### Checks that depended on others

- **"UNDO keeps today's sold-out marks"** failed in share 12 of 15. An earlier check in that share ("a DOUBLE SUBMIT") had set the clock to 1 December and left it there. The database used today's date, so the two didn't agree. It now starts with the real date.
- **In 15 shares:** 290 of 290 passed.
- **Each of the 290 checks alone:** 289 passed. One failed by chance and led to a second fix (see below).

### The code check

- **Without mistakes:** 243 PHP files and 10 scripts, in about 6 seconds.
- **Planted mistakes, in a copy:** a bracket that is never closed, one bracket too many, the same function twice in a new file, and a script with a missing value. All were found, with exit code 1.
- **Without Node or Git** it fails and says why.

### Failures along the way

| What happened | Cause | What was done |
|---|---|---|
| "UNDO keeps today's sold-out marks" failed in the old version | It counted on the date an earlier check left | Fixed |
| "MESSAGES KEEP SECRETS" failed once **after** the first fix, when run alone | Made-up campaigns had a random name, like "Campaign 4fc5b4". That one contained "555" | They are now called Campaign A, B, C. It ran again alone, and 500 times |
| The first proof with 500 pages meant nothing | The pages all had the same codes | The script was corrected and run again. The table above shows only the corrected runs |
| Runs were cut short three times | Once the test server was stopped on purpose, to make it faster. Twice the app on this computer closed. The second time, two full runs stopped at 249 and 246 checks, without a failure until then | They don't count. The five runs started again from the beginning |

## Known problems

No critical or high problem was found in Part A. The site's own code wasn't changed. The problems listed in the [plan](../phases/PHASE-10.md#gaps-found) for Parts B to F are still open.

## For the Owner

| Level | What | Suggestion |
|---|---|---|
| Low | Only customer pages say "Concept project / demonstration business". The POS, the kitchen screen, the order slip and the team pages don't. The acceptance checklist asks for a clear label (S9) | One small line on these pages. It changes the look, so it needs your yes. It could be done in Part B |

## What can't be checked here

From the approved plan. Phase 11 starts with this list.

| What | Why | When |
|---|---|---|
| **A real phone and tablet:** touch, sound with the silent switch, sleep, the keyboard over the page, adding to the home screen | None is connected. A browser in phone size isn't a phone | Phase 11, with the Owner's own devices (question 3) |
| **A real iPhone** | The best substitute is a browser with the same kind of engine (question 2). It isn't the same | Phase 11 |
| **Real emails:** arriving, spam, looks in mail programs | No emails may be sent, and no mailbox is chosen | Phase 11, after question 9 of Phase 8 |
| **Hostinger:** speed, its own database settings, the CDN, V4, the rules in `.htaccess`, how long `/sw.js` is kept, photo folders, its backups | The site isn't there, and nothing may be deployed | Phase 11, on a separate test address and database |
| **A real receipt printer,** and paper | None here | Before real use |
| **A screen reader used by someone who needs one** | Automatic checks find only part of the problems | Before real use |
| **Excel set to use semicolons,** and other spreadsheet programs | Not installed or set here | Before real use, if the café needs it |
| **Law and tax:** refunds, receipts, promotions, privacy wording | Needs DTI, the accountant and the Owner | Before real use |
