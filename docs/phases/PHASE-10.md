# Phase 10: Quality, security, and tablet and phone testing

Plan written 27 Dec 2026. **[Confirmed / Approved]** by the Owner on 27 Dec 2026, with all seven suggested answers. **Part A is built, tested locally and approved:** see [Result of Part A](#result-of-part-a). **Part B is built, tested locally and approved:** see [Result of Part B](#result-of-part-b). **Part C is built, tested locally and approved:** see [Result of Part C](#result-of-part-c). **Part D is built, tested locally and approved:** see [Result of Part D](#result-of-part-d). **Part E is built, tested locally and approved:** see [Result of Part E](#result-of-part-e). **Part F is built, tested locally and approved:** see [Result of Part F](#result-of-part-f). **Phase 10 is finished.**

## Objective

Show, with evidence, that the whole system works the way a café would use it: on phone and tablet screens, on a bad connection, with several people working at once, and after a restore from a backup. Fix the serious problems found on the way. Everything runs locally on `dineflow`, in six parts, each tested, approved and committed on its own.

**Scope.** This follows Phase 10 of the master plan. It adds no features. Nothing is pushed or deployed, the live site isn't touched, and no real email is sent.

## Already covered

`tests/` holds 289 automatic checks. They were counted for this plan, not run again. In the last full run (Phase 8 Part C), 288 passed and one failed by chance, then passed when run again.

| Area | What the checks prove today |
|---|---|
| Ordering and prices | Totals come from the server. A changed price, a sold-out item, closing time and a pause are all caught again while the order is saved |
| Permissions | Every team route against every role, signed out, and as a customer. Unregistered and revoked tablets are refused |
| Sent twice | Orders, payments, refunds, points, rewards, stickers, invitations and news each count once |
| Two at the same moment | Two separate processes on the same order, payment, refund, reward code, card, item or email |
| Old screens | A tap on an outdated kitchen ticket or an old form is refused, and the person is told why |
| Privacy | Planted names, emails, phone numbers and notes never reach the kitchen, reports, messages or files |
| Figures | Worked examples typed in by hand, and whole months where every total must agree |
| Upgrades | Every upgrade and every undo, on an existing café and on an empty database |

Pages were also looked at by hand in every phase, mostly at 390, 768 and 1280 px, and the POS and kitchen at 1180 x 820.

## Gaps found

Checked in the code, the tests and the earlier results on 27 Dec 2026. "From reading the code" means that it hasn't been tried yet.

| Gap | What we know today |
|---|---|
| No real browser in the automatic checks | They call the site's code directly. Buttons, page scripts, cookies and redirects are only checked by hand |
| No complete run | Nobody has taken one order by tapping from the menu to pickup, with the customer, POS and kitchen open side by side. Earlier checks used a script for part of it |
| Slow or stuck connection | From reading the code: only the kitchen screen stops waiting after 10 seconds. The orders screen, the POS list and the customer's order page have no such limit. If an answer never comes, **the orders screen could stop checking without saying so**, and a new order could be missed |
| Notice on the POS | From reading the code: "no connection" depends on what the browser says. Wi-Fi that is on but has no internet may not count |
| Lost answers | Not tried in a browser: the order is saved, but the customer never sees the answer and sends it again |
| Several staff at once | Tested with two processes, or with scripts without screens. The scripts for heavy use weren't kept |
| **Database error 1467** on saving orders in very heavy use | 3 of 2,337 orders failed in one test, 11 in another with an earlier version, none in a third. Nothing was half saved, and trying again worked. It is older than Phase 8. The cause isn't known. **Found and fixed in Part D** |
| **`/sw.js`,** the helper that shows the offline page | It didn't register in the built-in browser in Phase 6. The page hides the error, so the cause isn't known |
| Limits for each address | From reading the code: 5 online orders in 10 minutes for one address. **Customers on the café's own Wi-Fi share one address,** so the sixth order there would have to wait |
| **V4: the visitor's address** | The site uses only the address the server gives it. If Hostinger gives the CDN's address, all visitors share one limit |
| Checks that fail by chance | "A REWARD AT THE COUNTER" in `tests/VisitorRewardTest.php`, about 1 time in 50: it looks for "400" in the whole page, and the random codes in `_csrf` and `key` can contain it. Privacy checks that look for "0917" can trip over a file's version number. "UNDO keeps today's sold-out marks" fails when the suite is split into 15 parts |
| Backup | Never tried. There are no written steps. **Done in Part F:** [BACKUP.md](../BACKUP.md) |
| Security review | The last one is from November, before accounts, POS, payments, points and emails |
| Browsers | Since DineFlow began, only the built-in one. Chrome and Edge were last used in November |
| Not everything by keyboard | A full online order and a full counter sale by keyboard only are still open from Phases 4 and 5 |
| Code check ("lint") | None. The master plan asks for one. There is no build step, so nothing to build |
| `tto_local` | 8 upgrades are waiting (`0025` to `0032`), so order pages on the local site fail |

## Part A: reliable checks and the test plan

- **The check "A REWARD AT THE COUNTER":** take the random codes out of the page before looking for "400". Then prove two things: it passes 500 times in a row, and it still fails when the balance really is on the page.
- **The checks that look for "0917"** get the same treatment, with one shared helper. "UNDO keeps today's sold-out marks" gets its own starting data, so it no longer depends on other checks.
- **A code check:** every PHP file with PHP's own check and every script with Node's. One command, no new packages. Only syntax is checked, not style.
- **`docs/testing/TEST_PLAN.md`:** every line of the master plan's acceptance list, how it is checked, and by which test or screen. It also has the levels for problems (see [What gets fixed](#what-gets-fixed)).
- **Baseline:** the full suite five times in a row, with the result in `docs/testing/TEST_RESULTS.md`.

## Part B: phone and tablet screens, and complete runs

- **A small script opens the real pages** in the installed Chrome and Edge, clicks through them and takes pictures. It stays in `tests/browser/`, without new packages, so it can be run again after every fix.
- **Three complete runs,** each with separate browser windows for the customer, POS and kitchen:
  1. An online order with an account and a reward: paid at the counter, made, picked up, then points and message.
  2. A guest order with one item taken off, a refund, and the customer's page.
  3. A counter sale with a customer's account and "Hand over now".

  After each run, the payment, points, messages, records and daily summary must agree.
- **Every page at the sizes below:** nothing wider than the screen, no text cut off, no error in the browser, and buttons large enough to tap (44 px).

| Screen | Sizes |
|---|---|
| Customer pages | 360, 390 and 430 px wide, and 768 px |
| POS and kitchen, tablet on its side | 1024 x 768, 1180 x 820 and 1280 x 800 |
| POS and kitchen, tablet upright | 820 x 1180: must work, doesn't have to be ideal |
| Owner and manager pages | 390, 768, 1180 and 1280 px |

- **Difficult content:** a long item name, 30 lines in one order, 25 tickets in the kitchen, text enlarged to 200%, and reduced motion.
- **By keyboard only:** a full online order and a full counter sale.
- **On paper:** the order slip as a print preview.
- **Layout evidence:** `docs/testing/LAYOUT_EVIDENCE.md` with the results and small pictures in `evidence/phase-10/`. Only made-up customers are used.

## Part C: bad connections and several people at once

- **A small go-between** sits between the browser and the site, and can make it slow, cut it, hold an answer back forever, or lose an answer after the server has saved. It is used only for testing.

| Situation | What must happen |
|---|---|
| Slow (about 1.5 Mbit/s, with delays of half a second) | Every step still works, and the buttons show that something is happening |
| Cut and back again | Each screen says so, says how old its information is, and catches up by itself within 15 seconds |
| An answer that never comes | No screen stays silent for good. This is the likely fault on the orders screen |
| An answer lost after saving: order, payment, refund, kitchen tap | Sending it again gives the same order or payment, never a second one |
| Double taps, the Back button, and loading the page again after sending | One order, one payment, and no button stuck on "Sending…" |
| Old tabs: signed out elsewhere, new password, role changed, tablet revoked, price changed, order already paid or handed over | Refused with a clear message, and nothing is saved |
| A tablet asleep for an hour, and a sign-in that ran out | Up to date after waking, or a request to sign in again |
| Two kitchen screens, two POS and the orders screen on the same orders, with a customer cancelling | One clear result each, and all screens agree within 10 seconds |

- **The offline helper (`/sw.js`):** first in Chrome and Edge with its error shown. If it works there, the fault belongs to the built-in browser, and that is written down. If not, find the cause and fix it. Then check that the offline page appears, and that no page with personal details is kept on the device.

PHP's test server answers one request at a time, so several run side by side on the same database.

## Part D: heavy use, payments and points

- **A script for heavy use that stays in the project** (`tests/load.php`). It places orders, pays, refunds, prepares, collects, uses rewards, invites and deletes accounts, all at once.
- **Afterwards everything is added up:** one payment for each sale, no refund above its payment, each points balance equal to its rows, no reward or card used twice, no message or email twice, and nothing reported by the site's own matching check.
- **A normal busy hour** (question 6) must finish without one error. A test far above that looks for the breaking point.
- **Error 1467, step by step:**
  1. Make it happen again, and save what the database says at that moment: which table, and who was waiting for whom.
  2. Test the first suspicion. The database gives this error when waiting for the next free number is broken off. The site tries again after two similar errors (1213 and 1020), but not after this one.
  3. If the cause is found, fix it there. If not, let the site also try again once after 1467, after proving that nothing was saved the first time. **Either way** the same test must then pass three times without a failed save.
- **Speed** with a year of generated orders: pages under 2 seconds, as in earlier phases.

## Part E: security

`docs/testing/SECURITY_CHECKLIST.md`, with a result and evidence for each line. It covers section 8 of the master plan and everything added since November.

| Area | What is checked |
|---|---|
| Permissions | Every route for every role again, now also through a real browser session. Someone else's order, payment, message, card or branch by changing the number in the address |
| Sign-in | Limits, a new session at sign-in, sign-out everywhere after a new password, reset links, shared tablets |
| Forms and pages | Every form without its security code. Scripts typed into every text field. Addresses that try to send someone to another site |
| Database | Every query with typed text uses safe parameters |
| Uploads | Files that pretend to be a photo |
| Secrets | The whole Git history, the pages, the records and the error log. No value is ever printed |
| Errors | A broken page tells the visitor nothing about the inside |
| Limits for each address | Sign-in, ordering, reward codes, invitations. Includes the café Wi-Fi case, with a suggestion for the Owner |
| Records | Refunds, voids, corrections, roles, devices and settings each leave a record that nobody can change |
| Personal details | What is stored, for how long, and that it is really gone after its time |
| **V4** | Locally: a visitor can't pretend to have another address. For Hostinger: the exact steps to find out which address PHP gets, and what to change if it's the CDN's |

This is a careful check by the same builder, not an independent test by a security company (question 7).

## Part F: backup, restore and closing

- **Two throwaway database servers** on other ports, never the one with `tto_local`. Both are stopped at the end.
- **Backup and restore:** make a café with a month of every kind of case, back it up **while orders are coming in**, and restore it on the second server. Then compare every table, the reports and the matching check, sign in, and place, pay and collect an order.
- **When things go wrong:** an upgrade that breaks halfway, and going back to the backup. A damaged backup file must be noticed before it replaces anything.
- **What isn't in the database** is part of the backup too: uploaded menu photos, and the server's settings with `REFERRAL_KEY`. Earlier notes say that Hostinger's backups leave out the folder with these settings.
- **What a restore brings back by mistake:**
  - accounts that customers deleted after the backup;
  - emails that were already sent but were still waiting in the backup, so emails must be off before the site opens again;
  - order numbers that would be given out twice.

  Each gets a tested step.
- **A copy of `tto_local`** is upgraded on the throwaway server first (question 4). The Owner upgrades the real one afterwards.
- **Closing:** the acceptance list of the master plan with a result for each line, the full suite, the browser runs and the list of known problems. All of it goes in `TEST_RESULTS.md`. The backup steps become the guide for Phase 11.

## Result of Part A

Built, tested locally and committed on `dineflow` (`f1c1df3`). **[Confirmed / Approved]** by the Owner on 30 Dec 2026. All numbers: [testing/TEST_RESULTS.md](../testing/TEST_RESULTS.md).

### What was built

- **One shared helper,** `withoutCodes()` in `tests/run.php`. It takes random codes and version numbers out of a page before a check looks for a short number.
- **9 checks use it:** "A REWARD AT THE COUNTER", 7 privacy checks that look for "0917" or "555", and one that looks for a customer's number.
- **"UNDO keeps today's sold-out marks"** starts with its own date.
- **The code check,** `php tests/lint.php`: every PHP file and every script, syntax only.
- **The [test plan](../testing/TEST_PLAN.md):** all 35 lines of the acceptance checklist, how each is checked and what is still open, the problem levels, and how to run everything.
- **A safety stop, not in the plan's list for Part A:** the suite refuses to start on `tto_local`, because it empties its database. The plan asks for this under "Risks".

### Checks

- **Code check and full suite, five times without a failure** (30 Dec 2026): each time 243 PHP files and 10 scripts without a mistake, and 290 passed, 0 failed, 0 skipped (289 checks before). Four of the five ran at the same time, each on its own database. A sixth full run with the ordinary command also passed.
- **Each of the 290 checks alone, and all in 15 shares:** the shares passed. Alone, 289 passed and one failed by chance. That one is fixed too, see "Good to know".
- **500 pages in a row** with new codes each time: no failure, for "400" and for "555". On the same pages the old checks would have failed between 7 and 20 times.
- **With the real balance and phone numbers put on the pages,** in a copy of the site, all 9 checks failed, as they should.
- **Planted mistakes in PHP files and a script** were all found by the code check.

### Good to know

- **No site code was changed,** and no critical or high problem was found.
- **A second cause of chance failures** came up on the way: made-up sticker campaigns had random names, which could also contain "555". They now have fixed names.
- **The new check** (290 instead of 289) tests the helper itself. A phone number, a balance or a payment reference is never taken out.
- **For the Owner (low):** the POS, the kitchen screen, the order slip and the team pages don't say that this is a demonstration business. Only customer pages do. The acceptance checklist asks for a clear label. A small line would change the look, so nothing was changed.
- **Five of the 35 lines have no automatic check,** or none for the main point: phone screens, tablet screens, backup, hosting and the label. Parts B and F cover the first three, Phase 11 the hosting, and the label needs your decision.

### Not checked

- Anything in a browser. That is Part B.
- Whether the code does the right thing: the code check finds only typing mistakes.
- Small scripts written inside a page, and the Python and PowerShell helper files. The code check doesn't read them.
- What can't be checked on this computer: see the [list](../testing/TEST_RESULTS.md#what-cant-be-checked-here).

## Result of Part B

Built, tested locally and committed on `dineflow` (`5920465`). **[Confirmed / Approved]** by the Owner on 30 Dec 2026. All numbers: [testing/TEST_RESULTS.md](../testing/TEST_RESULTS.md#part-b-screens-and-complete-runs-30-dec-2026). Pictures: [testing/LAYOUT_EVIDENCE.md](../testing/LAYOUT_EVIDENCE.md).

### What was built

- **A script that uses the real pages like a person,** `tests/browser/`, without new packages. It taps, clicks and types in the installed Chrome and Edge, measures each page and takes pictures. It can be run again after every fix.
- **It refuses** `tto_local`, and every address that isn't this computer. A new check in the suite makes sure of that.
- **Small fixes** in one stylesheet and the page of the order slip. No rule and no database change, and nothing looks different.

### Checks

- **The three complete runs passed in Chrome and Edge.** Payment, points, stickers, messages, records, daily summary and the customer's pages agreed after each one.
- **207 pages at four sizes each, in both browsers:** nothing wider than the screen, no text cut off, no browser error, and 44 px or more to tap, except for the small points below.
- **Difficult content:** a very long item name, 30 lines in one order, 26 tickets, text at 200% and less movement all work.
- **By keyboard only:** a full online order and a full counter sale. The mark that shows where you are was visible at every stop.
- **The order slip** fits on 58 mm, 80 mm and A4 in the print preview, on one sheet.
- **Code check and full suite:** 246 PHP files and 17 scripts without a mistake, and 292 passed, 0 failed, 0 skipped (290 checks before).

### What was fixed

| Level | What |
|---|---|
| Medium | With text at 200% on a phone, the home page's headline was cut off and the menu was too wide |
| Medium | The Team page was 10 px wider than a phone when its forms were open |
| Medium | Eight kinds of buttons and links reacted only in 24 to 41 px. Now it is 44 px |
| Low | The order slip caused a browser error each time, because its icon was missing |

### Good to know

- **No critical or high problem was found.**
- **For the Owner (low):** five small points, with a suggestion for each, in the [evidence](../testing/LAYOUT_EVIDENCE.md#for-the-owner). The first is that the reasons for a refund on the orders screen are 36 px high instead of 44.
- **The label "demonstration business"** on the POS, kitchen, order slip and team pages is still not decided, so it wasn't built.
- **For Part C:** when someone changes the kitchen's view twice within a second, the server answers "too many requests" once. The screen asks again by itself, and nobody sees it.

### Not checked

- **Firefox, and the engine of Safari (WebKit).** They need a download. The Owner agreed in the plan, but wants to see versions and sizes first. Lighthouse is for Part E.
- **A real phone, tablet and receipt printer.** See the [list](../testing/TEST_RESULTS.md#what-cant-be-checked-here).
- **Bad connections and several people at once.** That is Part C.

## Result of Part C

Built, tested locally and committed on `dineflow` (`09f7540`). **[Confirmed / Approved]** by the Owner on 31 Dec 2026. All numbers: [testing/TEST_RESULTS.md](../testing/TEST_RESULTS.md#part-c-bad-connections-and-several-people-at-once-31-dec-2026).

### What was built

- **The go-between,** `tests/browser/between.mjs`: slow, cut, never an answer, or an answer lost after saving. It is used only for testing.
- **Nine new parts in the browser script,** `tests/browser/bad.mjs`, one for each line of the plan and one for the offline helper. The same checks ran on the site before and after the fixes.
- **One small script for all screens,** `public/assets/js/net.js`: after 10 seconds an answer counts as lost, the screen says so, and it asks again every 3 seconds.
- **No rule and no database change.** New lines of text use the styles that were already there.

### Checks

- **157 of 157 new checks passed in Chrome and in Edge.** On the site as it was before, 26 went wrong.
- **Cut and back:** all five screens say so with the time of the last check, and were up to date within 3.1 seconds. The plan allows 15.
- **Lost answers, double taps and Back:** always one order, one payment, one refund, one step in the kitchen.
- **Old tabs:** all 13 kinds are refused with a clear message, and nothing is saved.
- **Two kitchens, two POS and the orders screen,** while the customer cancels: one clear result each time, and all team screens agree within 6 seconds.
- **The offline helper works in Chrome and Edge,** and no page with personal details stays on the device. The fault of Phase 6 belongs to the built-in browser of the tool used for building.
- **Part B again,** because scripts changed: 99 of 99 in both browsers.
- **Code check and full suite:** 246 PHP files and 20 scripts without a mistake, and 297 passed, 0 failed, 0 skipped (292 checks before).

### What was fixed

| Level | What |
|---|---|
| High | The orders screen could stop checking for new orders for good, without saying so |
| High | The POS said nothing when the Wi-Fi was on but had no internet |
| High | One tap without an answer blocked the order panel on the POS, without a message |
| Medium | The customer's order page never said that it had no connection |
| Medium | After a new password on another device, an open order was sent as a guest's, without points |
| Medium | After a lost answer: an empty order page, an error page in place of the orders screen, or an item in the order twice |
| Medium | Slow connection: an item was missing for someone who opened the order right after "Add" |
| Medium | A button stuck on "Sending…" after Back, and two drinks from one double tap on the POS |
| Medium | Some screens needed up to 23 seconds after a cut, and one POS page didn't notice that the sign-in had run out |
| Low | Buttons that didn't show that something was happening, and unclear words |

### Good to know

- **No critical problem was found.** Also before the fixes, no order, payment or refund was ever saved twice.
- **New on the screens:** a line about the connection on the order page, "Your order … was sent at …" on the empty order page for half an hour, and clearer words after being signed out.
- **The POS now asks the server every 5 seconds on all its pages,** before only on the list of open orders. That is how it knows that the internet is gone.
- **For the Owner (low):** three small points, with a suggestion for each, in the [results](../testing/TEST_RESULTS.md#for-the-owner).

### Not checked

- **Real Wi-Fi, a real phone and a real tablet.** The bad connection and the sleeping tablet were imitated on one computer.
- **Firefox and WebKit.** Still waiting for the Owner, as in Part B.
- **Heavy use.** That is Part D.

## Result of Part D

Built, tested locally and committed on `dineflow` (`56643bb`, `80629b6`). **[Confirmed / Approved]** by the Owner on 31 Dec 2026. All numbers: [testing/TEST_RESULTS.md](../testing/TEST_RESULTS.md#part-d-heavy-use-payments-and-points-31-dec-2026).

### What was built

- **The script for heavy use,** `tests/load.php`. It imitates many people at once, or a normal busy hour through the site's real pages, and then adds everything up. It refuses the site's own database and other computers. How to run it: [TEST_PLAN.md](../testing/TEST_PLAN.md#heavy-use).
- **Two new checks in the suite,** and one that covers the new script too.
- **No rule, look or database change.**

### Checks

- **A normal busy hour,** in real time: 60 of 60 orders, 15,545 pages and answers, no failure, and every total right. This was the second run. In the first, 3 of 40 online orders were refused because the earliest pickup time had just passed. That is the approved 15-minute rule, but the script's customers gave up there. Now they choose a new time, as a person would, and it is counted apart (3 times in the second run).
- **Heavy use:** 6,741 things in one minute, with 1,838 orders, 1,211 payments and 403 refunds. No failed save, and every total was right. A mistake put in on purpose was noticed by each of the 36 checks.
- **Breaking point:** above 16 people who never pause (more than 1,800 times a busy hour), about 1 save in 1,000 to 4,000 must be sent again. Also with 100 people nothing was half saved or counted twice; the site only got slower.
- **Error 1467:** the cause is found. 3,600 of 3,600 first orders were saved in three runs, and the error came in none of the runs.
- **Speed with a year of orders:** every page that customers and the team use daily opens within 0.1 seconds. Three full-year reports take 2.5 to 2.9 seconds, as the Owner accepted in Phase 9.
- **Code check and full suite:** 247 PHP files and 20 scripts without a mistake, and 299 passed, 0 failed, 0 skipped (297 before this part). No page or script of the site changed, so the browser checks weren't run again.

### What was fixed

| Level | What |
|---|---|
| Medium | Two new customers who placed their first order at the same moment: one could get an error page (1467) |
| Medium | Refunds of different sales at the same moment could block each other, and one ended in an error page |
| Medium | Two cashiers who asked a manager about the same payment at once: the second got an error page instead of the answer |

### Good to know

- **No critical or high problem was found.** Also before the fixes, nothing was half saved and no total was wrong.
- **The virus scanner** first removed the script, because it starts many copies of itself. The Owner made an exception for this one file. The suite now also starts it for a moment, so without the exception AVG may remove it again.
- **For the Owner (low):** in the two busy hours, 6 of 80 online orders had to be sent again because the earliest pickup time had just passed. The message doesn't say why. A clearer text was already on the list from Part C ([results](../testing/TEST_RESULTS.md#for-the-owner)).
- **For the Owner (low):** tidying up at sign-in can be put off to the next sign-in in very heavy use ([results](../testing/TEST_RESULTS.md#for-the-owner)).

### Not checked

- **Hostinger's speed and limits.** These numbers are for one computer. Phase 11.
- **The network and the browser** in the busy hour. The pages were asked for in the site's code, without Wi-Fi between them. Bad connections were Part C.

## Result of Part E

Built, tested locally and committed on `dineflow` (`1bdf18f`). **[Confirmed / Approved]** by the Owner on 1 Jan 2027. Every line with its evidence: [testing/SECURITY_CHECKLIST.md](../testing/SECURITY_CHECKLIST.md). All numbers: [testing/TEST_RESULTS.md](../testing/TEST_RESULTS.md#part-e-security-31-dec-2026-and-1-jan-2027).

This was a careful check by the same builder, not an independent security test.

### What was built

- **The security checklist,** with a result and evidence for each line of the plan, and the steps for V4 on Hostinger.
- **14 new checks in the suite** (`tests/VisitorSecurityTest.php`) and a new browser part, `safe`.
- **No rule, look or database change.** One new message, for a photo with too many pixels.

### Checks

- **Permissions:** 99 protected addresses for six kinds of visitor in real browsers, all as in the approved table. Other people's orders, cards and messages can't be opened by changing a number.
- **Typed scripts, strange input and fake photos:** none got through.
- **Secrets:** none in the whole Git history on this computer, the pages, the records or the database.
- **Personal details:** gone after their time, in every table.
- **Full suite and browsers:** 313 passed, 0 failed, 0 skipped (299 before this part). In Chrome and Edge, 26 of 26 security checks, and all 256 checks of Parts B and C again.

### What was fixed

| Level | What |
|---|---|
| Medium | Input that only a program can send ended in an error page and filled the error log |
| Medium | A very long email at team sign-in did the same |
| Medium | Emails and addresses of sign-in tries and asked links could stay longer than one day |
| Medium | A photo with very many pixels could end in an empty page |
| Low | The error log could hold a typed email address |
| Low | Two actions, changing an order's status and declining a refund request, didn't look at the branch. There is only one branch today |

### Good to know

- **No critical or high problem was found in the site.** One of the fixes was wrong at first and would have stopped pickups of some orders with an error. The full suite caught it before the commit.
- **For the Owner (medium): the café's own Wi-Fi.** Everybody on it shares one address. The sixth online order in 10 minutes has to wait, and a guest who guesses 20 passwords locks team sign-in there for 15 minutes. Two suggestions are in the [checklist](../testing/SECURITY_CHECKLIST.md#for-the-owner). They change approved rules, so nothing was built.
- **For the Owner (low):** six small points, in the same list.

### Not checked

- **Hostinger:** which address PHP gets (V4), HTTPS, and the rules in `.htaccess`. Phase 11.
- **GitHub:** whether it still keeps the old commit of 19 Nov 2026 with the staging password. That password was changed at the time.
- **An independent security test.**

## Result of Part F

Built, tested locally and committed on `dineflow` (`d417c58`). **[Confirmed / Approved]** by the Owner on 1 Jan 2027. The steps: [BACKUP.md](../BACKUP.md). All numbers: [testing/TEST_RESULTS.md](../testing/TEST_RESULTS.md#part-f-backup-restore-and-closing-1-jan-2027).

### What was built

- **A backup script,** `scripts/backup.php`: makes a backup while the café is open, checks it, restores it into a new database, and does the last steps. It isn't part of the website.
- **The written steps** for backups, upgrades and restoring. They are the guide for Phase 11.
- **A safer upgrade script:** a typing mistake no longer starts an upgrade, and when it stops halfway it says what to do.
- **A rehearsal,** `tests/restore.php`, and 4 new checks in the suite.
- **The site itself wasn't changed:** no page, rule, look or database change.

### Checks

- **Restored on a second server:** all 49 tables, the reports and the matching check were the same. Someone signed in, and an order was placed, paid and collected.
- **Backed up while orders came in,** fifteen times: each backup was the café exactly as it was at one moment.
- **A broken upgrade:** going back to the backup worked. **A damaged backup:** ten kinds, all noticed before anything changed.
- **What a restore brings back by mistake:** deleted accounts, waiting emails and used order numbers. Each really happened without the last steps, and not with them.
- **A copy of `tto_local`** was upgraded from 0024 to 0032 without a problem. The real one was only read.
- **The acceptance list:** 30 of 35 lines passed, 4 in part, and 1 (the real hosting) can only be done in Phase 11.
- **In real browsers:** all 15 parts in Chrome and Edge. Two checks went wrong now and then: once a tablet was back at the sign-in page, and twice the kitchen screen was too slow after a lost answer. Repeats passed, nothing was saved wrongly, but the causes aren't proven. To look at again in Phase 11.
- **Code check and full suite:** 0 mistakes; 317 passed, 0 failed, 0 skipped.

### What was fixed

No critical, high or medium problem was found in the site. The upgrade script started an upgrade whatever was typed after its name; that is fixed.

### Good to know

- **More than the plan asked:** a restore also brought back emails that customers had stopped, and team members and tablets without access. The last steps put that right too.
- **For the Owner (medium): the privacy page** should say that a deleted account stays in backups for up to 14 days. The wording is still a draft and is yours, so nothing was changed.
- **If the old database is lost completely,** nobody knows who deleted their account after the last backup. With a daily backup that is at most one day.
- **The list of known problems** is in the [results](../testing/TEST_RESULTS.md#known-problems).

### Not checked

- **Hostinger:** whether the scripts may run there (SSH, D5), its own backups, and speed. The list for Phase 11 is in [BACKUP.md](../BACKUP.md#for-phase-11).
- **Daily backups by themselves,** and deleting them after 14 days. Nothing does this yet; it belongs to the hosting.
- **The other points of the plan** that need real devices, emails or people: the [list](../testing/TEST_RESULTS.md#what-cant-be-checked-here).

## How each task of the master plan is checked

| Task in the master plan | Part | How | Passed when |
|---|---|---|---|
| Unit, integration and complete tests | A, B | Full suite five times; three complete runs in real browsers | No failure, also not by chance |
| Customer phone layouts | B | Every page at 360 to 768 px, in Chrome and Edge | Nothing cut off or wider than the screen |
| POS and kitchen on a tablet on its side | B | Three tablet sizes with difficult content | All steps possible without scrolling sideways |
| Slow network | C | Slowed down through the go-between | Every step works, nothing saved twice |
| Disconnect and reconnect | C | Cut for 10 seconds and for 5 minutes, on each screen | The screen says so, then catches up by itself |
| Stale tabs | C | Old forms sent after each kind of change | Refused with a clear message |
| Duplicate sends | C, D | Double taps, Back, lost answers, two processes | One order, payment or reward |
| Several staff at once | C, D | Five team screens; then heavy use by script | All screens agree, and every total is right |
| Permission limits | E | Every route and role; other people's numbers in the address | Every attempt refused on the server |
| Payments and loyalty counted once | D | Everything added up after heavy use | No difference anywhere |
| Backup and restore | F | From one throwaway server to another | Every table and report is the same |
| Fix critical and high problems | All | See below | None left open |

## What gets fixed

| Level | Meaning | Example | What happens |
|---|---|---|---|
| Critical | Money, points or personal details can go wrong, or nobody can order | A payment counted twice | Work stops. Fixed first, with a new check |
| High | Part of the café can't work, or staff miss something, without a warning | The orders screen stops without saying so | Fixed in the same part, with a new check |
| Medium | Annoying, with a way around it | One order in a thousand must be sent again | Question 1 |
| Low | Looks or wording | An uneven margin | Listed |

After a fix, the related checks run again, and the full suite runs before each commit. A fix that needs a new rule, a new look or a database upgrade is shown to the Owner first. The next free upgrade number is `0033`; none is planned.

## What can't be checked here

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

These go on a list in `TEST_RESULTS.md`, so Phase 11 can start with it.

## Files

- **New documents:** `docs/testing/TEST_PLAN.md`, `TEST_RESULTS.md`, `SECURITY_CHECKLIST.md` and `LAYOUT_EVIDENCE.md`. Pictures in `evidence/phase-10/`.
- **New test files:** `tests/lint.php`, `tests/load.php` and `tests/browser/`. None of them belongs to the website, so none is ever uploaded.
- **Changed tests:** `VisitorRewardTest.php`, `TeamCatalogTest.php` and the checks that look for "0917".
- **Site code** changes only for a problem that was found and proven first. Likely places: `public/assets/js/staff.js`, `ops.js`, `site.js` and `pwa.js`, and `Order/OrderService`.
- **Database:** no upgrade planned.

## Not in this phase

- New features, a new look, or a different way of updating the screens.
- Working without a connection. The screens only have to say so clearly and recover.
- Hosting, deployment, guides for the team, and real emails (Phase 11).
- Switching on points, stickers, invitations or emails. They are on only in the throwaway databases.

## Risks

- **A fix breaks something else.** Small fixes, each with its own check, and the full suite before every commit.
- **Tests that depend on timing fail by chance.** They wait for a result, not for a number of seconds, and must pass five times in a row.
- **The cause of 1467 stays unknown.** Then the site tries again by itself, and the limit is written down.
- **Results differ on Hostinger.** The scripts are kept, so they can run against the test address in Phase 11.
- **A test touches real data.** Every script refuses `tto_local` and any address that isn't this computer.

## Questions for the Owner

"Yes to all" is enough if you agree with the suggested answers.

| # | Question | Suggested answer |
|---|---|---|
| 1 | **Which problems may be fixed without asking you each time?** | All critical and high ones. Medium ones too if the fix is small and changes no rule, look or database. The rest is listed for you |
| 2 | **May free test tools be downloaded to this computer?** Lighthouse (speed, and use by people with a disability) and Playwright's test versions of Firefox and WebKit, the engine that Safari is built on | Yes, from their official sources, in a folder outside the project, and removed at the end. You get the versions and sizes before the download. Without them, only Chrome and Edge are tested |
| 3 | **Will you try the site on your own phone and tablet?** | Yes, with a list of about 15 steps, in Phase 11 on the test address. The offline page needs a secure address (https), which this computer doesn't have |
| 4 | **Your local database `tto_local`:** may a copy be used to test the upgrade? | Yes. The copy is deleted at the end of Part F. Then you run the upgrade yourself, with a tested backup in hand |
| 5 | **Backups in real use:** how often, and how long are they kept? | Every day, kept for 14 days, and one before each upgrade. This is a demo setting. A deleted customer stays in old backups for up to 14 days, and the privacy page would have to say so |
| 6 | **How busy must the café be able to get?** | 60 orders in an hour, 5 team screens and 30 customers with their order page open. This is a demo figure for a small café |
| 7 | **Is a security check by Claude enough?** | Yes for this demonstration. Before real customers use it, have someone independent look at it as well |

Two earlier questions don't stop Phase 10, but they do stop Phase 11: whether SSH can be turned on (D5), and a separate test address and database (D2).

## Finished when

- No critical or high problem is known to be open.
- The three complete runs pass in Chrome and Edge.
- The code check and the full suite pass five times in a row.
- The restored café is the same as the original.
- `docs/testing/` has the plan, the results, the security checklist and the layout evidence, including what failed and what couldn't be checked.
- The Owner has approved each part.
