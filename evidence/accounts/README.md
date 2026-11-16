# Build staff and owner accounts and permissions: evidence (16 Nov 2026)

## Screenshots (local build, same code as staging)

- `team-management-owner.jpg`: staff management as the owner (Team screen: list, turn off, new password, add staff).
- `staff-refused-owner-page.jpg`: a staff member opening `/admin/team` gets the 403 "This page is for the café owner" page; staff see only the Orders tab.

## Test log: staff refused owner-only actions by direct POST

**Automated tests** (`php tests/run.php`, local MariaDB 11.8 test database): 30 passed, 0 failed.

```
staff POST /admin/team -> 403; POST /admin/team/3/active -> 403; POST /admin/team/3/password -> 403; GET /admin/team -> 403
ok  STAFF IS REFUSED owner-only actions by direct POST (not just a hidden button)
```

The same tests also check:
- every `/admin` route requires the owner;
- POSTs without the CSRF token are refused;
- passwords are stored as bcrypt hashes;
- the cookie flags are Secure, HttpOnly and SameSite=Lax;
- 5 wrong passwords lock sign-in for 15 minutes, even for the right password;
- a staff member who is turned off is signed out at once;
- the next-address check refuses outside sites.

**Staging** (https://tto-coffee-and-tea-1.dev.constntdev.com, deploy tag `staging-20261115-2137`), scripted HTTP requests on 16 Nov 2026. Passwords are generated and kept in the Owner's secrets folder, never printed.

```
owner sign-in -> 303 /staff
owner GET /admin/team -> 200
owner POST /admin/team (add staff) -> 303
staff sign-in -> 303 /staff
staff GET /staff -> 200; Team tab shown: False
staff POST /admin/team -> 403; POST /admin/team/2/active -> 403; POST /admin/team/2/password -> 403; GET /admin/team -> 403
intruder account exists: False
example staff turned off: False
staff can still sign in with their own password: True
POST /team/login without CSRF -> 403
Set-Cookie: tto_session=(hidden); path=/; secure; HttpOnly; SameSite=Lax
wrong password tries 1-5 -> 422; try 6 -> 429 (paused)
```

The staging database was set up with the one-time setup page (`/team/setup`, live only while `config.php` has SETUP_KEY). It applied migrations 0001 and 0002 and created the owner account for Mika (yuth.tto@constntdev.com).
