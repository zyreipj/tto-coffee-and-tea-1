# Test ordering end to end: test record (18–19 Nov 2026)

**Site:** staging, https://tto-coffee-and-tea-1.dev.constntdev.com

**Release:** `staging-20261118-1330` (commit `1fc01f6`), the release tested in "Test the site". One small fix found here was deployed and re-tested on staging (see "Failures found and fixed").

**Result:** all 31 recorded cases pass, plus the phone and computer orders. One defect was found, fixed and re-tested.

## How it was tested

- **Script cases (31):** `e2e-staging.ps1` drove staging over HTTPS as three people, each with their own session: a customer, the example staff account and the owner (Mika's café account). It used the real forms and their security tokens, and recorded each case as expected result, actual result and pass or fail. The raw output is in `results.txt`, and the script never prints passwords.
- **Phone and computer:** two orders were placed by hand in a real browser (the built-in browser, which gets past Hostinger's bot check), with real clicks:
  - one at **phone size (375 px)**;
  - one at **computer size (1280 px)**.

  Staff moved both through every status while the customer page was left open.
- **Time of day:** the café's sample hours are 7:00 AM to 9:00 PM.
  - The closed cases ran at 11:30 PM (Manila), while staging was really closed.
  - Pickup times can't run past midnight, so the rest started after 12:00 AM: the owner screen opened Thursday from 12:00 AM to 11:59 PM, and the sample hours were restored afterwards.

## Cases

| # | Case | Expected | Actual | Result |
|---|---|---|---|---|
| CL-1 | Outside opening hours, the menu is visible but ordering is off | 25 items, Add buttons off, closed message with reopening time | 25 items; 25/25 Add off; "Online ordering is closed right now. We open again tomorrow at 7:00 AM." | Pass |
| CL-2 | Adding to the order while closed is refused by the server | refused with the closed message | `{"ok":false,"error":"Online ordering is closed right now…"}` | Pass |
| CL-3 | A forged checkout while closed is refused by the server | 422, no order | 422 | Pass |
| M-1 | Browse the menu: every approved item with price and photo | 25 items, 4 groups, prices as approved, a photo and Add on each | 25 items, 4 groups, 0 price differences, 25 photos, 25 Add | Pass |
| O-1 | Hot or iced where offered, with the two extras | Spanish Latte: hot/iced, oat milk +₱30, extra shot +₱40 | hot/iced; +30, +40 | Pass |
| O-2 | Cold brew iced only, frappe blended only | "Iced only" and "Blended" shown; hot cold brew and iced frappe refused by the server | shown; both refused | Pass |
| T-1 | Totals are worked out by the server | macchiato iced + oat + shot ×2, plus a croissant = ₱565, even with a forged `price=1` | ₱565; item note kept | Pass |
| T-2 | Changing a quantity updates the total | macchiato down to 1: ₱330 | ₱330 | Pass |
| V-1 | Missing name and wrong mobile number refused | 422, a message beside each field, cart and typed number kept | 422; both fields marked; number and cart kept | Pass |
| V-2 | A pickup time that isn't offered is refused | 422 with a pickup-time message | 422; pickup field marked | Pass |
| V-3 | A note over 200 characters is refused | 422 with a note message | 422; note field marked | Pass |
| D-1 | The same checkout sent twice makes one order | both sends go to the same order page; one order | same link; one order on the staff screen | Pass |
| P-1 | Placing an order gives a number and a link straight away | order page with TTO number, total, pickup time, pay at pickup | TTO-0005, ₱330, 12:45 AM, "pay at pickup" | Pass |
| P-2 | After ordering, the cart is empty | no checkout form | empty | Pass |
| S-1 | Customer page: private link, no extra personal data | 64-character random link; made-up link 404; no-store and noindex; phone not shown | 64; 404; no-store; noindex; phone not shown | Pass |
| F-1 | The order reaches the staff screen with every detail | items, options, extras, item note, order note | all shown | Pass |
| F-2 | Staff can't skip steps or act on an out-of-date screen | new to picked up refused; change from the wrong status refused | both refused (409) with clear messages | Pass |
| F-3 | Staff move the order through every status, and the customer page follows | each change accepted and seen by the customer; page stops on Picked up | preparing, ready, picked up each seen; page final | Pass |
| SO-1 | Staff mark an item sold out; it can't be ordered | Almond Danish shown sold out; adding refused | "Almond Danish is sold out today." | Pass |
| SO-2 | An item that sells out while in the cart is refused at checkout | 422 naming the item | 422, names it | Pass |
| SO-3 | Staff make the item available again | can be added again | Add shown | Pass |
| PA-1 | Staff pause ordering with one switch; the menu stays visible | "Ordering paused"; message; add and checkout refused | as expected; checkout 422 | Pass |
| PA-2 | Staff resume ordering | adding works again | open; add works | Pass |
| C-1 | Staff cancel only with a reason; the customer sees it | no reason refused; with a reason accepted; customer page says cancelled | TTO-0006: as expected | Pass |
| E-1 | Owner changes a price and description; the menu and new orders use it | Butter Croissant ₱95 to ₱100 on the menu; new cart ₱100 | ₱100 on the menu and in the cart | Pass |
| E-2 | Owner hides an item; it leaves the menu and can't be ordered | not on the menu; adding refused | as expected | Pass |
| E-3 | Owner puts it back | ₱95, original description | as expected | Pass |
| H-1 | Owner edits hours; wrong hours refused; the site shows new hours | closing before opening refused; Sunday 8 AM–8 PM shown on Visit | 422 with message; Visit shows the new hours | Pass |
| R-1 | Staff can't use owner pages or change prices and hours | 403 everywhere | 4 owner pages 403; price 403; hours 403 | Pass |
| R-2 | Signed-out visitors can't reach the staff screen or change orders | sign-in redirect; changes refused | 303 on all; nothing changed | Pass |
| R-3 | Staff can mark sold out and pause; the owner can do everything | see SO, PA, E and H cases | as above | Pass |

### Phone (375 px, real clicks): TTO-0007

1. The menu while closed showed the closed message and the full menu (`phone-01-closed-menu.jpg`).
2. Spanish Latte options: chose Iced and Oat milk; the button showed "Add to order, ₱175".
3. Added a Butter Croissant from the menu without leaving the page: the count went to 2 and the order bar appeared.
4. Checkout showed ₱270 with "Iced, oat milk" (`phone-02-cart-total.jpg`).
5. Sent the order with a name, number, 12:45 AM pickup and a note: **TTO-0007**, "Thanks, E2E! We've got your order."
6. Staff moved it to being prepared and then ready. The open page changed by itself (ready shown **8.4 s** after the staff action; the page checks every 10 s) (`phone-03-order-ready.jpg`). Then it was picked up.
7. No sideways scrolling on the menu, checkout or order page.

### Computer (1280 px, real clicks): TTO-0008

1. Chocolate Cream Frappe options: only "Blended" offered; added it.
2. Checkout (two columns at 1280 px): the + button raised it to 2, total ₱350.
3. Sent it with an incomplete number ("0917 55"): refused (422), with "Enter a full mobile number, like 0917 123 4567." beside the field. The field was focused and in view, and the name, number and cart were kept. **Defect found here** (below).
4. Corrected the number and sent it: **TTO-0008**, ₱350, pickup 12:30 AM.
5. Staff moved it through every status. The page followed (being prepared after **7.4 s**, picked up after **5.2 s**) and then **stopped checking**: 0 status requests in the 25 s after Picked up.
6. No sideways scrolling.

The browser pane was narrower than 1280 px during this run, so its screenshots would have been cut off. The computer-size results above are from the page itself at 1280 px (width, layout and text). Computer-size screenshots of every page are in `evidence/testing/`.

### Daily summary (owner), Thursday 19 Nov

| | Expected from the orders above | Summary page |
|---|---|---|
| Sales (picked up) | TTO-0005 ₱330 + TTO-0007 ₱270 + TTO-0008 ₱350 = ₱950 | ₱950 |
| Orders (not cancelled) | 3 | 3 |
| Cancelled | 2 (TTO-0004, TTO-0006) | 2, each with its reason |
| Top items | frappe 2 (₱350), croissant 2 (₱190), macchiato 1 (₱235), latte 1 (₱175) | the same |

## Failures found and fixed

| Found | Where | Fix | Re-test |
|---|---|---|---|
| After a refused checkout, the field with the error was focused with the cursor **at the start**, so typing the rest of a number went in front of what was kept ("5 01020917 55") | Computer order, real typing | `site.js` puts the cursor after the kept text when it focuses the field | Locally, then on staging at phone size after deploying: refused number, typed the rest, got "0917 555 0104" (`phone-04-error-retest.jpg`) |

**Test-script faults (not site defects):** the first script run stopped partway on three script errors:

- a helper named `Move` clashed with a built-in PowerShell command;
- the order-page total was read with the cart's markup;
- accented menu names were misread because of the console encoding.

The script was fixed and run again from the start. The order placed by the stopped run, TTO-0004, was cancelled with that reason, and it shows in the summary's cancelled list.

## Test orders on staging

All are named "E2E test…" and kept on staging:

- TTO-0004, cancelled (script stopped)
- TTO-0005, picked up
- TTO-0006, cancelled ("The customer asked to cancel")
- TTO-0007 (phone), picked up
- TTO-0008 (computer), picked up

Together with TTO-0001 to TTO-0003 from earlier tasks, they show in the staging summaries for 17–19 Nov.

## Staging left as it was

- Opening hours: back to 7:00 AM–9:00 PM every day (checked: 7 days at 07:00–21:00; the site shows "Closed, opens 7:00 AM").
- Butter Croissant: back at ₱95 with its original description, visible.
- Almond Danish: available.
- Pause switch: "Taking online orders" (not paused).
