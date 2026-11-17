# Build opening hours and the pause-ordering switch: evidence (17 Nov 2026)

## Screenshots (local build, same code as staging)

- `phone-1-staff-paused.jpg`: the staff Orders screen at 375 px after pressing the switch. Online orders are paused, with what customers see.
- `phone-2-menu-paused.jpg`: the public menu while paused. It shows the approved paused message, and the menu stays visible with its Add buttons turned off.
- `phone-3-owner-hours.jpg`: the owner's Opening hours page at 375 px. Each day has an Open switch and opening and closing times. On desktop it's the approved table layout.
- `phone-4-order-closed-sunday.jpg`: the order page on a Sunday after the owner closed Sundays: "Online ordering is closed right now. We open again tomorrow at 7:00 AM. You can still browse the menu."

The local clock was set with `APP_FAKE_NOW`, which only works locally; a test proves staging and production ignore it. The hours were restored after the screenshots.

## Automated tests (`php tests/run.php`: 54 passed, 0 failed)

```
    owner saved Mon 10:00-14:00 and Sunday closed -> 303; Tue closing 06:00 -> 422; staff GET/POST /admin/hours -> 403/403; visitor POST -> 303
ok  OWNER can set opening hours for each day; staff and visitors cannot
    Mon 9:30 AM (opens 10) add -> 422, POST /order -> 422; 1:40 PM (closes 2) -> 422; Sunday (closed) -> 422; Mon 10:05 AM -> 303, pickup 10:30 AM to 2:00 PM
ok  ORDERS ARE REFUSED OUTSIDE OPENING HOURS, checked on the server
    staff POST /staff/ordering paused=1 -> 303; add -> 422; POST /order -> 422 (no order); visitor resume -> 303 (still paused); staff resumes; POST /order -> 303
ok  STAFF can pause and resume ordering with one switch; checkout is refused while paused
    00:30 UTC = 8:30 AM Manila: open, first pickup 8:45 AM; 22:59 UTC = 6:59 AM Manila: closed; 12:31 UTC = 8:31 PM Manila: online orders stopped
ok  TIMES USE THE MANILA TIME ZONE, whatever time zone the clock is given in
ok  ordering closed: no pickup times and no checkout form outside ordering hours
```

## Staging (https://tto-coffee-and-tea-1.dev.constntdev.com, tag `staging-20261117-0027`)

Migration 0006 (opening hours) was applied with the setup page on 17 Nov 2026. Scripted checks ran at about 7:50 PM Manila (passwords never printed). To show each state, the owner briefly changed today's hours on the hours page, then restored the sample hours.

```
owner GET /admin/hours: day rows = 7; values 07:00/21:00 shown
bad hours (Tuesday closes 06:00) -> 422 with "Tuesday closes before it opens"
staff GET /admin/hours -> 403

Owner closes today (Tuesday):
CLOSED: chip 'Closed, opens 7:00 AM'; menu notice 'Online ordering is closed right now. We open again tomorrow at 7:00 AM. You can still browse the menu.'; Add buttons off: 25/25
  add Butter Croissant -> {"ok":false,"error":"Online ordering is closed right now. ..."}
  POST /order with the form from before closing (valid slot 8:15 PM) -> 422; no checkout form
Owner restores the sample hours: chip 'Open until 9:00 PM'

Staff pause switch:
staff switch before: aria-checked=true; staff POST /staff/ordering paused=1 -> 303
PAUSED: chip 'Ordering paused'; menu notice 'We're busy right now and have paused online orders for a few minutes. Please check back shortly.'
  /order checkout form: False; POST /order (forged form) -> 422; add -> refused with the paused message
visitor POST /staff/ordering paused=0 -> 403; still paused
staff POST /staff/ordering paused=0 -> 303; RESUMED: chip 'Open until 11:59 PM'; checkout form shown

AFTER: chip 'Open until 9:00 PM'; all days 07:00-21:00 open
```

No orders were created on staging during these checks. Ordering is not paused, and the hours are back to the sample hours (every day 7:00 AM to 9:00 PM).

## Notes

- The pause switch stays paused until someone turns it back on, even overnight; the staff screen says so.
- The header chip follows the café's hours, so between 8:30 and 9:00 PM it says "Open until 9:00 PM". The order page explains that online orders stop 30 minutes before closing and that customers can still order at the counter.
