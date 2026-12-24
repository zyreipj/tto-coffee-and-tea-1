# Phase 5: POS tablet

Plan written 25 Dec 2026. **[Confirmed / Approved]** by the Owner on 25 Dec 2026, with the three decisions on how it works. The business questions are still open, so Part C waits.

## Objective

The team can take a walk-in order at the counter, record how it was paid, and show or print a receipt. Online orders are paid through the same steps at pickup. Every peso recorded belongs to one order, was recorded once, and is never deleted. Built locally on `dineflow` in three parts, each tested and committed on its own.

## Already done

This is kept, not built again.

| Phase 5 item in the master plan | Today |
|---|---|
| Staff sign-in, roles, permissions checked on the server | Done (Phase 2) |
| Registering and revoking a POS tablet; `/pos` refuses other browsers | Done (Phase 2) |
| POS layout for tablets, menu by group, prices, sold-out labels | Done, but display only: items can't be tapped |
| Prices, extras, sold out and totals checked on the server while saving | Done in `OrderService`, reused here |
| Sending twice makes one order | Done, with a one-time key |
| Status changes, with who and from which screen | Done |
| Order lines keep their own names, prices and extras | Done. Receipts are built from them |
| Activity records | Done, reused for payments |

## Gaps found

| Gap | What happens today |
|---|---|
| Order service | Records every new order as made by a customer on the website |
| Ordering hours | Pausing online orders, or the last 30 minutes before closing, would also stop the counter |
| Order being built | Kept in one place per browser, shared with the website's cart |
| Money | No payment, refund or receipt records. "Picked up" counts as a sale |
| Cancelling | Nothing stops a paid order from being cancelled, by the team or online by the customer, with the money still kept |
| Orders screen | Always says "to pay at pickup", and wouldn't refresh when only a payment changes |
| Customer's order page | Always says "Pay when you pick up" |

## Part A: selling at the counter

- **Building an order.** Tap an item, choose hot or iced, extras, quantity and a note. Items with nothing to choose are added in one tap. Search by name, or jump to a group. The current order stays beside the menu on a landscape tablet and below it on a small screen.
- **The counter's own order.** It is separate from the website cart and is cleared when the person signs out, so the next person doesn't inherit it.
- **Same order service.** `OrderService` also accepts orders from the POS and records the team member and tablet. Prices, sold out and extras are checked exactly as online. If a price changed since it was shown, nothing is saved until the cashier confirms the new total.
- **Hours.** The online pause and the online last-order time don't stop counter sales.
- **Name on the order** is optional, to call out. No phone number is asked for.
- **Attaching a customer,** only when the customer asks. The cashier types the full email or mobile number. An exact match shows the name and a partly hidden email; there is no customer list to browse, and searches are limited. The order then shows in the customer's account.
- **Payment.** The cashier picks the method and confirms the money was received. For cash, they enter the amount given and the server works out the change. For GCash, they confirm that it arrived in the café's own GCash. Nothing here connects to GCash.
- **One step.** The order and its payment are saved together, or neither is. If an item just sold out, the screen says that nothing was saved, so the money can be given back.
- **After paying,** the order goes to the orders and kitchen screens like any other, marked "Counter". The new-order sound stays for online orders. The POS lists open orders with their status, checked every 5 seconds. The status is moved on the orders screen until the kitchen screen can do it (Phase 6).

## Part B: pickup payments, receipts and daily figures

- **Online orders at pickup.** Find the order by number or from the open list, take the payment, then hand it over. "Paid and picked up" does both when the order is ready.
- **Orders screen.** Each card says "To pay" or "Paid". For an unpaid order, "Picked up" becomes "Take payment", which opens on the POS.
- **Customer's order page and account** say "Paid" instead of "Pay when you pick up".
- **Receipt.** A screen view and a print layout, using the browser's own print. The names, prices, extras and quantities come from the saved order, so menu changes never alter it. Without a printer, it is shown on the tablet.
- **Transaction history.** On the POS, a cashier sees today's payments and can reprint. In the owner area, people with permission see any day and can search by order number, method or state.
- **Daily summary and overview** change as described below.

## Part C: voids and refunds

- **Void:** the payment was recorded by mistake, such as the wrong method. Same day only, so finished days don't change. The payment stays in the list, marked voided, and the right one can then be recorded.
- **Refund:** money is given back. It is a new record linked to the payment, on the day it is given. The refunds on a payment can never add up to more than the payment.
- **Cancelling a paid order** needs the full refund, or the void, in the same step. Until Part C is built, cancelling a paid order is refused, so the POS shouldn't be used for real sales before then.
- **Customers can't cancel a paid or counter order online,** even when online cancelling is on.
- Both need a permission and a reason, and both are kept in the activity records. The records show the order number, amount, method and reason type, never typed text or a name.

## Payments and money

These follow the rules approved in Phase 4.

- **Once only.** The database itself allows one live payment per order. Two taps, or two tablets at the same moment, make one payment; the second person sees who took it and when.
- **The server sets the amount** from the saved order total, times 100. The browser never sends the amount to charge.
- **Payment status is separate** from order status and is stored on the order: `unpaid`, `paid`, `partially_refunded`, `refunded`, `voided`. A voided order can be paid again. `pending` and `failed` are reserved for a payment provider and aren't used now.
- **Total** stays one line: the menu prices and extras. No tax, service charge or discount is added or shown.

### Daily summary: from "picked up" to paid

- **Each order follows one rule, so nothing is counted twice.** Orders finished before this phase have no payment status. They keep counting as sales when picked up, and past days don't change. All other orders count only through their payments.
- **Payments count on the day they are taken, refunds on the day they are given,** so the figures match the cash and GCash of that day.
- The summary shows sales, refunds, sales after refunds, cash and GCash separately, counter and online separately, and orders still to be paid.
- **Top items** are the items on orders paid that day, before refunds, because a partial refund doesn't name items.

### Reconciliation

A "Payments and orders" check on the daily summary says they match, or lists what doesn't:

- a payment that differs from its order's total
- an order picked up but not paid, for example after a void
- an order cancelled but still paid
- refunds higher than the payment
- a payment status that differs from its payment records

It also shows the cash expected from sales (cash taken minus cash refunded) and the GCash total to compare with the app. It only reports; it never corrects a record.

## Permissions

`pos.use` covers selling, taking payments and today's history, on a registered POS. The new permissions follow the role descriptions in the master plan. They are editable demo defaults (questions 1 and 2).

| | Owner | Manager | Cashier | Kitchen |
|---|---|---|---|---|
| Sell, take payments, today's payments, reprint | Yes | Yes | Yes | No |
| All payments, any day (`payments.view`) | Yes | Yes | No | No |
| Void a payment (`payments.void`) | Yes | Yes | No | No |
| Refund (`payments.refund`) | Yes | Yes | No | No |

Voids and refunds are done in the owner area, so a manager can use their own phone while the cashier stays signed in on the tablet.

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`.

| Migration | Adds | Undo |
|---|---|---|
| `0018_add_counter_orders` (Part A) | On `orders`: `channel` (website or pos; existing orders are website) and `device_id` | Removes both columns. The order history still says "pos" |
| `0019_create_payments` (Part A) | `payments` and `payment_events`; `orders.payment_status`, "unpaid" for orders still open and empty for finished ones | With no payments recorded, removes them. Otherwise keeps them all, because payment records are never deleted. The earlier code ignores them |
| `0020_add_payment_history_permission` (Part B) | `payments.view` and its roles | Removes them |
| `0021_create_refunds` (Part C) | `refunds`; `payments.void`, `payments.refund` and their roles | Removes the permissions, and the table only when empty |

- **`payments`:** order, branch, method, amount in centavos, cash given and change, GCash reference if used, status, who, which tablet, when, one-time key, and the marker that allows one live payment per order.
- **`payment_events`:** one row for each payment, void and refund, with who, where, when and the reason. Rows are only added.
- **`refunds`:** payment, amount in centavos, method, reason, who, when, one-time key.
- **No `receipts` table.** A receipt is built from the saved order and payment. If official numbered invoices are needed (question 3), they need their own numbering, planned separately.

## Main files

- **Database:** `public/migrations/0018`–`0021`, `scripts/undo/0018`–`0021`.
- **New code:** `Payment/PaymentService` (the only place that records, voids or refunds), `Payment/Payments` (history), `Payment/Reconciliation`, `Payment/PaymentController`, `Ops/PosController`.
- **Changed code:** `Order/OrderService`, `Order/Cart` (a second, separate order), `Order/Status`, `Order/Summary`, `Order/OrderController`, `Staff/Board`, `Staff/StaffController`, `Customer/Customers` (exact lookup), `Auth/Auth` (clear the counter order), `Ops/OpsController`, `routes.php`.
- **Views and scripts:** POS, payment, receipt, today's payments, all payments, payment details, orders board, order page, account home, daily summary, overview, draft privacy page (payment records); `ops.js`, `staff.js`, `ops.css` and a print style.
- **New routes:** under `/pos/…` with `pos.use` and a registered POS; under `/admin/payments…` with the permissions above. No new public route.
- **Tests:** new `VisitorPosTest.php`, `VisitorPaymentTest.php` and `VisitorRefundTest.php`. The summary, orders screen, POS, access and migration tests change, because "picked up" will need a payment.

**Technical note.** Locks are always taken in the same order: menu rows, then the order, then its payment, before any plain read (see the Phase 4 note).

## How it is checked

- Counter order from tap to picked up, with the order, payment, receipt and summary all agreeing.
- A changed price, sold-out or hidden item, and changed form values, at the counter: nothing is saved.
- With two processes: the same payment sent twice, two tablets paying one order, paying while the order is cancelled, two refunds together. One payment at most, and never refunded beyond it.
- Cash below the total is refused; the change is right.
- Counter sales work while online orders are paused and in the last 30 minutes. Online orders stay refused.
- Every new route against every role, without a POS, with a revoked POS and signed out. A cashier can't open another day's payment by changing the address.
- Customer search: exact match only, limited, no full email or phone shown.
- Void and refund: reason required, same-day void, full and partial refunds, activity records without names.
- A receipt stays the same after its items are renamed, repriced or hidden.
- Summary: past days unchanged; a day with both old and new orders counts each once; a refund on a later day. Each reconciliation problem is found when created on purpose.
- Upgrade from today's database, undo and upgrade again; undo with payments recorded keeps them.
- The full suite (126 today), plus browser checks at 1180 x 820, 768, 390 and 1280 px, by keyboard, and in print preview. A real tablet and printer can't be checked here.

## Not in this phase

- Discounts, promotions, points and rewards. They have no approved rules. The POS shows no buttons for them.
- Delivery, table numbers, online payment, card terminals and any connection to GCash.
- Paying one order with two methods, paying later, tips, and opening a cash drawer.
- Changing an order after it is paid. Void or refund it and start again.
- Cash float, shifts and end-of-day cash counting. Not in the master plan; say so if you want them.
- PIN sign-in; status changes on the kitchen screen (Phase 6); report ranges and exports (Phase 9).
- Selling without a connection. The POS says it's offline and saves nothing.
- Item codes on receipts. The menu has none.
- Any hosting change. The live case-study site stays as it is.

## Decisions on how it works

1. **Counter orders are paid before they're made.** Proposal: yes, as the master plan describes. The alternative is to allow "pay later", which needs a rule for unpaid orders.
2. **Online orders must be paid before "Picked up".** Proposal: yes, so sales and payments always agree. The alternative is a warning only, and the reconciliation check lists the unpaid ones.
3. **Nothing to prepare.** Proposal: when paying, a "Hand over now" choice marks a counter order picked up at once, for example coffee beans or a croissant. It skips the kitchen screen and is recorded as such. Without it, each needs three more taps on the orders screen.

## Business questions

Nothing below is assumed. "Until you decide" is what gets built if you approve the plan without an answer; it is a demo setting, not café policy.

| # | Question | Blocks | Until you decide |
|---|---|---|---|
| 1 | **Refunds:** who may give one, until when, full or partial, for which reasons, and must it go back the way it was paid? | **Part C** | Part C waits. Parts A and B are built |
| 2 | **Voids:** may a cashier fix their own mistake, or only a manager or the owner? | **Part C** | Part C waits |
| 3 | **Receipt:** what must it show, and does the café need official invoices? | Not the build. **Blocks real use** | An "Order slip" marked "Not an official receipt": T'TO name, order number, date, items, total, method, cash and change. The address and phone show only if you've filled them in |
| 4 | **Tax:** do menu prices include VAT, and must it be shown? | Not the build. **Blocks real use** | No tax line and no statement about tax |
| 5 | **Service charge:** is there one? | Part A, only if yes, because it changes the total | None is added |
| 6 | **Payment methods:** anything besides cash and GCash? | No | Cash and GCash, as the café already confirmed |
| 7 | **GCash reference number:** required, optional or not kept? | No | Optional |
| 8 | **Dine-in:** will the café offer it, and should the counter ask "dine in or take out"? | No | Not offered or shown. Counter orders are saved as pickup |
| 9 | **Printer:** which one, and what paper width? | No | A narrow layout that also prints on ordinary paper |
| 10 | **Typed reasons:** remove them after 30 days, with the guest's details? The same question is open for cancel reasons | **Part C**, for reasons typed there | Part C waits |

Questions 3 and 4 are for the café's accountant: official invoices have their own registration and numbering rules. So are senior citizen and PWD discounts, which a real café would need and this plan doesn't include. This plan is not tax or legal advice.

## Result of Parts A and B, 25 Dec 2026

Built and committed on `dineflow` in two parts. **[Confirmed / Approved]** by the Owner on 25 Dec 2026. Part C has its own result below.

- Full suite: 144 passed, 0 failed, 0 skipped (126 before, 18 new).
- At the same moment, tested with a second process: the same counter sale sent twice, two payments for one order, and a payment while the order is being cancelled. At most one payment is recorded.
- Upgrade, undo and upgrade again. With payments recorded, undo keeps them.
- Browser, on a separate throwaway database: a counter sale with change, an online order paid and handed over (by typing the cash and pressing Enter), the orders screen, daily summary, payment list and details, and the order slip on screen and as a printed page. Looked at in 1180 x 820, with some screens at 768 and 390 px.
- The local database `tto_local` is upgraded.

### Choices made while building

- **The payment has its own screen** after "Pay", so typing a name or amount isn't lost when the order changes.
- **A counter order's own page,** opened from the customer's account, says "Ordered at the counter".
- **Cancel** is hidden on paid orders until refunds exist.
- **Customer searches** are limited to 20 in 10 minutes per tablet session.
- **The GCash reference** can have 4 to 40 letters and numbers.
- **Searching payments** is by day, method or order number. Searching by state comes with voids in Part C.
- **Migration 0021** (refunds, with their permissions) is left for Part C.

### Not checked

- A real tablet, a real receipt printer, a screen reader, a full sale using only the keyboard, 1280 px, and Hostinger.

## Result of Part C, 25 Dec 2026

Built and committed on `dineflow`. **[Confirmed / Approved]** by the Owner on 25 Dec 2026, which closes Phase 5. The rules are in the decision log (25 Dec 2026).

- Full suite: 152 passed, 0 failed, 0 skipped (8 new, in `VisitorVoidTest.php`).
- Two refunds of one payment at the same moment, tested with a second process: together they never pass the payment.
- Browser, on a separate throwaway database: a cashier's request sent with the keyboard, its approval as a partial refund at 390 px, a void with its order cancelled at 768 px, and the summary and payment list at 1280 px.
- The local database `tto_local` is upgraded.

### Choices made while building

- **A full refund cancels an order that isn't handed over yet,** in the same step. A partial refund doesn't.
- **A void asks what happens to the order:** keep it for the right payment, or cancel it. This is the only way to cancel an order already marked picked up, and only while its payment is being voided.
- **A voided order that was handed over** stays in the counter's open orders until it is paid.
- **Correcting a method** also stops at midnight, so a finished day never changes.
- **A cashier can ask only about payments they can open:** today's. For an earlier day, they call the manager, who finds the order by its number.
- **Customers see the chosen reason** on a cancelled order, never the typed note.
- **Migration 0021** also has a `payment_requests` table and three columns on `payment_events`. Its undo keeps them once anything was voided, refunded, corrected or asked.

### Not checked

- A real tablet and printer, a screen reader, and Hostinger.
