# Phase 7: Points and sticker cards

Plan written 25 Dec 2026. **[Confirmed / Approved]** by the Owner on 25 Dec 2026, with all four decisions on how it works and all ten suggested demo settings.

## Objective

Customers with an account collect points and stickers when they buy, and use them for rewards the café sets up. Every point and sticker comes from one paid order, is given once, and is taken back when the money is given back. A reward can't be used twice. Built locally on `dineflow` in three parts, each tested and committed on its own.

**Scope.** This follows Phase 7 of the master plan: points, sticker campaigns and their rewards. The only discount it adds is the one a reward gives. The master plan also lists general promotions and discount rules, but puts them in no phase; they are not planned here (question 10).

## Already done

This is kept, not built again.

| Needed for Phase 7 | Today |
|---|---|
| Customer accounts; orders linked to them | Done (Phase 2) |
| Attaching an account at the counter, by exact email or mobile number, with limited searches | Done (Phase 5) |
| Payments, voids and refunds, each recorded once and never deleted | Done (Phase 5) |
| "Picked up" only when paid; an item taken off with its refund | Done (Phases 5 and 6) |
| Order lines keep their own names and prices | Done |
| Activity records, roles and permissions | Done, reused here |
| A "Rewards" box in the customer's account | A placeholder that says nothing is earned yet |

## Gaps found

| Gap | What happens today |
|---|---|
| Points, stickers, rewards | No records, rules or screens |
| Discounts | An order has only a total, which always equals its lines |
| Orders worth ₱0 | A free drink ordered alone would have nothing to pay, but "picked up" needs a payment |
| Taking an item off | Refunds its menu price. With a discount, that could be more than the customer paid for it |
| Counter lookup | A phone number is enough to attach an account. That is fine for collecting, but not for spending someone's points |
| Item groups | A saved order line doesn't keep its menu group, so "drinks only" rules couldn't be checked later |
| Deleting an account | Knows nothing about points |

## Part A: collecting points

- **Every account collects.** There is nothing to join. Guest orders don't collect, and points aren't added to an order later.
- **When:** once the order is both paid and picked up (decision 1). A "Hand over now" sale counts at once.
- **How many:** the money that counts, divided by the pesos per point, rounded down. The server works it out from the saved order and its payment.
- **The money that counts:** items in the groups that collect, minus any reward and any refund. It can never be more than the customer really paid.
- **Rules are data:** on or off, pesos per point, smallest order, groups that collect, and expiry. Saving a change makes a new version, and nothing old is recalculated. An order follows the rules in force when it was placed. Orders placed before this phase never collect.
- **The ledger is the truth.** Each row says how many points, why (collected, used, returned, taken back, corrected, expired, closed), for which order, who did it and when. Rows are only added. The balance is stored beside it, changes in the same save, and must equal the sum of the rows.
- **Rewards page in the account:** the balance, when it expires, and every row in plain words. The order page says how many points the order will give after pickup.
- **Expiry:** the whole balance expires after a number of months without collecting or using any. The date is always shown. A shorter period never takes effect sooner than 30 days after the change.
- **Corrections:** a manager finds the account by its full email or mobile number, then adds or removes points with a reason from a list. A correction can't take the balance below zero, and it is in the ledger and the activity records.

## Part B: rewards and using points

- **A reward** has a name, a price in points and one of two kinds:
  - **Money off:** a fixed amount, with a smallest order at least as high, so it never brings an order to ₱0.
  - **Free item:** one item from chosen groups, up to a price limit. The customer pays extras and anything above the limit. The item must be in the order and not sold out.
- **One reward per order.** Its name and value are copied to the order, so later changes don't alter it. Once used, a reward can be hidden or renamed but its value can't change; the café makes a new one instead.
- **Online:** a signed-in customer picks a reward on the order page and sees the reward and the new total before sending. Points are taken when the order is saved. If anything changed, nothing is saved and the page says why.
- **At the counter:** the customer opens the reward in their account and gets a six-digit code (decision 3). It works once, for 5 minutes. The cashier types it, and the account and the reward are added to the order. Points are taken only when the sale is saved. Without a phone at hand, the customer can still collect, but not use a reward.
- **The order** keeps its total as the amount to pay, and stores the discount beside it, in whole pesos like the total. Item prices stay at the menu price; the discount is not split over the items. So a payment still always equals the order's total. The POS, order page, order slip and payment details show the items, the reward and the total.
- **Orders worth ₱0:** at the counter or at pickup, the cashier taps "Nothing to pay". This saves a ₱0 payment marked "Reward", so the pickup rule, history and checks work as for any order. It counts as neither cash nor GCash.
- **The kitchen** sees the item like any other, without the reward.

## Part C: sticker campaigns

- **A campaign** has a name, description, first and last day, groups that qualify, how stickers are given, the number needed, the reward, how many cards each customer can fill, and the last day to use the reward.
- **How stickers are given:** one per order from a smallest amount, or one per qualifying item with a limit per order.
- **Joining:** the customer taps "Join" in their account. Orders placed after joining and within the dates count, and stickers arrive at pickup, like points.
- **The card** shows its stickers, how many are left, and the last day. Extra stickers go to the next card if the campaign allows one.
- **A full card gives its reward once.** It is used like a reward bought with points, online or with a code, and costs no points.
- **Fixed once someone joins:** the dates can be extended and the text changed, but not the rules, the number needed or the reward. "Stop" ends collecting early; rewards already earned stay valid until their last day.
- **The free item itself gives no sticker,** because nobody paid for it.
- **Same record keeping as points:** a ledger with rows that are only added, and corrections by a manager with a reason.

## What happens when an order changes

This is the same whether the change comes from the orders screen, the POS, the owner area or the customer.

| What happens | Points and stickers from this order | Reward used on this order |
|---|---|---|
| Cancelled before it was paid | None were given | Returned: the points come back, or the card's reward can be used again |
| Voided, keeping the order | Taken back if already given. Given again after the right payment and pickup | Stays used |
| Voided, cancelling the order | Taken back | Returned |
| Full refund before pickup (cancels the order) | None were given | Returned |
| Full refund after pickup | All taken back | Returned (question 6) |
| Partial refund | Points are worked out again from the money kept. Per-order stickers stay only if the money kept still reaches the smallest amount. Per-item stickers stay, because the refund names no item | Stays used |
| One item taken off | The item never counts | Stays, unless it was the free item; then it is returned |
| Wrong payment method corrected | No change | No change |
| Account deleted | Nothing more is given or taken back | The order keeps its discount. Nothing is returned later |

- **Points already spent:** if points are taken back after the customer used them, the balance goes below zero and new points fill it first (decision 4).
- **A full card that loses a sticker:** if its reward wasn't used, the reward is withdrawn until the card is full again. If it was used, it stays used, and the missing stickers come off the next card.
- **Refunds are always money really paid.** The value of a reward is never given out as cash.
- **Taking an item off a discounted order:** the server works out what is left to pay without the item, keeping the reward but never more than the remaining items. Unpaid: that becomes the total. Paid: the refund is the difference, and the order's total stays. The total never goes up.
- **If that would leave a paid order at ₱0,** taking the item off is refused with the reason. A full refund cancels the order and returns the reward, and the rest can be ordered again.
- **Taking off an item the reward paid for completely** gives back no money, so no refund is recorded, only the item and the returned reward. It still counts as sold in the top items, like any item taken off after payment.
- **An unfinished ₱0 order** can be cancelled from the orders screen on any day, because no money was taken. After pickup, a manager voids it the same day, as with other payments.
- **Returned rewards** keep their own last day. A returned reward doesn't extend a campaign.

### Two requests at once

- **Given once.** Points and stickers are worked out as "what this order should have given by now", and only the difference is saved, while the order is locked. A second run adds nothing. The database also refuses a second row for the same payment, refund or void.
- **Used once.** Two tablets, or a phone and a tablet, using the same points or the same full card: one succeeds. The other is told, and saves neither an order nor a payment. The database allows one live use of each card reward and one live reward per order.
- **Using points while an earlier order is refunded:** they happen one after the other. Either the reward is refused, or the balance goes below zero as above.
- **The same form sent twice** makes one order and takes the points once.
- **Deleting the account during an order:** if the account goes first, the order isn't saved with the reward, and the screen says so.

### Deleting an account

- The delete page says how many points and rewards will be lost, and asks for the password as today.
- The balance is closed with one last row, and unused rewards and codes end. This can't be undone. A new account with the same email starts at zero.
- The ledger rows stay for the café's totals, without name, email or phone. They are still tied together by an internal number, which the draft privacy page will say.
- Accounts closed after 24 months without a sign-in follow the same steps. The email sent 30 days before will also mention the points.

## Daily summary and checks

- **Sales stay the money taken,** so they are already after rewards. A separate line shows "Given as rewards", so it is never mixed up with sales or refunds.
- **₱0 orders** are counted on their own and left out of the average, because they would pull it down. The Phase 9 plan counts every paid order in its average, so that definition is updated when Phase 9 is built. Top items stay at menu prices, before rewards.
- **"Payments and orders"** also reports: a discount without a reward record, or the reverse; an order whose items minus its discount don't match its total; and an order whose points or stickers don't match its payment.
- **The points page** reports any balance that differs from its ledger. These checks only report. They never correct a record.
- Reports over longer periods stay in Phase 9.

## Permissions

Two new permissions, as editable demo defaults. The master plan lists loyalty setup under the owner in one place and under the owner or manager in another, so question 1 asks.

| | Owner | Manager | Cashier | Kitchen |
|---|---|---|---|---|
| Set points rules, rewards and campaigns (`loyalty.manage`) | Yes | Yes | No | No |
| Look up an account's points and correct them (`loyalty.adjust`) | Yes | Yes | No | No |
| Attach an account, accept a reward code (`pos.use`, on a registered POS) | Yes | Yes | Yes | No |

Customers see and use only their own points. A cashier sees the reward and the new total, not the customer's balance or history.

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`.

| Migration | Adds | Undo |
|---|---|---|
| `0024_create_points` (Part A) | `loyalty_rules`, `loyalty_accounts`, `loyalty_transactions`; the rules version on `orders`; `order_items.category_id`, the menu group; both permissions | Removes the permissions. Removes the rest only when no points were ever given |
| `0025_create_rewards` (Part B) | `loyalty_rewards`, `reward_redemptions`, `reward_codes`; `orders.discount` | Removes them only when no reward was ever used, because they explain a total |
| `0026_create_sticker_campaigns` (Part C) | `sticker_campaigns`, `campaign_enrollments`, `sticker_transactions`, `sticker_rewards`; the card reward on `reward_redemptions` | Removes them only when nobody ever joined a campaign |

- **Orders open during the upgrade** don't collect, because no rules were in force when they were placed. Nothing is made up for old orders.
- **Undoing Part B's code:** first finish or cancel open orders that have a reward. The earlier code reads the right total, but taking an item off would use the menu price.
- **Phase 9** has its own plan ([PHASE-9.md](PHASE-9.md)), which also asks for `order_items.category_id` and lists what its reports need from this phase. Whichever phase is built first adds the column, and the other skips it.
- **Branches:** points and rules are shared by all branches. Each ledger row records its branch.
- **The suggested settings** are added as editable data, with points and the campaign switched off until someone turns them on.

## Main files

- **Database:** `public/migrations/0024`–`0026`, `scripts/undo/0024`–`0026`.
- **New code:** `Loyalty/LoyaltyService` (the only place that gives, takes or returns points, stickers and rewards), `Loyalty/Rules`, `Loyalty/Rewards`, `Loyalty/Campaigns`, `Loyalty/Codes`, `Loyalty/LoyaltyController` (owner area), `Account/RewardsController`.
- **Changed code:** `Order/OrderService` and `Payment/PaymentService` (they call the service in the same save), `Order/Cart` (total with a reward), `Order/OrderController`, `Order/Summary`, `Payment/Reconciliation`, `Payment/Payments`, `Payment/PaymentController`, `Ops/PosController`, `Auth/Auth` (clears a typed code with the counter order), `Customer/Customers`, `Account/AccountController`, `routes.php`.
- **Views:** Rewards page, order page, order status, POS order and payment, order slip, payment details, daily summary; new pages for rules, rewards, campaigns and corrections; draft privacy, terms and order policy pages, still marked as drafts.
- **New routes:** `/account/rewards…` for a signed-in customer; `/pos/reward` with `pos.use` and a registered POS; `/admin/loyalty…` with the permissions above. No new public route.
- **Document:** `docs/modules/LOYALTY.md`, with the rules above as built. The master plan asks for refund behavior to be documented.
- **Tests:** new `VisitorPointsTest.php`, `VisitorRewardTest.php` and `VisitorStickerTest.php`; `order-worker.php` learns rewards. The payment, void, workflow, summary, account, access and migration tests change.

**Technical note.** Locks: the order, its items, its payment, then the points account. A new order locks menu rows, then the points account. All before the first plain read, with the existing retry; account deletion gets the same retry. A code is stored hashed, and wrong codes are limited like customer searches.

## How it is checked

- Points for each path to "paid and picked up": counter, hand over now, online at pickup, and a new payment after a void.
- Every row of the table above, at each stage, for points, both sticker kinds and both reward kinds.
- After every test, each balance equals its ledger, and each payment equals its order's total.
- **At the same moment, with two processes:** the same points used twice; the same full card used twice; the same form sent twice; using points against a refund and a cancellation; pickup against a refund; deleting an account against an order and a pickup.
- Changed form values: another customer's reward, a hidden or expired one, one that costs too much, a false discount. Nothing is saved.
- Codes: wrong, used, expired, replaced by a newer one, and too many tries.
- ₱0 orders: counter, online, cancelled, voided, order slip and summary.
- Taking items off with each reward kind, paid and unpaid, including the free item, two items in a row, and after a partial refund.
- Rules changed between ordering and pickup; expiry and campaign dates just before and after midnight in Manila.
- Every new route against every role, without a POS, with a revoked one, signed out, and as another customer.
- The kitchen page and its polling answer contain no points, rewards or names.
- Upgrade with open and finished orders, undo with and without records, and upgrade again. Past daily summaries don't change.
- The full suite (166 today), plus browser checks at 390, 768, 1180 x 820 and 1280 px and by keyboard. A real tablet can't be checked here.

## Not in this phase

- General promotions, discount codes, manual discounts by the team, and senior citizen or PWD discounts. The last two follow the law and need the accountant.
- Referrals, birthday gifts, and any message about points, by email or in the app (Phase 8). The account page shows everything until then.
- Loyalty reports over a period, and exports (Phase 9).
- Points for guest orders, or adding an account to an order after it was placed.
- Adding a reward to an online order after it was sent. The customer cancels and orders again, or uses it next time.
- More than one reward per order, choosing how many points to spend, sending points to someone else, and exchanging points for cash.
- Member levels, paper cards, and scanning a QR code.
- Using points without a connection.
- Any hosting change. The live case-study site stays as it is.

## Decisions on how it works

1. **When points and stickers are given.** Proposal: when the order is paid and picked up, so most cancellations have nothing to take back. The alternative is at payment, which is sooner for counter orders but takes points back more often.
2. **How points are used.** Proposal: a list of rewards with fixed prices, the same rewards for points and stickers. The alternative is "1 point = ₱1 off", which is more flexible, but customers can't choose a free drink.
3. **Using a reward at the counter.** Proposal: a one-time code from the customer's account, because a phone number isn't proof of who is asking. The alternative is to trust the attached account, which is faster but lets someone spend another person's points.
4. **Points already spent on a refunded order.** Proposal: the balance goes below zero. The alternative is to stop at zero, which is kinder but can be repeated to get free rewards.

## Business questions

Nothing below is assumed. "Suggested demo setting" is what gets built if you approve the plan without an answer. It is example data for a fictional café, not café policy, and can be edited.

| # | Question | Blocks | Suggested demo setting |
|---|---|---|---|
| 1 | **Who may set the rules,** rewards and campaigns, and who may correct points? | No | The owner and managers for both. At most 500 points per correction |
| 2 | **Collecting points:** how much for one point, and is there a smallest order? | No | 1 point for every ₱20. No smallest order |
| 3 | **Which items collect?** | No | All four groups: drinks, coffee beans, tea and pastries |
| 4 | **Rewards for points:** which ones, and how many points? | No | ₱50 off an order of ₱200 or more for 100 points (₱2,000 spent). A free drink up to ₱165 for 300 points (₱6,000 spent) |
| 5 | **Expiry:** do points expire? | No | After 12 months without collecting or using any |
| 6 | **Full refund after pickup:** does the customer get the used reward back too? | No | Yes |
| 7 | **Sticker campaign:** what does the café want to run? | No | "Eight drinks, one free": one sticker per drink, at most 4 per order, 8 for a free drink up to ₱165, one card per customer. Runs 30 days from when it is turned on, and the reward can be used until 30 days after the campaign ends |
| 8 | **Points and stickers from the same order?** | No | Yes, both. An order paid partly with a reward still collects on the money paid |
| 9 | **Closing unused accounts:** today an account closes after 24 months without a sign-in, even if the person still buys at the counter. Should a purchase count too? | No | No change to the approved rule. The email 30 days before mentions the points |
| 10 | **Other discounts:** does the café want general promotions? | No, but it needs its own plan | Not built. The POS has no discount button |

Before real use, ask DTI whether the sticker campaign needs a promotion permit, and ask the accountant how rewards and ₱0 orders must appear in the records. This plan is not legal or tax advice.

## Result of Part A, 25 Dec 2026

Built and committed on `dineflow` (`5751e94`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Parts B and C are not built. The rules as built are in [../modules/LOYALTY.md](../modules/LOYALTY.md).

- Full suite: 178 passed, 0 failed, 0 skipped (12 new, in `VisitorPointsTest.php`). It was run in nine parts at the same time, each on its own throwaway database.
- Tested with a second process at the same moment: pickup against a refund (both ways round), against the same pickup and against another order of the same customer; two corrections; deleting an account against a pickup and against a new order (both ways round); and a real deadlock, which was retried.
- Browser, on a separate throwaway database: the Rewards page, account page, order page, POS payment, points rules and a customer's points, across 390, 768, 1180 x 820 and 1280 px, though not every page at every size. A correction was made with the keyboard only.
- Fixed after the browser check: the points rules page was wider than a phone screen.
- The local database `tto_local` is upgraded, with points off. This happened earlier than planned: `migrate.php --help` was run to read its options, and it upgrades instead. Its 10 orders weren't changed.

### Choices made while building

- **Smallest order:** compared with the money kept on the whole order, not only the collecting groups. After a refund it must still be reached.
- **Expiry:** 2 to 60 months, or never. Points still expire while collecting is switched off, and can be used through their last day.
- **When expiry is written:** the next time the account is touched, or at a team sign-in. There is no scheduled job.
- **Corrections don't extend the expiry time,** unless they lift the balance from zero or below. The reasons are: missing points, sorry for a problem, points given by mistake, and undoing a correction.
- **Finding an account** is limited to 20 searches in 10 minutes. The email stays partly hidden, and nothing personal is in the page address.
- **A new menu group** doesn't collect until someone ticks it.
- **If an account is deleted while its order is being sent,** the order isn't saved and the screen says so. It can be sent again without an account.
- **Retrying after a deadlock** is now decided only by the outermost call, so half of a change can't be retried alone.
- **The Rewards page says that points can't be used yet.** This goes away with Part B.
- **The draft terms** also got a short text on points.

### Not checked

- A real tablet, a screen reader, a real email and Hostinger.
- Saving new rules was tested by the automated checks, not by hand in the browser.
- Daily summaries of past days weren't compared before and after the upgrade. The upgrade doesn't change orders' totals or payments.
- The final privacy and terms wording. Both are still drafts.

## Result of Part B, 25 Dec 2026

Built and committed on `dineflow` (`79970f2`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Part C is not built. The rules as built are in [../modules/LOYALTY.md](../modules/LOYALTY.md).

- Full suite: 193 passed, 0 failed, 0 skipped (15 new, in `VisitorRewardTest.php`). It was run in parts at the same time, each on its own throwaway database.
- Every row of the table under "What happens when an order changes" was tested for both reward kinds, except stickers.
- Tested with a second process at the same moment: the same points used on two phones, and on a phone and a tablet; one code typed on two tablets and used for two sales; the same form sent twice; using points against a refund (both ways round); two cancellations; a payment against a cancellation; deleting an account against an order (both ways round).
- Upgrade, undo without and with a used reward, and upgrade again were tested. Daily summaries stayed the same.
- Browser, on a separate throwaway database: 23 pages were measured at 390, 768, 1180 x 820 and 1280 px. None was wider than the screen. The main reward screens were also looked at, each at one or two of those sizes. Using a reward online, a ₱0 counter sale with a code, and choosing the kind of reward were done with the keyboard only.
- Fixed after the browser check: the page jumped past the heading of a new code, and a ₱0 sale was called "paid".

### Choices made while building Part B

- **Money off:** the smallest order must be more than the amount, not equal to it. Equal would allow a ₱0 order.
- **Free item:** the customer doesn't pick which one. It is the item worth most to them.
- **Points and a free item:** the free item is taken off the collecting money only if its own group collects.
- **A typed code** is held for 15 minutes for the cashier who typed it, so a sale can be finished after the 5 minutes. Opening a new code ends it.
- **Wrong codes:** at most 20 in 10 minutes for each cashier's session.
- **A reward's value** is also fixed while a customer has an open code for it.
- **Switching points off** stops collecting, not using. Rewards are stopped by hiding them.
- **"Given as rewards"** is counted before refunds, like sales, and only for orders with a payment.
- **A reward used by a deleted account** is marked "lost" if its order is cancelled later. No points are given to anyone.

### Not checked in Part B

- A real phone and tablet side by side, a screen reader, printing on paper, and Hostinger.
- Adding a reward was tested by the automated checks. In the browser, only its form was looked at.
- The local database `tto_local` is not upgraded yet. Until `php scripts/migrate.php` is run, order pages on the local site will fail.
- DTI and the accountant (rewards and ₱0 orders), before real use. The privacy, terms and order policy texts are still drafts.

## Result of Part C, 25 Dec 2026

Built and committed on `dineflow` (`f148400`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Phase 7 is finished. The rules as built are in [../modules/LOYALTY.md](../modules/LOYALTY.md). The approved demo campaign, "Eight drinks, one free", is in the database and switched off.

- Full suite: 207 passed, 0 failed, 0 skipped (14 new, in `VisitorStickerTest.php`). It was run in twelve parts at the same time, each on its own throwaway database.
- Every row of the table under "What happens when an order changes" was tested for both sticker kinds, and for a full card with both reward kinds.
- Campaign dates were tested one second before and at midnight in Manila: the first day, the last day to collect, the last day to use the reward, and after moving the dates later.
- Tested with a second process at the same moment: the same full card on two phones, and on a phone and a tablet; the same form sent twice; using a card against the refund of the order that filled it (both ways round); two pickups that fill a card; one order picked up or cancelled on two screens; pickup against a refund (both ways round); joining twice, and joining against switching off; deleting an account against an order (both ways round) and against a pickup.
- Upgrade, undo with and without a customer who joined, and upgrade again were tested. A past daily summary stayed the same.
- Browser, on a separate throwaway database: the Rewards page, account page and owner pages were looked at or measured at 390, 768, 1180 x 820 and 1280 px, not every page at every size. None was wider than the screen. Joining, using a full card online, entering a code on the POS and opening "Stop" were done with the keyboard.
- Fixed after the browser check: two full cards of one campaign were offered twice on the order page; a mistake in the campaign form showed no message at the top on a phone; and the sticker correction chose the first campaign by itself.

### Choices made while building Part C

- **The reward of a campaign** is picked from the Rewards page, so its settings are in one place.
- **Dates:** all three are filled in, or none. Without dates, turning the campaign on makes it start that day, with 30 days to collect and 30 more to use the reward.
- **Joining is possible before the first day,** but only orders from the first day count.
- **An order placed in time and picked up later** still gives its stickers, also after "Stop". This needed one column more than planned: `orders.campaign_ids`.
- **An order that nobody paid for (₱0)** gives no stickers.
- **"Stop" is final** once someone joined. Before that, it only switches the campaign off.
- **Several cards:** the newest unused reward is withdrawn first.
- **Correcting stickers:** at most one full card's worth at a time.
- **Undoing older migrations:** the undo scripts of Parts A and B now also keep their tables while a sticker campaign still exists in the database. Otherwise they would stop halfway.
- **Running the tests:** `TEST_PART=2/9` runs one share of them.

### Not checked in Part C

- A real phone and tablet side by side, a screen reader, a real email, printing on paper, and Hostinger.
- Adding and saving a campaign was tested by the automated checks. In the browser, only the form and one refused save were tried.
- The local database `tto_local` is not upgraded yet. Until `php scripts/migrate.php` is run, order pages on the local site will fail.
- DTI and the accountant, before real use. The privacy and terms texts are still drafts.
