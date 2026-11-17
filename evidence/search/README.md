# Build the form and the search basics: evidence (17 Nov 2026)

## Scope: search basics only (Owner decision, 17 Nov 2026)

This task comes from the generic plan. Its **contact form** half isn't in the approved scope:
- The site map Mika signed on 13 Nov 2026 (`docs/SITE-MAP.md`) has no form. Page 6 "Contact and location" is address, map, opening hours, phone and Facebook, and customers reach the café by phone or through pickup ordering.
- **P6** (`docs/SECURITY.md`), `docs/ARCHITECTURE.md` and `docs/INTEGRATIONS.md`: this version sends **no email** and connects to no email service.

So, as the Owner decided, the form criteria are marked not applicable on the task:
- The form checks what's typed, on the server
- Submissions reach the client's email
- Spam protection in place
- The form checked in a browser

Adding a contact form would be a change request needing Mika's approval and an email service.

## What was built

- **A title and description on every page.** Each public page has its own title (at most 70 characters) and description (128 to 156 characters), all different. It also has a canonical URL and sharing tags: Open Graph title, description, URL and image, and a Twitter large-image card. Pages without their own text fall back to the café description.
- **Absolute URLs come from `APP_URL`** in the config, never from the visitor's Host header.
- **Private pages are never indexed, even on the live site:** the customer's order page, the not-found, "try again" and error pages, and all team screens. Every page is noindex outside production, as before.
- **Sitemap:** `/sitemap.xml` lists the five public pages (`/`, `/menu`, `/order`, `/about`, `/visit`). Order links and team screens are never listed.
- **Robots file:**
  - Live site: allows the public pages; disallows `/order/`, `/cart/`, `/team/`, `/staff` and `/admin/`; and points to the sitemap.
  - Staging: still `Disallow: /`, so staging isn't indexed before launch.
- **Sharing image:** `public/assets/img/share/tto-share.jpg` (copy here: `sharing-image.jpg`), 1200 × 630, 158 KB. It's the approved hero photo *Golden Light Coffee Shop* with the T'TO badge logo, clipped to its oval and set on an espresso-brown fade. No new text or artwork was added.

## Link preview

`link-preview-simulated.jpg` is a **simulated** preview card, drawn from the Open Graph tags that staging serves for `/menu`, with the real `og:image` loaded from staging. It isn't a social network's own preview: staging blocks crawlers (`Disallow: /` and noindex), so none has fetched it, and the staging address wasn't sent to a third-party preview service. A real preview check belongs to "Go live and check the live site", once the live address is indexable.

## Automated tests (`php tests/run.php`: 72 passed, 0 failed)

```
    /: "T'TO Coffee and Tea | Coffee, tea and pastries in Santa Rosa, Laguna" (144 chars); /menu: "Menu | T'TO Coffee and Tea" (156 chars); /order: "Order for pickup | T'TO Coffee and Tea" (137 chars); /about: "About | T'TO Coffee and Tea" (146 chars); /visit: "Visit us | T'TO Coffee and Tea" (128 chars); og:image 1200x630 /assets/img/share/tto-share.jpg
ok  EVERY PAGE HAS A TITLE AND DESCRIPTION, plus sharing tags with the right image
    noindex on the live site: /no-such-page, /team/login, /order/<64 characters> (and the customer's order page); every page is noindex outside production
ok  private pages are never indexed, even on the live site; staging is never indexed
    sitemap: https://www.tto-cafe.example/ https://www.tto-cafe.example/menu https://www.tto-cafe.example/order https://www.tto-cafe.example/about https://www.tto-cafe.example/visit; robots (live): Allow /, Disallow /order/ /cart/ /team/ /staff /admin/, Sitemap line; robots (staging): Disallow /
ok  SITEMAP AND ROBOTS FILE: public pages listed; order links and team screens kept out
```

The live-site checks run with `APP_ENV=production` and a test `APP_URL`. The foundation test for robots was updated to the new live-site rules.

## Browser

Local `/menu`: all the tags are present (description, canonical, `og:*`, `twitter:card`). The sharing image and `/sitemap.xml` load, and the console has no errors. The visible pages didn't change; their desktop and phone checks are in `evidence/pages/`.

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261117-2127`)

```
/      | title: T'TO Coffee and Tea | Coffee, tea and pastries in Santa Rosa, Laguna | og:url: https://tto-coffee-and-tea-1.dev.constntdev.com/      | og:image: .../assets/img/share/tto-share.jpg
/menu  | title: Menu | T'TO Coffee and Tea                                           | og:url: https://tto-coffee-and-tea-1.dev.constntdev.com/menu  | og:image: .../assets/img/share/tto-share.jpg
/order | title: Order for pickup | T'TO Coffee and Tea                               | og:url: https://tto-coffee-and-tea-1.dev.constntdev.com/order | og:image: .../assets/img/share/tto-share.jpg
/about | title: About | T'TO Coffee and Tea                                          | og:url: https://tto-coffee-and-tea-1.dev.constntdev.com/about | og:image: .../assets/img/share/tto-share.jpg
/visit | title: Visit us | T'TO Coffee and Tea                                       | og:url: https://tto-coffee-and-tea-1.dev.constntdev.com/visit | og:image: .../assets/img/share/tto-share.jpg
sharing image: 200 image/jpeg 161866 bytes
sitemap: 200 application/xml; five <loc> entries for /, /menu, /order, /about, /visit
robots (staging): User-agent: * Disallow: /
customer's order page: noindex
```
