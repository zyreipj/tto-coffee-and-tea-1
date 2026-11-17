# Build the staff order screen: evidence (17 Nov 2026)

## Screenshots (local build, same code as staging)

- `tablet-1-board.jpg`: the order screen on a tablet (768 px). It has three columns: New, Being prepared and Ready for pickup. Each card shows:
  - the order number and pickup time;
  - the customer's name and phone (tap to call);
  - items with hot/iced, extras and item notes, and the order note;
  - the total to pay at pickup;
  - who moved the order last and when.
- `phone-1-just-in.jpg`: a new order that arrived while the screen was open, at 375 px. It has the "Just in" tag and the approved slide-in and glow.
- `phone-2-cancel-reason.jpg`: cancelling needs a reason. Staff pick one of three, or "Other" with the reason written in.
- `phone-3-sold-out.jpg`: the sold-out list on the same screen, in menu order, one switch per item. The pause switch sits above it.

The local clock was set to an open hour with `APP_FAKE_NOW` (local only).

## Timing of a new order appearing

The screen polls `/staff/orders.json` every 5 seconds while the tab is visible, and stops while it's hidden. A poll with no changes gets a tiny reply; the board is sent only when something changed.

- Local, in the browser: an order placed through checkout appeared on the open screen after **3.9 s**, with "Just in" and the spoken announcement "New order TTO-0005 for Jun, pickup 10:30 AM".
- Staging: an order placed through the real checkout was on the board at the next poll, about 2.9 s after it was placed. The poll itself took 768 ms.
- Worst case is about 5 seconds plus the request time.
- More than one poll a second from one session is refused with 429 and `Retry-After: 1` (P7). The script keeps its polls at least a second apart.

## Automated tests (`php tests/run.php`: 58 passed, 0 failed)

```
ok  each order on the board shows items, options, extras, note, pickup time, name and phone
    poll with no change -> changed:false; new order TTO-0001 -> in the next poll (21 ms on the server); worst case about 5 s after it's placed; 2 polls in 1 s -> 429
ok  NEW ORDERS APPEAR ON THEIR OWN: the board polls every 5 seconds and gets only what changed
    new->ready (skip) -> 409; new->preparing->ready->picked_up -> 200 each; picked_up->new -> 409; stale second screen -> 409; cancel without reason -> 409; cancel 'An item ran out' -> 303; history: 4 rows for TTO-0001, each change by staff #1 with time
ok  STATUS FLOW: new, preparing, ready, picked up, or cancelled with a reason; every change recorded with time and staff member
ok  staff can mark items sold out and pause ordering from the order screen
```

## Status history (local database, after the browser check)

Every change is in `order_status_history` with time and staff member. New orders have no staff member, because the customer created them.

```
TTO-0003 | new       | preparing | 2026-11-17 20:14:48 | Jun (example staff) | -
TTO-0001 | new       | preparing | 2026-11-17 20:14:51 | Jun (example staff) | -
TTO-0001 | preparing | ready     | 2026-11-17 20:14:53 | Jun (example staff) | -
TTO-0007 | -         | new       | 2026-11-17 20:17:36 | -                   | -
TTO-0007 | new       | cancelled | 2026-11-17 20:18:08 | Jun (example staff) | Duplicate order, test
```

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261117-2021`)

Run at about 8:22 PM Manila, while online ordering was open. Signed in as the example staff account; passwords were never printed.

```
board loaded: staff.js on page: True
poll, nothing new -> {"changed":false,"cursor":"683eb2ac20abf2582e3d"}
customer order (Caramel Macchiato iced + oat milk, Cinnamon Roll; pickup 2026-11-17 20:45) -> 303 /order/<token>
next poll -> changed: True; new order on the board: TTO-0001 status new pickup 8:45 PM (poll took 768 ms; order placed 2920 ms before the poll)
card shows: items True; note True; phone True; total True
  new -> preparing : {"ok":true,"message":"TTO-0001 is being prepared."} 200
  preparing -> ready : {"ok":true,"message":"TTO-0001 is ready for pickup."} 200
  ready -> picked_up : {"ok":true,"message":"TTO-0001 is picked up."} 200
  picked_up -> new : {"ok":false,"message":"That change isn't allowed. ..."} 409
second customer order -> 303
  cancel without a reason -> {"ok":false,"message":"Give a reason for cancelling TTO-0002."} 409
  cancel, reason 'other: Staging check order' -> {"ok":true,"message":"TTO-0002 is cancelled."} 200
board afterwards: test orders still listed: 0
polls less than a second apart -> 429
visitor GET /staff/orders.json -> 303 (sign in)
customer order page for order 1 -> 200
```

These are the first orders on staging, and both were placed through the real checkout:
- **TTO-0001** "Staging test (staff board)": picked up, ₱315.
- **TTO-0002** "Staging test (cancel)": cancelled with the reason "Staging check order".

They stay as clearly named test records. This also covers the end-to-end staging order that "Build pickup ordering" couldn't place at night.
