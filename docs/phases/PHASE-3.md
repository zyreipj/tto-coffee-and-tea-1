# Phase 3: catalog and public website

Plan written 24 Dec 2026. **[Confirmed / Approved]** in full by the Owner on 24 Dec 2026, including the four decisions at the end.

## Objective

The café can manage its whole menu (groups, items, extras, sold out) without a developer, every item has its own page, and the website shows only what is on the menu now. Built locally on `dineflow` in two parts, each tested and committed on its own.

## Already done

| Phase 3 item in the master plan | Today |
|---|---|
| 25 demo items in four groups | Done. Seeded, prices match; not added again |
| Add, edit and hide items; price; photo upload | Done, with permission `menu.manage` |
| Past orders keep their own item names and prices | Done. Extras too |
| Hidden or sold-out items can't be ordered | Done, checked on the server when adding and when ordering |
| Home, About, Menu, Visit us, titles, descriptions, sitemap | Done |
| Photo review | Done in Phase 0: 25 photos, no old branding ([inventory](../audit/ASSET_INVENTORY.md)) |
| Photo folders | Done. The current folders stay; moving files would break stored paths |
| Privacy notice | Draft page exists; the wording waits for the Owner |

**Missing:** screens for groups and extras, item pages, a sold-out mark that ends by itself, a screen for café details, terms and order policy pages.

## Part A: managing the menu

- **Groups screen:** add, rename, edit the note and intro, reorder, hide and show. Hiding a group hides its items everywhere, including POS, and the server refuses orders for them.
- **Extras screen:** add, rename, change the price, reorder, hide and show. The item editor still chooses which items offer each extra.
- **Items:** move up or down within a group.
- **Nothing is deleted.** Groups, items and extras are hidden instead, so history stays intact.
- **Sold out today** ends by itself at midnight, Manila time. The site already tells customers "back tomorrow", but today someone has to switch it back. The mark stores its date and is checked when a page loads, so no scheduled job is needed. For longer, hide the item.
- **The sold-out checkbox leaves the item editor.** Otherwise, saving a form opened yesterday could mark the item again. The one-tap switches in the menu list and on the orders screen stay.
- **Home page picks** are remembered by item, not by name. Today, renaming a featured item drops it from the home page.
- **Photo warning:** eight pastry photos have the item name painted in, so renaming one of those items shows a reminder to replace its photo.
- **Activity records** are added for groups, extras, extra prices, hiding, renaming and sold out. Item creation and price changes are already recorded.
- The editor still says "Only the owner can change the menu". Managers can too, so the text is corrected.

## Part B: public website

- **Item page** at `/menu/{number}-{name}`, such as `/menu/4-cafe-americano`: larger photo, description, price, hot or iced, extras and Add to order. The number finds the item, so old links still work after a rename. Hidden items show "Page not found".
- The menu and home page link to it. Old `/order?item=` links lead there too. Items without options keep their one-tap Add.
- When an item is sold out or ordering is closed, the page still opens, says why, and has no Add button.
- **Café details screen:** address, phone, the "Sample" label and social links. These need database access today. Opening hours keep their own screen.
- **Social links** appear in the footer only when filled in. They start empty, because the client asked to leave Facebook out.
- **Terms** and **Order policy** pages, marked "Draft" like the privacy page. They state only how ordering works now (pickup only, pay at the counter, last order time). Cancellations and refunds say "not decided yet".
- The text about sizes and extras on the menu page comes from the group and its items, not from fixed code.
- Item pages have their own title and description and are in the sitemap. The site stays hidden from search engines, as decided earlier.

## Database

New, additive migrations, each with an undo script of the same name in `scripts/undo/`.

| Migration | Adds | Undo |
|---|---|---|
| `0013_extend_categories` | `categories.is_active` and `intro`; the current drinks text moves into `intro` | Hides the items of any hidden group first, so they don't reappear, then removes the columns |
| `0014_create_product_availability` | `product_availability`: item, branch, sold-out date. Items marked sold out at upgrade count as sold out that day | Sets the old `is_sold_out` mark to match today, then removes the table |
| `0015_add_cafe_details` | Permission `cafe.manage`, empty social link settings, home page picks by item | Removes those rows |

`products.is_sold_out` stays and is updated with the new table, so the earlier code still runs. If the earlier code runs without the undo scripts, hidden groups show again and sold-out marks need switching back by hand.

| Master plan name | Here |
|---|---|
| `product_images` | One photo per item, as today |
| `product_variants` | Hot, iced and blended on `products`, as today |
| `modifiers`, `product_modifier_groups` | Existing `extras`, `product_extras` |
| `modifier_groups` | Not built (decision 3) |
| `product_availability` | New, by branch |

Items, prices, groups and extras are shared by all branches. Only sold out is per branch. There are still no branch screens.

## Main files

- **Database:** `public/migrations/0013`–`0015`, `scripts/undo/0013`–`0015`.
- **Code:** `routes.php`, `Menu/Menu.php`, `Menu/MenuController.php`, new `Menu/Categories`, `Menu/Extras` and `Menu/Availability`, `Order/Cart.php`, `Order/OrderController.php`, `Staff/Board.php`, `Staff/StaffController.php`, `Ops/OpsController.php`, `Cafe/CafeController.php`, `Cafe/Details.php`, `Pages/PagesController.php`.
- **Views:** the menu editor, menu, home, order, POS, orders screen, add button and footer; new groups, extras, café details, item, terms and order policy views.
- **Tests:** new `CatalogTest.php`; updates to the menu, order, pages, search, staff and access tests.
- **Documents:** the item-to-photo list is added to `ASSET_INVENTORY.md`.

## How it is checked

- Every new route against all four roles and a visitor, allowed and refused.
- A hidden group, item or extra disappears from the menu, home page, item page, sitemap and POS, and can't be ordered, even from a cart filled earlier.
- Sold out today is orderable again after midnight in Manila, and an old editor form can't bring the mark back.
- Renaming or repricing groups, items and extras leaves past orders unchanged.
- Each listed change writes one activity record.
- All 25 seeded items still match the approved names, prices and photos. Every photo opens and has its small copy.
- Upgrade from today's database, undo, and upgrade again.
- The full suite, plus browser checks at 390, 768 and 1280 px and by keyboard.

## Not in this phase

- Changes to the cart, checkout and order statuses, including a notice when a price changes (Phase 4).
- Selling on the POS (Phase 5), item status in the kitchen (Phase 6), the activity search screen (Phase 9).
- Several photos per item, stock counts, delivery, branch screens, choosing home page items on a screen.
- Any hosting change. The live case-study site stays as it is.

## Decisions (all approved as proposed)

1. **Sold out today.** Proposal: it ends at midnight, Manila time. The alternative is to keep it until someone switches it back, and change the "back tomorrow" text.
2. **Who edits café details** (address, phone, social links). Proposal: Owner only. The alternative is Owner and Manager, like opening hours.
3. **Sizes and choice groups.** Proposal: keep one size, as the client confirmed, and a simple list of extras. Sizes or "choose one" options, such as sugar level, can be added later if the café wants them.
4. **Terms and order policy.** Proposal: add both now as marked drafts. The alternative is to wait for the final wording.

## Open questions

These don't block the phase. Nothing is invented; the website leaves them out or labels them as sample or draft.

- Allergens and dietary information. Item pages make no allergen statement until the café supplies one.
- Final street address, map pin, phone, contact email and social links.
- Final opening hours and holiday hours. The current hours are samples.
- Cancellation and refund policy, and the final privacy and terms wording.
- Whether dine-in or delivery will be offered. The site says pickup only.

## Result, 25 Dec 2026

Built and committed on `dineflow`. **[Pending Decision]** Waiting for the Owner's approval of the result.

- Full suite: 118 passed, 0 failed, 0 skipped (107 before, 11 new). It covers every protected route against all four roles.
- Upgrade, undo and upgrade again: tested, including items sold out today and yesterday, and a hidden group.
- Browser, local: item pages, groups, extras, menu editor, café details and order policy. No sideways page scrolling on the pages measured at 390 and 768 px. A drink was chosen and added using only the keyboard.
- The local database `tto_local` is upgraded.

### Choices made while building

- **Records** show which café details changed, not the new phone number or address.
- **Social links** must be https links to facebook.com, instagram.com or tiktok.com.
- **Menu text about extras** now reads "Extras for some items: ..." because it's worked out from the items. It used to say "for coffee and matcha drinks".
- **Turning off the "Sample" label** also removes "Café details shown are samples" from the footer. The opening hours are still samples.
- The new tests are in `TeamCatalogTest.php` and `VisitorSiteTest.php`, not `CatalogTest.php`, so they load after the helpers they use.

### Not checked

- A real phone or tablet, a screen reader, and Hostinger.

### Noticed, not changed

- At 768 px wide, "Visit us" in the top menu wraps onto two lines. This was there before Phase 3.
