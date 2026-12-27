# Phase 8: Messages and referrals

Plan written 25 Dec 2026. **[Confirmed / Approved]** by the Owner on 25 Dec 2026, with all five decisions on how it works and all eleven suggested demo settings. **Part A is built, tested locally and approved:** see [Result of Part A](#result-of-part-a). **Part B is built, tested locally and approved:** see [Result of Part B](#result-of-part-b). **Part C is built, tested locally and approved:** see [Result of Part C](#result-of-part-c). **Phase 8 is finished.**

## Objective

Customers with an account see what happened to their orders, points and stickers in one place, and choose what else they hear from the café. They can invite a friend, and both get points once the friend has really bought something. Every message and every reward is saved once, and a reward is taken back when the money is given back. Built locally on `dineflow` in three parts, each tested, approved and committed on its own.

**Scope.** This follows Phase 8 of the master plan (`TTO_Coffee_and_Tea_DineFlow_Master_Project_Plan.md`, in the repository): the "Share the Good" referral, messages in the app, and the customer's choices. The master plan keeps email and push optional and doesn't assume they are set up. Text messages (SMS) are out of scope in `docs/PRODUCT.md`. Two items come from our own earlier plans, not from the master plan: birthday gifts (Phase 7) and calling customers by sound or screen (Phase 6). Questions 7 and 8 ask about them.

## Already done

This is kept, not built again.

| Needed for Phase 8 | Today |
|---|---|
| Customer accounts with a confirmed email address | Done (Phase 2) |
| An order page that updates itself every 10 seconds while it is on screen, for guests too | Done |
| One place that changes orders, one for payments, one for points and stickers | Done (Phases 4, 5 and 7) |
| Points that are given once, taken back once, and may go below zero | Done (Phase 7), reused for referral rewards |
| "Email me T'TO news and offers", off by default, with the date of the last change | Done, but no news is ever sent |
| Emails for account links, a new password, and the notice before an unused account closes | Done |
| Activity records with an approved list of details | Done (Phase 9) |
| A sound made by the browser, on the orders and kitchen screens | Done, reused here |

## Gaps found

All of these were checked in the code on 25 Dec 2026.

| Gap | What happens today |
|---|---|
| Messages | None. A customer has to open an order or the Rewards page to notice a change |
| Referrals | No codes, rules, records or screens |
| Signing in | A customer is signed out when the browser closes, or after about 12 hours. Messages in the account wait until the next sign-in |
| An order page on a locked phone | It stops checking. It can't make a sound then |
| "Ready" can be undone | The kitchen can put an item back to "preparing". A saved message "Your order is ready" would then be wrong |
| Emails are sent on the spot | `Mailer` waits up to 15 seconds for the mail server, and longer if it answers slowly. An email sent while an order is being saved would hold up the counter or the kitchen |
| No scheduled jobs | Timed work runs when a team member signs in, with at most two emails each time |
| No way out of an email | No email has a link to stop it. `Mailer` can't add one to the email's header, and every form on the site needs a security check that a mail program can't pass |
| Consent | Only the last change is dated. The wording the customer agreed to isn't kept |
| "Your details" page | Saving it without the news box counts as "no". Moving that box to another page without care would switch news off for everyone who saves their details |
| Registering | The emailed link often opens in another browser. A referral code kept only in the first browser would be lost |
| Points history | A row that names an order links to that order's private page. A referral row must never name the friend's order |
| A new kind of points row | The page that shows points stops with an error on a kind it doesn't know. Undoing this phase has to deal with that |
| Who is "new" | Only the email address is confirmed. The mobile number is optional and never checked, and nothing is kept after an account is deleted |
| Returning after sign-in | Sign-in only leads back to three pages. New pages must be added to that list |

## Part A: messages in the account

- **A Messages page** in the account, newest first, with the number of unread messages in the menu while signed in. Opening the page marks the messages on it as read.
- **One line for each order** (decision 1). It always shows where the order is now, so nothing goes out of date: "TTO-0012 is ready for pickup", later "TTO-0012 was picked up. You collected 8 points." It becomes unread again only when the customer should look: ready, cancelled by the café, an item taken off, or money given back.
- **Orders at the counter** get a line too when the customer's account is attached. A "Hand over now" sale isn't marked unread.
- **Other messages:** a full sticker card, a correction of points or stickers by the café, points that will soon expire, and a campaign or full card whose last day is near.
- **Saved together with the change,** or not at all. The database refuses a second message for the same event, so sending a form twice or trying again makes no copy.
- **Reminders without a scheduled job:** they are made when the customer signs in or opens their account. A customer who stays away sees no reminder there (Part C adds an optional email).
- **Your choices:** messages about points, stickers and rewards are on and can be switched off. The line for each order always stays, in the account only. Switching something off changes no points and hides no history on the Rewards page.
- **The order page can make a sound** when the order is ready, and its browser tab says "Ready". The customer turns the sound on with one tap. This works for guests too, but only while the page is open on the screen. The page says so.
- **Not instant.** The order page checks every 10 seconds. The number of unread messages is updated when a page is opened.

### Example messages

| Message | When | Unread |
|---|---|---|
| "TTO-0012 is ready for pickup." | The order becomes ready. Undone: the line goes back to "being prepared" and is no longer unread | Yes |
| "TTO-0012 was cancelled by the café." | Cancelled by the team. Cancelled by the customer: "You cancelled TTO-0012", not unread | Yes |
| "₱100 was given back for TTO-0012. 5 points were taken back." | Partial or full refund | Yes |
| "Your card for Eight drinks, one free is full." | The card gives its reward. If it loses a sticker first, the message says that | Yes |
| "The café added 20 points: sorry for a problem." | A correction, with the chosen reason | Yes |
| "Your 120 points can be used until 14 March 2027." | 14 days before (question 4) | Yes |

## Part B: Share the Good

- **Switched off** until someone turns it on, like points. It can be turned on only while collecting points is on, because the reward is points.
- **The customer's link:** a signed-in customer taps "Get my link" and gets a random code of eight letters and numbers, as a link to copy or share from their phone. The café never asks for a friend's name or email, and never writes to a friend.
- **The friend opens the link,** sees the offer and its conditions, and creates an account. The page says "a friend", without a name. The code travels with the registration email, so it isn't lost in another browser. It can also be typed when finishing the account. A wrong code never stops anyone from registering.
- **Only at registration.** A code can't be added to an account that already exists, so a customer can be invited once, by one person.
- **The reward** (decision 2) is points for both, at the moment the friend's first order that counts is **paid and picked up** (decision 3). These points are used and expire like all others, and count as collecting, so they restart the 12 months.
- **An order counts** when it was placed by the friend's account within the set number of days, and the money kept reaches the smallest amount. A smaller order doesn't use up the invitation.
- **Rules are data:** on or off, points for each, smallest order, days to order, and the most rewarded friends in a month. Saving a change makes a new version. An invitation follows the rules in force when the friend registered.
- **Turned off later,** or collecting points switched off: no new invitations. Friends who already registered keep what they were promised.
- **The customer's page** shows how many friends registered, how many orders counted and the points received. It never says who, or what they ordered.
- **The friend's account page** shows what is still needed, and by which day.

### Worked example

This becomes a test, with the numbers typed in by hand. Ana has bought before. Demo settings: 50 points each, smallest order ₱200, 30 days; collecting is 1 point for every ₱20.

| What happens | Ben, the friend | Ana, who invited him |
|---|---|---|
| Ben registers with Ana's link on 1 March | 0 | 0 |
| 3 March: ₱250, paid and picked up | 12 + 50 = 62 | 50 |
| 4 March: ₱100 is given back. The money kept, ₱150, is under ₱200 | 62 − 5 − 50 = 7 | 0 |
| 20 March: ₱200, paid and picked up, still within 30 days | 7 + 10 + 50 = 67 | 50 |
| Any later order | Normal points only | No change |

### Preventing misuse

| Attempt | What stops it |
|---|---|
| Using your own link while signed in | The page says invitations are for new customers |
| A second account with the same email | Not possible today either |
| The same mobile number as the person who invited, or as another friend who was already rewarded | No reward for either. Checked when the reward is due, on the account and on an online order. Counter orders have no number. The message only says that the invitation doesn't count, never whose number it is |
| A second account with another email and no number | **Can't be fully prevented.** It needs a real paid order each time, and the monthly limit caps it |
| Many false accounts for one link | The monthly limit. Above it the friend still gets points, and the page tells the other customer about the limit |
| Buying, getting the reward, then asking for a refund | Both rewards are taken back, below zero if needed |
| Deleting the account and starting again | Decision 4 |
| Guessing codes | Random codes and a limit on wrong tries for each address |
| Two orders picked up at the same moment, or a form sent twice | One reward. The database refuses a second one |

A manager can look up an account on today's points page, where the number of invitations is added, and take points off with today's correction.

## Part C: news and emails (optional, last)

Parts A and B work without this part (decision 5).

- **News:** a short title, up to 300 characters, and a last day. It is plain text without a picture and gives no discount by itself. It appears on the Messages page of customers who chose news there, until its last day. A published item can be ended, but not changed.
- **Three choices, all off** until the customer ticks them: news in my account; news by email (today's box, with today's answers kept); an email before my points or rewards end. A tick for email is never counted as a tick for the account, or the other way round.
- **Each change of a choice is saved** with its time, where it was made and which wording was shown.
- **Every optional email** says why it was sent and has a link to stop that kind of email. The link needs no sign-in: it opens a page with one button, because mail programs open links by themselves to check them. Stopping works at once, also for emails still waiting. The choice is checked again just before each email.
- **Sending never holds up the café.** Emails are put on a list first. News goes out in groups of 10 while its page is open, and the page says how many are left. Reminders go out when a team member signs in, still at most two emails each time, and account closing notices go first. So reminders can be late. One that is too late isn't sent.
- **At most once.** If the connection breaks halfway, the email is marked "not known" and isn't sent again. "Sent" means that the mail server took it, not that it arrived.
- **Order news isn't emailed.** Without a scheduled job, "your order is ready" could arrive after pickup.
- **Emails start switched off for the whole café.** Only account emails go out, as today.

## What is never in a message

| Never | Where |
|---|---|
| Passwords, sign-in links, one-time codes for a reward | Any message, except today's own emails for registering and choosing a password |
| The private link to an order | Any email. In the account, only the customer's own orders are linked |
| Another person: a friend's name, email or orders, or a team member's name | Any message |
| Phone number, email address, GCash reference | Any message |
| Typed reasons and notes | Any message. Only chosen reasons; otherwise "See your order" |
| Items or amounts of an order | Emails and their subject lines |
| Hidden pictures or links that report who opened an email | Any email |

Messages are saved as a kind with a few details, and the words are made when the page is shown. Only details on an approved list for that kind are shown, as on the Activity page.

## What happens when an order changes

This is the same whether the change comes from the orders screen, the kitchen, the POS, the owner area or the customer. Points for the order itself and stickers follow Phase 7.

| What happens | The order's line in Messages | Invitation reward, for both |
|---|---|---|
| Cancelled before it was paid | "Cancelled", and by whom | None was given. The invitation stays open until its last day |
| Voided, keeping the order | Shows the order. Not unread | Taken back if already given. Given again after the right payment |
| Voided, cancelling the order | "Cancelled by the café" | Taken back. The invitation is open again until its last day |
| Full refund before pickup | "Cancelled. Your payment was given back" | None was given |
| Full refund after pickup | "Your payment was given back", with the points taken back | Taken back. Open again until its last day |
| Partial refund | "₱… was given back" | Stays while the money kept reaches the smallest order. Otherwise taken back |
| One item taken off | "An item was taken off", and any refund | Worked out from the money kept |
| Wrong payment method corrected | Nothing | No change |
| Paid completely by a reward (₱0) | As any order | Doesn't count |

- **Points already spent** are still taken back, so the balance can go below zero, as decided in Phase 7.
- **A reward that was taken back** no longer counts towards the monthly limit.

### Deleted accounts

- **Messages, choices and waiting emails** are deleted with the account, also after 24 months without a sign-in.
- **The person who invited deletes their account:** the link stops. Friends who already registered still get their own reward.
- **The friend deletes theirs before the first order counts:** nobody gets anything. **After:** the other customer keeps their points, and a later refund of that order takes nothing back, as in Phase 7.
- **The invitation's record stays** for the café's totals, tied to the closed points accounts by an internal number, without names.

## Permissions

One new permission, as an editable demo default.

| | Owner | Manager | Cashier | Kitchen |
|---|---|---|---|---|
| Set the rules for invitations (`loyalty.manage`, exists) | Yes | Yes | No | No |
| See the number of invitations of an account, correct points (`loyalty.adjust`, exists) | Yes | Yes | No | No |
| Write news and send emails (`news.manage`, new) | Yes | No (question 6) | No | No |
| See the figures (`reports.view`, exists) | Yes | Yes | No | No |

Customers see only their own messages, choices and link. No team member can read a customer's messages.

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`.

| Migration | Adds | Undo |
|---|---|---|
| `0030_create_messages` (Part A) | `notifications`; the choice about points messages on `customers` | Removes both. Orders, points and stickers have their own records, so only the messages are lost |
| `0031_create_referrals` (Part B) | `referral_rules`, `referral_codes`, `referrals`; the code on `customer_links`; two kinds of points rows, "invitation" and "invitation taken back"; with decision 4, `referral_repeats` | Removes everything when no invitation points were ever given. Otherwise the records stay, and those points rows become "correction" rows with the same points and dates, because the earlier code can't show the new kinds. Balances don't change. Upgrading again turns them back |
| `0032_create_news` (Part C) | `news`, `email_deliveries`, `consent_changes`; two choices on `customers`; `news.manage` | Removes them. Today's news box keeps its answer. The new choices start at "off" again |

- **The master plan's names:** `referral_rewards` isn't a separate table, because the points records already hold each reward once. `notification_preferences` are fields on the customer.
- **No old messages are made up** for orders from before the upgrade, and nobody becomes an invited friend afterwards.
- **Messages are deleted after 12 months** (question 5), when a team member signs in, like the other clean-ups.
- **The list of emails has no addresses.** The address is read when the email is sent.
- **Suggested settings** are added as editable data, with invitations and optional emails switched off.

## Activity records and reports

- **New activity records:** `referral.rules_changed`, `news.published`, `news.ended`, `news.emailed` (how many) and `news.emails_switched`. Each gets plain words and an approved list on the Activity page. A customer's own choices and messages aren't activity records.
- **Discounts and loyalty report, and its file (Part B):** points given for invitations and taken back, as their own lines, so the lines still add up. Also friends registered, invitations that counted, and rewards taken back.
- **New Messages report (Part C):** messages by kind and how many were read, emails sent, failed and not known, and how many customers have each choice on now. Only totals, never a customer. Periods older than 12 months are incomplete, and the page says so.
- **"Payments and orders"** also reports an order whose invitation reward doesn't match its payment. It only reports.

## Main files

- **New code:** `Message/Messages` (the only place that writes messages), `Message/MessageText`, `Message/Reminders`, `Account/MessagesController`, `Referral/Referrals`, `Referral/ReferralController`; in Part C `News/News`, `News/NewsController`, `Mail/Deliveries`, `Customer/Consent`, `Report/Messages`.
- **Changed code:** `Order/OrderService`, `Payment/PaymentService` and `Loyalty/LoyaltyService` (they write the message or the reward in the same save; points still change only in `LoyaltyService`), `Loyalty/Campaigns`, `Customer/Customers`, `Customer/EmailLinks`, `Account/AccountController`, `Auth/Auth` (clean-ups), `Payment/Reconciliation`, `Report/Loyalty`, `Report/Export`, `Audit/ActivityText`, `Mail/Mailer` (Part C), `routes.php`.
- **Views:** menu, account home, details, finishing an account, Rewards, order page, loyalty pages and reports; new pages for messages, the link, the offer, the rules and news; the draft privacy and terms pages, still marked as drafts.
- **New routes:** `/account/messages` and `/account/invite` for a signed-in customer; `/admin/loyalty/invitations`; in Part C `/admin/news…` and `/admin/reports/messages`. **New public routes:** `/invite/{code}`, and in Part C `/stop-emails/{token}`.
- **Documents:** new `docs/modules/MESSAGES.md`; invitations added to `docs/modules/LOYALTY.md`.
- **Tests:** new `VisitorMessageTest.php`, `VisitorReferralTest.php` and `VisitorNewsTest.php`. The account, order, points, sticker, report, activity, access and migration tests change.

**Technical note.** Locks: the order, its items, its payment, the friend's points account, the invitation, then the points account of the person who invited; the message last. All before the first plain read, with today's retry. A person can only invite accounts newer than their own, so two orders can't wait for each other in a circle.

## How it is checked

- **Every row** of the two tables on order changes and misuse, and the worked example, with numbers typed in by hand.
- **Once only:** each form sent twice, and with two processes at the same moment: two first orders picked up, pickup against a refund, deleting either account against a pickup. Afterwards each balance equals its rows.
- **If anything fails,** neither the change nor its message is saved.
- **"Ready", undone and ready again** leaves one line with the right text.
- **Dates** just before and after midnight in Manila: the last day to order, the turn of the month, reminders.
- **Privacy:** names, emails, phones, references, typed reasons and private links are planted everywhere. None may appear in a message, an email, a report or the other customer's page. One customer can't open another's messages.
- **Registering with a code:** the same reply for an address with and without an account, the link opened in another browser, a wrong code, too many tries.
- **Choices:** all off for a new customer; today's answers kept; saving "Your details" changes no choice by accident; a stop link used twice, by a mail program, and after deleting the account.
- **Emails** are only collected in the tests, never sent. Broken and slow mail servers are imitated; saving an order never waits for one.
- **Access:** every new route for every role, signed out, and as a customer.
- **Upgrade with open orders, undo with and without records, and upgrade again.** Past reports don't change.
- **Speed** with a year of generated records. Saving an order must not become noticeably slower, and pages stay under 2 seconds locally.
- **Full suite** before each commit (247 today). **Browser,** on a separate throwaway database, at 390, 768 and 1280 px and by keyboard: a customer in one browser and the kitchen in another, the sound, inviting a friend from link to reward.
- **Can't be checked here:** a real phone, a screen reader, a real email arriving, and Hostinger.

## Not in this phase

- **Text messages (SMS),** and messages through Messenger, Viber or WhatsApp.
- **Push messages** to a locked phone. They pass through Google's and Apple's servers, need new keys on the server, and on an iPhone work only after adding the site to the home screen. The part of the site they rely on also didn't start in the local browser check of Phase 6, for a reason not yet known.
- Emails about order status, pictures in emails, choosing groups of customers for news, and scheduled news.
- Cash or gift rewards for invitations, rewards for friends of friends, and rankings of customers.
- Adding a code after registering, or at the counter.
- Staying signed in for longer, changing an email address, and checking mobile numbers.
- General promotions and discount codes. News can announce something, but gives no discount.
- Alerts to the team, and messages from customers to the café.
- Any hosting change. The live case-study site stays as it is.

## Result of Part A

Built, tested locally and committed on `dineflow` (`eba24df`). **[Confirmed / Approved]** by the Owner on 26 Dec 2026. How it works: [modules/MESSAGES.md](../modules/MESSAGES.md).

### What was built

- **Messages page** (`/account/messages`), with the number of unread messages in the menu and a dot on the phone's menu button.
- **One line for each order,** and messages for full cards, corrections and last days that are near, as in the plan.
- **Your choices** on the same page: messages about points, stickers and rewards can be switched off.
- **Order page:** an optional sound, and "Ready" in the browser tab. For guests too.
- **Draft privacy page** says what is kept, how long, and where to switch it off.
- **Migration `0030_create_messages`,** with its undo. No messages are made up for old orders.

### Checks

- **Full suite:** 260 passed, 0 failed, 0 skipped (247 before).
- **New tests** (`tests/VisitorMessageTest.php`, 13): every row of the order table, "ready" undone and ready again, corrections and cards, reminders around midnight in Manila, two processes at once, nothing saved when a change fails, planted private details, access, deletion and 12 months, and undo and upgrade twice.
- **Many at once:** 7 processes with 12 customers made 2,455 orders in 25 seconds. No order failed, and no line or balance was wrong. See "Good to know" about deleting accounts.
- **Speed** with 60,000 orders and 48,000 messages: saving a change of an order takes about 2 to 4 thousandths of a second longer than before. Reading the messages takes about 1 thousandth. The whole Messages page for a customer with 113 messages loads in under 0.1 seconds.
- **Browser,** on a separate throwaway database at 390, 768 and 1280 px: the page, the menu, the choice, the sound and the order page. The menu, the choice and signing in were also done with the keyboard only. For the change to "ready", the order was changed by a script that uses the kitchen's code, not by tapping on a kitchen screen in a second browser.
- **Fixed after the browser check:** on a tablet held upright, the fifth menu link made the page wider than the screen. A signed-in customer no longer sees the "Open until" label in the header there (768 to 1023 px). The home and visit pages still show the hours.

### Choices made while building

- **An order gets its line when it is placed** ("TTO-0012 was received"), already read. An order that was open before the upgrade gets one when it next changes.
- **The reason of a cancellation** is shown only when it was chosen from the list. A typed one is never shown, only the link to the order.
- **With the choice off,** there are no new messages about points and stickers, and order lines leave them out. Older messages stay, and the line of an existing card stays correct but isn't marked unread.
- **A full card that comes back** with a cancelled order isn't marked unread, because the order's own line is. A used card's line says "You used your full card".
- **Reminders disappear** when they are no longer true: more points moved the day, the campaign stopped, or the card was used. Points that did expire keep theirs.
- **Opening the page** marks only the messages on that page as read, and not one that changed in the meantime.
- **The choice isn't an activity record,** because those are for the team's actions.
- **The sound button** is hidden in browsers that can't play it. After the page is loaded again, one tap is needed before it can sound; the button says so.

### Good to know

- **Deleting an account during a rush:** in the test with 12 customers, 2 of 14 deletions failed because another order changed at that moment. Nothing was half deleted, and trying again works. With 30 and 60 customers it didn't happen. It probably comes from an older step in deleting accounts, but that isn't proven, so nothing was changed.
- The order page doesn't check while its tab is hidden, so it can't sound then. It checks at once when the customer comes back.

### Not checked

- A real phone (also whether its silent switch mutes the sound), a screen reader, and browsers other than the built-in one.
- Whether the sound could be heard. The check counted that it was played once.
- Hostinger: speed there may differ.
- `tto_local`: the page wasn't opened on it. It needs the earlier migrations first, and `0030`.

## Result of Part B

Built, tested locally and committed on `dineflow` (`313aaff`). **[Confirmed / Approved]** by the Owner on 26 Dec 2026. How it works: [modules/LOYALTY.md](../modules/LOYALTY.md#invitations).

### What was built

- **Invite a friend** (`/account/invite`): "Get my link", copy or share it, and the customer's own numbers, never a name.
- **The friend's page** (`/invite/{code}`) with the offer and its conditions. The code travels with the registration email, or can be typed when finishing the account.
- **Points for both** when the friend's first order that counts is paid and picked up. Taken back and given again as in the plan, with a message to each.
- **The rules** (`/admin/loyalty/invitations`), for owners and managers. Invitations start switched off.
- **The points page of a customer** shows the number of invitations. The Discounts and loyalty report and its file have the new lines, "Payments and orders" checks them, and Activity records each change of the rules.
- **Draft privacy and terms pages, the delete page and the closing notice** describe invitations. The delete page and the notice tell a rewarded friend about the scrambled email code.
- **Migration `0031_create_referrals`,** with its undo.

### Checks

- **Full suite:** 275 passed, 0 failed, 0 skipped (260 before).
- **New tests** (`tests/VisitorReferralTest.php`, 15): the worked example, every row of the order-change and misuse tables, forms sent twice, two processes at once, nothing saved when a change fails, dates around midnight in Manila, planted private details, every new page for every role, and upgrade, undo and upgrade again.
- **Many at once:** 7 processes with 12 customers for 25 seconds, ordering, refunding, inviting and deleting accounts: 2,337 orders, 269 deleted accounts and 223 invitations that counted. No deletion failed, and no balance or order was wrong. See "Good to know" for the 5 saves that failed.
- **Speed** with 60,000 orders, 3,000 customers and 2,000 invitations: placing or paying an order takes about as long as before (7 to 9 thousandths of a second). The one pickup that gives the points takes about 25 thousandths instead of 8, and deleting an account about 10 instead of 6. The new pages load in under 0.02 seconds and the loyalty report for a year in about 1.
- **Made faster after that check:** the sales overview for 30 days had gone from 0.3 to 0.9 seconds, because of the new check of invitation points. That check is now shorter, and the overview takes 0.5 seconds.
- **Browser,** on a separate throwaway database at 390, 768 and 1280 px, with the main steps by keyboard only: switching it on, the link and copying it, registering with the right and a wrong code, both customers' messages and numbers, the rules and the report. 11 pages at the three widths have nothing wider than the screen. The friend's order was made by a script that uses the site's code, not by tapping through the counter. No emails were sent: the links for registering were made by a script.

### Choices made while building

- **Refused stays refused.** When the number or email shows it isn't a new customer, that invitation is over. Both are told that it doesn't count, not why.
- **After a refund,** the invitation is open again for a next order. An earlier order doesn't take its place, because giving money back should never earn points.
- **Above the monthly limit** the customer who invited gets nothing for that friend, also not the month after. The limit is the one from when the friend registered.
- **The last day** is about placing the order. Paying and picking up can be later.
- **Switched off later:** a friend who already registered still gets the points, also when collecting points is off.
- **Must have bought before** is checked once, when the customer gets the link.
- **A wrong code** is pointed out once. Sending the form again makes the account without an invitation. After 20 wrong codes in 15 minutes from one address, codes wait but registering goes on.
- **No new link in the menu:** the page is reached from the account page, so the menu stays as it was.
- **Two small additions to the plan's table list:** a mark on the points account that says the customer was invited, so other orders aren't slowed down, and a kind for wrong codes in the list of sign-in attempts.

### Good to know

- **A secret setting is needed first:** `REFERRAL_KEY`, 32 or more random characters, in the server settings. Without it invitations can't be turned on. It must stay the same afterwards.
- **Deleting an account during a rush is fixed.** In the same test, the version from Part A finished only 1 of about 300 deletions. The cause was that deleting changed all the customer's orders in one step while others were being saved. It now changes them one at a time.
- **5 saves failed in the test above** (3 orders, 1 registration and 1 link), with a database error about the next free number (1467). Part A's version has it too: 11 orders in the same test. Nothing was half saved, and trying again works. The cause isn't known, so nothing was changed.
- **A second account with another email and no number** can't be fully prevented, as the plan says. It needs a real paid order each time.

### Not checked

- A real phone (also its own share menu), a screen reader, and browsers other than the built-in one.
- A real registration email with a code in it. The tests read the email's text without sending it.
- Hostinger: speed there may differ, and `REFERRAL_KEY` isn't set there.
- `tto_local`: it needs the earlier migrations and `0031` first.

## Result of Part C

Built, tested locally and committed on `dineflow` (`808bc95`). **[Confirmed / Approved]** by the Owner on 27 Dec 2026. How it works: [modules/MESSAGES.md](../modules/MESSAGES.md#news).

### What was built

- **News** (`/admin/news`, owner only): write it, see it as customers will, publish it, end it. It appears at the top of the Messages page of customers who chose it, until the end of its last day.
- **Four choices on the Messages page:** messages about points (on, from Part A), news in the account, news by email and reminder emails (all three off). "Your details" links to them and changes none.
- **The stop page** (`/stop-emails/{token}`), with one button and without signing in.
- **Emails:** news in groups of 10 while its page is open, reminders at a team sign-in. **Switched off for the whole café.**
- **The Messages report** (`/admin/reports/messages`), four new activity records, and the draft privacy page.
- **Migration `0032_create_news`,** with its undo.

### Checks

- **Full suite:** 289 checks (275 before). In the last full run 288 passed and 1 failed. The one that failed is an older counter check, and it failed by chance: see "Good to know". It passed when run again.
- **New tests** (`tests/VisitorNewsTest.php`, 14): forms sent twice, two processes at once, nothing saved when a change fails, dates around midnight in Manila, planted private details, every new page and form for every role, a stop link used twice, by a mail program and after deleting the account, and upgrade, undo and upgrade again.
- **Imitated mail servers** (`tests/mail-server.php`): one that works, and ones that are slow, refuse, are busy, hang up halfway or never answer. An order, a stop and an ended news didn't wait for a slow one.
- **Many at once:** 7 processes for 25 seconds, ordering, publishing, sending, changing choices and deleting accounts: 1,517 orders and 1,648 emails, no errors. As many emails were sent as the list says, and nobody was on it twice for the same news.
- **Speed** with 20,000 customers, 370,000 messages and 190,000 listed emails: the Messages page reads in under 0.01 seconds, a team sign-in takes about 0.3 longer when reminders are due, putting 6,666 emails on the list 0.3, and the report for a year 0.5.
- **Browser,** on a separate throwaway database at 390, 768 and 1280 px, with the main steps by keyboard: writing and publishing news, switching emails on, sending 25 emails to a local folder, the choices, the stop page and the report. No real email was sent.

### Choices made while building

- **News by email moved** from "Your details" to the Messages page, next to the other choices. When registering, the box is still there, unticked.
- **Only the boxes a customer changed are saved,** so an old page can't switch an email on again that was stopped meanwhile. When the words on the page changed in between, nothing is saved and the customer is asked to check.
- **News is shown once more before publishing,** because it can't be changed afterwards. Email addresses, mobile numbers and long numbers are refused in it. The last day is at most a year ahead.
- **A customer who chooses news later** also sees the news that is still running. Emails go only to those who had chosen them when the news was put on the list.
- **Sending stops at the first problem** with the mail server, and after 3 refusals in a row. An email that the server surely didn't take is tried at most 3 times.
- **Reminder emails are a choice of their own.** They also come when messages about points in the account are off.
- **If a closing notice can't be sent,** no reminders are tried at that sign-in, so the team member doesn't wait for a broken mail server more often.
- **The team's menu** has a new link, News. To keep all 15 in view at 1280 px, the links stand slightly closer together.
- **No file to download** for the Messages report, because the plan doesn't ask for one.

### Good to know

- **Switching emails on needs the `MAIL_*` settings.** The page also reminds the owner of the open questions first.
- **"Sent" means that the mail server took it.** Whether it arrived isn't known. An email marked "not known" is never sent again.
- **A stop link in an email works as long as the account exists.** Some mail programs show their own stop button. It only opens the same page.
- **Undoing the upgrade loses** the news, the list of emails, the record of choices, and who chose news in the account or reminders. The answers about news by email stay.
- **An older check can fail by chance,** about 1 time in 50: "A reward at the counter" looks for the number 400 anywhere on the page, and the page has long random codes. In 3,650 pages it was only ever inside such a code, never the customer's balance. The check wasn't changed here.

### Not checked

- A real email: sending through a real mailbox, how it looks in mail programs, and whether it lands in spam.
- How many emails a day the hosting plan allows (question 9), and the consent and privacy wording (question 10). **Both block real use.**
- Hostinger, a real phone, a screen reader, and browsers other than the built-in one.
- `tto_local`: it needs the earlier migrations and `0032` first.

## Decisions on how it works

1. **Messages about an order.** Proposal: one line for each order that always shows its latest state. The alternative is a new message for each step, which gives four or more for one coffee, and an old "ready" can be wrong.
2. **The reward for inviting.** Proposal: points for both, in today's points records. The alternative is a free item or money off for each invitation, which is easier to explain but needs a second kind of voucher.
3. **When the reward is given.** Proposal: when the friend's first order that counts is paid and picked up, and taken back after a refund. The alternative is to wait 7 days, until refunds are no longer possible. That avoids most taking back, but without a scheduled job the points would arrive at an unpredictable moment.
4. **Deleting an account and starting again as a "new" friend.** Proposal: when a rewarded friend deletes their account, keep a scrambled code of the email address for 12 months, used only to refuse a second reward. Nobody can tell whose it is without a secret key, which is kept in the server settings and not in the database, and the privacy page and delete page would say so. The alternative is to keep nothing. That is the simplest for privacy, but the same person can earn it again each time they buy for ₱200.
5. **News and emails (Part C).** Proposal: build it last, with emails switched off. The alternative is to stop after Part B. The box "Email me T'TO news and offers" would then be removed, because nothing is ever sent.

## Business questions

Nothing below is assumed. "Suggested demo setting" is what gets built if you approve the plan without an answer. It is example data for a fictional café, not café policy, and can be edited.

| # | Question | Blocks | Suggested demo setting |
|---|---|---|---|
| 1 | **Reward for inviting:** how many points for each? | No | 50 points for the friend and 50 for the customer who invited. That is half of the ₱50 reward for each |
| 2 | **Conditions:** what must the friend do, and how often can someone invite? | No | A new account, and a first order of ₱200 or more within 30 days. Someone who only ordered as a guest counts as new. The customer who invites has bought at least once. At most 5 rewarded friends a month |
| 3 | **Messages about points and stickers in the account:** on or off at the start? | No | On, and the customer can switch them off. News and all optional emails are off |
| 4 | **Reminders:** how long before? | No | 14 days before points expire; 7 days before a campaign or a full card ends |
| 5 | **Keeping messages:** how long? | No | 12 months |
| 6 | **News:** who may write it and send it by email? | No | Only the owner, because a sent email can't be taken back |
| 7 | **Birthday gifts:** does the café want them? | No, but they would be added to this plan first | Not built. The café would have to ask for a birthday, a new personal detail, and it can't be checked |
| 8 | **A screen in the café with the numbers that are ready?** | No, but it would be added to this plan first | Not built. The team calls the number, as today. The order page can make a sound |
| 9 | **Sending real emails:** from which mailbox, and how many a day does the hosting plan allow? | Not the build. **Blocks real use of emails** | Emails switched off |
| 10 | **Consent and privacy wording,** including customers under 18 and how long consent records are kept | Not the build. **Blocks real use** | Marked as a draft, like the other policy pages |
| 11 | **Promotion permit:** does DTI need to approve the invitation offer? | Not the build. **Blocks real use** | Invitations switched off |

This plan is not legal advice. Before real use, ask DTI about the offer, and check the consent wording against the Data Privacy Act.
