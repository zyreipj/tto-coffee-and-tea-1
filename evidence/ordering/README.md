# Build pickup ordering: evidence (17 Nov 2026)

## Screenshots (local build at 375 px, same code as staging)

The local clock was set with `APP_FAKE_NOW` so ordering was open. That setting only works locally; a test proves staging and production ignore it.

- `phone-1-options.jpg`: choosing options for a drink. Hot or iced, extras with prices, a note, quantity, and the Add button showing the price.
- `phone-2-summary-checkout.jpg`: the summary with server-calculated totals, then checkout (name, mobile number, pickup time, note).
- `phone-3-order-page.jpg`: after sending, the order number and the private order page.

## Automated tests (`php tests/run.php`: 50 passed, 0 failed)

```
ok  pickup times: 15-minute steps from now + 15 min, until closing; none outside ordering hours
ok  phone numbers: Philippine mobiles accepted in common formats, others refused
    Caramel Macchiato iced + oat milk ×2 = ₱390; Spanish Latte hot + oat milk + extra shot = ₱215; Cinnamon Roll = ₱120; Cold Brew (iced only) = ₱160; total ₱885
ok  CART TOTALS with hot/iced and extras are calculated on the server from the approved prices
ok  choices the menu does not allow are refused (hot cold brew, extras on pastries, hidden items)
    add sold-out Blueberry Cheesecake -> 422; checkout with Almond Danish sold out after adding -> 422, no order
ok  SOLD-OUT items cannot be added, and an item sold out after adding blocks checkout
    posted price=1 unit_price=1 total=1 -> stored total ₱195 (₱165 + oat milk ₱30)
ok  a TAMPERED price from the browser is ignored: the order uses the database prices
    two POST /order with one form -> both 303 to the same /order/<token>; orders +1
ok  a DOUBLE SUBMIT creates only one order and both land on the same order page
    order TTO-0001 -> /order/<64-character token>; changed token -> 404; /order/TTO-0001 -> 404
ok  the customer gets an ORDER NUMBER and a private link to the order page; a guessed link is refused
ok  checkout validation: name, phone and pickup time; nothing ordered until fixed
ok  ordering closed: no pickup times and no checkout form outside ordering hours
ok  order rate limit: a 6th order from one address within 10 minutes waits
ok  menu Add buttons: options items open the order page, simple items post to the cart
ok  the local test clock (APP_FAKE_NOW) is ignored on staging and production
```

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261116-2337`)

Migration 0005 (orders) was applied with the setup page on 17 Nov 2026. Scripted checks at about 12:05 AM Manila, when online ordering is closed (passwords never printed):

```
menu Add buttons found: 25
add Caramel Macchiato iced + oat milk x2, posted price=1 unit_price=1 total=1 -> ok; summary "Iced, oat milk", total ₱390
add Classic Cinnamon Roll -> {"ok":true,"count":1,"total":120}
add Vanilla Cold Brew HOT -> {"ok":false,"error":"Choose Iced for Vanilla Cold Brew."}
/order: closed message shown: True; checkout form shown: False
POST /order while closed -> 422 (no order)
owner marks Almond Danish sold out; add Almond Danish -> {"ok":false,"error":"Almond Danish is sold out today."}; owner sets it back; available again: True
order page for a made-up link -> 404
```

No order was placed on staging, because ordering was closed at the time of the run. Placing and double-submitting real orders is covered by the tests above, against the same code and a MariaDB 11.8 database.
