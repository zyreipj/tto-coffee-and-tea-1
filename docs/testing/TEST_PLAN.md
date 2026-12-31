# Test plan

Written 27 Dec 2026, for Phase 10 ([plan](../phases/PHASE-10.md)). Results are in [TEST_RESULTS.md](TEST_RESULTS.md).

This page says how each line of the acceptance checklist is checked (section 15 of `TTO_Coffee_and_Tea_DineFlow_Master_Project_Plan.md`), what is still open, which problems get fixed, and how to run everything.

## How to read the tables

- **Automatic checks** are in `tests/`. The names below are the files, without `Test.php`: "VisitorPos" is `tests/VisitorPosTest.php`. Words in capitals are the start of the check's name.
- **They call the site's code directly,** with a real database. They don't use a browser. The checks in `tests/browser/` do.
- **Screen** is the page where a person can see it.
- **Still open** is what the automatic checks can't show, and the part of Phase 10 that covers it. Part F wrote the final result for every line: [TEST_RESULTS.md](TEST_RESULTS.md#the-acceptance-list).

## Customer

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| C1 | Register and sign in | VisitorAccount: "ACCOUNT" (4 checks). The link works once, and replies never say who has an account | `/account/register`, `/account/login` | Signing in: done in B. Real email: Phase 11 |
| C2 | Browse the catalog | Menu: "SEED CHECK". VisitorSite: "ITEM PAGES". Pages: "CONTENT MATCHES" | `/menu`, item pages | Nothing. Phone sizes: done in B |
| C3 | Submit an order with validated totals | Order: "CART TOTALS", "TAMPERED price", "SOLD-OUT". VisitorOrder: "PRICE CHANGES", "WHAT THE BROWSER SAYS", "LOST ANSWER", "SENT TWICE". `tests/browser`: `slow`, `stuck`, `lost`, `twice` | `/order` | Nothing. Complete run: done in B. Bad connection: done in C |
| C4 | Order history and status | VisitorAccount: "ORDERS". TrackOrder (3 checks) | `/account`, order page | Nothing. Updates while the kitchen works: done in B |
| C5 | Points and every points row | VisitorPoints: "POINTS ARE GIVEN", "POINTS WHEN AN ORDER CHANGES", "REWARDS PAGE" | `/account/rewards` | Nothing. Balances after heavy use (`tests/load.php`): done in D |
| C6 | Join and follow sticker campaigns | VisitorSticker: "JOINING AND COLLECTING", "HOW MANY STICKERS", "CAMPAIGN DAYS" | `/account/rewards` | Nothing. Phone sizes: done in B |
| C7 | Use a reward once | VisitorReward: "A REWARD ONLINE", "A REWARD AT THE COUNTER", "REWARDS AT THE SAME MOMENT". VisitorSticker: "A FULL CARD" (3 checks) | `/order`, `/account/rewards` | Nothing. Complete run: done in B. Heavy use (`tests/load.php`): done in D |
| C8 | Invite a friend, not twice and not yourself | VisitorReferral: "MISUSE", "STARTING AGAIN", "INVITATIONS AT THE SAME MOMENT", "REGISTERING WITH A CODE" | `/account/invite` | Nothing. Limits for each address: done in E. The café's Wi-Fi: [for the Owner](SECURITY_CHECKLIST.md#for-the-owner) |

## POS

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| P1 | Staff sign in on a registered tablet | TeamAccess: "DEVICES". VisitorPos: "POS ACCESS". `tests/browser`: `safe` | `/pos` | Nothing. Through a real browser session: done in E |
| P2 | Create an in-store order | VisitorPos: "COUNTER SALE" | `/pos` | Nothing. Complete run and keyboard only: done in B |
| P3 | Add a customer's account, if wanted | VisitorPos: "CUSTOMER ACCOUNT" | `/pos/pay` | Nothing. Complete run: done in B |
| P4 | Price, availability, discount and rewards checked on the server | VisitorPos: "PRICE OR MENU CHANGES". VisitorReward: "A REWARD AT THE COUNTER", "CODES", "A FREE ITEM". `tests/browser`: `old` | `/pos/pay` | Nothing. Old tabs: done in C |
| P5 | Payment state is right | VisitorPos: "PAYMENT PROBLEMS", "SENDING THE PAYMENT TWICE". VisitorSales: "PAYING ONCE". `tests/browser`: `stuck`, `lost`, `twice`, `many` | `/pos/pay`, `/pos/orders` | Nothing. Lost answers: done in C. Heavy use (`tests/load.php`): done in D |
| P6 | Receipt shown and printed | VisitorSales: "ORDER SLIP" | Order slip | A real printer: before real use. Print preview: done in B |
| P7 | Refunds and voids recorded | VisitorVoid: "REFUND", "REFUNDS OF TWO SALES", "VOID", "ASK A MANAGER". VisitorActivity: "ACTIVITY". VisitorSecurity: "RECORDS, EVERY FORM" | `/pos/payments`, `/admin/payments` | Nothing. Records can't be changed: done in E |

## Kitchen screen

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| K1 | New orders reach the kitchen | Surfaces: "KITCHEN". VisitorWorkflow: "COUNTER ORDERS", "KITCHEN SCREEN". `tests/browser`: `cut`, `stuck` | `/kds` | Nothing. Screens side by side: done in B. Bad connection: done in C |
| K2 | Item statuses can be changed | VisitorWorkflow: "KITCHEN FLOW" | `/kds` | Nothing. By tapping: done in B |
| K3 | An order is ready only when all its items are | VisitorWorkflow: "ORDER STATUS FOLLOWS ITS ITEMS", "AT THE SAME MOMENT" | `/kds` | Nothing |
| K4 | POS and customer see the change | VisitorWorkflow: "KITCHEN FLOW", "CHANGE MARKER". `tests/browser`: `many` | `/pos/orders`, order page | Nothing. Within 10 seconds on every team screen: done in C. The customer's page asks every 10 seconds, so it can be just later |
| K5 | Two people at once, and old screens | VisitorWorkflow: "OLD SCREENS", "AT THE SAME MOMENT". `tests/browser`: `many` | `/kds` | Nothing. Five team screens at once: done in C |

## Owner and manager

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| A1 | Manage the menu and what is sold out | TeamCatalog (7 checks). Menu: "ONLY THE OWNER", "ONLY IMAGE FILES". VisitorSecurity: "FAKE PHOTOS" | `/admin/menu`, `/admin/groups`, `/admin/extras` | Nothing. Files that pretend to be a photo: done in E |
| A2 | Set points and campaigns | VisitorPoints: "POINTS RULES PAGE". VisitorReward: "THE OWNER'S REWARDS". VisitorSticker: "THE OWNER'S CAMPAIGNS" | `/admin/loyalty` and its pages | Nothing. Page sizes: done in B |
| A3 | Manage roles and tablets | TeamAccess: "ROLES", "DEVICES". Auth: "owner can add" | `/admin/team`, `/admin/devices` | Nothing. Role changed in an old tab: done in C |
| A4 | Sales match the payments | VisitorReport: "THE WORKED EXAMPLE", "A WHOLE MONTH", "MATCHING CHECK". VisitorSales: "RECONCILIATION" | `/admin/reports`, `/admin/summary` | Nothing. After complete runs: done in B. After heavy use (`tests/load.php`): done in D |
| A5 | Refunds and discounts shown apart | VisitorReport: "THE WORKED EXAMPLE". VisitorReportLoyalty: "POINTS AND DISCOUNTS" | `/admin/reports`, `/admin/reports/loyalty` | Nothing |
| A6 | Search the activity records | VisitorActivity: "ACTIVITY, SEARCH", "ACTIVITY, ACCESS" | `/admin/activity` | Nothing |

## Whole system

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| S1 | Works well on a phone | `tests/browser`, `pages` and `hard`: 360 to 768 px ([evidence](LAYOUT_EVIDENCE.md)) | All customer pages | A real phone: Phase 11 |
| S2 | POS and kitchen fit a tablet | `tests/browser`, `pages` and `hard`: four tablet sizes ([evidence](LAYOUT_EVIDENCE.md)) | `/pos`, `/kds` | A real tablet: Phase 11 |
| S3 | Safe sign-in, and permissions checked on the server | Security (5 checks). TeamAccess: "ROLES". VisitorAccount: "SEPARATION". VisitorSecurity (14 checks). `tests/browser`: `safe` | Every team page | Nothing here: [checklist](SECURITY_CHECKLIST.md) done in E. Hostinger: Phase 11 |
| S4 | Orders, payments and rewards count once | Order: "DOUBLE SUBMIT". Every check with "AT THE SAME MOMENT" or "TWICE" in its name. `tests/browser`: `lost`, `twice` | None | Nothing. Lost answers: done in C. Heavy use (`tests/load.php`): done in D |
| S5 | Backup and restore written down and tested | VisitorBackup (4 checks). TeamAccess: "DATABASE". `tests/restore.php`: from one server to another | None. The steps: [BACKUP.md](../BACKUP.md) | Nothing here: done in F. On Hostinger: Phase 11 |
| S6 | Works on the real hosting | None | None | Phase 11. Nothing is deployed in Phase 10 |
| S7 | No secrets committed | Security: "NO SECRETS IN THE REPOSITORY" looks at the names of today's files. VisitorSecurity: "SECRETS IN THE GIT HISTORY" | None | Nothing. The whole Git history: done in E |
| S8 | Tests, build and code check pass | `php tests/lint.php` and `php tests/run.php`. There is no build step | None | Nothing. At the end: done in F |
| S9 | Clearly labeled as a fictional café | None. The files for download have a check: VisitorExport, "THE WORKED EXAMPLE" | The line at the bottom of customer pages, and the policy pages | **POS, kitchen, order slip and team pages have no such label.** Listed for the Owner in the [results](TEST_RESULTS.md#for-the-owner) |

## Problem levels

| Level | Meaning | Example | What happens |
|---|---|---|---|
| Critical | Money, points or personal details can go wrong, or nobody can order | A payment counted twice | Work stops. Fixed first, with a new check |
| High | Part of the café can't work, or staff miss something, without a warning | The orders screen stops without saying so | Fixed in the same part, with a new check |
| Medium | Annoying, with a way around it | One order in a thousand must be sent again | Fixed if the fix is small and changes no rule, look or database. Otherwise listed for the Owner |
| Low | Looks or wording | An uneven margin | Listed |

After a fix, the related checks run again. The full suite and the code check run before each commit. A check is never made weaker so that it passes.

## How to run everything

Run these in the project folder. PHP 8.3, Node, Git and the local MariaDB must be there.

| What | Command | Good result |
|---|---|---|
| Code check, about 6 seconds | `php tests/lint.php` | "0 with a mistake" |
| Full suite, about 20 minutes | `php tests/run.php` | "0 failed, 0 skipped" |
| Real browsers, about 25 minutes each | `node tests/browser/run.mjs`, see [below](#in-real-browsers) | "Nothing wrong" |
| Heavy use, about 2 minutes, and the busy hour | `php tests/load.php heavy`, see [below](#heavy-use) | "0 failed" and "0 wrong" |
| Backup and restore, about 1.5 minutes | `php tests/restore.php`, see [below](#backup-and-restore) | "Nothing wrong" |

- **The suite empties and rebuilds its database** for almost every check. It uses `tto_test`, and refuses to start on `tto_local`. Don't run it twice at the same time on one database.
- **"Skipped" isn't good.** It usually means that the database wasn't reachable.
- **Both commands** end with exit code 1 when something is wrong.
- **The code check** reads every PHP file and script that is in Git, and new ones that Git doesn't ignore. It finds typing mistakes that stop a file from working, not wrong behavior. It doesn't run anything.

**Only some checks,** in PowerShell. Close the window afterwards, or the setting stays:

```powershell
$env:TEST_ONLY = 'VisitorPosTest,VisitorRewardTest'; php tests/run.php
```

**In shares at the same time,** about 5 minutes. `TEST_PART=2/15` runs the second of 15 shares. Each share needs its own database, on a separate throwaway MariaDB server: `DB_TEST_NAME`, `DB_TEST_PORT`, `DB_TEST_USER` and `DB_TEST_PASS` say where. The normal database user can only use `tto_local` and `tto_test`.

## In real browsers

`tests/browser/` opens the pages in the installed Chrome and Edge and uses them like a person: it taps, clicks and types. Without packages; it needs Node 22 or newer.

| Part | What it does |
|---|---|
| `runs` | The three complete runs, with separate windows for the customer, POS, kitchen and manager |
| `pages` | Every page at every size: too wide, cut off, too small to tap, browser errors |
| `hard` | Long names, 30 lines, 26 tickets, text at 200%, less movement |
| `keys` | An online order and a counter sale with only the keyboard |
| `paper` | The order slip as a print preview |
| `slow` | Every step on a slow connection, and whether each button shows that something is happening |
| `cut` | No connection for 10 seconds and for 5 minutes, on all five screens. Takes almost 6 minutes |
| `stuck` | Answers that never come, without an error: "Wi-Fi without internet" |
| `lost` | The server saves, but the answer gets lost, and it is sent again |
| `twice` | Double taps, the Back button, and loading the page again after sending |
| `old` | Old tabs: price, payment, password, role or tablet changed meanwhile |
| `asleep` | Tablets asleep for an hour, and sign-ins that ran out |
| `many` | Two kitchen screens, two POS and the orders screen on the same orders, while the customer cancels |
| `offline` | The helper `/sw.js`, the offline page, and what stays on the device |
| `safe` | Security: every protected address for every role, forms without their code, cookies, a new session at sign-in and sign-out, scripts typed by a guest, Back on a shared tablet and phone, and made-up addresses |
| `open` | Checks nothing. Fills the café and keeps the site open, to look around by hand |

It needs an empty throwaway database and an existing folder outside the project, in PowerShell:

```powershell
$env:DB_TEST_NAME = 'tto_test'; $env:BROWSER_WORK = 'C:\Temp\tto-browser'; node tests/browser/run.mjs runs --browser=chrome
```

- **It refuses** `tto_local`, and every site or database address that isn't this computer. The browser can't reach the internet either.
- **It empties the database many times.** Never run it at the same time as the suite, or twice, on one database. For Chrome and Edge side by side, give each its own database, folder and `--site=http://127.0.0.1:PORT`. It uses that port and the 19 after it.
- **The bad connection** comes from `between.mjs`. It sits between one window and the site, and can make the connection slow (1.5 Mbit/s, half a second delay), cut it, never give an answer, or lose an answer after the server has saved. It is used only here.
- **Not between 11 PM and midnight.** The test café then takes no online orders, so the script refuses to start. `pages`, `hard`, `paper` and `safe` also not before 0:51, because their café has orders from up to 50 minutes ago.
- **Up to four parts at the same time.** With more, the computer gets too busy and steps come too late.
- **Pictures and results** go to `BROWSER_WORK`. Emails are only written there as files.
- **Known small points** for the Owner are counted and shown, and don't make a page wrong. They are in `LISTED` in `pages.mjs`.

## Heavy use

`tests/load.php` imitates a busy café. Each person is a process of their own, so everything really happens at the same moment. Afterwards it adds everything up, in 36 checks: one payment for each sale, no refund above its payment, points and stickers equal to their rows, no reward, card, message or email twice, everything that people were told is saved really there, the site's own matching check, and the reports.

| Command | What it does |
|---|---|
| `heavy` | For a minute, 16 people order, pay, refund, prepare, collect, use rewards, invite and delete accounts, as fast as they can |
| `hour` | A normal busy hour through the site's pages, in real time: 60 orders, two POS, two kitchen screens, the orders screen, a manager, and 30 customers with their order page open. `--minutes=5` makes it shorter |
| `rise` | Like `heavy`, with more and more people, to find the breaking point |
| `first` | New customers who send their first order at the same moment |
| `again` | Only adds up what the last run left |

It needs a throwaway database, like the browser checks. In PowerShell:

```powershell
$env:DB_TEST_NAME = 'tto_test'; php tests/load.php heavy
```

- **It refuses** `tto_local`, and every database that isn't on this computer. **It empties the database it gets.**
- **It sends no emails** and doesn't use the internet.
- **A refusal with a reason is fine** in `heavy`, `rise` and `first`, like "sold out" or "already paid". An error isn't, nor something that nobody managed to do even once.
- **In `hour` every refusal is a failure,** with one exception that is counted apart: the earliest pickup time passed while the customer filled in the form. The customer then chooses a new time and sends it again, once. A second refusal is a failure.
- **Not from 11:29 PM to midnight,** when the test café takes no online orders. Start `hour` before 10:20 PM.
- **Virus scanners** can take the script for something suspicious, because it starts many copies of itself. AVG did. The Owner made an exception for this one file.

## Backup and restore

`tests/restore.php` tries the steps of [BACKUP.md](../BACKUP.md) with the real scripts, from one throwaway database to another, best on two servers. It makes a café with a month of sales and something in every table.

| Part | What it does |
|---|---|
| `same` | Backs it up, restores it, and compares every row, every table's structure and every report. Then someone signs in, and orders, pays and collects |
| `busy` | Five backups while orders come in. After each saved change it writes down what the whole café looks like. Each backup must be exactly one of those moments |
| `mistakes` | What a restore brings back by mistake: first without the last steps, to show that it really happens, then with them |
| `wrong` | Ten kinds of damage, eight mistakes in the command, an upgrade that breaks halfway, and the site without its settings file |
| `now` | Makes no café: compares what is there now, for example after `tests/load.php heavy` |

It needs two throwaway databases and an existing folder outside the project. In PowerShell:

```powershell
$env:DB_TEST_NAME = 'tto_test'; $env:RESTORE_NAME = 'tto_test_2'; $env:BROWSER_WORK = 'C:\Temp\tto-restore'; php tests/restore.php
```

- **`RESTORE_PORT`** names a second server. Both databases have the same user.
- **It refuses** `tto_local` and other computers. **It empties both databases,** except the first with `now`.
- **Parts can run at the same time,** each with its own two databases and folder. Not at the same time as the suite: both use the site's folder for menu photos.
- **Not from 11:29 PM to midnight,** when the test café takes no online orders.

## Writing a check

- **Looking for a short number in a page?** Use `withoutCodes($page)` from `tests/run.php`. Pages have random codes and version numbers that can contain "400" or "0917" by chance.
- **No random names in made-up data.** They can contain such a number too.
- **Start with your own data and date.** Checks may run in any share, so never count on what an earlier one left behind. `Clock::fix(null)` sets the clock back to now.
- **Wait for a result,** not for a number of seconds.
- **While Chrome waits for a page, it answers no test commands.** For a page that never comes, let the page write down what happens, stop the loading, then read it (`pressInVain()` in `bad.mjs`).
- **In a browser check, write `await` before every question to the page.** Without it the check always passes.
