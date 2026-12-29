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

## Part B: screens and complete runs (30 Dec 2026)

Chrome 159.0.8154.113 and Edge 159.0.4402.78 on the same computer, opened by `tests/browser/run.mjs`. Each browser had its own throwaway café, on a separate database server. Page by page, with pictures: [LAYOUT_EVIDENCE.md](LAYOUT_EVIDENCE.md).

| Final run | Chrome | Edge |
|---|---|---|
| Three complete runs | 55 of 55 checks | 55 of 55 checks |
| Every page at every size (207 pages, 4 sizes each) | 12 of 12 groups | 12 of 12 groups |
| Difficult content, keyboard only, order slip | 32 of 32 checks | 32 of 32 checks |
| Measurements | 1,331 | 1,331 |

| Suite before the commit | Result |
|---|---|
| Code check | 246 PHP files and 17 scripts, 0 with a mistake |
| Full suite, in 15 shares, about 5 minutes | 292 passed, 0 failed, 0 skipped |

### The three complete runs

Every step was a tap, a click or typing, with a separate window for the customer, POS, kitchen and manager. A manager registered both tablets first.

| Run | What happened | The books afterwards |
|---|---|---|
| 1. Online order with a reward | ₱385 of drinks and pastries, ₱50 off for 100 points. Made item by item, ₱335 paid from ₱500, ₱165 change | 400 − 100 + 16 = 316 points, 1 sticker, 1 message. Net sales ₱335 |
| 2. Guest order | ₱495 by GCash before it was made. The cheesecake (₱165) taken off, then ₱50 back after pickup | ₱215 given back, net sales ₱280. No points and no message for a guest |
| 3. Counter sale with an account | ₱535 by GCash, handed over at once. The kitchen never got it | 26 points, 4 stickers, 1 message. Net sales ₱535 |

After each run these agreed: the saved order, payment, refunds, points, stickers, message and activity records, the daily summary, the payments list, the POS list and the customer's pages. The site's own matching check found nothing. The kitchen's and the customer's page changed by themselves, without loading them again.

### Failures along the way

**Problems in the site** (all fixed, with new checks):

| What | Level | Found by |
|---|---|---|
| Text at 200% on a phone: headline of the home page cut off, menu 478 px wide on a 390 px screen | Medium | Difficult content |
| Team page 400 px wide on a 390 px screen when its forms are open | Medium | Page sizes |
| Tap areas of 24 to 41 px in eight places | Medium | Page sizes |
| The order slip asked for an icon that isn't there (404) on every view | Low | Complete run 3 |

**Problems in the script,** not in the site:

| What happened | Cause | What was done |
|---|---|---|
| Runs stopped or took minutes | PHP's test server drops connections when several windows ask at once, and stalled for 19 seconds on a style file | Four servers side by side, and files come from the script |
| Wrong steps: a phone number typed behind the old one, buttons with other words, hot or iced not chosen | Mistakes in the script | Corrected |
| Headlines "on top of each other", and small buttons under an open menu | Measured too strictly: the empty room around letters, and buttons that the menu covers | Letters are measured, and "covered" is a finding of its own |
| The final run was done in two halves | A line was cut out of the script by mistake, so two parts stopped. The other parts had passed | Line put back, and the two parts run again in both browsers |
| One Edge and one Chrome run ended early | The script sent an answer twice after a dropped connection | Corrected, all started again |
| One Chrome run was spoiled | Another check used the same database by mistake | Doesn't count. Started again on its own database |

## Known problems

No critical or high problem was found in Parts A and B. Part A didn't change the site's own code. Part B changed one stylesheet and the page of the order slip. The problems listed in the [plan](../phases/PHASE-10.md#gaps-found) for Parts C to F are still open.

## For the Owner

| Level | What | Suggestion |
|---|---|---|
| Low | Only customer pages say "Concept project / demonstration business". The POS, the kitchen screen, the order slip and the team pages don't. The acceptance checklist asks for a clear label (S9) | One small line on these pages. It changes the look, so it needs your yes. Not built in Part B |
| Low | Five small points about screens, like the 36 px reasons on the orders screen | [LAYOUT_EVIDENCE.md](LAYOUT_EVIDENCE.md#for-the-owner) |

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
