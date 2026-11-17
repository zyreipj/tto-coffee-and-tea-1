# Build the customer order status page: evidence (17 Nov 2026)

## Screenshot of each status (local build at 375 px, same code as staging)

| File | Status | What the customer sees |
|---|---|---|
| `phone-1-received.jpg` | New | "Thanks, Leo! We've got your order." Pickup time, "Keep this page open; it updates by itself.", step 1 of 3 |
| `phone-2-preparing.jpg` | Being prepared | "Thanks, Leo! We're preparing your order.", step 2 of 3 |
| `phone-3-ready.jpg` | Ready for pickup | "Your order is ready for pickup, Mika." Come to the counter, pay by cash or GCash, step 3 of 3 |
| `phone-4-picked-up.jpg` | Picked up | "Enjoy, Mika! Your order was picked up." All steps done; the page stops checking |
| `phone-5-cancelled.jpg` | Cancelled | "This order was cancelled." Nothing to pay, the reason given by staff, total marked "not charged" |

These are the approved order page design, with the picked-up and cancelled states added.

## Updating on its own

The page checks `/order/{token}/status.json` every **10 seconds** while the tab is visible, and stops while it's hidden (P2). When the status changes, it fetches the page again and swaps in the new status, and a screen reader announces the new headline. Checking stops for good once the order is picked up or cancelled.

Local browser test, with the order page in one tab and staff pressing buttons on `/staff` in another:
- "Start preparing" showed on the customer page after **3.9 s**.
- "Mark ready" showed after **8.9 s**, within the 10-second check.
- Watching the network for 25 s: status checks at 10 s and 20 s, all 200, no other requests.

The endpoint sends only `{"status": ..., "updated_at": ...}`. More than one check a second in a session is refused with 429 (P7). A session is never started just for this check.

## Automated tests (`php tests/run.php`: 61 passed, 0 failed)

```
    new: Thanks, Mika! We've got your order.; preparing: Thanks, Mika! We're preparing your order.; ready: Your order is ready for pickup, Mika.; picked_up: Enjoy, Mika! Your order was picked up.; cancelled: This order was cancelled. Reason: An item ran out; status.json keys: status, updated_at
ok  ORDER PAGE shows the order and its current status, and updates on its own
    changed last character -> page 404, status.json 404; order number -> page 404, status.json 404; order id -> page 404, status.json 404; all zeros -> page 404, status.json 404; too short -> page 404, status.json 404
ok  the order link uses an unguessable token; a changed or guessed link shows nothing
    page: first name 'Mika' only; no surname, phone, café note or staff name; status.json: {"status":"preparing","updated_at":"..."}
ok  NO EXTRA PERSONAL DATA on the order page or in the status check
```

- The link uses a 64-character token (32 random bytes), different for every order. The order number, the database id, a changed character or a made-up token all give the "Page not found" page, which reveals nothing.
- The page shows the customer's first name, the items with their options, pickup time and status. It never shows the surname, phone number, the note for the café or staff names.
- After the 30-day removal of customer details (P4), the page still works, without a name.
- The page is sent with `Cache-Control: no-store, private`.

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261117-2038`)

Checked at about 8:39 PM Manila on the two real staging orders from "Build the staff order screen":

```
TTO-0001 page: HTTP/1.1 200 OK; Cache-Control: no-store, private; headline: Enjoy, Staging! Your order was picked up.; final: 1; steps: aria-label="All steps done: picked up"
TTO-0001 status.json: {"status":"picked_up","updated_at":"2026-11-17 20:27:56"}
TTO-0002 page: This order was cancelled.; Reason: Staging check order; Total (not charged)
TTO-0002 status.json: {"status":"cancelled","updated_at":"2026-11-17 20:28:00"}
changed last character -> page 404, status.json 404
order number -> page 404, status.json 404
order id -> page 404, status.json 404
all zeros -> page 404, status.json 404
personal data on TTO-0001 page: full name '(staff board)': 0; phone '0917 000': 0; café note: 0; first name shown: 1
```

Online ordering on staging was closed by then (last order 8:30 PM), so the live change from one status to the next was timed locally (above) rather than on staging.
