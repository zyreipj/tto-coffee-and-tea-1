# Case study screenshots (20 Nov 2026)

Screenshots of the live T'TO site (https://tto-coffee-and-tea-1.dev.constntdev.com) for the CONSTNTDEV case study "Pickup ordering for a neighbourhood café: T'TO Coffee and Tea". The case study is published on staging.constntdev.com and app.constntdev.com.

- **How they were taken:** with the built-in browser of the Claude desktop app. Phone shots are 375 px wide (some at 2×) and desktop shots 800 px.
- **Sample order:** TTO-0011 ("Sample (case study)") was placed during opening hours and moved through New, Being prepared, Ready and Picked up, as agreed in the plan.
- **What's hidden in `web/`:**
  - the placeholder mobile number, blurred on the checkout and staff screens;
  - the test persona's name, blurred on the team screens;
  - the daily summary's cancelled-order notes, which were test orders, cropped off.

  The daily summary's figures come from the sample and test orders; the case study's caption says so.
- **Folders:** `web/` holds the published WebP files. `raw/` (the uncleaned captures) and `upload/` (the same files renamed in upload order) stay local and are git-ignored.

## Sharper set, 20 Nov 2026 (`web2x/`, now on the case study)

At the Owner's request, the screenshots were retaken at 2x with no scrollbars: computer shots are 2560 x 1600 and phone shots 750 x 1624.

- **Source:** the live site shows automated browsers a bot check, and that check wasn't bypassed. So the shots were taken from the same T'TO code running on this computer (`tto-local`, local database), in headless Edge, with the clock set inside opening hours (`APP_FAKE_NOW`, local only and removed afterwards).
- **Sample orders:** a local sample order went through New, Being prepared, Ready and Picked up.
- **Daily summary:** shows a local test day, 17 Nov 2026. Its caption says the figures come from sample orders.
- **Blurring:** phone numbers and the test persona's name were blurred from their positions on the page.
- **Folders:** `web/` holds the first set, from the live site at 1x. `upload-2x/` (renamed copies) stays local.
