# Test plan

Written 27 Dec 2026, for Phase 10 ([plan](../phases/PHASE-10.md)). Results are in [TEST_RESULTS.md](TEST_RESULTS.md).

This page says how each line of the acceptance checklist is checked (section 15 of `TTO_Coffee_and_Tea_DineFlow_Master_Project_Plan.md`), what is still open, which problems get fixed, and how to run everything.

## How to read the tables

- **Automatic checks** are in `tests/`. The names below are the files, without `Test.php`: "VisitorPos" is `tests/VisitorPosTest.php`. Words in capitals are the start of the check's name.
- **They call the site's code directly,** with a real database. They don't use a browser.
- **Screen** is the page where a person can see it.
- **Still open** is what the automatic checks can't show, and the part of Phase 10 that covers it. Part F writes the final result for every line.

## Customer

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| C1 | Register and sign in | VisitorAccount: "ACCOUNT" (4 checks). The link works once, and replies never say who has an account | `/account/register`, `/account/login` | In real browsers: B. Real email: Phase 11 |
| C2 | Browse the catalog | Menu: "SEED CHECK". VisitorSite: "ITEM PAGES". Pages: "CONTENT MATCHES" | `/menu`, item pages | Phone sizes: B |
| C3 | Submit an order with validated totals | Order: "CART TOTALS", "TAMPERED price", "SOLD-OUT". VisitorOrder: "PRICE CHANGES", "WHAT THE BROWSER SAYS" | `/order` | Complete run: B. Bad connection: C |
| C4 | Order history and status | VisitorAccount: "ORDERS". TrackOrder (3 checks) | `/account`, order page | Updates on screen while the kitchen works: B |
| C5 | Points and every points row | VisitorPoints: "POINTS ARE GIVEN", "POINTS WHEN AN ORDER CHANGES", "REWARDS PAGE" | `/account/rewards` | Balances after heavy use: D |
| C6 | Join and follow sticker campaigns | VisitorSticker: "JOINING AND COLLECTING", "HOW MANY STICKERS", "CAMPAIGN DAYS" | `/account/rewards` | Phone sizes: B |
| C7 | Use a reward once | VisitorReward: "A REWARD ONLINE", "A REWARD AT THE COUNTER", "REWARDS AT THE SAME MOMENT". VisitorSticker: "A FULL CARD" (3 checks) | `/order`, `/account/rewards` | Complete run: B. Heavy use: D |
| C8 | Invite a friend, not twice and not yourself | VisitorReferral: "MISUSE", "STARTING AGAIN", "INVITATIONS AT THE SAME MOMENT" | `/account/invite` | Limits for each address: E |

## POS

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| P1 | Staff sign in on a registered tablet | TeamAccess: "DEVICES". VisitorPos: "POS ACCESS" | `/pos` | Through a real browser session: E |
| P2 | Create an in-store order | VisitorPos: "COUNTER SALE" | `/pos` | Complete run and keyboard only: B |
| P3 | Add a customer's account, if wanted | VisitorPos: "CUSTOMER ACCOUNT" | `/pos/pay` | Complete run: B |
| P4 | Price, availability, discount and rewards checked on the server | VisitorPos: "PRICE OR MENU CHANGES". VisitorReward: "A REWARD AT THE COUNTER", "CODES", "A FREE ITEM" | `/pos/pay` | Old tabs: C |
| P5 | Payment state is right | VisitorPos: "PAYMENT PROBLEMS", "SENDING THE PAYMENT TWICE". VisitorSales: "PAYING ONCE" | `/pos/pay`, `/pos/orders` | Lost answers: C. Heavy use: D |
| P6 | Receipt shown and printed | VisitorSales: "ORDER SLIP" | Order slip | Print preview: B. A real printer: before real use |
| P7 | Refunds and voids recorded | VisitorVoid: "REFUND", "VOID", "ASK A MANAGER". VisitorActivity: "ACTIVITY" | `/pos/payments`, `/admin/payments` | Records can't be changed: E |

## Kitchen screen

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| K1 | New orders reach the kitchen | Surfaces: "KITCHEN". VisitorWorkflow: "COUNTER ORDERS", "KITCHEN SCREEN" | `/kds` | Screens side by side: B. Bad connection: C |
| K2 | Item statuses can be changed | VisitorWorkflow: "KITCHEN FLOW" | `/kds` | By tapping, in a complete run: B |
| K3 | An order is ready only when all its items are | VisitorWorkflow: "ORDER STATUS FOLLOWS ITS ITEMS", "AT THE SAME MOMENT" | `/kds` | Nothing |
| K4 | POS and customer see the change | VisitorWorkflow: "KITCHEN FLOW", "CHANGE MARKER" | `/pos/orders`, order page | Within 10 seconds on every screen: C |
| K5 | Two people at once, and old screens | VisitorWorkflow: "OLD SCREENS", "AT THE SAME MOMENT" | `/kds` | Five team screens at once: C |

## Owner and manager

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| A1 | Manage the menu and what is sold out | TeamCatalog (7 checks). Menu: "ONLY THE OWNER", "ONLY IMAGE FILES" | `/admin/menu`, `/admin/groups`, `/admin/extras` | Files that pretend to be a photo: E |
| A2 | Set points and campaigns | VisitorPoints: "POINTS RULES PAGE". VisitorReward: "THE OWNER'S REWARDS". VisitorSticker: "THE OWNER'S CAMPAIGNS" | `/admin/loyalty` and its pages | Page sizes: B |
| A3 | Manage roles and tablets | TeamAccess: "ROLES", "DEVICES". Auth: "owner can add" | `/admin/team`, `/admin/devices` | Role changed in an old tab: C |
| A4 | Sales match the payments | VisitorReport: "THE WORKED EXAMPLE", "A WHOLE MONTH", "MATCHING CHECK". VisitorSales: "RECONCILIATION" | `/admin/reports`, `/admin/summary` | After complete runs: B. After heavy use: D |
| A5 | Refunds and discounts shown apart | VisitorReport: "THE WORKED EXAMPLE". VisitorReportLoyalty: "POINTS AND DISCOUNTS" | `/admin/reports`, `/admin/reports/loyalty` | Nothing |
| A6 | Search the activity records | VisitorActivity: "ACTIVITY, SEARCH", "ACTIVITY, ACCESS" | `/admin/activity` | Nothing |

## Whole system

| # | Acceptance line | Automatic checks | Screen | Still open |
|---|---|---|---|---|
| S1 | Works well on a phone | None. Earlier phases were checked by hand | All customer pages | Every page at 360 to 768 px: B. A real phone: Phase 11 |
| S2 | POS and kitchen fit a tablet | None. Earlier phases were checked by hand | `/pos`, `/kds` | Three tablet sizes: B. A real tablet: Phase 11 |
| S3 | Safe sign-in, and permissions checked on the server | Security (5 checks). TeamAccess: "ROLES". VisitorAccount: "SEPARATION" | Every team page | Security checklist: E |
| S4 | Orders, payments and rewards count once | Order: "DOUBLE SUBMIT". Every check with "AT THE SAME MOMENT" or "TWICE" in its name | None | Lost answers: C. Heavy use: D |
| S5 | Backup and restore written down and tested | TeamAccess: "DATABASE" tests only upgrades and undoing them | None | **Everything:** F |
| S6 | Works on the real hosting | None | None | Phase 11. Nothing is deployed in Phase 10 |
| S7 | No secrets committed | Security: "NO SECRETS IN THE REPOSITORY" looks at the names of today's files | None | The whole Git history: E |
| S8 | Tests, build and code check pass | `php tests/lint.php` and `php tests/run.php`. There is no build step | None | Again after each part, and at the end: F |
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

- **The suite empties and rebuilds its database** for almost every check. It uses `tto_test`, and refuses to start on `tto_local`. Don't run it twice at the same time on one database.
- **"Skipped" isn't good.** It usually means that the database wasn't reachable.
- **Both commands** end with exit code 1 when something is wrong.
- **The code check** reads every PHP file and script that is in Git, and new ones that Git doesn't ignore. It finds typing mistakes that stop a file from working, not wrong behavior. It doesn't run anything.

**Only some checks,** in PowerShell. Close the window afterwards, or the setting stays:

```powershell
$env:TEST_ONLY = 'VisitorPosTest,VisitorRewardTest'; php tests/run.php
```

**In shares at the same time,** about 5 minutes. `TEST_PART=2/15` runs the second of 15 shares. Each share needs its own database, on a separate throwaway MariaDB server: `DB_TEST_NAME`, `DB_TEST_PORT`, `DB_TEST_USER` and `DB_TEST_PASS` say where. The normal database user can only use `tto_local` and `tto_test`.

## Writing a check

- **Looking for a short number in a page?** Use `withoutCodes($page)` from `tests/run.php`. Pages have random codes and version numbers that can contain "400" or "0917" by chance.
- **No random names in made-up data.** They can contain such a number too.
- **Start with your own data and date.** Checks may run in any share, so never count on what an earlier one left behind. `Clock::fix(null)` sets the clock back to now.
- **Wait for a result,** not for a number of seconds.
