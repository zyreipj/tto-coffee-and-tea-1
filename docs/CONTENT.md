# Content: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

The text, images and files the project needs.

## Content and assets

- **[Confirmed / Approved]** Content and assets

> Menu and prices supplied in full: 25 items — 10 drinks (₱110–₱180), 3 coffee beans 250g (₱350–₱420), 4 tea bags x10 (₱180–₱210), 8 pastries (₱75–₱165), with descriptions. Logo supplied in two versions (horizontal emblem + wordmark; stacked badge), saved unchanged in the project folder client-supplied/2026-11-13-email04/. She has a product photo for every menu item (25, large files) and asked how to send them. STILL TO COME from her: exact address, opening hours, café phone for orders, Facebook link (she will send them with the photos).

- **[Confirmed / Approved]** Since then everything "still to come" arrived (information pack, 13 Nov 2026) and is approved in the signed site map:
  - 25 menu photos, one per item (Email 11 "Menu photos for the website"); hero photos agreed at the kickoff (Email 10). Inventory with sizes and status: `docs/ASSETS.md`.
  - Café details, **sample details for this demonstration project** and labelled "Sample" on the site: address Sample St., Brgy. Sample, Santa Rosa, Laguna; phone for orders (sample) 0000 000 0000; opening hours Monday to Sunday 7:00 AM to 9:00 PM, last online order 8:30 PM.
  - Extras: oat milk +₱30, extra shot +₱40.
  - Facebook: left out at the client's request.
- **[Confirmed / Approved]** Menu data in machine-readable form: `design/menu.json` (names, descriptions, prices, groups, hot/iced rules, extras, photo file per item, crop hint for the 8 pastry posters). This is the seed for the database.
- **[Confirmed / Approved]** Page text: `docs/CONTENT-DRAFTS.md` and the approved designs, approved by the client at the design review (13 Nov 2026). Includes the home and about text, the checkout privacy note, and the closed and paused messages.
- **[Confirmed / Approved]** Map: town level (Santa Rosa, Laguna) with an "Open in Maps" link; no exact pin for the sample address.
- **[Confirmed / Approved]** Photo originals stay unchanged in the project folder (`images/`, `client-supplied/`) and are kept out of git; only approved photos are used (`design/README.md`).
- **[Confirmed / Approved]** **P9. Web copies in the repository** (approved by the Owner as Project Lead, 13 Nov 2026). Commit web copies of the approved photos and logos into `public/assets/img/` (resized: hero 1400 px, menu 720 px, logos 480 px PNG; JPEG quality about 78; ASCII file names), about 3.4 MB in total, the same set already prepared for the design review. The originals (84 MB) stay out of git. Fonts (Fraunces, Source Sans 3, OFL) are committed as WOFF2 files under `public/assets/fonts/`.

## Who provides what

- **[Confirmed / Approved]** The client provided the menu, descriptions, prices, logo, photos and café details (sample). CONSTNTDEV wrote the home and about text and the system messages, approved by the client. Nothing else is needed from the client before the build.
- **[Confirmed / Approved]** Not included: writing new menu text or taking new photos.
