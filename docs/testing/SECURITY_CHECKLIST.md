# Security checklist

Phase 10, Part E ([plan](../phases/PHASE-10.md#part-e-security)). Checked on 31 Dec 2026 and 1 Jan 2027, on `dineflow`.

**What this is.** A careful check by the same builder who made the site. **It is not an independent security test.** Someone who didn't build it can find things that the builder doesn't think of. Only the project's own code was tested, on this computer. The live site and other computers weren't touched.

**Result:** no critical or high problem was found. Seven smaller ones were fixed, each with a check. The rest is listed [for the Owner](#for-the-owner).

## How to read it

- **Suite** is a check in `tests/VisitorSecurityTest.php`, unless another file is named. Words in capitals are the start of its name. These run with every full suite.
- **Browser** is the part `safe` of the browser checks: real Chrome and Edge, signed in through the real pages.
- **Result:** "OK" means tried and right. "Fixed" means that a problem was found and is now gone. "Owner" means that something is listed below. "Phase 11" means that it can only be checked on Hostinger.

## Permissions

| What | Result | Evidence |
|---|---|---|
| Every route for every role, signed out and as a customer | OK | TeamAccess "ROLES", Security "EVERY TEAM ROUTE", VisitorAccount "SEPARATION". Browser: 99 protected addresses for owner, manager, cashier, kitchen, customer and nobody. Four that would end the session or the account are left out there: signing out (2), a new password, and deleting the account. The suite covers them |
| Does each address ask for the right permission, and is none public by accident? | OK | All 145 were read one by one. Suite "WHO MAY OPEN WHAT" now holds the list, so a change or a new address fails until the list is changed on purpose |
| Someone else's order | OK | Suite "OTHER PEOPLE'S NUMBERS": order number, order id, a shortened, changed or longer link all give "not found". Whoever has the whole link sees the order; that is how guests follow theirs |
| Someone else's sticker card, points, messages, invitation | OK | Same check: Ben sends Ana's card number and gets nothing, and his pages show nothing of hers |
| Payments, orders and tablets of another branch | Fixed, Owner | Same check, with a second branch made for it. Changing an order's status and declining a request didn't look at the branch. There is only one branch today, so nobody could use it. **Two lists still show all branches** |
| Tablets: unregistered, copied from another type, revoked | OK | TeamAccess "DEVICES", VisitorPos "POS ACCESS" |

## Sign-in

| What | Result | Evidence |
|---|---|---|
| Limits: 5 wrong tries for each email, 20 for each address (team) or 50 (customers), for 15 minutes | OK, Owner | Auth "repeated wrong passwords", VisitorAccount "limits on signing in", Suite "THE CAFÉ'S WI-FI" |
| A new session number at sign-in and at sign-out. A number chosen by somebody else isn't used, and an old one opens nothing | OK | Browser |
| Signed out everywhere after a new password | OK | Security "signing out", VisitorAccount "a new password", browser part `old` |
| Reset and register links: once, for a short time, only the newest | OK | PasswordReset, VisitorAccount "ACCOUNT". The database holds only a scrambled code: Suite "SECRETS" |
| Replies never say whether an account exists | OK | PasswordReset, VisitorAccount "ACCOUNT" |
| Cookies can't be read by scripts, and aren't sent with forms from other sites | OK | Browser, Auth "session cookie". "Only over HTTPS" is off on this computer, which has no HTTPS, and on everywhere else |
| Shared tablet: Back after signing out, and the last person's half-made order | OK | Browser. A browser can still suggest typed emails: known since Part B |
| Shared phone: Back after signing out, and what stays stored | OK | Browser |
| Passwords stored safely | OK | Auth "passwords are stored only as hashes". Only the first 72 letters count: [below](#for-the-owner) |

## Forms and pages

| What | Result | Evidence |
|---|---|---|
| Every form without its security code is refused | OK | Security "EVERY FORM AND ACTION". Browser: also for the signed-in owner |
| Scripts typed into every text field | OK | Suite "PLANTED SCRIPTS": 31 places in the database, 522 pages, six kinds of visitor. Suite "ODD INPUT": every field of every form. Browser: a guest's name and note, on the order page, orders screen, kitchen and POS, also when a screen loads itself again |
| If a script did get into a page, would it run? | OK | Browser: it is blocked. No page can be shown inside another site |
| Addresses that try to send someone to another site | OK | Suite "ODD INPUT" and "ODD ADDRESSES" |
| Broken, huge, missing or strange input | **Fixed** | Suite "ODD INPUT": 4,365 requests to all 77 addresses that take a form. About 85 of them ended in an error page before. Nothing was saved or shown wrongly |
| Strange addresses and words after the question mark | OK | Suite "ODD ADDRESSES": 4,376 requests. An earlier, longer run made 35,900 |

## Database

| What | Result | Evidence |
|---|---|---|
| Typed text never becomes part of a query | OK | All 363 queries were listed by a script. 259 are one fixed text. The other 104 were read: the pieces are fixed words, whole numbers, or question marks for safe parameters |
| The same, by trying | OK | "ODD INPUT" and "ODD ADDRESSES" put a piece of a query into every field, address and search word. With one unsafe query put in on purpose, the check failed |

## Uploads

Only the owner and manager can upload, and only menu photos.

| What | Result | Evidence |
|---|---|---|
| Text, PHP, web pages, drawings (SVG), GIFs and broken photos with a photo's name | OK | Suite "FAKE PHOTOS": 11 kinds, all refused, nothing kept |
| Code hidden in a real photo, and a file name that points to another folder | OK | Same check: the photo is drawn again, so only the picture stays. It gets a name of its own |
| A photo with a huge number of pixels | **Fixed** | It could end in an empty page. Now there is a message |
| The photo folder never runs code | Phase 11 | The rule is in `public/uploads/.htaccess`. Only Hostinger's server reads it |

## Secrets

| What | Result | Evidence |
|---|---|---|
| The whole Git history: every version of every file | OK | A script read 1,871 objects and looked for keys, tokens, passwords, and the values in this computer's `.env`. None found. The only setting with a value is a made-up key for tests, in `tests/browser/guard.php`. Suite "SECRETS IN THE GIT HISTORY" repeats the main part. No value was ever printed |
| The mistake of 19 Nov 2026 (a staging password and setup key were pushed) | OK here | That commit is no longer in this copy's history, and the password was changed and the key removed at the time. Whether GitHub still keeps the old commit can't be seen from here |
| Pages, records and lists | OK | Suite "SECRETS": no password, scrambled password, tablet code or key on 87 pages. Codes of links and tablets aren't in any table |
| The error log | **Fixed** | See Errors |

## Errors

| What | Result | Evidence |
|---|---|---|
| A broken page tells the visitor nothing about the inside | OK | Suite "ERRORS": a table was taken away. The page names no table, file, folder or error |
| The log for the developer holds nothing that somebody typed | **Fixed** | The database repeats a value in some messages, like an email address that exists already. It is now left out |

## Limits for each address

| What | Limit | Result |
|---|---|---|
| Team sign-in | 20 wrong in 15 minutes | OK, Owner |
| Customer sign-in | 50 wrong in 15 minutes | OK |
| Online orders | 5 in 10 minutes | OK, Owner |
| Links by email | 20 an hour for customers, 10 for the owner's reset | OK |
| Wrong invitation codes | 20 in 15 minutes | OK |
| Basket, order status, cancelling, reward and invitation buttons | 10 a second | OK |
| Reward codes and looking up a customer on the POS | 20 in 10 minutes for each session, not each address | OK |

Evidence: Suite "THE CAFÉ'S WI-FI", Security "RATE LIMITS", VisitorReferral "REGISTERING WITH A CODE", VisitorReward "CODES", VisitorPos "CUSTOMER ACCOUNT".

**The café's own Wi-Fi.** Everybody on it has one address, the guests and the team. Tried with a fixed clock:

- Five guests order within 10 minutes. **The sixth has to wait.** With mobile data it works.
- A guest who guesses 20 team passwords **locks team sign-in for everybody on that Wi-Fi for 15 minutes.** Whoever is signed in already goes on working, and so does the counter.
- A second Wi-Fi name for guests **probably doesn't help:** both usually leave through the same internet line, with the same address.

The suggestion is [below](#for-the-owner). Nothing was changed, because these are approved rules.

## Records

| What | Result | Evidence |
|---|---|---|
| Refunds, voids, corrections, roles, tablets, settings and everything else the team changes | OK | Suite "RECORDS, EVERY FORM": 35 addresses changed something and each left a record. Not recorded on purpose: the order of a list on the screen |
| Nobody can change or delete a record | OK | VisitorActivity "ACTIVITY, ACCESS": the site has no such page or query. **Whoever has the database password can,** as with any database |
| A change that can't be recorded isn't saved | OK | TeamAccess "RECORDS" |

## Personal details

| What | Kept for | Result |
|---|---|---|
| A guest's name, number and notes | 30 days after pickup or cancelling | OK |
| Reasons and notes that the team typed | 30 days | OK |
| A customer's account | Until deleted, or 24 months without a sign-in | OK |
| Emails and addresses of tries to sign in and of asked links | 1 day | **Fixed:** they stayed until the next customer did the same |
| Orders that are never finished | No end | **Owner** |

Evidence: Suite "PERSONAL DETAILS". Made-up names, numbers, emails, notes and reasons were saved in 22 places. After their time, and after deleting the account, **every text column of every table** was searched: nothing was left. The tidying runs when a team member signs in, so in a closed café it waits.

## V4: which address does the site see?

| What | Result | Evidence |
|---|---|---|
| A visitor can't pretend to have another address | OK | Suite "THE VISITOR'S ADDRESS": seven kinds of made-up headers are ignored. Browser: 40 quick requests and 20 wrong sign-ins with made-up addresses still count as one visitor |
| Links in emails never use a name that the browser sent | OK | Same check |
| PHP gets the visitor's address on Hostinger, not the CDN's | **Phase 11** | Hostinger's help, read on 1 Jan 2027, says that PHP on its web hosting [generally gets the visitor's address](https://www.hostinger.com/support/hostinger-cdn-visitor-ip-addresses-in-logs-and-analytics/), also behind its CDN. Not tried here |

**Steps for Phase 11,** on the separate test address:

1. Sign in with a wrong password at `/team/login` from the café's Wi-Fi, and once more from a phone with mobile data.
2. In hPanel, open phpMyAdmin and look at the newest two rows of `login_attempts`, column `ip`.
3. **Good:** two different addresses, and each is the one that a "what is my IP" page shows on that device.
4. **Not good:** the same address twice, or one that belongs to the CDN. Then all visitors share one limit: five orders in 10 minutes for everybody.
5. If it isn't good, in this order:
   - **Turn off the CDN** for this website in hPanel, and repeat steps 1 to 3. No code changes.
   - **Or ask Hostinger's support** to pass on the visitor's address, and which addresses the CDN uses.
   - **Or change `Request::fromGlobals()`:** use `X-Real-IP`, where Hostinger says its CDN puts the visitor's address, **only** when the request really comes from one of the CDN's addresses. A request sent straight to the server skips the CDN and can carry any header, so never believe it from anybody else. This needs a new check.
6. Repeat step 1 with a made-up `X-Forwarded-For` header. The table must still show the real address.
7. If another service like Cloudflare is ever put in front, do all of it again. Hostinger says its own CDN then sees only that service's address.

## What was fixed

| Level | What | Fix |
|---|---|---|
| Medium | A program that sends lists, broken letters or a zero character got an error page, and each one filled the error log. A normal browser can't send these | Cleaned in one place, before any page sees it (`Http/Request`) |
| Medium | A very long email at team sign-in gave an error page | Cut to the longest that an email can be, as for customers |
| Medium | Emails and addresses of tries and links could stay longer than the one day in our documents | Also removed when a team member signs in |
| Medium | A photo with very many pixels could end in an empty page | A message instead |
| Low | The error log could hold an email address that somebody typed | Left out |
| Low | Changing an order's status didn't look at the branch | It does now |
| Low | Declining a refund request didn't look at the branch | It does now |

No rule, look or database changed. The only new words are the message about the photo.

## For the Owner

| Level | What | Suggestion |
|---|---|---|
| Medium | **Café Wi-Fi, online orders:** the sixth order in 10 minutes from the same Wi-Fi has to wait | Count 5 for each phone's session, and 20 for each address. Changes an approved rule (P7), so it needs your yes |
| Medium | **Café Wi-Fi, team sign-in:** a guest can lock it for 15 minutes with 20 wrong tries | Don't count the shared address on registered tablets. The limit of 5 for each email stays. Needs your yes |
| Low | Whoever knows a team member's email can lock that person's sign-in for 15 minutes with 5 wrong tries | Leave it. It is the price of stopping someone who guesses. Don't publish the team's emails |
| Low | An order that is never picked up or cancelled keeps the guest's name and number without end | Cancel old orders on the orders screen. Or let the site cancel them after a few days; that is a new rule |
| Low | Before a second branch opens: the orders screen and the POS list show the orders of all branches | Part of the work for a second branch. Nothing to do now |
| Low | Only the first 72 letters of a password count, though 200 are allowed | Leave it. 72 is far more than needed |
| Low | With the newer kind of internet address (IPv6), one visitor can have very many addresses, so limits for each address stop them less. The limits for each email still work | Look at it in Phase 11, if Hostinger uses IPv6 |
| Low | Many sign-in tries at exactly the same moment can get a few more than 5 through | Leave it. From reading the code, not tried |

## What can't be checked here

- **Hostinger:** V4, the rules in the `.htaccess` files (hidden files, the photo folder), HTTPS and its cookies, and where the error log is kept. Phase 11.
- **GitHub:** whether it still keeps the old commit of 19 Nov 2026.
- **The Owner's accounts:** passwords and two-step sign-in for Hostinger, GitHub and the mailbox.
- **An independent test.** If real customers and real payments are planned, ask a security company first.
