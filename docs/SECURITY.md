# Security: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

Sign-in, permissions and keeping data safe.

## Who uses it

See "Who will use it" in PRODUCT.md. Record here only the roles that sign in and what each may do.

- **[Confirmed / Approved]** Two roles sign in: **Owner** (Mika: everything) and **Staff** (order screen, sold out, pause ordering). Customers never need an account. See DATABASE.md "Who can see and change what".

## Sign-in and permissions

- **[Confirmed / Approved]** Email and password sign-in for the team. Passwords hashed with `password_hash` (bcrypt or Argon2id, PHP default); sessions in Secure, HttpOnly, SameSite=Lax cookies; session id regenerated at sign-in; sign-out ends the session.
- **[Confirmed / Approved]** Every staff and owner action checks the role on the server (a `requireRole()` guard on every team route), not only by hiding buttons. A staff member posting to an owner-only route directly is refused.
- **[Confirmed / Approved]** CSRF token on every form and every state-changing request. Repeated wrong passwords are slowed down.
- **[Confirmed / Approved]** The owner can add and disable staff accounts.
- **[Confirmed / Approved]** **P6. Forgotten passwords without email** (approved by the Owner as Project Lead, 13 Nov 2026). No email is sent in this version. The owner sets a new password for a staff member from Team accounts; if the owner forgets her own password, CONSTNTDEV resets it (handover notes explain how). Minimum password length 12.

## Data and privacy

- **[Confirmed / Approved]** Personal data held: customer name, mobile number and optional notes on each order; team members' names and email addresses. Nothing else is collected (no accounts, no payment data: payment is in person at pickup).
- **[Confirmed / Approved]** The checkout shows the approved privacy note: "We use your name and phone number only to prepare your order and contact you about it."
- **[Confirmed / Approved]** The order page is reached only with an unguessable token; changing the link doesn't reveal another order; it shows no more personal data than needed (first name, items, pickup time, status).
- **[Confirmed / Approved]** Prices and totals are calculated on the server from the database, never trusted from the browser. Sold-out or hidden items can't be ordered. Open/paused is checked on the server at checkout.
- **[Confirmed / Approved]** Output is escaped by default; all queries use prepared statements; uploads accept images only (checked with `fileinfo`, resized, renamed, stored where PHP can't run).
- **[Confirmed / Approved]** How long customer details are kept: see DATABASE.md, P4 (30 days after pickup or cancellation).
- **[Confirmed / Approved]** No passwords, keys or tokens in the repository, documents, screenshots or prompts. Database credentials live only in the config file outside `public_html`.

## Before launch

The project goes through CONSTNTDEV's security review and the pre-launch security check (database access rules, file storage, server login checks, secrets and rate limits).

- **[Confirmed / Approved]** Also before launch: security headers (Content-Security-Policy allowing only the site's own scripts, styles and fonts; `X-Content-Type-Options`; `Referrer-Policy`; `frame-ancestors 'none'`), HTTPS only, staging kept noindex, and the design review copy removed from the production site.
