# Phase 1: foundation and design system

Approved with the audit on 24 Dec 2026. Built locally on the `dineflow` branch. No schema change, no dependency, no deployment.

## Objective

Give every DineFlow surface its own area, layout and access rule, plus an installable app shell, without changing how the existing site works.

## What changes

| Area | Change | Access |
|---|---|---|
| `/account` | Customer area page. States plainly that accounts and rewards aren't available yet | Anyone |
| `/pos` | Landscape tablet layout with the real menu. No selling yet (Phase 5) | Team |
| `/kds` | High-contrast kitchen layout with real orders, read-only, no customer details. Item status comes in Phase 6 | Team |
| `/admin` | Overview: today's figures and links to the owner screens | Owner |
| PWA | Manifests, icons, service worker, offline page | Public files, no personal data |
| Brand | Badge without the black box (audit A1), app icons (A2) | |

Main files: `app/routes.php`, new `src/Ops`, `src/Pwa` and `src/Account`, new views and layout `layouts/ops`, `assets/css/ops.css`, `assets/js/ops.js`, `assets/js/pwa.js`, `tests/SurfacesTest.php`.

## Left for later phases

Customer sign-in, permissions and devices (2), categories and modifiers (3), selling (5), item status (6), rewards (7).

## How it is checked

Full test suite; access tests for every new route; offline page free of personal data; browser checks at 390, 768 and 1280 px, plus tablet landscape 1180 x 820.

## Result, 24 Dec 2026

Built and committed on `dineflow`. **[Confirmed / Approved]** by the Owner on 24 Dec 2026.

- Full suite: 91 passed, 0 failed, 0 skipped (85 before, 6 new).
- Browser, local: no sideways scrolling on the pages measured at 390, 768 and 1280 px (POS, kitchen, overview, orders and About, not every page at every width). POS and kitchen buttons are at least 44 px tall at 390 px. Status colours pass 4.5:1.
- With the server stopped, a page that needs the network shows the offline page. The device stores only that page, three style files and the badge.
- The badge original has a painted black background, not a transparent one. Only the black outside the badge was removed; the original file is unchanged.

Not checked: installing on a real phone or tablet, a screen reader, and the service worker's cache headers on Hostinger (needs the test address).

The brief's lint and build steps: PHP syntax check only, since the approved stack has no build step.
