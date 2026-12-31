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

## Part C: bad connections and several people at once (31 Dec 2026)

Chrome 159.0.8154.113 and Edge 159.0.4402.78, opened by `tests/browser/run.mjs`. A small go-between made each window's connection slow, cut it, held answers back or lost them. Each part had its own throwaway café.

The same checks first ran in Chrome on **the site as it was before Part C** (commit `d5f2778`). "Before" shows how many went wrong there. A part that couldn't go on stopped early and counts as one more, so the real number can be higher. Two checks for orders that were already handed over came later and didn't run there.

| Part | Before | After, Chrome | After, Edge |
|---|---|---|---|
| Slow (1.5 Mbit/s, half a second delay) | 2 wrong | 7 of 7 | 7 of 7 |
| Cut for 10 seconds and for 5 minutes, five screens | 6 wrong | 21 of 21 | 21 of 21 |
| Answers that never come | 10 wrong | 27 of 27 | 27 of 27 |
| Answers lost after saving | 4 wrong | 15 of 15 | 15 of 15 |
| Double taps, Back, loading again | 2 wrong | 17 of 17 | 17 of 17 |
| Old tabs | 1 wrong | 15 of 15 | 15 of 15 |
| Asleep for an hour, and sign-ins that ran out | 1 wrong | 11 of 11 | 11 of 11 |
| Two kitchens, two POS and the orders screen at once | 0 wrong | 34 of 34 | 34 of 34 |
| The offline helper, and what stays on the device | See below | 10 of 10 | 10 of 10 |
| **Part C together** | **26 wrong** | **157 of 157** | **157 of 157** |
| Part B again: complete runs, pages, difficult content, keyboard, slip | | 99 of 99 | 99 of 99 |

| Suite before the commit | Result |
|---|---|
| Code check | 246 PHP files and 20 scripts, 0 with a mistake |
| Full suite, in 15 shares, about 5 minutes | 297 passed, 0 failed, 0 skipped |

**Also before Part C, nothing was ever saved twice.** Sending an order, a payment or a refund again always gave the same one. The problems were in what the screens said and did.

Pictures: [the customer's page](../../evidence/phase-10/cut-customer.jpg) and [the POS](../../evidence/phase-10/cut-pos.jpg) without a connection, [the order page after a lost answer](../../evidence/phase-10/lost-back.jpg), and [the offline page](../../evidence/phase-10/offline.jpg).

### How long it takes

Seconds, Chrome and Edge together. "Says so" is counted from the moment the connection is gone, "up to date" from the moment it is back.

| Screen | Cut: says so | Cut: up to date (at most 15) | No answers, no error: says so |
|---|---|---|---|
| Customer's order page | 9.0 to 9.6 | 2.8 to 3.1 | 20.0 |
| POS, open orders | 0.1 to 4.5 | 0.1 to 3.0 | 12.4 to 12.9 |
| POS, new order | 2.3 to 4.5 | 0.9 to 2.4 | 12.6 to 12.8 |
| Kitchen | 2.1 to 3.8 | 0.6 to 3.1 | 13.2 to 13.3 |
| Orders screen | 1.8 to 3.8 | 0.4 to 1.2 | 14.3 to 14.4 |

Before Part C, the orders screen needed 20.3 seconds after a cut of 5 minutes. The customer's page and the POS page for a new order never said anything.

**Several people at once:** all team screens agreed within 6 seconds each time. Sometimes the customer was first, sometimes the kitchen; there was always one clear result. The customer's page asks every 10 seconds (approved rule), so once it changed after 10.5 seconds. Before the check was split into team and customer, three rounds in one busy Edge run took 10.6 to 12.8 seconds for all screens together.

### The offline helper (`/sw.js`)

- **It works in Chrome and Edge.** It registers, shows the offline page with its own look, and "Reload" brings the page back.
- **The fault of Phase 6 belongs to the browser that is built into the tool used for building.** There, registering fails with "An unknown error occurred when fetching the script", without any request reaching the server. The same file loads normally. Nothing to fix in the site.
- **No page with personal details stays on the device.** A customer and a manager used the same browser, and afterwards its whole folder was searched for their names, email and number. The site had stored only the offline page and its own files.
- **The browser itself remembers what people type** in fields, like any browser: email, name and number. A page can't turn that off for certain. See [For the Owner](#for-the-owner).

### Failures along the way

**Problems in the site** (all fixed, with new checks):

| What | Level | Found by |
|---|---|---|
| **Orders screen:** after one answer that never came, it stopped checking for good, without saying so. A new order could be missed | High | Answers that never come |
| **POS:** with Wi-Fi without internet, the open orders and the page for a new order said nothing | High | Answers that never come |
| **POS:** one tap without an answer blocked the order panel, without a message. Later taps did nothing | High | Answers that never come |
| Customer's order page: never said that it had no connection, and stopped for good after one missing answer | Medium | Cut, answers that never come |
| A customer whose password was changed elsewhere: the order was sent as a guest's, without points | Medium | Old tabs |
| Orders screen: after a lost answer, the browser's error page took its place, and the tap was sent again | Medium | Answers lost |
| After a lost answer, the Back button led to an empty order page, without a word about the order that was saved | Medium | Answers lost |
| Chrome sends a tap again by itself when a connection drops. An item was then in the order twice, on the menu and on the POS | Medium | Answers lost |
| Slow connection: tap "Add", then open the order at once, and the item was missing | Medium | Slow |
| Back button after sending: the button stayed on "Sending…" | Medium | Double taps, Back |
| POS: a double tap on "Add to order" added two drinks | Medium | Double taps, Back |
| POS, new order: didn't notice that the sign-in had run out | Medium | Asleep |
| After a cut, the orders screen took 20.3 and the kitchen up to 22.9 seconds to be up to date | Medium | Cut, answers that never come |
| Two POS windows with one sign-in asked at the same moment. The server refuses one of them, and it could be the same one every time, so its list stopped | Medium | Several people at once |
| Slow connection: three buttons didn't show that something was happening | Low | Slow |
| The page for sending news waited without a limit | Low | New check in the suite |
| "Nothing was saved" on the POS could be wrong when an earlier press did get through. Now: "nothing was sent" | Low | Answers that never come |

**My own mistakes while fixing,** found by the checks before the commit:

| What | Found by |
|---|---|
| Two quick taps on "Add" for two pastries gave one | Complete run 1 of Part B, in Chrome. There is now a check for it |
| Because the POS now asks on every page, two windows were in each other's way more often (see above) | Several people at once |
| The value "5 seconds" was written in another way than a check in the suite expects | First full suite: 296 passed, 1 failed. The script was changed, not the check |

**Problems in the script,** not in the site:

| What happened | Cause | What was done |
|---|---|---|
| The first times for "up to date" after a cut were too good | A missing `await`, so the check didn't look | Corrected, and run again on both versions |
| Tablets that woke up did nothing | The window stayed hidden for the browser | The window is now really put away and shown again |
| A part stopped for 14 minutes | Chrome answers no test commands while it waits for a page | The page writes it down itself. There is now a limit of 60 seconds |
| Pressing a payment again did nothing, 2 times in about 60 | The script stopped the page's own question to the server at that moment. The POS then refused the press, with a message, as it should | Proven by forcing that moment. The script now waits until the connection is back |
| "Send order" was refused once in both browsers | It was exactly 1:30 AM, and the chosen pickup time had just passed | The script chooses a new time, like a person |
| One page was measured 980 px wide, once, in Chrome | Probably measured before the phone size was set. It didn't happen in the complete repeat | Part run again: 12 of 12 |
| A sign-in page came too late, once, in Edge | The computer was too busy | Part run again |

## Part D: heavy use, payments and points (31 Dec 2026, not finished)

Error 1467 is found and fixed, and the speed with a year of orders is measured. **Still to do:** the heavy use, adding everything up afterwards, the busy hour and the breaking point (see [What stopped](#what-stopped)). Measured on a separate throwaway database server.

### Error 1467

**The cause:** the first order of two new customers at the same moment. The first order makes the customer's points account.

1. Both look for an account that isn't there yet. The database then locks the place where new accounts come, for both.
2. One takes the table's next free number and waits for the other's place. The other waits for the number. Neither can go on, so the database stops one of them.
3. Because that one was waiting for a number, the database calls it 1467 and not 1213. The site tries again after 1213, but not after 1467.

The first suspicion was right. It has nothing to do with how busy the café is in total, only with new customers at the same moment.

| Test | Result |
|---|---|
| The site's old statements, two at the same moment, on separate test tables | 1467 in 20 of 20 rounds. The failed one had saved nothing, and the database had already undone it |
| The same with an ordinary new row | 1213 in 20 of 20 rounds, the kind the site tries again |
| New check in the suite, on the old code | Failed: the second order waits for the first |
| New check, with only one half of the fix | Failed both times: once on the waiting, once with "expected 1213, got 1467" |
| New check, with the whole fix | Passed 3 of 3, and again in the full suite |

**The fix,** in two halves:

- **The points account is made just before the order is saved,** in a step of its own. New customers no longer wait for each other.
- **Elsewhere** (a correction, a sticker card, an invitation) it is made with an ordinary new row. If two still collide, the site tries again by itself.

No rule, screen or database change. The new check is "FIRST ORDERS AT THE SAME MOMENT" in `tests/VisitorPointsTest.php`.

**Code check and full suite:** 246 PHP files and 20 scripts, 0 with a mistake. 298 passed, 0 failed, 0 skipped, in 15 shares in 5 minutes.

### Speed with a year of orders

36,500 orders (100 a day, 302 customers) made one after another by the site's own code, with 36,172 payments, 1,369 refunds and 169,413 activity records. Each page was opened six times in the site's code, without a browser or network. The first time isn't counted, and the table shows the slowest of the other five.

| Page | Time |
|---|---|
| Menu, order, account, points, messages and invitation pages | At most 0.06 s |
| Orders screen, POS and kitchen, with what they ask every few seconds | At most 0.08 s |
| Payments, daily summary and activity: a day of 100 orders, or a search in the year | At most 0.06 s |
| Every report for a month | At most 0.4 s |
| Items and groups, and discounts and loyalty, for a year | 0.4 and 0.6 s |
| **Overview, sales report and preparation times, for a year** | **2.5, 2.5 and 2.9 s** |

**Three full-year reports take longer than 2 seconds,** as in Phase 9. The Owner knew this when approving Phase 9 and asked for no change, so nothing was changed. The downloads weren't timed again; their code is the same as in Phase 9.

**Added up over the whole year:** the matching check reports nothing, all reports give the same totals, and no points balance or sticker card differs from its rows. Saving an order stayed equally fast from the first to the last. These orders were made one at a time, so this says nothing about heavy use.

### What stopped

The virus scanner on this computer (AVG) removed `tests/load.php` during its first run and put it in quarantine, as "IDP.Generic". That name means that the behaviour looked suspicious, not that a known virus was found. The script starts many copies of itself to imitate a busy café, which is the probable reason. Nothing in the scanner was changed, and nothing was taken out of quarantine. The script waits for the Owner's choice.

### Failures along the way

| What happened | Cause | What was done |
|---|---|---|
| First fix: the points account was made when a customer registers. Full suite: 297 passed, 1 failed ("REMINDERS") | It changed what the site keeps for customers who never collected points | Taken out. The account is now made just before the first order. The check was not changed |
| The new check failed on correct code | It deleted accounts to imitate customers from before. The database still counts a deleted row for a while | It now adds customers who never had an account |
| After the second fix, the new check no longer noticed the old statement | Orders don't use that path any more | It now tests it with two corrections of points |
| The Payments page was first timed on a day without payments | It shows one day or a search, not a period | Timed again on a day with 100 orders, and with searches |

## Known problems

No critical problem was found in Parts A, B and C, nor in what is done of Part D, and no high one is open. The problems listed in the [plan](../phases/PHASE-10.md#gaps-found) for Parts D to F are still open.

## For the Owner

| Level | What | Suggestion |
|---|---|---|
| Low | Only customer pages say "Concept project / demonstration business". The POS, the kitchen screen, the order slip and the team pages don't. The acceptance checklist asks for a clear label (S9) | One small line on these pages. It changes the look, so it needs your yes. Not built in Part B |
| Low | A browser remembers what is typed in fields. On a shared tablet, a customer's email or number can appear as a suggestion | On the café's own tablets, turn off "Save and fill addresses" and saving passwords in the browser. For the setup list of Phase 11 |
| Low | The customer's order page asks every 10 seconds, so it can be half a second later than the 10 seconds in the plan. The team's screens agree within 6 | Leave it. Asking more often is a change of an approved rule |
| Low | When the earliest pickup time passes while the order page is open, the page says "Choose a pickup time from the list", not why | Words like "That pickup time has passed. Choose another one." Not built, because it isn't about the connection |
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
