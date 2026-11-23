# Plan: adding Modern Web Guidance to the CONSTNTDEV workflow

For the Owner. Prepared 19 Nov 2026. **Plan only: nothing installed, downloaded or changed.**

Source: https://github.com/GoogleChrome/modern-web-guidance (read on 19 Nov 2026: v1.0.1, Apache-2.0 code, guides CC-BY 4.0, stewarded by the Chrome, Edge, Firefox and MDN teams, last updated 17 Nov 2026).

## 1. What it is

- A **Skill for coding agents** (Claude Code plugin, ~205 tokens when loaded) that, before front-end work, runs a small CLI to **search** and **retrieve** short expert guides on modern HTML, CSS and browser JavaScript, with browser-support data and fallbacks.
- About **200 guides** in 15 areas: accessibility, CSS layout, forms and autofill, UI components (dialog, menu, tabs, navbar, toast…), UI behaviours (view transitions, scroll effects, motion), performance (LCP/INP, image and script priority), security (sanitising HTML, passkeys, trusted types), PWA, visual design, built-in AI, WebMCP.
- A **`legacy-scan`** command that scans a folder for outdated patterns (covers ~20% of the guides).
- Published evals: Claude Code (opus-5-5) passes **57% → 88–90%** of front-end checks with the guides vs without (+31–34 points, 8 Nov 2026).
- It doesn't cover backend work (PHP, SQL, routes, deploys), so it doesn't overlap with what we already do well.

## 2. Why it fits CONSTNTDEV

Our stacks are a direct match: T'TO-style sites are server-rendered PHP with vanilla CSS/JS (exactly what the guides are written in), and ConstntDev itself is Next.js (the guides explain how to adapt to frameworks).

Several T'TO defects and rework items are covered by a guide, so they could have been avoided first time:

| T'TO issue (PROJECT-LOG) | Guide that covers it |
|---|---|
| Tables overflowing on phones; team table and cancelled table reworked (S19, S25) | `ui-atoms/responsive-table` |
| Cursor at the start of the field after a refused checkout (S30) | `forms/validate-input-after-interaction`, `forms/required-field-feedback` |
| Checkout errors not brought into view or announced (S29) | `accessibility/accessible-error-announcement` |
| Page weight halved late, performance 73–89 → 80–99 (S29) | `performance/optimize-image-priority`, `deliver-optimized-decorative-images` |
| Phone overflow from flex/grid children not shrinking (S15, S19) | `css/css-layout`, `css/overflow-clipping-control` |
| Pause-ordering switch, sold-out toggles (S22, S23) | `forms/switch` |
| Checkout name/phone fields | `forms/autofill-address-form` (autocomplete attributes) |
| Design v1 "not modern enough"; motion added by hand (S15b) | `ui-behaviors/motion`, `cross-document-transitions`, `animate-element-entry-exit` |
| Staff sign-in for future projects | `security/passkeys`, `forms/autofill-sign-in-form` |

## 3. Things to settle before adopting

| Concern | What the repo does | Our rule |
|---|---|---|
| **Telemetry** | Sends Google the agent name, guide IDs and **search queries** (not prompts) | Turn it off: `DISABLE_TELEMETRY=1` in Claude Code settings `env`. The Skill already tells the agent to leave app and client names out of queries |
| **Downloads code each run** | `npx -y modern-web-guidance@latest` fetches from npm | Allowlist only that command (never bare `npx *`), as the Skill itself advises. Review version changes monthly (section 5) |
| **"MANDATORY: execute first for all HTML/CSS/JS tasks"** | Each front-end task adds a search and a guide read | Fine for build and design tasks; tell the agent to use it once per component, not on every small edit, so it doesn't add the usage the process review is trying to cut |
| **"Modern Web Guidance" section at the end of replies** | The Skill asks for a disclosure bullet per guide used | Useful as evidence: copy it into the task's browser-check note instead of a separate report |
| **Browser support** | Default: Baseline "widely available" without fallbacks; newer features only with the guide's fallback | Write our policy once in the package template (section 4.3) |

## 4. How it fits into the workflow

### 4.1 Tooling (each developer's Claude Code)

- Install as a Claude Code plugin from the `googlechrome` marketplace, **user scope** (once per computer), with auto-update **off**. Don't use the `claude-plugins-official` copy: the README says it's stuck at an old version.
- Add to user settings: `env.DISABLE_TELEMETRY=1` and a permission allowing `npx -y modern-web-guidance@latest *` (on Windows `npx.cmd …`).
- Optional, for consistency: add the marketplace and plugin to the project kit (`.claude/settings.json` in new project repos) so every project folder offers it.

### 4.2 CONSTNTDEV Skill (`constntdev-project-builder`)

Add short pointers rather than copying guides:
- **Phase 2 (design):** for each UI component in the designs (dialog, menu, tabs, table, form, toast, carousel), consult the matching guide before designing its behaviour.
- **Phase 3 (implementation):** for HTML/CSS/browser-JS work, search and retrieve the guide first; follow the browser-support policy in `DEVELOPMENT-RULES.md`.
- **Phase 4 (verification):** list the guides applied in the browser-check evidence; for a full-site check, run `legacy-scan` once on the front-end folder and verify each finding.
- Keep the Skill authoritative: if a guide conflicts with an approved design or the package, the package wins and the conflict is noted.

### 4.3 Project package template (draft documents)

- **DEVELOPMENT-RULES.md:** a "Browser support" line. Suggested default: *Baseline widely available without fallbacks; newer features only with the guide's fallback or feature detection, no fallback code over ~20 lines or new dependencies without approval.*
- **TESTING / SECURITY:** name `legacy-scan` as one input to the front-end review (not a pass/fail gate; it only covers ~20% of patterns).

### 4.4 Playbook (fold into Website Development v9 / the Web Application playbook)

No new tasks; small additions to existing ones:

| Task | Add |
|---|---|
| Design the site (merged design task) | Criterion: "Component behaviour follows the current platform guidance (dialogs, forms, tables, navigation, motion)" |
| Build the foundation / Build the pages | Evidence line: "Guides applied" in the browser-check note |
| Build the form / checkout flows | Criterion: autofill attributes, validation after interaction, announced errors |
| Test the site | Evidence: `legacy-scan` result with each finding fixed or explained |
| Security review | Where the site renders user HTML or has sign-ins: sanitising and passkey guides consulted |

### 4.5 ConstntDev app itself

- ConstntDev is Next.js/React, so the same plugin helps on its front end.
- Run one read-only `legacy-scan` of `src/` as an audit, and list the verified findings as backlog items (no code changes from the scan alone).

## 5. Rollout

| Step | What | Who | Done when |
|---|---|---|---|
| 1. Trial (read-only) | With telemetry off, run `legacy-scan` on T'TO `public/` and ConstntDev `src/`; retrieve the guides for the T'TO issues in section 2 and check they'd have prevented them | Claude Code, with the Owner's OK for the npm download | A one-page result: findings, false positives, verdict |
| 2. Install | Plugin at user scope, auto-update off, telemetry off, one allowlist rule | Owner (settings are the Owner's) | `/plugin` lists it; a test search works |
| 3. Wire in | Skill pointers (4.2), package template line (4.3) | Claude Code in the ConstntDev repo, reviewed by the Owner | Merged; the Skill copy updated in the project kit |
| 4. Playbook | Criteria and evidence lines (4.4) in v9 | With the v9 work from the process review | v9 approved |
| 5. Measure on the next project | Count front-end rework items and Lighthouse/accessibility results vs T'TO; note added usage | Project lead | Keep, trim or drop after one project |
| 6. Upkeep | Monthly: read the release notes, update the plugin by hand | Owner | Version noted in `docs/DECISIONS.md` |

**Expected benefit:** fewer front-end defects found late (T'TO had about 20 layout, form and accessibility fixes across S15–S30), more modern-looking components without heavier JavaScript, and checkable evidence of the guides used. **Cost:** a few searches per build task (guides are short, written to be token-efficient) and a monthly version check.

## 6. Decisions needed from the Owner

1. Go ahead with the read-only trial (step 1), which downloads the CLI from npm?
2. Install method: plugin at user scope with auto-update off (recommended), or also added to the project kit for every new repo?
3. Browser-support default as worded in 4.3?
