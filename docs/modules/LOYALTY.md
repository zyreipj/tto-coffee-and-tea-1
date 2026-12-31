# Points, rewards and stickers: the rules as built

Phase 7: Part A (collecting points), Part B (rewards) and Part C (sticker campaigns). Plan and result: [../phases/PHASE-7.md](../phases/PHASE-7.md). Phase 8 Part B added [invitations](#invitations): [../phases/PHASE-8.md](../phases/PHASE-8.md). All settings are demo defaults, not café policy.

## Where it lives

- `Loyalty/LoyaltyService`: the only code that changes points, stickers and cards. Never write to `loyalty_accounts`, `loyalty_transactions`, `campaign_enrollments`, `sticker_transactions` or `sticker_rewards` anywhere else.
- `Loyalty/Rules`: the saved versions of the rules, the calculation and the expiry date.
- `Loyalty/LoyaltyController`: the owner area (`/admin/loyalty…`). `Account/RewardsController`: the customer's page (`/account/rewards`).
- `Loyalty/Rewards`: the rewards, what one takes off an order, and what is left when an item is taken off. `Loyalty/Codes`: codes for the counter.
- `Loyalty/Campaigns`: the campaigns' settings and dates, how many stickers an order is worth, and what a customer's cards show.
- Migrations `0024_create_points`, `0025_create_rewards` and `0026_create_sticker_campaigns`. Undo the newest first. Undoing 0026 removes only the counter codes for full cards once anyone ever joined a campaign; 0025 and 0024 then also stay. Undoing 0024 removes only the permissions once any points row exists. Undoing 0025 removes only the codes once any reward was used.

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
- `Summary::forDay()` counts them in `free`, not in `paid` or the average. The overview and Reports do the same: all of them use `Report/Sales`. "Discounts" (`discounts`, and `rewards` in `forDay()`) is for orders with a payment, ₱0 ones included, before refunds, like sales.

## Sticker campaigns

- **Joining:** a customer joins in their account, from the day the campaign is turned on until its last day. Joining before the first day is fine. There is no way to leave, except by deleting the account.
- **Which orders count:** the campaigns an order counts for are saved on it when it is placed (`orders.campaign_ids`): joined, running that day in Manila, and with a card that isn't full. Moving a date or stopping a campaign later changes nothing for that order. So an order placed on the last day still gives its stickers when it is picked up later.
- **One for each item:** one sticker for each item in the ticked groups, up to the limit per order. A quantity of 3 counts as 3.
- **One for each order:** one sticker when at least one paid item is in the ticked groups and the money kept on the whole order reaches the smallest order.
- The free item gives no sticker, and an order nobody paid for gives none.
- **Points switched off:** stickers still work. Turn off a campaign to stop them.
- **States:** off, coming, running, ended, stopped. Turning on a campaign without dates makes it start today, run 30 days, and keep its rewards for 30 days more.
- **Fixed once someone joins:** only the name and description change, and the two last days can move later, even after the campaign ended. A stopped campaign can't start again; its rewards stay valid until their last day. While nobody joined, "Stop" only switches it off.

### Cards

- `campaign_enrollments.stickers` is the total for all of a customer's cards, and must equal the sum of its rows in `sticker_transactions`. The card on screen is worked out from it.
- Each full card gives one row in `sticker_rewards`, up to the number of cards allowed: ready, used, withdrawn (a sticker was taken back) or closed (the account was deleted).
- Rewards ready to use = full cards, minus rewards already used, never below zero. When one is lost, the newest ready card is withdrawn. A withdrawn one comes back before a new one is made.
- A used reward stays used. Its missing stickers come off the next card, which then shows how many were taken back.
- All stickers of an order are recorded, even past the last card. They only cover ones taken back later.
- **The reward** is one from the Rewards page, at no points. It works online and with a code, exactly like one bought with points, until the campaign's last day for rewards. A hidden reward can't be bought with points, but a full card still gives it. Its value can't change once someone joined a campaign that uses it.
- Using a card writes no points row and doesn't extend the points' last day. The database allows one live use of a card (`live_sticker_reward_id`).

### When an order changes

| What happens | Stickers from it | A full card used on it |
|---|---|---|
| Cancelled, voided or fully refunded before pickup | None were given | Can be used again, except after "voided and kept" |
| Voided and kept, after pickup | All taken back. Given again after a new payment | Stays used |
| Voided and cancelled, or fully refunded, after pickup | All taken back | Can be used again |
| Partial refund | One for each item: stay. One for each order: stays if the money kept reaches the smallest order | Stays used |
| Item taken off | It never counts | Can be used again if it was the free item |
| Payment method corrected | No change | Stays used |
| Account deleted | Nothing more is given or taken back | Marked "lost" if the order is cancelled later |

## Invitations

"Share the Good": a customer shares a link, and both get points once the friend's first order that counts is paid and picked up. Switched off at the start.

- `Referral/Referrals` decides who was invited and which order counts. The points change only in `LoyaltyService`. `Referral/Rules` keeps the saved versions of the rules. `Referral/ReferralController`: `/invite/{code}` (public), `/account/invite` and `/admin/loyalty/invitations` (`loyalty.manage`).
- Migration `0031_create_referrals`. Undoing it removes everything when no invitation points were ever given. Otherwise the records stay and those points rows become corrections with the same points; upgrading again turns them back. Undo 0031 before 0024.
- **To turn it on:** collecting must be on, and `REFERRAL_KEY` (32 characters or more, random) must be in the server settings. Without the key no code works. Keep the same key: with a new one, the scrambled codes already kept match nobody.

### The rules

- The friend registers with the link or types the code. A code can't be added to an existing account. It travels with the emailed link (`customer_links.referral_code`).
- The customer who invites has bought at least once. This is checked when the link is made.
- An invitation follows the rules in force when the friend registered (`referrals.rules_id`), also after invitations or collecting are switched off.
- **The order must be placed** on or before the last day (`last_day`, the day of registering plus the number of days). Paying and picking up can be later.
- The money kept must reach the smallest order. An order of ₱0 never counts, and a smaller order doesn't use up the invitation.
- **Monthly limit:** friends rewarded in this calendar month, Manila time. Above it the friend gets points and the other customer doesn't, also not later. An invitation whose points were taken back doesn't count towards it.
- **Refused for good:** the friend's number (on the account or an online order) is the inviter's or that of another rewarded friend, or the email address was rewarded before. Both are told that it doesn't count, not why.

### When the order changes

`Referrals::settle()` runs after the order's own points, in the same save.

| What happens | Invitation points, for both |
|---|---|
| Cancelled before it was paid, or full refund before pickup | None were given. The invitation stays open |
| Voided, keeping the order | Taken back. Given again after a new payment |
| Voided with a cancellation, or full refund | Taken back. Open again until the last day, for a next order |
| Partial refund or an item taken off | Stay while the money kept reaches the smallest order. Otherwise taken back |
| Payment method corrected | No change |
| Friend's account deleted | The other customer keeps theirs, and a later refund takes nothing back |
| Inviter's account deleted | The link stops. Friends who already registered still get theirs |

- Giving money back never earns anything: an earlier order doesn't take the place of the refunded one.
- `source_key` starts with `friend:ID:` or `inviter:ID:`, then the payment, refund or void. The inviter's row never names the order, so their Rewards page can't lead to it.
- **The scrambled email code:** when a rewarded friend's account is deleted, `referral_repeats` keeps an HMAC-SHA256 of the email address, made with `REFERRAL_KEY`, for 12 months. Old ones go when a team member signs in.
- **Guessing codes:** 20 wrong codes in 15 minutes for each address. Then codes wait, but registering goes on.

## Expiry

- The whole balance expires after the set number of months without collecting or using points. It can be used through its last day, Manila time.
- A longer time counts at once. A shorter one never takes effect sooner than 30 days after it is saved.
- A correction doesn't extend the time, unless it lifts the balance from zero or below.
- Points also expire while collecting is switched off.
- The "expired" row is written when the account is next touched, or when someone on the team signs in. There is no scheduled job.

## Corrections

Owner and managers (`loyalty.adjust`). The full email or mobile number finds the account, at most 20 searches in 10 minutes. From 1 to 500 points, with a reason from a list: missing points, sorry for a problem, points given by mistake, or undoing a correction. A correction can't take the balance below zero. The customer sees it, and it is in the activity records without a name.

Stickers are corrected on the same page: at most one full card's worth at a time, never below zero, with the same kinds of reasons, also after the campaign ended.

## Deleting an account

The delete page says how many points, stickers and unused card rewards will be lost. The balance and each sticker total close with one last row, unused card rewards are closed, open codes are deleted, and the points account loses its link to the customer. The rows stay, tied together by an internal number and linked to past orders. Accounts closed after 24 months follow the same steps, and the email 30 days before mentions the same. For a rewarded friend, both also say that a scrambled code of the email address is kept (see [Invitations](#invitations)). Orders are changed one at a time, by number, before the points account is closed.

## Locks

Lock the order, its items, its payment, then the points account and the customer's message ([MESSAGES.md](MESSAGES.md)), all before the first plain read. For an invited friend, `Referrals::lock()` comes between the last two: the friend's points account, the invitation, the inviter's points account, the inviter's customer row, then the friend's message. The inviter's account is always the older one (the database checks it), so orders can't wait for each other in a circle. `loyalty_accounts.invited` says whether to look at all. A new order locks menu rows, then the points account. `makeAccount()` makes a missing account just before that transaction: inside it, new customers ordering at the same moment would wait for each other (error 1467, [results](../testing/TEST_RESULTS.md#error-1467)). Saving a reward's settings locks only that reward. Joining locks the reward, the campaign, then the points account; changing a campaign locks the first two. Stickers and cards have no lock of their own: the points account covers them. `LoyaltyService::lockFor()` does the last step. A deadlock is retried once, by the outermost call only.

## Checks that only report

- "Payments and orders": an order whose rows don't match what it should have given.
- "Payments and orders" also reports a discount without a reward, a reward without a discount, items minus discount that don't match the total, and a reward not returned after a cancellation or full refund.
- "Payments and orders" also reports an order whose stickers don't match what it should have given.
- The points page: a balance that differs from its rows, and a sticker card that differs from its rows, its full cards or the orders it was used on.
- "Payments and orders" also reports an order whose invitation points don't match its payment.

## For Phase 9

The reports read all of this through `Report/Loyalty`, and the points customers hold now through `LoyaltyService::held()`, which only reads.

- `reward_redemptions.discount` keeps the first value. `orders.discount` can go down when an item is taken off an unpaid order, or to ₱0 when a payment is voided after its free item was taken off.
- A reward from a full card has `points` 0 and a `sticker_reward_id`.
- The discount is not split over the items, except a free item, which `reward_redemptions.order_item_id` names.
- Activity records: `reward.added`, `reward.changed`, `reward.used`, `reward.returned`, `campaign.added`, `campaign.changed`, `campaign.turned_on`, `campaign.turned_off`, `campaign.stopped`, `stickers.corrected`, `referral.rules_changed`.
