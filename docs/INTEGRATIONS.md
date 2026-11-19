# Integrations: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

Outside services the project connects to.

## Systems to connect

- **[Confirmed / Approved]** Systems to connect

> Payments today: cash and GCash. For online orders she prefers pay at pickup to start. Paying ahead with GCash maybe later, but she does not want staff checking payment screenshots all day. No POS or accounting software mentioned (sales tallied by hand).

- **[Confirmed / Approved]** Result: the first version connects to **no payment, POS, accounting, SMS or email service**. Payment is in person at pickup; paying ahead online is outside the approved scope ("planned for later").

## How each one connects

- **[Confirmed / Approved]** Hostinger (hosting, MariaDB database, SSL): see ARCHITECTURE.md and DEPLOYMENT.md. Account: CONSTNTDEV's Hostinger Business plan (`u786398934`). Settings by name only: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
- **[Confirmed / Approved]** Maps: a plain link to Google Maps search for "Santa Rosa, Laguna" (no API key, no embedded map script).
- **[Not Applicable]** Payment gateway, GCash, SMS, analytics or tracking scripts.
- **[Confirmed / Approved]** Email sending, for the owner's password reset link only (change request, 19 Nov 2026): Hostinger SMTP over TLS (port 465), with no library (`app/src/Mail/Mailer.php`). Settings by name: `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM`. Without them nothing is sent.
