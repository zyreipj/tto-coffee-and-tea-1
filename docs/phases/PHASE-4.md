# Phase 4: order engine and customer ordering

Plan written 25 Dec 2026. **[Confirmed / Approved]** in full by the Owner on 25 Dec 2026, including the three decisions at the end.

## Objective

One set of order rules that the website and orders screen use now, and the POS and kitchen screens can use later. A customer never sends an order at a price they weren't shown, a sold-out item can't slip in, and every status change says who made it and from where. Built locally on `dineflow` in two parts, each tested and committed on its own.

## Already done

Most of this phase exists from the first version of the site. It is kept, not built again.

| Phase 4 item in the master plan | Today |
|---|---|
| Cart, checkout, order number, confirmation page | Done |
| Prices and totals worked out on the server | Done. A price sent by the browser is ignored |
| Sold-out, hidden or changed items stop checkout | Done, except for the short gap described below |
| Past orders keep their own names, prices, extras and quantities | Done |
| Sending twice makes one order | Done, with a one-time key per checkout form |
| Order tracking | Done. The page checks every 10 seconds |
| Order history for members | Done, latest 50 orders |
| Only allowed status changes; an out-of-date screen can't overwrite a newer status | Done |
| Staff cancel with a reason | Done |
| Orders visible to authorized staff | Done, checked every 5 seconds |
| Pickup only, same day, within ordering hours | Done |

## Gaps found

| Gap | What happens today |
|---|---|
| Price changes while the order page is open | The order is sent at the new price without telling the customer |
| Checks happen before the order is saved | An item can sell out, be hidden or change price in between, and the order still goes through |
| Order changed in another tab | Sending from the older tab orders something different from what it shows |
| Status changes | Kept in the order's history, but not in the activity records. The history has no place for "changed by the customer" or for the screen used |
| Order rules in one place | The status rules belong to the staff orders screen, and status names are repeated in several files |
| Customer cancellation | Not possible online. The order page says to call the café |
| Payment | Not recorded. "Picked up" counts as a sale in the daily summary |

## Part A: order engine

- **One order service** creates orders and changes their status. The orders screen moves onto it now; the POS (Phase 5) and kitchen screen (Phase 6) will use it later. Status names and allowed changes are defined once.
- **Check and save together.** The items, their groups and extras are locked briefly while the server checks them, works out the total and saves the order. A price change or sold-out mark made at that moment lands either before the order, which is then refused, or after it.
- **Ordering hours and the pause switch** are checked again at that point.
- **Activity records** are added for every status change after an order is placed: order number, old and new status, screen, and who. A typed cancel reason stays in the order's history and is recorded only as "other", because it could contain a name.
- **Order history** also stores whether the team, a customer or the system made the change, and from which screen.
- **Order type** is stored on each order. Pickup is the only one, and the server refuses anything else. There is no switch for dine-in or delivery until one is approved and built.

### Order statuses

The five stored statuses stay, so past orders, the daily summary, the 30-day removal of guest details and the earlier code keep working.

| Master plan | Here |
|---|---|
| `draft` | The cart. Nothing is stored as an order yet |
| `pending_confirmation` | Not used, because orders are accepted automatically (decision 1) |
| `accepted` | `new` |
| `in_preparation` | `preparing` |
| `partially_ready` | Phase 6, worked out from item statuses |
| `ready` | `ready` |
| `completed` | `picked_up` |
| `rejected` | `cancelled` from `new` by the team, with a reason |
| `cancelled` | `cancelled`; the history says who |
| `refunded` | A separate refund record linked to the order, Phase 5 |

Allowed changes stay: new → preparing → ready → picked up, and any of the first three → cancelled.

## Part B: customer ordering

- **Price change notice.** The order page sends back the items, quantities and prices it showed, used only for comparison. If anything differs, nothing is ordered. The page returns with the new total and says what changed, such as "Caramel Macchiato is now ₱175 (was ₱165)", and the customer sends it again to agree. Lower prices are shown too. Name, phone, pickup time and note stay filled in.
- **An item that sells out while sending** gives the message customers already get, next to that item.
- **Cancelling online**, only if decision 2 is approved: a "Cancel order" button on the order page with a confirmation step, shown only while the order is `new`. If the café starts preparing first, the customer is told to call. The orders screen announces the cancellation, so the order doesn't just disappear.
- **Order page and account** show who cancelled: "You cancelled this order" or "The café cancelled this order", with the reason.
- **Total** stays one line. Discounts, fees and tax aren't shown because none exist yet.
- The draft **order policy** page is updated to match how cancelling works after the decision. It stays a draft.

## Payments and money

No payment is taken or recorded in Phase 4, so it adds no financial tables (decision 3). These rules are set now, so that Phase 5 follows them:

- Payment status is separate from order status: `unpaid`, `pending`, `paid`, `partially_refunded`, `refunded`, `failed`, `voided`.
- `payments`, `payment_events` and `refunds` store centavos (D9). Menu prices and order totals stay in whole pesos and are multiplied by 100 when a payment is created.
- Past orders are never marked paid afterwards. They have no payment record.
- Only the server sets "paid", after an authorized person or a verified provider confirms it, and once per payment.

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`.

| Migration | Adds | Undo |
|---|---|---|
| `0016_extend_order_history` | `order_status_history.actor_type` and `source`. Existing rows are filled in: orders came from customers on the website, later changes from the team on the orders screen | Removes both columns. Statuses, times, staff and reasons stay |
| `0017_add_order_rules` | `orders.order_type`, `pickup` for all orders. If decision 2 is approved, a setting for online cancelling, starting off | Removes the column and the setting |

The earlier code still runs with these in place. Orders and changes it writes leave the two history columns empty, shown as "not recorded".

## Main files

- **Database:** `public/migrations/0016`–`0017`, `scripts/undo/0016`–`0017`.
- **Code:** new `Order/Status` (names and allowed changes) and `Order/OrderService` (create, change status); `Order/Cart.php`, `Order/Orders.php`, `Order/OrderController.php`, `Staff/Board.php`, `Staff/StaffController.php`, `Audit/Audit.php`, `Cafe/Details.php`, `Cafe/CafeController.php`, `routes.php`.
- **Views and scripts:** order page, order status, account home, orders board, kitchen screen labels, café details, order policy; `site.js`, `staff.js`.
- **New route, only with decision 2:** `POST /order/{token}/cancel`. It is public because guests have no account. The private order link is the key, as it is for viewing, and it has the usual form protection and a rate limit.
- **Tests:** new `VisitorOrderTest.php`; updates to the order, tracking, orders screen and access tests.

**Technical note.** MariaDB 11.8 has `innodb_snapshot_isolation` on (confirmed locally). A transaction that reads first and locks later can fail with "record has changed". So the service locks first, always in the same order, then reads, and retries once after a deadlock. The one-time key is looked up before the transaction starts.

## How it is checked

- Cart totals with extras and quantities, including after a price change.
- Price goes up, price goes down, extra price changes, quantity changes in another tab: nothing is ordered until the customer sends again, and the message shows both prices.
- Changed or missing comparison values can never lower the price of an order.
- With two database connections: an item marked sold out, hidden or repriced while an order is being saved is handled in both orders of events.
- Two submits with the same key at the same moment make one order.
- Every status pair, allowed and refused, through the service. Each accepted change writes one history row and one activity record; a refused change writes neither.
- If cancelling is approved: allowed while new, refused later, refused with a wrong link or when switched off, and safe when the team presses "Start preparing" at the same moment.
- No customer name, phone or typed reason in the activity records.
- Upgrade from today's database, undo, and upgrade again. The daily summary for past days doesn't change.
- The full suite (118 today), plus browser checks at 390, 768 and 1280 px and by keyboard: a full order from menu to picked up, a price change, a cancellation.

## Not in this phase

- Selling on the POS, payments, receipts, voids and refunds (Phase 5).
- Item status, "partly ready" and status changes in the kitchen (Phase 6).
- Points, stickers, discounts (Phase 7); notifications (Phase 8); a screen to search activity records (Phase 9).
- Dine-in, delivery, online payment, order changes after sending, scheduled orders for another day, branch screens.
- A notice when a price changes between adding an item and opening the order page. The order page shows the current price before anything is sent.
- Any hosting change. The live case-study site stays as it is.

## Decisions (all approved as proposed)

1. **Accepting orders.** Proposal: keep accepting automatically, as today. A new order counts as accepted, and the team can cancel it with a reason. The alternative is that the team must accept each order first; customers then wait for a confirmation, and an order nobody answers needs its own rule.
2. **Customers cancelling online.** Proposal: build it for orders the café hasn't started preparing, with a switch on the Café details screen that only the Owner can change. It starts off, so nothing changes until you set the cancellation policy. The alternative is to leave it out, and customers keep calling the café.
3. **Recording payments.** Proposal: start in Phase 5 with the POS, so counter and online orders are paid the same way. Until then "picked up" keeps counting as a sale. The alternative is a simple "Paid, cash or GCash" step on the orders screen now, which adds the payment tables to this phase.

## Open questions

These don't block the phase. Nothing is invented; the website leaves them out or says "not decided yet".

- **Cancellation:** until when a customer may cancel, and what happens to orders nobody collects. Today the team cancels them as "Not picked up".
- **Refunds:** who may give one, for what, and by when. Needed before Phase 5.
- **Tax, service charge and receipts:** whether prices include VAT and what a receipt must show. Needed before Phase 5.
- **Dine-in and delivery:** whether either will be offered.
- **Payment methods:** the site says cash or GCash at the counter, as the client confirmed. Whether others are added, or online payment, is open.
- The final order policy, terms and privacy wording.

## Noticed, not part of this plan

- When guest details are removed after 30 days, a typed cancel reason stays on the order. If staff typed a name there, it remains. A small fix could be added to Part A if you want it.

## Result, 25 Dec 2026

Built and committed on `dineflow` in two parts. **[Confirmed / Approved]** by the Owner on 25 Dec 2026.

- Full suite: 126 passed, 0 failed, 0 skipped (118 before, 8 new).
- At the same moment, tested with a second process and a second database connection: a price change, a sold-out mark, a hidden group and a hidden extra made just before an order all stop it. Made while the order is being saved, they wait. The same form sent twice makes one order.
- Every pair of statuses, allowed and refused, with its history row and activity record.
- Upgrade, undo and upgrade again.
- Browser, on a separate local test database: an order from menu to picked up, a price change at checkout, and an online cancellation seen on the orders screen within seconds. Checked at 390 px (ordering, cancelling, picked up), 768 px (café details, cancelled order) and 1280 px (orders screen), without sideways scrolling where measured. The cancel box opens with the keyboard.
- The local database `tto_local` is upgraded.

### Choices made while building

- **Cancelled by the customer** stays on the orders screen as a red note for 15 minutes, with the message not to make it. It also plays the new-order sound if that is on.
- **The cancel switch** is under "Online orders" on Café details. It is off.
- **History without a known maker** (written by the earlier code) shows the neutral "This order was cancelled."
- **Tests** use a small helper, `tests/order-worker.php`, to send an order from a second process.

### Not checked

- A real phone or tablet, a screen reader, a full order using only the keyboard, and Hostinger.

### Still open

- A typed cancel reason stays on the order after guest details are removed (see above). Not changed, because it wasn't part of the approved plan.
