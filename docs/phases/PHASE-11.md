# Phase 11: Deployment and handover

Plan written 1 Jan 2027. **[Confirmed / Approved]** by the Owner on 1 Jan 2027, with all thirteen suggested answers. Nothing is built, and nothing on the hosting was changed for this plan. Still needed before Part E: the mailbox and addresses (question 5) and the devices (question 10).

## Objective

Put DineFlow on its own test address at Hostinger, show with evidence that it works there and on real devices, prove that a backup can be restored there, and hand it over with short guides. In six parts, A to F, each tested, approved and committed on its own.

**Scope.** This follows Phase 11 of the master plan. It adds no features. All customers and orders are made up.

**What this phase doesn't do: open a real café.** At the end, DineFlow is a working demonstration on a test address. What must be settled before real use is listed [below](#before-real-use).

## The live site stays as it is

`tto-coffee-and-tea-1.dev.constntdev.com` is also the published case study. **DineFlow is never deployed over it.** The same goes for its database, its settings, and the other sites on the account.

- **DineFlow gets a website of its own, not a folder next to the live site.** The code looks for its settings in a fixed place, `private/tto-coffee-and-tea-1/config.php` in the website's folder. Under `dev.constntdev.com` it would find **the live site's settings and write into the live database**. A website of its own has its own folder, so this can't happen.
- **Hostinger's own "deploy" function is never used.** It replaces everything in a website.
- **SSH reaches every site on the account,** also CONSTNTDEV's own apps. So files are only put in place by one script with the test address fixed in it. It refuses every other folder, and shows what it will do before it does it.
- **Before and after each part that touches the hosting,** the live site's files are compared by check number, and its pages are opened. Both only read. Any difference stops the work.

## What we know today

Read on 1 Jan 2027 from the Hostinger account, without changing anything, and from the code.

| What | Finding |
|---|---|
| **SSH (D5)** | **Already on** for the whole account. No SSH key is stored, so it now works with a password only |
| **Test address (D2)** | Doesn't exist yet. Another project on the account already has a website of its own, with its scripts outside `public_html` and a daily task. That is the same setup as planned here |
| **Hostinger's backups** | Files: every day for about 3 weeks, then one a week for about 7 weeks. Databases should follow the same rhythm; to be checked in Part A |
| **Restoring one of them** | Hostinger's tool for programs puts a database back **over the current one**, not into a new one. Our own script never replaces anything |
| **The scripts** | They look for the site in a folder `public`. At Hostinger it is `public_html`. With only a link between the two, they wouldn't find their settings. A small change is needed (Part B) |
| **Account emails** | Creating an account needs a link by email. **As soon as a mailbox is in the settings, these emails go out,** also while news and reminders are switched off. Without a mailbox, nobody can create an account |
| **Email limit** | Between 100 and 3,000 a day for each mailbox, depending on the mail plan ([Hostinger's page](https://www.hostinger.com/support/4625828-parameters-and-limits-of-hostinger-email/)). Which plan the account has isn't checked yet |
| **DineFlow's code** | Exists only on this computer. The GitHub copy (private) has only the original site |

## Who does what

| The Owner | Claude |
|---|---|
| Creates the databases in hPanel, with their passwords | Creates the website, after a yes to question 1 |
| Types passwords, the mailbox and `REFERRAL_KEY` into the settings file, and keeps them in a password manager | Prepares that file with blanks. Never asks for a value, shows it or commits it |
| Tries the steps on their own phone, tablet and printer | Prepares the steps, watches the server, writes down the results |
| Approves each part | Asks again before every change on the hosting that isn't in this plan |

## Part A: an empty test address

Before anything else, and without DineFlow on it.

1. **Create the website** (question 1): its own folder, PHP 8.3, HTTPS, and hidden from search engines.
2. **The Owner creates two databases** in hPanel: one for the site, one empty for the restore rehearsal. Each has its own user, who can't open any other database.
3. **An SSH key** for this computer (question 2). Then only commands that look: may PHP start other programs on the command line, are `mariadb-dump`, `mariadb` and `rsync` there, which versions, where do sessions and the error log go, how are the databases set, what do the backups contain.
4. **Write down the limits** of the plan: processes, database connections, and emails a day.

**Passed when:** the empty address opens with HTTPS, the live site is unchanged, and every question in step 3 has an answer in `docs/deployment/DEPLOYMENT_GUIDE.md`.
**If a tool is missing:** the plan changes here, before anything is deployed. For example, no PHP on the command line that may start programs means the direct commands in [BACKUP.md](../BACKUP.md#for-phase-11).

## Part B: get ready, on this computer

| What | Why |
|---|---|
| The scripts find `public_html` as well as `public` | They have to run at Hostinger |
| **A daily backup command:** make one, check it, and only then delete those older than 14 days. If making or checking fails, nothing is deleted | Nothing does this by itself today |
| **One script to put a version in place.** It takes the files from one commit in Git, so `.env`, tests and unfinished work can't come along. It first shows the changes, and leaves uploaded photos and settings alone | Repeatable, and hard to misplace |
| **A line in the error log when a tablet is sent to the sign-in page,** with the reason but no name or code | Without it, the rare sign-out can't be explained |
| **A watching script** for the two rare browser failures. It may open this one test address only | The current browser checks refuse every address outside this computer, and empty their database. They stay that way |
| **The line "demonstration business"** on the POS, kitchen, order slip and team pages, only if question 9 is a yes | The master plan asks for a clear label |

**Passed when:** each change has a check that fails without it, the code check and the full suite pass, the backup and restore rehearsal passes again here, and a trial run puts a version into a made-up `public_html` and back to the one before.

## Part C: DineFlow on the test address

**Putting it there**

1. The Owner fills in the settings file, outside `public_html` ([settings](#settings-and-secrets)). The mailbox stays empty until Part E.
2. The files go in place, then `php scripts/migrate.php` runs on the new, empty database.
3. The Owner makes the first owner account on the one-time setup page. Then `SETUP_KEY` is removed, and the page must say "not found".
4. Ordering is paused outside the tests (question 8).

**Checks**

| What | How | Good |
|---|---|---|
| **V4: which address does PHP see?** | The [steps in the checklist](../testing/SECURITY_CHECKLIST.md#v4-which-address-does-the-site-see), with Wi-Fi, mobile data and a made-up header. Also: does Hostinger use the newer kind of address (IPv6)? | Two devices, two addresses, each the right one. If not: turn off the CDN **for this website only**, then repeat |
| **`/sw.js`** | Ask for it from outside several times, also after a new version | `Cache-Control: no-cache`, and the new version at once. If not: an exception in `.htaccess` |
| Protected files | Settings, code, upgrades, hidden files, `scripts`, backups, and a program pretending to be a photo | None can be opened or run |
| HTTPS and cookies | Open with `http://`; look at the cookies and headers | Always sent on to HTTPS; cookies only over HTTPS |
| Errors | A page that breaks on purpose; read the error log | The visitor learns nothing. The log has the reason and no personal details |
| Photos | Upload one, replace it, put a new version in place | Shown, and still there afterwards |
| Limits for each address | 20 wrong sign-ins | They work. When their folder can't be written, the site switches them off and only notes it in the log |
| **Signed in after a break** | A tablet that sleeps for an hour | Still signed in. From reading the code: sessions should last 12 hours, but other sites on the account could tidy them away earlier |
| Speed | All main pages, 20 times each | Under 2 seconds |
| Several at once | 5 team screens and a few customers. **No heavy-use test,** because CONSTNTDEV's own apps share this hosting | No error, all screens agree within 10 seconds |

**The two rare browser failures.** Neither has a proven cause. Both are looked at again here, because Hostinger doesn't use the small test server that is suspected for the second one.

| Failure | What is done | Good | If it happens |
|---|---|---|---|
| **A counter tablet was suddenly back at the sign-in page** (once, Edge) | A counter and a kitchen screen stay open for 8 hours in Chrome and in Edge, with an action every few minutes | Never signed out | The new line in the log gives the reason. Fix that, then 8 hours again |
| **The kitchen screen needed more than 15 seconds after a lost answer** (2 of 37, Chrome) | An answer is lost on purpose 100 times in each browser, after the server has saved | Right within 15 seconds each time, and saved once | Times and requests are recorded. If the server answered in time, the fault is in our page and is fixed |

No failure in these runs makes both unlikely. It doesn't prove that they can never happen, and the result will say so.

**Passed when:** every check is good, or has a fix that was tested again. An open critical or high problem stops the phase.

## Part D: backup and one full restore there

1. **The daily backup** runs at night as a scheduled task, into a folder outside `public_html` that only this account can read.
2. **Deleting after 14 days** is tried with made-up old folders. A failed backup must not delete anything.
3. **Does anyone notice when it stops?** The task's result is looked at once a week. The guide says where. No alarm is built.
4. **One full rehearsal** with the steps in [BACKUP.md](../BACKUP.md#restore-a-backup): make a backup while orders come in, delete a made-up customer, place more orders, close the site, restore into the second database, open the site with it.
5. **Compare:** every table, the reports, and the matching check. The deleted customer stays deleted, no order number is given out twice, emails are off. Then sign in and place, pay and collect one order.
6. **Go back to an earlier version** of the files, and forward again.
7. **`REFERRAL_KEY`:** a restore with another key must be refused.

**Passed when:** all of this works with only the written steps, and the time it took is written down. BACKUP.md is corrected where Hostinger differs.

**Two points for the Owner.** Our backups are on the same account as the site, so one copy a week should also go to the Owner's computer (question 6). And **Hostinger keeps its own backups for up to about 7 weeks,** so a deleted customer can stay there longer than our 14 days (question 7).

## Part E: real devices, real email and complete orders

**Email first,** because an account needs it. The Owner puts the mailbox in the settings (question 5). Emails go **only to the Owner's own addresses**.

- Creating an account, a forgotten customer password, and a forgotten owner password.
- One news email with its stop link. Optional emails are switched on just for this, then off again.
- Do they arrive, in how many minutes, in the inbox or in spam, and do they look right on a phone? With Gmail and one other provider.

**Complete orders,** with points, stickers and invitations switched on for the test (question 4):

1. An online order on the phone, prepared on the kitchen screen, paid at the counter, picked up.
2. A counter sale on the tablet with cash, change and the order slip.
3. One refund.

Afterwards the payment, order slip, points, sticker, messages, activity records and sales report must agree.

**The Owner's 15 steps** (approved with Phase 10, question 3):

| Phone | Tablet |
|---|---|
| 1. Open the menu, choose a drink with an extra | 9. Register the tablet, sign in at the counter |
| 2. Type name and note. Does the keyboard cover anything? | 10. Take a counter order with one hand, find an item, give change |
| 3. Order, and keep the order page open | 11. Kitchen screen: hear the sound for a new order |
| 4. Hear and see "ready", also with the silent switch on | 12. Tap items as started and ready |
| 5. Lock the phone for 10 minutes, then look again | 13. Let the tablet sleep for an hour, then go on |
| 6. Walk from Wi-Fi to mobile data while ordering | 14. Turn Wi-Fi off for a minute, then on |
| 7. Add the site to the home screen, open it from there | 15. Print an order slip |
| 8. Airplane mode: does the offline page appear? | |

- **On the café's Wi-Fi only five online orders fit in 10 minutes.** That is the approved limit, not a fault.
- **On the café's own tablets,** saving addresses and passwords in the browser is turned off. This goes into the setup list.
- **The receipt printer:** paper width, cut-off edges, and whether all text is readable. Without a printer this line stays "not checked".

**Passed when:** the figures agree, every email arrived, and each of the 15 steps has a result. What the Owner doesn't have, like an iPhone, is listed as not checked.

## Part F: handover and closing

- **Short guides in plain words:** for the team (counter and kitchen, one page each), for the owner and managers, and for deployment, settings, upgrades and backups. The settings guide has names only, no values.
- **Known limits** in one list, with whom to ask when something is wrong.
- **Clean up:** throwaway accounts, orders and the rehearsal database are deleted after the Owner agrees. The [switches](#what-stays-switched-off) are off. The SSH key is removed or kept (question 2).
- **The acceptance list** of Phase 10 once more, with the lines that were open: C1, P6, S1, S2, S3, S5, S6 and S9.
- **Try the guides:** the Owner does one counter sale and one refund with only the guide in hand.

**Passed when:** the list is complete, no critical or high problem is known to be open, no secret is in Git, and the live site is unchanged.

## Settings and secrets

They are in one file on the server, outside `public_html`, readable only by the account. Git has only an example with blanks.

| Setting | Who fills it in | Good to know |
|---|---|---|
| `APP_ENV`, `APP_URL`, `APP_TIMEZONE`, `SESSION_NAME`, `DB_HOST`, `DB_PORT` | Claude | `APP_ENV` is `staging`, which also keeps search engines out |
| `DB_NAME`, `DB_USER`, `DB_PASS` | The Owner | A new database. Never the live one, and not the old unused `ttoprod` |
| **`REFERRAL_KEY`** | The Owner | Made **once** by the password manager, 40 random characters, and kept there. **Never changed,** also not after a restore: otherwise a friend who was rewarded and left can be rewarded again |
| `MAIL_*` | The Owner | Empty until Part E |
| `SETUP_KEY` | The Owner | Only for the first setup, then removed |

If a value is ever shown by mistake, the work stops and the Owner gets a new password. For `REFERRAL_KEY` the Owner decides, because of the rule above.

## Going back

| What fails | What happens |
|---|---|
| The live site looks different | Stop everything and tell the Owner. Its files and database are in Hostinger's daily backups. Nothing is restored without the Owner's yes |
| Creating the address or a database | Remove only the new, empty one, after the Owner's yes |
| Putting a version in place | Put the version before it back. For the first one: only the "coming soon" page is left |
| An upgrade stops halfway | Don't repair it. Earlier files back, then restore the backup from just before ([steps](../BACKUP.md#upgrade-the-database)). On the first day the database is empty, so make it empty again and start over |
| The restore rehearsal | The first database is untouched. Give its settings file the name back |
| The daily backup | Switch the task off, make backups by hand until it is fixed |
| Emails go wrong | Take the mailbox out of the settings. Orders go on working |
| Something serious without a quick answer | Close the test address by giving its settings file another name. No café depends on it |

## What stays switched off

| What | On the test address | What it waits for |
|---|---|---|
| Points and rewards | On only for the test in Part E, then off | DTI, and the accountant about rewards and ₱0 orders |
| Sticker campaign | The same | DTI |
| Invitations | The same | DTI, and the wording |
| News and reminder emails | On only for one test email, then off | Consent and privacy wording, and the daily limit |
| Customers cancelling online | Off | The cancellation policy |
| Search engines | Kept out | A fictional café. Decided on 19 Nov 2026 |

## Before real use

This phase doesn't need these answers, but a real café does.

1. **Receipts and tax:** official invoices, VAT, senior citizen and PWD discounts. For the accountant.
2. **Refund rules:** checked with the accountant or DTI.
3. **Promotions:** DTI on points, stickers and invitations.
4. **Privacy, terms, order policy and consent wording:** all drafts. With a sentence on how long backups keep a deleted account (question 7), and customers under 18.
5. **The café's real details:** address, phone, hours, allergens.
6. **Two limits on the café's own Wi-Fi:** the sixth online order in 10 minutes has to wait, and a guest can lock team sign-in for 15 minutes ([suggestions](../testing/SECURITY_CHECKLIST.md#for-the-owner)). Not decided, so not built.
7. **A security check by someone independent.**
8. **A real address, and a decision about the live site and case study.** Not part of this phase.
9. **The small undecided points** in [TEST_RESULTS.md](../testing/TEST_RESULTS.md#for-the-owner), [LAYOUT_EVIDENCE.md](../testing/LAYOUT_EVIDENCE.md#for-the-owner) and the checklist. None is built without a yes.

This is not legal or tax advice.

## Checks and evidence

- **Results** go into `docs/testing/TEST_RESULTS.md`, also what failed or couldn't be checked. Pictures go into `evidence/phase-11/`, with made-up customers and without passwords, addresses of visitors or links to accounts.
- **Before each commit:** the code check and the full suite, on this computer.
- **Each version on the test address** gets a tag in Git, `dineflow-YYYYMMDD-HHMM`, so it is always known what is there.
- **After each change on the hosting:** the live site is compared again.
- **Problems** have the four levels of [Phase 10](PHASE-10.md#what-gets-fixed).

## Risks

| Risk | What is done about it |
|---|---|
| A mistake reaches the live site or CONSTNTDEV's apps | A website of its own, one script with a fixed folder, and comparing before and after |
| Hostinger works differently from this computer | Part A looks first, before anything is deployed |
| The test site uses too much of the shared hosting | No heavy-use test there. If other sites get slower, it is closed at once |
| Real people find the test address and leave their details | Not published, hidden from search, labeled, and ordering is paused outside the tests |
| Real emails go to the wrong person | No mailbox until Part E, and then only the Owner's addresses |
| This computer breaks: DineFlow is only here | Question 3 |
| `REFERRAL_KEY` gets lost | In the password manager and in every backup |

## Not in this phase

- New features, a new look, or a new rule. The next free upgrade number is `0033`; none is planned.
- Anything on the live site, its database, or the published case study.
- Buying anything: no new plan, domain, mailbox or service.

**Noticed on the way:** Hostinger shows 10 Feb 2027 as the end date of the security certificate of `dev.constntdev.com`. It should renew by itself. Have a look in the first days of February, because the live site depends on that address.

## Questions for the Owner

"Yes to all" is enough if you agree with the suggested answers. Then only the details in 5 and 10 are needed, before Part E.

| # | Question | Suggested answer | Needed for |
|---|---|---|---|
| 1 | **May a new website be created for testing (D2),** and under which address? It uses the plan you have. If Hostinger asks for money, I stop | Yes: `tto-dineflow.constntdev.com`. You create its two databases in hPanel, with my steps | Part A |
| 2 | **SSH is already on (D5). May this computer get a key for it?** It could reach every site on the account, so I use it only for the test address | Yes. The key stays on this computer and is removed at the end of the phase. Whether SSH itself stays on is up to you | Part A |
| 3 | **May the `dineflow` branch be copied to your private GitHub project?** Today it exists only on this computer. That doesn't change `main` or any site | Yes, after one more search for secrets | Now |
| 4 | **May points, stickers and invitations be switched on for a short test** on the test address? | Yes, with made-up customers only, then off again | Part E |
| 5 | **Which mailbox sends the test emails, and to which addresses of yours?** | The mailbox that the live site already uses, with at most 20 emails, to your own Gmail and one other address | Part E |
| 6 | **Should a copy of the backup go to your computer once a week?** | Yes, by hand, with one command. Older than 14 days is deleted there too | Part D |
| 7 | **Hostinger keeps its own backups for about 7 weeks,** longer than the 14 days you approved for ours. Is that all right? | Yes for this demonstration. The privacy wording must then name both. That wording is yours | Part D |
| 8 | **Who may see the test address?** | Anyone with the link, but it isn't published, and ordering is paused outside the tests | Part C |
| 9 | **May a small line "Demonstration business" go on the POS, kitchen, order slip and team pages?** The master plan asks for a clear label. It changes the look a little | Yes, one small line | Part B |
| 10 | **Which devices do you have:** phone, tablet, iPhone, receipt printer and its paper width? | Use what you have. Nothing is bought. The rest is listed as not checked | Part E |
| 11 | **Which problems may be fixed without asking each time?** | As in Phase 10: critical and high ones, and medium ones if the fix is small and changes no rule, look or database | All |
| 12 | **May the free test tools be downloaded?** Firefox 162.0.1 (135 MB), WebKit 27.2 (68 MB), Playwright 1.66.1 (14 MB), Lighthouse 13.9.1 (20 MB) | Yes, from their official sources, outside the project, and removed at the end | Part C |
| 13 | **What happens to the test address afterwards?** | It stays as a demonstration, with ordering paused. The live site and case study stay as they are | Part F |

Approving the plan doesn't approve the parts. After each one you get the result and decide.

## Finished when

- DineFlow works on its own test address, and the live site is unchanged.
- One online order and one counter sale agree from the first tap to the sales report.
- A backup was restored there, and the daily backup and its deleting work.
- V4 and `/sw.js` are good, and the two rare failures have a result.
- Real devices and emails have a result, or are listed as not checked.
- The guides and the list of known limits are written, and everything that must stay off is off.
- The Owner has approved each part.
