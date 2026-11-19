# Decisions: T'TO Coffee and Tea website with pickup ordering

> Project package for TTO-COFFEE-AND-TEA-1. Completed from CONSTNTDEV's draft (13 Nov 2026). It's approved only at the commit recorded on the task "Prepare the package and authorize coding".

Approved decisions and what's still to decide.

## Approved

No changes approved since the plan. (No change requests: the opening-hours and pause-ordering switch was added in quotation Q-2026-0004 v2, which the client accepted, so it's part of the plan.)

Decisions recorded during Planning and Design, all within the approved plan:

| Date | Decision | Who | Where it's recorded | Label |
|---|---|---|---|---|
| 13 Nov 2026 | Architecture: PHP 8.3 + MariaDB 11.8, server-rendered, no build step; never PostgreSQL | Owner | `docs/ENVIRONMENT.md` | **[Confirmed / Approved]** |
| 13 Nov 2026 | Everything runs on staging first and moves to production at Launch | Owner | `docs/PROJECT-LOG.md` | **[Confirmed / Approved]** |
| 13 Nov 2026 | Staging address `tto-coffee-and-tea-1.dev.constntdev.com`, as a subdomain of a `dev.constntdev.com` hub website (the hosting API allows one subdomain level) | Owner | `docs/ENVIRONMENT.md` §8 | **[Confirmed / Approved]** |
| 13 Nov 2026 | No separate domain: the site stays on a CONSTNTDEV web address, hosted by CONSTNTDEV; price unchanged | Owner; signed by the client | `docs/ENVIRONMENT.md` §9, site-map sign-off | **[Confirmed / Approved]** |
| 13 Nov 2026 | Timeline about 13.5 weeks instead of about 12, confirmed with the client in writing at kickoff; no change request (scope and price unchanged) | Owner | `docs/SITE-MAP.md`, CONSTNTDEV risk log | **[Confirmed / Approved]** |
| 13 Nov 2026 | Sample café details (address, phone, hours) used and labelled as samples | Owner; client | Information pack, `docs/CONTENT.md` | **[Confirmed / Approved]** |
| 13 Nov 2026 | Photos: only the approved set; "not to use" photos excluded | Client at kickoff | `design/README.md`, `docs/ASSETS.md` | **[Confirmed / Approved]** |
| 13 Nov 2026 | Design direction, then page designs v2 (modern and warm, purposeful motion) | Owner; client sign-off | `docs/DESIGN.md` | **[Confirmed / Approved]** |
| 13 Nov 2026 | Page text approved as written | Client | Design review sign-off | **[Confirmed / Approved]** |
| 13 Nov 2026 | Technical details P1–P9 for the build: P1 code layout, P2 request flow and polling (5 s order screen, 10 s order page), P3 tables, P4 customer details removed 30 days after pickup or cancellation, P5 routes, P6 no email (owner resets staff passwords; CONSTNTDEV resets the owner's), P7 order limits, P8 file upload deploys with git-tagged rollback, P9 web copies of photos and fonts in the repository | Owner as Project Lead (chat, during the package task) | ARCHITECTURE, DATABASE, API, SECURITY, DEPLOYMENT, CONTENT, DEVELOPMENT-RULES | **[Confirmed / Approved]** |
| 19 Nov 2026 | Launch setup: live address https://ttocoffeeandtea.constntdev.com (its own website on CONSTNTDEV's Hostinger Business plan, no purchase); production kept out of search (noindex and robots Disallow, switch SEARCH_INDEXING off) because T'TO is a fictional café; the marked sample café details stay; Claude Code creates the website, the Owner creates the production database and writes the server config | Owner (chat, "Prepare production and re-check the hosting") | ARCHITECTURE, DEPLOYMENT, ENVIRONMENT, SECURITY | **[Confirmed / Approved]** |
| 19 Nov 2026 | **Supersedes the launch setup above:** the current site, https://tto-coffee-and-tea-1.dev.constntdev.com, is the final website for the case study; there's no separate production launch and ttocoffeeandtea.constntdev.com isn't used. The remaining Launch and Handover tasks are closed with notes of this decision (Handover with short real versions: client guide, technical notes, handover not applicable) | Owner (chat) | ARCHITECTURE, DEPLOYMENT, PROJECT-LOG | **[Confirmed / Approved]** |
| 19 Nov 2026 | **Change request after completion:** the owner resets a forgotten password herself by email ("Forgot your password?"), replacing "CONSTNTDEV resets it" in P6. Owner chose the email link over recovery codes or a server key, and to record it as a change request in ConstntDev (not possible there: a Completed project's Changes tab is read-only, so it's recorded here and in PROJECT-LOG). No charge (demonstration project) | Owner (chat) | SECURITY (P6), API, DATABASE, INTEGRATIONS, DEPLOYMENT | **[Confirmed / Approved]** |

## Still to decide

- None for the launch setup (the live address was decided on 19 Nov 2026).
