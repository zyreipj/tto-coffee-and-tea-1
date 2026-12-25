# Points: the rules as built

Phase 7, Part A (collecting points) and Part B (rewards). Sticker cards (Part C) are not built. Plan and result: [../phases/PHASE-7.md](../phases/PHASE-7.md). All settings are demo defaults, not café policy.

## Where it lives

- `Loyalty/LoyaltyService`: the only code that changes points. Never write to `loyalty_accounts` or `loyalty_transactions` anywhere else.
- `Loyalty/Rules`: the saved versions of the rules, the calculation and the expiry date.
- `Loyalty/LoyaltyController`: the owner area (`/admin/loyalty…`). `Account/RewardsController`: the customer's page (`/account/rewards`).
- `Loyalty/Rewards`: the rewards, what one takes off an order, and what is left when an item is taken off. `Loyalty/Codes`: codes for the counter.
- Migrations `0024_create_points` and `0025_create_rewards`. Undo 0025 first. Undoing 0024 removes only the permissions once any points row exists. Undoing 0025 removes only the codes once any reward was used.

## Collecting

- Every customer account collects. Guest orders don't, and points are never added to an order later.
- Points are given when the order is **paid and picked up**, whichever comes last.
- An order follows the rules in force when it was placed (`orders.loyalty_rules_id`). An empty value means it never collects: a guest order, or one from before this phase.
- **Points = the money that counts ÷ pesos per point, rounded down.** The money that counts is the items in the collecting groups, minus refunds, and never more than the money kept.
- The menu group is saved on the order line (`order_items.category_id`), so moving an item later changes no old order.
- A reward comes off the money that counts. A free item counts for nothing, whichever group it is in.
- The smallest order is compared with the money kept on the whole order. After a refund it must still be reached.

## When an order changes

`settle()` works out what the order should have given by now and saves only the difference.

| What happens | Points |
|---|---|
| Cancelled, voided or fully refunded before pickup | None were given |
| Voided after pickup | All taken back. Given again after a new payment |
| Full refund after pickup | All taken back |
| Partial refund | Worked out again from the money kept |
| Item taken off | It never counts, and its own refund isn't subtracted twice |
| Payment method corrected | No change |
| Account deleted | Nothing more is given or taken back |

- Points used for a reward are separate: see below.
- Points already gone are still taken back, so the balance can go below zero. New points fill it first.
- `source_key` is unique (`payment:ID`, `refund:ID`, `void:ID`, `correction:KEY`, `used:ID`, `returned:ID`), so the database refuses a second row for the same event.
- Rows are only added. The balance changes in the same save and must equal the sum of its rows.

## Rewards

- **Money off:** a fixed amount, with a smallest order above that amount. **Free item:** one item from the ticked groups, up to a price limit. It is always the item worth most. Extras and anything above the limit are paid.
- One reward per order. Its name, kind, price and value are copied to `reward_redemptions`. A reward's value can't change once it was used, or while a customer has a code for it. It can still be renamed or hidden.
- Rewards work while collecting is switched off. To stop them, hide them.
- **The order:** `orders.total` is the amount to pay and `orders.discount` is what the reward took off, both in whole pesos. Items keep their menu price. Items minus discount is the total, except after an item was taken off a paid order.
- **Online:** the chosen reward is kept in the session with the customer's id. The form carries what the page showed (`shown[reward]`), and nothing is saved if the server works out something else.
- **At the counter:** the customer opens a six-digit code, stored hashed, for 5 minutes. A newer code replaces it. Once typed, it is held for that cashier for 15 minutes. After 20 wrong codes in 10 minutes, a cashier's session has to wait.
- Points are taken when the order is saved (kind "used"), in the same save.

### When an order with a reward changes

| What happens | The reward |
|---|---|
| Cancelled, voided with the order cancelled, or fully refunded (before or after pickup) | Returned |
| Voided and kept, partly refunded, or method corrected | Stays used |
| The free item is taken off | Returned |
| Another item is taken off | Stays, but never more than the items left |
| Account deleted first | Nothing to give it back to: marked "lost" |

- A returned reward gives back the points it cost, as a "returned" row. A hidden reward still comes back.
- **Taking an item off a paid order** refunds only what was paid for it. It is refused if the reward would then pay for everything left. If the reward paid for that item completely, no refund is recorded.

### Orders worth ₱0

- They are saved with a ₱0 payment, method `reward`, never cash or GCash, and collect no points.
- Before pickup, the orders screen can cancel one on any day, and its ₱0 payment is voided with it. After pickup, a manager voids it the same day. There is nothing to refund and no method to correct.
- `Summary::forDay()` counts them in `free`, not in `paid` or the average. "Given as rewards" (`rewards`) is for orders with a payment, before refunds, like sales.

## Expiry

- The whole balance expires after the set number of months without collecting or using points. It can be used through its last day, Manila time.
- A longer time counts at once. A shorter one never takes effect sooner than 30 days after it is saved.
- A correction doesn't extend the time, unless it lifts the balance from zero or below.
- Points also expire while collecting is switched off.
- The "expired" row is written when the account is next touched, or when someone on the team signs in. There is no scheduled job.

## Corrections

Owner and managers (`loyalty.adjust`). The full email or mobile number finds the account, at most 20 searches in 10 minutes. From 1 to 500 points, with a reason from a list: missing points, sorry for a problem, points given by mistake, or undoing a correction. A correction can't take the balance below zero. The customer sees it, and it is in the activity records without a name.

## Deleting an account

The delete page says how many points will be lost. The balance closes with one last row, open codes are deleted, and the points account loses its link to the customer. The rows stay, tied together by an internal number and linked to past orders. Accounts closed after 24 months follow the same steps, and the email 30 days before mentions the points.

## Locks

Lock the order, its items, its payment, then the points account, all before the first plain read. A new order locks menu rows, then the points account. Saving a reward's settings locks only that reward. `LoyaltyService::lockFor()` does the last step. A deadlock is retried once, by the outermost call only.

## Checks that only report

- "Payments and orders": an order whose rows don't match what it should have given.
- "Payments and orders" also reports a discount without a reward, a reward without a discount, items minus discount that don't match the total, and a reward not returned after a cancellation or full refund.
- The points page: a balance that differs from its rows.

## For Part C and Phase 9

- Cards need closing in `LoyaltyService::close()`, and a card's reward needs its own link on `reward_redemptions`.
- `reward_redemptions.discount` keeps the first value. `orders.discount` can go down when an item is taken off an unpaid order, or to ₱0 when a payment is voided after its free item was taken off.
- The discount is not split over the items, except a free item, which `reward_redemptions.order_item_id` names.
- Activity records: `reward.added`, `reward.changed`, `reward.used`, `reward.returned`.
