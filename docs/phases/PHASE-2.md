# Phase 2: database, sign-in, roles and devices

Plan written 24 Dec 2026. **[Confirmed / Approved]** in full by the Owner on 24 Dec 2026, including the three decisions at the end.

## Objective

Each person can do only what their role allows, POS and kitchen screens open only on registered devices, sensitive changes are recorded, and customers can have an account. Built locally on `dineflow` in two parts, each tested and committed on its own.

## Part A: team roles, devices and activity records

- **Roles and permissions** in the database, checked on the server for every protected route. Routes ask for a permission (`menu.manage`), not a role name.
- **Existing accounts:** the owner stays Owner. "Staff" become Cashier with kitchen permission (D8). Nobody has to change a password.
- **One T'TO branch**, seeded. Devices, orders and staff access link to it. No branch screens.
- **Devices:** the owner or a manager signs in on the tablet, names it and picks POS or Kitchen. The tablet keeps a random token in a secure cookie; the database keeps only its hash. Revoking takes effect on the next request. `/pos` and `/kds` need both a registered device and a permitted person. `/staff` (online orders) needs only the person, as today.
- **Activity records:** sign-in lockouts, account, role, password, device, price, opening hours and pause changes. They hold who, what and when, never passwords or tokens. The app can add records but has no way to edit or delete them. The search screen is Phase 9.
- **Screens:** role choice on Team, and a new Devices page.

### Starting permissions (demo defaults)

The final staff list and permissions are an open business decision (master plan, section 16).

| | Owner | Manager | Cashier | Kitchen |
|---|---|---|---|---|
| POS | Yes | Yes | Yes | No |
| Kitchen screen | Yes | Yes | Yes (D8) | Yes |
| Online orders, sold out, pause | Yes | Yes | Yes | No |
| Menu, prices, opening hours | Yes | Yes | No | No |
| Daily summary | Yes | Yes | No | No |
| Register and revoke devices | Yes | Yes | No | No |
| Team accounts and roles | Yes | No | No | No |

## Part B: customer accounts

- Register, confirm email, sign in, sign out, reset a forgotten password, edit profile, change password, delete account.
- Only name, email and an optional phone number. Marketing consent is separate, off by default and dated.
- Customers are stored apart from team accounts, so a customer sign-in can never open a team screen.
- Orders placed while signed in link to the account and show in its history. Guest checkout stays the same.
- The same reply whether or not an email has an account. Limits on registering, signing in and resetting.
- Privacy notice as a marked draft. The final wording needs the Owner.

## Database

New, additive migrations: `0008` branch, `0009` roles and permissions, `0010` devices, `0011` audit log, `0012` customers.

| Master plan name | Here |
|---|---|
| `business_settings` | Existing `settings` |
| `users`, `user_roles` | Existing `users` (team only) plus `user_roles` |
| `customer_profiles` | `customers` |
| `device_sessions` | Token hash and last-seen time on `devices` |

**Going back:** nothing is dropped or renamed, and `users.role` stays, so the old code still runs on the new database. Each migration gets a written undo script, tested locally. Any hosted database is backed up first.

## Main files

`public/migrations/0008`–`0012`, `App.php`, `Http/Router.php`, `routes.php`, `Auth/*`, new `Auth/Permissions`, `Devices/*`, `Audit/*` and `Customer/*`, `Team/*`, `Account/*`, `Order/Orders.php`, the team, device and account views, and tests for each part.

## How it is checked

- Every protected route against every role, allowed and refused.
- Unregistered, wrong-type and revoked devices are refused; a copied device ID without its token is useless.
- A customer session is refused on every team route, and a team session is not a customer.
- Each listed change writes one activity record with no secret in it.
- Upgrade from today's database with existing accounts and orders, then undo.
- The full suite, plus browser checks at phone and tablet sizes.

## Not in this phase

PIN sign-in, customer QR code, POS selling, points, the activity search screen, any hosting change.

## Decisions (all approved as proposed)

1. **Member details (D7), before Part B.** Proposal: keep them while the account is open; the customer can delete it at any time; close it after 24 months without a sign-in, with an email 30 days before. Order totals stay without the name or phone. This is not legal advice.
2. **Hosting method (D5).** It was due before Phase 2. Proposal: move it to before anything is put online, because this phase is built locally.
3. **Permissions table above**, as starting defaults.

## Result, 24 Dec 2026

Built and committed on `dineflow`. **[Confirmed / Approved]** by the Owner on 24 Dec 2026.

- Full suite: 107 passed, 0 failed, 0 skipped (91 before, 16 new). It covers every protected route against all four roles.
- Upgrade, undo (`scripts/undo/`, newest first) and upgrade again: tested on a copy of the earlier database with existing accounts and an order.
- Browser, local: register a customer through the emailed link, edit page, delete account, register and revoke a device.
- The local database `tto_local` is upgraded.

### Choices made while building

- **Registering takes only an email first.** Name and password are entered after opening the emailed link, so nobody can prepare an account on someone else's address.
- **One browser can be both a POS and a kitchen device**, each registered and revoked on its own.
- **Customers can't change their email address yet.** It wasn't in the plan.
- **Inactive accounts** are checked when a team member signs in, at most two notice emails each time. An account never closes unless its notice was sent.
- **Local emails** are written to the git-ignored `.local-mail` folder when no mail server is set.

### Not checked

- Real email delivery (V8), a real phone or tablet, a screen reader, and Hostinger.
- Sign-in limits count the visitor's address. If Hostinger passes the CDN's address instead (V4), many people would share one limit. Check this before launch.
- The privacy page is a marked draft; the Owner still has to approve its wording.
