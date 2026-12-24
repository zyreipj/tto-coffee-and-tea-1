# T'TO Coffee and Tea — Complete Café Management System
## DineFlow Portfolio Implementation Brief & Sequential Claude Code Execution Plan

**Owner / Portfolio:** Constant Development  
**Product solution:** DineFlow  
**Demonstration business:** T'TO Coffee and Tea  
**Project location:** `D:\Projects\WebDev\Tto Coffee and Tea`  
**Hosting context:** Existing Hostinger account; MariaDB has previously been identified as the database direction.  
**Document status:** Master planning and execution brief  
**Important:** This is a fictional portfolio demonstration business. Do not present it as a real paying customer or claim real operating results.

---

# 1. Project Mandate

Move the complete café ecosystem concept previously explored under “Bean So Good” into the existing T'TO Coffee and Tea portfolio project. The product and business identity is now **T'TO Coffee and Tea**. “Bean So Good” must not appear in the application UI, database seed data, documentation, assets, URLs, or customer-facing copy, except where a historical migration note is genuinely required.

T'TO is the demonstration café and DineFlow is the reusable café/restaurant software solution developed by Constant Development. The system must behave as one connected platform rather than three unrelated applications.

The target ecosystem consists of:

1. **Customer Mobile App / PWA** — customer account, menu, online ordering, loyalty points, sticker campaigns, referral, notifications, and order tracking.
2. **POS Tablet App** — staff login, order entry, checkout, payment recording, customer lookup, reward redemption, receipt, and live order handoff.
3. **Kitchen Display System (KDS)** — incoming orders, item-level preparation workflow, kitchen queue, and ready status synchronization.
4. **Management/Admin Dashboard** — products, categories, staff, roles, loyalty configuration, promotions, sales reports, operational settings, audit logs, and device management.
5. **Public Café Website** — brand story, menu, product information, location/contact, opening hours, and clear paths to order or sign in.

All interfaces use one backend, one source of truth, and shared business rules.

## 1.1 Guiding product principle

**Start simple. Grow without starting over.**

Build a practical single-location café system first, but use a data model and permission architecture that can support multiple branches later. Do not build a full franchise or enterprise restaurant ERP in the first release.

## 1.2 Non-negotiable execution rule

Claude Code must inspect the existing project and infrastructure before selecting or changing the stack. Do not assume the project is empty. Do not replace an existing working implementation merely because another stack is preferred. Preserve useful existing code, assets, database conventions, and deployment configuration.

---

# 2. Existing T'TO Business and Brand Reference

Use these as the current portfolio baseline. They are demonstration facts, not verified real-world business claims.

- **Business name:** T'TO Coffee and Tea
- **Business type:** Independent neighborhood coffee shop / specialty café
- **Location scenario:** Santa Rosa, Laguna, Philippines
- **Established year shown in logo:** EST 2021
- **Initial scenario:** One physical location and approximately five employees
- **Currency:** Philippine peso (PHP / ₱)
- **Brand personality:** Warm, welcoming, classic café character
- **Brand palette:** Coffee brown, cream, muted gold, botanical green
- **Mascot:** Friendly illustrated French-uncle/Tito character with mustache, original black hat, and mug.
- **Mascot constraint:** Retain the original black hat. Do not reintroduce the Filipino salakot. Do not replace the mascot with a generic coffee icon.
- Use the existing approved T'TO logo and horizontal lockup where available. Do not invent a replacement logo if source assets already exist.
- Review generated drink images for any legacy Bean & Bloom branding before use. Rebrand or replace images that contain the old identity.
- Existing asset files still need to be audited and organized into a production-ready media library.

## 2.1 Current demo menu baseline

Use the existing 25-item sample catalog as seed/reference data if it is not already present in the project. Do not silently change prices. Keep prices editable in the admin interface. All prices below are illustrative portfolio data.

### Drinks

| Product | Description | Price |
|---|---|---:|
| Classic Spanish Latte | Espresso, milk, condensed milk | ₱145 |
| Brown Sugar Latte | Espresso, fresh milk, brown sugar syrup | ₱155 |
| Caramel Macchiato | Espresso, vanilla milk, caramel drizzle | ₱165 |
| Café Americano | Espresso, hot water, golden crema | ₱110 |
| Café Mocha | Espresso, chocolate, steamed milk, whipped cream | ₱155 |
| Vanilla Cold Brew | Slow-brewed coffee, vanilla, cream | ₱160 |
| Matcha Latte | Japanese matcha, fresh milk, matcha foam | ₱165 |
| Strawberry Matcha | Japanese matcha, fresh milk, strawberry purée | ₱180 |
| Chocolate Cream Frappe | Blended chocolate, milk, whipped cream, chocolate drizzle | ₱175 |
| Honey Citrus Tea | Black tea, honey, lemon, orange, mint | ₱135 |

### Retail coffee beans

| Product | Description | Pack size | Price |
|---|---|---:|---:|
| House Blend | Medium roast; chocolate notes, nutty flavor, smooth finish | 250g | ₱350 |
| Sunrise Arabica | Light roast; fruity notes, floral aroma, smooth finish | 250g | ₱420 |
| Midnight Espresso | Dark roast; bold flavor, rich aroma, deep chocolate notes | 250g | ₱390 |

### Tea bags

| Product | Description | Pack size | Price |
|---|---|---:|---:|
| Breakfast Tea | Black tea; rich and full-bodied classic morning blend | 10 bags | ₱180 |
| Chamomile Calm | Chamomile flowers; gentle floral aroma; caffeine-free herbal tea | 10 bags | ₱195 |
| Japanese Green Tea | Light, smooth, refreshing green tea | 10 bags | ₱210 |
| Peppermint Breeze | Peppermint leaves; fresh mint aroma; caffeine-free herbal tea | 10 bags | ₱190 |

### Pastries and bakery

| Product | Description | Price |
|---|---|---:|
| Butter Croissant | Freshly baked; buttery, golden and flaky | ₱95 |
| Chocolate Croissant | Flaky butter pastry with chocolate filling and drizzle | ₱125 |
| Blueberry Cheesecake | Creamy cheesecake, graham crust, blueberries and berry compote | ₱165 |
| Classic Cinnamon Roll | Soft and fluffy roll with cinnamon filling and cream cheese glaze | ₱120 |
| Chocolate Chip Cookie | Freshly baked cookie with a soft center and generous chocolate chips | ₱75 |
| Banana Walnut Bread | Moist banana loaf with toasted walnuts | ₱95 |
| Almond Danish | Flaky puff pastry with almond filling, sliced almonds and light glaze | ₱135 |
| Red Velvet Cupcake | Moist red velvet cake with cream cheese frosting | ₱110 |

Total: 25 sample products across four categories.

---

# 3. Product Surfaces and Functional Scope

## 3.1 Public Website

Purpose: establish the café identity and make it easy for customers to browse the menu and access ordering.

Required pages/sections:
- Home / hero section
- About T'TO
- Menu with categories and product detail
- Product availability indicator
- Location and contact information
- Business hours (configurable; do not invent final hours)
- Social links (configurable; do not invent handles)
- Order Online / customer sign-in entry point
- Privacy notice, terms, and order policy pages or configurable placeholders before public launch

Requirements:
- Responsive design, mobile-first.
- Consistent brand colors, typography, mascot and logo.
- SEO-friendly page titles, descriptions, and semantic structure.
- Do not display unpublished or unavailable products as orderable.
- Avoid fabricated testimonials, reviews, addresses, phone numbers, opening hours, or business claims.

## 3.2 Customer Mobile App / PWA

Purpose: customer self-service, digital loyalty, and online ordering.

### Customer account
- Register, sign in, sign out, and recover account access.
- Customer profile with only necessary personal information.
- Contact details and consent preferences.
- Customer order history and order details.
- Digital customer ID / account QR or another secure lookup token.
- Account privacy and account support entry point.

### Menu and ordering
- Browse categories and products.
- View descriptions, photos, prices, availability, and configurable variants/modifiers.
- Add items to cart, change quantities, remove items, and add order notes.
- Clear subtotal, discounts, fees, and total before submission.
- Select a supported fulfillment method: pickup, dine-in, or delivery only when configured and enabled by an authorized manager.
- Pickup time selection only if the scheduling rules are configured.
- Submit order and receive a unique order number.
- View order status updates.
- Prevent submission if a product becomes unavailable or the price changes; refresh and require customer confirmation.
- Do not promise an exact preparation time unless the system has an approved estimate.

### Loyalty points
- Configurable earn rules, redemption rules, minimum spend, eligible products, and expiry policy.
- Points are calculated from eligible paid transactions only.
- Points ledger must record earn, redeem, reversal, adjustment, reason, actor, and timestamp.
- Refunds/cancellations reverse the corresponding eligible points according to configurable rules.
- Prevent double earning from duplicate payment events or repeated webhook/API calls.
- Customer can view current balance and point transaction history.
- Staff cannot arbitrarily edit balances without an authorized adjustment reason and audit record.

### Digital sticker promotions
- Admin can create sticker campaigns with name, description, start/end dates, eligibility, qualifying purchase rules, sticker goal, reward, redemption rules, and active status.
- Customer can activate/join an available campaign.
- Qualifying paid purchases earn the configured sticker(s).
- Campaign progress and expiration are visible to customer.
- Completion unlocks the configured reward.
- Redeeming a completed reward is recorded once and cannot be duplicated.
- Campaign expiry and customer notifications must follow configured rules.
- Do not hard-code one campaign's logic into the application.

### Referral — “Share the Good”
- Customer receives a unique referral code/link.
- Referral attribution must be validated server-side.
- Define configurable eligibility and reward rules.
- Prevent self-referral, duplicate reward, referral abuse, and repeated claims.
- Show referral status and earned rewards where appropriate.
- Do not activate financial or cash rewards unless explicitly configured.

### Notifications
- In-app notifications for order confirmation, order status changes, loyalty activity, sticker progress/completion, campaign expiry, and relevant promotions.
- Push notifications only if supported and properly permissioned by the selected PWA/browser stack.
- Email/SMS integrations are optional and must not be assumed configured.
- Respect opt-in/opt-out and avoid sending unnecessary personal data.

## 3.3 POS Tablet

Purpose: fast and reliable in-store staff operations.

Required capabilities:
- Tablet-responsive POS interface, optimized for landscape use but functional on supported screen sizes.
- Staff sign-in and secure session handling.
- Device registration and device status management.
- Role-based permissions.
- Product/category browsing and search.
- Create walk-in orders.
- Attach customer account when customer chooses to identify.
- Add products, quantities, modifiers, and notes.
- Apply eligible rewards and promotions according to server-side rules.
- Support configurable order type: dine-in, pickup, and delivery only when enabled.
- Calculate totals on the server; client-side values are previews only.
- Payment recording with method and status.
- Initial payment methods can include cash and manually confirmed payment types. Payment gateway integration is a later, separately configured task.
- Print or display receipt using supported device capabilities; provide a printable receipt fallback.
- Send accepted orders to KDS in real time or via reliable refresh/poll fallback.
- Display kitchen status and order completion.
- Search transaction history with permission checks.
- Void, cancel, refund, and manual adjustments must require correct permission and reason.
- Never delete financial transactions. Use reversal/refund records and audit history.

## 3.4 Kitchen Display System (KDS)

Purpose: kitchen/barista workflow and item-level preparation tracking.

Required capabilities:
- Dedicated tablet-friendly KDS mode.
- Authorized staff sign-in/device access.
- Real-time incoming order queue.
- Clear order number, time received, order type, item name, quantity, modifiers, and notes.
- Item-level statuses such as `queued`, `preparing`, `ready`, and `cancelled`.
- Order-level status derived from its item statuses.
- Staff can update the status of individual items.
- **Critical rule:** an order must not become `ready` until every non-cancelled item is `ready`.
- A cancelled item must retain its cancellation reason and actor.
- Highlight new orders and long-waiting orders using configurable thresholds.
- Provide filters for new, preparing, ready, and completed orders.
- Do not expose customer-sensitive details that kitchen staff do not need.
- Status changes must synchronize to POS and customer order tracking.
- Prevent stale clients from overwriting newer status changes; use versioning or server-authoritative state.

## 3.5 Management / Admin Dashboard

Purpose: owners and authorized managers configure and monitor operations.

Modules:
1. Dashboard overview
2. Orders and transactions
3. Products and categories
4. Product variants/modifiers
5. Availability / sold-out controls
6. Customers
7. Loyalty points and ledger
8. Sticker campaigns and rewards
9. Referral program
10. Staff accounts, roles, permissions
11. Registered POS/KDS devices
12. Sales reports
13. Promotions and discount rules
14. Business settings
15. Audit/activity logs

Dashboard KPIs:
- Sales for selected period
- Number of orders
- Average order value
- Discounts and refunds
- Net sales (clearly defined)
- Top-selling products
- Sales by category
- Payment method summary
- Loyalty points issued/redeemed
- Active customer count where meaningful

Reports must support date filters and export only where permissions allow. Define whether figures include or exclude tax, fees, discounts, voids, and refunds. Never label gross sales as net revenue.

---

# 4. Unified Order and Transaction Workflow

## 4.1 Online order

1. Customer browses the current menu.
2. Customer adds products and modifiers to cart.
3. Server validates product availability, prices, modifiers, campaign eligibility, and totals.
4. Customer selects an enabled fulfillment method and provides the minimum required details.
5. Server creates an order with a unique order number and an immutable item/price snapshot.
6. Order appears in the management/POS order queue.
7. Authorized staff accepts or rejects the order according to configured policy.
8. Accepted order appears in KDS.
9. Kitchen staff update individual item statuses.
10. KDS derives order readiness only after all active items are ready.
11. Customer and POS see synchronized status.
12. Payment and fulfillment completion are recorded.
13. Eligible loyalty points/stickers are awarded exactly once after the configured qualifying payment/transaction state.

## 4.2 In-store POS order

1. Staff signs in on an authorized POS device.
2. Staff creates an order and optionally attaches a customer account.
3. POS sends item selections to the server.
4. Server validates prices, availability, modifiers, discounts, and rewards.
5. Staff confirms payment method and payment status.
6. The order is committed and sent to KDS.
7. KDS updates item-level preparation statuses.
8. POS receives ready/completed status.
9. Receipt and transaction record are available.
10. Loyalty ledger is updated once if the customer and transaction qualify.

## 4.3 Order states

Define and document a controlled state machine. Suggested high-level states:
- `draft`
- `pending_confirmation`
- `accepted`
- `in_preparation`
- `partially_ready`
- `ready`
- `completed`
- `rejected`
- `cancelled`
- `refunded` (or a refund state/record linked to the original transaction)

Do not allow arbitrary state jumps. Enforce transitions server-side and log actor, timestamp, source, and reason.

## 4.4 Payment states

Keep payment status separate from order status:
- `unpaid`
- `pending`
- `paid`
- `partially_refunded`
- `refunded`
- `failed`
- `voided`

A successful payment event must be idempotent. Do not mark an order paid merely because a client says it is paid.

---

# 5. Architecture and Technical Decision Rules

## 5.1 Audit first — do not preselect a stack

The project has previously been associated with:
- Windows project directory: `D:\Projects\WebDev\Tto Coffee and Tea`
- Hostinger hosting
- MariaDB

These are context clues, not permission to assume the current repo's stack or deployment capability. Verify them.

Claude Code must inspect:
- Existing folder tree and source files.
- `README`, project docs, package manifests, lockfiles, framework config, build scripts.
- Existing frontend/backend structure.
- Current routes, pages, components, APIs, and authentication.
- Existing database schema, migrations, seeders, and connection configuration.
- Existing environment variable names (never print secret values).
- Git status, current branch, recent commits, uncommitted changes.
- Existing deployment files and Hostinger compatibility.
- Existing assets, logo, fonts, menu/product images.
- Existing tests, linting, formatting, and build status.

Do not run destructive commands, reset Git, overwrite `.env`, drop tables, or modify production data during discovery.

## 5.2 Stack decision

After audit, write `docs/architecture/STACK_DECISION.md` with:
- Current stack found.
- What should be retained.
- Hosting/runtime constraints verified.
- Database decision.
- Real-time approach for POS/KDS.
- PWA approach.
- Authentication and authorization approach.
- File/image storage approach.
- Testing approach.
- Risks and trade-offs.

Prefer the smallest coherent architecture that fits the existing codebase and Hostinger plan. Avoid microservices unless the existing infrastructure clearly requires them.

If the repository is already using a working stack, extend it rather than migrate. If it is incomplete or empty, compare realistic options that can run in the confirmed hosting environment. Do not choose a Node.js runtime, WebSocket server, queue worker, or background process until Hostinger support and deployment constraints have been checked.

MariaDB is the known database direction, but inspect the actual database setup and compatibility before designing migrations. Do not expose database credentials in logs or documentation.

## 5.3 Application structure

Keep the customer experience, POS, KDS, and admin as clearly separated application areas or route groups while reusing:
- Shared design tokens and components where appropriate.
- One authentication/authorization system.
- One API/service layer.
- One canonical product catalog.
- One order/transaction model.
- One loyalty engine.
- One audit mechanism.

Use modular boundaries inside the existing framework. Avoid copying business logic into each frontend.

## 5.4 Real-time strategy

POS, KDS, and customer tracking must stay synchronized. Inspect what the host can support.

Preferred approach:
1. Use the existing supported real-time mechanism if present and reliable.
2. Otherwise evaluate a compatible hosted real-time service or managed provider.
3. If real-time sockets are unavailable, implement a well-designed polling/refresh fallback with clear latency expectations.

Do not pretend polling is instant real-time. Do not introduce a long-running socket server if the hosting plan cannot reliably run it.

## 5.5 PWA and offline behavior

- Customer app should be installable where browser/platform support allows.
- POS/KDS may use PWA installation for convenient tablet access.
- Offline support must be carefully scoped.
- Do not allow offline clients to independently finalize conflicting payments, loyalty redemptions, or inventory-affecting transactions.
- If offline POS order capture is implemented, use a local pending queue, unique idempotency keys, visible sync status, and server reconciliation. Clearly label pending/offline transactions.
- First release may require online connectivity for final order/payment confirmation. Document this limitation rather than building unsafe offline financial behavior.

---

# 6. Data Model — Logical Entities

Claude Code must map these concepts to the existing schema and naming conventions. Do not create duplicate tables if equivalent structures already exist.

## 6.1 Core entities
- `business_settings`
- `branches` (single initial branch; multi-branch-ready)
- `users`
- `customer_profiles`
- `roles`
- `permissions`
- `role_permissions`
- `user_roles`
- `devices`
- `device_sessions` or equivalent

## 6.2 Catalog
- `categories`
- `products`
- `product_images`
- `product_variants`
- `modifier_groups`
- `modifiers`
- `product_modifier_groups`
- `product_availability`

## 6.3 Orders and payments
- `orders`
- `order_items`
- `order_item_modifiers`
- `order_status_history`
- `payments`
- `payment_events`
- `refunds`
- `receipts` or receipt snapshots as appropriate

Order items must preserve a snapshot of product name, SKU/code, unit price, selected modifiers, quantity, and relevant tax/fee values at time of order. Historical receipts must not change when the product catalog is edited.

## 6.4 Loyalty
- `loyalty_accounts`
- `loyalty_transactions` (ledger)
- `loyalty_rules`
- `sticker_campaigns`
- `sticker_campaign_rules`
- `customer_campaign_enrollments`
- `customer_stickers` or equivalent progress records
- `loyalty_rewards`
- `reward_redemptions`

Use a ledger for point changes. Do not rely only on a mutable points balance. Balance may be cached but must reconcile to ledger entries.

## 6.5 Referrals and notifications
- `referral_codes`
- `referrals`
- `referral_rewards`
- `notifications`
- `notification_preferences`
- `notification_delivery_logs` if required

## 6.6 Audit and reporting
- `audit_logs`
- `daily_sales_summaries` only if performance requires derived summaries
- Other reporting views/queries as appropriate

## 6.7 Multi-branch readiness

Even though initial operation is one branch:
- Include branch association for branch-owned operational records where appropriate.
- Use a default seeded T'TO branch.
- Scope POS/KDS devices, orders, staff access, product availability, and reports by branch.
- Avoid hard-coding branch ID in application logic.
- Do not build a full branch management UI in the initial scope unless the existing project already has one and it is useful.
- Define whether product catalog and loyalty rules are global or branch-overridable.

---

# 7. Roles and Permission Baseline

Implement least privilege. Exact roles may be adapted to existing auth architecture.

Suggested roles:
- **Owner:** full business access, configuration, staff, reports, financial actions, loyalty configuration, audit.
- **Manager:** daily operations, products, orders, permitted refunds/discounts, reports; no owner-only security or business ownership changes.
- **Cashier:** POS order creation, customer lookup, eligible reward redemption, payment recording, permitted receipt reprint.
- **Barista/Kitchen:** KDS queue and item status updates only; no customer financial or loyalty administration.
- **Customer:** own profile, orders, points, campaigns, rewards, referrals, notification preferences.

Requirements:
- Enforce permissions on the server/API, not only by hiding buttons.
- Protect admin and operational routes.
- Record high-impact actions in audit logs.
- Do not use shared staff passwords.
- PIN/biometric may be considered for quick staff re-authentication only if supported securely; never store raw biometric data. PINs must be hashed and rate-limited.
- Device registration must be revocable.
- Session expiry and logout must be handled securely.

---

# 8. Security, Privacy, and Reliability Requirements

- Validate all inputs server-side.
- Use secure password hashing and session/token handling appropriate to the chosen stack.
- Apply CSRF protection where applicable.
- Use authorization checks on every protected operation.
- Use parameterized queries/ORM safely.
- Rate-limit login, password reset, referral claims, and sensitive endpoints.
- Protect against duplicate order/payment/reward events with idempotency.
- Never expose secrets in source control, browser bundles, logs, screenshots, or docs.
- Do not commit `.env` files.
- Provide `.env.example` with variable names and safe placeholders only.
- Store only personal data necessary for order fulfilment and customer accounts.
- Add clear privacy notice and consent handling before production customer use.
- Define retention and deletion handling appropriate to applicable requirements.
- Restrict customer details shown in KDS.
- Record refunds, voids, manual loyalty adjustments, permission changes, and device changes in audit logs.
- Back up the database before schema changes and document restore steps.
- Use migrations; do not make undocumented production schema edits.
- Use HTTPS in deployment.
- Use secure upload validation for product images.
- Keep error messages useful but do not expose stack traces or credentials to end users.

---

# 9. Scope and Delivery Phases

Build sequentially. Each phase must finish with tests, documentation, and a checkpoint before the next phase.

## Phase 0 — Repository and Infrastructure Audit

Deliverables:
- `docs/audit/REPOSITORY_AUDIT.md`
- `docs/audit/EXISTING_FEATURE_INVENTORY.md`
- `docs/audit/ASSET_INVENTORY.md`
- `docs/architecture/STACK_DECISION.md`
- `docs/architecture/DEPLOYMENT_CONSTRAINTS.md`

Tasks:
- Inspect repository, Git state, stack, database, assets, tests, hosting assumptions.
- Identify existing functionality to preserve.
- Identify missing functionality and technical debt.
- Confirm actual Hostinger runtime/deployment constraints from available project config and known account documentation; if not verifiable, list as an open verification item instead of guessing.
- No feature implementation and no destructive changes in this phase.

Exit criteria:
- Audit documents complete.
- Proposed implementation sequence agreed.
- No existing project work overwritten.

## Phase 1 — Foundation and Design System

Deliverables:
- Stable application shell and route structure.
- Shared design tokens and responsive component system.
- Brand implementation using existing T'TO assets.
- Authentication foundation and protected route pattern.
- Error/loading/empty states.
- Initial automated test setup.

Tasks:
- Retain existing framework and conventions.
- Create clear route areas for public site, customer, POS, KDS, and admin.
- Establish accessible typography, color, spacing, form, button, dialog, table, and status components.
- Add responsive breakpoints for mobile and tablet landscape.
- Keep all UI labels and branding T'TO.
- Add seeded demo configuration only after schema is agreed.

Exit criteria:
- Build/lint/tests pass.
- All app areas load with correct access boundaries.
- No legacy Bean So Good branding remains in user-facing files.

## Phase 2 — Database, Authentication, Roles, and Device Management

Deliverables:
- Reviewed migrations.
- Auth flows.
- Role and permission enforcement.
- Staff/device management foundations.
- Audit logging foundation.

Tasks:
- Implement the logical entities required for initial modules.
- Use safe migrations and rollback strategy.
- Seed one demo branch and test roles.
- Add device registration/revocation for POS and KDS.
- Implement authorization tests for allowed and denied actions.

Exit criteria:
- Users can authenticate.
- Protected routes and API actions enforce permissions.
- Device registration and revocation work.
- Audit records are generated for security-sensitive changes.

## Phase 3 — Catalog and Public Website

Deliverables:
- Public website.
- Admin product/category management.
- T'TO demo catalog with 25 items where absent.
- Media organization and product image review.

Tasks:
- Implement categories, products, product photos, variants/modifiers, price, availability, and active status.
- Seed the 25 catalog items from Section 2.1 only if not already present.
- Preserve product history and order snapshots.
- Build menu browsing and product details.
- Ensure sold-out/unpublished products cannot be ordered.
- Organize assets into `public/assets` or the existing project media convention; document filenames and product mapping.
- Do not invent final address, hours, phone, social links, allergens, or policy details.

Exit criteria:
- Admin can create/edit/deactivate products and categories with permissions.
- Public menu reflects published catalog.
- Product images are valid and correctly branded.
- Catalog tests pass.

## Phase 4 — Order Engine and Customer Ordering

Deliverables:
- Shared order service/API.
- Customer cart and checkout.
- Order history and status view.
- Order state machine and audit trail.

Tasks:
- Implement server-authoritative price and availability validation.
- Support configured fulfillment modes only.
- Store immutable order-item snapshots.
- Implement idempotent order creation.
- Validate status transitions.
- Add customer confirmation and order tracking.
- Build automated tests for cart totals, changed prices, sold-out products, duplicate submissions, cancellation, and order state transitions.

Exit criteria:
- A customer can complete an order in a test environment.
- Order is visible to authorized staff.
- Totals are computed and validated server-side.
- Duplicate submission does not create duplicate orders.

## Phase 5 — POS Tablet

Deliverables:
- Tablet-optimized POS.
- Staff/device access.
- Walk-in order and payment recording.
- Receipt view/print fallback.
- Transaction history.

Tasks:
- Build fast product search/category selection.
- Support quantities, variants, modifiers, and notes.
- Support customer lookup/attachment.
- Validate discounts and rewards server-side.
- Record cash/manual payment states safely.
- Support authorized void/refund workflows with reason.
- Show order progress from KDS.
- Add role and device tests.

Exit criteria:
- Staff can create and complete a test walk-in transaction.
- Payment records and order records reconcile.
- Unauthorized users cannot perform protected financial actions.
- Receipt details match immutable order snapshots.

## Phase 6 — Kitchen Display System

Deliverables:
- KDS tablet interface.
- Live/polling order updates based on verified hosting capability.
- Item-level preparation workflow.
- Synchronized readiness status.

Tasks:
- Display orders with required preparation details.
- Update item statuses.
- Derive order status from item states.
- Enforce the all-active-items-ready rule.
- Prevent stale updates from overwriting newer status.
- Add age/wait indicators and filters.
- Hide unnecessary customer information.
- Test multiple items, cancelled items, partial readiness, simultaneous staff updates, and reconnect behavior.

Exit criteria:
- POS order appears in KDS.
- KDS item updates synchronize to POS/customer status.
- Parent order cannot be marked ready while an active item is not ready.
- Status changes are auditable.

## Phase 7 — Loyalty Points and Sticker Campaigns

Deliverables:
- Customer loyalty wallet.
- Points ledger and configurable rules.
- Sticker campaign management.
- Customer campaign activation/progress/reward redemption.

Tasks:
- Define qualifying transaction states.
- Implement idempotent point earning.
- Implement redemption with server-side balance checks.
- Reverse points for qualifying refunds/cancellations.
- Implement campaign activation, sticker earning, completion, expiry, and redemption.
- Configure demo rules as editable seed/config values, not hard-coded logic.
- Build admin screens for campaign and reward setup.
- Test duplicate events, refunds, expired campaigns, repeated redemptions, and race conditions.

Exit criteria:
- Customer sees correct point balance and ledger.
- Sticker progress is consistent with qualifying transactions.
- A reward cannot be redeemed twice.
- Refund/reversal behavior is documented and tested.

## Phase 8 — Referral and Notifications

Deliverables:
- Share the Good referral flow.
- In-app notification center.
- Customer notification preferences.

Tasks:
- Generate unique referral codes.
- Enforce eligibility and abuse prevention.
- Make rewards configurable and idempotent.
- Trigger in-app notifications for relevant order and loyalty events.
- Respect customer preferences.
- Keep external email/SMS/push providers optional until credentials and provider choice are supplied.

Exit criteria:
- Valid referrals are attributed once.
- Invalid/self/duplicate referrals are rejected.
- Notification records are reliable and do not duplicate on retries.

## Phase 9 — Admin Dashboard, Reports, and Audit

Deliverables:
- Owner/manager dashboard.
- Date-filtered sales reporting.
- Product and category performance.
- Payment, discount, refund, and loyalty reporting.
- Audit log viewer.

Tasks:
- Define metrics precisely.
- Show gross sales, discounts, refunds, fees/tax if applicable, and net sales as distinct values.
- Add date and branch filters.
- Add top products and category performance.
- Add permitted exports if supported.
- Add audit search/filter with sensitive values appropriately redacted.
- Ensure staff roles see only permitted data.

Exit criteria:
- Reports reconcile against underlying test transactions.
- Date filtering is correct.
- Financial definitions are documented.
- Unauthorized financial/admin data is inaccessible.

## Phase 10 — Quality Assurance, Security, and Tablet/Phone Testing

Deliverables:
- `docs/testing/TEST_PLAN.md`
- `docs/testing/TEST_RESULTS.md`
- Security checklist.
- Responsive QA evidence.

Tasks:
- Run unit, integration, and end-to-end tests appropriate to the existing stack.
- Test customer mobile layouts and tablet landscape POS/KDS.
- Test slow network, disconnect/reconnect, stale tabs, duplicate submissions, and concurrent staff actions.
- Test permission boundaries.
- Test payment/loyalty idempotency.
- Test backup and restore in a safe non-production environment.
- Fix critical/high severity issues before deployment.

Exit criteria:
- No known critical/high severity defects.
- Main customer-to-kitchen workflows pass end-to-end.
- Build/lint/tests pass.
- QA evidence documented.

## Phase 11 — Deployment and Handover

Deliverables:
- Deployment guide.
- Environment variable guide.
- Migration/backup/restore instructions.
- Staff quick-start guide.
- Owner/admin guide.
- Known limitations list.

Tasks:
- Deploy only after confirming actual hosting compatibility.
- Use production secrets securely.
- Run migrations with backup and rollback plan.
- Verify HTTPS, domain/subdomain routing, storage permissions, database connectivity, and logs.
- Test one complete customer order and one POS order in a controlled environment.
- Confirm KDS updates, payment record, receipt, loyalty ledger, and reporting.
- Document operational limitations and support process.

Exit criteria:
- Deployment verified.
- No secrets committed.
- Owner/staff handover documentation complete.
- Demo is clearly labeled as a portfolio demonstration.

---

# 10. Out of Scope for Initial Delivery

Do not add these unless explicitly approved after core workflows are stable:
- Full franchise/branch administration interface.
- Multi-warehouse enterprise inventory.
- Recipe-level ingredient consumption and supplier purchasing.
- Payroll and HR.
- Full accounting/ERP.
- Delivery fleet dispatch.
- Table reservation and advanced table management.
- GrabFood/foodpanda integrations.
- Third-party payment gateway until provider/account credentials and compliance requirements are supplied.
- Complex marketing automation and customer segmentation.
- AI recommendation or forecasting features.
- Native iOS/Android app-store builds. PWA is the initial direction unless a native requirement is later approved.

Architecture should not block future enhancements, but do not implement them prematurely.

---

# 11. UI/UX Direction

## Customer
- Warm, friendly, premium neighborhood café feel.
- Clear menu imagery and readable product details.
- Short checkout flow.
- Rewards and sticker progress easy to understand.
- Mobile-first; accessible touch targets.
- Avoid clutter and excessive promotional popups.

## POS
- Tablet landscape-first.
- Large touch targets and readable prices.
- Fast product selection and cart review.
- Clear payment state and order status.
- Minimal navigation during checkout.

## KDS
- High-contrast, glanceable layout.
- Large order numbers and item names.
- Clear status colors with text labels (not color alone).
- Minimal interactions to update item status.
- Distinguish new, preparing, ready, and completed orders.

## Admin
- Desktop/tablet responsive.
- Clear navigation by operational module.
- Search, filters, pagination, and confirmation for destructive/high-impact actions.
- Forms should validate clearly and preserve entered data after recoverable errors.

Use T'TO's coffee brown, cream, muted gold, and botanical green palette, but prioritize legibility and operational clarity over decoration.

---

# 12. Project Documentation and Folder Organization

Follow existing repository conventions. If no equivalent structure exists, use a structure similar to:

```text
Tto Coffee and Tea/
├── docs/
│   ├── audit/
│   ├── architecture/
│   ├── database/
│   ├── modules/
│   ├── testing/
│   ├── deployment/
│   └── decisions/
├── assets/
│   ├── brand/
│   ├── menu/
│   │   ├── drinks/
│   │   ├── coffee-beans/
│   │   ├── tea/
│   │   └── pastries/
│   ├── website/
│   └── evidence/
├── [existing application folders]
└── README.md
```

Do not force this structure if the existing framework has a better established convention. Document the actual structure after audit.

Required documents:
- `README.md` — setup and project overview.
- `docs/audit/REPOSITORY_AUDIT.md`
- `docs/audit/EXISTING_FEATURE_INVENTORY.md`
- `docs/audit/ASSET_INVENTORY.md`
- `docs/architecture/STACK_DECISION.md`
- `docs/architecture/DEPLOYMENT_CONSTRAINTS.md`
- `docs/architecture/SYSTEM_OVERVIEW.md`
- `docs/database/DATA_MODEL.md`
- `docs/database/ORDER_STATE_MACHINE.md`
- `docs/modules/CUSTOMER_APP.md`
- `docs/modules/POS.md`
- `docs/modules/KDS.md`
- `docs/modules/LOYALTY.md`
- `docs/modules/ADMIN.md`
- `docs/testing/TEST_PLAN.md`
- `docs/testing/TEST_RESULTS.md`
- `docs/deployment/DEPLOYMENT_GUIDE.md`
- `docs/deployment/BACKUP_RESTORE.md`
- `docs/decisions/DECISION_LOG.md`

---

# 13. Claude Code Working Rules

These rules apply throughout implementation.

1. **Inspect before changing.** Read relevant files and documentation before editing.
2. **Work sequentially.** Complete one phase and its exit criteria before moving to the next.
3. **Keep scope controlled.** Do not add unrelated modules or redesign working features without a reason.
4. **Preserve existing work.** Never overwrite useful code, assets, or user changes without explicit approval.
5. **Check Git first.** Record branch and working tree state. Do not discard uncommitted changes.
6. **Small, focused changes.** Prefer incremental implementation over large rewrites.
7. **No secret exposure.** Never print or commit actual environment values.
8. **No destructive database action.** Never drop, truncate, or reset production data. Use reviewed migrations and backups.
9. **No fake completion.** Run the actual build, lint, and tests; report exact results.
10. **Document decisions.** Record meaningful technical and scope decisions.
11. **Server is authoritative.** Prices, payment states, rewards, permissions, and order transitions must be validated server-side.
12. **Use real evidence.** Capture screenshots/test results from the implemented app, not mock claims.
13. **Do not assume integrations.** No payment, SMS, email, map, or delivery provider should be treated as connected without credentials and a verified setup.
14. **Avoid unnecessary dependencies.** Reuse existing packages and patterns.
15. **Stop on ambiguity that risks data or architecture.** Explain the issue and ask for approval rather than guessing.

At the end of each phase, report:
- What was inspected.
- What was implemented.
- Files created/changed.
- Database changes.
- Commands run.
- Test/build results.
- Known issues.
- Decisions needed.
- Whether exit criteria passed.
- Suggested next phase.

---

# 14. Sequential Claude Code Execution Prompt

Paste the following prompt into Claude Code while the working directory is the T'TO project folder.

---

## MASTER EXECUTION PROMPT

You are the senior software architect and implementation engineer for the T'TO Coffee and Tea DineFlow portfolio project.

Read this entire document before doing any implementation.

### Mission

Implement the unified T'TO Coffee and Tea café management ecosystem inside the existing project at:

`D:\Projects\WebDev\Tto Coffee and Tea`

The platform includes:
- Public café website
- Customer mobile PWA for ordering and loyalty
- Tablet POS
- Tablet Kitchen Display System
- Management/admin dashboard

These are connected surfaces of one system, not independent products.

### First action: Phase 0 only

Do not begin coding features immediately.

1. Confirm the current working directory.
2. Inspect the full repository structure, excluding dependency/build/cache folders where appropriate.
3. Inspect Git status, branch, and recent commits.
4. Inspect package manifests, lockfiles, framework configuration, environment variable names, database configuration, migrations, seeders, routes, components, API endpoints, authentication, assets, tests, and deployment files.
5. Do not print secret values. Do not modify `.env`.
6. Identify what already works and what is incomplete.
7. Verify the actual database and hosting assumptions from available evidence. Do not guess Hostinger runtime capabilities.
8. Write the Phase 0 audit documents listed in this brief.
9. Recommend the smallest compatible architecture that extends the existing project.
10. Do not install packages, change frameworks, create migrations, or implement feature code during Phase 0 unless a harmless documentation-only change is required.

### Required output after Phase 0

Provide a concise but complete audit report:
- Existing stack and versions
- Existing application architecture
- Existing pages/modules and their status
- Database technology/schema status
- Authentication and roles status
- Existing assets and brand status
- Hosting/deployment compatibility findings and unknowns
- Existing tests/build status
- Gaps against this master brief
- Recommended implementation sequence
- Risks and decisions requiring owner approval

Then STOP and wait for approval before Phase 1.

### After Phase 0 approval

Execute one phase at a time in the exact order defined in this document. Before each phase:
- Re-read the relevant requirements.
- Inspect the files that will be changed.
- State the limited objective and expected files.
- Preserve existing code and user changes.

After each phase:
- Run relevant tests, lint, and build.
- Report actual results and failures.
- Update documentation and decision log.
- Check the phase exit criteria.
- STOP and wait for approval before starting the next phase.

### Global constraints

- Use T'TO Coffee and Tea as the only current café brand.
- DineFlow is the reusable solution name.
- Do not reintroduce Bean So Good or Bean & Bloom branding.
- Preserve the T'TO mascot with its original black hat; do not add a salakot.
- Use the existing project stack unless the audit demonstrates a compelling incompatibility and the owner approves a migration.
- MariaDB is the previously identified database direction, but verify the actual repo/database before changes.
- Do not assume WebSockets, background workers, Node hosting, payment gateways, email/SMS providers, or third-party delivery integrations are available.
- Keep one source of truth for products, orders, payments, customers, and loyalty.
- Enforce authorization and business rules server-side.
- Make the first release practical for a single café while keeping the data model multi-branch-ready.
- Never perform destructive database or Git operations without explicit approval.
- Do not silently expand scope.
- Do not claim a feature is complete unless implemented and tested.

**Begin with Phase 0 repository and infrastructure audit only. Do not proceed to Phase 1 until the owner approves the audit and stack decision.**

---

# 15. Acceptance Checklist — Whole Platform

The system is not considered complete until the following are demonstrated in a test environment.

## Customer
- [ ] Customer can register and sign in.
- [ ] Customer can browse the T'TO catalog.
- [ ] Customer can submit an order with validated totals.
- [ ] Customer can view order history and status.
- [ ] Customer can view points and point ledger.
- [ ] Customer can activate and track sticker campaigns.
- [ ] Customer can redeem an eligible reward once.
- [ ] Customer can use a valid referral flow without duplicate/self-referral abuse.

## POS
- [ ] Authorized staff can sign in on a registered device.
- [ ] Staff can create an in-store order.
- [ ] Customer account can be attached optionally.
- [ ] Server validates price, availability, discount, and rewards.
- [ ] Payment state is recorded correctly.
- [ ] Receipt can be displayed/printed.
- [ ] Authorized refund/void actions are audited.

## KDS
- [ ] New orders reach the kitchen queue.
- [ ] Kitchen can update item statuses.
- [ ] Parent order cannot become ready until all active items are ready.
- [ ] KDS changes synchronize to POS and customer status.
- [ ] Concurrent/stale updates are handled safely.

## Admin
- [ ] Authorized manager can manage catalog and availability.
- [ ] Owner/manager can configure loyalty and sticker campaigns.
- [ ] Staff roles and device access can be managed.
- [ ] Sales figures reconcile to transactions.
- [ ] Refunds and discounts are reported separately.
- [ ] Audit history is searchable by authorized users.

## Platform
- [ ] Responsive customer mobile experience.
- [ ] Tablet-optimized POS and KDS.
- [ ] Secure authentication and server-side authorization.
- [ ] Idempotent order/payment/reward processing.
- [ ] Backup and restore process documented and tested.
- [ ] Deployment works on the verified hosting environment.
- [ ] No secrets committed.
- [ ] Tests/build/lint pass.
- [ ] Portfolio demo is clearly labeled fictional.

---

# 16. Open Business Decisions — Do Not Invent

These details must remain configurable or marked as pending until confirmed:
- Final café street address and map pin.
- Operating hours and holiday hours.
- Phone number, email, and social links.
- Pickup, dine-in, and delivery launch scope.
- Product sizes and drink modifiers.
- Allergens and dietary information.
- Tax, service charge, and receipt requirements.
- Accepted payment methods and gateway.
- Cancellation and refund policy.
- Point earning and redemption ratios.
- Point expiry.
- Sticker campaign rules and reward values.
- Referral eligibility and reward.
- Customer consent and privacy wording.
- Staff roster and exact permissions.
- Offline POS policy.
- Hosting runtime and real-time service capability.

Use safe demo defaults only when needed for local development, label them as demo configuration, and keep them editable. Never represent demo values as approved business policy.

---

# 17. Definition of Success

T'TO Coffee and Tea becomes a convincing, functional portfolio demonstration of DineFlow: a small café can present its brand online, receive customer orders, process in-store sales, prepare orders through a kitchen tablet, reward returning customers, and monitor operations from one connected management system.

The result should be maintainable by a small team, deployable within verified hosting constraints, and extensible without rebuilding the foundation when the café grows.

**End of master project brief.**
