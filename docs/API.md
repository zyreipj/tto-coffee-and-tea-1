# API: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

The project's routes and endpoints.

## Endpoints

- **[Confirmed / Approved]** Routes follow the approved pages and screens (`docs/SITE-MAP.md`, signed by the client) and the approved ordering tasks (`/staff` order board with a JSON polling endpoint and a status-change endpoint; `/order/{token}` page with a polling endpoint; owner-only `/admin/summary`).
- **[Confirmed / Approved]** **P5. Route list** (approved by the Owner as Project Lead, 13 Nov 2026). All POST routes need a valid CSRF token; JSON routes answer with `application/json`.

| Method and path | Who | Receives | Returns |
|---|---|---|---|
| GET `/` | Anyone | — | Home |
| GET `/about` | Anyone | — | About |
| GET `/menu` | Anyone | — | Menu from the database, with sold-out state and open/paused/closed chip |
| GET `/visit` | Anyone | — | Contact and location (sample details labelled) |
| GET `/order` | Anyone | — | Cart and checkout, or the closed/paused message with the menu still visible |
| POST `/cart/add` | Anyone | product id, temperature, extras, quantity, note | Updated cart (session) as JSON or redirect; refuses sold-out, hidden or invalid options |
| POST `/cart/update`, `/cart/remove` | Anyone | line id, quantity | Updated cart |
| POST `/order` | Anyone | name, phone, pickup time, note, idempotency key | Creates the order (server-side prices and totals, open/paused check, slot check) → redirect to `/order/{token}`; a repeated key returns the same order |
| GET `/order/{token}` | Holder of the link | — | Order page with status |
| GET `/order/{token}/status.json` | Holder of the link | — | `{status, updated_at}` only |
| GET/POST `/team/login`, POST `/team/logout` | Team | email, password | Session; rate-limited |
| GET/POST `/team/forgot` | Owner (no sign-in) | email | Same reply for every address; emails a reset link to an active owner only; 3 an hour per email, 10 per address (change request, 19 Nov 2026) |
| GET/POST `/team/reset/{token}` | Owner (from the email) | password, password_confirm | Single-use, 30 minutes; signs out other sessions; `no-store`, `no-referrer` |
| GET `/staff` | Staff, owner | — | Order screen |
| GET `/staff/orders.json` | Staff, owner | `since` (optional) | New and active orders for the board |
| POST `/staff/orders/{id}/status` | Staff, owner | to_status, reason (for cancel) | Allowed transitions only; recorded in history |
| POST `/staff/products/{id}/sold-out` | Staff, owner | sold_out (0/1) | Updated product |
| POST `/staff/ordering` | Staff, owner | paused (0/1) | Updated switch |
| GET/POST `/admin/menu`, `/admin/menu/{id}` | Owner | item fields, photo upload | Menu editor |
| GET/POST `/admin/hours` | Owner | hours per day | Opening hours |
| GET `/admin/summary` | Owner | `date` (default today, Asia/Manila) | Daily summary |
| GET/POST `/admin/team`, POST `/admin/team/{id}/disable`, POST `/admin/team/{id}/password` | Owner | name, email, role, new password | Team accounts; the owner sets a new password for staff |
| Any other path | Anyone | — | Page not found (404) |

- **[Confirmed / Approved]** Allowed status changes: new → preparing → ready → picked up; new, preparing or ready → cancelled (reason required). Anything else is refused on the server.

## Limits

Every endpoint checks the user on the server and has a rate limit, especially anything that calls a paid or AI service.

- **[Confirmed / Approved]** No paid or AI services are called.
- **[Confirmed / Approved]** Team login is rate-limited (repeated wrong passwords are slowed down).
- **[Confirmed / Approved]** **P7. Order limits** (approved by the Owner as Project Lead, 13 Nov 2026). Up to 20 of one item per line and 30 lines per order; `POST /order` limited to 5 orders per 10 minutes per visitor (IP and session); polling endpoints send only what changed and refuse more than one request per second per session.
