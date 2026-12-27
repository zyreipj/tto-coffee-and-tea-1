# Messages, news and optional emails

Built in Phase 8 Part A ([plan and result](../phases/PHASE-8.md)); Part B added the two kinds about invitations, and Part C news, the choices and optional emails. Code in `public/app/src/Message/`, `News/`, `Mail/Deliveries` and `Customer/Consent`. Tables: `notifications` (migration 0030), `news`, `email_deliveries` and `consent_changes` (0032).

## The parts

| File | What it does |
|---|---|
| `Message/Messages` | The only place that writes, reads, marks and removes messages |
| `Message/MessageText` | Makes the words when the page is shown, and lists the details each kind may hold |
| `Message/Reminders` | Makes the reminders of a last day that is near |
| `Account/MessagesController` | `/account/messages` and the choices on it |
| `Customer/Consent` | The only place that changes a choice, and the words next to each one |
| `News/News`, `News/NewsController` | Writing, ending and emailing news: `/admin/news` (`news.manage`, owner only) |
| `Mail/Deliveries` | The list of optional emails, and the only place that sends them |
| `Mail/Mailer` | Sends one email and says what is known about it |
| `Account/StopEmailsController` | `/stop-emails/{token}`, without signing in |
| `Report/Messages` | `/admin/reports/messages`, totals only |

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
| `news` | `news:ID` | New |

## The line of an order

- Every change of a member's order ends with `Messages::order($pdo, $orderId, $look)`. It reads the order again, so the line is always where the order is now. `$look` says why the customer should look: `ready`, `cancelled`, `item`, `refund`.
- `look` stays in the details while the line is unread. That is how undoing "ready" makes it read again, unless something else on it is still unseen.
- `version` goes up with each change. Opening the page marks a message as read only if it is still the version that was shown.

## Reminders

There is no scheduled job. `Reminders::make()` runs at sign-in and when the account page opens. It never keeps a customer out: an error is only logged. A reminder is removed when it stops being true, such as when new points moved the day. Points that did expire keep theirs.

## News

- A title (60 characters), up to 300 characters of plain text, and a last day of at most a year ahead. Email addresses, mobile numbers and numbers of 10 or more digits are refused.
- The owner first sees it as customers will, then publishes. It can be ended, never changed. The form's one-time key makes sending it twice publish it once.
- Its words stay in `news`. A customer who chose news in the account gets a message with only its number, made by `Reminders::make()`. `Messages::news()` shows it until the end of the last day in Manila, or until it is ended. `Messages::page()` leaves news out.

## The choices

| Choice | Field in `customers` | At the start |
|---|---|---|
| `points_messages` | `points_messages` | On |
| `news_in_account` | `news_in_account` | Off |
| `news_by_email` | `marketing_opt_in` (today's answers were kept) | Off |
| `reminder_emails` | `reminder_emails` | Off |

- **Change them only through `Consent::set()`.** It saves each real change in `consent_changes` with the time, the page and the words that were shown. "Your details" doesn't change any.
- **The words are in `Consent::WORDS`.** The form sends their `version()` along; when they changed meanwhile, nothing is saved.
- **The form says which boxes were ticked when it was opened,** and only the differences are saved. So an old page doesn't switch an email on again that was stopped meanwhile.
- Points messages off means no new messages about points, stickers and invitations, and order lines without them. Older messages stay.

## Emails

- **Switched off for the whole café** at the start (`optional_emails` in `settings`). The owner's News page switches them, which needs the `MAIL_*` settings. Account emails don't depend on it.
- **The list holds no address.** `email_deliveries` has one row for each customer and event, so nobody gets the same email twice.
- **States:** `waiting`, `sending`, then `sent`, `failed` (refused), `unknown` (the connection broke when the server may have had it) or `dropped` (no longer wanted, true or in time).
- **At most once:** a short transaction checks the choice, the news and the day again and saves `sending`. Only after that is the mail server called, outside any transaction. A row goes back to `waiting` only when the server clearly didn't take the email, at most 3 tries. One that is `sending` for 10 minutes becomes `unknown`.
- **News** goes out in groups of 10 (`sendNews()`), one group after another while the page is open (`assets/js/news.js`). It stops at the first problem with the mail server, and after 3 refusals in a row.
- **Reminders** go out at a team sign-in, soonest last day first, at most two emails together with the account closing notices, which go first. None go out if a notice failed. What they say is worked out again when they are sent.
- **An optional email may take 10 seconds,** an account email 20, however slowly the server answers.
- **Every one** says why it was sent, uses no name, and ends with the stop link, which is also in the `List-Unsubscribe` header.
- **The stop link** is `n` (news) or `r` (reminders) and `customers.stop_code`, made with the first email. Opening it changes nothing; its button works at once and also drops the waiting emails. After the account is deleted it looks like any wrong link.

## Locks

The order, its items, its payment, the points account, for an invited friend the invitation and the inviter ([LOYALTY.md](LOYALTY.md#locks)), then `Messages::lock()` (the customer, shared, and the message). All before the first plain read. For emails: the news, the customer (shared), the email.

A message to the inviter never says who the friend is, which order it was, or why an invitation was refused.

## Keeping and deleting

Messages are deleted with the account (by the database) and 12 months after their last change, when a team member signs in, at most 5,000 at a time. The list of emails follows the same 12 months. Waiting emails and the record of choices go with the account; sent emails stay as numbers, without the customer.

## The order page's sound

`assets/js/sound.js` is shared with the orders and kitchen screens. The button's `data-sound`, `data-off` and `data-on` give the customer's page its own setting and words. It beeps once when the order becomes ready, and the tab title starts with "Ready:". It works only while the page is open and after one tap.

## Adding a kind

Add its details to `DETAILS`, its words to `MessageText::of()`, and a method in `Messages` that is called inside the change. Add it to `tests/VisitorMessageTest.php`.
