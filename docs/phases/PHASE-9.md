# Phase 9: Dashboard, reports and activity records

Plan written 25 Dec 2026. **[Confirmed / Approved]** by the Owner on 25 Dec 2026, with all three decisions on how it works and all five suggested demo settings. **Part A is built, tested locally and approved:** see [Result of Part A](#result-of-part-a-25-dec-2026). **Part B is built, tested locally and approved:** see [Result of Part B](#result-of-part-b-25-dec-2026). **Part C is built, tested locally and approved:** see [Result of Part C](#result-of-part-c-25-dec-2026). **Part D is built, tested locally and approved:** see [Result of Part D](#result-of-part-d-25-dec-2026). **Part E is built, tested locally and approved:** see [Result of Part E](#result-of-part-e-25-dec-2026).

**Phase 7 is finished.** As in its approved [plan](PHASE-7.md), ₱0 orders (fully covered by a reward) are counted on their own and left out of the average order. The definitions below say so since Part A. If Phase 7 has already added `order_items.category_id`, Part B skips it.

## Objective

The owner and manager can see how the café did over any period, with every amount clearly named and matching the recorded payments. The owner can also search who changed what. Everything is read-only: no report can change an order, a payment or a record. Built locally on `dineflow` in five parts, each tested and committed on its own.

## Already done

This is kept, not built again.

| Phase 9 item in the master plan | Today |
|---|---|
| Overview for the owner and manager | Done, but only for today |
| Daily summary: sales, refunds, sales after refunds, cash and GCash, counter and online, top 8 items, cancelled orders | Done, one day at a time |
| Check that payments and orders match | Done, one day at a time |
| Payment list with voids and refunds | Done (Phase 5), one day at a time or by order number |
| Activity records | Written since Phase 2 for sign-in lockouts, accounts, roles, devices, prices, hours, orders and payments. Never changed or deleted |
| Item preparation times | Recorded since Phase 6 |

## Gaps found

| Gap | What happens today |
|---|---|
| Periods | No week, month or chosen dates |
| Names of amounts | "Sales" and "Sales after refunds" exist. Gross sales, discounts and net sales aren't defined |
| Groups | No sales by group, and an order line doesn't save which group the item was in. Moving an item to another group would move its past sales too |
| Renamed items | The top items list goes by saved name, so a renamed item appears twice |
| Branch | The daily summary and the matching check don't filter by branch. With one branch the figures are right; with two they would be mixed |
| Preparation times | Recorded, but shown nowhere |
| Activity records | Can only be read in the database |
| Exports | None |
| Overview text | Still says the kitchen screen is "View only for now" |

## What each figure means

These definitions are used on every screen and in every file. All amounts are worked out from saved orders, payments and refunds, never from today's menu prices.

### Money

| Figure | Definition | Counts on |
|---|---|---|
| **Gross sales** | Menu price with extras, times quantity, of every item sold, before discounts and refunds | The day the order was paid |
| **Discounts** | Everything taken off the price before paying: rewards from points and full sticker cards | The day the order was paid |
| **Sales** | Gross sales minus discounts. Always equal to the payments taken. This is "Sales" on the daily summary today | The day the order was paid |
| **Refunds** | Money given back, in full or in part | The day it was given back, even if the sale was earlier |
| **Net sales** | Sales minus refunds. This is "Sales after refunds" today | |
| **Voided payments** | Payments entered by mistake. Shown as a count and an amount for information, and never part of any figure above | The day the payment was taken; a void is only possible that same day |
| **Average order** | Sales divided by paid orders, rounded to the nearest peso. Paid orders don't include orders that a reward paid for completely | |

- **Tax, service charge and fees:** none is recorded, so no line is shown and nothing is said about VAT. If the café adds one, it gets its own line and a new definition. It is never hidden inside sales.
- **Net sales isn't income or profit.** The screens say so, and that this is not an accounting record.
- **A day can be negative,** when more was refunded than sold.
- **An item taken off before payment** was never sold. One taken off after payment is in gross sales, with its refund in refunds.
- **A cancelled order that had been paid** stays in sales, with its full refund in refunds.
- **Orders from before payments were recorded** (empty payment status) count when picked up, on the day they were made, as today. They get their own line, "Before payments were recorded", because their payment method isn't known. The empty status is never filled in.

### Orders and customers

| Figure | Definition |
|---|---|
| **Orders** | Orders made in the period, without cancelled ones |
| **Paid orders** | Orders paid in the period, whatever day they were made. A payment voided and taken again counts once. ₱0 orders aren't included |
| **With nothing to pay, because of a reward** | Orders that a reward paid for completely (payment method `reward`, ₱0). Their items are in gross sales and the same amount is in discounts, so they add ₱0 to sales |
| **Cancelled** | Orders made in the period and cancelled since |
| **Still to be paid** | Orders made in the period, not cancelled and not paid, as of now |
| **Active members** | Customer accounts with at least one paid order in the period. Guests can't be counted. The number for a past period goes down if an account is deleted |

"Orders" and "Paid orders" can differ, because an order can be paid on another day. The screen says so.

### Items and groups

- **Same rule for what is sold** as gross sales, so the item list and the group list each add up to gross sales exactly.
- **An item is one row,** even if it was renamed, under the last name it was sold with in the period. An item with no link to the menu goes by its saved name.
- **Extras** are part of the item they were added to. How often each extra was sold is shown in its own list, and isn't added again.
- **Refunds** appear beside an item only when the refund was for that item (Phase 6). Other refunds can't be split over items, so the list says that its amounts are before refunds.

### Preparation times

From `order_item_events`, only for items recorded since Phase 6.

| Figure | Definition |
|---|---|
| **Time until started** | From when the order was received to the first tap on any of its items |
| **Time to make an item** | From its first "preparing" to its last "ready". If "ready" was undone, the extra time counts |
| **Time until the order is ready** (counter orders) | From when it was received to the last time it became ready |
| **Ready on time** (online orders) | Became ready at or before its pickup time. These orders are often placed hours ahead, so time since ordering says nothing |

- **Shown as** the middle value ("half were faster"), the time 9 out of 10 stayed within, and the number measured. An average would be distorted by one forgotten tap. With fewer than 10 measured, only the number and the middle value are shown.
- **Counted on** the day the item or order became ready.
- **Left out, with the number shown:** "Hand over now" orders, items marked ready without being started, items taken off, and everything before Phase 6.
- **They measure taps, not work.** The screen says so.

### Worked example

This becomes a test, with the amounts typed in by hand.

| Day 1 | Counts as |
|---|---|
| Counter order, ₱300 cash | Sale ₱300 |
| Online order, ₱250 GCash | Sale ₱250 |
| Order of ₱200; an ₱80 item is taken off before payment; ₱120 cash | Sale ₱120 |
| Counter order of ₱330 recorded as cash, voided, then paid by GCash | Sale ₱330, one voided payment of ₱330 |
| Online order of ₱90, cancelled, never paid | Not a sale; 1 cancelled |

| | Gross sales | Discounts | Sales | Refunds | Net sales | Paid orders | Cash, after refunds | GCash |
|---|---|---|---|---|---|---|---|---|
| Day 1 | ₱1,000 | ₱0 | ₱1,000 | ₱0 | ₱1,000 | 4 | ₱420 | ₱580 |
| Day 2: ₱100 of the first order is refunded | ₱0 | ₱0 | ₱0 | ₱100 | −₱100 | 0 | −₱100 | ₱0 |
| Both days | ₱1,000 | ₱0 | ₱1,000 | ₱100 | ₱900 | 4 | ₱320 | ₱580 |

The average order for both days is ₱250.

## Part A: sales report and overview

- **Period:** Today, Yesterday, Last 7 days, This month, Last month, or two chosen dates, both included. Up to 366 days, never later than today. Midnight to midnight, Manila time. A wrong date gets a clear message and today is shown.
- **Branch:** every query filters by branch, including the daily summary and the matching check. The branch choice appears only when there are two or more active branches, and lists only those where the person may see reports. Today there is one, so there is nothing to choose.
- **New Reports page:** the money figures above, each on its own line with its definition; cash and GCash; counter and online; and a row for each day, with a simple bar. The rows add up to the total.
- **Voids, refunds and corrections:** how many and how much, with refunds and voids by reason and method, and links to the payments for people who may open them.
- **Overview becomes the dashboard.** It opens on today and can show any period: net sales, sales, refunds, discounts once they exist, paid orders, average order, payment methods and active members. Open cashier requests and mismatches stay on top. Part B adds top items and groups.
- **Matching check for the whole period.** It also checks that each order's items, minus its discount, add up to its total. It lists the first 50 problems and the full count, and never corrects anything.
- **The daily summary stays,** for closing the day. It uses the same calculation, so the two can't disagree. The labels change to "Net sales" and so on; the amounts for past days don't.

**If Phase 7 is finished first,** Part A reads one thing from it: the discount amount saved on each order. Without that, gross sales would be wrong. The details of discounts wait for Part E.

## Part B: items, groups and preparation times

- **Top items:** all items sold, sorted by amount or quantity, with group, quantity, amount, share of gross sales, and refunds for that item. The overview shows the top five.
- **Groups:** quantity, amount and share.
- **The group is saved with each new order line** (decision 2). Older lines have none, so they are counted in the item's group of today, and the page says so whenever the period includes them.
- **Preparation times,** as defined above, for counter and online orders, and by group. Counter orders that took longer than the "Late" setting on Opening hours are counted.
- **No times or sales by person** (question 3).

## Part C: activity records

- **New page "Activity", for the owner** (question 2). Newest first, 50 at a time.
- **Search by** period, kind of change (sign-in, team, devices, menu and prices, hours and ordering, orders, payments), team member, and order number. An order number also finds the records of its payments.
- **Each record says in plain words** what happened, who did it, when, on which screen, and the old and new value. For example: "Mika changed the price of Matcha Latte from ₱165 to ₱170."
- **Records can't be changed or deleted here.** The page has no such button and the code has no such function.

### What is hidden

The records are written without passwords, sign-in links, emails or phone numbers. The page adds a second layer: it shows only details on an approved list for each kind of change. Anything else appears as "Hidden detail".

| Detail | Shown as |
|---|---|
| A team member | Their name |
| A customer | "A customer". No name, email, phone or account number |
| A guest or the system | "A guest" or "The system" |
| A sign-in lockout | The team account it was for, or "an unknown account". Never the email that was typed |
| A new password | That it was changed, and by whom. Never the password |
| Reasons | The chosen reason. For "Other", only "Other", never the typed note |
| Café details | Which fields changed, not the text |
| A kind of change the page doesn't know yet | Its name, with all details hidden |

## Part D: exports

- **Files for a spreadsheet (CSV):** sales by day, items and groups, payments and refunds, and preparation times. Each has the same period and the same totals as the screen.
- **The payments file has** order number, date and time, counter or online, method, amount, state, refunds and chosen reason. It never has a customer name, phone, email, GCash reference, typed note or team member's name.
- **The first lines** give the report, period, branch, the time it was made, and "Demonstration business. Not an accounting record."
- **Opening a file is safe:** text that a spreadsheet could read as a formula is made harmless. Negative amounts stay numbers.
- **Every download is recorded** in the activity records: who, which report, which period, how many rows. If that record can't be saved, there is no file.
- **Activity records can't be downloaded.**

## Part E: discounts and loyalty (last, needs Phase 7)

This plan doesn't decide how discounts, points or stickers work. It only shows what Phase 7 saves.

- **Discounts:** number and amount by kind, share of gross sales, and the orders behind them.
- **Items after discounts,** if Phase 7 saves how a discount is split over the items. Otherwise the item list stays before discounts, and says so.
- **Points in the period:** earned, used, taken back, expired and adjusted by hand. Also the total customers hold now.
- **Stickers:** given, cards completed, rewards used.
- **Added to** the overview, the exports and the activity page's approved list.

### What Part E needs from Phase 7

| # | Needed | Why |
|---|---|---|
| 1 | The discount amount saved on the order, with its unit (pesos or centavos), and never worked out again later | Gross sales minus discounts must equal the payment. **Part A needs this too** |
| 2 | Item prices and line totals stay at the menu price, before the discount. `orders.total` is what the customer pays | Otherwise gross sales can't be known |
| 3 | The kind and name of each discount, saved as they were that day | Later changes to a promotion must not change old reports |
| 4 | A free item (a reward) saved at its normal price with a discount of the same amount, not at ₱0 | It counts as an item sold, and the reward's cost is visible |
| 5 | How an order discount is split over its items, if it is | Item sales after discounts |
| 6 | What happens to discounts, points and stickers after a void, a refund or an item taken off, saved as new rows. Today, taking an item off a paid order refunds its full menu price | Points must match, and refunds must not pass what was paid |
| 7 | Points and sticker records that are only added to, each with a kind, amount, time, branch, order, and who made a manual change | Totals per period |
| 8 | The names of the new activity records | They need plain words and an approved list |

If one of these isn't there when Part E starts, that line is left out and reported to the Owner. It is not guessed.

## Permissions

Two new permissions, checked on the server for every page and file. They are editable demo defaults (questions 1 and 2).

| | Owner | Manager | Cashier | Kitchen |
|---|---|---|---|---|
| Overview, reports, daily summary (`reports.view`, exists) | Yes | Yes | No | No |
| Open the payments behind a figure (`payments.view`, exists) | Yes | Yes | No | No |
| Download files (`reports.export`, new) | Yes | No | No | No |
| Activity records (`activity.view`, new) | Yes | No | No | No |

A download also needs `reports.view`, and the payments file needs `payments.view`. A person whose role is changed loses access at their next click.

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`. Phases 7 and 8 may take the next numbers, so these get theirs when they are built.

| Migration | Adds | Undo |
|---|---|---|
| `add_report_fields` (Part B) | `order_items.category_id`, empty for existing lines. Indexes for finding item changes, order status changes and payment changes by date | Removes them. No money is lost, only which group an item was in when sold; reports then use today's group |
| `add_activity_permission` (Part C) | `activity.view`, for the owner | Removes the permission. Activity records stay |
| `add_export_permission` (Part D) | `reports.export`, for the owner | Same |

- **Part A needs no migration.** Part E adds one only if Phase 7's tables lack an index.
- **No table of ready-made daily totals.** They would be a second version of the truth. Figures are worked out each time, and speed is measured with a year of generated orders (100 a day). If a year's report takes more than 2 seconds locally, that is reported before anything is added.
- **Earlier code** ignores the new column.

## Main files

- **New code:** `Report/Period` (dates and branch), `Report/Sales`, `Report/Items`, `Report/PrepTimes`, `Report/Csv`, `Report/ReportController`, `Audit/ActivityLog` (reading), `Audit/ActivityText` (plain words and approved list), `Audit/ActivityController`.
- **Changed code:** `Order/Summary` (one day becomes a one-day period of the same calculation), `Order/SummaryController`, `Payment/Reconciliation`, `Ops/OpsController`, `routes.php`. Part B: `Order/OrderService`, only to save the group with a new line.
- **Views:** overview, daily summary, team menu tabs; new reports and activity pages. The bars reuse today's, always with the number in text. No chart library.
- **New routes:** `GET /admin/reports`, `/admin/reports/items`, `/admin/reports/preparation`, and in Part E `/admin/reports/loyalty` (`reports.view`); `POST /admin/reports/export` (`reports.export`); `GET /admin/activity` (`activity.view`). The export is a POST with the usual form check, so a link from elsewhere can't start one.
- **Tests:** new `VisitorReportTest.php` and `VisitorActivityTest.php`. `SummaryTest.php`, the access tests and the migration tests change.

**Overlap with Phase 7.** Both phases change `Summary`, `Reconciliation` and `OrderService`. That is the reason to build Phase 9 after Phase 7. Part C touches the least and could go first if the Owner wants to start early.

## How it is checked

- **The worked example,** compared with amounts typed in by hand, not with the code's own calculation.
- **A larger made-up month** with every kind of case: counter and online, both methods, voids of both kinds, corrections, partial and full refunds, a refund on a later day and in a later month, items taken off before and after payment, cancelled orders, orders from before payments were recorded.
- **Everything adds up:** gross sales minus discounts equals the payments; the days, methods, channels, items and groups each add up to the same total; the file equals the screen; one day equals the daily summary.
- **Dates:** a payment at 23:59:59 and one at 00:00:00; month ends; 29 February; one day; 366 and 367 days; dates swapped, in the future or not dates.
- **Branch:** a second branch made for the test never appears in the first one's figures.
- **Past days stay the same** as before the change, except for the labels.
- **Mismatches made on purpose** are each found, including items that don't add up to their order.
- **Items:** renamed, moved to another group, hidden, and lines without a saved group.
- **Preparation:** undo and ready again, "Hand over now", "All ready" without a start, an item taken off, an order finished after midnight, no data at all.
- **Access:** every new route and file for every role, signed out, and after a role change. Nothing is reachable by typing the address.
- **Activity:** each kind of record is readable; a record with a planted email, phone, password or unknown detail never shows it, in the page or its source; no way to change or delete one. A test fails if the app writes a kind of record that has no plain text.
- **Exports:** names starting with `=`, `+`, `-` or `@`; the peso sign, accents and commas; an empty period; no personal details; the download is recorded.
- **Undo and upgrade again.** Full suite before each commit (166 today).
- **Browser,** on a separate throwaway database: 1280, 768 and 390 px, and by keyboard. The files are opened with a spreadsheet program if one is available here; if not, that is reported as not checked.

## Not in this phase

- Tax reports, official receipts, accounting files, profit, cost of goods and stock.
- Cash drawer counts and closing a shift.
- Sales or preparation times by team member.
- Reports sent by email, scheduled reports, PDF files. The pages can be printed from the browser.
- Comparing two periods, busiest hours and forecasts.
- Adding up several branches, or a screen to manage branches.
- Customer lists or a customer's buying history.
- Referral and message figures (Phase 8).
- Changing how discounts, points or stickers work (Phase 7).
- Any hosting change. The live case-study site stays as it is.

## Decisions on how it works

1. **Refunds count on the day the money goes back.** Proposal: keep this, as the daily summary does today. Finished days never change, and cash and GCash match what happened that day. The alternative, taking a refund off the original day, changes days that were already closed.
2. **Saving the group with each order line.** Proposal: yes, from Part B on. Moving an item later then doesn't change past reports. The alternative is always using today's group, which needs no database change.
3. **Overview and daily summary.** Proposal: keep both. The overview is for any period; the daily summary is for closing one day. The alternative is one page for both, which is fuller and slower to read at closing time.

## Business questions

Nothing below is assumed. "Suggested demo setting" is what gets built if you approve the plan without an answer. It is not café policy.

| # | Question | Blocks | Suggested demo setting |
|---|---|---|---|
| 1 | **Downloads:** who may download report files? | No | Only the owner. A file can be passed on, so this is the careful choice |
| 2 | **Activity records:** may managers see them too? | No | Only the owner, because the records include the manager's own changes |
| 3 | **Figures by team member:** should reports show who sold how much or worked how fast? | No | No. It affects staff, so the café should decide it with them |
| 4 | **Keeping records:** how long are activity and payment records kept? | Not the build. **Blocks real use,** with the final privacy wording | No automatic deletion, as today |
| 5 | **Slow orders:** when does a counter order count as slow in the report? | No | The "Late" setting from Opening hours (15 minutes in the demo) |

The questions about VAT, service charge and receipts from Phase 5 are still open. They don't block this phase, but they do block using these figures for a real business.

## Result of Part A, 25 Dec 2026

Built and committed on `dineflow` (`40d0313`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. No migration, nothing pushed or deployed.

- **Full suite:** 216 passed, 0 failed, 0 skipped (9 new, in `VisitorReportTest.php`), run in ten parts at the same time, each on its own throwaway database.
- **The worked example** gives exactly the amounts typed in by hand. A made-up month with every kind of case adds up by day, method and channel, and matches the daily summary.
- **Past days didn't change.** The daily summary of 366 days (36,500 generated orders) was worked out with the earlier and the new code: no differences.
- **Speed, slower than the plan's 2 seconds for a year.** With 100 orders a day, a full year takes about 3 seconds locally: 1.4 for the figures and 1.8 for the matching check. A month takes about 0.2 seconds and a day 0.02. As agreed, nothing such as an index was added. The Owner was told before approving and asked for no change.
- **Browser,** on a separate throwaway database: overview, Reports and daily summary measured at 390, 768, 1180 x 820 and 1280 px, and none is wider than the screen. Also looked at: a full year, a wrong date, a second branch, mismatches made on purpose. The period, branch and payment lists were used with the keyboard only, and the focus was always visible.
- **Fixed after the browser check:** on a phone the net sales column was cut off, and amounts of a million pesos and more made the overview too wide.

### Choices made while building

- **Active members** need an order that was really paid. An order paid completely by a reward doesn't count for this.
- **A ₱0 payment that ended because its order was cancelled** isn't counted as a voided payment. Nobody entered it by mistake.
- **Voids and corrections** count on the payment's day. Both are only possible on that same day.
- **Orders without a saved branch** belong to the default branch. A branch the person may not see gives a message and shows the current one.
- **Links to payments** appear only for people who may open payments, and only for the branch they work in.
- **The day-by-day list** is hidden for a single day. The bars compare sales.
- **Discounts** appear on the overview only when there are any.
- **The matching check** also checks the items of orders from before payments were recorded.
- **On phones and upright tablets** each table row becomes a small block with its labels.

### Not checked

- A real phone or tablet, a screen reader, and browsers other than the built-in one.
- Hostinger: speed there may differ.
- `tto_local`: the pages weren't opened on it.

Two existing tests are touchy, with or without Part A. Several privacy tests look for "0917" in the whole page and fail if a stylesheet's version number happens to contain it; saving that file again fixes it. "UNDO keeps today's sold-out marks" fails when the suite is split into 15 parts, but not in 10.

## Result of Part B, 25 Dec 2026

Built and committed on `dineflow` (`e899999`, `45b6daa`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Parts C to E are not built. Nothing pushed or deployed, and `tto_local` was not upgraded.

- **Built:** the pages Items and groups, and Preparation times; the top five items and the groups on the overview.
- **The migration `0027_add_report_fields` only adds indexes.** Phase 7 (`0024`) already added `order_items.category_id` and saves it with each new line. Undoing `0027` leaves that column, because points use it. Undoing and upgrading again is tested.
- **Full suite:** 223 passed, 0 failed, 0 skipped (7 new, in `VisitorReportItemsTest.php`), run in ten parts at the same time, each on its own throwaway database.
- **Everything adds up.** In the worked example, the made-up month and a generated year, the items and the groups each add up to gross sales exactly.
- **Speed,** with a year of generated orders (100 a day), measured locally. **A full year of preparation times is slower than the plan's 2 seconds.** Its queries were rewritten once (5.6 seconds before); nothing else was added. The Owner was told before approving and asked for no change.

| | Year | Month | Day |
|---|---|---|---|
| Items and groups, with extras | 0.5 to 0.6 s | 0.1 s | 0.01 s |
| Preparation times | 2.8 to 3.6 s | 0.5 to 0.8 s | 0.03 s |
| Overview, with its matching check | 3 to 4 s | 0.4 to 0.6 s | 0.03 s |

- **Browser,** on a separate throwaway database with a full year's amounts: both new pages, the overview, Reports and the daily summary measured at 390, 768, 1180 x 820 and 1280 px, and none is wider than the screen. Also looked at: a long item name, an item removed from the menu, a second branch, a period without data. The report tabs, periods and sorting were used with the keyboard only, and the focus was always visible.
- **Fixed after the browser check:** on a phone, totals of ten million pesos and more touched each other on the overview, and the "Slow" and "On time" figures squeezed their explanation. The sort buttons now say "By amount" and "By quantity".

### Choices made while building

- **An item sold in two groups** in one period shows both, the latest first. Its sales count in the group saved with each line.
- **Group names** are today's names. Only the group itself is saved with a line.
- **An item with only a refund** in the period is listed with quantity 0.
- **The daily summary's top items** use the same list, so a renamed item is one row there too.
- **"Slow"** means the "Late" minutes or longer, as on the kitchen screen, with today's setting.
- **An order cancelled after it was ready** still counts, so past days don't change.
- **Two of the same item in one order line** count as one measurement.
- **Time until started** is shown for online orders too, with a note that a long wait is normal.

### Not checked

- A real phone or tablet, a screen reader, and browsers other than the built-in one.
- Hostinger: speed there may differ.
- `tto_local`: the pages weren't opened on it.

## Result of Part C, 25 Dec 2026

Built and committed on `dineflow` (`765845c`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Parts D and E are not built. Nothing pushed or deployed, and `tto_local` was not upgraded.

- **Built:** the page Activity (`/admin/activity`), for the owner only, with a tab in the team menu and a link on the overview. All 57 kinds of record in the code have plain text, including the points, rewards and sticker records from Phase 7.
- **The migration `0028_add_activity_permission`** adds the permission `activity.view` for the owner. Undoing it removes the permission and keeps every record. Undoing and upgrading again is tested.
- **Full suite:** 230 passed, 0 failed, 0 skipped (7 new, in `VisitorActivityTest.php`), run in ten parts at the same time, each on its own throwaway database. An earlier run had one failure, in the Phase 7 test "A REWARD AT THE COUNTER". It looks for "400" in the whole page, and most likely found it in a random form code. It wasn't changed, and passed in the final run.
- **Hidden details:** each kind of record was tested with planted emails, phone numbers, a password, a link and unknown details, also in place of each allowed detail. None appeared on the page or in its source.
- **Records can't be changed:** there is one address and it only reads. A test fails if any other code reads, changes or deletes the records, or if the app writes a kind without plain text.
- **Speed,** with a year of generated records (259,000, about 7 for each of 100 orders a day), measured locally: every search takes less than 0.1 seconds, by period, kind, team member or order number, also over a full year. Only paging to the very last of 5,184 pages takes 1 to 2 seconds. No index was needed.
- **Browser,** on a separate throwaway database with those records and an example of every kind: measured at 390, 768, 1180 x 820 and 1280 px, and none is wider than the screen. The periods, search, paging and order number were used with the keyboard only, and the focus was visible.
- **Fixed after the browser check:** the owner's team menu has 14 screens now and no longer fitted at 1280 px, so its spacing is a little smaller. On narrower screens it slides sideways, as before. The focus on lists is clearer.

### Choices made while building

- **Two more kinds to search by** than planned: "Points, rewards and stickers" and "Customer accounts". Otherwise those records could only be found under "All kinds". The plan had left the points records for Part E.
- **An order number searches all days,** as on the Payments page. The period is hidden meanwhile.
- **"Done by"** finds what a team member did, not what was done to their account.
- **Names of items, devices, rewards and campaigns** are shown as typed, unless they look like an email, a link, a phone number or a code. Then they are hidden too.
- **A campaign's description,** like a menu text, is only shown as changed.
- **A points or sticker correction** shows the old and new balance, but never whose it is.
- **The screen** is saved with orders, payments at the counter and rewards. For other kinds it is the screen where that change is made. Sold out can be set on two screens, so it says "Orders or Menu".
- **Names of team members, groups, rewards and devices** that a record holds only as a number are today's names.

### Good to know

- **Not everything on the menu is recorded.** A new name, price, or showing and hiding is. A change to an item's description, group or photo has never been recorded, so it isn't on the page. That wasn't changed here.

### Not checked

- A real phone or tablet, a screen reader, and browsers other than the built-in one.
- Hostinger: speed there may differ.
- `tto_local`: the page wasn't opened on it, and it needs `0028` first.

## Result of Part D, 25 Dec 2026

Built and committed on `dineflow` (`552f1f1`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Part E is not built. Nothing pushed or deployed, and `tto_local` was not upgraded.

- **Built:** four files for a spreadsheet, for the owner only: sales by day, payments and refunds, items and groups, and preparation times. The buttons are on the report each file belongs to, for the days and branch shown there.
- **The migration `0029_add_export_permission`** adds the permission `reports.export` for the owner. Undoing it removes the permission and keeps every record. Undoing and upgrading again is tested.
- **Full suite:** 239 passed, 0 failed, 0 skipped (9 new, in `VisitorExportTest.php`), run in ten parts at the same time, each on its own throwaway database.
- **The files match the screens.** The worked example gives the amounts typed in by hand. The made-up month, single days, a period over two months and an empty one give the figures of the screen, in total and by day, method, item and group.
- **Privacy:** names, phones, GCash references, typed notes, typed reasons and team members were planted everywhere. None appeared in any of the four files.
- **Safe to open:** item, group, extra and branch names starting with `=`, `+`, `-` or `@` get an apostrophe in front, in the file only. Opened in Excel on this computer: no formula in any file, amounts are numbers (also negative ones), dates are dates, and ₱ and é are right.
- **Recorded:** each download is in the activity records, with who, which report, which period and how many rows. When the record can't be saved, there is an error page and no file.
- **Speed,** with a year of generated orders (36,500), measured locally. **A year of preparation times takes longer than 2 seconds,** like its page. A year of payments is 31,642 rows and 2 MB.

| | Year | Month |
|---|---|---|
| Sales by day | 0.8 to 0.9 s | 0.1 s |
| Payments and refunds | 1.7 to 1.9 s | 0.2 s |
| Items and groups | 0.5 s | 0.1 s |
| Preparation times | 2.5 to 2.9 s | 0.4 to 0.5 s |

- **Browser,** on a separate throwaway database with that year: the three report pages measured at 390, 768, 1180 x 820 and 1280 px, and none is wider than the screen. The buttons are 44 px high. They were used with the keyboard only, and the focus was visible. A wrong period was looked at too.

### Choices made while building

- **The payments file has a row for each payment and each refund.** A refund is on the day the money was given back, also for an earlier sale. Payments, refunds and voided payments each have their own column, so each column adds up to the figure on the screen.
- **Orders from before payments were recorded** have no payment, so no row. Their total has its own line at the end, so sales still match the screen.
- **A ₱0 payment that ended because its order was cancelled** is left out, as on the screen.
- **Amounts are in pesos with two decimals,** without a sign for the currency, so a spreadsheet can add them up. Preparation times are in minutes.
- **The items file also has the extras,** and the preparation file also says what wasn't measured, like their pages.
- **"Rows" in the activity record** are the rows with figures, without headings and totals.
- **A wrong period makes no file.** The page says what's wrong instead, and nothing is recorded.
- **A new kind to search by** on the Activity page: "Report downloads".
- **A download of another branch** also needs the permission there. The record names that branch.

### Good to know

- **The record says that a file was made,** not that it was saved or opened. A download that the browser stops is recorded too.
- **Excel can show dates as "####"** until the column is made wider. The dates themselves are right.

### Not checked

- Other spreadsheet programs, and Excel set to a country that separates cells with a semicolon.
- The browser's own "Save" step: the file was read in the browser and made by the same code for Excel, but not saved with a button.
- A real phone or tablet, a screen reader, and browsers other than the built-in one.
- Hostinger: speed there may differ.
- `tto_local`: the pages weren't opened on it, and it needs `0029` first.

## Result of Part E, 25 Dec 2026

Built and committed on `dineflow` (`befd1b5`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. It is the last part, so Phase 9 is finished. Nothing pushed or deployed, and `tto_local` was not upgraded.

- **Built:** the page Discounts and loyalty (`/admin/reports/loyalty`) for the owner and managers, a panel with the same figures on the overview, and a fifth file for a spreadsheet, for the owner only.
- **No migration.** The tables of Phase 7 have what is needed, and `0030` stays free.
- **Full suite:** 247 passed, 0 failed, 0 skipped (8 new, in `VisitorReportLoyaltyTest.php`), run in ten parts at the same time, each on its own throwaway database.
- **The amounts match** the ones typed in by hand and the saved rows, in total and for each day: refunds, voids of both kinds, a payment taken again, cancelled orders, items taken off before and after paying, expired points, balances below zero, deleted accounts, a second branch and empty periods. Discounts always equal "Discounts" in the sales report.
- **The tests notice mistakes:** the code was broken on purpose in five places, in a copy. Four were noticed; the fifth showed a missing test, about a full card used on an order that is cancelled after the account was deleted. That test was added.
- **Privacy and safety:** no customer's name, contact details or note on the page or in the file, and no team member in the file. A reward or campaign name that looks like a formula is harmless in the file. Opened in Excel: no formulas, amounts are numbers and dates are dates.
- **Speed,** with a year of generated records (36,500 orders, 9,100 used rewards, 34,280 rows of points, 16,426 of stickers), measured locally. All of it stays under 2 seconds.

| | Year | Month | Day |
|---|---|---|---|
| Page, all its figures | 1.3 to 1.4 s | 0.2 s | 0.03 s |
| File (9,144 rows, 0.8 MB for the year) | 1.3 to 1.5 s | 0.2 s | 0.04 s |
| Added to the overview | 0.4 s | 0.1 s | 0.02 s |

- **Browser,** on a separate throwaway database with that year: the new page, the overview and Items and groups measured at 390, 768, 1180 x 820 and 1280 px, and none is wider than the screen. The periods, dates, download button and list of orders were reached with the keyboard only, and the focus was always visible.
- **Fixed after the browser check:** on a phone, "×" and its number could end up on two lines.

### What Part E needed from Phase 7, checked in the code and tables

| # | Needed | Found |
|---|---|---|
| 1 | Discount saved on the order | Yes: `orders.discount`, in whole pesos. It only changes with the order itself, when an item is taken off before paying or a payment is voided |
| 2 | Item prices stay at the menu price | Yes. `orders.total` is what is paid |
| 3 | Kind and name of each discount as they were | Yes, in `reward_redemptions` |
| 4 | A free item at its normal price | Yes |
| 5 | How a discount is split over the items | **No.** Only which item was free. So the item list stays before discounts and now says why |
| 6 | Changes after a void, refund or item taken off, as new rows | Yes for points and stickers. A used reward keeps one row with the times it was used and returned |
| 7 | Points and sticker rows that are only added to | Yes. **One gap:** the row of a full card has no branch. The branch of the sticker that filled it is used, which is saved just before it |
| 8 | Names of the activity records | Yes. All have been on the Activity page since Part C, so nothing was added there |

### Choices made while building

- **By kind** means what paid for the discount (points or a full sticker card), and below that each reward, with "Money off" or "Free item". A renamed reward is one row, under the last name it was used with.
- **A discount counts what was really taken off the paid order.** That can be less than the reward's value, when an item was taken off before paying.
- **A discount stays when the order is refunded later,** like the sale itself. The refund is in Refunds, and the points are "given back" on that day.
- **Two more rows than planned** in the points and stickers lists, "Given back" and "Ended with deleted accounts". Without them the rows wouldn't add up to the change.
- **Points and stickers count on the day they were saved,** and discounts on the day of payment. For an order made on one day and paid on another, they are on different days. The page says so.
- **Points customers hold now** is for today, whatever period is chosen, and for all branches, because points belong to no branch. Points past their last day are left out, also before they are written off. Balances below zero have their own line.
- **Cards completed** counts each card once, when it is full for the first time. The page says how many of them lost a sticker since.
- **A discount without a recorded reward** gets its own line, "No reward recorded", so the total always matches. The matching check lists the order.
- **The orders behind the discounts** are listed on the page, the newest 50, with a link for people who may open payments. The file has all of them.
- **The overview's panel** appears only when there is something to show.

### Good to know

- Points and the sticker campaign are still switched off, so on a café without them the page is empty.

### Not checked

- A real phone or tablet, a screen reader, and browsers other than the built-in one.
- The browser's own "Save" step for the file, and other spreadsheet programs than Excel.
- Hostinger: speed there may differ.
- `tto_local`: the page wasn't opened on it. It needs the earlier migrations first (up to `0029`).
