# Layout evidence

Phase 10 Part B, 30 Dec 2026. The real pages, opened in the installed Chrome 159 and Edge 159 by the script in `tests/browser/`. All customers, names and orders are made up. Numbers and failures along the way: [TEST_RESULTS.md](TEST_RESULTS.md#part-b-screens-and-complete-runs-30-dec-2026).

## What was measured

Every page was loaded again at every size, and measured as it is and with its menus and lists open.

- **Too wide:** is the page or any text wider than the screen?
- **Cut off:** is text hidden by the edge of its box, outside it, or on top of other text?
- **Too small:** does everything to tap react in a square of 44 x 44 px? The area that reacts counts, not only what is drawn.
- **Covered:** does something lie over a button?
- **Browser errors:** anything in the browser's own list of errors, and files that didn't load.

## Every page at every size

The result is the same in Chrome and Edge.

| Pages | How many | Sizes | Result |
|---|---|---|---|
| Customer, signed out: home, menu, all items, each kind of order page, accounts, policies, error pages | 58 | 360, 390, 430 and 768 px wide | Fits |
| The order before it is sent, also after a refusal | 3 | Same | Fits |
| Customer, signed in: with points and with a new account | 12 | Same | Fits |
| Online ordering paused, and the café closed | 8 | Same | Fits |
| POS, order slip and orders screen | 21 | 1024 x 768, 1180 x 820, 1280 x 800, upright 820 x 1180 | Fits. Reasons: see below |
| POS with a sale: payment, customer found, refused, sign-out question | 5 | Same | Fits |
| Kitchen, all views | 5 | Same | Fits |
| Team, signed out | 5 | 390, 768, 1180 and 1280 px wide | Fits |
| Owner | 46 | Same | Fits. Reasons and roles: see below |
| Manager, also without access and on an unregistered tablet | 44 | Same | Fits. Reasons: see below |

**"Fits"** means: nothing wider than the screen, no text cut off, no browser error, and 44 px or more to tap, except for the small points under [For the Owner](#for-the-owner).

## Difficult content

| What | Where | Result |
|---|---|---|
| An item name of almost 100 characters | Menu, item, order, POS, kitchen, orders screen, owner's lists and reports | Goes to the next line everywhere |
| 30 lines in one order, the most the site takes | Order, order page, POS, kitchen. "Start all" starts them with one tap | Fits, all sizes |
| 26 open tickets (25, and the order with 30 lines) | Kitchen, open orders, orders screen | All shown, all sizes |
| Zoom at 200% | 8 customer pages, 4 POS pages, kitchen, 8 owner pages | Fits, nothing lost |
| Only the text at 200%, on a phone | 8 customer pages | Fits after a fix. One closed list shows the start of its text |
| Less movement asked for | 13 pages | Nothing moves, and nothing stays hidden |

## By keyboard only

- **A full online order:** from the home page over an item with choices to "We've got your order".
- **A full counter sale:** find an item, choose, pay with cash, change, hand over. Escape closes the sign-out question.
- **At every stop** the mark that shows where you are was visible, on the screen, and not covered.

## The order slip on paper

A sale and an order with a refund, as a print preview on 58 mm, 80 mm and A4: everything fits, black on white, without the buttons, on one sheet. A real printer is still to be tested.

## Pictures

Chrome, unless it says Edge. In [evidence/phase-10/](../../evidence/phase-10/).

| Complete run 1: online order with a reward | |
|---|---|
| ![Order with ₱50 off](../../evidence/phase-10/run-1-checkout.jpg) | ![The customer's page says it is ready](../../evidence/phase-10/run-1-ready.jpg) |
| ![The order in the kitchen](../../evidence/phase-10/run-1-kitchen.jpg) | ![Paying at the POS, with change](../../evidence/phase-10/run-1-pay.jpg) |
| ![The message about the order](../../evidence/phase-10/run-1-message.jpg) | |

| Complete run 2: guest order, one item taken off (Edge) | |
|---|---|
| ![The kitchen sees "Don't make it"](../../evidence/phase-10/run-2-kitchen-edge.jpg) | ![The customer sees "Not available, refunded"](../../evidence/phase-10/run-2-taken-off-edge.jpg) |

| Complete run 3: counter sale with an account | |
|---|---|
| ![Payment with "Hand over now"](../../evidence/phase-10/run-3-pay.jpg) | ![The order and points in the account](../../evidence/phase-10/run-3-account.jpg) |

| Difficult content | |
|---|---|
| ![26 tickets and a very long name](../../evidence/phase-10/hard-kitchen-26.jpg) | ![A very long name on a phone](../../evidence/phase-10/hard-long-item.jpg) |
| ![30 lines in one order](../../evidence/phase-10/hard-30-lines.jpg) | ![Text at 200% on a phone](../../evidence/phase-10/hard-text-200.jpg) |
| ![The order slip on 58 mm paper](../../evidence/phase-10/slip-58mm.jpg) | ![The owner's overview on a phone](../../evidence/phase-10/owner-overview.jpg) |

## What was fixed

Nothing looks different: 45 pages were compared before and after, and no difference can be seen (39 are the same to the last dot).

| Level | What was wrong | Fix |
|---|---|---|
| Medium | With text at 200% on a phone, the headline of the home page was cut off, and the menu was wider than the screen | Text goes to the next line |
| Medium | The Team page was 10 px wider than a phone when its forms were open | Hidden labels stay inside the table |
| Medium | Tap areas under 44 px: logo (40), links at the top (41), number of items (26), plus and minus (36), "Remove" (36), "Add more" (24), "Sign out" (32) and the team area's name (30) | The area that reacts is larger |
| Low | The order slip had no icon, so the browser noted an error each time | It has the same icon as the other pages |

## For the Owner

All low, and nothing was changed. The first one would change the look a little.

| What | Suggestion |
|---|---|
| **Reasons for a cancellation or refund** (orders screen) are 36 px high and touch each other, so a finger can hit the wrong one. It can still be corrected before sending | 44 px, as on the POS. The list gets 8 px longer for each reason |
| **"Visit us" takes two lines** at the top of the page at 768 px, when nobody is signed in | Hide the opening hours there at that width, as for signed-in customers |
| **Text links are 20 to 40 px high:** at the bottom of the page, "Back to…", "See all items" and item names. Each item also has a large button | Leave them, or give the bottom links more room |
| **Closed lists show only the start of a long text:** the role on the Team page, and the pickup time with text at 200%. Opened, they show everything | Leave them |
| **A screen reader hears "1 items in your order"** | Correct the word |

## Not checked

- **A real phone or tablet,** and a real printer. A browser in phone size isn't a phone.
- **Firefox and Safari's engine.** They need a download, which is waiting for the Owner's yes.
- **Whether a page is pleasant to use.** The script measures; it has no taste.
