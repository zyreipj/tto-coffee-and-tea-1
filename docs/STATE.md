# Project state

Updated 1 Jan 2027. History is in PROJECT-LOG.md.

- **Status:** Phases 1 to 10 are built, tested locally and approved. Each has its plan and result in [phases/](phases/).
- **Phase 5** (POS): [phases/PHASE-5.md](phases/PHASE-5.md). **Phase 6** (kitchen screen, taking an item off): [phases/PHASE-6.md](phases/PHASE-6.md).
- **Phase 7** (points, rewards, sticker cards): plan approved. All three parts (collecting points, rewards, sticker campaigns) are built, tested locally and approved. Points and the campaign are switched off: [phases/PHASE-7.md](phases/PHASE-7.md).
- **Phase 9** (reports): Part A (sales report, overview, matching check for a period) is built, tested locally and approved: [phases/PHASE-9.md](phases/PHASE-9.md). Part B (items, groups, preparation times) is built, tested locally and approved. Part C (activity records) is built, tested locally and approved. Part D (exports) is built, tested locally and approved. Part E (discounts and loyalty), the last part, is built, tested locally and approved. **Phase 9 is finished.**
- **Phase 8** (messages and referrals): plan approved: [phases/PHASE-8.md](phases/PHASE-8.md). Part A (messages in the account) is built, tested locally and approved. Part B (referrals, "Share the Good") is built, tested locally and approved. Invitations are switched off. Part C (news and emails), the last part, is built, tested locally and approved. Emails are switched off. **Phase 8 is finished.**
- **Last commit:** the latest on `dineflow`. Nothing pushed or deployed; `main` and the live site are unchanged.
- **Phase 10** (quality, security, tablet and phone testing): plan approved: [phases/PHASE-10.md](phases/PHASE-10.md). Six parts, A to F. Part A (reliable checks and the test plan) is built, tested locally and approved. Part B (phone and tablet screens, and complete runs) is built, tested locally and approved. Part C (bad connections and several people at once) is built, tested locally and approved. Part D (heavy use, payments and points) is built, tested locally and approved. Part E (security) is built, tested locally and approved: [testing/SECURITY_CHECKLIST.md](testing/SECURITY_CHECKLIST.md). Part F (backup, restore and closing), the last part, is built, tested locally and approved: [BACKUP.md](BACKUP.md). **Phase 10 is finished.** Two rare failures in the browser checks have no proven cause: [known problems](testing/TEST_RESULTS.md#known-problems). How everything is checked: [testing/TEST_PLAN.md](testing/TEST_PLAN.md); results: [testing/TEST_RESULTS.md](testing/TEST_RESULTS.md); pictures: [testing/LAYOUT_EVIDENCE.md](testing/LAYOUT_EVIDENCE.md).
- **Phase 11** (deployment and handover): the plan is written and **waits for the Owner's approval**: [phases/PHASE-11.md](phases/PHASE-11.md). Six parts, A to F. Nothing is built, and nothing on the hosting was changed.
- **Next step:** the Owner answers the 13 questions in the plan. After a yes, Part A (an empty test address) starts in a new session. The Owner also upgrades `tto_local` ([steps](BACKUP.md#your-own-local-database)). The next free migration number is 0033.

## Waiting on the Owner

1. Refund rules checked with the accountant or DTI before real use.
2. The final privacy, terms and order policy wording (all marked drafts).
3. The business questions in the Phase 5 plan. Questions 1, 2 and 10 are answered (decision log). A service charge would change the total on every screen. Receipt and tax rules block real use, not building.
4. The Phase 11 plan and its [questions](phases/PHASE-11.md#questions-for-the-owner): the test address and databases (D2), and a key for SSH, which is already on (D5, read 1 Jan 2027).
5. Before real use of points: DTI on a promotion permit, the accountant on rewards and ₱0 orders.
6. Before real use of Phase 8: the mailbox and daily limit for real emails, the consent and privacy wording, and DTI on the invitation offer (questions 9 to 11 in its plan).
7. Whether the POS, kitchen screen, order slip and team pages get a small line saying that this is a demonstration business (low, [testing/TEST_RESULTS.md](testing/TEST_RESULTS.md#for-the-owner)).
8. Whether the test browsers may be downloaded: Firefox 162.0.1 (135 MB), WebKit 27.2 (68 MB) with Playwright 1.66.1 (14 MB), and Lighthouse 13.9.1 (20 MB and its 19 packages).
9. Five small points about screens (low, [testing/LAYOUT_EVIDENCE.md](testing/LAYOUT_EVIDENCE.md#for-the-owner)), and three from Part C (low, [testing/TEST_RESULTS.md](testing/TEST_RESULTS.md#for-the-owner)). From Part E: two limits on the café's own Wi-Fi (medium) and six low points ([testing/SECURITY_CHECKLIST.md](testing/SECURITY_CHECKLIST.md#for-the-owner)). From Part F: a sentence about backups in the privacy wording (medium).

## Warnings

- Routes name a permission, not a role. A new team route without one is public. Every address is in the list of "WHO MAY OPEN WHAT" (`tests/VisitorSecurityTest.php`); change it only with the Owner's approval.
- Read sold out through `Menu` or `Menu\Availability`, never from `products.is_sold_out`; that column is only for the earlier code.
- Ordering checks use `is_shown` (item and group), not `is_active`.
- Create orders and change statuses only through `Order/OrderService`. Record payments only through `Payment/PaymentService`, in centavos.
- "Preparing" and "ready" follow the items. Never set them on `orders` directly; use `changeItem()` or `changeAllItems()`. Lock the order, then its items, then the payment.
- A paid order's total never changes. Take an item off it only through `PaymentService::refundItem()`.
- The kitchen screen reads only through `Ops/Kitchen`, which leaves out names, phones and money. Keep it that way.
- Undo migrations newest first: undoing 0022 relies on 0023 having been undone.
- Change points, stickers and cards only through `Loyalty/LoyaltyService`: [modules/LOYALTY.md](modules/LOYALTY.md). Lock the points account after the payment, and the message last.
- Write customer messages only through `Message/Messages`, inside the change's transaction. A new detail needs a line in `MessageText::DETAILS`, and never holds personal details: [modules/MESSAGES.md](modules/MESSAGES.md).
- Change what a customer wants to hear about only through `Customer/Consent::set()`, which keeps the time, page and words. Send optional emails only through `Mail/Deliveries`, never inside a transaction: [modules/MESSAGES.md](modules/MESSAGES.md#emails).
- In a check, look for a short number in a page only through `withoutCodes()` (`tests/run.php`): random codes can contain it. Before a commit, run `php tests/lint.php` and the full suite.
- Invitations: `Referral/Referrals` decides, `LoyaltyService` changes the points. Two points accounts are locked, the friend's (newer) first, then the inviter's. Never show either customer who the other is: [modules/LOYALTY.md](modules/LOYALTY.md#invitations).
- Invitations need `REFERRAL_KEY` (32+ random characters) in `.env` or the server config. Never change it afterwards.
- `orders.total` is after the reward, and `orders.discount` is the reward. Never add up items to get the amount to pay.
- `tto_local` may still need `0025` and needs `0026` (and `0027`, indexes only, `0028` for the Activity page, `0029` for downloads, `0030` for messages, `0031` for invitations and `0032` for news) before the local site works again. A copy was upgraded without a problem on 1 Jan 2027. Backup first, then `php scripts/migrate.php`: [BACKUP.md](BACKUP.md#your-own-local-database).
- The campaigns an order counts for are saved on it when it is placed (`orders.campaign_ids`). Never work them out again from today's dates.
- Void, refund and correct payments only through `Payment/PaymentService`. It locks the order, then the payment. Sum refunds with its `refunded()`, and read nothing before the payment is locked. `tests/load.php` tests heavy use ([how](testing/TEST_PLAN.md#heavy-use)); AVG removes it without the Owner's exception.
- A new cancel reason that nobody types must be in `Status::chosenReasons()`, or it is replaced by "Other" after 30 days.
- All sales figures come from `Report/Sales::forPeriod()`, in centavos; the daily summary is one day of it. Never add up sales anywhere else. Items, groups and extras come from `Report/Items`, preparation times from `Report/PrepTimes`, discounts by kind, points and stickers from `Report/Loyalty`. Read items sold with `Orders::SOLD`, and always filter by branch through `Report/Period`.
- A new kind of activity record needs its screen and plain words in `Audit/ActivityText`, with each detail that may be shown; a test fails without them. Read the records only through `Audit/ActivityLog`, and never change or delete one.
- Files for a spreadsheet come only from `Report/Export`, and every cell goes through `Report/Csv`, which makes formulas harmless. Never add a name, contact detail, reference or typed note to one.
- An empty `orders.payment_status` means the order finished before payments were recorded; never fill it in.
- MariaDB has `innodb_snapshot_isolation` on: in a transaction, lock rows before the first plain read, or it can fail with "record has changed".
- Stage files by name; never `git commit -a`. Each new migration needs a script in `scripts/undo/` with the same name; a test checks it.
- Check that PHP sees the visitor's address, not the CDN's, before launch (V4). Sign-in limits depend on it. Steps: [testing/SECURITY_CHECKLIST.md](testing/SECURITY_CHECKLIST.md#v4-which-address-does-the-site-see).
- The live site is also the published case study. Never deploy DineFlow over it, and never put it in a folder under `dev.constntdev.com`: there it would find the live site's settings and database. Never use Hostinger's own deploy function.
- `php scripts/migrate.php` upgrades the site's own database at once. `--status` only looks, and `--settings=FILE` names another one. Back up first: `php scripts/backup.php make FOLDER`. A restore goes only into a new, empty database, and its last steps must be done before the site opens ([BACKUP.md](BACKUP.md)). A backup holds personal details and passwords: never inside the project.
- After changing a page or stylesheet, run `node tests/browser/run.mjs` ([how](testing/TEST_PLAN.md#in-real-browsers)). It empties its database many times, so use a throwaway one, one for each run.
- The database user can only use `tto_local` and `tto_test`. To run tests in parts, see the note at the top of `tests/run.php`.
- When DineFlow first reaches Hostinger, check that `/sw.js` is served with `Cache-Control: no-cache`, not the 7-day rule for `.js` files. It works in Chrome and Edge; only the browser built into the building tool can't register it.
- A form field that sends a list must be in `Request::LISTS`, or the list is dropped. Page scripts ask the server only through `TtoNet.ask` (`public/assets/js/net.js`), which gives up after 10 seconds; a check fails without it. After a lost answer, never send a change again by itself.
