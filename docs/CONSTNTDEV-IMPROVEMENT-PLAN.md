# Plan: CONSTNTDEV improvements from T'TO, with Modern Web Guidance

For the Owner's approval, batch by batch. Prepared 19 Nov 2026. **Plan only: no ConstntDev code changed yet.**

Built from `docs/PROCESS-REVIEW.md` (findings A1–A19, P1–P10, F1–F8, T1–T8, X1–X5) and `docs/MODERN-WEB-GUIDANCE-PLAN.md`. Goal: the next portfolio project runs on an improved ConstntDev with fewer approvals, no silent failures, the right playbook, and less Claude Code usage.

## How the work will be done

- **Where:** the ConstntDev repository, in its own git worktree per batch (the main checkout is on `feature/notice-bar` with other work; it won't be touched). One branch and one PR per batch, following ConstntDev's rules: READ → UNDERSTAND → SCOPE → CHANGE → TEST → DOCUMENT, a numbered Decision (next free: **113**), `docs/BUILD-STATUS.md` updated, `scripts/test-*.ts` suites added and the full suite run, walkthrough check where a screen changes, migration table names checked for case.
- **Approvals:** you approve each batch before I start it, and each PR before merge. Merging to `main` updates staging; production moves only on your approval. Database migrations are applied by you, as today.
- **Commits:** named files only, never `commit -a`; nothing secret in code, tests or commands.
- **Before starting:** PRs #91 (internal topics hidden from the portal) and #92 (case-study screenshots, Decision 112) are open. Merge or close them first so the batches build on them.

## Status (23 Nov 2026, evening)

- **Live on staging and production:** batches 1, 2, 3, 6, 7 and 8 (ConstntDev PRs #96–#101, Decisions 114–119).
- **Merged to `main`, on staging, waiting for the production release:** batch 4 (#104, Decision 120), batch 9 part 2 "view as client" (#106 + fix #107, Decision 122), and the Next.js 16.4.6 security upgrade (#103).
- **In review:** batch 9 part 1, briefs from the approved setup (#105, Decision 121), with migration `20261123100000_hosting_approved_setup` for the Owner to apply on staging, then production.
- **Waiting on the Owner:** batch 5 needs CONSTNTDEV's real Messenger link, Facebook page, phone/Viber and hours; the two Knowledge Base starter articles need a staging sign-in.
- **Not possible on the current GitHub plan:** required CI checks on `main` (branch protection needs GitHub Pro for a private repository). Merges wait for both CI jobs to exist and pass instead.

## Batches at a glance

| # | Batch | Fixes | Size | DB change | Needs from you |
|---|---|---|---|---|---|
| 1 | Developer kit: Skill, project kit, git safety, Modern Web Guidance | T1, X1–X4, 5.3, MWG | S | No | OK to download the MWG CLI for one trial scan |
| 2 | No more silent failures | A1, A5, A6, A7, A15, A17, A18 | M | No | — |
| 3 | Review correctness: who ticks what, Not applicable | A3, A4, A8, A9, A10 | M | Yes | Apply migration |
| 4 | Fewer approvals: stage batch approval, self-review | F1 | M | Small | — |
| 5 | Contact options: Messenger, phone/Viber, preferred channel | 4.4 | M | Yes | **Real** CONSTNTDEV Messenger link, phone/Viber, hours |
| 6 | Website Development v9 | P3, P9, P10, 4.3, 4.5, MWG | L | No | Approve the task list |
| 7 | Web Application playbook v1 | P1, P5–P7 | L | No | Approve the task list |
| 8 | Demonstration / case-study path | P2, A19, F8 | M | Yes | Apply migration |
| 9 | Brief, hosting and evidence polish; view as client | A11–A14, A16, F4 | M | Small | — |

Recommended order: **1 → 2 → 3 → 6 → 7 → 8**, with 4, 5 and 9 slotted in when convenient. Minimum set before the next portfolio project: **1, 2, 3, 6 (or 7), 8**.

---

## Batch 1 — Developer kit (Decision 114)

**Status (20 Nov 2026):** built and in review as [zyreipj/constntdev#96](https://github.com/zyreipj/constntdev/pull/96) (Decision 114; 113 was taken by the case-study layout). Trial scan: T'TO 1 finding (false positive), ConstntDev 4 (3 minor valid, 1 false positive); nothing changed.

No app behaviour changes; this is the cheapest and biggest usage win.

- **Skill `constntdev-project-builder`** (in `skills/`, served by the Guide's "Download the Skill"):
  - Modern Web Guidance: pointers in Phase 2 (component behaviour), Phase 3 (search and retrieve the guide before HTML/CSS/browser-JS work; once per component), Phase 4 (list guides applied in the browser-check note; `legacy-scan` once for "Test the site"). The approved package wins on conflict.
  - Git safety: stage named files only, never `commit -a`; a secret scan before every commit; secrets read inside scripts from the secrets folder, never typed into commands.
  - Usage: one Claude Code session per stage (or 2–4 tasks), started from CLAUDE.md + the latest log entry + the task brief; use the developer connection for task work, the browser only for client role-play and visual checks; reusable `scripts/` for deploy, recheck and end-to-end runs; Bash/Python over Windows PowerShell 5.
  - Rotation: one system at a time, recheck script ready.
- **Project kit `CONSTNTDEV.md`**: first step "connect the developer connection" with a check; the session-per-stage hand-off; a "current state" block to keep at the top of the project log.
- **Pre-commit secret hook** shipped in the kit (`scripts/hooks/pre-commit` + one-line install): blocks staged files matching secret patterns (reuses the patterns of ConstntDev's existing secret check).
- **Draft documents** (`src/lib/package.ts` templates): DEVELOPMENT-RULES gets a "Browser support" line (Baseline widely available; newer features only with the guide's fallback; no fallback over ~20 lines or new dependency without approval); TESTING names `legacy-scan` as an input.
- **Guide article** updated (Guided Development): MWG install (user scope, auto-update off, `DISABLE_TELEMETRY=1`, one allowlist rule).
- **Trial (read-only):** run `legacy-scan` on T'TO `public/` and ConstntDev `src/`; findings reported, nothing changed.
- **Tests:** existing Skill/package suites updated (`test-task-guidance`, package draft tests).

## Batch 2 — No more silent failures (Decision 115)

**Status (20 Nov 2026):** built and in review as [zyreipj/constntdev#97](https://github.com/zyreipj/constntdev/pull/97). Batch 1 (#96) is merged and on staging.

- **A1 Unassigned tasks:** reproduce on a local build first (the server code allows unassigned work, so the failure is likely in the task page hiding controls or swallowing the action's error). Fix: tasks get the project lead as assignee at plan approval and when added by hand; any refused tick or evidence shows its message.
- **A5 "Ask the client" on the task page:** fix so it opens the request form pre-linked to the task (or remove it and link to Client actions).
- **A6 Evidence description limit:** live character counter and a visible error; also returned by `add_evidence` on the developer connection.
- **A7 Gates visible up front:** each gated task shows its requirement as a checklist (Security tab review, staging release shared, Launch tab, Handover items) with links, before "Send for review".
- **A17 Saves:** confirmation message on task and stage saves; Add-task panel usable at narrow widths.
- **A15** link URLs in client-portal request details. **A18** business time zone on automatic evidence notes.
- **Tests:** new suite for assignment at plan approval, refused-action messages, gate checklist content.

## Batch 3 — Review correctness (Decision 116)

**Status (20 Nov 2026):** built and in review as [zyreipj/constntdev#98](https://github.com/zyreipj/constntdev/pull/98), with migration `20261120100000_review_correctness`. Batch 2 (#97) is merged and on staging.

- **A3 Client vs team criteria:** each criterion gets "confirmed by" (client or team; playbook-defined, editable). A client sign-off ticks only client criteria and moves the task to **In review** for the lead, instead of straight to Done. Existing open tasks: team criteria on client tasks set from the playbook definitions.
- **A4 Reviewer-set criteria:** criteria the reviewer's approval makes true (e.g. "package approved at commit…") are ticked automatically on approval and don't block "Send for review".
- **A8 Not applicable:** a criterion or evidence requirement can be marked Not applicable with a required reason (recorded, shown to the reviewer, counted as met). Replaces deleting criteria.
- **A9** after "Ask for changes", ticks stay but each is marked "re-check" until the doer confirms it.
- **A10** only a note marked "contact made" moves a lead to Contacted.
- **Migration:** criterion `confirmedBy`, `notApplicableReason`/`notApplicableById`; evidence-requirement N/A; note `isContact`.
- **Tests:** sign-off lands in review with only client ticks; N/A counts as met and is audited; reviewer-set criterion; lead status rule.

## Batch 4 — Fewer approvals (Decision 116)

- **Stage batch approval:** on a stage, "Approve N tasks in review" for tasks reviewed by the Project Lead, each still recorded separately in the history. Owner-reviewed tasks (security, go-live, access) stay one by one.
- **Self-review in one step:** when the person sending for review is the reviewer, "Send and approve" with a confirmation that the criteria and evidence were checked (recorded as self-review, as today).
- **Developer connection:** unchanged (it can't approve); the batch button is for the person.
- **Tests:** permissions (Lead only, not client/Owner tasks), history entries per task.

## Batch 5 — Contact options (Decision 117)

- **Inquiry form, Lead, Client contact:** preferred way to reach (Email / Messenger / Phone or Viber / WhatsApp) and best time; Viber and WhatsApp fields beside the existing phone and Messenger. One-tap links on the lead and client pages (m.me, tel:, viber://, wa.me).
- **CONSTNTDEV public site:** Messenger, Facebook page and phone/Viber in the footer and on `/contact`; same in the email layout footer, the client-portal help panel and Handover support details. **Only with your real details; nothing invented.**
- **Information pack:** new item "Contact and social links" (Facebook page, Messenger, Instagram, TikTok, Google Maps pin, phone, Viber/WhatsApp, email).
- **Migration:** new nullable fields on Lead and ClientContact.
- **Tests:** form validation per channel, carry-over lead → client, links rendered, privacy notice updated (`privacy-notice.ts`).

## Batch 6 — Website Development v9: task list for approval (20 Nov 2026)

**Status (22 Nov 2026):** approved and built as Decision 117, in review. Batch 3 (#98) is merged and on staging.

Checked against the code: each task can hold one "record to keep" (gate), and some code looks tasks up by key (`preparation`, `design-review` for payments, `final-confirmation` for the handoff), so those keys stay. Merging tasks that each have their own record (the three Launch tasks; technical notes with access handover) would need new combined record types, so this list keeps them apart.

| Stage | v9 task (key) | From v8 | Reviewed by | Record to keep |
|---|---|---|---|---|
| Planning | Kickoff and plan (`kickoff`) | kickoff + sitemap/timeline | Project Lead | — |
| | Set up the workspace and staging (`workspace`) | same | Project Lead | Repository + staging address |
| | Collect content and brand assets (`content`) | same, completes from the information pack | Project Lead | — |
| | Confirm the hosting and arrange access (`access`) | same | Project Lead | Hosting confirmed |
| Design | Design the site (`design-pages`) | design-direction + design-pages; Modern Web Guidance criterion | Project Lead | — |
| | **Approve the designs and the plan** (`design-review`) | design-review + requirements (site map, text, photos, timeline) | **Client** | — |
| | Prepare the package and authorize coding (`preparation`) | same | Project Lead | — |
| Development | Build the foundation | same + guides in the browser check | Project Lead | — |
| | Build the pages | same | Project Lead | — |
| | Build the contact form *(optional: leave out at setup when there's no form)* | form part of build-forms | Project Lead | — |
| | Build self-service password reset *(optional: when the site has sign-in)* | new (20 Nov) | Project Lead | — |
| | Search and sharing basics | search part of build-forms | Project Lead | — |
| Quality | Security review | same | Owner | Security tab review |
| | Test the site | same + `legacy-scan` evidence | Project Lead | Test run |
| | **Approve for launch** (`client-review`) | same | **Client** | Staging release shared |
| Launch | Pre-launch security check | same, checks what changed since the security review | Owner | Pre-launch check |
| | Prepare production and re-check the hosting | same | Project Lead | Hosting ready |
| | Go live and check the live site | same | Owner | Live |
| Handover | Client guide and walk-through (`docs-client`) | docs-client + training | Project Lead | Guide shared |
| | Technical notes | same | Project Lead | Technical notes |
| | Hand over access | same | Owner | Access closed |
| | **Confirm it's complete** (`final-confirmation`) | same, sent with the guide | **Client** | — |

**Result:** 24 → 20 tasks for a site without a form or sign-in (22 with both). Client sign-offs 4 → 3 (the requirements sign-off is replaced by the accepted proposal plus "Approve the designs and the plan"). Getting to ~17 means merging the Launch tasks and technical notes with access handover, which needs combined records: possible as a follow-up.

*(Original outline, kept for reference:)*

## Batch 6 — Website Development v9 (Decision 118)

A new version (v8 stays for existing projects), built like v8 on the previous definition. Proposed task list, **24 → 17**:

| Stage | v9 tasks |
|---|---|
| Planning | Kickoff and plan (kickoff + pages and timeline) · Set up the workspace and staging · Collect content (auto-completes from the information pack) |
| Design | Design the site (direction + pages; Modern Web Guidance criterion for component behaviour) · **Approve the designs and the plan** (client: designs, text, photos, final site map, timeline) · Prepare the package and authorize coding (hosting confirmation becomes its gate when CONSTNTDEV hosts) |
| Development | Build the foundation · Build the pages · Build the contact form *(only when the site map has one)* · Self-service password reset *(only when the site has sign-in accounts)* · Search basics |
| Quality | Security review · Test the site (incl. `legacy-scan` evidence) · **Approve for launch** (client; staging review) |
| Launch | Prepare production and go live (pre-launch check as a delta on what changed since the security review) |
| Handover | Guide and walk-through · Technical notes and access · **Confirm it's complete** (client; sent with the guide; skipped to a note when nothing changed since "Approve for launch") |

- **Client approvals:** proposal acceptance confirms the requirements when the quotation's "What we'll build" includes the site map (the separate requirements sign-off becomes optional per project); 3 client sign-offs in all.
- **Modern Web Guidance:** criteria/evidence lines on design, build, form and testing tasks (per `MODERN-WEB-GUIDANCE-PLAN.md` 4.4).
- **Tests:** `test-playbook-v9` (task count, dependencies, gates, why texts, conditional task), plan application, walkthrough check.
- **Your call:** the task list above.

## Batch 7 — Web Application playbook v1: task list for approval (22 Nov 2026)

**Status (22 Nov 2026):** approved and built as Decision 118, in review. Batch 6 (#99) is merged and on staging.

A new playbook, "Web Application", chosen automatically for quotations under the **Web applications** Solution (today only Websites has a playbook). Planning, Design, Launch and most of Handover are the same as Website Development v9. Development is rebuilt from the 8 T'TO ordering tasks (`docs/ordering-tasks.json`), written generally (no café words). Optional tasks start unticked and the Project Lead includes the ones the app needs at setup.

| Stage | Task | Reviewed by | Optional? | From |
|---|---|---|---|---|
| Planning | Kickoff and plan · Workspace and staging · Collect content · Confirm the hosting | Project Lead | — | v9 |
| Design | Design the app (screens for each role and size; platform guidance) · **Approve the designs and the plan** (client) · Prepare the package and authorize coding | Lead / **Client** / Lead | — | v9, "site" → "app" |
| Development | Build the foundation | Lead | — | v9 |
| | Build accounts, roles and permissions | Lead | — | T'TO |
| | Set up the database, settings and migrations on the hosting | Lead | — | T'TO lessons (setup page, config outside the web folder) |
| | Build the data and the owner's admin screens | Lead | — | T'TO menu editor |
| | Build the main customer flow | Lead | — | T'TO pickup ordering |
| | Build the business rules (hours, limits, pausing) | Lead | optional | T'TO hours + pause |
| | Build the team's live working screen | Lead | optional | T'TO staff order screen |
| | Build the customer's status page | Lead | optional | T'TO order status page |
| | Build reports and summaries | Lead | optional | T'TO daily summary |
| | Build self-service password reset | Lead | — (always, for apps with sign-in) | 20 Nov decision |
| | Build data retention and privacy cleanup | Lead | — | T'TO P4 |
| | Build the public pages | Lead | — | v9 |
| | Search and sharing basics | Lead | optional | v9 |
| | Build the contact form | Lead | optional | v9 |
| Quality | Security review (Owner) · Test the app, including the main flow end to end (Lead) · **Approve for launch** (client) | | — | v9 + T'TO E2E test |
| Launch | Pre-launch security check · Prepare production · Go live | Owner / Lead / Owner | — | v9 |
| Handover | Client guide and walk-through · **Set up the client's accounts and pass them on safely** (new) · Technical notes · Hand over access · **Confirm it's complete** (client) | | — | v9 + T'TO P6 |

**Result:** 32 tasks with everything included, 26 with no optional ones; the same 3 client sign-offs as v9. T'TO's plan was 32 tasks built by hand; this would have been chosen and tailored in one step.

*(Original outline, kept for reference:)*

## Batch 7 — Web Application playbook v1 (Decision 119)

For the "Web applications" Solution (T'TO would have used it). Planning, Design, Quality, Launch and Handover from v9; Development replaced with:

1. Accounts, roles and permissions
2. Data model and owner admin/editor
3. Core customer flow
4. Business rules (hours, limits, pause, etc.)
5. Staff operations screen (live updates)
6. Customer status/notification page
7. Reporting and summary
8. Data retention and privacy cleanup *(new; P5)*
9. Database, config and migrations on the host *(new; P7)*
10. Test accounts handed over safely *(new; P6)*
11. **Self-service password reset** *(new, requested 20 Nov 2026; full definition in "Standard task: self-service password reset" below)*
12. End-to-end test of the core flow (folded into "Test the site" areas)

Text from `docs/ordering-tasks.json`, generalised (no café words). Tests like batch 6. **Your call:** the task list.

## Standard task: self-service password reset (in batches 6 and 7)

Requested by the Owner on 20 Nov 2026: account holders on the sites we build (the client's owner and staff accounts, or customers where the site has customer accounts) reset their own password, so nobody has to ask the owner or CONSTNTDEV. T'TO didn't have this (approved decision P6: no email; the owner resets staff passwords; CONSTNTDEV resets the owner's).

ConstntDev's own sign-in already works this way (Decision 105: 1-hour single-use link, at most 3 reset emails an hour per account), so the task text follows the same, proven pattern.

**Task:** "Build self-service password reset". In the Web Application playbook it's always included; in Website Development v9 only when the site has sign-in accounts. Depends on the accounts task and on outgoing email being set up (a transactional mail sender becomes a hosting/integration item at "Confirm the hosting").

**What it does**

1. The sign-in page has a **Forgot password?** link to a page with one field: email address.
2. On submit, the page always says the same thing: *"If an account exists for that email, we've sent a link to reset your password. It expires in 30 minutes."* It never says whether the email exists.
3. If an active account has that email, it gets an email with a reset link:
   - random, single-use token (at least 32 bytes), stored only as a hash;
   - **valid for 30 minutes** (set per project; never more than 1 hour);
   - a new request cancels any earlier unused link.
4. The link opens a page to set a new password (the project's password rules, shown on the page). After saving:
   - the link stops working;
   - every other signed-in session for that account is signed out;
   - a short "your password was changed" email is sent, with how to get help if it wasn't them.
5. **Daily limit: 6 attempts per account in 24 hours.** An attempt is a reset request or a failed try with a reset link (expired, used or wrong).
   - After the 6th, reset is **locked for that account for 24 hours**, then unlocks automatically with 6 new attempts. Sign-in with the current password is not affected.
   - While locked, the page shows the same neutral message and no email is sent; the lock and unlock are recorded in the activity log.
   - A separate limit per visitor address (e.g. 10 requests an hour) stops one source trying many emails.

**Acceptance criteria**

- Forgot-password page reachable from sign-in; one email field; the same message whether or not the account exists, with similar response time.
- Reset email arrives with a single-use link that expires after the set time; an earlier link stops working when a new one is sent.
- Tokens stored hashed, never logged or shown; reset pages are noindex and never cached.
- After a reset: link used up, other sessions signed out, confirmation email sent.
- 6 attempts per account in 24 hours, then reset locked for 24 hours and unlocked automatically, while sign-in with the current password still works; plus a per-address limit; all covered by tests.
- Works for owner, staff and (where present) customer accounts; staff can't reset someone else's password through this flow.
- Checked in a browser at desktop and phone sizes, including the error and expired-link pages; form follows the Modern Web Guidance sign-in/autofill guidance (`autocomplete="email"`, `new-password`).

**Evidence:** test results (expiry, single use, enumeration-safe message, the 6-in-24-hours lock and its automatic unlock using a test clock); a staging run with a real email received in a test mailbox; browser-check note with phone screenshots.

**Owner decision (20 Nov 2026): lock reset only.** After 6 attempts, only password **reset** is locked for 24 hours; **sign-in with the current password** keeps working, so nobody can lock a person out of their account just by knowing their email. Sign-in keeps its own wrong-password lock as today.

## Batch 8 — Demonstration / case-study path (Decision 119)

**Status (22 Nov 2026):** built and in review, with migration `20261122100000_demonstration`. Batch 7 (#100) is merged and on staging.

- **Lead and project kind:** Client / Demonstration, set at lead (A19) and carried to project and portfolio entry (ties into PR #92's work-type note).
- **Demonstration projects** swap Launch and Handover for: *Publish the showcase site* (stays on the staging/showcase address, noindex, sample details labelled; gate = live address recorded) and *Write the case study* (links to the Portfolio entry). No domain, access handover or client walk-through; the client role signs once at the end.
- Payment waiver Portfolio is suggested automatically for Demonstration quotations.
- **Migration:** project/lead kind field. **Tests:** plan for a demonstration project, gates, portfolio link.

## Batch 9 — Brief, hosting and evidence polish (Decision 121)

- **A13/A14:** the AI Development Brief and draft documents read the approved environment (from the Hosting profile + an "approved architecture" field on the project) instead of generic defaults.
- **A11/A12:** information-pack hosting item tailored to the hosting option; Hosting tab method field; editable team notes on the project.
- **A16:** `add_evidence` on the developer connection accepts a file (image/PDF, size-limited, same checks as uploads), so screenshots attach without a person picking files.
- **F4 View as client:** Owner/lead opens the client portal read-only as the client sees it, without the client's password.
- **Tests:** brief contents, upload checks via the connection, view-as-client is read-only and Owner/lead only.

---

## After the batches: the next portfolio project

- Pick the project and type at the inquiry (Demonstration), choose v9 or the Web Application playbook at setup.
- Connect the developer connection and Modern Web Guidance before starting; one Claude Code session per stage.
- Measure against T'TO: approvals (T'TO: 28 self-reviews, 6 client touchpoints), Claude Code turns and context (T'TO: 2,509 turns, ~500k median context), front-end rework items (T'TO: ~20).

## Decision needed now

Approve **Batch 1** (developer kit + Modern Web Guidance, including the one-off npm download for the trial scan) and **Batch 2** (silent failures) to start, after PRs #91 and #92 are merged or closed.
