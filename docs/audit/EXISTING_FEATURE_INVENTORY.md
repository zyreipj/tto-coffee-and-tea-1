# Existing feature inventory (DineFlow Phase 0)

24 Dec 2026. Status compares the code at `f26e337` with the brief. **Done** = built and tested; **Partial** = usable but short of the brief; **Missing** = no code.

## Public website

| Feature | Status | Notes |
|---|---|---|
| Home, About, Visit us, 404 and error pages | Done | `Pages/PagesController`, `views/pages` |
| Menu by category with photo, price, sold-out label | Done | From the database only |
| Product detail | Partial | Options page at `/order?item=`; no separate product page |
| Opening hours, address, phone | Done | From settings; address and phone labelled Sample |
| Social links | Missing | Left out at the client's request; brief wants them configurable |
| Privacy notice, terms, order policy pages | Missing | Only a short privacy note at checkout |
| Titles, descriptions, sitemap, sharing image | Done | Site is deliberately noindex |

## Customer ordering and account

| Feature | Status | Notes |
|---|---|---|
| Cart with hot/iced/blended, extras, notes, quantities | Done | Session cart stores choices only |
| Server-side prices, availability and opening checks | Done | `Cart::priced`, `Ordering::state` |
| Pickup time selection | Done | 15-minute steps, same day |
| Order number, no duplicate on double submit | Done | Unique idempotency key |
| Live order status | Done | Private link, polls every 10 s |
| Confirmation when a price changed | Missing | Current price is charged without a notice |
| Dine-in, delivery | Missing | Pickup only |
| Register, sign in, profile, order history, customer QR | Missing | Customers have no accounts |
| Installable PWA, offline page | Missing | No manifest or service worker |

## POS

Everything is **Missing**: walk-in order entry, customer attachment, payment recording, receipt, transaction history, void/refund, device registration. Reusable: menu queries, option validation, price calculation, status board.

## Kitchen display

| Feature | Status | Notes |
|---|---|---|
| Incoming order queue | Partial | `/staff` shows new, preparing, ready; polls every 5 s; sound and "Just in" cue |
| Order status changes with actor, time, cancel reason | Done | Controlled transitions; stale screens refused |
| Item-level status and all-items-ready rule | Missing | Status is per order |
| Wait-time highlighting, filters, completed view | Missing | |
| Hiding customer details from kitchen staff | Missing | The board shows name and phone to all staff |

## Management

| Module in the brief | Status | Notes |
|---|---|---|
| Dashboard overview | Missing | |
| Orders and transactions | Partial | Active orders only; no search or history screen |
| Products | Done | Add, edit, hide, photo upload, sold out |
| Categories, modifiers | Missing | In the database, but no screens |
| Customers, loyalty, stickers, referral, promotions | Missing | |
| Staff accounts | Partial | Add, disable, set password; two fixed roles |
| Permissions, devices | Missing | |
| Sales reports | Partial | One day at a time; no range, payment method, category, refund or export |
| Business settings | Partial | Hours and pause have screens; other settings need SQL |
| Audit log | Missing | Order status history only |

## Platform and security

| Feature | Status |
|---|---|
| Password hashing, session renewal at sign-in, sign-out of old sessions on password change | Done |
| CSRF on every POST; server-side role check per route | Done |
| Sign-in, reset, order, cart and polling limits | Done |
| Owner password reset by email | Done (staff are reset by the owner) |
| Security headers, uploads re-encoded and never run as code | Done |
| Prepared statements, escaped output | Done |
| Removal of customer details after 30 days | Done |
| Backups | Partial: Hostinger's; no tested restore on record |

## Order status mapping (for Phase 4)

| Today | Brief |
|---|---|
| (session cart) | `draft` |
| `new` | `pending_confirmation`, or `accepted` if auto-accept is chosen |
| `preparing` | `in_preparation`, `partially_ready` |
| `ready` | `ready` |
| `picked_up` | `completed` |
| `cancelled` | `cancelled`, `rejected` |
| None | Payment states, refund records |

## Preserve

The price and snapshot logic, idempotent order creation, guarded status updates, private order links, opening-hours logic, CSRF and role gate, photo pipeline, design tokens, and all 85 tests.
