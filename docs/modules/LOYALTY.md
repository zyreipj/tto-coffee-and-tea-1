# Points: the rules as built

Phase 7, Part A (collecting points). Rewards (Part B) and sticker cards (Part C) are not built. Plan and result: [../phases/PHASE-7.md](../phases/PHASE-7.md). All settings are demo defaults, not café policy.

## Where it lives

- `Loyalty/LoyaltyService`: the only code that changes points. Never write to `loyalty_accounts` or `loyalty_transactions` anywhere else.
- `Loyalty/Rules`: the saved versions of the rules, the calculation and the expiry date.
- `Loyalty/LoyaltyController`: the owner area (`/admin/loyalty…`). `Account/RewardsController`: the customer's page (`/account/rewards`).
- Migration `0024_create_points`. Its undo script removes only the permissions once any points row exists.

## Collecting

- Every customer account collects. Guest orders don't, and points are never added to an order later.
- Points are given when the order is **paid and picked up**, whichever comes last.
- An order follows the rules in force when it was placed (`orders.loyalty_rules_id`). An empty value means it never collects: a guest order, or one from before this phase.
- **Points = the money that counts ÷ pesos per point, rounded down.** The money that counts is the items in the collecting groups, minus refunds, and never more than the money kept.
- The menu group is saved on the order line (`order_items.category_id`), so moving an item later changes no old order.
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

- Points already gone are still taken back, so the balance can go below zero. New points fill it first.
- `source_key` is unique (`payment:ID`, `refund:ID`, `void:ID`, `correction:KEY`), so the database refuses a second row for the same event.
- Rows are only added. The balance changes in the same save and must equal the sum of its rows.

## Expiry

- The whole balance expires after the set number of months without collecting or using points. It can be used through its last day, Manila time.
- A longer time counts at once. A shorter one never takes effect sooner than 30 days after it is saved.
- A correction doesn't extend the time, unless it lifts the balance from zero or below.
- Points also expire while collecting is switched off.
- The "expired" row is written when the account is next touched, or when someone on the team signs in. There is no scheduled job.

## Corrections

Owner and managers (`loyalty.adjust`). The full email or mobile number finds the account, at most 20 searches in 10 minutes. From 1 to 500 points, with a reason from a list: missing points, sorry for a problem, points given by mistake, or undoing a correction. A correction can't take the balance below zero. The customer sees it, and it is in the activity records without a name.

## Deleting an account

The delete page says how many points will be lost. The balance closes with one last row, and the points account loses its link to the customer. The rows stay, tied together by an internal number and linked to past orders. Accounts closed after 24 months follow the same steps, and the email 30 days before mentions the points.

## Locks

Lock the order, its items, its payment, then the points account, all before the first plain read. A new order locks menu rows, then the points account. `LoyaltyService::lockFor()` does the last step. A deadlock is retried once, by the outermost call only.

## Checks that only report

- "Payments and orders": an order whose rows don't match what it should have given.
- The points page: a balance that differs from its rows.

## For Parts B and C

- The kinds "used" and "returned" already exist, and "used" restarts the expiry time.
- `Rules::points()` must take a reward off the money that counts.
- Rewards and cards need closing in `LoyaltyService::close()`.
