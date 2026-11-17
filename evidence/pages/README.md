# Build the pages: evidence (17 Nov 2026)

## Every approved page

| Approved design | Page | Built by |
|---|---|---|
| Home (`index`) | `/` | this task: full page (the hero came with the foundation) |
| About | `/about` | this task |
| Visit us (`contact`) | `/visit` | this task |
| Menu | `/menu` | Build the menu data and the owner's menu editor |
| Order for pickup, Ordering closed or paused | `/order` | Build pickup ordering; Build opening hours and the pause-ordering switch |
| Order page | `/order/{token}` | Build the customer order status page |
| Page not found | any unknown address | Build the foundation |
| Team screens (sign in, orders, menu editor, opening hours, daily summary, team) | `/team/login`, `/staff`, `/admin/...` | the accounts and ordering tasks |

All the header and footer links now lead to real pages. Until this task, About and Visit us showed "Page not found".

## Screenshots (local build, same code as staging)

- `desktop-home.jpg`, `desktop-about.jpg`, `desktop-visit.jpg`: full pages at 1280 px, taken with the local clock set to an open hour.
- `phone-home.jpg`, `phone-visit.jpg`: 375 px.

## Content matches what the client supplied

- **Home and About:** the text written by CONSTNTDEV and approved by Mika at the design review (13 Nov 2026), word for word from the approved designs.
- **Featured items on Home:** Today's favourites and Take T'TO home are the items chosen in the approved design. Their names, descriptions, prices and photos come from the menu database (the seed of the client's menu). A test checks each against `design/menu.json`, and a price change in the menu editor shows on Home.
- **Café details:** the agreed sample details. The address and phone come from `settings` and are labelled "Sample address" / "Sample". The Facebook link is left out at the client's request.
- **Hours:** Home ("7 AM to 9 PM, Open daily"), Visit us (grouped table plus last online order) and the footer read the owner's opening hours. A test changes them (Sunday closed, Saturday until 10 PM), and all three pages follow.
- **Map:** town level (Santa Rosa, Laguna) with an "Open in Maps" link and no exact pin for the sample address, as approved in CONTENT.md and the design. There's no embedded map, so no third-party frame or tracking.

The design's inline styles were turned into CSS classes, because the site's security policy allows no inline styles.

## Automated tests (`php tests/run.php`: 69 passed, 0 failed)

```
    / 200; /menu 200; /about 200; /visit 200; /order 200; /no-such-page 404; links on the home page all 200: / /menu /about /visit /order
ok  EVERY APPROVED PAGE is built and reachable from the navigation
    home: 9 featured items with the client's names, descriptions and prices; about and visit text as approved; sample address and phone labelled; hours 'Monday to Sunday 7:00 AM to 9:00 PM', last online order 8:30 PM; after the owner closes Sunday and extends Saturday: 'Monday to Friday / Saturday 7:00 AM to 10:00 PM / Sunday Closed'
ok  CONTENT MATCHES what the client supplied: menu items, prices, café details and hours come from the data
    checked /, /menu, /about, /visit, /order, an item's options page and the 404 page: no lorem ipsum, TODO, TBD, placeholder, coming soon or design-example text. The agreed 'Sample' labels on the café details stay.
ok  NO PLACEHOLDER TEXT on any public page
ok  the Add buttons on the home page work like the menu (options, direct add, sold out, closed)
```

Each page is also checked for: one main heading, no inline styles, and CSRF on every form.

## Browser check: desktop and phone, console

Local, at 1280 px and 375 px, for `/`, `/about`, `/visit`, `/menu` and `/order`:
- no horizontal scroll;
- no broken images (every image loaded after scrolling to the bottom);
- no failed requests;
- **console: no errors** (fresh tab, read after visiting every page).

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261117-2108`)

Checked at about 9:09 PM Manila, after online ordering had closed for the day:

```
/ -> 200 | h1: Your neighbourhood café. | inline styles: 0
/menu -> 200 | h1: Our menu | inline styles: 0
/about -> 200 | h1: Meet T'TO | inline styles: 0
/visit -> 200 | h1: Find T'TO | inline styles: 0
/order -> 200 | h1: Your order | inline styles: 0
/no-such-page -> 404 | h1: We couldn't find that page | inline styles: 0
home facts: 7 AM to 9 PM Open daily; 15 minutes Earliest pickup; Cash or GCash Pay at the counter
home items: Classic Spanish Latte, Caramel Macchiato, Strawberry Matcha, Classic Cinnamon Roll, Matcha Latte, House Blend, Sunrise Arabica, Midnight Espresso, Breakfast Tea
home prices: ₱145 ₱165 ₱180 ₱120 ₱165 ₱350 ₱420 ₱390 ₱180
home Add buttons turned off (ordering closed after 8:30 PM): 9
home hello: Sample St., Brgy. Sample, Santa Rosa, Laguna; Open daily, 7:00 AM to 9:00 PM. Last online order 8:30 PM.
visit hours: Monday to Sunday 7:00 AM to 9:00 PM; Last online order 8:30 PM
visit map link: https://www.google.com/maps/search/?api=1&query=Santa+Rosa+Laguna
footer: Daily, 7:00 AM to 9:00 PM
images on home and about: 15, all 200
```
