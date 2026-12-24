# Asset inventory (DineFlow Phase 0)

24 Dec 2026. Adds current web copies and brand findings to the approved [ASSETS.md](../ASSETS.md), which remains the per-file list of originals.

## Where assets are

| Location | Contents | In git |
|---|---|---|
| `images/` (84 MB) | Originals: 2 logos, 25 menu, 8 hero, 6 collage panels | No |
| `client-supplied/` (7.6 MB) | Copies as received by email | No |
| `public/assets/img/menu/` | 25 menu photos, plus 25 small copies in `thumb/` | Yes |
| `public/assets/img/hero/` | 4 approved scenes, 7 files including phone sizes | Yes |
| `public/assets/img/logo/` | Horizontal lockup, badge (3 files), favicon | Yes |
| `public/assets/img/share/` | Link-sharing image, 1200 x 630 | Yes |
| `public/assets/fonts/` | Fraunces and Source Sans 3, 6 files, OFL licence included | Yes |
| `public/uploads/menu/` | Photos uploaded by the owner | No |

**Risk:** the originals exist only in this folder as far as the repository shows. Keep a separate backup.

## Brand check

Checked by viewing all 25 menu photos, the hero and sharing images and both logos, and by searching tracked text.

| Check | Result |
|---|---|
| "Bean So Good" or "Bean & Bloom" in tracked code, pages, seed data | None. One log line mentions Bean & Bloom only to say none was visible |
| Legacy branding in photos | None seen |
| Mascot | Original black hat, mustache, mug, EST 2021. No salakot |
| Packaging in photos | T'TO branded; names match the menu |
| Palette | Brown, cream, gold and green tokens in `tto.css` |

## Menu coverage

All 25 products in the brief's section 2.1 are seeded, each with a photo and **the same price**. Two descriptions differ slightly: Chamomile Calm and Peppermint Breeze end "caffeine-free" where the brief says "caffeine-free herbal tea". The seed is the client-approved text, so it should stay unless you say otherwise.

### Item to photo

Added in Phase 3. Files are in `public/assets/img/menu/`, each with a small copy in `thumb/`. "Name printed" means the item name is painted into the photo, so renaming the item needs a new photo.

| Group | Item | File | Name printed |
|---|---|---|---|
| Drinks | Classic Spanish Latte | `classic-spanish-latte-with-cinnamon-foam.jpg` | No |
| Drinks | Brown Sugar Latte | `brown-sugar-iced-latte-cafe-close-up.jpg` | No |
| Drinks | Caramel Macchiato | `caramel-macchiato-cafe-delight.jpg` | No |
| Drinks | Café Americano | `steaming-americano-with-coffee-beans.jpg` | No |
| Drinks | Café Mocha | `decadent-chocolate-mocha-delight.jpg` | No |
| Drinks | Vanilla Cold Brew | `vanilla-cold-brew-with-creamy-swirls.jpg` | No |
| Drinks | Matcha Latte | `layered-iced-matcha-latte.jpg` | No |
| Drinks | Strawberry Matcha | `layered-strawberry-matcha-latte.jpg` | No |
| Drinks | Chocolate Cream Frappe | `decadent-chocolate-frappe-delight.jpg` | No |
| Drinks | Honey Citrus Tea | `honey-citrus-tea-cafe-still-life.jpg` | No |
| Coffee beans | House Blend | `tto-house-blend-coffee-display.jpg` | No |
| Coffee beans | Sunrise Arabica | `sunrise-arabica-coffee-bag-scene.jpg` | No |
| Coffee beans | Midnight Espresso | `midnight-espresso-cafe-packaging.jpg` | No |
| Tea | Breakfast Tea | `tto-breakfast-tea-morning-setting.jpg` | No |
| Tea | Chamomile Calm | `chamomile-calm-tea-box-in-sunlit-garden.jpg` | No |
| Tea | Japanese Green Tea | `japanese-green-tea-packaging-display.jpg` | No |
| Tea | Peppermint Breeze | `peppermint-breeze-tea-product-showcase.jpg` | No |
| Pastries | Butter Croissant | `warm-butter-croissant-cafe-scene.jpg` | Yes |
| Pastries | Chocolate Croissant | `chocolate-croissant-cafe-delight.jpg` | Yes |
| Pastries | Blueberry Cheesecake | `blueberry-cheesecake-cafe-delight.jpg` | Yes |
| Pastries | Classic Cinnamon Roll | `classic-cinnamon-roll-cafe-advertisement.jpg` | Yes |
| Pastries | Chocolate Chip Cookie | `tto-chocolate-chip-cookie-cafe-ad.jpg` | Yes |
| Pastries | Banana Walnut Bread | `banana-walnut-bread-cafe-poster.jpg` | Yes |
| Pastries | Almond Danish | `golden-almond-danish-cafe-poster.jpg` | Yes |
| Pastries | Red Velvet Cupcake | `tto-red-velvet-cupcake-delight.jpg` | Yes |

## Issues

| # | Finding | Suggested phase |
|---|---|---|
| A1 | `badge-760.jpg` has a black background, visible on the About page, and is really 480 px wide | 1 |
| A2 | No app icons. A PWA needs 192 and 512 px versions, including a maskable one; the 1162 x 1354 badge original can supply them | 1 |
| A3 | Pastry photos have the product name painted in. Pages crop to the food, but renaming an item would leave the old name in the photo | 3, if needed |
| A4 | One hero photo shows a red drink that isn't on the menu | Optional |
| A5 | An unused copy of the images sits in the live site's `images/` folder, used by the old design review copy | Leave until the Owner approves removal |

## Convention

Keep `public/assets/img/{menu,hero,logo,share}` and `public/uploads/menu`. The brief's `assets/` tree is optional where a convention exists, and moving files would break stored `photo_path` values.
