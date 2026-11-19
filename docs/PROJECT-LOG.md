# T'TO Coffee and Tea — Project Execution Log

Concept Project / Demonstration Business. Fictional portfolio dogfooding run of CONSTNTDEV.

Source of truth for business facts: `../TTO_Coffee_and_Tea_Business_Profile.docx` (not modified). This log records workflow progress only; it does not restate the profile.

---

## Stage 0 — Inspection (2026-11-13)

**Current Role:** Constant Development (preparation); no customer action yet.

**Objective:** Inspect the business reference, assets, ConstntDev platform and hosting before the first inquiry.

### Business reference — key points extracted

- Business: T'TO Coffee and Tea, Santa Rosa, Laguna, PH; EST 2021; one location; ~5 staff; owner Mika Santos (Owner / Managing Partner).
- Email in profile is `mika@tto.example` — a reserved placeholder; the profile says to replace it with a controlled test email before any real form submission. **No phone number, address, hours or social links are given** (open items, not to be invented).
- Menu baseline: 25 items — 10 drinks (₱110–₱180), 3 coffee beans 250g (₱350–₱420), 4 tea bags 10s (₱180–₱210), 8 pastries (₱75–₱165).
- Brand: Tito mascot (French uncle, mustache, original black hat, mug; no salakot); coffee brown, cream, muted gold, botanical green.
- Section 4 holds the approved first-inquiry wording; Section 9 the discovery questions; Section 10 says no project/PROJECTCODE at lead stage.

### Assets

| Folder | Files | Notes |
|---|---|---|
| `images/logo` | 2 PNG | Horizontal lockup (2172×724, emblem left + wordmark right) and stacked badge emblem. Both show the approved black hat, EST 2021. Raster only — no vector source yet. |
| `images/menu` | 25 PNG | One image per menu item (all 25 matched by name). Drinks 1254×1254, unbranded (no Bean & Bloom visible). Coffee bags 1024×1536, tea boxes 1199×1312, pastries 1536×1024 — all T'TO-branded. ~2.3–2.7 MB each: need web-optimised derivatives at build time. |

Filename vs menu name mismatches to map during build (not errors): "Brown Sugar Iced Latte" → Brown Sugar Latte; "Steaming Americano" → Café Americano; "Decadent Chocolate Mocha" → Café Mocha; "Layered Iced Matcha Latte" → Matcha Latte; "Layered Strawberry Matcha Latte" → Strawberry Matcha; "Decadent Chocolate Frappe" → Chocolate Cream Frappe; "Golden Almond Danish" → Almond Danish; "Warm Butter Croissant" → Butter Croissant.

### ConstntDev platform

- Repo: `D:\Projects\WebDev\constntdev` (Next.js 16, Prisma 7, MariaDB). Docs index `docs/README.md`.
- **Production LIVE:** `https://app.constntdev.com` (constntdev.com redirects). **Staging:** `https://staging.constntdev.com` (made-up records only, per `docs/DEPLOYMENT.md` §1).
- Public form `/contact` is live: 4-step guided form (service → need → details → name, email, optional phone, organization, optional Messenger). Submitting creates an `Inquiry` **and** a `Lead` (source WEBSITE, status NEW) automatically, notifies the Owner, and **emails a receipt to the address entered**.
- Back office `/app` requires sign-in — not signed in in the browser pane.
- Existing modules (schema): Lead + InfoEntry (Provided/Proposed/Approved), Client, Quotation (versioned, with **waiver reason PORTFOLIO**, Owner-approved), Proposal, Project, Playbooks, Tasks, ChangeRequest, Evidence, StagingRelease, Payments, Handover, PortfolioProject (types CLIENT / INTERNAL / **DEMONSTRATION** / **CONCEPT**), CaseStudy.

### Gaps found (not bypassed)

1. **No DineFlow anywhere** — not a Solution on the public site (published: Websites, Web applications, Business systems, Continuous development) and not a Playbook. Only Playbook family: Website Development (v1–v7).
2. **No "fictional / demonstration" flag on Lead.** The `practice` flag is for training projects and hides the lead from leads/quotations, so it is not appropriate. Classification would have to be recorded as a lead note / Provided-info entry.
3. Production is documented as "real clients and real data"; staging as "made-up records only". A fictional customer conflicts with one or the other — needs an Owner decision.

### Hosting (preliminary, read-only)

- Hostinger account `u786398934`, Business plan (per `docs/DEPLOYMENT.md`), 8 websites incl. `app.` and `staging.constntdev.com` (both Node.js). MariaDB 11.8.9 verified on staging.
- DNS for constntdev.com is on Hostinger nameservers (`ns1/ns2.dns-parking.com`).
- `ttocoffeeandtea.dev.staging.constntdev.com` does **not** exist yet (NXDOMAIN). Full environment assessment and architecture proposal are due before development (later stage).

### Prepared inquiry (Mika Santos) — from profile Section 4

- Service: closest published option (Web applications or Websites; choose from the live options at submission time).
- Need: from the live options for that service.
- Details: the Section 4 "Brief description of need" text, verbatim.
- Name: Mika Santos · Organization: T'TO Coffee and Tea · Phone: blank (none in profile) · Messenger: blank.
- Email: **pending — controlled test address required.**

**Verification:** inspection only; no records created.
**Next Stage:** Stage 1 — Customer inquiry and lead verification.

### Owner decisions (2026-11-13)

- **Environment:** run the whole workflow on **staging** (`staging.constntdev.com`); transfer to production once everything is done.
- **Mika's controlled test email:** `yuth.tto@constntdev.com` (existing mailbox).

---

## Stage 1 — Customer inquiry and lead creation (2026-11-13) — COMPLETE (verified)

**Current Role:** Customer (Mika Santos) → Constant Development.

**Objective:** Submit the first inquiry through the real public form and verify the lead.

**Actions Completed (Customer):**
- Submitted `https://staging.constntdev.com/contact`: Service **Websites** → Need **Business websites** (closest option a non-technical café owner would pick; online ordering is described in Details). Details = profile Section 4 business description + brief need + preferred contact. Name Mika Santos, email yuth.tto@constntdev.com, organization T'TO Coffee and Tea; phone and Messenger left blank (not in profile). Honeypot untouched.
- Site response: "Thank you. Your inquiry has been received." A receipt email should go to the test mailbox.

**System Records Created or Updated (staging):**
- Lead `cmwdxi4sq0001z83ccw80tzkv` — `/app/leads/cmwdxi4sq0001z83ccw80tzkv`. The only T'TO lead (no duplicate).
- Internal note added (Owner, 2026-11-13): classification = fictional portfolio demonstration / concept project; Food & Beverage; small; operating; interest Website + Online Ordering; test-mailbox and source-of-truth pointers.

**Verification (Owner, signed in):**

| Check | Result |
|---|---|
| Contact name | Mika Santos ✔ |
| Email | yuth.tto@constntdev.com ✔ |
| Organization | T'TO Coffee and Tea ✔ |
| Source | Website inquiry (WEBSITE) ✔ |
| Status | New ✔ |
| Interested in | Websites ✔ (service chosen on the form) |
| Initial request | Saved as **Provided**, not approved ✔ |
| Phone / Messenger / Website | blank (not supplied) ✔ |
| Assigned to | Unassigned (to set at initial contact) |
| Fictional classification | Internal note ✔ (no dedicated field — Gap 2) |
| Receipt to Mika | Hostinger outbound log: Delivered 19:16:22Z, landed in INBOX ✔ |
| Owner notification | Delivered to inquire@constntdev.com and the Owner's Gmail, 19:16:21–30Z ✔ |

Discovery panel shows 0 of 6 essentials approved; still to find out: Goals, What's needed, Timing, How we'll know it worked, Hosting.

**Outstanding Items:** assign the lead; set a follow-up; initial contact.

**Blockers:** none.

**Next Stage:** Stage 2 — Lead review and initial contact (Standard Client Discovery Playbook).

---

## Stage 2 — Lead review and initial contact (2026-11-13) — CONTACT MADE, waiting for customer reply

**Current Role:** Constant Development (Owner).

**Objective:** Review the lead, make first contact, start progressive discovery.

**How ConstntDev actually does this (verified in code + in-app guide `inquiries-leads-and-discovery`):**
- At lead stage there is **no in-app email**; the in-app client email with approval (Decision 077) exists only on projects. The first reply goes from the inquire@ mailbox, and the contact is recorded as a lead note.
- Lead status moves automatically: New → Contacted on the **first note**, → In discovery on the first discovery entry.
- Discovery = the six essential topics on the lead (Initial request, Goals, What's needed, Timing, How we'll know it worked, Hosting) plus optional topics; entries are Provided / Proposed / Approved, never edited. There is **no separate "Standard Client Discovery Playbook" record** in the system (Gap 4).

**Owner decisions (2026-11-13):** send email through a Hostinger Mail API token; sign as "Paul, CONSTNTDEV"; every ConstntDev email is shown to the Owner before sending.

**Actions Completed:**
- Assigned the lead to the Owner (PAUL JAMES CONSTANTINO).
- Email 01 drafted → approved by the Owner in chat → **sent** 19:26:54Z from inquire@ to yuth.tto@ ("Re: your inquiry to CONSTNTDEV"); confirmed in inquire@ Sent and Mika's INBOX. Copy: `docs/emails/01-initial-reply-to-mika.md`. Asks 4 questions mapped to essentials (Goals/Success, What's needed, Timing, Hosting); offers a call; asks for a phone number.
- First-contact note added → status **Contacted (automatic, 3:27 AM)**.
- Next follow-up: **16 Nov 2026** — "Check Mika's reply to first email; book discovery call" (Owner).

**Correction made:** the Stage 1 classification note had already auto-moved the lead to Contacted at 3:18 AM before any contact. I set it back to **New** at 3:21 AM (activity history keeps both). **Finding (Gap 5):** any internal note — even a purely internal one — counts as "contacted". Possible improvement for ConstntDev: only a note marked as contact should change the status. Recorded here; not changed (out of scope).

**Tooling:** `tools/mail.py` (send/list/read through the Hostinger Mail API). Token "TTO dogfood - inquire + yuth.tto (Claude)", id `01a1d136-…`, scoped to those two mailboxes only, stored at `%USERPROFILE%\.constntdev-secrets\tto-mail-api-token` (outside every repo). Revoke it in hPanel → Emails → Agentic Mail → API access when the run ends.

**System Records Created or Updated (staging lead `cmwdxi4sq0001z83ccw80tzkv`):** assignee; 1 note; status New → Contacted; follow-up.

**Verification:** status, note, follow-up and activity read back from the page; email confirmed in both mailboxes.

**Outstanding:** Mika's reply (customer role) → record answers as **Provided** discovery entries → lead moves to In discovery.

**Blockers:** none.

**Next Stage:** Stage 3 — Discovery (customer answers, Owner records).

---

## Stage 3 — Discovery (2026-11-13) — ROUND 1 RECORDED, round 2 sent, waiting for customer

**Current Role:** Customer (Mika Santos) → Constant Development (Owner).

**Objective:** Collect discovery progressively; record customer answers as Provided; keep suggestions as Proposed; approve nothing yet.

**Actions Completed:**
- *Customer:* Mika replied to Email 01 (Email 02, sent 19:32:28Z from yuth.tto@, threaded). Answers drawn from the business profile plus plausible café context, flagged as fictional customer statements: goals (less Messenger/phone time, fewer missed orders, one order list, daily sales view), pickup first (delivery via own riders today; no table ordering), no fixed date (early 2027 fine), no website/domain (Facebook page only; wants hosting advice), prefers email, afternoon calls possible. **No phone number given** (not in profile; not invented).
- *Owner:* read the reply in inquire@ (uid 15); recorded 6 **Provided** discovery entries — Goals, What's needed, Timing, How we'll know it worked, Hosting, Current situation (source "Mika's email reply, 13 Nov 2026 (Email 02)"). Lead moved **Contacted → In discovery** automatically on the first entry (3:33 AM).
- *Owner:* Email 03 (round 2) drafted → Owner approved → sent 19:35:10Z, threaded; delivered (Mika uid 4). Asks: menu/prices/drink options, payments, team roles, café details, rough budget; requests logo and photos.
- Progress note added; follow-up moved to **17 Nov 2026** — "Check Mika's round-2 answers".

**System Records (staging lead):** 6 InfoEntry (PROVIDED), 1 note, status DISCOVERY, follow-up updated. Discovery panel: **0 of 6 essentials approved · 7 waiting for a decision** — deliberately nothing approved until round 2 is in and the picture is confirmed back to the customer.

**Customer-provided vs internal (kept separate):**
- Provided: everything in the 6 entries above + the initial request.
- Proposed (CONSTNTDEV suggestion, not yet recorded as an entry, not agreed): pickup ordering first, delivery later.
- Open: menu variants/add-ons, payments, staff roles, address/hours/phone/Facebook, budget, decision maker, policies (cancellation/refund), allergens, tax/service charge.

**Verification:** all entries, note, status and follow-up read back from the lead page; both emails confirmed in the receiving mailbox.

**Blockers:** none.

**Next:** Mika's round-2 reply (customer) → record Provided entries (Content and assets, Systems to connect, People who will use it, Budget, Decision makers) → summarise and confirm back → approve essentials → quotation.

### Stage 3 — round 2 and summary (2026-11-13)

**Actions Completed:**
- *Customer:* Mika replied (Email 04, 19:40:42Z) with the full menu and prices (copied exactly from profile Section 5 — 25 items, all ₱ values verified intact on receipt) and both logo files attached. Drink options: one size; most coffee/matcha hot or iced at the same price; cold brew iced only; frappe blended; oat milk / extra shot cost extra (amounts to follow). Pastries sell out → wants sold-out marking. Payments today: cash + GCash; pay at pickup to start, no screenshot checking. Team of 5: counter staff watch orders on phone/tablet; prices owner-only; sold-out anyone on shift. Budget: no figure, wants options and payment in parts. Decision maker: Mika. **Not given (left open, not invented):** add-on prices, address, hours, café phone, Facebook link; 25 photos too big to email.
- *Owner:* saved attachments to `client-supplied/2026-11-13-email04/` (byte-identical to `images/logo/`). Recorded 6 **Provided** entries (Content and assets, What's needed – menu options, Systems to connect, People who will use it, Budget, Decision makers).
- *Owner:* Email 05 (summary + suggested first version) → Owner approved → sent 19:44:00Z (Mika uid 5). Suggested first version recorded as **Proposed** under What's needed. Photos/café details/add-on prices to be collected through the project information pack (Decision 062) after the project starts.
- Note added; follow-up 17 Nov: "Get Mika's confirmation of the summary; then approve essentials and start the quotation".

**State:** 0 of 6 essentials approved · 14 entries waiting for a decision (13 Provided, 1 Proposed). Lead: In discovery.

**Open questions for the eventual quotation/proposal:** add-on prices; café address, hours, phone, Facebook link (fictional scenario — need an Owner decision before any are made up); policies (cancellation, refunds); allergen info; tax/service-charge treatment; hosting/architecture assessment (must be approved by the ConstntDev Owner before quoting hosting).

**Next:** Mika confirms the summary (customer) → Owner approves the essentials (and supersedes/consolidates What's needed) → hosting/architecture assessment for Owner approval → quotation.

### Stage 3 — confirmation and approval (2026-11-13) — DISCOVERY COMPLETE (verified)

- *Customer:* Mika confirmed the summary (Email 06, 19:47:20Z): "Yes, that's exactly it." Fine with delivery and paying ahead later; regulars order 15–20 min ahead; will use the client-area checklist. **Question:** how will customers know the order is ready without calling? → answer in the proposal.
- *Owner:* consolidated **What's needed** into one entry (source: Email 05 confirmed by Email 06) and discarded the three earlier What's needed entries as merged (kept in history). Then **approved all 12 topics** with "Approve all": **6 of 6 essentials approved (+6 more)**. How approval works (code): one approved entry per topic; approving supersedes the previous approved one.
- Note added; follow-up 17 Nov: "Hosting assessment approved by Owner, then prepare quotation and proposal".

**Approved baseline (system, staging lead):** Initial request, Goals, What's needed (first version), Timing, How we'll know it worked, Hosting, About-current situation, People who will use it, Content and assets, Systems to connect, Budget (internal), Decision makers (internal).

## Stage 3b — Hosting & architecture assessment (2026-11-13) — APPROVED (PHP 8.3 + MariaDB, Owner in chat)

- Read-only Hostinger checks: Business plan, PHP 7.3–8.5 + extensions, Node.js in use, 15 DBs (3 GB each), MariaDB 11.8.9, cron, DNS on Hostinger, target subdomain absent.
- Assessment written: `docs/ENVIRONMENT.md`. Recommendation: **PHP 8.3 + MariaDB**, server-rendered, no build step, deployed as its own site at the staging subdomain with its own database. No purchases needed.
- **Nothing created on Hostinger.** Creating the site (DNS records for that name only) and database waits for the Owner's approval.

**Next:** Owner approves the architecture → quotation (Hosting panel needs kind of project + who hosts + fit check) → proposal.

---

## Stage 4 — Quotation (2026-11-13) — APPROVED (Owner, 4:23 AM)

**Current Role:** Constant Development (Owner).

**How ConstntDev quotes (Decisions 038, 071, 072, 083, 108, 109):** a quotation belongs to the lead, starts from approved discovery + the Solution's services at standard prices, is fully editable as a draft, and only the Owner approves it (approval locks it; a waiver can never be approved by a delegate). It renders as a 3-page client document. A Hosting profile is required before approval. Default schedule 50/30/20; a full waiver stores no schedule.

**Owner decisions (chat, 2026-11-13):**
- Architecture approved: PHP 8.3 + MariaDB (`docs/ENVIRONMENT.md` status APPROVED).
- Pricing: standard "Website design and build" ₱55,000 + custom "Pickup ordering and order management" ₱65,000 (no standard service fits; Web application ₱450,000 too large for the scope).
- Payment: **100% waiver, reason Portfolio project** (no fabricated payments).
- Hosting: **CONSTNTDEV hosting**, Hostinger Business (existing account), 12-month term, renewal **₱6,000/year** (Owner's price; verified reference: Hostinger Premium renews at ₱3,708/yr via billing catalog API). First term added as a one-time line and waived ("waive it too").

**System Records Created or Updated (staging):**
- Quotation **Q-2026-0004** rev 1, Draft — `/app/quotes/cmwdyww9m001qz83cetw0ryky` — "T'TO Coffee and Tea website with pickup ordering", Solution Websites, valid until 13 Dec 2026, currency PHP, tax none (system default; not invented).
- Lines (one-time): Website design and build ₱55,000 · Pickup ordering and order management ₱65,000 · CONSTNTDEV hosting, first 12 months ₱6,000 → subtotal ₱126,000; **Waived (Portfolio project) −₱126,000; total to pay ₱0**.
- Waiver: 100%, internal justification (fictional demo, no money), client note, in return = permission to show the work in portfolio/case studies.
- Hosting profile: PHP site · CONSTNTDEV hosting · Hostinger "Business web hosting (CONSTNTDEV's account)" · Fits · 12 months · ₱6,000 renewal · team notes (verified fit facts).
- Client pages rewritten in plain second person: About your project; What we'll build (6 parts, incl. **order status page answering Mika's "how will they know it's ready?"**); Not included (delivery, pay-ahead, promos/loyalty, inventory/reservations/table ordering, SMS, domain purchase, new content, monthly care); Assumptions; Timeline adjusted to **~12 weeks** (development 4 weeks instead of 2, for the ordering module); Payment terms.

**Verification:** saved ("Quotation saved", "Hosting saved"); values read back after save; client preview `/app/quotes/cmwdyww9m001qz83cetw0ryky/preview` checked: totals, waiver wording, hosting text, payments contact.

**Notes for the Owner:**
- The hosting text tells Mika it renews at ₱6,000 every 12 months after the waived first year. The waiver feature can't cover future renewals; if renewals should also be free, that's a decision at renewal time (or a different renewal price now).
- Optional extras: the quotation model has no "optional line" flag, so options (monthly care, delivery, pay-ahead) are described as "available separately / later" rather than priced lines.

**Next:** Owner approves (approve and send = proposal to Mika + client-area invitation to yuth.tto@), or asks for changes.

---

## Stage 5 — Proposal sent (2026-11-13) — CHANGES REQUESTED by client (see Stage 5b)

**Current Role:** Constant Development (Owner).

**Owner decision:** "Approve and send" (chat). Sent with the system's default proposal message.

**System Records (staging):**
- Q-2026-0004 rev 1 → **Approved** 13 Nov 4:23 AM by the Owner (locked); **Proposal sent** 4:23 AM, valid until 13 Dec 2026, status "Waiting for the client".
- **Client created:** T'TO Coffee and Tea — Active, since 13 Nov 2026, primary contact Mika Santos (yuth.tto@constntdev.com). Lead → client by sending the proposal (Decision: sending converts the lead).
- Activity: "Quotation approved", "Proposal sent to the client".

**Emails (verified in Mika's mailbox):** "You've been invited to CONSTNTDEV" (20:23:04Z, uid 6) and "Your proposal from CONSTNTDEV: T'TO Coffee and Tea website with pickup ordering" (20:23:06Z, uid 7).

**Next (customer):** Mika accepts the invitation, sets a client-area password, reviews the proposal, then accepts / asks for changes / declines. **Blocker for the customer role:** setting Mika's client-area password and signing in as her. Claude does not create or type passwords outside the narrow test-app exception; needs an Owner decision (see report).

## Stage 5b — Customer reviews the proposal (2026-11-13) — CHANGES REQUESTED

**Current Role:** Customer (Mika Santos), in the real client area.

**Access (Owner decision "Generate a test password"):** a 24-character random test password was generated for Mika's **staging** client account only and stored at `%USERPROFILE%\.constntdev-secrets\tto-mika-staging-client-password` (outside every repo; ACL limited to the Windows user). Set through the invitation link (one-time, 72 h) → signed in to `/portal` as Mika. Side effect: the Owner's session in the browser pane was replaced; the Owner must sign in again.

**What Mika saw:** "What we've agreed" (all approved discovery entries), Proposals → Q-2026-0004 "Waiting for your answer", the three-page proposal with the waiver, and Accept / Ask for changes / Decline.

**Customer action:** **Ask for changes** (4:27 AM): (1) stop online orders outside opening hours, plus a staff on/off switch for busy times; (2) does the ₱6,000/year hosting include the domain? (It's already listed as separate under Not included — she missed it.) Portal now shows "Changes requested — We'll send an updated proposal." Signed Mika out afterwards.

**Owner notification:** not visible in inquire@ (Owner notices go to the Owner's own account / in-app bar); Hostinger's outbound log lags, so not yet confirmed.

**Findings (ConstntDev product):**
- **Gap 6 — BUG:** the client portal's "What we've agreed" shows **Budget** and **Decision makers** to the client. `getPortalClient` (`src/lib/clients.ts`) doesn't apply `internalTopics` from `src/lib/discovery.ts` ("topics that never leave the team"), unlike `brief.ts`, `package-data.ts` and `package.ts`. Affects real production clients too. Proposed as a separate fix task (not changed here).
- **Lesson 1 (process):** approved discovery entries are shown to the client word for word. Write them in client-presentable language (not "In her words…", "Replaces the three earlier entries…"). The T'TO entries can be tidied with superseding entries if the Owner wants.

**Next (Owner):** read the change request, answer both points, decide whether the ordering on/off + opening-hours rule is added at no extra cost or priced, then **revise** the quotation (new revision; rev 1 stays as history) and send the updated proposal.

## Stage 5c — Revision 2 sent (2026-11-13) — ACCEPTED (see Stage 6)

**Current Role:** Constant Development (Owner).

- Owner saw "Client asked for changes" (Mika, 4:27 AM) on Q-2026-0004 and a "Create revision" action.
- **Owner decision (chat):** include "ordering only during opening hours + staff pause switch" **at no extra cost**.
- **Scope baseline updated first:** new What's needed entry (client-friendly wording; source = Mika's change request, Owner agreed no extra cost) → **approved**, superseding the previous approved What's needed (kept as history). Lead: 6 of 6 essentials approved (+6 more).
- **Q-2026-0004 v2** created (`/app/quotes/cmwe0rx3g002pz83cwrhz8if9`) — copied lines, waiver and hosting from v1. Edited: What we'll build (new item 3 "Ordering only when you're open (added at your request)", pause/resume on the staff screen, opening hours editable by the owner) and the ordering line description. Prices unchanged (₱126,000, 100% Portfolio waiver, total ₱0).
- Owner approved the message in chat → **v2 approved and sent** 4:58 AM. Message answers both points: opening hours + pause switch added free; domain not included in hosting (paid to the registrar, we help set it up). v1 → superseded by the approved revision (kept as history).
- Email "Your proposal from CONSTNTDEV…" delivered to Mika 20:58:14Z (uid 8).

**Next (customer):** Mika signs in (stored test password; this replaces the Owner's browser session again) and accepts v2 in the client area → acceptance creates the project and PROJECTCODE.

---

## Stage 6 — Customer acceptance & project creation (2026-11-13) — PROJECT CREATED

**Current Role:** Customer (Mika Santos) → system.

- Owner signed out; Mika signed in to staging with the stored test password (Owner-authorized).
- Mika reviewed **v2** in the client area: both answers in the message, new item 3, total to pay ₱0. Accepted at ~5:0x AM: typed full name "Mika Santos", ticked "I accept this proposal on behalf of my organization…", **Accept proposal**.
- System response: "Thank you. Your proposal is accepted and your project has been created."
- **Project created:** "T'TO Coffee and Tea website with pickup ordering" — **PROJECTCODE `T-TO-COFFEE-AND-TEA-1`** (generated from the client name; apostrophe became a hyphen). Portal project `/portal/projects/cmwe18hgx0039z83c4rx0gyre`, status **Setting up**, started 13 Nov 2026. Client sees Changes ("Ask for something beyond what was agreed") and the Project brief.
- Per Decision 039: PROJECTCODE is editable during project setup and fixed when the project starts; the Original Approved Plan is snapshotted at acceptance.
- No acceptance email arrived in Mika's inbox within ~1 minute (none may be designed for the client; not a finding until checked).
- Mika signed out. **Owner must sign in again** for project setup.

**Payment:** fully waived (Portfolio project) → no payment schedule, nothing due, no payment records needed or created.

**Proposal-message lesson:** don't sign the message; the system adds "PAUL JAMES CONSTANTINO, CONSTNTDEV" below it (v2 showed both).

**Next (Owner):** project setup — check/adjust PROJECTCODE (e.g. keep `T-TO-COFFEE-AND-TEA-1` or change to `TTO-COFFEE-AND-TEA-1`), brief and success criteria (pre-filled from approved discovery), playbook (Websites → newest Website Development playbook pre-chosen; no DineFlow playbook exists — Gap 1), plan review, then "Start and send the information pack".

---

## Stage 7 — Project setup and start (2026-11-13) — PROJECT ACTIVE

**Current Role:** Constant Development (Owner).

**Owner decisions (chat):** PROJECTCODE **TTO-COFFEE-AND-TEA-1**; task plan = **Website Development v8 unchanged + ordering tasks added by hand** (no DineFlow playbook exists — Gap 1; a DineFlow playbook can be written later from this project); staging address **`tto-coffee-and-tea-1.dev.constntdev.com`** (ConstntDev's convention shown on the setup page: code in lower case + `.dev.constntdev.com`), replacing the brief's `ttocoffeeandtea.dev.staging.constntdev.com`. `docs/ENVIRONMENT.md` updated.

**Setup (staging project `/app/projects/cmwe18hgx0039z83c4rx0gyre`):**
- Code changed T-TO-COFFEE-AND-TEA-1 → TTO-COFFEE-AND-TEA-1 (activity: "Project setup saved"). Project lead: PAUL JAMES CONSTANTINO.
- What / Why pre-filled from approved discovery (kept). Success criteria rewritten client-friendly (5 bullets) because the brief is client-visible.
- Playbook: Website Development v8 (pre-chosen for the Websites Solution), all 24 tasks kept (all apply), estimated finish Tue 19 Jan 2027.
- **Started with "Start and send the information pack"** (~5:05 AM): plan approved, code fixed, standard stages created. Status **Active**, health **On track**. Timeline: Planning 13–27 Nov · Design 30 Nov–17 Dec · Development 18–31 Dec · Quality & client review from 1 Jan 2027 …
- **Information pack sent** to Mika: 2 items — (1) Content and brand assets (for "Collect content and brand assets"), (2) Domain and hosting access (for "Confirm the hosting and arrange access"). Email "We need some information from you: Your project information pack" delivered 21:06:24Z (uid 9).

**Observation:** v8's Development stage is only 2 weeks / 3 tasks (foundation, pages, form/search) — the ordering module needs hand-added tasks and more time; the quotation told Mika ~12 weeks.

**Next:** (Owner) add the ordering tasks by hand with criteria, evidence and dependencies — pickup ordering & cart, opening hours + pause switch, order status page, staff order screen, owner menu/price/hours admin, daily sales summary, roles/permissions; adjust Development dates. (Customer) Mika answers the information pack.

## Stage 7b — Ordering tasks added (2026-11-13) — PLAN COMPLETE

**Current Role:** Constant Development (Owner).

**Added by hand** to project TTO-COFFEE-AND-TEA-1 (source of the text: `docs/ordering-tasks.json`), each with purpose, expected outcome, instructions, dependencies, priority, owner, required evidence, docs and an AI Development Brief in the description, plus acceptance criteria (3–6 each), assigned to the project lead:

| Task | Stage | Dates | Depends on |
|---|---|---|---|
| Build staff and owner accounts and permissions | Development | 4–5 Jan | Build the foundation |
| Build the menu data and the owner's menu editor | Development | 6–8 Jan | accounts; Collect content and brand assets |
| Build pickup ordering | Development | 11–14 Jan | menu |
| Build opening hours and the pause-ordering switch | Development | 15 Jan | pickup ordering |
| Build the staff order screen | Development | 18–20 Jan | pickup ordering; opening hours |
| Build the customer order status page | Development | 21 Jan | staff screen |
| Build the daily orders and sales summary | Development | 22 Jan | staff screen |
| Test ordering end to end | Quality and client review | 25–26 Jan | status page; summary; Build the form and the search basics |

Also: Client review on staging ← Test ordering end to end; Security review ← summary + status page.

**Timeline re-planned:** later playbook tasks (11) shifted +28 days (weekdays kept). Stages: Planning 13–27 Nov · Design 30 Nov–17 Dec · **Development 18 Dec–22 Jan (10 tasks)** · **Quality 25 Jan–5 Feb (4)** · Launch 8–10 Feb · Handover 11–16 Feb 2027. Total **32 tasks**.

**Project log entries (system):** Decision "Task plan: Website Development v8 plus 8 hand-added ordering tasks" (13 Nov, not shared with client); Risk "Timeline about 13.5 weeks vs about 12 weeks in the proposal" with action (confirm dates with Mika at kickoff).

**Verification:** task list shows 32 tasks, each new task once; all 15 dependency links confirmed added; stage dates read back from the project overview.

**Tooling notes (staging UI):** the Add-task panel sits off-screen in the pane's narrow viewport; task/stage saves show no status message (verified by reload instead).

**Next:** Planning tasks — Hold the kickoff (due 13 Nov), Set up the workspace and staging (create `tto-coffee-and-tea-1.dev.constntdev.com` site + DB: needs Owner go-ahead), Plan the pages and timeline; Mika answers the information pack.

---

## Stage 8 — Kickoff (task "Hold the kickoff") (2026-11-13) — DONE (approved)

**Roles:** Constant Development (Owner) ↔ Customer (Mika), by email (her preferred channel).

- **Email 07** kickoff (Owner-approved, sent 5:29 AM): scope, success criteria, contacts, way of working, timeline now **mid-February 2027** (said openly vs "about 12 weeks"), asked for the information pack and wide home-page photos.
- **Email 08** Mika (customer): confirmed scope and criteria; only she decides (a shift lead to test the order screen later); mid-Feb fine; info pack this week; sent **8 photos** (email-size JPEG copies of the made-up images in `images/hero/`). Saved byte-identical in `client-supplied/2026-11-13-email08/` (one download hit a transient 503 and was retried).
- **Owner review of the hero images** (user added them to `images/hero/` mid-stage; one needed cropping):
  - "T'TO Coffee & Tea Café Experience" is a 2×3 **collage** → cropped by CONSTNTDEV into `images/hero/cropped-from-collage/panel-01..06.png` (835 px wide; 1-px gutters at x=835, y=312/623; number labels removed by trimming 30 px off the top). Original kept unchanged. Panels are banner/gallery size, not full-width hero.
  - Off-menu content found: "Cozy Café Feast" (sandwiches, waffles, cake), "Vibrant Iced Tea" (ube boba, berry soda, peach tea), collage panels 03 (berry/passion fruit) and 05 (sandwich, muffin), "Cozy Café Treats and Iced Drinks" (muffin). "Friends Laughing…" shows made-up people.
- **Email 09** (Owner-approved): kickoff notes + photo recommendation. **Email 10** Mika: notes correct; no muffins → drop photo 4; drop the made-up-people photo ("I don't want people to think it's a photo taken at our café").
- **Agreed home-page photos:** MAIN HERO = *Golden Light Coffee Shop* (café interior); USE = *Artisanal Coffee Trio*, *Cozy Café Drinks in Sunlight*, collage panels 01, 02, 04. DO NOT USE = Feast, Vibrant Iced Tea, Treats and Iced Drinks, Friends Laughing, collage panels 03, 05, 06.
- **System:** evidence "Kickoff by email, 13 Nov 2026" (Text, for "Kickoff notes") with full notes; all 3 criteria ticked; task assigned to the Owner; sent for review with a note; **approved by the Owner** (user decision in chat) → **Done (approved)**, 1 of 32 tasks. Unlocks: Set up the workspace and staging; Plan the pages and the timeline; Confirm the hosting and arrange access.

## Stage 9 — Workspace and staging (task "Set up the workspace and staging") (2026-11-13) — DONE (approved)

- ConstntDev convention (Decision 082, `src/lib/staging-address.ts`): `projectcode.dev.constntdev.com`. BUILD-STATUS notes "Hostinger wildcard certificate, subdomain creation … still to confirm" — T'TO is the first project to try it.
- **Finding:** Hostinger's `hosting_websites_create` accepts a domain with **at most one subdomain level** (`blog.example.com`), so `tto-coffee-and-tea-1.dev.constntdev.com` can't be created directly as its own website. `dev.constntdev.com` doesn't exist (no DNS).
- **Owner decision:** "dev.constntdev.com hub" — the hub is its own website; each project is a subdomain of it.
- Found `dev.constntdev.com` already created in hPanel during the pause as a **subdomain of constntdev.com** (folder `constntdev.com/public_html/dev`, PHP 8.1 EOL, only Hostinger's `default.php`). **Owner confirmed they made it and approved recreating it** → removed the subdomain (file left in place) → **created `dev.constntdev.com` as its own website** (folder `/home/u786398934/domains/dev.constntdev.com/public_html`, PHP 8.3.36, lifetime SSL active, HTTPS redirect, CDN).
- **Added subdomain `tto-coffee-and-tea-1`** to the hub, folder `…/dev.constntdev.com/public_html/tto-coffee-and-tea-1`. DNS resolves; **HTTPS 200 with its own certificate** (CN = tto-coffee-and-tea-1.dev.constntdev.com, valid to 10 Feb 2027); HTTP→HTTPS 301.
- Uploaded `robots.txt` (Disallow all) to the hub root and the T'TO folder (single-file uploads; nothing else touched). Hub verified; T'TO verified at origin (plain URL still served a CDN-cached 404 from a check made before the upload). Both serve Hostinger's noindex placeholder.
- **Database:** Owner decision — the Owner creates `u786398934_ttostg` (user `u786398934_ttostg`) on dev.constntdev.com in hPanel and keeps the password (rule: Claude never creates or sees DB passwords). **Not created yet** (checked via API).
- Environment doc: `docs/ENVIRONMENT.md` §8 "Staging as built".
- Hostinger API had two transient timeouts during this work (no effect).
- **Still to do for the task "Set up the workspace and staging":** record the staging address on the project (back office signed out during the pause — Owner signing in), DB created by the Owner, then evidence + review.

**Completed (2026-11-13, after the pause):**
- **Database** `u786398934_ttostg` (user `u786398934_ttostg`) on `dev.constntdev.com` — created by the Owner in hPanel (00:28 UTC); verified via API (all privileges, 3 GB limit). Password only with the Owner.
- **Owner signed in** to the staging back office again.
- **Staging tab** on the project: Staging address `https://tto-coffee-and-tea-1.dev.constntdev.com` and Repository `https://github.com/zyreipj/tto-coffee-and-tea-1` saved (read back after reload). The app counts this as the task's evidence for both evidence items.
- **Repository** (Owner approved creating it): `zyreipj/tto-coffee-and-tea-1`, **private**, collaborators: zyreipj only. The local T'TO folder is its working copy. First commit `c822e48` on `main`: `docs/` (README, PROJECT-LOG, ENVIRONMENT, emails, ordering tasks), `design/README.md` (approved visual references incl. agreed hero images), `.claude/skills/constntdev-project-builder/` (copied from the CONSTNTDEV repo), `CLAUDE.md` → `docs/README.md`, `.env.example`. `.gitignore`: `.env` (checked), config files, `images/`, `client-supplied/`, `*.docx`, `tools/`. Staged files scanned for the known secrets before committing: none found.
- **Screenshot evidence:** headless Chrome/Edge got Hostinger CDN's "Checking your browser" page (bot check, not bypassed); screenshot taken in the browser pane instead → `evidence/staging-placeholder-2026-11-13.jpg`.
- **Task:** verification note added as extra evidence; all 8 criteria ticked; assigned to the Owner; **sent for review** with a note.

**Approved by the Owner** (user decision in chat) → Done (approved), 2 of 32 tasks.

**Next:** Plan the pages and the timeline; Confirm the hosting and arrange access (CONSTNTDEV hosting — fits); Mika's information pack; Confirm the requirements.

---

## Stage 10 — Plan the pages and the timeline (2026-11-13) — DONE (approved)

**Current Role:** Constant Development (Owner).

- **Site map** written: `docs/SITE-MAP.md` (pushed, `f593ab7`, decision added in `a25fe91`), using the skill's labels (Confirmed / Provided / Pending Decision / Not Applicable).
  - Customer pages: Home, About the café, Menu, Order for pickup (cart + checkout with closed/paused message and a short privacy note), Order page (confirmation + live status), Contact and location, plus a not-found page.
  - Team screens (sign-in): Sign in, Order screen, Menu editor, Opening hours, Daily summary, Team accounts.
  - Each page has its purpose and content source/owner; content still pending from the information pack: item-photo confirmation, address, hours, café phone, Facebook link, extra prices. Story and welcome text: drafted by CONSTNTDEV, approved by Mika at design review.
  - Not added: delivery, pay-ahead, promos, loyalty, reservations, table ordering, inventory, SMS, blog/gallery, and a separate full privacy-policy page (would be a change request).
- **Timeline check:** every stage has dates (Planning 13–27 Nov · Design 30 Nov–17 Dec · Development 18 Dec–22 Jan · Quality 25 Jan–5 Feb · Launch 8–10 Feb · Handover 11–16 Feb 2027). ~13.5 weeks vs "about 12 weeks" in the accepted quotation, which calls it an estimate with dates confirmed at the start; Mika confirmed mid-February at kickoff (Emails 07/08). **Owner decision:** the written confirmation is enough; **no change request** (scope and price unchanged). Risk stays logged.
- **System:** evidence = Link to `docs/SITE-MAP.md` (for "Site map document") + readable text copy; all 5 criteria ticked; assigned to the Owner; **sent for review**. Planned 16–18 Nov (done early).

**Approved by the Owner** (chat) → Done (approved), 3 of 32 tasks.

**Next:** "Collect content and brand assets" is unlocked (waits on Mika's information pack). Also open: "Confirm the hosting and arrange access", "Confirm the requirements with the client".

---

## Stage 11 — Client information pack (2026-11-13) — DONE; "Collect content and brand assets" DONE (approved)

**Owner decision (chat):** use clearly fictional **sample** café details, marked as samples on the site: address "Sample St., Brgy. Sample, Santa Rosa, Laguna (sample address)"; phone "(sample) 0000 000 0000"; **no Facebook link**; hours Mon–Sun 7:00 AM–9:00 PM, last online order 8:30 PM; extras oat milk +₱30, extra shot +₱40; map at town level (no pin). Reason: any made-up real-looking address/number/page could belong to a real business.

**Customer actions (Mika):**
- **Email 11** "Menu photos for the website" (00:46:27Z, inquire@ uid 20): 25 JPEG copies (1000 px, 3.5 MB) of `images/menu/`, renamed after the items. Saved byte-identical in `client-supplied/2026-11-13-email11-menu/` (helper gained an `attachments` command; the old one cut long JSON at 4,000 chars).
- Signed in to the client area (test password) and **sent the information pack** (2 items):
  1. *Content and brand assets* — logo (Email 04), colours (brown, cream, muted gold, leaf green), 25 menu photos (Email 11), agreed hero photos, the sample café details above, extras prices, menu descriptions as sent; CONSTNTDEV to draft home/about text for her review.
  2. *Domain and hosting access* — no domain yet; using CONSTNTDEV hosting per the proposal; wants help choosing/buying a domain near launch.
- Portal now shows "Nothing right now… Answers we're looking at: 1 with us". Mika signed out.

**Finding (ConstntDev):** the pack's hosting item text is generic ("…or buy hosting to the specification we've sent… don't type passwords") even when the quotation uses CONSTNTDEV hosting. Could be tailored to the project's hosting option.

**Next (Owner, sign-in needed):** review the pack and mark it done (its answers become evidence on "Collect content and brand assets" and "Confirm the hosting and arrange access").

**Owner (signed in again):**
- Reviewed both pack answers on Client actions — complete and matching the approved sample details; no correction needed. **Marked the pack done** → "Done: each answer was added to its task" (evidence on "Collect content and brand assets" and "Confirm the hosting and arrange access").
- **Asset inventory** `docs/ASSETS.md` (pushed `2c1efdf`): 2 logos, 25 menu photos (each matched to its menu item and price), 8 hero images, 6 collage panels — pixel size, file size, use and status (Confirmed / Provided / Approved / Not used). Originals stay out of git.
- **Task "Collect content and brand assets":** evidence = pack answer (auto) + link to `docs/ASSETS.md`; criteria ticked (logo and colours received; text received or plan agreed — menu text received, home/about drafted by CONSTNTDEV for Mika's approval; photos received); assigned to the Owner; **sent for review**.

**Approved by the Owner** (chat) → "Collect content and brand assets" Done (approved), 4 of 32 tasks.

**Next:** "Confirm the requirements with the client" is unlocked. "Confirm the hosting and arrange access" already has the pack answer as evidence.

---

## Stage 12 — Confirm the hosting and arrange access (2026-11-13) — DONE (approved)

**Current Role:** Constant Development (Owner).

- **Owner decision (chat): no separate domain.** "Keep current setup… this is just a case study. CONSTNTDEV will keep hosting it as it is now." Logged as a project Decision ("No separate domain: the site stays on the CONSTNTDEV address", 13 Nov, affects Hosting, Launch, Handover). Differs from the quotation's "launched on your domain" and from Mika's pack request for domain help → **Mika to be told at the requirements confirmation**. No price change.
- **Hosting tab:** "Confirm the hosting" pressed → **Hosting confirmed 13 Nov 2026, 8:57 AM** (PHP site · CONSTNTDEV hosting · Hostinger Business · Fits). "Record the purchase" not used (nothing bought). Re-check before launch still to do.
- **Findings (ConstntDev):** (1) for CONSTNTDEV hosting the tab says "Choose the method that gives us the least access" but offers no method field, so Deployment method stays "Not recorded"; (2) the hosting team notes copied from the quotation can't be edited on the project and still show the old staging address.
- **Task evidence:** Hosting-tab confirmation (auto) · Mika's pack answer (auto, "where access is held") · note "Hosting confirmation" for the compatibility-test item: requirements met (PHP 8.3.36, MariaDB 11.8.9, DB exists, SSL, mail), no test needed (not client-owned), domain/DNS (constntdev.com at Hostinger, DNS by CONSTNTDEV), deployment method (CONSTNTDEV deploys to its own account; no client access), passwords (Owner only; none in messages/docs/briefs/repo).
- All 5 criteria ticked; assigned to the Owner; **sent for review**.

**Approved by the Owner** (chat) → Done (approved), 5 of 32 tasks.

**Next:** "Confirm the requirements with the client" (include the no-domain decision for Mika) — the last Planning task.

---

## Stage 13 — Confirm the requirements with the client (2026-11-13) — DONE (approved by the client) · PLANNING COMPLETE

**Roles:** Constant Development (Owner) → Customer (Mika).

- The task's "Ask the client" button did nothing visible (no form, no request created). Used **Client actions → Ask the client for something** instead: type **Ask for approval**, linked to "Confirm the requirements with the client", needed by 27 Nov.
- **Request text** (Owner approved in chat; copy `docs/emails/12-approval-request-site-map.md`): the 6 customer pages, team screens, not included, sample café details and extra prices, **"Your website will stay on a CONSTNTDEV web address… you won't need to buy a domain name. The price doesn't change."**, and the timeline (launch ~8–10 Feb, handover by 16 Feb 2027).
- Sent → "Waiting for client"; Mika's notice "We need something from you: Approve the site map and requirements" delivered 01:04:05Z (uid 12).
- **Customer (Mika):** signed in (test password), reviewed, **digital sign-off** — name "Mika Santos", confirmation ticked, comment: "All looks right. Happy to keep the website on your address, one less thing for me to manage. Looking forward to the designs in December!" → portal: "Your signed approvals: 1 signed". Signed out.

**Finding (ConstntDev):** on the task page, "Ask the client" (for the playbook's built-in approval) didn't open a form or create the request.

**Next (Owner, sign-in needed):** check the signed approval appears as the task's evidence, tick the criteria (client approved; open questions resolved or recorded as decisions — domain decision logged), complete the task → Planning done, Design can start.

**Owner check (signed in again):** Mika's sign-off **completed the task automatically** — "Done (approved)"; both criteria "Met, ticked by Mika Santos"; evidence = her signed answer (9:05 AM). No Owner action needed.
- **Finding (ConstntDev):** the client's approval also ticked the internal criterion "Open questions resolved or recorded as decisions", which is a team check, not something the client confirms. (Here it holds: the domain decision is logged.)
- **Project:** 6 of 32 tasks done (19%) · health **On track** · **Planning done (6/6)** · current stage **Design** · next due "Set the design direction" (1 Dec 2026). Open risk: timeline ~13.5 vs ~12 weeks.

## Status at end of Planning (2026-11-13)

| Area | State |
|---|---|
| Lead → client → project | T'TO Coffee and Tea · project TTO-COFFEE-AND-TEA-1 (Active) |
| Scope | Approved discovery + Q-2026-0004 v2 (accepted by Mika); site map and requirements signed by Mika |
| Payment | 100% Portfolio waiver — nothing due |
| Hosting | CONSTNTDEV hosting confirmed; no separate domain |
| Staging | https://tto-coffee-and-tea-1.dev.constntdev.com (placeholder, noindex) under the dev.constntdev.com hub; DB u786398934_ttostg |
| Repository | github.com/zyreipj/tto-coffee-and-tea-1 (private) |
| Content | Logos, 25 menu photos, agreed hero photos, sample café details, extra prices — inventory in docs/ASSETS.md |
| Next | Design stage: Set the design direction → Design the pages → Design review with the client → Prepare the package and authorize coding |

---

## Stage 14 — Design: Set the design direction (2026-11-13) — DONE (approved)

**Current Role:** Constant Development (Owner). Followed the CONSTNTDEV skill's Phase 2 (client brand, not CONSTNTDEV's; one design source of truth).

- **`docs/DESIGN.md`** (new, the design source of truth): brief (brand, audience, main goal = order for pickup on a phone, team screens at the counter, restrictions: mascot/black hat as supplied, only agreed photos, sample details marked), colour tokens **sampled from the logo** (espresso #45230E, coffee #6B3A1E, ink #22160E, muted #6E5A49, cream #FBF1DF, paper #FFFAF1, gold #A86A1C, gold-text #86520F, leaf #4F6B22, leaf-dark #3D5419, danger #A3261C), type (Fraunces + Source Sans 3, self-hosted), scales, components, photography, accessibility/performance.
- **Contrast computed (WCAG 2.1 formula):** all text pairings AA (lowest 5.42 leaf/cream); brand gold on cream 3.95 / paper 4.26 → decoration and large text only; small gold text uses #86520F.
- **`design/style-guide.html`**: hero direction (café interior + overlay), palette with ratios, type scale, spacing, buttons, status chips, open/paused/closed pills, 3 real menu cards (incl. sold-out), form states. Screenshot `evidence/style-guide-2026-11-13.png` (headless Chrome, local file). Pushed `847c6c3`.
- **Design note:** the 8 pastry photos have the item name + logo printed in the image → crop to the food, name as real text.
- **System:** evidence = link to the screenshot in the private repo (the browser tools can't attach a local file to the upload field) + "Design direction summary" note; 3 criteria ticked (contrast, scales, brand); assigned to the Owner; **sent for review**.

**Approved by the Owner** (chat) → Done (approved), 7 of 32 tasks.

**Next:** "Design the pages".

---

## Stage 15 — Design: Design the pages (2026-11-13) — DONE (approved, v2)

**Current Role:** Constant Development (Owner).

- **Text drafts** for Mika's approval: `docs/CONTENT-DRAFTS.md` (home, about, checkout privacy note, closed/paused messages) — only confirmed facts, no invented history/reviews.
- **Menu data** `design/menu.json` — 25 items, approved names/descriptions/prices (Email 04), hot/iced rules, extras, photo per item (pastries flagged for crop).
- **Designs** built as responsive HTML from one stylesheet (`design/pages/tto.css`, approved tokens) by `design/build_pages.py`: 8 customer pages/states (home, about, menu, order, ordering closed/paused, order status, contact, 404) + 6 team screens (sign in, order screen, menu editor, opening hours, daily summary, team). Example orders and summary figures are labelled as examples; sample café details labelled Sample; map at town level only.
- **Screenshots:** 42 (14 × 1280 / 768 / 390) in `evidence/designs/` (+ README index). Pushed `ea50e16`.
- **Defects found and fixed during design QA:** (1) phone layout overflowed (header pill + cart + menu too wide; flex items not shrinking) → header shows cart + menu only on phones, `min-width:0` on grid/flex children, wrapping banners; (2) phone menu was 25 tall cards (>16,000 px) → compact list rows (photo left) below 768 px (now 6,311 px); (3) staff card showed "Extra shot" as a separate item → shown as an extra on the drink.
- **Verification:** horizontal overflow measured in a browser (local preview server, `.claude/launch.json`) for every page at 390/768/1280 → none. Note: headless Chrome won't size a window below ~500 px, so true 390 px screenshots were taken inside a 390 px frame.
- **System:** evidence = link to the screenshots folder + "Page designs summary"; 4 criteria ticked (every page, three sizes, approved content/consistent, contrast + focus); assigned to the Owner; **sent for review**.

**Next:** Owner reviews → "Design review with the client" (Mika reviews designs and text drafts).

### Stage 15b — Design the pages: Owner feedback and v2 rework (2026-11-13)

**Current Role:** Constant Development (Owner as reviewer, then as designer).

- **Owner feedback (chat):** the designs weren't modern enough. The playbook expects the existing UI/design capabilities to be used, plus purposeful lightweight animation. Target: modern, a little premium, not heavy, practical and usable.
- **Skills used:** ui-ux-pro-max (design-system search; UX rules for touch targets, motion, icons, contrast) and frontend-design (one signature element, one orchestrated motion moment, avoid generic tells, self-critique with screenshots).
- **v2 built** (same palette, fonts, copy and approved photos): espresso hero band with an arched photo frame; hours and pickup facts up front; menu as a board with dotted price leaders and arched thumbnails; favourites bento; sticky phone order bar; segmented and checkbox-chip order controls; dark status card with a progress bar; team order cards with stage colours. One inline SVG icon set. Three elevation levels. Fewer all-caps labels and middle dots. New `design/pages/tto.js` (~2 KB) handles the hero load sequence, Add→Added with an order-count bump, and the menu tabs following the page. Staff "new order" slide-in, status progress and summary bars are CSS. All of it is off under reduced motion. Documented in `docs/DESIGN.md`, "Page design v2".
- **Defects found and fixed during v2 QA:**
  1. The hero headline's line spans reused the summary `.line` class and showed dashed rules. Renamed.
  2. The big favourites tile left an empty block. The photo now fills the tile.
  3. The hero stayed hidden in headless renders. Added a timer fallback for the load sequence.
  4. "neighbourhood" broke mid-word at 768 px. Retuned the hero size scale.
  5. Hidden table headers escaped the scroll box on the team menu at 390 px. Anchored them to their cells.
  6. White on brass was 4.43:1 for the count and "Just in" tag. Moved to brass-text.
  7. The focus ring was invisible on dark bands. Switched to brass-soft there.
  8. The phone order bar showed a fixed total while the count changed. It now shows the count only.
  9. Two photos on the "not to use" list had slipped in (home visit section, About pastries). Replaced with approved images.
- **Verification:**
  - Overflow measured in the browser for all 14 pages at 390/768/1280: none.
  - Contrast computed for every new pair: all AA.
  - Focus outline checked on a header link: 3 px solid, `:focus-visible`.
  - Add→Added and count bump checked by clicking in the browser at phone size.
  - Measuring frames now have no border. The earlier "768" heights had been measured at 764 px.
- **Evidence:** 42 new screenshots in `evidence/designs/` plus 2 motion frames (`motion-add-to-order-390.png`, `motion-new-order-1280.png`).
- **System (Owner signed in, 13 Nov 2026, 7:31 PM):**
  - On "Design the pages", recorded **Ask for changes** with the Owner's feedback. Status went to Changes required.
  - Added a criterion, "Purposeful lightweight animation that answers user actions, turned off when reduced motion is set", and ticked it. The four original criteria stayed ticked; they were re-checked against v2.
  - Added evidence: a link to the v2 screenshots index (42 screenshots plus 2 motion frames) and the "Page designs v2 summary" note.
  - **Sent for review** again with reviewer notes. Status: In review. The v1 evidence is kept, dated, for history.
- **ConstntDev observation:** after "Ask for changes", the criteria the reviewer had accepted stay ticked. The designer must judge which still hold; the app doesn't prompt for a re-check. Logged as a possible improvement, not a defect.

**Approved by the Owner** (chat, then confirmed in the app at 7:33 PM, recorded as "approved their own work") → Done (approved), 8 of 32 tasks. This unlocked "Design review with the client".

**Next:** "Design review with the client" (Mika reviews the v2 designs and the text drafts).

---

## Stage 16 — Design review with the client (2026-11-13) — DONE (approved by the client)

**Roles:** Constant Development (Owner) → Customer (Mika).

- **How Mika sees the designs:** client actions take text only (no attachments), and the repository is private. So the static v2 designs were published to the T'TO **staging** site under `/design/`, through the Hostinger file upload API (TUS) into `dev.constntdev.com/public_html/tto-coffee-and-tea-1/`:
  - 14 pages, a "start here" index (`/design/`), CSS and JS (48 files in all).
  - Photos are web copies: resized and JPEG-compressed with ASCII file names, 3.4 MB in total (the originals are 84 MB). Logos are kept as PNG.
  - The existing placeholder and robots.txt were left untouched. robots.txt still says Disallow all, and every page is noindex.
  - Verified in the browser: all 14 pages return 200, every image loads, robots.txt is unchanged, and the phone layout renders.
  - Nothing else on the hub was changed.
- **Text drafts** (`docs/CONTENT-DRAFTS.md`) updated to match the v2 copy.
- **Approval request drafted** (`docs/emails/13-approval-request-designs.md`): the link, what's included, the look, the text to check, and what approving means. Waiting for the Owner's approval before sending.
- **Sent** (Owner approved in chat, "Approve and send"). Used **Client actions → Ask the client for something**: type Ask for approval, title "Approve the page designs and text", linked to "Design review with the client", needed by 14 Dec 2026. Status: Waiting for client. Mika's notice "We need something from you: Approve the page designs and text" was delivered at 11:40:55Z (uid 13) and links to the designs.
- **Customer (Mika):** signed in to the client area with her staging test password, reviewed the designs on staging and gave her **digital sign-off** at 7:43 PM. Name "Mika Santos", confirmation ticked, comment: "Love it! Tito and the colours feel like T'TO, and the text sounds like us, so please keep it as written. The View order bar on the phone is exactly what our regulars need." The client area now shows 2 signed approvals. Signed out. Side effect: the Owner's browser session was replaced and needs signing in again.
- **Finding (ConstntDev):** in the client area, web addresses in a request's details show as plain text, not links, so the client has to copy the designs link. The email notice does link it.

**Owner check (signed in again):** Mika's sign-off **completed the task automatically**. Status: Done (approved), "Approved by Mika Santos, Nov 13, 2026, 7:43 PM". Both criteria are "Met, ticked by Mika Santos", and the evidence is her signed answer.
- **Finding (ConstntDev, same as Stage 13):** the client's approval also ticked the team criterion "Requested changes made, or recorded as change requests". The task's own text says the Project Lead marks it done after the client, but that step was skipped. It holds here because Mika asked for no changes.
- **Project:** 9 of 32 tasks done (28%). Design is 3 of 4 done. Next due: "Prepare the package and authorize coding" (17 Dec 2026). Open risk: timeline about 13.5 weeks vs about 12.

**Next:** "Prepare the package and authorize coding" (the last Design task, then Development).

---

## Stage 17 — Prepare the package and authorize coding (2026-11-13 → 15) — DONE (approved; coding authorized at 8fe31a0) · DESIGN COMPLETE

**Role:** Constant Development (Owner, Project Lead).

- **Draft documents downloaded** (Owner approved the download in chat): `TTO-COFFEE-AND-TEA-1-documents-draft.zip` (25.8 KB, from the package task; 13 drafts, stored uncompressed), read in the browser. Most technical sections came back "Pending Decision" because the app doesn't hold the approved architecture, and ARCHITECTURE said "PHP 8.2 or newer".
- **Package completed in `docs/`**, keeping each draft's structure and labels:
  - The 13 documents are README, PRODUCT, DESIGN, ARCHITECTURE, DEVELOPMENT-RULES, DECISIONS, BUILD-STATUS, DATABASE, API, INTEGRATIONS, SECURITY, DEPLOYMENT and CONTENT. TESTING is Not Applicable, as the draft's rules say.
  - DESIGN.md was rewritten into the template's sections as the design specification for the approved v2 concepts.
  - PRODUCT.md adds the signed site map, the no-domain decision, the approved page text, and how the plan's assumptions were resolved.
  - Gaps were filled only from approved records: ENVIRONMENT.md, the ordering tasks' instructions, the signed site map, the designs and the information pack.
  - The existing records are listed in README as supporting records.
- **Technical details P1–P9 approved by the Owner as Project Lead** in chat: code layout, request flow and polling (5 s / 10 s), tables, customer details removed 30 days after pickup, routes, no email (owner resets staff passwords), order limits, file-upload deploys with git-tagged rollback, web copies of photos and fonts in the repo. They're labelled Confirmed / Approved with that source.
- **One Pending Decision is left:** the exact production web address. It's needed at Launch and doesn't affect the build.
- **Secrets check:** `.env` is git-ignored. No secret-looking files are tracked, and a scan of tracked files for the staging test password, the upload keys and DB password assignments found nothing.
- **Committed and pushed:** `8fe31a0f9d34e3c195e3012ee7a9f56fea46daec`.
- **Evidence on the task:**
  - Link to `…/commit/8fe31a0f…`, the first proof item.
  - Workspace check note: Claude Code in this folder lists the constntdev-project-builder Skill; CLAUDE.md points to docs/README.md; no secrets.
- The browser pane restarted on 15 Nov and lost the Owner session. The Owner signed in again.
- **Criteria:** 14 of 15 ticked after checking each one against the package. The app then refused "Send for review" with "Tick every acceptance criterion the work meets first", because the last criterion, "The package is approved and the commit it was approved at is identified", can only be true after the review. **Owner decision (chat):** tick it with a note. The reviewer notes say the commit is identified (8fe31a0) and the approval is the review itself.
- **Sent for review** on 15 Nov 2026, 8:44 PM. Status: In review. The reviewer notes cover what was done, where to look, the one pending decision, that there's no project Skill and no secrets, and that later commits change only PROJECT-LOG.md.
- **Finding (ConstntDev):** the package task makes "The package is approved and the commit it was approved at is identified" a criterion the person doing the task must tick before sending for review, so the doer has to claim the approval before the reviewer gives it. It belongs to the reviewer's approval step, or should be set automatically when the package is approved at a commit.

**Approved by the Owner as Project Lead** (chat, "Approve the package"; confirmed in the app on 15 Nov 2026 at 8:47 PM, recorded as "approved their own work"). Status: Done (approved). The app now shows "The package is approved: the approved package is in the repository at the commit reviewed here. Later changes to it need a new review."
- **Coding is authorized at commit `8fe31a0f9d34e3c195e3012ee7a9f56fea46daec`**, the first proof item. Build from `docs/` and `design/` as they are at that commit. Later commits so far (67c7d63, d0345bb and this one) change only `docs/PROJECT-LOG.md`.
- **Project:** 10 of 32 tasks done. **Design is complete (4/4).** "Build the foundation" is unlocked.

**Next:** Development, starting with "Build the foundation" (planned from 18 Dec 2026).

---

## Stage 18 — Development: Build the foundation (2026-11-15) — DONE (approved)

**Role:** Constant Development (developer, Claude Code), building from the approved package.

- **Preflight:**
  - The AI Development Brief names the approved package at `8fe31a0`.
  - `git diff 8fe31a0 -- docs design` showed only PROJECT-LOG changes, so the package isn't stale.
  - The brief's environment section still says "PHP 8.2 or newer" and "Email sending" (from the app's records). The approved package (PHP 8.3, no email) was followed. **Finding (ConstntDev):** the brief's environment doesn't reflect the approved package.
- **Local tools** (Owner approvals in chat):
  - PHP 8.3.36 installed with winget (`PHP.PHP.8.3`, hash verified; the msstore source failed its certificate check, so the winget source was used). It has its own php.ini with pdo_mysql, mbstring, intl, fileinfo, gd and openssl, time zone Asia/Manila.
  - The 6 WOFF2 font files (304 KB, OFL) were downloaded from Google Fonts.
  - Local MariaDB 11.8 is running. The database script `scripts/setup-local-db.ps1` is written for the Owner to run; it asks for the root password itself and writes a random app password to `.env`. It hasn't been run yet.
- **Built** (commits `06d9c19`, `fe354e9`, `f13cd4f`). See `docs/BUILD-STATUS.md` for the list. The approved `tto.css`/`tto.js` are byte-identical to `design/pages/` (checked by a test); build-only additions are in `site.css`/`site.js`.
- **Tests:** `php tests/run.php` gives 14 passed, 0 failed, 1 skipped. The migration test waits for the local test database.
- **Deployed to staging** by file upload (TUS) into `public_html/tto-coffee-and-tea-1/`: 68 files, then the fixed `.htaccess`. Tags `staging-20261115-2108` and `staging-20261115-2109`; a first tag with a UTC time was replaced with Manila time. Nothing was deleted on the server.
- **Defects found and fixed:**
  1. Inline `style` attributes from the designs would be blocked by the CSP, so they were replaced with classes.
  2. The phone menu links were centred, so they're now left-aligned.
  3. The first deploy broke the design review copy (`/design/` gave 403), because only `index.php` was a folder index. `index.html` was added and the file re-deployed.
  4. A preview-server router file vanished and its name couldn't be recreated (Windows refused the name), so it was renamed `scripts/local-server.php`.
  5. Iframe-based checks are now refused by the site's own `frame-ancestors 'none'`, which is intended. Checks were done by resizing the tab instead.
- **Browser check:**
  - Sizes: 375, 768 and 1280 px with no horizontal scroll.
  - Phone menu: open, close, Escape and focus all work.
  - Keyboard focus ring visible.
  - Console clear on a clean load; self-hosted fonts loaded.
  - Staging: `/` 200, unknown paths give the approved 404, robots Disallow, `/app` `/migrations` `/.htaccess` 403, all security headers present, `/design/` works.
- **Evidence on the task:** staging link; screenshots `evidence/foundation/` (1280 headless, 375, phone menu open); browser check note. All 4 criteria ticked. **Sent for review** on 15 Nov 2026 at 9:18 PM.
- **Needed before "Build staff and owner accounts and permissions":** the Owner runs `scripts/setup-local-db.ps1`, and writes the staging `config.php` (outside `public_html`) with the DB settings.

**Approved by the Owner** (chat; confirmed in the app at 9:20 PM, recorded as "approved their own work"). Status: Done (approved), 11 of 32 tasks. This unlocked "Build the pages" and "Build staff and owner accounts and permissions".

**Next:** "Build the pages". The approved rule is that pages read the menu from the database only, never hardcoded, so the menu and favourites need the menu data task (and a database). Which pages can be finished first is settled at the start of that task. The accounts task needs the local database (`scripts/setup-local-db.ps1`, Owner) and the staging `config.php` (Owner).

---

## Stage 19 — Development: Build staff and owner accounts and permissions (2026-11-15 → 16) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Local database:** the Owner ran `scripts/setup-local-db.ps1` in the Terminal panel. Root had no password, so pressing Enter worked. The script was improved to ask which admin account to use and to accept an empty password. `.env` was written (git-ignored), and migrations 0001–0002 were applied to `tto_local`.
- **Built** (commits `f51b97d`, `88aa975`, `13b79ee`):
  - `users` and `login_attempts` tables.
  - Team sign-in with Secure, HttpOnly, SameSite=Lax sessions, regenerated at sign-in and sign-out. Passwords use `password_hash` with rehash when needed.
  - CSRF required on every POST, checked centrally in `App` before any handler. Roles are declared per route and checked on the server.
  - Login rate limit: 5 failures per email or 20 per address in 15 minutes. Messages don't say whether the email exists, and unknown emails are timed like real ones.
  - The owner adds staff, turns them off or on, and sets new passwords. Owners can't be added or turned off from the screen.
  - The team layout follows the approved design. There's an orders shell (empty state), a 403 page, an expired-form page, and the `scripts/create-user.php` and `scripts/migrate.php` tools.
- **Tests:** 30 passed. They include the evidence the task asks for: staff POST `/admin/team`, POST `/admin/team/{id}/active`, POST `/admin/team/{id}/password` and GET `/admin/team` all return 403 with nothing changed. A fresh clone passes 16 with 14 database tests skipped.
- **Browser check (local):**
  - Owner sign-in returns to the page asked for, and the session cookie isn't readable by JavaScript.
  - The staff management screen works, and so does the "New password" disclosure.
  - Staff see only Orders and get the 403 page on `/admin/team`.
  - Phone: the bar stays on one line, and the table scrolls inside its own box.
  - Screenshots are in `evidence/accounts/`.
- **Defects found and fixed:**
  1. The table actions cell used flex on a `<td>`, which broke the row dividers.
  2. The team bar wrapped onto two lines on phones.
  3. The Team page was 483 px wide at 375 px (grid children didn't shrink).
  4. Displaying the setup page created the migrations table, because the "pending" check wrote to the database. It's now read-only.
  5. A test left APP_ENV as an empty string on clones without `.env`.
  6. **`.gitignore` hid `public/app/src/Config.php`:** the `config.php` rule matched case-insensitively on Windows, so the foundation commits lacked that class. The rule is fixed and the class is committed. Staging was unaffected.
  7. Windows PowerShell 5 added a byte-order mark to piped passwords. `create-user.php` strips it.
- **AVG Antivirus** (installed next to Defender) removed `public/migrations/run.php` after it ran and blocked recreating it, as it did with the earlier dev router. Defender logged nothing. The runner moved to `scripts/migrate.php`, a deviation from P1 noted in BUILD-STATUS. **The Owner should check AVG's Virus Chest**; antivirus settings are the Owner's to change.
- **Owner decision (chat): one-time setup page** for staging, which has no command line. `/team/setup` returns 404 unless `config.php` has a SETUP_KEY of 32+ characters. With the key it applies migrations and creates the first owner from a password typed into the page; 5 wrong keys stop it. This route isn't in the approved list (P5), so it's recorded here and in BUILD-STATUS for the next package review.
- **Deployed to staging** (81 files, plus `site.css` retried after a one-off upload 404; tag `staging-20261115-2137`). Verified: sign-in page with CSRF; `/team/setup` 404 (no key yet); team pages redirect to sign-in; code and SQL 403; `Cache-Control: no-store` on team pages; `/design/` 200. The old `migrations/run.php` remains on staging. It's denied by `.htaccess`, does nothing on the web, and nothing on the server was deleted.
- **Staging config (16 Nov):** the Owner created `config.php` in File Manager.
  - Placement took several tries. First it was one folder too deep (`…/scripts/config.php`). Then two saves in File Manager didn't reach the folder the site reads, even though File Manager showed the file. Finally it was saved with only 76 bytes; the full content was saved after that.
  - The template comment and the `scripts/` folder name in the repo probably caused the first misplacement.
  - The SETUP_KEY one-liner I gave first failed in PowerShell (`$b` was expanded by the outer shell); the corrected command worked.
  - Short-lived diagnostics were used to find the cause: names, sizes, yes/no and an error code only, never values. Each was removed and confirmed gone.
- **Setup run** (script reading the key from the Owner's secrets folder; nothing printed): migrations 0001 and 0002 were applied on staging, and the owner account was created for Mika (yuth.tto@constntdev.com). Its generated password is stored in `%USERPROFILE%\.constntdev-secrets	to-mika-staging-owner-password`.
- **Staging test** (scripted HTTP; log in `evidence/accounts/README.md`):
  - Owner signs in and adds "Example staff" (password kept in the secrets folder).
  - Staff see no Team tab. Staff POST `/admin/team`, POST `/admin/team/2/active`, POST `/admin/team/2/password` and GET `/admin/team` all return 403, and nothing changed.
  - POST without CSRF returns 403. Cookie: `secure; HttpOnly; SameSite=Lax`. Wrong passwords 1–5 give 422; the 6th gives 429.
- The Owner removed SETUP_KEY; `/team/setup` is back to 404 (checked). Sign-in still works.
- **Evidence on the task:** a link to the test log (`evidence/accounts/README.md` at 74d9948) and the staff-management screenshot. All 5 criteria ticked. **Sent for review** on 16 Nov 2026 at 11:06 PM, with notes covering the setup page and runner location as recorded deviations.

**Approved by the Owner** (chat; confirmed in the app at 11:08 PM, recorded as "approved their own work"). Status: Done (approved), 12 of 32 tasks. This unlocked "Build the menu data and the owner's menu editor".

**Next:** "Build the menu data and the owner's menu editor" (menu tables, seed of the 25 approved items, owner-only editor with photo upload). After that, "Build the pages" can read the menu from the database.

---

## Stage 20 — Development: Build the menu data and the owner's menu editor (2026-11-16) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `85583c2`; staging tag `staging-20261116-2312`):
  - Migration 0003 creates `categories`, `products`, `extras` and `product_extras`.
  - Migration 0004 is the seed, generated by `scripts/build-menu-seed.py` from the approved `design/menu.json`: 25 items, prices, hot/iced/blended, extras +₱30/+₱40, and photos pointing at the web copies.
  - Public `/menu` follows the approved board design and reads only from the database. Add buttons come with "Build pickup ordering".
  - Owner-only `/admin/menu` edits name, description, price, group, hot/iced/blended, extras, photo, show/hide and sold out, and adds items. Staff marking items sold out from the order screen belongs to "Build the staff order screen".
  - Photo uploads are checked by content (fileinfo plus getimagesize), capped at 8 MB, re-encoded and resized to fit 900 px as random-named JPEGs in `public/uploads/menu/`, where PHP is disabled. Uploaded files are git-ignored.
- **Tests:** 37 passed. They cover the seed matching `menu.json` item by item; cold brew iced only and frappe blended; owner-only edits; renamed scripts and broken images refused; resizing; and a database change showing on the page, proving nothing is hardcoded. The new foreign keys needed the test helpers to disable FK checks while emptying the database.
- **Browser:** public menu at 1280 and 375 px (no overflow, console clear) and the owner's editor. Screenshots are in `evidence/menu/`.
- **Staging:**
  - The Owner put SETUP_KEY back; migrations 0003 and 0004 were applied with the setup page (a migrations-only script that never asks for or changes the owner).
  - Scripted checks: `/menu` lists 25 items with the approved prices; staff get 403 on all editor requests; a fake `.jpg` is refused; a 2400×1600 PNG is stored as 900×600 JPEG; the uploads folder can't be listed.
  - A hidden test item "Upload test (hidden)" (#26) remains; it isn't shown publicly.
- Windows PowerShell 5 garbled `₱` in a test script saved without a byte-order mark. The script was rewritten in plain ASCII.
- **Evidence on the task:** a link to `evidence/menu/README.md` (seed check, rejected upload, owner-only, menu from the database, staging run) and the editor screenshot. All 5 criteria ticked. **Sent for review** on 16 Nov 2026 at 11:23 PM.
- The Owner removed SETUP_KEY again; `/team/setup` is back to 404 (checked).

**Approved by the Owner** (chat; confirmed in the app at 11:29 PM, recorded as "approved their own work"). Status: Done (approved), 13 of 32 tasks (41%). This unlocked "Build pickup ordering".

**Next:** "Build pickup ordering" (cart, checkout, server-side pricing, order number and order page link). "Build the pages" (home, about, visit) is also open.

## Stage 21 — Development: Build pickup ordering (2026-11-16 to 2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `9fb5008`; staging tag `staging-20261116-2337`):
  - The session cart stores only choices; names and prices always come from the database.
  - Menu Add buttons: items with options open the order page; simple items are added directly, without reloading the page when JavaScript is on.
  - Hot/iced/blended and extras are checked against the menu. Sold-out and hidden items are refused, and an item sold out after adding blocks checkout.
  - Checkout takes name, Philippine mobile number, a pickup time in 15-minute steps (from now + 15 min until 8:30 PM) and a note. Payment is at pickup; there are no online payments.
  - Each order gets an order number (TTO-0001 and up) and a private order page link. A double submit creates one order. The limits are 20 per line, 30 lines, and 5 orders per address in 10 minutes (P7).
  - Migration 0005 adds the order tables.
- **Tests:** 50 passed. They cover server-side totals with options and extras, refused choices, sold out (including sold out after adding), a tampered price, a double submit, the order number with a refused guessed link, validation, closed hours, the rate limit, and the local test clock being ignored outside local.
- **Browser:** the phone flow at 375 px with the local test clock set to an open hour (options, summary and checkout, order page). Screenshots are in `evidence/ordering/`. A first pass showed the "Add from the menu" panel beside a full cart on phones; it now shows only when the cart is empty.
- **Staging:**
  - The Owner put SETUP_KEY back, and migration 0005 was applied with the setup page.
  - Scripted checks ran at about 12:05 AM Manila, while online ordering was closed:
    - add with options and a posted price of ₱1 gave ₱390 (server price);
    - hot cold brew was refused;
    - the closed message showed with no checkout form, and POST /order was refused;
    - an item the owner marked sold out was refused, then set back;
    - a made-up order link gave 404.
  - No real order was placed on staging because ordering was closed.
- **Not yet:** customer details are not yet removed after 30 days (P4); a later task needs to add the cleanup.
- **Evidence:** `evidence/ordering/README.md` (test log and staging run) and the three phone screenshots.
- **On the task:**
  - Two links: the test log (`evidence/ordering/README.md` at commit `496f9d5`) and the screenshots folder.
  - The screenshots went in as a repository link, not file uploads. ConstntDev's page only fetches from its own site, and the built-in browser has no file picker, so they couldn't be attached directly. ConstntDev finding: there's no way to attach a file without a human picking it.
  - All 6 criteria ticked. **Sent for review** on 17 Nov 2026 just after 12:12 AM (evidence timestamps in the app), with a note about the closed-hours staging run and P4.
- The Owner removed SETUP_KEY again; `/team/setup` is back to 404 (checked).

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 just after midnight, recorded as "approved their own work"). Status: Done (approved), 14 of 32 tasks. This unlocked "Build opening hours and the pause-ordering switch".

**Next:** "Build opening hours and the pause-ordering switch". "Build the pages" and "Build the form and the search basics" are also open.

## Stage 22 — Development: Build opening hours and the pause-ordering switch (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `eef804b`; staging tag `staging-20261117-0027`):
  - Migration 0006 adds the `opening_hours` table, seeded with the sample hours.
  - One server-side check, `Ordering::state()`, decides open, paused or closed in Manila time. It drives the header chip, the menu (Add buttons off and a message saying when ordering reopens), the order page, adding to the order, and checkout.
  - The owner edits hours per day at `/admin/hours`, which gets a phone layout because the approved table didn't fit at 375 px. Staff pause and resume with one switch on `/staff`.
  - Pickup times follow the day's hours.
- **Tests:** 54 passed (4 new). They cover owner-only hours, refusal outside hours (before opening, in the last 30 minutes, on a closed day), pause and resume with checkout refused while paused, and Manila time whatever time zone the clock is given in.
  - One existing test was updated: at night the closed message now says "We open again tomorrow at 7:00 AM".
  - Finding: `useTestDatabase()` rebuilds the test database for every check, so each check has to set up its own data.
- **Browser:** checked at 375, 320 and 1280 px with the local test clock. No horizontal scroll; the console was clear apart from one dropped connection from the local PHP server. The four phone screenshots are in `evidence/hours/`.
- **Staging:**
  - The Owner put SETUP_KEY back, and migration 0006 was applied with the setup page.
  - Scripted checks ran at about 7:50 PM Manila, while the café was open. The owner briefly closed today on the hours page:
    - the menu showed the closed message with all 25 Add buttons off;
    - adding and checking out with a form from before closing were refused (422).
  - Staff then paused: the paused message showed, there was no checkout form, and a forged checkout was refused (422). A visitor couldn't resume (403). Staff resumed, and checkout came back.
  - The sample hours were restored, and ordering is not paused. No orders were created.
- **Evidence:** `evidence/hours/README.md` and four phone screenshots.
- The Owner removed SETUP_KEY again; `/team/setup` is back to 404 (checked).
- **On the task:** two links, the test log and staging run (`evidence/hours/README.md` at commit `283430f`) and the screenshots folder. All 5 criteria ticked. **Sent for review** on 17 Nov 2026 just after 8:04 PM (app time). The note mentions the phone layout for the hours page and that the pause stays on until someone turns it off.

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 in the evening, recorded as "approved their own work"). Status: Done (approved), 15 of 32 tasks. This unlocked "Build the staff order screen".

**Next:** "Build the staff order screen". "Build the pages", "Build the form and the search basics" and "Build the customer order status page" are also open.

## Stage 23 — Development: Build the staff order screen (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `8765030`; staging tag `staging-20261117-2021`):
  - The server renders the order board at `/staff`. A small script (`staff.js`) polls `/staff/orders.json` every 5 seconds while the tab is visible and swaps in the new board only when the change cursor moves. Open panels stay open, and the board isn't swapped while a cancel form is open.
  - New orders get the approved "Just in" cue, an announcement, the count in the tab title, and an optional sound turned on with one tap.
  - Status changes follow the approved transitions only, from the status shown, with time and staff member in the history. Cancelling needs a reason.
  - Sold-out items and the pause switch are on the same screen.
  - A bell icon was added for the sound button, in the same line style as the approved icon set.
- **Tests:** 58 passed (4 new). They cover what each card shows; polling with only-what-changed, the timing and the one-a-second limit; the status flow with skipping, going back and a stale second screen all refused; cancel needing a reason; history with time and staff member; and sold-out and pause from the board.
- **Browser** (375, 768 and 1280 px):
  - Bug found and fixed: the board partial was being wrapped in the customer site layout, so the customer header showed inside the board. A test now guards against it.
  - The 768 px columns were cramped, so order numbers and times now stay on one line.
  - The sold-out list was cut off at the right edge and out of menu order; both fixed.
  - Polls straight after an action caused harmless 429s; the script now waits out the second.
  - A new order appeared on the open screen 3.9 s after it was placed.
- **Staging** (about 8:22 PM, ordering open):
  - A real customer order through checkout (TTO-0001) was on the board at the next poll, about 3 s later, with items, note, phone and total. Staff moved it through preparing, ready and picked up; moving it back was refused.
  - A second order (TTO-0002) couldn't be cancelled without a reason, then was cancelled with one. Both left the board. Polls less than a second apart got 429, and a visitor was sent to sign in.
  - These are the first staging orders. They stay as named test records ("Staging test ...").
- **Not yet:** the P4 cleanup of customer details (meant to run when a team member signs in).
- **Evidence:** `evidence/staff/README.md`, three phone screenshots and one tablet screenshot.
- **On the task:**
  - Two links: the test log, timing and staging run (`evidence/staff/README.md` at `9d53f8c`), and the screenshots folder. All 5 criteria ticked.
  - **Sent for review** on 17 Nov 2026 at about 8:30 PM, with a note. The script submit didn't register this time; pressing the button itself worked.

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 in the evening, recorded as "approved their own work"). Status: Done (approved), 16 of 32 tasks.

**Next:** "Build the customer order status page" and "Build the daily orders and sales summary" (both follow the order screen in the build order). "Build the pages" and "Build the form and the search basics" are also open.

## Stage 24 — Development: Build the customer order status page (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `aa9a475`; staging tag `staging-20261117-2038`):
  - New polling endpoint `/order/{token}/status.json`, sending only the status and when it changed.
  - The order page checks every 10 s while visible, swaps in the new status with an announcement, and stops once the order is picked up or cancelled.
  - The page now has picked-up and cancelled states (the cancellation shows the staff's reason) and is never cached.
- **Tests:** 61 passed (3 new). They cover each status headline, the endpoint's two fields, the final states, the 10-second check, and the one-a-second limit. Changed, guessed, number, id, all-zero and short links are all refused on both the page and the endpoint. No surname, phone, café note or staff name appears, and the page works after the P4 removal.
- **Browser:**
  - With the customer page in one tab and staff on `/staff` in another, "preparing" appeared after 3.9 s and "ready" after 8.9 s.
  - Network check: one status check every 10 s, no 429s.
  - A screenshot of each of the five statuses at 375 px is in `evidence/order-page/`.
  - The pickup time appeared twice on active orders; the second one now shows only once the order is finished.
  - Findings, local only: the built-in PHP server answers one request at a time, so with two polling tabs a stylesheet once took 19 s. The pane's screenshots were scaled until the size was reapplied before loading the page.
- **Staging:** after ordering closed, the picked-up (TTO-0001) and cancelled (TTO-0002) pages and their status checks were right and never cached. All guessed and changed links gave 404, and no surname, phone or note appeared. The live status change was timed locally.
- **Evidence:** `evidence/order-page/README.md` and five phone screenshots.
- **On the task:** two links, the test log and staging check (`evidence/order-page/README.md` at `6fde390`) and the screenshots of each status. All 3 criteria ticked. **Sent for review** on 17 Nov 2026 at 8:47 PM, with a note.

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 in the evening, recorded as "approved their own work"). Status: Done (approved), 17 of 32 tasks.

**Next:** "Build the daily orders and sales summary" (the last ordering task; it should also carry the P4 cleanup of customer details). "Build the pages" and "Build the form and the search basics" are also open.

## Stage 25 — Development: Build the daily orders and sales summary (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `b3ec0f7`; staging tag `staging-20261117-2051`):
  - Owner-only `/admin/summary` for a chosen Manila day, following the approved design. It shows sales (picked up), orders, average order and cancelled, plus top items with bars and a cancelled list with reasons. Still-open orders appear in a note and aren't counted as sales.
  - Everything is computed with SQL from stored orders; nothing is typed in. Bar widths are CSS classes because the security policy blocks inline styles.
  - **P4** (approved in the package, not built by an earlier task): customer name, phone and notes are removed 30 days after pickup or cancellation, when a team member signs in. Order numbers, items and totals stay. This is noted on the task for review.
- **Tests:** 65 passed (4 new):
  - a sample day with picked-up, cancelled and still-open orders and another day, checked against a direct sum of stored totals;
  - Manila midnight boundaries, including 7:30 AM, which is still the previous day in UTC;
  - owner only;
  - the P4 removal at 31 and 29 days and for still-open orders, with the summary unchanged.
- **Browser:**
  - The local summary for 17 Nov (₱855 from 3 picked-up orders) matched a direct database check.
  - On phones the cancelled table squeezed the reason to one word per line, so it's now a simple list.
  - The bars are correct once their grow animation finishes.
- **Staging:**
  - The owner saw ₱315 (TTO-0001 picked up) with TTO-0002 listed as cancelled ("Staging check order"); the previous day was empty and a future date showed today.
  - Staff got 403 and no tab; a visitor was sent to sign in.
- **Evidence:** `evidence/summary/README.md` and two screenshots.
- **On the task:** two links, the test log with sample orders, P4 and the staging check (`evidence/summary/README.md` at `8a472d4`), and the screenshots. All 4 criteria ticked. **Sent for review** on 17 Nov 2026 at 8:58 PM, with a note that P4 is included. The first press didn't register because the page was reloaded too soon; the second went through.

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 in the evening, recorded as "approved their own work"). Status: Done (approved), 18 of 32 tasks. All the ordering tasks are now done.

**Next:** "Build the pages" (home, about, visit us) and "Build the form and the search basics" are the last two Development tasks. Then Quality and client review.

## Stage 26 — Development: Build the pages (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Built** (commit `5804a27`; staging tag `staging-20261117-2108`):
  - Home in full, About and Visit us, following the approved designs and the approved text.
  - Café details and hours come from the owner's settings, on Home, Visit us and the footer, so a change by the owner shows everywhere.
  - Home's featured items are read from the menu database, with the same Add buttons as the menu (shared partial).
  - The map is town level with an "Open in Maps" link, as approved.
  - The design's inline styles became CSS classes.
  - With this, every approved page exists and every header and footer link works.
- **Tests:** 69 passed (4 new):
  - every page reachable with one heading, no inline styles and CSRF on forms;
  - content checked against `design/menu.json` and the café settings, including after the owner changes hours, a price and the phone;
  - no placeholder words on any public page;
  - the Home Add buttons.
  - The first version of the placeholder check flagged "lorem" in "Explore" + "Menu", because stripping tags joined the words. The test now puts spaces where tags were and matches whole words.
- **Browser:** `/`, `/about`, `/visit`, `/menu` and `/order` at 1280 and 375 px had no horizontal scroll, no broken images, no failed requests and no console errors. Full-page desktop screenshots were taken with headless Chrome, phone ones in the pane.
- **Staging:** at about 9:09 PM, all pages returned their headings with no inline styles. The prices, hours, sample address and map link were as approved, all 15 images loaded, and the 9 Add buttons on Home were off because ordering had closed.
- **Evidence:** `evidence/pages/README.md`, three desktop and two phone screenshots.
- **On the task:**
  - This task's evidence form asks for proof by requirement. The README link is filed as the browser check, with five staging links (Home, About, Visit us, Menu, Order) as "Staging links to each page", plus the screenshots folder. All 4 criteria ticked.
  - **Sent for review** on 17 Nov 2026 at 9:18 PM, with a note.
  - ConstntDev finding: an evidence description over 160 characters is refused with a highlighted field, but a scripted submit gives no other sign; the first link silently failed for that reason.

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 in the evening, recorded as "approved their own work"). Status: Done (approved), 19 of 32 tasks.

**Next:** "Build the form and the search basics", the last Development task. Then Quality and client review.

## Stage 27 — Development: Build the form and the search basics (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Scope (Owner decision, 17 Nov 2026):** search basics only. The task is generic; its contact form, which emails submissions, isn't in Mika's signed site map, and P6 / ARCHITECTURE / INTEGRATIONS say this version sends no email. The Owner chose "Search basics only": the four form criteria are marked not applicable on the task, with the reasons. A form would be a change request.
- **Built** (commit `30075d0`; staging tag `staging-20261117-2127`):
  - A title, description, canonical URL and Open Graph / Twitter card tags on every public page.
  - Order, error and team pages are never indexed.
  - `/sitemap.xml`, and production robots rules that keep private paths out and name the sitemap.
  - A 1200 × 630 sharing image made from the approved hero photo and badge logo. The badge is clipped to its oval because the logo file has a black square behind it.
  - Absolute URLs come from `APP_URL` only.
- **Tests:** 72 passed (3 new): unique titles and descriptions within length limits, with sharing tags; private pages noindex on the live site; sitemap and robots. The foundation robots test was updated. One description was 161 characters and was shortened.
- **Link preview:** a simulated card drawn from staging's real tags and image, clearly labelled. Staging blocks crawlers, and the address wasn't sent to a third-party preview service; a real check belongs to "Go live and check the live site".
- **Staging:** every public page has its title and sharing tags with absolute staging URLs. The image is 200, the sitemap is 200 as XML, staging robots still `Disallow: /`, and the order page is noindex.
- **For launch:** `APP_URL` must be the live address in the production config.
- **Evidence:** `evidence/search/README.md`, `link-preview-simulated.jpg` and `sharing-image.jpg`.
- **On the task:**
  - A scope note (the Owner's decision, citing the signed site map and P6, listing the four form criteria word for word). Then the four form criteria were removed, because ConstntDev has no "not applicable" state; the task history records each removal.
  - Evidence by requirement:
    - link preview (simulated, labelled);
    - "test submission": a not-applicable note;
    - browser check: the README;
    - the README and the sharing image as other evidence.
  - The 3 search criteria are ticked. **Sent for review** on 17 Nov 2026 at 9:38 PM, with a note.
  - ConstntDev findings:
    - there's no "not applicable" option for criteria or evidence requirements;
    - evidence requirements stay mandatory after their criteria are removed, so "test submission" needed a not-applicable note before the task could be sent.

**Approved by the Owner** (chat; confirmed in the app on 17 Nov 2026 in the evening, recorded as "approved their own work"). Status: Done (approved), 20 of 32 tasks. **The Development stage is complete** (10 of 10).

**Next:** Quality and client review: "Security review", "Test the site", "Client review on staging" and "Test ordering end to end".

## Stage 28 — Quality and client review: Security review (2026-11-17) — DONE (approved)

**Role:** Constant Development (developer, Claude Code).

- **Reviewed** the `docs/SECURITY.md` checklist against the code, the repository and staging:
  - all 16 POST routes, for server-side checks and CSRF;
  - all 16 team routes, for role checks;
  - every `<?=` in the views, for escaping, and every SQL call built from variables;
  - the full git history (78 commits), for secrets;
  - HTTPS, headers and cookies on staging;
  - 20 private paths on staging (all refused, except `/default.php` and `/design/`, which are noted);
  - dependencies: no third-party code; PHP 8.3.36 is the current 8.3 security release per php.net; MariaDB is managed by Hostinger.
- **Fixed** (commit `7dd7d1c`, staging tag `staging-20261117-2146`):
  - `X-Powered-By: PHP/8.3.36` removed;
  - a new password set by the owner now signs the staff member's existing sessions out.
  - Existing sign-ins had to sign in once more after the deploy; owner and staff sign-in were rechecked on staging.
- **Tests:** 76 passed (4 new, run across all routes): CSRF on every POST, role on every team route, sessions ending on sign-out, account off and new password, and no secrets tracked.
- **Known limitations:** Hostinger's `/default.php` placeholder on staging (to remove with the Owner's approval, never in production); `/design/` must not reach production; HSTS for the live domain; the pre-launch checks are listed in the report.
- **Evidence:** `evidence/security/README.md`.
- **18 Nov 2026:**
  - ConstntDev wouldn't send the task until a review was completed on the project's **Security tab**. Its 18 areas were filled in from the report (16 passed; Sessions and Production configuration with findings), and three findings were recorded.
  - The two code fixes were marked fixed with how they were fixed. For the third, `/default.php`, the Owner chose **"Delete it"**: it was deleted through Hostinger's file browser (DELETE 204), staging `/default.php` is now 404 and `/` is still 200, and the finding was marked fixed.
  - Security review 1 completed at 12:07 PM (16 passed, 3 findings, all fixed).
  - New note for launch: a static `robots.txt` from the placeholder stage is in the staging folder and must not reach production.
  - ConstntDev finding: the "Security review" task depends on the Security tab review, but the task page doesn't say so until "Send for review" is pressed.
- **On the task:** the report (security checklist), the fix commit and the security tests as evidence. All 4 criteria ticked. **Sent for review** on 18 Nov 2026 at 12:08 PM, with a note.

**Approved by the Owner** (chat; confirmed in the app on 18 Nov 2026 at 12:10 PM, recorded as "approved their own work"; the Owner completed the confirmation in the browser pane). Status: Done (approved), 21 of 32 tasks.

**Next:** "Test the site", "Client review on staging" and "Test ordering end to end" (Quality and client review).

## Stage 29 — Quality and client review: Test the site (2026-11-18) — APPROVED

**Role:** Constant Development (developer, Claude Code).

- **Tools:**
  - With the Owner's approval, Lighthouse 12.8.2 was downloaded from npm into a temporary folder.
  - Chrome 157 and Edge 157 were driven over the DevTools protocol by a small Node script.
  - Hostinger's CDN shows automated browsers a "Checking your browser" page on staging, so the Lighthouse and two-browser runs used the local build (same code). Staging was tested with curl scripts and the built-in browser.
- **Results:**
  - A link crawl found 159 links and files, all OK.
  - A real order on staging (TTO-0003, phone size, real clicks): checkout errors shown, then staff moved it through every status, and the customer page followed in 1.3–4.4 s.
  - Earlier acceptance criteria were rechecked for all 11 completed tasks (76 tests, plus a read-only staging recheck on the release).
  - Chrome and Edge: 14 pages at 375, 768 and 1280 px with no sideways scroll; keyboard sweeps with the skip link first on 28/28 and visible focus at every stop.
  - Lighthouse: accessibility 100 on every page, best practices 100, performance 80–99.
- **Fixed** (`ebf3d7e`, `87f930c`, `1fc01f6`):
  - Images: smaller copies of the approved images (320 px thumbnails, also for owner uploads; 920 px hero; 800 px section photos; small badge and favicon). Page weight halved, and performance rose from 73–89 to 80–99.
  - Footer heading order.
  - Focus outline on the time and date pickers.
  - Checkout errors brought into view. The first version was undone by the browser's scroll restoration; it now runs after load.
- **ConstntDev:** a staging release was recorded ("Build complete, ready for testing", `1fc01f6`, team only), and test run 1 was completed against it.
- **Launch notes:** check that the CDN bot check doesn't block PageSpeed, search engines or link previews on the live domain. Hostinger re-encodes JPEGs (files intact).
- **Evidence:** `evidence/testing/README.md`, `lighthouse-summary.txt`, and phone screenshots from the real order, Chrome and Edge.
- **Sent for review** (ConstntDev, 18 Nov):
  - All 5 criteria ticked.
  - Evidence: the auto-added "Test run 1, completed" link (Test results), plus links to the report and to the screenshots folder at `2af3a11`.
  - A summary note for the reviewer.
- **ConstntDev finding:** the task was unassigned. Until it was assigned (Edit task → assignee → Save task), criteria ticks didn't persist and the evidence form didn't show the URL field. ConstntDev gave no message explaining either.
- **Approved** by PAUL JAMES CONSTANTINO in ConstntDev on 18 Nov 2026, 11:29 PM (self-approval; the task shows "Done (approved)").
- **Next:** "Client review on staging" and "Test ordering end to end" (Quality and client review).

## Stage 30 — Quality and client review: Test ordering end to end (2026-11-18/19) — APPROVED

**Role:** Constant Development (developer, Claude Code).

- **Order of tasks:** the Owner asked to start "Client review on staging", but ConstntDev has it waiting for "Test ordering end to end", so that task ran first, with the Owner's OK.
- **Method:**
  - A script (`evidence/ordering-e2e/e2e-staging.ps1`) drove staging as a customer, the example staff account and the owner, and recorded expected and actual results for 31 cases.
  - Two orders were placed by hand in the built-in browser: phone size (TTO-0007) and computer size (TTO-0008).
- **Opening hours:**
  - The closed cases ran at 11:30 PM, while staging was really closed.
  - Pickup times can't cross midnight, so the rest ran after 12:00 AM with Thursday opened from 12:00 AM to 11:59 PM through the owner screen. The sample hours were restored and checked afterwards.
  - The Butter Croissant price/hide test and the sold-out and pause tests were all undone.
- **Results:** 31/31 pass. Customer pages followed staff changes in 5–8 s and stopped checking after Picked up. The daily summary matched the orders exactly (₱950, 3 orders, 2 cancelled with reasons).
- **Defect found and fixed:** after a refused checkout the focused field had the cursor at the start, so typed text went in front of the kept number.
  - Fixed in `public/assets/js/site.js`; tested locally, deployed to staging (file checksum matches) and re-tested there at phone size.
  - Staging tag `staging-20261119-0015`.
- **Test-script faults:** the first run stopped on three script errors (a PowerShell alias clash, a total regex, console encoding). It was fixed and run again. Its order TTO-0004 was cancelled with that reason.
- **Found, not mine:** `scripts/config.example.php` had real staging values (database password and setup key) in the working copy, edited at 11:45 PM on 18 Nov. The "no secrets in the repository" test caught it. They are not in git history and were not committed. The Owner is asked to clear them from the example file. Because the password appeared in a local test log, rotating it is recommended.
- **ConstntDev:** the Owner signed in as Mika in the browser pane to look at her client area themselves; Claude Code filled in only her email address and handled no password.
- **Evidence:** `evidence/ordering-e2e/` (README test record, results.txt, the script, 4 phone screenshots).
- **Sent for review** (ConstntDev, 19 Nov):
  - All 3 criteria ticked.
  - Evidence: 3 links at `4977b91`, namely the test record, the evidence folder and the fix commit.
  - A summary note for the reviewer.
- **Approved** by PAUL JAMES CONSTANTINO in ConstntDev on 19 Nov 2026, 12:25 AM (self-approval; "Done (approved)").
- **Next:** "Client review on staging" (now unblocked).

## Stage 31 — Quality and client review: Client review on staging (2026-11-19) — DONE (approved by the client) · QUALITY AND CLIENT REVIEW COMPLETE

**Role:** Constant Development (developer, Claude Code).

- **Task assigned** to PAUL JAMES CONSTANTINO first, because ticks and evidence don't save on an unassigned task (see Stage 29).
- **Staging release recorded:** "Ready for client review (staging-20261119-0015)", commit `4977b91`, with notes on what changed. With the Owner's approval in chat ("Approve and send"), it was **shared with the client**. The task's evidence check "A staging release is shared with the client" now shows done.
- **Request sent** (Owner approved the exact text in chat). Sent through Client actions → Ask the client for something:
  - type: Ask for approval;
  - title: "Review the website on staging";
  - linked to "Client review on staging";
  - needed by 26 Nov 2026;
  - status: Waiting for client.

  The details ask Mika to:
  - go through every page on a phone and a computer, including ordering and the order page;
  - optionally sign in to the owner screens with her café owner account (the sign-in is passed on separately, never by message);
  - note that the café details are samples and that "E2E test" orders are test orders;
  - then approve for launch or list corrections (new requests become change requests).

  ConstntDev emails her a notice (not checked in her mailbox this time).
- **Correction (Claude Code):** earlier that night, asked for Mika's ConstntDev password, Claude Code wrongly said it had none. The Owner-authorized test password for her staging client account has existed since 13 Nov, at `%USERPROFILE%\.constntdev-secrets\tto-mika-staging-client-password` (Stage 5b). It was never shown in chat.
- **Next:** Mika reviews and answers in her client area. Then corrections, if any, and the Owner marks the task done.

**Incident (Claude Code, 19 Nov):** a log commit was made with `git commit -a`, which also took `scripts/config.example.php` from the working copy. That file then held the real staging database password and setup key, and it was pushed to the private GitHub repository.
- **Kept safe:** the working-copy file with the values was saved to the Owner's secrets folder (outside every repo).
- **Removed:** the blank example was restored at once. Then, with the Owner's approval ("Yes, rewrite history"), the last three commits were rebuilt without the values and force-pushed, so no commit on `main` contains them.
- **Still to do (Owner):**
  - change the staging database password in hPanel, and update the server `config.php`;
  - remove `SETUP_KEY` from the server config.

  GitHub may keep the old commit reachable by its ID for a while, so changing the password is what closes it.
- **Rule for Claude Code from now on:** never `git commit -a`; stage named files only.
- **Owner rotation (19 Nov, about 12:45 AM):**
  - The Owner changed the staging database password in hPanel and removed `SETUP_KEY` from the server `config.php`.
  - At first the new password in `config.php` didn't match. Home, Menu and Order returned 500, while the hours fell back to their built-in defaults, which hid the problem in the header.
  - Once the Owner corrected it, staging was rechecked read-only:
    - all pages 200 (not-found 404, setup page 404);
    - 25 menu items at the approved prices;
    - owner and staff sign-in work; staff refused on owner pages;
    - CSRF on all 31 forms; security headers present;
    - the 19 Nov summary still shows ₱950, 3 orders and 2 cancelled.
- **Note for later:** when the database is unreachable, the opening hours quietly show their defaults. Worth considering a visible "closed" state instead, as a change request if wanted; it's not in the approved scope.
- **ConstntDev outage during the rotation (19 Nov):**
  - ConstntDev's own database password was also changed, and every `/app` page showed "Something went wrong".
  - The Owner fixed it.
  - Rechecked: the project shows 23 of 32 tasks done, with Quality and client review at 3 of 4. "Client review on staging" still shows the shared release (done) and Mika's request "Review the website on staging" as Waiting for client. Nothing else changed.
- **Customer role (Owner: "You answer as Mika"), 19 Nov:**
  - **Review:** Claude Code first reviewed the staging site as the customer. No content or price errors; About matches the menu. Open points already on record: the café details are samples, and Mika's café-owner sign-in hasn't been passed to her.
  - **Sign-in:** the Owner's session was signed out, and Mika's client area was signed in with her stored staging test password (Stage 5b).
- **ConstntDev finding (blocks this task):** Mika's client area doesn't show the request.
  - Her project page says "What we need from you: Nothing right now", even after a reload, and the overview has no request either. So she can't answer "Review the website on staging", which the team side shows as Waiting for client, needed by 26 Nov.
  - The same page shows "Quality and client review: complete" and "Stage 5 of 6: Launch", although "Client review on staging" isn't done (team side: 3 of 4).
  - The shared release does show correctly under "Preview your website".
  - Earlier approval requests did reach her (Stages 13 and 16, through the emailed notice).
  - Mika was signed out without answering. Nothing was submitted for her.
- **Resolved: no ConstntDev bug.**
  - **Investigation:** the Owner exported ConstntDev's staging database (backup of 12:49 AM, restored into a throwaway local database and deleted afterwards). In it the request was OPEN and the stage not complete.
  - **What actually happened:** the Owner, acting as the customer, had **signed the approval as Mika at 12:58 AM** from her side. What Claude Code saw a few minutes later (no request waiting, 3 signed approvals, Quality complete) was that sign-off. The ConstntDev repository was not changed.
- **Client sign-off (Owner as Mika):** "Review the website on staging" approved by Mika Santos on 19 Nov 2026, 12:58 AM, with no comment.
  - Signed name: "MIKA".
  - Statement: "I have reviewed the details above and approve them on behalf of T'TO Coffee and Tea."
- **Task result:** "Client review on staging" is **Done (approved)**.
  - All 3 criteria were ticked by Mika Santos.
  - The evidence "The client's answer to the client action, approved" was added automatically.
  - The project is at 24 of 32 tasks. **Quality and client review is complete**, and Launch is the current stage.
- **ConstntDev observations (not blocking):**
  - Signing ticked all three criteria in the client's name, including "Corrections made", although no corrections were asked for.
  - The task went straight to Done (approved), while the task says "then the Project Lead marks it done".
  - The automatic evidence note is dated 2026-11-18 (UTC), while the sign-off shows 19 Nov (Manila).
- **Still open before launch:**
  - the café's real address, phone and map (the site shows samples);
  - passing Mika her café-owner sign-in safely;
  - the domain (Mika asked for help choosing one closer to launch).
- **Next:** Launch stage. "Pre-launch security check" and "Prepare production and re-check the hosting" can start.

## Stage 32 — Launch: Pre-launch security check (2026-11-19) — APPROVED

**Role:** Constant Development (developer, Claude Code).

- **Task assigned** to PAUL JAMES CONSTANTINO.
- **Check:** ConstntDev's five-check prompt (Security tab), run read-only on the release on staging: `4977b91`, tag `staging-20261119-0015`. Later commits change docs only. It was checked out in a temporary folder, removed afterwards.
  - Live requests to staging: `/uploads/`, `/app/*`, `/.htaccess` and `/migrations/*.sql` all return 403.
  - History scan: 99 commits, only made-up values in tests.
- **Results** (uploaded as run 1, 1:14 AM; `security-check-results.json` is kept out of git):
  - Pass: database access rules, file storage, server login checks, secrets.
  - **Fail: rate limits.** `/cart/add`, `/cart/update` and `/order/{token}/status.json` (for a visitor without a session) have no limit. Low severity; recommendation: fix before launch.
  - Score: 4 of 5 (80%).
- **Owner decision:** "Approve the fix" (chat). Recorded on the Security tab as "Fix approved", with a note.
- **Checked first:** Hostinger's CDN passes the visitor's own address in `REMOTE_ADDR`, so per-visitor limits work (including the existing order limit).
  - How: a throwaway page with a random name showed only the caller's own headers, read once and deleted (204, then 404).
- **Fix** (`c978469`, `e583989`):
  - New `Tto\Http\RateLimit`: 10 requests a second per visitor address for `/cart/add` and `/cart/update` (shared) and `/order/{token}/status.json`, with or without a session, before any database read. Refusals get 429 with `Retry-After: 1`.
  - Counters are small files in `private/tto-coffee-and-tea-1/rate-limit` next to `config.php`. The first deploy used the shared temporary folder, which isn't writable on Hostinger; the limiter stayed open by design, and it now logs when that happens.
  - Test: `SecurityTest` "RATE LIMITS on public routes". 77/77 pass.
- **Staging:** deployed and tagged `staging-20261119-0117`. Recorded in ConstntDev as the team-only release "Pre-launch security fix".
  - 30 simultaneous status checks: 20 through, 10 refused with 429, allowed again after 2 s.
  - 20 cart posts with a real session: 10 through, 10 refused.
  - Identical simultaneous requests are merged by the CDN, so the bursts used distinct query strings.
- **Re-check (run 2, release `e583989`):** 5 of 5 (100%). ConstntDev: "Ready. Every check passes". The security pack for run 2 was added to the task automatically.
- **Sent for review:** 5 criteria ticked (no exceptions were needed). Status: In review, for the Owner.
- **For production:** confirm the database user's privileges, and that the rate-limit folder can be created next to the production config.
- **Approved** by PAUL JAMES CONSTANTINO in ConstntDev on 19 Nov 2026, 1:29 AM (self-approval; "Done (approved)"). The project is at 25 of 32 tasks.
- **Next:** "Prepare production and re-check the hosting". It needs Owner decisions on the domain, the production hosting setup, and the café's real details before go-live.

## Stage 33 — Launch: Prepare production and re-check the hosting (2026-11-19) — DONE (approved) · PLAN CHANGED

**Role:** Constant Development (developer, Claude Code).

- **Task assigned** to PAUL JAMES CONSTANTINO.
- **Hosting re-check** (read-only Hostinger API): CONSTNTDEV's order 200307507 is still `hostinger_business`, active, the same plan confirmed on 13 Nov. Nothing to buy. The staging database uses 2 MB of 3 GB; database users have Hostinger's default full rights on their own database only.
- **Owner decisions (chat):**
  - live address **ttocoffeeandtea.constntdev.com**;
  - **kept out of search** (fictional café);
  - **the marked sample café details stay**;
  - Claude Code creates the website, and the Owner creates the database and writes the config.

  Recorded in `docs/DECISIONS.md` and `docs/ARCHITECTURE.md`.
- **Website created** (`hosting_websites_create`, setup completed in 8 s): `ttocoffeeandtea.constntdev.com`.
  - Its own addon website, folder `/home/u786398934/domains/ttocoffeeandtea.constntdev.com/public_html`.
  - DNS resolves; HTTP redirects with 301 to HTTPS; Hostinger's placeholder is served.
  - Certificate for the name, valid to 16 Feb 2027.
  - Not created by Claude Code: the database, because the API needs the password in the request, and Claude Code doesn't handle production passwords.
- **Code for production** (`2316058`, `fd8e6f0`, deployed to staging, tag `staging-20261119-0133`; 78/78 tests):
  - Indexing now needs `APP_ENV=production` **and** `SEARCH_INDEXING=on`. Off by default, so production sends noindex, `X-Robots-Tag` and robots `Disallow: /` like staging.
  - The server config is found next to `public_html` whether the site is a folder inside it (staging) or `public_html` itself (production) (`Config::domainDir`).
  - `scripts/config.production.example.php` has the production settings with blank database values.
  - Staging rechecked: pages 200, 25 menu items, noindex and Disallow as before.
- **Backups:** Hostinger's daily backups cover `public_html` (code and menu photos in `uploads/`) and the databases. The `private/` folder (config, rate-limit counters) isn't covered; the config is rebuilt from the example plus the password the Owner holds.
- **Plan changed (Owner, 19 Nov, before any database or deploy):** "let us actually not proceed with setting up ttocoffeeandtea.constntdev.com, just treat the current development as the final website since the purpose is for case study and portfolio for constntdev. but mark the remaining tasks and just add notes of this decision so we still follow the playbook". So no production database, config or deploy was made (see Stage 34).

## Stage 34 — Launch and Handover closed under the Owner's decision: the current site is the final website (2026-11-19)

**Role:** Constant Development (developer, Claude Code). **Owner decision (chat, 19 Nov):** treat the current site, https://tto-coffee-and-tea-1.dev.constntdev.com, as the final website for the case study, and close the remaining tasks with notes so the playbook record stays complete.

- **Recorded in ConstntDev:** decision "The current site is the final website; no separate production launch" (Risks, issues, decisions; team only; affects Launch and Handover). Also recorded in `docs/DECISIONS.md` and `docs/ARCHITECTURE.md`.
- **Handover choice:** asked how to close the Handover tasks, which ConstntDev only sends to review once real items exist, the Owner chose **"Short real versions"**.
- **How each task was closed.** Approvals were made by the Owner's account (self-approval), as the Owner asked.
  - **Prepare production and re-check the hosting** (approved 6:27 PM):
    - "Re-checked before launch" recorded on the Hosting tab (2:07 AM).
    - All 6 criteria are true for the current site, two of them worded "any…" (no existing site to back up, no client package).
    - Deployment-checklist note added.
    - The live address on the Launch tab = the current site. ConstntDev requires it before review, and it's accurate under the decision. A first note saying the Launch tab was unused was withdrawn and replaced.
  - **Go live and check the live site** (approved 6:36 PM):
    - Launch tab 4 of 4: launch approved (the Owner's decision, with the checks before it); deployment recorded as code `fd8e6f0`, tag `staging-20261119-0133`.
    - Production check 1 completed: 12 areas passed, integrations not applicable. Checked live for it on 19 Nov:
      - link crawl: 14 pages, 159 links, all 200;
      - read-only recheck;
      - the full ordering test (29/29; new test orders TTO-0009 picked up and TTO-0010 cancelled, hours restored);
      - the main pages at 375 px (no sideways scroll or broken images);
      - HTTPS, certificate to 10 Feb 2027, HSTS.
    - "Staging protected or removed" was replaced with "No separate staging to protect: the current site is the live site".
  - **Write the client guide** (approved): a short guide written and shared with Mika on the Handover tab. It covers signing in, the menu, opening hours, orders, sold out, pause, the daily summary, team accounts and help (inquire@constntdev.com). No passwords. Labels checked against the screens.
  - **Write the technical notes** (approved): team-only notes on the Handover tab, covering the site and code, hosting and folders, the config path (secrets named only), the database, deploy and rollback, migrations, backups and maintenance.
  - **Hand over access** (approved):
    - Handover confirmed on the Handover tab with all three checklist items "Not applicable" and explained (CONSTNTDEV keeps hosting and access; nothing transferred; no team to train), and support details shared.
    - Three criteria about transferring access were replaced by one recording this.
  - **Walk the client through the site** (approved 6:49 PM): no session held (no real café team). Its two criteria were replaced by one recording this, and a session-notes note points to the client guide.
  - Project at **31 of 32 tasks**.
- **Not used:** the website `ttocoffeeandtea.constntdev.com`, created on 19 Nov (empty, Hostinger placeholder, certificate issued), is still on the Hostinger account. Removing it needs the Owner's OK.
- **Final confirmation:**
  - Request sent (the Owner approved the exact text, "Approve and send"): Client actions, Ask for approval "Confirm your website is complete", linked to "Final confirmation", needed by 26 Nov.
  - Claude Code's attempt to answer as Mika failed ("Email or password is incorrect"): her stored test password is outdated since the Owner reset it that night. Claude Code stopped, with no retries.
  - **The Owner answered as Mika** (approved 19 Nov, 6:54 PM). ConstntDev ticked all 3 criteria in her name, added her answer as evidence and marked the task Done (approved).
- **Result: 32 of 32 tasks done.**
  - Handover tab at 3 of 5. Step 4, "Client's confirmation", is separate from the tasks; ConstntDev says it's needed for referral commission only.
  - Step 5, "Complete the project", has every check met. Completing makes the project read-only and tells the client.
- **Owner decisions (chat): "Complete it" and "Remove it".**
  - **Unused website removed:** first checked that it held only Hostinger's `public_html/default.php` and that no database was assigned to it. Then `hosting_websites_delete` on `ttocoffeeandtea.constntdev.com` (accepted). It's gone from the account's website list and the address no longer answers; the final site still returns 200 on Home, Menu, Order and sign-in.
  - **Project completed in ConstntDev** (19 Nov), with team-only lessons learned:
    - tests and staging rechecks worked;
    - the `commit -a` secrets incident;
    - rotating two database passwords at once took both staging sites down;
    - Hostinger's temp folder and CDN merging hid the rate-limit fix;
    - unassigned tasks fail silently;
    - suggestion: a case-study path in the playbook.

    Status: **Completed**. Handover tab 4 of 5; step 4, "Client's confirmation", is left open (referral commission only).
- **Still to tidy (Owner):** the stored test password for Mika's client area (`tto-mika-staging-client-password`) is outdated since the reset on 19 Nov.

**PROJECT COMPLETE (19 Nov 2026).** Final website: https://tto-coffee-and-tea-1.dev.constntdev.com (code `fd8e6f0`), a CONSTNTDEV case study.

---

## Change request after completion — the owner resets her own password (20 Nov 2026)

**Request (Owner, chat):** the Owner forgot the T'TO owner password and asked for a feature where the owner can change a forgotten password herself, instead of a database reset. Owner's choices: an **email reset link** (over recovery codes or a server key) and **record it as a change request** in ConstntDev. No charge (demonstration project).

- **Built** (`fe84ddb`, docs fix `e0583ff`; staging tag `staging-20261120-0109`): "Forgot your password?" on the team sign-in page. An active owner gets a single-use, 30-minute link by email (Hostinger SMTP, `MAIL_*` settings). The reply is the same for any address. Only a SHA-256 hash of the token is stored. Limits: 3 an hour per email, 10 per address. The new password signs out other sessions and clears failed sign-ins. Staff still get a new password from the owner. P6 in `docs/SECURITY.md` is updated.
- **Tests:** `tests/PasswordResetTest.php` (7 checks); all 85 pass.
- **Deployed by the Owner:** the Hostinger API no longer offers the file-upload credentials P8 used, so the Owner uploaded a zip of the 9 changed files with File Manager and extracted it into `public_html/tto-coffee-and-tea-1/`. The first extraction went elsewhere; the second landed correctly, checked through the API's file listing. The Owner created `password_resets` (migration 0007) in phpMyAdmin and added the `MAIL_*` settings to `config.php`.
- **Checked live:** `/team/forgot` 200, the sign-in page links to it, the made-up-address reply is neutral, an unknown token answers 410 with `no-store`, and code and SQL files answer 403. The `.htaccess` `Referrer-Policy` takes precedence over the page's `no-referrer`. That's fine: the site-wide policy never sends the path to other sites.
- **Mail settings:** the first reset email didn't go out because `config.php` still had the example values for `MAIL_USER`, `MAIL_PASS` and `MAIL_FROM` (Hostinger's outbound log was empty). The Owner corrected them and signed in as the owner.
- **Change request in ConstntDev: not possible.** The project is Completed, and its Changes tab is read-only ("No change requests", with no form). **Finding (ConstntDev):** there's no way to record a change requested after completion, such as a care or maintenance change, on a completed project. Recorded here and in DECISIONS.md instead.

---

## CONSTNTDEV case study published (20 Nov 2026)

The Owner asked for this project to become the first public case study on the CONSTNTDEV website, on staging and production. The site itself stays where it is.

- **Plan:** approved by the Owner. The plan and copy are in the session notes; the copy is in the ConstntDev editor.
- **ConstntDev change:** case studies can now show screenshots (Decision 112, PR #92). It's live on both sites; the Owner applied the migration on each database.
- **Screenshots:** 13 taken on the live site and 12 used, plus the cover (`evidence/case-study/`). Sample order TTO-0011 was placed and moved to Picked up for them.
- **Published by the Owner** on staging (linked to TTO-COFFEE-AND-TEA-1) and on production: https://app.constntdev.com/case-studies/tto-coffee-and-tea. It's labelled Demonstration, with a note that the café and its people are samples. Mika isn't named or quoted, and there are no business results, only the checks recorded here.
- **Checked** on both sites at desktop width and 375 px.
