# Messages in a customer's account

Built in Phase 8 Part A ([plan and result](../phases/PHASE-8.md)); Part B added the two kinds about invitations. Code in `public/app/src/Message/`, table `notifications` (migration 0030).

## The parts

| File | What it does |
|---|---|
| `Message/Messages` | The only place that writes, reads, marks and removes messages |
| `Message/MessageText` | Makes the words when the page is shown, and lists the details each kind may hold |
| `Message/Reminders` | Makes the reminders of a last day that is near |
| `Account/MessagesController` | `/account/messages` and the choice on it |

## Rules

- **Write messages only through `Messages`,** in the transaction of the change they are about. Outside one it refuses.
- **One row for each event,** by `event_key`. The database refuses a second one for the same customer.
- **No words in the table.** `details` holds numbers, days and codes. A detail that isn't in `MessageText::DETAILS` can't be saved, and one that doesn't look as expected isn't shown.
- **Never add a detail** for a name, phone, email, payment reference, typed note or private link. The link to an order is looked up when the page is shown, only for the customer who owns the order.
- **Guests never have a message.** Orders from before the upgrade get their line only when they next change.

## Kinds

| Kind | Key | Unread when |
|---|---|---|
| `order` | `order:ID` | It becomes ready, the café cancels it, an item is taken off, or money is given back |
| `card` | `card:ID` | The card is full, or a full card loses a sticker |
| `points_corrected`, `stickers_corrected` | one for each correction | Always |
| `invitation` (the friend), `invited` (the customer who invited) | one line for each invitation | It counted, its points were taken back, it was refused, or (for the inviter) the monthly limit was reached |
| `points_ending` | `points_ending:DAY` | New: 14 days before |
| `campaign_ending` | `campaign_ending:ID:DAY` | New: 7 days before |
| `card_ending` | `card_ending:CARD:DAY` | New: 7 days before |

## The line of an order

- Every change of a member's order ends with `Messages::order($pdo, $orderId, $look)`. It reads the order again, so the line is always where the order is now. `$look` says why the customer should look: `ready`, `cancelled`, `item`, `refund`.
- `look` stays in the details while the line is unread. That is how undoing "ready" makes it read again, unless something else on it is still unseen.
- `version` goes up with each change. Opening the page marks a message as read only if it is still the version that was shown.

## Reminders

There is no scheduled job. `Reminders::make()` runs at sign-in and when the account page opens. It never keeps a customer out: an error is only logged. A reminder is removed when it stops being true, such as when new points moved the day. Points that did expire keep theirs.

## The choice

`customers.points_messages`, on by default. Off means no new messages about points, stickers and invitations, and order lines without them. Older messages stay. Only the Messages page changes it; saving "Your details" doesn't.

## Locks

The order, its items, its payment, the points account, for an invited friend the invitation and the inviter ([LOYALTY.md](LOYALTY.md#locks)), then `Messages::lock()` (the customer, shared, and the message). All before the first plain read.

A message to the inviter never says who the friend is, which order it was, or why an invitation was refused.

## Keeping and deleting

Messages are deleted with the account (by the database) and 12 months after their last change, when a team member signs in, at most 5,000 at a time.

## The order page's sound

`assets/js/sound.js` is shared with the orders and kitchen screens. The button's `data-sound`, `data-off` and `data-on` give the customer's page its own setting and words. It beeps once when the order becomes ready, and the tab title starts with "Ready:". It works only while the page is open and after one tap.

## Adding a kind

Add its details to `DETAILS`, its words to `MessageText::of()`, and a method in `Messages` that is called inside the change. Add it to `tests/VisitorMessageTest.php`.
