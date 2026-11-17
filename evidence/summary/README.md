# Build the daily orders and sales summary: evidence (17 Nov 2026)

## Screenshots (local build, real local orders from 17 Nov)

- `phone-1-figures.jpg`: the owner's Daily summary at 375 px: the day picker, Sales (picked up) ₱855, Orders 4, Average order ₱285, Cancelled 2.
- `desktop-1-summary.jpg`: the same day at 1280 px. It follows the approved design: four figures, the top items with bars, and the cancelled orders with their reasons.

Cross-check against the local database for 17 Nov:
- Picked up: TTO-0002 ₱315, TTO-0003 ₱240 and TTO-0005 ₱300, total **₱855**, matching the page.
- TTO-0004 is still being prepared, so it isn't in sales.
- TTO-0006 and TTO-0007 are cancelled.
- TTO-0001 was placed on 16 Nov, so it isn't counted on the 17th.

## Automated tests with sample orders (`php tests/run.php`: 65 passed, 0 failed)

```
    1 Dec sample: 3 picked up (₱510 + ₱335 + ₱95) = ₱940 sales, average ₱313; 4 orders (not counting 1 cancelled ₱165); 1 still open (₱110) not in sales; top: Butter Croissant 3 (₱285), Caramel Macchiato 2 (₱390), Classic Spanish Latte 1 (₱145), Classic Cinnamon Roll 1 (₱120); 30 Nov: ₱475
ok  TOTALS MATCH THE STORED ORDERS: order count, sales, average, cancelled and top items for a sample day
    11:59:59 PM 30 Nov -> 30 Nov; 12:00:00 AM, 7:30 AM and 11:59:59 PM 1 Dec -> 1 Dec (3); 12:00:00 AM 2 Dec -> 2 Dec; 'today' at 17:00 UTC = 2 Dec
ok  the summary uses the MANILA DAY: midnight to midnight in Asia/Manila
    staff GET /admin/summary -> 403; visitor -> 303 (sign in); owner -> 200
ok  ONLY THE OWNER can see the daily summary
    after a staff sign-in: picked up 31 days ago -> name/phone 'Removed', notes cleared; cancelled 31 days ago -> removed; picked up 29 days ago and still-open orders -> kept; summary unchanged
ok  P4: customer name, phone and notes are removed 30 days after pickup or cancellation, when a team member signs in
```

The sample-day test also checks:
- Sales equal a direct `SUM(total)` of the stored picked-up orders.
- The cancelled Matcha and the still-open Americano don't appear in the top items.
- The page shows the same figures, with no inline styles (bar widths are CSS classes).
- A future or impossible date shows today with a message.

How the figures are defined (shown on the page):
- **Sales:** picked-up orders.
- **Orders:** placed that day, not counting cancelled ones.
- **Average order:** sales divided by picked-up orders.
- **Still open:** shown separately; not in sales until picked up.
- **Cancelled:** listed with their reasons.

It's an order summary, not an accounting record.

## P4: removing customer details (approved package detail, DATABASE.md)

This is part of the approved package but wasn't built by an earlier task, so it's done here:
- When any team member signs in, orders picked up or cancelled more than 30 days ago have the customer name and phone set to "Removed", and the order note and item notes cleared.
- Order numbers, items and totals stay, so the daily summary doesn't change.
- A failure in the cleanup is logged and never blocks signing in.

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261117-2051`)

Run at about 8:52 PM Manila; passwords were never printed. Staging has only the two real test orders from the staff order screen task.

```
owner sign in -> 303
owner GET /admin/summary?day=2026-11-17 -> heading: Today, Tuesday 17 November 2026
  figures: Sales (picked up) ₱315; Orders 1; Average order ₱315; Cancelled 1
  note: 1 picked up. Orders doesn't include cancelled ones. Average order is sales divided by picked-up orders.
  top items: Caramel Macchiato x1; Classic Cinnamon Roll x1
  cancelled: TTO-0002 (Staging check order)
  inline styles: False
owner previous day 2026-11-16 -> Sales (picked up) ₱0; Orders 0; Average order ₱0; Cancelled 0
owner future day -> falls back to today: True
staff sign in -> 303
staff GET /admin/summary -> 403; Daily summary tab for staff: False
visitor GET /admin/summary -> 303
```

These match the stored staging orders: TTO-0001 was picked up for ₱315, and TTO-0002 was cancelled with the reason "Staging check order".
