# Phase 6: Kitchen screen

Plan written 25 Dec 2026. **[Confirmed / Approved]** by the Owner on 25 Dec 2026, with both decisions on how it works and all six suggested demo settings, so Parts A and B are both built. The result is at the end.

## Objective

The kitchen sees each order as it arrives and marks each item as started and ready. The order's status follows from its items, so an order can't be called ready while something is still being made. The orders screen, the POS and the customer's page show the same status within seconds. Built locally on `dineflow` in two parts, each tested and committed on its own.

## Already done

This is kept, not built again.

| Phase 6 item in the master plan | Today |
|---|---|
| Kitchen layout: order number, items, choices, notes, pickup time | Done, but view only |
| Customer name and phone never reach the kitchen page | Done and tested |
| `/kds` needs `kds.use` and a registered kitchen device; revoking works at once | Done (Phase 2) |
| Counter orders appear in the kitchen, marked "Counter" | Done (Phase 5), after a manual refresh |
| Order status changes: allowed steps only, stale screens refused, history and activity records | Done in `OrderService`, reused here |

## Gaps found

| Gap | What happens today |
|---|---|
| Items | They have no status. "Ready" is one tap for the whole order, and nothing checks the items |
| Kitchen screen | Doesn't update by itself and has no buttons |
| Mistaken "ready" | Can't be taken back. The only ways forward are "picked up" and "cancelled" |
| Cancelled or refunded orders | Just disappear from the kitchen screen, so someone may keep making them |
| Waiting time | Not shown anywhere |
| One item ran out | A manager can refund part of the payment, but the order still contains the item |
| Change marker for polling | Uses the newest history number. If two changes are saved at the same moment, a screen can miss one until the next change |

## Part A: preparing orders

### Item statuses

- **Each order line has its own status:** `queued`, `preparing`, `ready` or `cancelled`. A line such as "2 × Matcha Latte" is one item with one status.
- **One tap per step:** "Start", then "Ready".
- **Whole-order buttons** on each ticket: "Start all" and "All ready".
- **Undo:** a ready item can go back to preparing until the order is picked up (decision 2). An item never goes back to queued.

### The order follows its items

Order statuses and their names don't change. After every item change, the server works out the order's status in the same save. Cancelled items are ignored.

| Items | Order |
|---|---|
| All queued | New |
| At least one started or ready, but not all ready | Being prepared, shown as "1 of 3 ready" |
| All ready | Ready for pickup |

- **"Being prepared" and "ready" can't be set any other way.** Every button changes items, and the order follows.
- **"Partly ready" is shown, not stored.** It isn't a new order status.
- **"Picked up" stays at the counter,** because it needs a payment. The kitchen can't do it.

### Orders screen, POS and customer page

- **Orders screen:** each card shows "1 of 3 ready". "Start preparing" and "Mark ready" stay, but now move all items of the order together (decision 1). If something is unfinished, the button says so: "Mark all ready (2 not finished)".
- **POS:** open orders show the same count.
- **Customer's page:** shows the order's status as today, not each item. If a "ready" is undone, it goes back to "being prepared".

### Two screens at once

- **Each item has a version number** that goes up with every change, and each order has one too. A button sends the version the person saw. If it is no longer current, nothing changes, the person is told what happened, and the screen reloads.
- **Two people can work on different items** of one order without refusing each other. The whole-order buttons use the order's version.
- **The same tap twice** is harmless: an item already in the requested status counts as done.
- **The server locks the order first,** then changes its items, then sets its status. Two last items finished at the same moment make the order ready once.

### Tickets, waiting time and filters

- **Shown:** order number, counter or online, time received, pickup time, items, choices, quantity, notes, item status, and how long it has waited.
- **Never sent to the kitchen screen:** name, phone, account, total, payment, or any typed cancel reason. The kitchen gets its own database query with only the fields it needs.
- **Waiting time** updates every minute, using the server's clock, not the tablet's.
- **Labels:** "New", "Waiting long", "Due soon" and "Late", always in words as well as color. The minutes are settings (question 1).
- **Filters:** All open, New, Preparing, Ready, and Finished today (view only). Sorted by pickup time, as today.

### Cancelled, voided or refunded while being made

| What happens | Order | Kitchen screen |
|---|---|---|
| Cancelled by the team or the customer | Cancelled, with all its items | A red "Cancelled. Stop making it." for 15 minutes, as on the orders screen |
| Full refund, or a void with "cancel the order" | Same | Same. Money is not mentioned |
| Void, keeping the order for the right payment | Goes on | No change. It must still be paid before pickup |
| Partial refund | Goes on | No change (Part B adds taking an item off) |

- If a tap in the kitchen and a cancellation happen together, one is saved first. A tap on a cancelled order is refused with "This order was cancelled. Stop making it."
- An order cancelled after pickup, by voiding its payment, doesn't appear in the kitchen. Its items stay "ready", because they were made.

### Counter orders handed over at once

"Hand over now" works as before: the order goes straight to picked up and never appears as work to do. Its items are saved as ready, with the POS as the source, so they never look unfinished.

### Updating and reconnecting

- **Every 5 seconds** while the screen is visible, and at once after a tap or when the tablet wakes. This is checking often, not instant updates, and the screen says so.
- **No connection:** a clear banner with the time of the last update. Buttons are off, and taps are never kept to be sent later. It keeps retrying, at most 15 seconds apart, and at once when the network returns.
- **If the answer to a tap is lost,** the screen reloads the real status instead of guessing.
- **Signed out or device revoked:** the next check opens the sign-in or "not registered" page.
- **A more exact change marker** for all three team screens, made from each open order's status, version and payment status. This closes the gap in the table above.
- **Without JavaScript,** the buttons still work as normal forms and "Refresh" stays.

### Activity records

- **Every item change is kept** with who, which tablet, which screen, when, and from and to. Rows are only added.
- **When the order's status changes as a result,** the order history and activity record are written as today, naming the person who made the last tap.
- **Undoing "ready"** also gets an activity record. Ordinary item taps don't, so the important records stay easy to find.

## Part B: taking one item off an order

For an item that ran out after the order was placed. The master plan asks for cancelled items with a reason and a person, but it affects money, so **Part B waits for your answer to question 2**. Part A already ignores cancelled items correctly. With the suggested setting:

- **Paid order:** a manager or the owner picks the item in the refund form. The server sets the amount to that line's price. The refund and the cancelled item are saved together, or neither is. The refund rules from Phase 5 stay.
- **Unpaid online order:** someone who manages orders takes the item off, and the total to pay goes down. The old and new totals are kept in the activity records.
- **A reason is chosen from a list,** never typed. The kitchen ticket shows the item crossed out, and the customer's page shows "Not available".
- **If the rest is ready,** the order becomes ready at once.
- **The last item can't be taken off.** Cancel the order instead.
- **The kitchen can't do it.** It tells the counter.

## Permissions

No new permission. The kitchen role still can't open orders, payments or customer details.

| | Owner | Manager | Cashier | Kitchen |
|---|---|---|---|---|
| See the kitchen screen, change items, undo (`kds.use`, on a registered kitchen device) | Yes | Yes | Yes | Yes |
| Whole-order buttons on the orders screen, cancelling an unpaid order (`orders.manage`) | Yes | Yes | Yes | No |
| Waiting-time settings (`hours.manage`) | Yes | Yes | No | No |
| Part B, paid order (`payments.refund`) | Yes | Yes | No | No |
| Part B, unpaid order (`orders.manage`) | Yes | Yes | Yes | No |

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`.

| Migration | Adds | Undo |
|---|---|---|
| `0022_add_item_preparation` (Part A) | On `order_items`: `prep_status` and `prep_version`. On `orders`: `prep_version`. Table `order_item_events`. Waiting-time settings | Removes them. Order statuses, history and activity records stay. Keeps the item records if an item was ever taken off (Part B) |
| `0023_add_item_removal` (Part B) | Reason code on `order_item_events`; the item on `refunds` | Removes them only when no item was ever taken off, because they explain money |

- **Orders open during the upgrade:** their items get the status that matches the order.
- **Orders already finished:** their item status stays empty, meaning "before this phase". Nothing is made up.
- **The earlier code** ignores the new columns, so undoing the code alone is safe. Upgrading again corrects the items of open orders.

## Main files

- **Database:** `public/migrations/0022`–`0023`, `scripts/undo/0022`–`0023`.
- **New code:** `Order/Preparation` (the item statuses and the rule in the table above) and `Ops/KitchenController`.
- **Changed code:** `Order/OrderService` (the only place that changes items), `Order/Orders`, `Staff/Board` (kitchen query, change marker), `Staff/StaffController`, `Ops/OpsController`, `Ops/PosController`, `Cafe/CafeController`, `routes.php`. Part B: `Payment/PaymentService`, `Payment/PaymentController`, `Order/Summary`.
- **Views and scripts:** kitchen screen and ticket, orders board, POS open orders, opening hours (waiting times); a new `kds.js`; `staff.js`, `ops.css`. Part B: payment details, receipt, order page.
- **New routes,** all with `kds.use` and a registered kitchen device: `GET /kds/orders.json`, `POST /kds/items/{id}/status`, `POST /kds/orders/{id}/status`. No new public route.
- **Tests:** new `VisitorWorkflowTest.php`; `order-worker.php` learns item changes. The orders screen, POS, access and migration tests change.

**Technical note.** Locks keep the Phase 5 order: the order, then its items, then its payment, before any plain read. `changeStatus()` stays the entry point for "picked up" and "cancelled"; for "preparing" and "ready" it moves the items.

## How it is checked

- Every item status pair, allowed and refused. Every mix of item statuses, including cancelled ones, gives the right order status.
- No route or button can make an order ready while an active item isn't. An order made ready always has only ready or cancelled items.
- **At the same moment, with two processes:** the same item tapped on two screens; the last two items finished together; "All ready" against a single item; a tap against a cancellation, and against a full refund; an undo against "picked up". One clear result each, one history row per status change, no unfinished item in a ready order.
- A stale item, a stale order and a repeated tap.
- A counter order reaches the kitchen; its items reach the orders screen, POS and customer page.
- Cancel, void (both kinds), full and partial refund at each stage; hand over now.
- The kitchen page and its polling answer never contain a name, phone, total, payment or typed reason.
- The change marker notices two changes saved in the opposite order.
- Every new route against every role, without a kitchen device, with a revoked one, and signed out.
- Waiting labels just before and after each limit, and around midnight.
- Upgrade with open and finished orders, undo, and upgrade again. Past daily summaries don't change.
- The full suite (152 today), plus browser checks at 1180 x 820, 768 and 390 px, by keyboard, and with the connection turned off and on. A real tablet can't be checked here.

## Not in this phase

- Separate screens for drinks and food, kitchen printers, and calling customers by sound, screen or message (Phase 8).
- Separate statuses for each cup in one line, or taking off only part of a line.
- Adding or swapping items after ordering.
- Item progress on the customer's page.
- Reports on preparation times (Phase 9). The times are recorded from now on.
- Marking items sold out from the kitchen screen. It stays on the orders screen.
- Working without a connection.
- Any hosting change. The live case-study site stays as it is.

## Decisions on how it works

1. **Orders screen buttons.** Proposal: keep "Start preparing" and "Mark ready", moving all items together, so the café can work without a kitchen tablet. The button warns when items are unfinished. The alternative is to remove them, so only the kitchen can say an order is ready.
2. **Undoing "ready".** Proposal: allowed for anyone using the kitchen screen until the order is picked up. The customer may briefly have seen "Ready". The alternative is no undo, and a mistaken tap has to be explained at the counter.

## Business questions

Nothing below is assumed. "Suggested demo setting" is what gets built if you approve the plan without an answer. It is not café policy.

| # | Question | Blocks | Suggested demo setting |
|---|---|---|---|
| 1 | **Waiting times:** when is an order waiting too long? | No | Counter: "Waiting long" after 10 minutes, "Late" after 15. Online: "Due soon" 10 minutes before pickup, "Late" after the pickup time. Editable on Opening hours |
| 2 | **An item runs out after ordering:** may the café take it off and keep the rest? Who decides, and must the customer agree first? | **Part B** | As described in Part B, after the team asks the customer. Part B waits until you approve this |
| 3 | **Names in the kitchen:** should baristas see a first name, for example to write on the cup? | No | No name. Order number only |
| 4 | **Items with nothing to make,** such as beans and tea bags: should the kitchen see them? | No | Yes, everything is shown, so nothing is forgotten |
| 5 | **Online orders for later today:** show them at once, or only near the pickup time? | No | At once, sorted by pickup time |
| 6 | **Sound:** should the kitchen screen play one for new orders? | No | A switch like the one on the orders screen, off until someone turns it on. It covers counter and online orders |

## Result of Parts A and B, 25 Dec 2026

Built and committed on `dineflow` (`9657e1c` and `1cd4fa5`). **[Confirmed / Approved]** by the Owner on 25 Dec 2026, which closes Phase 6.

- Full suite: 166 passed, 0 failed, 0 skipped (14 new, in `VisitorWorkflowTest.php`).
- Tested with a second process at the same moment: two taps on one item, the last two items, "All ready" against one item, a tap against a cancellation and a full refund, an undo against "picked up", and taking an item off against a payment and a tap.
- Browser, on a separate throwaway database: the kitchen screen at 1180, 768 and 390 px; starting an item with the keyboard; quick double taps; an outdated ticket; a simulated lost connection and recovery; taking an item off an unpaid order at 1280 px and a paid one at 390 px; the orders screen, customer page and waiting-time settings.
- Fixed after the browser check: an empty message bar at the top of the kitchen screen.
- The local database `tto_local` is upgraded.

### Choices made while building

- **Reasons for taking an item off:** it ran out, the customer doesn't want it any more, or it was the wrong item. The customer sees "Not available" for the first and "Taken off your order" for the others.
- **A paid order keeps its original total,** and the refund is shown beside it, so payments and the daily check still agree. An unpaid order gets a new, lower total.
- **If the total changed while a cashier was taking the payment,** the payment is refused and the new total is shown.
- **If earlier refunds leave too little** to give back the item's full price, taking it off is refused. The ordinary refund is still there.
- **An item taken off before payment** isn't on the slip or in the day's top items. One taken off after payment stays on both, with its refund, like any other refund.
- **A manager answers a cashier's open request** by taking the item off, the same as with an ordinary refund.
- **New code not named in the plan:** `Ops/Kitchen` (the kitchen's own queries), `Order/Actor` (who made a change, and on which screen) and `sound.js` (shared with the orders screen).
- **New routes in Part B:** `POST /staff/orders/{id}/remove-item` (`orders.manage`) and `POST /admin/payments/{id}/remove-item` (`payments.refund`).

### Not checked

- A real tablet and its sound, a real network cut, a screen reader, and Hostinger.
- The offline page's helper (`sw.js`) didn't register in the browser used for this check, although the file loads. Phase 6 didn't change it, and the cause isn't known. The kitchen screen worked without it.
