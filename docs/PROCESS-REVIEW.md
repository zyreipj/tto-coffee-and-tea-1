# T'TO Coffee and Tea: process review and improvement report

For the Owner. Prepared 19 Nov 2026 by Claude Code (read-only review; nothing in ConstntDev, hosting or this site was changed).

**What this covers.** How T'TO was delivered through CONSTNTDEV from 13 to 19 Nov 2026: what went well, every issue and limitation met, how the Website Development v8 playbook was used, where the process can be combined, reduced or removed, how client approvals can be cut, what contact options to add, and where Claude Code usage went and how to reduce it. A prioritised list of recommendations is at the end (section 7).

**Sources.** `docs/PROJECT-LOG.md` (cited as **S0–S34**, its stage numbers), `docs/DECISIONS.md`, `docs/BUILD-STATUS.md`, `docs/ordering-tasks.json`, `evidence/`, the project Skill; in the ConstntDev repository: `src/lib/playbooks/website-development*.ts` (v8 definition dumped and read task by task), `docs/PLAYBOOKS.md`, `docs/AI-WORKFLOW.md`, `prisma/schema.prisma`, the contact form and `src/lib/mcp/tools.ts`; the Claude Code transcript of the main T'TO session (`78198bae…jsonl`, 77 MB), measured with a script that counted tools, turns and tokens only (no content copied; no secrets quoted). The ConstntDev staging app was not opened for this review.

---

## 1. Summary

T'TO worked. A complete website with pickup ordering, a live staff order screen, owner tools and a daily sales summary went from first inquiry to a signed final confirmation in **7 calendar days (6 working days)**, through every one of the 32 tasks, with 78 automated tests, real staging orders, Lighthouse accessibility 100 and two security reviews (S29, S32, S34). The ConstntDev workflow held up end to end: lead → discovery → quotation with waiver → proposal → acceptance → project → playbook → evidence → reviews → client sign-offs → completion.

The friction was concentrated in five places:

1. **The process has more approval steps than a small project needs.** 32 task reviews (28 of them the Owner approving work Claude Code did on the Owner's account, from S15 recorded as "approved their own work"), 4 client sign-offs plus the proposal and the information pack, and every outgoing email approved in chat. Most of those reviews were a one-word "approve" (S8–S34).
2. **The playbook is website-shaped; T'TO was a web application.** 8 ordering tasks were written by hand (S7b), several generic tasks didn't fit (contact form, domain, production launch, access handover) and had to be bent with removed criteria and "not applicable" notes, because ConstntDev has no not-applicable state (S27, S34).
3. **ConstntDev app defects and silent failures** cost time: unassigned tasks don't save ticks or show the URL field with no message (S29), the "Ask the client" button did nothing (S13), client sign-off ticks team-only criteria (S13, S16, S31), the package task makes the doer claim approval before review (S17), a 160-character evidence limit fails silently (S26), and gates aren't shown until "Send for review" (S28).
4. **Claude Code did ConstntDev work by clicking the web UI**, although ConstntDev already has a developer MCP connection for exactly this (Decision 101: `get_task_brief`, `mark_criterion_met`, `add_evidence`, `submit_for_review`). It was never set up. Browser work was **42% of all context tokens** and ~1,060 model turns, and one shared browser sign-in forced repeated Owner/Mika sign-outs (section 5).
5. **Two security incidents** came from local habits, not the product: a `git commit -a` pushed the real staging DB password and setup key to the private repo (fixed by history rewrite and rotation), and rotating two database passwords at once took both staging sites down (S31).

The biggest single saving available is in Claude Code usage: the whole project ran in **one session for 7 days**, so the median model turn re-read **~500,000 tokens** of context (1.26 billion cached tokens read in total). Splitting the work per stage, using the ConstntDev MCP instead of the browser, and batching approvals would plausibly cut usage by well over half for the next project (section 5).

---

## 2. How T'TO was built

### 2.1 Timeline

Dates are Manila time. All work was in one Claude Code session; 14 Nov had no work.

| Date | Stages | What happened | Tasks done (of 32) |
|---|---|---|---|
| 13 Nov | S0–S7b | Inspection; inquiry through the real `/contact` form; lead; 3 discovery email rounds (01–06); hosting/architecture assessment (PHP 8.3 + MariaDB); quotation Q-2026-0004 with 100% Portfolio waiver; proposal; client asked for changes; v2; acceptance → project `TTO-COFFEE-AND-TEA-1`; v8 playbook + 8 hand-written ordering tasks | 0 |
| 13 Nov | S8–S16 | Kickoff by email (07–10); dev.constntdev.com hub + staging subdomain + DB + private repo; site map; information pack; hosting confirmed; client signed requirements; design direction; page designs v1 → Owner asked for more modern → v2; client signed designs | 9 |
| 15 Nov | S17–S18 | Package (13 docs) completed and approved at `8fe31a0`; coding authorized; foundation built and deployed | 11 |
| 16 Nov | S19–S20 | Accounts and roles; staging config and one-time setup page; menu data and editor | 13 |
| 17 Nov | S21–S27 | Pickup ordering; hours and pause; staff order screen; order status page; daily summary; pages; search basics. **Development complete** | 20 |
| 18 Nov | S28–S29 | Security review (Security tab, 3 findings fixed); Test the site (link crawl, Lighthouse, two browsers, real order) | 22 |
| 19 Nov | S30–S34 | Ordering E2E (31/31); client review on staging (signed by the Owner as Mika); secrets incident and rotation; pre-launch security check (rate-limit fix, 5/5); production prepared then cancelled by Owner decision; Launch and Handover closed with notes; final confirmation; project Completed | 32 |

Planned timeline in ConstntDev was 13 Nov 2026 → 16 Feb 2027 (~13.5 weeks, S7b). Actual elapsed: 7 days, because the client side was simulated and approvals were instant. That is not a realistic client timeline (the case-study plan correctly avoids claiming it), but it does show the **team-side work for a site like this is about 5–6 working days with Claude Code**, so the ~12–13.5-week estimates are almost all client wait time and calendar padding.

### 2.2 What went well

| What | Evidence |
|---|---|
| The full client workflow worked on real features: public form → lead (auto status), discovery with Provided/Proposed/Approved, quotation with waiver and hosting profile, proposal email, client portal accept, project creation, information pack, digital sign-offs, completion | S1–S7, S13, S16, S34 |
| Discovery "Approve all" and superseding entries kept a clean, auditable baseline; the change request at proposal stage became a quotation revision, not scope creep | S3, S5c |
| The package-at-a-commit rule worked: coding was authorized at `8fe31a0`, every build task checked `git diff` against it | S17, S18 |
| Hand-written ordering tasks with criteria, evidence and dependencies drove the build in a sensible order (accounts → menu → ordering → hours → staff screen → status page → summary) | S7b, `docs/ordering-tasks.json` |
| Test discipline: 14 → 78 tests, each task adding its own; staging rechecks after every deploy; "no secrets tracked" test caught the leaked example file before it was committed the first time | S18–S32, S30 |
| Security: CSRF centrally, roles per route, rate limits, CSP, upload checks; Security tab review + pre-launch check found and fixed real issues (`X-Powered-By`, sessions after password reset, missing rate limits) | S19, S28, S32 |
| Design QA was real: overflow measured at 3 widths for every page, contrast computed, 9 v2 defects found and fixed before the client saw it | S15, S15b |
| Honest record keeping: every deviation (setup page, runner location, P4 cleanup placement, timeline) written down with who decided | S19, S25, DECISIONS.md |
| Owner kept control of passwords and hosting writes; Claude Code never saw DB passwords (except the leak) and stopped instead of retrying when a password failed | S9, S19, S34 |

---

## 3. Issues and limitations, by category

Severity: **H** cost a lot of time or created risk; **M** caused rework or workarounds; **L** cosmetic or one-off.

### 3.1 ConstntDev app: bugs and silent failures

| # | Issue | Sev | Evidence | Suggested fix |
|---|---|---|---|---|
| A1 | Unassigned task: criteria ticks don't persist and the evidence form hides the URL field, with no message | H | S29, S31, S32, S33 (every later task had to be assigned first) | Auto-assign tasks to the project lead at plan approval; or show "Assign this task first" and disable ticks |
| A2 | Client portal "What we've agreed" showed internal topics (Budget, Decision makers) to the client | H (privacy) | S5b, Gap 6 | Fixed in a separate session's PR #91 on `zyreipj/constntdev` (hide internal topics); confirm it's merged and deployed |
| A3 | Client sign-off auto-ticks **team** criteria ("Open questions resolved…", "Requested changes made…", "Corrections made") in the client's name and jumps the task to Done, skipping "then the Project Lead marks it done" | M | S13, S16, S31, S34 | Split criteria into client-confirmed and team-confirmed; client signing ticks only the client ones and moves the task to In review |
| A4 | Package task makes the doer tick "The package is approved and the commit … identified" before review can be sent | M | S17 | Make it a reviewer-side check set automatically on approval |
| A5 | Task-page "Ask the client" button did nothing; had to use Client actions → Ask the client for something | M | S13 | Fix or remove the button |
| A6 | Evidence description over 160 characters is refused with only a highlighted field; scripted/fast submits fail silently | M | S26 | Show a counter and an error message; or raise the limit |
| A7 | Gate dependencies (Security tab review, staging release, Launch tab, Handover items) only appear when "Send for review" is pressed | M | S28, S33, S34 | Show each task's gate as a checklist on the task page from the start |
| A8 | No "not applicable" for criteria or evidence; removing a criterion leaves its evidence requirement mandatory | M | S27, S34 | Add Not applicable with a required reason, for both |
| A9 | After "Ask for changes", earlier ticks stay ticked with no prompt to re-check | L | S15b | Clear ticks or ask the doer to re-confirm each |
| A10 | Any internal lead note moves the lead New → Contacted | L | S2, Gap 5 | Only notes marked "contact made" change status |
| A11 | Information-pack hosting item text is generic even when CONSTNTDEV hosts | L | S11 | Tailor the item to the hosting option on the quotation |
| A12 | Hosting tab: "least access" text but no method field for CONSTNTDEV hosting; team notes from the quotation can't be edited and kept the old staging address | L | S12 | Add the field; let notes be edited on the project |
| A13 | AI Development Brief environment section reads app records ("PHP 8.2 or newer", "Email sending"), not the approved package | M | S18 | Generate the environment section from the approved package or let the lead override it |
| A14 | Draft documents came back mostly "Pending Decision" because ConstntDev doesn't store the approved architecture | M | S17 | Store the approved environment/architecture assessment on the project (it already exists as a Hosting profile + Owner decision) |
| A15 | Client portal shows URLs in requests as plain text (the email links them) | L | S16 | Linkify |
| A16 | No way to attach a local file as evidence without a human picking it (screenshots went in as repo links) | M | S14, S21 | Accept evidence files through the developer MCP `add_evidence`, or a URL-fetch from the private repo |
| A17 | Task and stage saves show no confirmation message; Add-task panel off-screen in narrow viewports | L | S7b | Toast on save; responsive panel |
| A18 | Automatic evidence note dated in UTC while the sign-off shows Manila | L | S31 | Use the business time zone everywhere |
| A19 | No "fictional / demonstration" flag on Lead (the `practice` flag hides it) | L | S0 Gap 2 | Add a Demonstration flag at lead level, carried to project and portfolio |

### 3.2 Playbook gaps (Website Development v8)

| # | Gap | Evidence |
|---|---|---|
| P1 | **No web-application / ordering playbook.** v8's Development stage is 3 tasks over ~2 weeks (foundation, pages, form). T'TO needed 8 extra tasks written by hand with criteria, evidence and dependencies, plus +28 days | S7, S7b |
| P2 | **No case-study / demonstration path.** Launch and Handover assume a production deploy, a domain, a client team and access transfer. With the site staying on staging, 6 tasks were closed by replacing criteria and writing "not applicable" notes; gates still forced real items (Launch tab live address, Production check, Handover items) | S33, S34 |
| P3 | **Contact form task assumes email** ("Build the form and the search basics"). T'TO had no email by approved design (P6), so 4 criteria were removed | S27 |
| P4 | **No content step for social and messaging links** (Facebook page, Messenger, Instagram, Google Maps pin, phone/Viber). The site has no Facebook/Messenger link even though Mika's customers already order through Messenger | S3 (Email 02), S11 |
| P5 | **No data-retention / privacy task** for apps holding customer details. P4 (30-day removal) was approved in the package but no task built it until the summary task picked it up | S21, S25 |
| P6 | **No "staff/client test accounts" step.** Passing Mika her café-owner sign-in safely stayed open at the end | S31 |
| P7 | **No database/config step for PHP hosting.** Server `config.php`, setup key, migrations on a host without SSH were invented during the build (one-time setup page) | S19 |
| P8 | **Domain step assumes the client buys a domain**; decision "stay on a CONSTNTDEV address" had to be logged by hand and told to the client | S12, S13 |
| P9 | **Two security tasks overlap** (Security review in Quality, Pre-launch security check in Launch). On a site that launches from the reviewed release, the second mostly re-runs the first | S28, S32 |
| P10 | **The ordering-specific test task duplicated "Test the site"** (both did real orders on staging) | S29, S30 |

### 3.3 Hosting / Hostinger quirks

| # | Quirk | Impact | Evidence |
|---|---|---|---|
| H1 | `hosting_websites_create` accepts one subdomain level, so `project.dev.constntdev.com` needed a `dev.constntdev.com` hub website | Workaround now standard; record it in ConstntDev's staging-address docs (Decision 082 says "still to confirm") | S9 |
| H2 | Hostinger CDN "Checking your browser" bot check blocks headless Chrome/Lighthouse on staging | Lighthouse and two-browser runs had to use the local build; must check it doesn't block PageSpeed, search engines or link previews on live domains | S9, S29 |
| H3 | CDN merges identical simultaneous requests; shared temp folder not writable | Hid the rate-limit fix on first deploy | S32 |
| H4 | File Manager saves that don't land where the site reads; config placed one folder too deep | Several tries to place `config.php` | S19 |
| H5 | No SSH/CLI on this plan for PHP sites | Needed the one-time setup page for migrations, toggled by the Owner 5 times (SETUP_KEY in/out) | S19–S22 |
| H6 | Transient API timeouts and a one-off 503/404 on upload | Retries | S8, S9, S19 |
| H7 | Hostinger re-encodes JPEGs | Harmless, noted | S29 |
| H8 | `private/` (config, counters) isn't in Hostinger's daily backups | Config must be rebuildable from example + Owner's password | S33 |

### 3.4 Process and approval friction

| # | Friction | Evidence |
|---|---|---|
| F1 | **Self-approval on every task.** The Owner's account did the work (through Claude Code) and the Owner approved it, 28 times (every task not signed by the client), each a chat round-trip plus a click in the app | S8–S34 ("approved their own work") |
| F2 | **Every outgoing email approved in chat**, including routine discovery and kickoff emails: 5 emails from CONSTNTDEV (01, 03, 05, 07, 09) and 4 client-action request texts (requirements, designs, staging review, final confirmation) | S2–S16 |
| F3 | **Six client touchpoints for a small site**: proposal (twice, after changes), information pack, requirements sign-off, design sign-off, staging review sign-off, final confirmation. Requirements sign-off repeated what the accepted proposal already said ("What we'll build"), and final confirmation repeated the staging review when nothing changed after it | S5–S6, S11, S13, S16, S31, S34 |
| F4 | **Role-play sign-in juggling.** Acting as Mika needed her password and replaced the Owner's session in the shared browser pane; the Owner had to sign in again at least 8 times | S5b, S6, S11, S13, S16, S17, S31, S34 |
| F5 | **SETUP_KEY toggling** by the Owner for every migration (5 times) | S19–S22 |
| F6 | **Task order forced by dependencies** that weren't obvious ("Client review" waited for the hand-added "Test ordering end to end") | S30 |
| F7 | **Confusion from simulated roles**: the Owner signed as Mika while Claude Code was investigating, which looked like a ConstntDev bug and triggered a DB export to investigate | S31 |
| F8 | **Case-study decision came late** (after production website was created), so a website had to be created and deleted | S33, S34 |

### 3.5 Claude Code tooling

| # | Issue | Evidence |
|---|---|---|
| T1 | ConstntDev developer MCP (Decision 101) never connected; all task work (ticks, evidence, send for review, client actions) done by clicking the web UI | Transcript: 0 ConstntDev MCP calls; 214 browser calls to staging.constntdev.com; `docs/AI-WORKFLOW.md` |
| T2 | Browser pane: one cookie jar for the whole pane, so Owner and Mika can't be signed in at once; pane restarts lost the session | S5b, S17 |
| T3 | Browser pane has no file picker; headless browsers can't size below ~500 px | S14, S15, S21 |
| T4 | Scripted form submits sometimes didn't register; reloading too soon lost a press | S23, S25 |
| T5 | Windows PowerShell 5 quirks: BOM on piped passwords, `₱` garbled, `$b` expanded by the outer shell, alias clashes. 26 of 160 PowerShell calls errored (16%) | S19, S20, S30; transcript |
| T6 | AVG antivirus deleted `run.php` and the dev router; names refused | S18, S19 |
| T7 | PHP built-in server is single-threaded (two polling tabs stalled a stylesheet 19 s) | S24 |
| T8 | Claude Code wrongly said it had no password for Mika's client area (it existed since S5b) | S31 |

### 3.6 Security incidents

| # | Incident | What closed it | Lesson |
|---|---|---|---|
| X1 | **`git commit -a`** on a log commit took `scripts/config.example.php`, which held the real staging DB password and setup key, and pushed it | Example restored; last 3 commits rebuilt and force-pushed; Owner rotated the DB password and removed SETUP_KEY | Never `commit -a`; stage named files; add a pre-commit secret scan hook (the repo's own "no secrets tracked" test already caught the file once) (S30, S31) |
| X2 | Real staging values typed into the **example** config in the working copy | Caught by the tests | Keep real config only outside the repo; make example files read-only or template-generated (S30) |
| X3 | **Rotation outage**: new password mismatch took T'TO Home/Menu/Order to 500 (hours silently fell back to defaults, hiding it), and ConstntDev's own DB password was changed in the same session, taking every `/app` page down | Owner corrected both | Rotate one system at a time with a recheck script ready; fail visibly when the DB is down (S31) |
| X4 | **Secrets in commands.** In 4 shell commands a JWT-style key was assigned inline, so it now sits in the session transcript | — | Scripts should read keys from `%USERPROFILE%\.constntdev-secrets\` inside the script, never as a literal in the command (transcript scan) |
| X5 | Mail API token and stored test passwords still exist after the project | Open | Revoke the "TTO dogfood" Mail API token (S2) and delete the outdated `tto-mika-staging-client-password` (S34) |

---

## 4. Playbook use (Website Development v8, 24 tasks + 8 hand-added)

### 4.1 Task by task

Legend: **Followed** = done as written; **Partly** = done, some criteria removed or bent; **Replaced** = closed with a note under the case-study decision; **Auto** = completed by a ConstntDev event, no real work.

| Stage | Task (reviewer) | How it was used | Notes / evidence |
|---|---|---|---|
| Planning | Hold the kickoff (Lead) | Followed | By email, not a call (S8) |
| | Set up the workspace and staging (Lead) | Followed | Hub workaround (S9) |
| | Plan the pages and the timeline (Lead) | Followed | S10 |
| | Collect content and brand assets (Lead) | Followed, mostly Auto | Evidence came from the pack answer automatically (S11) |
| | Confirm the hosting and arrange access (Lead) | Partly / near-Auto | One button on the Hosting tab + pack answer; access not applicable (S12) |
| | Confirm the requirements with the client (Client) | Followed | Repeated what the accepted proposal said, plus the no-domain decision (S13) |
| Design | Set the design direction (Lead) | Followed | S14 |
| | Design the pages (Lead) | Followed, 2 rounds | v1 rejected by the Owner as not modern enough (S15b). The Skill's design phase and the design skills weren't used until v2 |
| | Design review with the client (Client) | Followed | Designs published to staging `/design/` because client actions take no attachments (S16) |
| | Prepare the package and authorize coding (Lead) | Followed, with a workaround | 15 criteria; doer had to tick "approved" before review (S17) |
| Development | Build the foundation (Lead) | Followed | S18 |
| | Build the pages (Lead) | Followed | Done last, after ordering, because pages read the menu from the DB (S26) |
| | Build the form and the search basics (Lead) | Partly | Form criteria removed: no email by design (S27) |
| | *+ Build staff and owner accounts and permissions* | Added | S19 |
| | *+ Build the menu data and the owner's menu editor* | Added | S20 |
| | *+ Build pickup ordering* | Added | S21 |
| | *+ Build opening hours and the pause-ordering switch* | Added | S22 |
| | *+ Build the staff order screen* | Added | S23 |
| | *+ Build the customer order status page* | Added | S24 |
| | *+ Build the daily orders and sales summary* | Added | Also carried P4 retention (S25) |
| Quality | Security review (Owner) | Followed | Needed the Security tab first (S28) |
| | Test the site (Lead) | Followed | S29 |
| | *+ Test ordering end to end* | Added | Overlapped with Test the site (S30) |
| | Client review on staging (Client) | Followed | Signed by the Owner as Mika (S31) |
| Launch | Pre-launch security check (Owner) | Followed | Found the real rate-limit gap (S32) |
| | Prepare production and re-check the hosting (Lead) | Partly → Replaced | Production site created then dropped by Owner decision (S33) |
| | Go live and check the live site (Owner) | Replaced | Staging recorded as the live site; production check run on it (S34) |
| Handover | Write the client guide (Lead) | Followed (short) | S34 |
| | Write the technical notes (Lead) | Followed (short) | S34 |
| | Hand over access (Owner) | Replaced | All 3 checklist items not applicable (S34) |
| | Walk the client through the site (Lead) | Replaced | No session; points to the guide (S34) |
| | Final confirmation (Client) | Followed | Signed by the Owner as Mika (S34) |

**Count:** of the 24 v8 tasks, 17 followed as written, 4 partly, 3 replaced; 8 tasks added. Every task was completed and every review recorded; the Owner's instruction "so we still follow the playbook" was met (S33, S34).

### 4.2 What's missing

1. **A Web Application playbook** (or a "web app" add-on module to Website Development). The 8 T'TO tasks in `docs/ordering-tasks.json` are a ready first draft: accounts and roles → data and admin editor → core customer flow → business rules (hours/pause) → staff operations screen → customer status page → reporting → end-to-end test. Add data retention, test accounts, and DB/config/migrations on hosting as standard tasks (P5–P7).
2. **A Demonstration / case-study path**: a project option that swaps Launch + Handover for "Publish as a case study" (keep on the staging/showcase address, noindex, sample details labelled, no access handover, no domain), so the gates expect it instead of being satisfied by notes (P2).
3. **Contact and social links as a content item** (see section 4.4).
4. **A "Not applicable, with reason"** state on criteria and evidence (A8).
5. **A conditional contact-form task**: "Build the contact form" only when the site map has one; the search-basics part stays (P3).

### 4.3 What's redundant or could be automatic

| Today | Why it's redundant | Suggestion |
|---|---|---|
| Collect content and brand assets | Its evidence is the information-pack answer, added automatically | Complete automatically when the pack item is marked done, with an asset-inventory link as optional extra |
| Confirm the hosting and arrange access | One button on the Hosting tab; for CONSTNTDEV hosting there is no access to arrange | Make it a gate on the package task, not a separate task, when CONSTNTDEV hosts |
| Set the design direction + Design the pages | Two Owner reviews for one design deliverable; v1 rework happened anyway | One task "Design the site" with direction as its first criterion |
| Confirm the requirements with the client | Repeats the accepted proposal's "What we'll build" + site map | Fold into design review (see 4.5) or auto-complete when the proposal includes the site map and nothing changed |
| Pre-launch security check, when launching the reviewed release | Re-checks what Security review checked | Run as a delta check (only what changed since the security review) |
| Test ordering end to end (hand-added) and Test the site | Both ran real orders on staging | One "Test the site" with app-specific test areas |
| Write the client guide + Walk the client through the site | The walk-through uses the guide | One task: "Guide and walk-through" |
| Write the technical notes + Hand over access | Same audience (whoever maintains it) and same Handover tab | One task when CONSTNTDEV keeps hosting |
| Final confirmation, when nothing changed since the staging review | Client signs twice for the same site | Bundle with the client guide: "Here's your guide; confirm everything is delivered" |

With these, a small website goes from **24 tasks to about 17**, and a web app like T'TO from **32 to about 25**, with no loss of evidence.

### 4.4 Contact information to add (Facebook Messenger and others)

What exists today: the public inquiry form takes an optional phone and an optional **Messenger** link or name (validated to facebook.com, m.me or messenger.com), and both are carried to the Lead and the Client contact (`src/app/(site)/contact/schema.ts`, `prisma/schema.prisma` Lead.messenger and ClientContact.messenger, Decision 069). What's missing:

| Where | Add | Why |
|---|---|---|
| **CONSTNTDEV public site** (footer, `/contact`, About) | Messenger link (`m.me/<page>`), Facebook page, a phone/Viber number, office hours; the site shows only inquire@ today | Philippine SMB owners like Mika already work through Messenger and phone (S3 Email 02: "less Messenger/phone time") |
| **Inquiry form** | A **preferred contact method** choice (Email / Messenger / Phone or Viber / WhatsApp) and best time to reach; Viber and WhatsApp fields | Mika's preference ("prefers email, afternoon calls") was only free text (S3) |
| **Lead and Client contact** | Preferred channel + Viber/WhatsApp; shown at the top of the lead page with one-tap links (m.me, tel:, viber://) | Faster first contact; Stage 2 had to ask for a phone number by email |
| **Emails to clients** (layout footer) and **client portal** help panel | "Message us on Messenger" and phone alongside inquire@ | Clients answer faster on the channel they use; today the client guide's help is email only (S34) |
| **Handover support details** | Messenger + phone + email, response hours | Same |
| **Client projects: information pack and playbook** | A content item "Contact and social links": Facebook page, Messenger, Instagram, TikTok, Google Maps pin, phone, Viber/WhatsApp, email | T'TO's site has no Facebook/Messenger link at all (S11 decision for a fictional café), and real cafés will want one |
| **Client site templates** (café/restaurant sites) | "Message us on Messenger" and click-to-call on Contact/Visit, and on the order confirmation page ("Questions about your order?") | Customers who used to order on Messenger have a familiar fallback |

Note: sending ConstntDev notifications **through** Messenger needs the Meta platform API and a business page review; record it as a later idea, not part of this change.

### 4.5 Reducing and bundling client approvals

Current client touchpoints on T'TO: proposal accept (2 rounds), information pack, requirements sign-off, design sign-off, staging review sign-off, final confirmation = **6** (S5–S34).

Proposed for small and medium projects, **3 sign-offs + 1 form**:

| # | Touchpoint | Bundles | Why it's safe |
|---|---|---|---|
| 1 | **Accept the proposal** (already exists) — include the draft site map in "What we'll build" | Proposal + requirements confirmation | The requirements sign-off on T'TO repeated the proposal; anything that changes after acceptance is still a change request |
| 2 | **Information pack** (form, not a sign-off) — sent at acceptance | Content + hosting + contact/social links | Already automatic |
| 3 | **Approve the designs and the plan** | Design review + page text + photo choices + site map final + timeline | Mika approved designs and text in one go anyway (S16); one review "when changes cost least" |
| 4 | **Approve the website for launch, and confirm it's complete** | Staging review + final confirmation, with the client guide attached; a second confirmation only if corrections were made after the review | On T'TO nothing changed between the two (S31, S34) |

Also:
- **Client-signed tasks should land in In review, not Done**, so the team criteria are checked by the team (A3). This keeps the safety while removing client steps.
- **Large projects** keep the separate requirements sign-off (configure per playbook: a `bundleRequirementsWithProposal` option).
- **Owner-side approvals**: let tasks reviewed by the Project Lead be **batch-approved at stage end** ("Approve 6 tasks in Planning"), and when the doer and the reviewer are the same person, show "self-review" with a confirmation instead of a separate round-trip. Keep Owner-reviewed tasks (security, go-live, access) individual.
- **Routine emails**: a standing approval for template emails (discovery follow-ups, kickoff, notices), with only proposals, prices, scope and first contact approved one by one.

---

## 5. Claude Code usage

### 5.1 Where usage went (main T'TO session, 13–19 Nov)

Measured from the session transcript (counts and token totals only).

| Measure | Value |
|---|---|
| Sessions | **1** for the whole project (3 automatic compactions), plus the case-study and this review session |
| Model turns (API calls) | **2,509** |
| Owner messages | 121 (about 38 were short "approve/yes/continue"; ~16 were sign-in related) |
| Questions asked via the question dialog | 36 |
| Output tokens | 1.70 million |
| Context read from cache | **1.26 billion** tokens (cache writes 7.5 million) |
| Context per turn | median **~497k**, 90th percentile ~838k, max ~967k tokens |
| Tool calls | ~3,600 |

**Context tokens by what the turn was doing** (each turn's whole context counted against its first tool):

| Activity | Turns | Share of context tokens |
|---|---|---|
| Browser (ConstntDev UI, staging site, GitHub, local preview) | 1,063 | **42%** |
| Shell (scripts, curl checks, git, deploys, tests) | 665 | 26% |
| App plan / wrap-up / questions | 399 | 16% |
| File read/write/edit | 188 | 8% |
| Text only | 126 | 5% |
| Hostinger API | 60 | 3% |

**Browser detail.** 556 JavaScript calls, 367 find, 263 batches, 261 navigations, 240 direct computer actions; inside batches: 223 waits (≈500 s), ~330 clicks, 174 form fills, 156 finds, 120 screenshots. 214 browser calls went to `staging.constntdev.com` (task ticks, evidence, client actions, sign-ins), 131 tool results were sign-in/login pages, and 78 results carried "Something went wrong" (mostly the rotation outage).

**Skills.** Invoked: `ui-ux-pro-max` and `frontend-design` (once each, for design v2, S15b). The `constntdev-project-builder` Skill was read as a file (CLAUDE.md points to it) but never invoked through the Skill tool. **Not used but relevant:** `fewer-permission-prompts` (permission round-trips), `security-review` (Stage 28 was done by hand), `code-review`, `simplify`, `run` (launching the app), `dataviz` (summary charts), `brand`/`design-system` (tokens), `explain-usage` (this section). Also not used: ConstntDev's own developer MCP (`get_task_brief`, `mark_criterion_met`, `add_evidence`, `submit_for_review`, `get_draft_documents`) and the project kit `CONSTNTDEV.md`.

### 5.2 Why it was expensive

1. **One 7-day session.** Every turn carried the whole history (median ~0.5M tokens). Cost scales with turns × context, so the same 2,500 turns in per-stage sessions of ~100–150k context would read roughly a quarter of the tokens.
2. **The ConstntDev UI was driven by hand.** Clicking, waiting, finding fields and re-checking saves (because saves give no message, A17, and unassigned tasks fail silently, A1) is many small turns, each carrying the full context. The MCP does the same work in one call per action.
3. **Role switching in one browser** (Owner ↔ Mika) caused sign-in pages, restarts and re-sign-ins (F4, T2).
4. **Approval round-trips.** ~38 short approvals and 36 question dialogs each end a turn and restart it with full context.
5. **Retries on Windows quirks** (16% PowerShell error rate, BOM, encoding, aliases), and repeated staging recheck scripts written inline instead of reused.

### 5.3 How to reduce it

| Action | Expected effect |
|---|---|
| **Connect the ConstntDev developer MCP** (Account → Developer access → `claude mcp add …`) and add the project kit `CONSTNTDEV.md`. Use it for briefs, criteria, evidence and send-for-review; keep the browser only for client-portal role play and visual checks | Removes most of the 214 app-UI browser calls and their waits; fewer silent failures (the API returns errors) |
| **One session per stage (or per 2–4 tasks)**, started fresh with a short hand-off: CLAUDE.md + the last PROJECT-LOG stage + the task brief | Context per turn drops from ~500k to ~100–150k; the biggest single saving |
| **Batch approvals**: approve a stage's Lead-reviewed tasks together; standing approval for template emails | Cuts ~30–40 turn restarts per project |
| **A "client preview" in ConstntDev** (Owner views the portal as the client, read-only) and a separate browser for client sign-off (Claude in Chrome or a second profile) | No more Owner sign-outs; no test password handling |
| **Reusable scripts in the repo**: `scripts/deploy-staging`, `scripts/recheck-staging` (pages, prices, roles, CSRF, headers), `scripts/e2e-staging`, all reading secrets from the secrets folder | Fewer inline commands, fewer retries, no secrets in transcripts |
| **Prefer Bash/Python with ASCII over Windows PowerShell 5** for scripts; or install PowerShell 7 | Avoids the BOM/encoding/alias class of errors (26 failed calls) |
| **Run `fewer-permission-prompts`** once on this project | Fewer permission stops |
| **Use subagents with a cheaper model for read-only sweeps** (link crawls, rechecks, transcript or code searches) | Keeps big outputs out of the main context |
| **Lower effort for routine steps** (form filling, recheck runs), high effort for design and security | Fewer thinking tokens where they don't help |
| **Fix A1, A6, A7, A17 in ConstntDev** | Removes "did it save?" verification loops |

---

## 6. Overall review: other observations

- **The simulated-client model works for dogfooding but needs guard rails.** Claude Code played Mika for most of the run; the Owner played her for the last two sign-offs. Write down at the start who plays the client for each sign-off, so nobody mistakes a sign-off for a bug (F7).
- **Decide the project type at setup** (client / demonstration / case study). T'TO's case-study decision at S33 cost a production website create-and-delete and six bent tasks.
- **Estimates vs reality.** Team work was ~6 working days; the plan said ~13.5 weeks. For realistic quotes, separate "team effort" from "client wait time" in the timeline.
- **The ConstntDev "lessons learned" note on the completed project** (S34) already lists the main points; this report expands them with evidence.
- **Housekeeping still open:** revoke the T'TO Mail API token (S2); delete the outdated stored Mika password (S34); confirm PR #91 (internal topics) is merged and deployed; the old `migrations/run.php` and static `robots.txt` remain on staging (harmless, S19, S28).
- **Documentation volume.** PROJECT-LOG.md is ~1,200 lines and was re-read as context. Keep it, but add a one-screen "current state" at the top so a fresh session needs only that.

---

## 7. Prioritised recommendations

### Quick wins (days, low risk)

| # | Recommendation | Benefit | Ref |
|---|---|---|---|
| 1 | Connect the ConstntDev developer MCP and use the project kit for the next project | Largest cut in browser clicking and silent failures | T1, 5.3 |
| 2 | One Claude Code session per stage, with a short hand-off note | Roughly a quarter of the context tokens for the same work | 5.2 |
| 3 | Pre-commit hook: block staged files matching secret patterns; keep "stage named files only" | Prevents a repeat of X1 | X1, X2 |
| 4 | Auto-assign every task to the project lead at plan approval | Ends the unassigned-task silent failure | A1 |
| 5 | Show gate requirements on the task page; show errors for evidence length; toast on save | Fewer "did it save?" loops | A6, A7, A17 |
| 6 | Revoke the T'TO Mail API token; delete the outdated stored password; confirm PR #91 is live | Closes open security items | X5, A2 |
| 7 | Add Messenger, Facebook page and phone/Viber to the CONSTNTDEV footer and `/contact`, and to the email footer and portal help | Clients reach CONSTNTDEV on the channel they use | 4.4 |
| 8 | Rotate one system at a time, with a recheck script ready | No double outage | X3 |
| 9 | Run `fewer-permission-prompts`; prefer Bash/Python scripts over PowerShell 5 | Fewer stops and retries | T5 |

### Medium changes (a ConstntDev release each)

| # | Recommendation | Benefit | Ref |
|---|---|---|---|
| 10 | Client sign-off ticks only client criteria and moves the task to In review | Team checks stay with the team | A3 |
| 11 | "Not applicable, with reason" for criteria and evidence | Honest records without deleting criteria | A8 |
| 12 | Package approval criterion set by the reviewer's approval | No pre-claiming approval | A4 |
| 13 | Batch approval of Lead-reviewed tasks at stage end; standing approval for template emails | ~30 fewer approval round-trips per project | F1, F2 |
| 14 | Owner "view as client" portal preview | No test passwords, no session juggling | F4, T2 |
| 15 | Preferred contact method + Viber/WhatsApp on inquiry, lead and client contact, with one-tap links | Faster first contact | 4.4 |
| 16 | Information-pack item "Contact and social links"; hosting item tailored to the hosting option | Complete content at the start | P4, A11 |
| 17 | Brief and draft documents read the approved architecture/environment | Fewer "Pending Decision" gaps; correct brief | A13, A14 |

### Larger changes (playbook versions)

| # | Recommendation | Benefit | Ref |
|---|---|---|---|
| 18 | **Website Development v9**: merge the redundant pairs in 4.3 (≈24 → 17 tasks); conditional contact-form task; delta pre-launch check | Less admin per project with the same evidence | 4.3 |
| 19 | **Client approvals bundled to 3 sign-offs + 1 form** (proposal incl. site map; designs and plan; launch and completion) | Half the client touchpoints | 4.5 |
| 20 | **Web Application playbook (or add-on)** from T'TO's 8 ordering tasks plus data retention, test accounts, DB/config/migrations | No hand-written tasks for the next app | P1, P5–P7 |
| 21 | **Demonstration / case-study path** at project setup | No bent Launch/Handover tasks; decided up front | P2, F8 |
| 22 | Demonstration flag on Lead, carried to project and portfolio | Clean classification | A19 |

---

*Read-only review. No code, settings, data or hosting were changed in ConstntDev, on Hostinger or on the T'TO site. This file is not committed.*
