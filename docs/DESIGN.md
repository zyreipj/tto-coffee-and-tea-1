# T'TO Coffee and Tea — Design direction

Project TTO-COFFEE-AND-TEA-1 · Task "Set the design direction" · 13 Nov 2026 · single source of truth for the visual design (style guide: `../design/style-guide.html`; screenshot `../evidence/style-guide-2026-11-13.png`).

## Brief

- **Brand:** T'TO Coffee and Tea, a warm neighbourhood café in Santa Rosa, Laguna, since 2021. Mascot Tito (French uncle, mustache, original black hat, mug). Vintage, welcoming, classic café — not trendy-minimal, not fast-food.
- **Audience and main goal:** nearby residents, students, workers and families on their phones. Main goal: see the menu and **order for pickup** in a few taps. Second: know if the café is open, where it is, and when the order is ready.
- **Team screens:** used on a phone or tablet at the counter during a rush: big tap targets, high contrast, status at a glance.
- **Content:** real menu (25 items, approved prices), agreed photos only (`docs/ASSETS.md`), sample café details marked as samples. No invented reviews, awards or statistics.
- **Restrictions:** keep the mascot and black hat exactly as supplied; never a generic coffee icon. No photos of items T'TO doesn't sell, no made-up customers. Essential text is real text, never inside images.

## Colour tokens (from the logo)

| Token | Hex | Use |
|---|---|---|
| `--espresso` | #45230E | Headings, primary buttons, header text (logo wordmark brown) |
| `--coffee` | #6B3A1E | Secondary headings, hover on espresso |
| `--ink` | #22160E | Body text |
| `--muted` | #6E5A49 | Secondary text, captions |
| `--cream` | #FBF1DF | Section backgrounds, cards |
| `--paper` | #FFFAF1 | Page background |
| `--gold` | #A86A1C | **Decorative only**: dividers, borders, large display text (≥24 px, or ≥19 px bold), icons |
| `--gold-text` | #86520F | Gold-coloured small text and links |
| `--leaf` | #4F6B22 | "Open now", success, ready-for-pickup |
| `--leaf-dark` | #3D5419 | Green buttons (with white text), focus ring |
| `--danger` | #A3261C | Errors, cancelled |

**Contrast (WCAG 2.1, checked with the formula):** ink/paper 16.98 · ink/cream 15.77 · espresso/paper 13.47 · espresso/cream 12.50 · coffee/cream 8.34 · muted/paper 6.27 · muted/cream 5.82 · gold-text/paper 6.26 · gold-text/cream 5.81 · leaf/paper 5.84 · leaf/cream 5.42 · white/leaf 6.07 · white/leaf-dark 8.47 · cream/espresso 12.50 · white/espresso 14.00 · danger/paper 7.08 · white/danger 7.37 — all **AA** for normal text. Brand gold on cream 3.95 and on paper 4.26 → **large text / non-text only** (meets the 3:1 rule), which is why small gold text uses `--gold-text`.

## Typography

- **Display/headings:** Fraunces (serif, OFL) — echoes the logo's classic serif "T'TO" and italic "Coffee and Tea". Weights 600/700; italic for taglines.
- **Body and UI:** Source Sans 3 (sans-serif, OFL) — very readable on small screens. Weights 400/600/700.
- Both self-hosted in the build (no third-party font requests on the live site).
- **Scale (ratio 1.25, base 17 px on mobile, 18 px from 768 px):** `--fs-xs` 14 · `--fs-sm` 15 · `--fs-base` 17 · `--fs-md` 21 · `--fs-lg` 26 · `--fs-xl` 33 · `--fs-2xl` 41 · `--fs-3xl` 51 (px). Line height 1.6 body, 1.15 headings. Max line length ~68 characters.
- Prices in Source Sans 3 600 with tabular figures; "₱" always shown.

## Spacing, shape, motion

- **Spacing scale (4 px base):** 4 · 8 · 12 · 16 · 24 · 32 · 48 · 64 · 96.
- **Radius:** 8 px (inputs, chips), 16 px (cards, photos), 999 px (pills).
- **Shadow:** one soft warm shadow for cards and the cart (`0 6px 20px rgba(69,35,14,.12)`).
- **Tap targets:** at least 44×44 px; team screens 56 px.
- **Motion:** short fades/slides (150–200 ms) only; none when `prefers-reduced-motion` is set.
- **Breakpoints:** mobile first; 768 px (tablet), 1100 px (desktop). Content max width 1160 px.

## Components (direction)

- **Header:** horizontal logo lockup on paper, sticky on scroll with a compact cart button; open/closed pill beside it.
- **Buttons:** primary = espresso fill, cream text ("Order for pickup", "Send order"); secondary = espresso outline; green = leaf-dark fill for positive staff actions ("Ready").
- **Menu card:** square-cropped photo (16 px radius), name (Fraunces), short description, price, hot/iced chips, "Sold out" overlay + disabled add button.
- **Status chips (customer + staff):** Received (muted on cream) · Being prepared (gold-text on cream, gold border) · Ready for pickup (white on leaf) · Picked up (muted) · Cancelled (white on danger).
- **Open/closed pill:** "Open now · until 9:00 PM" (leaf) / "Ordering paused" (gold border) / "Closed · opens 7:00 AM" (muted).
- **Forms:** visible labels above fields, 2 px leaf-dark focus ring, inline errors in danger with an icon and text.
- **Decoration:** thin gold rules and the coffee-leaf sprig from the logo as small ornaments; cream sections alternate with paper.

## Photography

Warm, sunlit café photography (the supplied set). Hero: *Golden Light Coffee Shop* with a cream-to-transparent overlay so the headline stays readable (text never placed on a busy area without it). Menu photos cropped square and compressed (WebP, ~1000 px max, lazy-loaded). The 8 pastry photos are posters with the item name and T'TO logo printed in the image (top left/right): crop to the food and keep the name as real text beside it, so the menu doesn't show the name twice.

## Accessibility and performance

Semantic headings and landmarks, skip link, visible focus, labels on every field, alt text for food photos (item name), status changes announced politely (`aria-live`). Target: fast on a mid-range phone on mobile data — compressed images, two font files per family, no heavy scripts.
