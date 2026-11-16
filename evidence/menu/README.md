# Build the menu data and the owner's menu editor: evidence (16 Nov 2026)

## Screenshots (local build, same code as staging)

- `menu-editor-owner.jpg`: the owner's menu editor. All items, each with an Available/Sold out switch and Edit; the edit panel for Caramel Macchiato.
- `public-menu-from-database.jpg`: the public menu at `/menu`, read from the database.

## Seed check: 25 items with the approved prices

Automated test (`php tests/run.php`, 37 passed). It compares every database row with `design/menu.json` (Email 04 and the information pack): name, description, price, group, hot/iced/blended, extras and photo file.

```
Classic Spanish Latte ₱145; Brown Sugar Latte ₱155; Caramel Macchiato ₱165; Café Americano ₱110; Café Mocha ₱155;
Vanilla Cold Brew ₱160; Matcha Latte ₱165; Strawberry Matcha ₱180; Chocolate Cream Frappe ₱175; Honey Citrus Tea ₱135;
House Blend ₱350; Sunrise Arabica ₱420; Midnight Espresso ₱390; Breakfast Tea ₱180; Chamomile Calm ₱195;
Japanese Green Tea ₱210; Peppermint Breeze ₱190; Butter Croissant ₱95; Chocolate Croissant ₱125; Blueberry Cheesecake ₱165;
Classic Cinnamon Roll ₱120; Chocolate Chip Cookie ₱75; Banana Walnut Bread ₱95; Almond Danish ₱135; Red Velvet Cupcake ₱110
ok  SEED CHECK: all 25 items have the exact approved names, descriptions, prices, groups and options
ok  cold brew is iced only and the frappe is blended only      (Vanilla Cold Brew: "Iced only"; Chocolate Cream Frappe: "Blended")
```

Extras: Oat milk ₱30, Extra shot ₱40.

## Rejected non-image upload

```
refused: PHP renamed .jpg, text renamed .png, broken JPEG; accepted: 2400×1600 PNG -> 900×600 JPEG at uploads/menu/<random>.jpg
ok  ONLY IMAGE FILES can be uploaded, and they are resized
```

## Only the owner can change the menu

```
staff POST /admin/menu/1 -> 403; POST /admin/menu -> 403; POST sold-out -> 403; GET /admin/menu -> 403; visitor POST -> 303 (to sign in)
ok  ONLY THE OWNER can add, edit, hide or change prices: staff and visitors are refused
```

## Public menu reads from the database

```
ok  the public menu reads from the database: a change in the database shows on the page
    (renaming an item in the database changed the page, hidden items disappear, sold out shows,
     and the page template contains no menu names or prices)
```

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261116-2312`)

Migrations 0003 and 0004 were applied with the setup page. Scripted checks on 16 Nov 2026 (passwords never printed):

```
public /menu: items=25; Classic Spanish Latte ₱145 shown; extras line shown; first photo 200 image/jpeg
staff POST /admin/menu/1 -> 403; POST /admin/menu -> 403; POST /admin/menu/1/sold-out -> 403; GET /admin/menu -> 403
owner GET /admin/menu: rows=25
fake .jpg (PHP inside) -> 422, "Only photos can be uploaded" shown
real 2400x1600 PNG -> 303 (saved); stored photo uploads/menu/<random>.jpg -> 200 image/jpeg, 900x600
test item shown on the public menu: False (created hidden); uploads folder listing: 403
```

A hidden item named "Upload test (hidden)" (#26) stays on staging from this check. It doesn't appear on the public menu.
