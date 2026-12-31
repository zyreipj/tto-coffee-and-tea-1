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

## Part D: heavy use, payments and points (31 Dec 2026)

**All totals were right in every heavy run, and the second normal busy hour finished without a failure.** The first one had 3 refused orders. Two medium problems were found under heavy use and fixed, besides error 1467. No critical or high problem was found.

Everything ran on one computer with 8 processor cores, with a separate throwaway database server and normal database settings. How to run it again: [TEST_PLAN.md](TEST_PLAN.md#heavy-use).

### Heavy use

16 people at once, each in a process of their own, without pauses: ordering, paying, refunding, preparing, collecting, using rewards and full cards, inviting friends, deleting accounts, and sending the same form twice. In one minute that is about as many orders as the café has in a month of 60 a day.

| Run | Done | Orders | Failed | Totals that were wrong |
|---|---|---|---|---|
| 1, before the fixes, 45 seconds | 6,147 | 1,518 | 3 | 0 of 34 |
| 2, after the fixes, 60 seconds | 5,984 | 1,864 | 1, a mistake in the script | 0 of 34 |
| 3, with the corrected script, 60 seconds | 6,741 | 1,838 | **0** | **0 of 35** |

Run 3 also had 1,211 payments, 403 refunds, 145 invited friends and 488 emails, written to files only. Half of everything was done within 0.04 seconds, and 95 of 100 within 0.3.

**First orders at the same moment** (error 1467): three runs with 10 new customers at once, 120 times each. **3,600 of 3,600 saved,** three runs in a row without a failed save. 1467 came in none of the runs of this part.

**Do the checks notice a mistake?** After run 3, one mistake for each check was put into the throwaway database, like a second payment, a refund that is too high, or a card used twice. All 36 checks noticed theirs. (There are 36 since the reports and the loyalty report count apart.)

### What went wrong, and the fixes

| Level | What | Why | Fix |
|---|---|---|---|
| Medium | 2 of 287 refunds ended in an error page. Nothing was saved, and sending it again would have worked | Before a payment's first refund, the site also locked the place where refunds of other payments come. Two refunds could then block each other, and twice in a row was too much | That extra lock is gone. The order and the payment are already locked, so two refunds of one payment still wait for each other |
| Medium | Two cashiers asked a manager about the same payment at the same moment. The second got an error page instead of "A manager was already asked about this payment." | One small thing was read before the lock, so what was read afterwards could be out of date | It is now read earlier, as when taking a payment |

No rule, look or database change. The new check is "REFUNDS OF TWO SALES" in `tests/VisitorVoidTest.php`. It failed without either fix, and passed 3 of 3 with both. "TWO REFUNDS at the same moment never give back more than was paid" still passes.

### A normal busy hour

60 minutes in real time, through the site's real pages: 60 orders, two POS, two kitchen screens, the orders screen, a manager, and 30 customers with their order page open. It ran twice.

| Run | Orders | Pages and answers | Failed | Had to choose a later time | Middle | 95 of 100 within | Slowest | Totals that were wrong |
|---|---|---|---|---|---|---|---|---|
| 1, 9:00 to 10:03 PM | 57 of 60 | 15,535 | **3** | not counted | 0.01 s | 0.04 s | 0.2 s | None, but the 3 refused orders were missing |
| 2, 10:08 to 11:11 PM | **60 of 60** | 15,545 | **0** | 3 | 0.01 s | 0.04 s | 0.9 s | **0 of 36** |

**The 3 refused orders of run 1** weren't caused by the busy hour. A pickup time must be at least 15 minutes ahead. Someone opens the form at 9:14:39, when 9:30 is the earliest time, and sends it at 9:15:09. By then 9:30 is too close, so the site refuses it. This was repeated with a fixed clock: the basket and the name stay, the page shows new times, and sending it again works.

**What changed for run 2:** only the script. After this one refusal its customers now choose a new time and send the order again, once, as a person would. Run 1 gave up there. These cases are counted apart, and every other refusal is still a failure: with a sold-out item it was counted as one. No page or rule of the site changed. So 6 of 80 online orders in the two hours needed a second try. Whether that should be better is a question [for the Owner](#for-the-owner).

Every order was made and handed over, and there were no deadlocks and nothing in the error log.

### The breaking point

The same as heavy use, 25 seconds for each step.

| People at once | Orders an hour | Failed | Middle | 95 of 100 within | Totals that were wrong |
|---|---|---|---|---|---|
| 8 | 125,000 | 0 of 3,352 | 0.02 s | 0.2 s | 0 of 36 |
| 16 (run 3 above) | 110,000 | 0 of 6,741 | 0.04 s | 0.3 s | 0 of 35 |
| 32 | 154,000 | 1 of 3,571 | 0.1 s | 0.7 s | 0 of 36 |
| 64 | 160,000 | 5 of 3,899 | 0.2 s | 1.6 s | 0 of 36 |
| 100 | 164,000 | 3 of 3,953 | 0.3 s | 2.5 s | 0 of 36 |

- **The first failed save comes between 16 and 32 people who do things without a pause.** That is more than 1,800 times the busy hour of 60 orders.
- **What fails:** two or more people are in each other's way twice in a row, and the site tries again only once. The person sees an error page, nothing is saved, and sending it again works.
- **It never broke down.** Above 32 people it only gets slower: this computer does about 150 things a second.
- **Not fixed,** because no café comes near it.
- **The orders screen** takes a second when more than 600 orders are open. In the busy hour it opened in 0.1 to 0.15.

These numbers are for this computer. Hostinger has its own limits, so they are measured again in Phase 11.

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

After this fix the full suite had 298 passed, 0 failed.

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

### Code check and full suite

247 PHP files and 20 scripts, 0 with a mistake. **299 passed, 0 failed, 0 skipped,** in 15 shares in about 6 minutes, after the last change to the script. No page or script of the site changed, so the browser checks weren't run again.

"BROWSER CHECKS and heavy use refuse…" now also checks that `tests/load.php` refuses `tto_local` and databases on other computers.

### The virus scanner

AVG removed `tests/load.php` during its first run and put it in quarantine, as "IDP.Generic". That name means that the behavior looked suspicious, not that a known virus was found. The script starts many copies of itself, which is the probable reason. The Owner made an exception for this one file, and it ran only from that place.

### Failures along the way

| What happened | Cause | What was done |
|---|---|---|
| First fix: the points account was made when a customer registers. Full suite: 297 passed, 1 failed ("REMINDERS") | It changed what the site keeps for customers who never collected points | Taken out. The account is now made just before the first order. The check was not changed |
| The new check failed on correct code | It deleted accounts to imitate customers from before. The database still counts a deleted row for a while | It now adds customers who never had an account |
| After the second fix, the new check no longer noticed the old statement | Orders don't use that path any more | It now tests it with two corrections of points |
| First heavy run: all 194 invitations were refused | The script passed on the wrong customer number, so invitations weren't tested | Corrected. The script now says so when something never works |
| Second heavy run: error 1062 on a points correction | The script sent the same form for two different customers, which no page can do | The script now uses one customer for each form |
| Third heavy run: one line in the site's error log | Tidying up at sign-in was broken off by a collision. The site skips it then, and does it at the next sign-in | Counted apart. In the list [for the Owner](#for-the-owner) |
| After planting mistakes, the script stopped at the site's matching check | Two rewards on one order, which the real database doesn't allow | One check that stops no longer hides the others |
| The Payments page was first timed on a day without payments | It shows one day or a search, not a period | Timed again on a day with 100 orders, and with searches |

## Part E: security (31 Dec 2026 and 1 Jan 2027)

**No critical or high problem was found in the site.** Seven smaller ones were fixed, each with a check. One of the fixes was wrong at first and would have broken picking up orders; the full suite caught it before anything was committed.

Every line, with its evidence: [SECURITY_CHECKLIST.md](SECURITY_CHECKLIST.md). It is a careful check by the same builder, not an independent security test. Everything ran on this computer, with a separate throwaway database server.

### What was tried

| What | How much | Result |
|---|---|---|
| Strange input in every field of every form | 4,365 requests to 77 addresses | About 85 error pages before the fix, 0 after |
| Strange addresses and words after the question mark | 4,376 requests, and 35,900 in an earlier, longer run | No error |
| Scripts saved in every place that holds typed text | 31 places, 522 pages, six kinds of visitor | Always only words. Two places are never shown |
| Every protected address for six kinds of visitor, in a real browser | 594 answers in each browser | As in the approved table |
| Every form without its code, as the signed-in owner | 77 addresses | All refused |
| Each change by the team leaves a record | 35 addresses | All do |
| Personal details after their time | 22 places, then every text column of every table | Nothing left |
| Files that pretend to be a photo | 11 kinds | All refused |
| Queries made of pieces | 104 of 363, read one by one | None contains typed text |
| The whole Git history | 1,871 objects | No secret |

### Do the checks notice a mistake?

Thirteen mistakes were put into copies of the site, never into the site itself. **Ten were noticed at once:** an unescaped phone number, a query with typed text in it, missing tidying, a believed made-up address, a missing record, a photo that isn't checked, the same session number after signing in, a readable tablet cookie, pages that the browser keeps, and scripts allowed in pages.

**One slipped past the new browser check:** a page that asks for the wrong permission. The check took its expectation from the same list as the site. The suite noticed that case, but wouldn't have noticed every mix-up between the owner's and the manager's pages. So there is now a fixed list of all 145 addresses, "WHO MAY OPEN WHAT". It noticed the last two mistakes: an owner's page that the manager could open, and one that was public.

### In real browsers

Chrome 159.0.8154.113 and Edge 159.0.4402.78, each part with its own throwaway café.

| Part | Chrome | Edge |
|---|---|---|
| New: security (`safe`), run twice in each browser | 26 of 26, twice | 26 of 26, twice |
| Part C again: bad connections and several people at once | 157 of 157 | 157 of 157 |
| Part B again: complete runs, pages, difficult content, keyboard, slip | 99 of 99 | 99 of 99 |

The parts of B and C ran in both browsers after the last change to the site. After that, the script of the browser checks itself changed once (see below), so each of them ran once more, in one of the two browsers: 256 of 256.

### Code check and full suite

248 PHP files and 21 scripts, 0 with a mistake. **313 passed, 0 failed, 0 skipped,** in 15 shares in about 6.5 minutes. It was 299 before this part.

### Failures along the way

| What happened | Cause | What was done |
|---|---|---|
| **First full suite: 301 passed, 11 failed** | A mistake in one of the fixes. An order's status is read a second time after a refused change, and that second question wasn't changed with the first. "Picked up" for an unpaid order would have ended in an error page | Corrected. The next full suite had 312 passed, 0 failed. The checks weren't changed |
| The new browser part couldn't start just before and just after midnight | Its test café has orders from up to 50 minutes ago, and at that time the café was closed | It now says so and refuses before 0:51, like `pages`, `hard` and `paper`. Run after that |
| The browser part stopped at the menu | Its own earlier requests as the owner had also paused online orders | It now starts with a fresh café after those |
| First real run of the browser part: one of 26 went wrong in Edge, and in Chrome it stopped before the end | Edge: a refused page came without its text. PHP's small test server sends about 1 in 400 pages empty (16 of 6,000 in a separate test), with the right status. The page was refused as it should be. Chrome: the script went on before the server had saved the item in the basket | The go-between of the browser checks asks again for an empty page, and the script waits for the answer. Then 4 of 4 runs passed |
| The browser part stopped three more times | Mistakes in the script, like waiting for a question that only the POS and kitchen ask before signing out | Corrected |
| Several mistakes while writing the new checks in the suite | Wrong sample values, and a tablet's "last seen" time counted as a change | Corrected in the checks. No check of an earlier part was changed |

## Part F: backup, restore and closing (1 Jan 2027)

**A backup made while the café was busy was restored on a second server, and every table and report was the same.** No critical or high problem was found. The site itself wasn't changed: Part F adds a backup script, makes the upgrade script safer, and adds the written steps in [BACKUP.md](../BACKUP.md).

Everything ran on this computer, on two throwaway database servers that are removed now. How to run it again: [TEST_PLAN.md](TEST_PLAN.md#backup-and-restore).

### Backup and restore

| What | Result |
|---|---|
| **A month's café,** with something in all 49 tables: 2,057 rows, 109 orders, 26 Nov to 1 Jan | Every row, every table's structure and next number, every report and the matching check were the same on the second server |
| **Fifteen backups while orders came in** | Each was the café exactly as it was at one moment. 9 to 17 changes were saved during each backup, 4 to 7 of them before that moment |
| **Used again after the restore** | The old passwords and the registered tablet still worked. An order was placed, prepared, paid and collected, and gave its points. By script, and once by hand in a real browser (TTO-0111) |
| **Three backups during heavy use,** 16 people at once | Made in 2.7 to 4 seconds while 1,922 orders came in; no order failed. All three load, and the adding-up of the heavy use agrees, except for what happened after the backup's moment. In a second run with two backups, 3 orders were picked up without a payment that counts. Their payment had just been voided and was still to be paid again, so that is right too |
| **The café after heavy use:** 1,922 orders, 29,282 rows | The same after a restore. 3.3 MB, made in 0.8 seconds, loaded and compared in 3.3 |

### What a restore brings back by mistake

First it was shown that each mistake really happens without the last steps: one deleted account was back, three emails went out twice, and one order number was given out twice. With the last steps:

| What | Result |
|---|---|
| Accounts deleted after the backup | Deleted again. The name, email and number are in no table |
| Emails that were waiting in the backup, but sent since | Emails are off, and the waiting ones are off the list. Also after switching emails on again, nothing went out twice |
| Order numbers | The next one was TTO-0114, after TTO-0113 in the old database. Without the old database it was TTO-1110 |
| Not in the plan, but found: emails that customers stopped, and team members and tablets that lost their access | Stopped and taken away again |
| The last steps a second time | Change nothing. Once the restored site has taken an order, they are refused |

### When things go wrong

| What | Result |
|---|---|
| **A damaged backup,** 10 kinds: one letter changed, cut off, empty, a missing photo, no settings, no list | All noticed, by "check" and by "restore", while the new database was still empty |
| **An upgrade that breaks halfway** | The café couldn't sell any more, and trying the upgrade again didn't help. After restoring the backup, every row, table and report from before was back, and it sold again |
| **Mistakes in the command,** 8 kinds, like the wrong database or another `REFERRAL_KEY` | All refused with a reason. Nothing changed |
| **Another `REFERRAL_KEY`** | Without this refusal, a friend who was rewarded, left and came back is rewarded a second time |
| **No settings file,** which is how the site is closed during a restore | Pages say that something went wrong, and give nothing away |

### The copy of `tto_local`

It was at upgrade 0024. The copy went from 0024 to 0032 on the throwaway server without a problem. Every old row stayed the same: 10 orders, no customers. All 19 pages that were tried open, and the matching check finds nothing. Points, stickers, invitations and emails are off. `tto_local` itself was only read: its contents had the same check number before and after. The copy and its backup are deleted. The steps for the real one: [BACKUP.md](../BACKUP.md#your-own-local-database).

### In real browsers

Chrome 159.0.8154.113 and Edge 159.0.4402.78, all 15 parts, four groups side by side, each with its own throwaway café.

| | Chrome | Edge |
|---|---|---|
| Full run | 281 of 282 passed | Run 1 broke off, everything else passed |
| The part that went wrong, repeated | 36 times: 35 passed, 1 went wrong in the same way | 4 times: all 55 checks passed each time |

**Two things went wrong now and then. Neither is fully explained,** and nothing was saved wrongly or twice:

- **Edge, once: the counter tablet was back at the sign-in page** in the middle of Run 1. The cause is not known. It didn't happen in the 4 repeats, and not in about 4,200 page requests with a signed-in session on a busy computer.
- **Chrome, 2 of 37 times (Edge 0 of 7): the kitchen screen needed more than 15 seconds** to show an item as started, after an answer that was lost on purpose. The item was saved, once. The likely cause is PHP's small test server, which now and then leaves a request without an answer for 20 seconds. The screen then waits 3 + 10 + 3 = 16 seconds, with its buttons off. It didn't happen while the requests were being recorded, so this isn't proven. The check now writes down what the kitchen shows when it goes wrong.

Both need another look on the real hosting in Phase 11, which doesn't use that test server.

### Code check and full suite

- `php tests/lint.php`: 251 PHP files and 21 scripts, 0 with a mistake.
- Full suite on the final code: **317 passed, 0 failed, 0 skipped,** in 15 shares side by side, 431 seconds.
- The rehearsal on the final code: all parts passed.

### Failures along the way

| What happened | Cause | What was done |
|---|---|---|
| The rehearsal stopped several times while making its café or placing its order | Mistakes in the script, like a counter reward without a code, or a word for a state that doesn't exist | Corrected in the script |
| "The last steps a second time change nothing" went wrong | The script wrote "emails are off" again, with a new time, though they were off already | It now writes only when emails were on |
| A new customer after a restore: the last steps were refused with a message that didn't fit | The site had already taken an order. The refusal is right, the reason wasn't in the message | The message now says so, and this is a check of its own |
| Three test photos stayed in the site's photo folder | Parts that ran at the same time put each other's photo back | Removed. The last part that runs now cleans up after all of them, and the checks in the suite use a folder of their own |
| A photo that is replaced during a backup could have stopped it, or been left out | Found while running several parts at once | Photos are now copied before and after the database, and one that is gone meanwhile is no mistake |
| A repeat of the browser checks in Edge broke off twice | It was started while an earlier one still used the same café | Those runs don't count. Repeated with its own café: passed |

## The acceptance list

Section 15 of the master plan, line by line, with the numbers of the [test plan](TEST_PLAN.md). The checks behind each line are named there. "Passed" means on this computer, with made-up data.

| # | Line | Result |
|---|---|---|
| C1 | Customer can register and sign in | **Passed.** A real email arriving: Phase 11 |
| C2 | Customer can browse the catalog | **Passed** |
| C3 | Customer can submit an order with validated totals | **Passed,** also with a bad connection |
| C4 | Customer can view order history and status | **Passed** |
| C5 | Customer can view points and every points row | **Passed.** Points are switched off |
| C6 | Customer can join and follow sticker campaigns | **Passed.** The campaign is switched off |
| C7 | Customer can use a reward once | **Passed,** also with 16 people at once |
| C8 | Customer can invite a friend, without misuse | **Passed.** Invitations are switched off |
| P1 | Staff can sign in on a registered tablet | **Passed** |
| P2 | Staff can create an in-store order | **Passed** |
| P3 | A customer's account can be added | **Passed** |
| P4 | The server checks price, availability, discount and rewards | **Passed** |
| P5 | Payment state is recorded correctly | **Passed** |
| P6 | Receipt can be displayed and printed | **Passed in part.** Shown, and right in the print preview. No real printer was used |
| P7 | Refunds and voids are recorded | **Passed** |
| K1 | New orders reach the kitchen | **Passed** |
| K2 | Kitchen can update item statuses | **Passed** |
| K3 | An order is ready only when all its items are | **Passed** |
| K4 | POS and customer see the change | **Passed.** The customer's page can be half a second later than 10 seconds |
| K5 | Several people at once and old screens are handled safely | **Passed** |
| A1 | Manager can manage the menu and availability | **Passed** |
| A2 | Owner or manager can set points and campaigns | **Passed** |
| A3 | Roles and tablets can be managed | **Passed** |
| A4 | Sales figures match the payments | **Passed,** also after heavy use and after a restore |
| A5 | Refunds and discounts are reported separately | **Passed** |
| A6 | Activity records can be searched | **Passed** |
| S1 | Works well on a phone | **Passed in part.** In phone sizes in Chrome and Edge. A real phone: Phase 11 |
| S2 | POS and kitchen fit a tablet | **Passed in part.** In tablet sizes in Chrome and Edge. A real tablet: Phase 11 |
| S3 | Safe sign-in, and permissions checked on the server | **Passed.** On Hostinger, and by someone independent: still to do |
| S4 | Orders, payments and rewards count once | **Passed** |
| S5 | Backup and restore written down and tested | **Passed** in this part: [BACKUP.md](../BACKUP.md). On Hostinger: Phase 11 |
| S6 | Works on the verified hosting | **Not done.** Nothing is deployed in Phase 10. Phase 11 |
| S7 | No secrets committed | **Passed** |
| S8 | Tests, build and code check pass | **Passed.** There is no build step |
| S9 | Clearly labeled as a fictional café | **Passed in part.** Customer pages and downloads are. The POS, kitchen, order slip and team pages aren't: [for the Owner](#for-the-owner) |

**30 of 35 lines passed, 4 in part, 1 can only be done in Phase 11.**

## Known problems

**No critical or high problem is known to be open** after Parts A to F. What is still open:

| Level | What | Where |
|---|---|---|
| Medium | Two limits on the café's own Wi-Fi. They are approved rules, so they wait for the Owner | [For the Owner](#for-the-owner) |
| Medium | When the old database is lost completely, nobody knows who deleted their account or stopped emails after the last backup. With a daily backup that is at most one day | [BACKUP.md](../BACKUP.md#when-the-old-database-cant-be-read-any-more) |
| Low | The small points about screens, words, limits and labels | [For the Owner](#for-the-owner) |
| Low | Three reports over a whole year take 2.5 to 2.9 seconds. Accepted with Phase 9 | [Part D](#speed-with-a-year-of-orders) |
| Low | With more than 16 people who do things without a pause, a save can fail now and then. No café comes near it | [Part D](#the-breaking-point) |
| Not known | Once in the browser checks, a counter tablet was suddenly signed out. Twice, the kitchen screen was slow after a lost answer. Nothing was saved wrongly. The causes aren't proven, so check both again in Phase 11 | [Part F](#in-real-browsers-1) |
| Not known | V4, and everything else on Hostinger | [Can't be checked here](#what-cant-be-checked-here) |

## For the Owner

| Level | What | Suggestion |
|---|---|---|
| Medium | From Part E: two limits on the café's own Wi-Fi. The sixth online order in 10 minutes has to wait, and a guest can lock team sign-in for 15 minutes | [SECURITY_CHECKLIST.md](SECURITY_CHECKLIST.md#for-the-owner), with six low points |
| Low | Only customer pages say "Concept project / demonstration business". The POS, the kitchen screen, the order slip and the team pages don't. The acceptance checklist asks for a clear label (S9) | One small line on these pages. It changes the look, so it needs your yes. Not built in Part B |
| Low | A browser remembers what is typed in fields. On a shared tablet, a customer's email or number can appear as a suggestion | On the café's own tablets, turn off "Save and fill addresses" and saving passwords in the browser. For the setup list of Phase 11 |
| Low | The customer's order page asks every 10 seconds, so it can be half a second later than the 10 seconds in the plan. The team's screens agree within 6 | Leave it. Asking more often is a change of an approved rule |
| Low | When the earliest pickup time passes while someone fills in the order form, the site refuses the order and says "Choose a pickup time from the list", not why. In Part D this happened to 6 of 80 online orders in two busy hours. Their basket and name stay, and sending it again works | Words like "That pickup time has passed. Choose another one." Or let a time count for a few minutes longer, but that changes the approved 15-minute rule. Not built: found in Part C and still undecided |
| Low | When a team member signs in, the site tidies up old details. In very heavy use that can be broken off. It is then done at the next sign-in, without a message | Leave it. In a normal busy hour it didn't happen |
| Medium | From Part F: a deleted account stays in backups for up to 14 days, and can come back if the old database is lost. The privacy page doesn't say so yet | One sentence in the privacy wording, which is still a draft. The wording is yours |
| Low | From Part F, from reading the code: after a restore, a reminder email that was sent after the backup can be sent once more when emails are switched on again | Leave it. Emails stay off after a restore until someone switches them on |
| Low | Five small points about screens, like the 36 px reasons on the orders screen | [LAYOUT_EVIDENCE.md](LAYOUT_EVIDENCE.md#for-the-owner) |

## What can't be checked here

From the approved plan. Phase 11 starts with this list.

| What | Why | When |
|---|---|---|
| **A real phone and tablet:** touch, sound with the silent switch, sleep, the keyboard over the page, adding to the home screen | None is connected. A browser in phone size isn't a phone | Phase 11, with the Owner's own devices (question 3) |
| **A real iPhone** | The best substitute is a browser with the same kind of engine (question 2). It isn't the same | Phase 11 |
| **Real emails:** arriving, spam, looks in mail programs | No emails may be sent, and no mailbox is chosen | Phase 11, after question 9 of Phase 8 |
| **Hostinger:** speed, its own database settings, the CDN, V4, the rules in `.htaccess`, how long `/sw.js` is kept, photo folders, its backups, and the steps of [BACKUP.md](../BACKUP.md#for-phase-11) | The site isn't there, and nothing may be deployed | Phase 11, on a separate test address and database |
| **A real receipt printer,** and paper | None here | Before real use |
| **A screen reader used by someone who needs one** | Automatic checks find only part of the problems | Before real use |
| **Excel set to use semicolons,** and other spreadsheet programs | Not installed or set here | Before real use, if the café needs it |
| **Law and tax:** refunds, receipts, promotions, privacy wording | Needs DTI, the accountant and the Owner | Before real use |
