# DineFlow decision log

Decisions before DineFlow stay in [../DECISIONS.md](../DECISIONS.md).

## 24 Dec 2026: audit approved

The Owner approved the Phase 0 audit and its recommendations in chat ("Approve all"). Label for all of these: **[Confirmed / Approved]**.

| # | Decision |
|---|---|
| D1 | **Scope:** the master plan (`TTO_Coffee_and_Tea_DineFlow_Master_Project_Plan.md`) is the approved DineFlow scope. It extends `docs/PRODUCT.md`, including items excluded there such as loyalty. It is recorded here because the original CONSTNTDEV project is completed and read-only |
| D2 | The live case-study site is not changed. DineFlow is built on the `dineflow` branch and gets its own test address and database. Creating those still needs the Owner's go-ahead |
| D3 | Keep PHP 8.3, MariaDB, server-rendered pages, no build step |
| D4 | POS and kitchen screens update by polling every 3 to 5 seconds, and are described that way |
| D5 | The deployment and migration method is chosen before Phase 2. SSH is preferred if it can be enabled |
| D6 | Customers sign in with email and password, with reset by email. Guest checkout stays |
| D7 | Guest details are still removed after 30 days. A separate rule for members is still to be defined, before member data is stored |
| D8 | Existing "staff" users become cashiers with kitchen permission |
| D9 | New financial tables store centavos |
| D10 | The existing `docs/` package is kept as history. DineFlow documents go in the new folders |

Rewards is part of the customer app, not a separate web app.

## 24 Dec 2026: Phase 1 approved

The Owner looked at the screens locally and approved Phase 1 in chat. This covers planning Phase 2 ([plan](../phases/PHASE-2.md)); its decisions are still open.

## 24 Dec 2026: Phase 2 plan approved

"Approve all of it", by the Owner in chat. **[Confirmed / Approved]**

- **D7, member details:** kept while the account is open. The customer can delete the account at any time. It's closed after 24 months without a sign-in, with an email 30 days before. Order totals stay without the name or phone.
- **D5, hosting method:** decided before anything goes online, instead of before Phase 2.
- **Starting permissions:** the table in the [Phase 2 plan](../phases/PHASE-2.md), as editable demo defaults.

## 24 Dec 2026: Phase 2 approved

The Owner approved the Phase 2 result in chat. The privacy page stays a draft: its wording is not approved yet.

## 24 Dec 2026: Phase 3 plan approved

"Approve all", by the Owner in chat. **[Confirmed / Approved]** The [Phase 3 plan](../phases/PHASE-3.md) with its four proposals:

- **Sold out today** ends at midnight, Manila time.
- **Café details** (address, phone, social links) are edited by the Owner only.
- **One drink size** and a simple list of extras stay. Sizes and "choose one" options can be added later.
- **Terms and order policy** pages are added now as marked drafts. Their wording is not approved.

## 25 Dec 2026: Phase 3 approved

The Owner approved the Phase 3 result in chat. The privacy, terms and order policy pages stay drafts: their wording is not approved yet.

## 25 Dec 2026: Phase 4 plan approved

"Approve all", by the Owner in chat. **[Confirmed / Approved]** The [Phase 4 plan](../phases/PHASE-4.md) with its three proposals:

- **Orders are accepted automatically**, as before. The team can cancel with a reason.
- **Customers cancelling online** is built for orders the café hasn't started, with a switch only the Owner can change. It starts off until the cancellation policy is set.
- **Payments** are recorded from Phase 5, with the POS. Until then "picked up" counts as a sale.

## 25 Dec 2026: Phase 4 approved

The Owner approved the Phase 4 result in chat. Online cancelling stays off until the cancellation policy is set. Whether typed cancel reasons are also removed after 30 days is not decided.

## 25 Dec 2026: Phase 5 plan approved

"Approve the plan", by the Owner in chat. **[Confirmed / Approved]** The [Phase 5 plan](../phases/PHASE-5.md) with its three proposals:

- **Counter orders** are paid before they're made.
- **Online orders** must be paid before "Picked up".
- **"Hand over now"** marks a counter order with nothing to prepare as picked up when it is paid.

The business questions in the plan were not answered. Parts A and B are built with the listed demo settings. Part C (voids and refunds) waits for the refund, void and typed-reason rules.

Still pending: the business values in section 16 of the master plan.

## 25 Dec 2026: Phase 5 Parts A and B approved

"approved A and B", by the Owner in chat. **[Confirmed / Approved]** The Owner asked for a recommendation on the Part C rules (refunds, voids, typed reasons). They are not decided until the Owner approves them.

## 25 Dec 2026: Phase 5 Part C rules approved

"Yes, build Part C", by the Owner in chat, after the recommended rules. **[Confirmed / Approved]**

- **Refunds:** by a manager or the owner, up to 7 days after the payment, all or part, never more than was paid, the same way it was paid. A reason is chosen from a list.
- **Voids:** by a manager or the owner, on the day of the payment only.
- **Notes:** the chosen reason, amount, time and person stay. Typed notes are removed after 30 days; one is needed only for "Other". Typed cancel reasons follow the same 30 days.
- **Added to the plan, for a cashier working alone:** correcting the payment method (Cash or GCash) of a payment they took, within 15 minutes; and asking a manager for a refund or void. The system sends no alert.

Before real use, the refund rules are to be checked with the accountant or DTI.

## 25 Dec 2026: Phase 5 Part C approved, Phase 5 closed

"Approve Part C", by the Owner in chat. **[Confirmed / Approved]** All three parts of Phase 5 are approved. The receipt, tax and payment questions in the plan stay open and block real use, not building.

## 25 Dec 2026: Phase 6 plan approved

"Approve all", by the Owner in chat. **[Confirmed / Approved]** The [Phase 6 plan](../phases/PHASE-6.md) with its two proposals:

- **Orders screen:** "Start preparing" and "Mark ready" stay and move all items of the order together.
- **Undoing "ready":** allowed on the kitchen screen until the order is picked up.

The six suggested settings are approved as editable demo defaults, not café policy:

- **Waiting times:** counter orders "Waiting long" after 10 minutes and "Late" after 15; online orders "Due soon" 10 minutes before pickup and "Late" after the pickup time.
- **Taking one item off an order (Part B):** after asking the customer. A manager or the owner when it is paid, with the refund; anyone who manages orders when it isn't.
- **Kitchen screen:** no customer names, every item shown, orders for later today shown at once, and a new-order sound that is off until someone turns it on.

## 25 Dec 2026: Phase 6 approved and closed

"Approve Phase 6", by the Owner in chat. **[Confirmed / Approved]** Both parts, the kitchen screen and taking one item off an order, are approved with the choices listed in the [result](../phases/PHASE-6.md). The items under "Not checked" there stay open.

## 25 Dec 2026: Phase 7 plan approved

"Approve all", by the Owner in chat. **[Confirmed / Approved]** The [Phase 7 plan](../phases/PHASE-7.md) with its four proposals:

- **Points and stickers are given** when the order is paid and picked up.
- **Points are used** on a list of rewards with fixed prices, the same list for points and stickers.
- **Using a reward at the counter** needs a one-time code from the customer's account.
- **Points already spent on a refunded order:** the balance goes below zero, and new points fill it first.

The ten suggested settings are approved as editable demo defaults, not café policy:

- **Set up and corrections:** the owner and managers, at most 500 points per correction.
- **Collecting:** 1 point for every ₱20, no smallest order, all four item groups. Points expire after 12 months without collecting or using any.
- **Rewards:** ₱50 off an order of ₱200 or more for 100 points; a free drink up to ₱165 for 300 points. A full refund after pickup returns the used reward.
- **Sticker campaign:** "Eight drinks, one free", at most 4 stickers per order, one card per customer, 30 days, and 30 more days to use the reward. An order can give both points and stickers.
- **Unchanged:** the 24-month rule for closing accounts, with points mentioned in its email. General promotions are not built.

Before real use: ask DTI about a promotion permit, and the accountant about rewards and ₱0 orders. The Phase 9 plan is not part of this approval.

## 25 Dec 2026: Phase 7 Part A approved

"Approve Part A", by the Owner in chat. **[Confirmed / Approved]** Collecting points is approved with the choices listed in the [result](../phases/PHASE-7.md). The items under "Not checked" there stay open, and points stay switched off until the owner turns them on. Parts B (rewards) and C (sticker cards) are next, as planned.

## 25 Dec 2026: Phase 7 Part B approved

"Approve Part B", by the Owner in chat. **[Confirmed / Approved]** Rewards and using points are approved with the choices listed in the [result](../phases/PHASE-7.md). The items under "Not checked in Part B" there stay open, and points stay switched off until the owner turns them on. Part C (sticker cards) is next, as planned.

## 25 Dec 2026: Phase 7 Part C approved

"Approve Part C", by the Owner in chat. **[Confirmed / Approved]** Sticker campaigns are approved with the choices listed in the [result](../phases/PHASE-7.md). The items under "Not checked in Part C" there stay open, and the demo campaign stays switched off until the owner turns it on. Phase 7 is finished. Phase 9 is next, as planned.

## 25 Dec 2026: Phase 9 Part A approved

"Approve Part A", by the Owner in chat. **[Confirmed / Approved]** The sales report and overview are approved with the choices listed in the [result](../phases/PHASE-9.md). A full year's report takes about 3 seconds locally instead of the plan's 2. This was reported with the request for approval, and no change was asked for. The items under "Not checked" there stay open. Parts B to E are not built.

## 25 Dec 2026: Phase 8 plan approved

"Approve all", by the Owner in chat. **[Confirmed / Approved]** The [Phase 8 plan](../phases/PHASE-8.md) with its five proposals:

- **Order messages:** one line for each order that always shows its latest state.
- **Reward for inviting a friend:** points for both, in the same records as other points.
- **When it is given:** when the friend's first order that counts is paid and picked up. It is taken back after a refund.
- **Deleting an account and starting again:** when a rewarded friend deletes their account, a scrambled code of the email address is kept for 12 months, only to refuse a second reward. The privacy page and delete page will say so.
- **News and emails (Part C):** built last, with emails switched off.

The eleven suggested settings are approved as demo defaults, not café policy:

- **Inviting:** 50 points each, for a new account with a first order of ₱200 or more within 30 days. The customer who invites has bought before, and at most 5 friends a month are rewarded. Invitations start switched off.
- **Messages:** about points and stickers on, news and optional emails off. Reminders 14 days before points expire and 7 days before a campaign or full card ends. Messages are kept for 12 months.
- **News:** only the owner writes and sends it.
- **Not built:** birthday gifts, and a screen in the café with the numbers that are ready.

Before real use: the mailbox and daily limit for real emails, the consent and privacy wording, and DTI on the invitation offer.

## 26 Dec 2026: Phase 8 Part A approved

"Approve Part A", by the Owner in chat. **[Confirmed / Approved]** Messages in the account are approved with the choices listed in the [result](../phases/PHASE-8.md#result-of-part-a). The items under "Not checked" there stay open. Parts B and C are not built.

## 26 Dec 2026: Phase 8 Part B approved

"Approve Part B", by the Owner in chat. **[Confirmed / Approved]** Inviting friends ("Share the Good") is approved with the choices listed in the [result](../phases/PHASE-8.md#result-of-part-b). Invitations stay switched off. The items under "Not checked" there stay open. Part C is not built.

## 27 Dec 2026: Phase 8 Part C approved, Phase 8 finished

"Approve Part C", by the Owner in chat. **[Confirmed / Approved]** News and emails are approved with the choices listed in the [result](../phases/PHASE-8.md#result-of-part-c). Emails stay switched off. The items under "Not checked" there stay open, and questions 9 to 11 of the plan still block real use.

## 27 Dec 2026: Phase 10 plan approved

"Yes to all", by the Owner in chat. **[Confirmed / Approved]** The [plan](../phases/PHASE-10.md) for quality, security, and tablet and phone testing is approved with its six parts and all seven suggested answers:

- **Fixes:** critical and high problems are fixed without asking each time. Medium ones too, if the fix is small and changes no rule, look or database. The rest is listed for the Owner.
- **Test tools:** Lighthouse and Playwright's Firefox and WebKit may be downloaded from their official sources, outside the project, and are removed at the end. The Owner sees the versions and sizes first.
- **Own phone and tablet:** the Owner tries about 15 steps in Phase 11, on the test address.
- **`tto_local`:** a copy may be used to test the upgrade, and is deleted afterwards. The Owner upgrades the real one.
- **Backups (demo setting):** every day, kept for 14 days, and one before each upgrade.
- **Busy hour (demo figure):** 60 orders, 5 team screens and 30 customers with their order page open.
- **Security:** a check by Claude is enough for this demonstration. An independent one is needed before real customers use it.

## 30 Dec 2026: Phase 10 Part A approved

"Approve Part A", by the Owner in chat. **[Confirmed / Approved]** The reliable checks, the code check and the [test plan](../testing/TEST_PLAN.md) are approved, with the [result](../phases/PHASE-10.md#result-of-part-a). The items under "Not checked" there stay open. The label on the POS, kitchen, order slip and team pages is not decided. Parts B to F are not built.

## 30 Dec 2026: Phase 10 Part B approved

"Approve Part B", by the Owner in chat. **[Confirmed / Approved]** The browser checks, the small fixes and the [layout evidence](../testing/LAYOUT_EVIDENCE.md) are approved, with the [result](../phases/PHASE-10.md#result-of-part-b). The items under "Not checked" there stay open. Not decided: the label on the POS, kitchen, order slip and team pages, downloading the test browsers and Lighthouse, and the five small points about screens. Parts C to F are not built.

## 31 Dec 2026: Phase 10 Part C approved

"Approve Part C", by the Owner in chat. **[Confirmed / Approved]** The checks for bad connections and several people at once, and the fixes they led to, are approved, with the [result](../phases/PHASE-10.md#result-of-part-c). The items under "Not checked" there stay open. Not decided: the three small points from Part C in the [results](../testing/TEST_RESULTS.md#for-the-owner), and what was already open after Part B. Parts D to F are not built.

## 31 Dec 2026: Phase 10 Part D approved

"Approve Part D", by the Owner in chat. **[Confirmed / Approved]** The script for heavy use, the adding up, and the three fixes they led to are approved, with the [result](../phases/PHASE-10.md#result-of-part-d). The items under "Not checked" there stay open. Not decided: the words when a pickup time has passed and the tidying up at sign-in, both in the [results](../testing/TEST_RESULTS.md#for-the-owner), and what was already open after Part C. The Owner's virus scanner exception for `tests/load.php` stays until Phase 10 is finished. Parts E and F are not built.

## 1 Jan 2027: Phase 10 Part E approved

"Approve Part E", by the Owner in chat. **[Confirmed / Approved]** The security checklist, the 14 new checks, the browser part `safe` and the seven fixes are approved, with the [result](../phases/PHASE-10.md#result-of-part-e). The items under "Not checked" there stay open, with V4 for Phase 11. Not decided: the two limits on the café's own Wi-Fi and the six low points in the [checklist](../testing/SECURITY_CHECKLIST.md#for-the-owner), and what was already open after Part D. Part F is not built.

## 1 Jan 2027: Phase 10 Part F approved, Phase 10 finished

"Approve Part F", by the Owner in chat. **[Confirmed / Approved]** The backup script, the written steps in [BACKUP.md](../BACKUP.md), the safer upgrade script, the rehearsal and the result of the acceptance list are approved, with the [result](../phases/PHASE-10.md#result-of-part-f). All six parts are approved, so Phase 10 is finished. Still open for Phase 11: the two rare browser failures without a proven cause, and the list [for Phase 11](../BACKUP.md#for-phase-11). Not decided: a sentence about backups in the privacy wording, and what was already open after Part E. The Owner's virus scanner exception for `tests/load.php` was meant to last until now, so it can be removed.

## 1 Jan 2027: Phase 11 plan approved

"Yes to all", by the Owner in chat. **[Confirmed / Approved]** The [plan](../phases/PHASE-11.md) for deployment and handover is approved with its six parts and all thirteen suggested answers:

- **Test address (D2):** a new website of its own, `tto-dineflow.constntdev.com`, on the existing plan. The Owner creates its two databases. If Hostinger asks for money, the work stops.
- **SSH (D5):** it is already on. This computer gets a key, used only for the test address and removed at the end of the phase.
- **GitHub:** the `dineflow` branch is copied to the private project after a search for secrets. `main` stays as it is.
- **For a short test in Part E, then off again:** points, stickers and invitations, with made-up customers. At most 20 emails, only to the Owner's addresses, from the mailbox that the live site uses.
- **Backups:** a copy goes to the Owner's computer once a week, and is deleted after 14 days. Hostinger's own backups of about 7 weeks are accepted for this demonstration. The privacy wording must name both, and is still the Owner's.
- **Who sees the test address:** anyone with the link. It isn't published, and ordering is paused outside the tests. It stays as a demonstration afterwards.
- **"Demonstration business":** one small line on the POS, kitchen, order slip and team pages.
- **Fixes:** the same rule as in Phase 10. **Free test tools** may be downloaded from their official sources and are removed at the end. **Devices:** what the Owner has; nothing is bought.

Each part still needs the Owner's approval of its result. The mailbox, addresses and devices are to be named before Part E.
