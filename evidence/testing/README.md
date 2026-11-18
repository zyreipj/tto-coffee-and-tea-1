# Test the site: report (18 Nov 2026)

Tested release: **staging-20261118-1330** (commit `1fc01f6`), recorded on ConstntDev's Staging tab as "Build complete, ready for testing". Test run 1 on the Testing tab was completed against it.

## Found and fixed during testing

| Found | How | Fix (commit) |
|---|---|---|
| Pages downloaded full-size images for small slots: the 402 KB badge PNG as the tab icon and a 40 px badge; 720 px menu photos in 88 px thumbnails; a 1400 px hero in a 460 px slot | Lighthouse | Smaller copies of the same approved images: 320 px menu thumbnails (also made for owner uploads), a 920 px hero with `srcset`, 800 px section photos, a 64 px favicon, 96 px and 760 px badge copies (`ebf3d7e`) |
| Footer column titles were `<h4>` straight after `<h2>` (heading levels skipped) | Lighthouse accessibility (axe) | Footer titles are `<h2>` with the same look (`ebf3d7e`) |
| Time and date pickers (opening hours, daily summary) showed no focus outline when tabbed into | Keyboard sweep in Chrome | Outline on `:focus` and `:focus-within`, because browsers don't apply `:focus-visible` to these pickers (`87f930c`) |
| After a refused checkout, the error messages were a long scroll below the top of the page on phones | Real checkout on staging at 375 px | The page scrolls to and focuses the first field with an error (or the order-level notice), after load so the browser's scroll restoration can't undo it (`87f930c`, `1fc01f6`) |

## 1. Every link works, and forms are tested from start to finish

- **Link crawl of staging, on the tested release:** 14 pages (public, plus the team screens signed in as the owner), with **159 distinct links, images, scripts and stylesheets: all 200**. The not-found page correctly returns 404.
- **A real order on staging, in a real browser at 375 px, with real clicks:**
  - Menu: Caramel Macchiato, opened its options, chose Iced and oat milk; the button showed "Add to order, ₱195". Added.
  - Menu: Butter Croissant added without leaving the page (the button showed "Added", the count went to 2 and the order bar appeared).
  - Checkout with no name and the number "12345": refused (422). Both messages appeared next to their fields, linked for screen readers; the cart and the typed number were kept (`phone-2-checkout-errors.jpg`).
  - Checkout completed: **TTO-0003**, ₱290, pickup 1:15 PM. The order page showed "Thanks, Test! We've got your order."
  - Staff moved it new → being prepared → ready → picked up. The customer page followed on its own **1.3 s, 1.3 s and 4.4 s** after each staff action, then stopped checking (`phone-3-order-ready.jpg`).
- **The other forms,** each covered end to end by the automated tests (76 pass) and earlier staging runs:
  - sign-in, with its error message and rate limit;
  - the menu editor, including photo upload;
  - opening hours, with invalid hours refused;
  - pause and resume;
  - sold out;
  - staff status changes and cancelling with a reason;
  - team accounts;
  - the daily summary date.

## 2. Earlier acceptance criteria rechecked

All 11 completed build and review tasks were rechecked against their criteria: the 76 automated tests, plus a read-only staging recheck on the tested release:

```
menu: 25 items on staging; approved items with a different or missing price: 0
menu: cold brew 'Iced only' chip: True; frappe 'Blended': True
staff on owner pages: /admin/menu 403; /admin/hours 403; /admin/summary 403; /admin/team 403
staff POST /admin/menu/1 (price change) -> 403 ; /admin/hours -> 403
visitor on /staff and /admin/menu: 303 / 303 (redirect to sign in)
cookie: tto_session=<id>; path=/; secure; HttpOnly; SameSite=Lax
POST forms on public and staff pages: 47; with a CSRF field: 47
POST without CSRF -> 403
headers: CSP True; HSTS True; nosniff True; frame DENY True; no X-Powered-By True
http -> 301 https://tto-coffee-and-tea-1.dev.constntdev.com/menu
pages: / 200; /menu 200; /order 200; /about 200; /visit 200; /sitemap.xml 200; /robots.txt 200; /no-such-page 404
home: title, description and og:image present
```

| Task | Criteria rechecked |
|---|---|
| Build the foundation | Runs locally and on staging; header, footer and navigation at every size; design tokens (approved `tto.css` unchanged); browser check with no console errors |
| Accounts and permissions | Owner and staff sign in, customers need no account; staff refused owner actions on the server; hashed passwords and secure cookies; CSRF on every form; wrong passwords slowed down |
| Menu data and editor | 25 items with the approved names and prices; hot/iced/blended rules; owner-only edits; images only, resized; menu read from the database |
| Pickup ordering | Options, extras, note and pickup time; server totals; sold out and hidden refused; one order per double submit; order number and link; works on a phone (real order TTO-0003) |
| Opening hours and pause | Owner hours per day; refused outside hours (server); pause and resume; menu visible with a reopening message; Manila time |
| Staff order screen | New orders appear on their own; full order details; status flow and cancel with a reason; history with time and staff member; sold out and pause on the screen |
| Customer order status page | Updates on its own (1.3–4.4 s today); unguessable link; no extra personal data |
| Daily summary | Count, sales, cancelled and top items; totals match stored orders; Manila day; owner only |
| Build the pages | Every approved page; client content; no placeholder text; desktop and phone with no console errors |
| Search basics | Titles and descriptions; sitemap and robots; sharing image |
| Security review | Server-side checks, no secrets, HTTPS and headers, dependencies |

## 3. No sideways scrolling on phones, tested in at least two browsers

**Google Chrome 157** and **Microsoft Edge 157** were driven over the DevTools protocol. Each opened 14 pages (public, the order options, the order page, not-found, sign-in and all five team screens) at **375 px (phone), 768 px (tablet) and 1280 px (desktop)**:

```
chrome: 42 page x size checks (14 pages at 375, 768 and 1280 px): no sideways scroll, no broken images
edge:   42 page x size checks (14 pages at 375, 768 and 1280 px): no sideways scroll, no broken images
```

Also checked in the built-in browser on staging at 375 px during the real order: no sideways scroll on the menu, the order page or the order status page.

Headless browsers get Hostinger's CDN bot check ("Checking your browser…") on staging, so these runs used the local build, which is the same code as the release. The built-in browser passes the CDN check and was used on staging.

Phone screenshots: `edge-phone-home.jpg`, `edge-phone-order-item-3.jpg`, `edge-phone-staff.jpg`, `chrome-phone-menu.jpg`, `chrome-phone-admin-menu.jpg`, `phone-1-menu-added.jpg`.

## 4. Accessibility: automated check and keyboard

- **Automated (Lighthouse 12.8.2, axe-core rules):** **100** on all 12 pages it can audit. Before the fixes, 4 pages scored 98 for heading order; that's fixed. Lighthouse won't audit a 404 page; the not-found page was checked by keyboard instead. See `lighthouse-summary.txt`.
- **Keyboard (Chrome and Edge):** each of the 14 pages was swept at desktop and phone widths by pressing Tab up to 60 times and recording each focus stop:

```
chrome: 28 sweeps; first stop is the skip link on 28/28; every stop shows a visible focus indicator
edge:   28 sweeps; first stop is the skip link on 28/28; every stop shows a visible focus indicator
```

The first sweep found the time and date pickers without a visible focus outline; this is fixed (above). The controls are native links, buttons, radios, checkboxes, selects and `<details>`, so they work with Enter, Space and the arrow keys.
- **Contrast:** the approved design's computed ratios are all AA (DESIGN.md), and Lighthouse's colour-contrast audit passes on every page.

## 5. Pages load quickly on mobile

**Lighthouse, mobile (simulated slow 4G, 4× slower CPU), on the local build:**

```
home 80 | menu 93 | order 98 | about 92 | visit 98 | order page 97 | sign in 99 | staff 96 | admin menu 90 | hours 99 | summary 98 | team 99
```

Before the image fixes: home 73, menu 74, about 75, admin menu 73. Page weight halved (home 1.78 MB → 0.91 MB, menu 2.6 MB → 0.8 MB). No layout shift on any page (CLS 0).

The local server has no compression or caching. Staging serves files with Brotli and a 7-day cache, so real phones download less than these runs.

Home's score (80) is held back by the approved hero entrance animation: the intro text waits for the approved `tto.js` before it fades in. It was left as designed.

**Staging, real browser:** the server answers in 75–220 ms, and Home, Menu, About and Order finish loading in 127–509 ms. Paint timings in the background pane weren't reliable, so they aren't used.

## Notes for launch

- Hostinger's CDN shows automated browsers a bot check on staging. Check that it doesn't block PageSpeed Insights, search engines or link previews on the live domain.
- Hostinger re-encodes uploaded JPEGs: staging's copies are about 1.4 KB larger than the repository's, but intact (decoded at the right size).
- Three named test orders are on staging: TTO-0001 and TTO-0003 (picked up) and TTO-0002 (cancelled). They'll show in the staging daily summary for 17 and 18 Nov.
