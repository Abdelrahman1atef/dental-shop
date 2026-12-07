# UI-01 — Design System & UI/UX Master Plan

> **Effective owner disposition — 2026-12-07:** [DR-UI-FOUNDATION-001](../governance/approvals/OWNER_DECISIONS_2026-12-07_UI_FOUNDATION.md) accepts this document as a flexible visual/planning reference, not a fixed implementation specification. All screen counts, layouts, component inventories and visual values are adaptable within approved requirements. Figma authoring is deferred and non-blocking; no Figma access, completion, pixel-match or design sign-off is required before otherwise authorized coding. The original text below records the earlier planning snapshot; its prior approval prerequisites, Figma-only workflow, blocked status, task state and references to no Git writes are historical, not current instructions. Current repository status and approved business/security/API/architecture rules take precedence.

**Date:** 2026-12-07 | **Status:** PROPOSED / review draft; no visual or implementation acceptance.  
**Repository snapshot:** `f16f1085e96c98072836dd748c5d078f5a14406f` on `main`.  
**Figma:** [Existing UI Batch 1](https://www.figma.com/design/PKaBuSpv5U3tiSyComVusC/?node-id=0-1). Read only.  
**Purpose:** Consolidate, not replace, the existing design. No app code, Figma edits, commits, tests, CI, deployment, provider activation or F02 changes performed in this session.

## 1. Authority and evidence

Latest explicit owner decisions and current repository records override older S01–S05 and v39. Relevant records read: `docs/development/PROJECT_STATUS.md`, `TASK_REGISTER.md`, `REVIEW_FINDINGS.md`, `IMPLEMENTATION_ROADMAP.md`, `IDENTITY-03_DESIGN.md`, `F02_DRAFT_CATALOG_DESIGN_PROPOSED.md`, `F13_COMMUNICATIONS_PLAN.md`. Project inputs: 2026-12-06 handoff, technical master handoff, Tech Stack, S01–S05, Business Baseline ZIP F01–F14 functional headings and UI/trace references. Earlier visual records remain legacy; the linked Figma is an observed reuse candidate, not business authority. Figma metadata inspected for all three pages; screenshots sampled DS board, mobile login, customer catalog and admin dashboard; variable definitions read from DS board. This is a planning review, not exhaustive visual, prototype, accessibility or operation-by-operation acceptance. A detailed field/operation/permission review is required at each batch. Repository status is recorded at the snapshot, not a claim of local execution or latest subsequent state.

- DR-CUSTOMER-AUTH-001: verified email required; Email/Password (12-character minimum) and Google through Firebase Auth; native verification/reset/linking; Egyptian mobile mandatory contact, not credential, duplicates allowed. Web uses isolated server-side Firebase session cookie behind HttpOnly handle; Flutter native ID tokens. Fresh authentication within 5 minutes for sensitive identity actions. No SMS/OTP, no parallel Laravel password, no email-only account merge. Admin auth independent, TOTP maintained.
- DR-GAP14-COD-001: single checkout confirmation, 30-minute inclusive self-cancel subject to server state/no handover, no second COD confirmation or 24h expiry. Online hold 15 minutes, verified PSP truth before release. No guest order, split shipment, silent substitution, saved address book, marketplace, supplier portal, or standalone customer analytics.
- DR-F02-DRAFT-001/002: initial catalog draft owner-only; Stage A 007–014; current CHANGES_REQUIRED with CAT-A coverage outstanding; Stage B 015 and 022/023 policy-blocked; 018/020/021/026 and scoped evidence runtime unfinished engineering, not external policy blocker. No public catalog runtime authorization. Preserve exact grants; read normal MFA, write fresh MFA, explicit capabilities. This design stream does not authorize successor implementation.
- DR-F13-COMMS-001: Gmail API operational email direction and optional mobile FCM own-order status, not new inbox/history/unread badges, web push, broadcast, or extra event/channel mappings. Firebase Auth email independent. No notification center implied. Provider configuration, delivery evidence and consent remain open.

## 2. Existing Figma inventory and disposition

| Section | Node | Count | Existing aliases |
|---|---|---:|---|
| Design System | 0:1 / 2:4 / 5:3 | 1 board | Tokens and component families |
| Mobile AR | 2:5 | 38 | M-01..08, M-02b, M-X1/X2, C-01..27 |
| Mobile EN | 2:6 | 38 | Same |
| Web AR | 2:7 | 35 | W-01..08, C-01..27 |
| Web EN | 2:8 | 35 | Same |
| Admin AR | 28:282 | 22 | A00, A01..18, A01a/b/c |
| Admin EN | 29:282 | 22 | Same |

190 screen/state wrappers excluding the design board, 95 per language. A locale mirror, device width, modal, loading state and result state are not independently counted as business screens. Retain original nodes as historical references; do not delete or overwrite approved evidence. Add updated sections in the same file only after approval, with semantic names and legacy aliases. No separate new Figma file required.

| Finding | Observed source | Required disposition |
|---|---|---|
| UI-R01 | M-03 `25:1517`: mobile field, optional email, OTP/password TBD; W-03 `26:6359` method TBD; C-01 | Replace content with approved Firebase flows; add native action-link results, Google, local profile completion and sensitive reauth states. |
| UI-R02 | C-11 `25:3607`, `26:8959`; C-05 text `25:2953` and `26:8056` 24h; A00 `28:4583` task to contact for COD confirmation | Archive second-confirmation design; remove expiry and task; keep one successful checkout and status tracking. |
| UI-R03 | C-05 notifications (both), C-20 web permission | Remove standalone inbox/web push from active plan unless later approved; mobile opt-in only after F13 consent gate. |
| UI-R04 | W-01 `26:6048` shows shade/pack filters, images and guest-cart badge | Match actual F02 list DTO/filter allowlist: search name/code/shade/pack, category and availability, supported sort. No distinct shade/pack filter or list thumbnail assumed. No per-item detail N+1. No guest-cart persistence invented. |
| UI-R05 | C-02/03/22 professional eligibility; product restricted badge | Eligibility separate from sign-in; no invented professional fields or proof. Fail closed under DG-06. |
| UI-R06 | A00 mixes task checkboxes, financial figures, general operations | Derive dashboard from existing authorized projections; no arbitrary task manager, financial data only with current MFA; report missing values as unknown. |
| UI-R07 | DS title placeholder identity, tooth mark, TBD tag | Reuse visual language, not final brand approval; TBD only in design annotations, never customer UI. |
| UI-R08 | Admin A01a/b/c sign-in, setup, recovery | Preserve separate Admin TOTP and activation, challenge, recovery, expiry and code-delivery states per IDENTITY-02; no Google. |
| UI-R09 | Admin A09/A10 catalog and review | Split draft/editor from gated review/publication; F02 owner grants only, no fake actions. |
| UI-R10 | Checkout and legal terms placeholders | Keep gates DG-03/DG-07/DEP-021; no invented fees, dates, consent or SLA. |
| UI-R11 | 390 mobile, 1440 desktop reference frames | Add responsive behavior and long Arabic/English text, Android safe areas; not literal fixed-size frames in code. |

## 3. Unified design system proposal

Reuse the existing teal/neutral direction and Readex Pro. Visual identity remains provisional pending owner acceptance. Observed variable values below are exact values returned for board `5:3`, not inferred from screenshots. Adopt semantic naming and aliases rather than raw literal colors in features.

| Token family | Existing values |
|---|---|
| Brand | primary `#0e6e78`, on-primary `#ffffff`, primary-50 `#e7f3f4`, primary-100 `#cfe7ea` |
| Text | ink `#12262e`, ink-2 `#3d5159`, muted `#6b7c83`, disabled `#9aa9af` |
| Surface | surface `#ffffff`, bg `#f5f8f9`, line `#dde5e8`, line-2 `#eef2f4` |
| Success | `#1f7a50` / `#e6f4ec` |
| Warning | `#8f5b0c` / `#fcf3e3` |
| Danger | `#b3342c` / `#fbeae8` |
| Info | `#2f5fa7` / `#eaf0fa` |
| Neutral | `#eef2f4` |
| Design annotation only | TBD `#7a4fb5` / `#f3edfb` |

Existing typography Readex Pro: H1 22/30 700; H2 18/26 600; H3 15/22 600; Body 14/21 400; Body Strong 14/21 600; Small 12/18 400; Small Strong 12/18 600; Button 15/20 600; Button SM 13/18 600; Price 16/22 700. Add responsive display heading only if needed. Test Arabic diacritics, mixed SKU/EGP/phone/email and font scaling. Do not use color alone. Verify WCAG 2.2 AA contrast including muted text; adjust semantic tokens if required before final approval. No dark mode expansion assumed.

Proposed engineering defaults (not observed variables): 4-point spacing base, scale 4/8/12/16/20/24/32/40/48/64; radius 6/8/12/16/full; standard focus ring; 48dp mobile touch target, desktop targets at least WCAG minimum with exceptions reviewed; mobile 360/390/430, responsive Web 360/768/1024/1440, Admin 1024/1280/1440 with safe narrow overflow/layout (not an independent Admin mobile app). Use logical start/end, responsive Auto Layout, native safe areas and keyboard behavior. No fixed heights for translated content. No custom drawn OS status bar in implementation. Test reduced motion and keyboard focus.

### Component catalog

| Family | Reuse and extension |
|---|---|
| Primitives | Existing icons, button, badge, chip, input, stepper, radio card, notice; add hover/pressed/focus/loading/read-only/disabled/invalid, select/checkbox/radio/switch, textarea, password visibility, Google sign-in, date range, search, upload with allowed file types and scoped preview |
| Feedback | Existing notice and hold timer; add skeleton, empty/no-results, retry, error boundary, inline field errors, status feedback, unknown/pending/recovery, unauthorized, session-expired, stale-data conflict; timers display server deadline not authority |
| Navigation/layout | Existing tab bar and customer header; add responsive web filter drawer, breadcrumbs, admin sidebar with capability gating, page header, pagination, mobile sheet, dialog, keyboard focus restoration, tabs |
| Commerce | Existing ProductCard; extend price/pack/shade and eligibility variants; gallery only supported images, safe fallback; quantity control, cart line, totals (unknown not zero), address input, payment method, order status axes, timeline, reorder delta, return line selector |
| Admin | Data table/server filters, form sections, detail panel, audit/evidence timeline, approval exact-version diff, lot/expiry/QC summary, count/recount, shipment and attempts, finance ledger rows, reconciliation discrepancy, private evidence upload/preview, MFA challenge/reauth; no generic CRUD engine |
| Tokens and localization | Primitive → semantic → component aliases; AR/EN content, RTL/LTR directional icons where appropriate, numeric/email/SKU isolates; shared meaning across platforms, platform-native widgets and spacing adaptations |

Use existing `Button` 36/48 height variants with touch target extension on mobile. Disabled/loading are interaction states rather than visual types; do not remove existing variants until consumers mapped. `StatusBadge` separate order/payment/delivery/refund axes; labels and icons, no merged status. `TBD Tag` design only. Figma variants should avoid multiplying direction × every irrelevant prop. Maintain source nodes, component instance mapping, variant naming, and a changelog.

## 4. Proposed information architecture

Customer: Catalog (default entry, no extra promotional home required) → search/category/product → authenticated cart → checkout → order confirmation/payment status → My Orders → order detail → amendment/reorder/cancel/return/support. Account → sign-in/register/verification/reset/profile/security; restricted eligibility as separate gated path. Help/approved policies and hours accessible. Mobile tab bar: Catalog/Home (same entry), Categories (catalog view), Cart, Orders, Account; no duplicate standalone home unless justified. Web responsive nav: search, categories, cart, orders, account, language; footer policies/support/hours. Mobile notification permission and settings only for approved opt-in; no history/inbox. Auth routes preserve only safe navigation intent, not a promise of guest cart or cross-account private cache.

Admin: Overview → Work queues (Approvals, Alerts) → Catalog (Categories, SKUs, Review), Purchasing (Distributors/Quotes/PO/Receipts), Inventory (Lots/Movements/QC/Counts), Pricing (Price changes/Bundles/Campaigns), Orders/Fulfillment (Orders/Pick/Shipment/Attempts/COD review), Customers/Eligibility, Returns/Claims, Support, Finance (Payments/COD/Settlements/Receipts/Allocations/Reconciliation/Variances/Refunds/Chargebacks/Adjustments/Ledger), Reports, Operations (Hours/Notification monitoring), Security (Users/Roles/Audit/Security review). Navigation derived from currently enabled operation grants; no role-code guess or privilege expansion. User routes below are conceptual screen IDs, not approved URL paths.

## 5. Customer logical screen inventory (shared Web/Mobile)

Counting convention: each row below is a distinct logical view (some may be full-screen on mobile and a dialog/tab on desktop). Count excludes states, locales and responsive widths. IDs are provisional UI planning labels, not business decisions. W/M = both; M only for mobile. All rows inherit loading/empty where applicable, error/retry, permission/session expiry, language and accessibility. No new endpoints inferred. A gated row is a safe design shell, not authorization to build.

| ID | View / surfaces | Existing alias / action | Content and specific states | Feature / gate | Batch |
|---|---|---|---|---|---|
| CU-01 | Catalog/search/categories W/M | W-01/M-01, C-14; revise | Search name/code/shade/pack, category, availability, supported sorting, pages; SKU card, pack, price, eligible/OOS, no results; list image only if contract supports | F02 FR-CAT-001, FR-WEB-SS01, FR-MOB-SS01; DG-01/06 | B3 |
| CU-02 | Product detail W/M | W-02/M-02/02b; revise | Gallery if supplied, approved description, SKU/pack/shade, price, availability, allowed quantity/action, expiry disclosure if approved; OOS/restricted/unknown | F02 FR-WEB-SS02; DEP-012/DG-06 | B3 |
| CU-03 | Sign in W/M | W-03/M-03; replace | Email/password, Google, reset, signup, show/hide password; wrong credentials, cancelled Google, conflict/link guidance, offline/session failure | F01 DR-CUSTOMER-AUTH-001 | B1 |
| CU-04 | Create account W/M | C-01; replace | Email/password or Google; minimum 12, approved legal copy; provider failure, existing identity generic error | F01 DR-CUSTOMER-AUTH-001 | B1 |
| CU-05 | Verify email / action result W/M | new | Check email, resend if allowed, refresh verification; invalid/expired/used link, verified, retry, return to sign-in | F01 native Firebase | B1 |
| CU-06 | Password recovery W/M | new | Email request, generic acknowledgement, native action link/reset result, expired/invalid; no SMS or support bypass | F01 native Firebase | B1 |
| CU-07 | Complete local profile W/M | C-01 partial; new split | Mandatory Egyptian mobile, permitted name/locale; idempotent completion, duplicates allowed, verified provider email, no OTP | F01 F01-API-001 | B1 |
| CU-08 | My account / profile W/M | C-04; revise | Own display name/email/mobile/locale, profile patch, logout; no saved addresses/analytics; stale ETag, disabled account | F01 F01-API-005/006 | B1 |
| CU-09 | Account security W/M | new | Native provider linking, reauth, verified email change + identity sync, mobile update, password recovery as appropriate; safe conflicts, Google-only no forced password | F01 F01-API-017; fresh proof | B1 |
| CU-10 | Eligibility request/status W/M | C-02/03/22; gated revise | Explain restricted SKU, only approved class/evidence fields; pending/verified/rejected/revoked, no access by default, no universal professional check | F01 BR-003 DG-06/DEP-002 | B3 |
| CU-11 | Cart W/M | W-04/M-04/C-13; revise | SKU/quantity, server prices, remove, subtotal and unresolved costs; empty, price/stock/eligibility changed, stale, safe conflict | F03 FR-WEB-SS03/04 | B4 |
| CU-12 | Checkout W/M | W-05/M-05/C-21; revise | Recipient/mobile/order address/region/notes per approved field schema, COD/online, price breakdown, issues, one CTA; 24/7 intake/hours, no invented fees or split dispatch | F03 FR-ACC-002 FR-ORD-005..008 DG-03/07 | B4 |
| CU-13 | Payment status / order result W/M | W-06/M-06/C-16/23/27/M-X1/X2; consolidate | Order number and authoritative state, online provider redirect if available, 15m hold, pending/unknown/paid/failed/expired/late, safe recovery; COD no second confirmation | F03/F08, DR-GAP14-COD-001 DEP-006 | B4 |
| CU-14 | My orders W/M | W-07/M-07/C-26; reuse | Owned list, dates, totals, separate status axes, pagination, empty | F04/F12 FR-WEB-SS06 FR-MOB-SS03 | B4 |
| CU-15 | Order detail/tracking W/M | W-08/M-08/C-07/08/17/24/25; revise | Snapshot items/address/price, timeline, permitted actions, 30m self-cancel guard, delivery failure/RTS and refund status; support beyond window | F04/F05/F09/F12 | B4 |
| CU-16 | Amendment / assent W/M | C-12; revise | Request changes, reason, exact before/after quote and proposal version/hash, explicit assent only for approved amendment; no silent substitution or after dispatch | F04 FR-ORD-002 DG-02/DEP-024 | B4 |
| CU-17 | Return request/detail W/M | C-09/10/25; extend | Shipped lines, qty/reason, approved policy, status and refund fact, blocked eligibility, inspection pending, denied, partial, unknown | F09 FR-RET-001/002 DEP-010/011/039 | B6 |
| CU-18 | Support cases W/M | C-08/09 partial; extend | Own case list/detail/create, order context, permitted reason/events, case status; no implied refund/stock action, CS authority gated | F12 FR-WEB-SS06 FR-MOB-SS03 CS-01 | B6 |
| CU-19 | Help and policies W/M | C-18; reuse | Approved privacy/terms/returns/contact/hours, no invented legal copy; use tabs/content sections | F03/F12/F13 DEP-001/017/019/021 | B6 |
| CU-20 | Notification preferences M only | C-20; revise | Optional own-order mobile push consent/native permission, denied/opt-out, no purchase blocking; no inbox/history | F13 FR-NTF-001 DR-F13-COMMS-001 DEP-026 | B7 |

Secondary surfaces (not additional logical screens): restock interest dialog CU-02 (C-06, DEP-023); cancel confirmation CU-15 (C-07, no duplicate COD confirmation); reorder preview/delta and explicit cart replacement CU-15→CU-11 (C-19 DEP-025); provider redirect external, not an application screen; global offline/error/auth guards C-15; order/purchase eligibility and payment states consolidated; C-11 obsolete; C-05 inbox and web C-20 not approved; C-13/14/26 empty variants. Account security and action links are views, not new business scope. CU-17 and CU-18 each group list/detail/create templates; exact route count and screen variants refined by batch. Proposed totals: 19 shared logical views per customer app + 1 mobile-only = 19 Web / 20 Mobile. Not a fixed production route count.

## 6. Admin logical screen inventory

All admin views require named active session and explicit enabled capability, with current MFA where required; sensitive writes use exact approved fresh MFA policy. Finance data/exports/filters/metrics require current financial MFA; no role shortcut. Read-only and gated states preserve fail-closed behavior. List/detail/editor views may share templates, tabs or drawers. Below counts are work packages, not API count. Specific actions and fields are limited to applicable operation contracts and grants; no generic CRUD or arbitrary state changes.

| ID | View | Existing alias / disposition | Content and specific states | Feature / gate | Batch |
|---|---|---|---|---|---|
| AD-01 | Sign-in | A01a revise | Username/password, generic failure, lock/expiry, no Google, no remember-me | F14 IDENTITY-02 | B1 |
| AD-02 | Staff activation | new | Owner-issued account-bound code, own password, expired/reissued/used, no public registration | F14 IDENTITY-02 | B1 |
| AD-03 | TOTP challenge/setup | A01b extend | Existing TOTP proof, QR/manual enrollment, recovery codes once, expired/replay/failed, restricted session | F14 IDENTITY-02 | B1 |
| AD-04 | Recovery/reauth | A01c extend | Approved recovery paths, re-enroll/fresh login, fresh MFA for sensitive actions, no forgotten-password bypass | F14 IDENTITY-02 | B1 |
| AD-05 | Overview | A00 revise | Authorized task summaries, alerts/links only, finance restricted, no invented KPI or COD confirmation | F06/F08/F11/F14 | B0/B7 |
| AD-06 | Approvals | A15 extend | Queue, subject/revision/hash, exact diff, evidence, reason; stale/reject/approve by grant; independent checker | F07/F08/F10/F14 | B2 onward |
| AD-07 | Alerts | A14 reuse | Low stock/expiry/security/operations as granted, ack/close evidence; no automatic PO | F06/F13/F14 DEP-027/030 | B7 |
| AD-08 | Categories | A09 split | Tree/list, bilingual names, parent/active, owner-only create/edit, cycle/stale denial | F02-API-007..010 DR-F02-DRAFT | B2 |
| AD-09 | SKU list | A09 revise | Search/filter/status, draft SKU, no publish controls in Stage A, pagination | F02-API-011..014 | B2 |
| AD-10 | SKU detail/editor | A09/A10 extend | Code/bilingual content/category/brand/shade/pack/tracking/expiry/thresholds, price null, draft-only, dirty conflict/replay | F02-API-011..014; Stage B conditional | B2 |
| AD-11 | Catalog proof/review/publication | A10 revise | Evidence/media, review checklist, approved scope, status history, price/QC/eligibility prerequisites; unavailable gates | F02 DG-01/06 DEP-002/012/036 | B3 |
| AD-12 | Distributors | A17 reuse | List/detail contact/source/quality evidence and permitted changes, no supplier access | F07 | B3 |
| AD-13 | Quote comparison | A02/A17 split | Comparable SKU/pack/unit costs/quality/proof; unavailable comparison if unknown | F07 FR-PUR-002 DEP-033 | B3 |
| AD-14 | Purchase orders | A11 extend | List, create/edit draft, lines/quote proof, exact approval and commitment, partial/excess discrepancy | F07 FR-PUR-001 DEP-014 | B3 |
| AD-15 | Goods receipt | A03 split | PO lines, actual qty, batch/expiry, arrival/source evidence, mismatch/excess, quarantine | F07/F06 DEP-012/013 | B3 |
| AD-16 | Receipt QC / quality hold | A03 split | Inspect quantities, release/reject/block reason/evidence, no bypass, remaining quantities | F06 FR-INV-001 | B3 |
| AD-17 | Lots / balances | A03 extend | SKU/lot, expiry, released/quarantine/blocked/reserved/available, quality and trace | F06 DEP-012 | B3 |
| AD-18 | Stock movement history | A03 split | Read-only movement ledger, type, source, actor, qty, time; no direct edits | F06 | B3 |
| AD-19 | Weekly count/recount | A03 extend | Count snapshot, physical qty, variance, recount, independent approval, stale balance | F06 FR-INV-003 | B3 |
| AD-20 | Landed cost | A11/03 split | Receipt line costs, allocations/proof, missing unknown, finance MFA, no invented allocation formula | F07/F08 DEP-013 DG-05 | B3 |
| AD-21 | Price changes | A02 revise | Current/proposed price, approved cost/proof, owner approval, loss-budget/specific approval, no below-cost bypass | F10 FR-PRC-001/002 DEP-015 | B3 |
| AD-22 | Bundles | A08 split | Draft composition SKU/qty and terms; activation gated; no guessed pricing/stock/returns formula | F10 FR-PRC-003 DG-04 | B3 |
| AD-23 | Campaigns | A08 split | Draft terms, dates, price changes, exact approval; targeting/stacking gates | F10 FR-PRC-004 DG-04 DEP-040 | B3 |
| AD-24 | Orders list | A04 reuse | Search/reference, independent axes, operational filters, queues, no COD reconfirmation | F04/F05 | B4 |
| AD-25 | Order detail / amendment | A12 extend | Immutable revisions, customer assent, payment/delivery/refund facts as allowed, shortage exception, cancellation request, no silent edits | F04 DG-02 DEP-024 | B4 |
| AD-26 | Pick/pack | A04 split | FEFO eligible lot, quantities, correction history, complete pack gate, shortage exception | F05/F06 FR-INV-002 | B5 |
| AD-27 | Shipment / attempts | A04 extend | Single shipment, handover proof, 2 attempts max, prior notice evidence before second, failed/RTS | F05 C-14 DEP-008/035 | B5 |
| AD-28 | COD review | A18/A04 extend | Incident evidence, owner manual restriction/reversal, no automatic ban | F05 FR-COD-001 DEP-020 | B5 |
| AD-29 | Customer list/detail | A18 revise | Named contact/profile, status, scoped own record access, allowed action, no private credentials | F01/F14 | B1/B6 |
| AD-30 | Eligibility review | A18 extend | Approved buyer class/evidence, request state, exact decisions and revocation; no invented proof | F01 DG-06 | B3 |
| AD-31 | Online payments / suspense | A06 split | Attempts, verified provider state, orphan/late receipts, unresolved/unknown, approved resolution only | F08 FR-PAY-001/002 DEP-006 | B5 |
| AD-32 | COD collections | A06 split | Carrier custody/gross collection/evidence vs company receipt, unresolved/overdue | F08 FR-PAY-005 DEP-007 | B5 |
| AD-33 | Settlements | A06 split | Provider statement, gross/allowed fees/net/due and evidence, no implicit receipt | F08 DEP-034 | B5 |
| AD-34 | Company receipts & allocations | A06 split | Actual receipt/cash reference, allocation caps, approved reversals, unapplied amounts | F08 DG-07 | B5 |
| AD-35 | Reconciliation & variances | A06 extend | Daily review, weekly owner approval, line evidence/diffs, escalation after 2 business days; new revision | F08 FR-PAY-006 DEP-034 | B5 |
| AD-36 | Financial ledger / corrections | A06/A13 split | Append-only facts, source links, correction request/reversal/approval, no destructive edit | F08 FR-PAY-007 DG-07 | B5 |
| AD-37 | Chargebacks | A06 extend | Liability/evidence, pending/dispute/outcome, shared cap, no duplicate effect | F08 FR-PAY-004 | B5 |
| AD-38 | Returns intake/QC | A05 extend | Case/requested/shipped qty, actual receipt, quarantine, QC within 3 business days, mismatch/no false lot | F09 FR-RET-001/002 DEP-010/039 | B6 |
| AD-39 | Return policies | A05 extend | Policy class/reason/version, approved lifecycle only, no invented windows | F09 DEP-010 | B6 |
| AD-40 | Refunds | A05 split | Original liability, amount/cap, exact owner approval, execution proof, unknown/failed/partial, no blind retry | F09 FR-PAY-003 DEP-011 | B6 |
| AD-41 | Distributor claims / credit notes | A17/A05 extend | PO/receipt/source, claim evidence, supplier credit separate from customer refund | F09 FR-PUR-003 FR-RET-003 DEP-031 | B6 |
| AD-42 | Support cases | new | Queue/detail, linked order, authorized events, closure/authority pending; no financial effect by case close | F12 CS-01 | B6 |
| AD-43 | Pilot reports | A07 revise | Period, distinct purchasing customers, delivered+paid orders, active SKU facts, three-tier profitability, missing input indicators | F11 FR-ANL-001/002 DG-05 | B7 |
| AD-44 | Delivery area report | A07 extend | Region, outcomes, actual cost, incomplete data; formula gated | F11 FR-ANL-003 DEP-028 | B7 |
| AD-45 | SKU/category margin report | A07 extend | SKU/category/revenue/cost/contribution, missing inputs, approved attribution only | F11 FR-ANL-004 DEP-029 | B7 |
| AD-46 | Operating hours | new | Approved hours/locale, intake remains 24/7, no invented SLA | F13/F03 DEP-021 | B7 |
| AD-47 | Notification monitoring | A14 extend | Approved scoped event/channel status, sent vs delivery evidence, failed/unknown, no arbitrary send or retry permission | F13 DR-F13-COMMS-001 | B7 |
| AD-48 | Admin users/security | A01 revise | Named users, owner provisioning/activation/disable/recovery as approved, last-owner guard | F14 IDENTITY-02 | B1 |
| AD-49 | Roles/capabilities | A16 gated revise | Current approved grants only, revocation/history, no role assignment inferred from owner label; F14-API-013 gated | F14 S04-G01 | B1/B7 |
| AD-50 | Audit/security review | A13 extend | Scoped immutable audit, daily sensitive review, escalation, financial records protected; no raw PII/secrets | F14 FR-AUD-002 DEP-017/038 | B1/B7 |

50 proposed admin logical view groups. Evidence is a scoped reusable panel, not a global document browser. Backup/restore runbook and owner-authorized recovery evidence (FR-AUD-003, Q21/DEP-016) are operational controls, not an invented self-service UI. Reports may consolidate into tabs; do not create generic task-management or analytics customer surfaces. Count summary: Web 19, Mobile 20, Admin 50 = 89 logical groups (provisional), not 89 fixed pages/routes; Figma variants counted independently. No screen count is owner-approved yet.

## 7. User flows and critical branches

```mermaid
flowchart TD
 A[Public catalog] --> P[SKU detail]
 P -->|Eligible and available| I{Verified signed-in local profile?}
 I -->|No| L[Email/password or Google]
 L --> V[Verified email and local mobile profile]
 V --> I
 I -->|Yes| C[Authenticated cart]
 P -->|Out of stock| N[Restock interest if consent approved]
 P -->|Restricted or unknown| E[Eligibility gate; no purchase until permitted]
 C --> Q[Checkout: address, method, server quote]
 Q -->|Invalid or changed| C
 Q -->|COD single submit| O[Confirmed order]
 Q -->|Online| H[15 minute server hold and PSP]
 H -->|Verified success| O
 H -->|Unknown / late / failed| R[Authoritative recovery or suspense status]
 O --> T[Order detail and tracking]
 R --> T
 T -->|Server permits| X[Cancel / amendment / reorder]
 T -->|Policy permits| S[Return or support]
```

Customer identity: Email registration → native verification → local profile idempotent completion → Web exchange or Flutter ID token → `/me` → intended allowed destination. Google cancellation or duplicate provider conflict → safe native linking guidance; never merge by email. Existing profile → sign-in → current `/me`. Sensitive account update → fresh reauth → authorized update/sync → verify current identity. Native action links invalid/expired → safe retry. Admin identity: named activation → password → required TOTP setup/challenge → current authorized projection → dashboard; fresh proof on applicable writes; recovery restricted, no bypass. Logout/session expiry clears private screen/cache, not other audience.

Order flow: single COD submit creates confirmed order; 30m self-cancel inclusive if server allows, otherwise support. Online pending/unknown is not failed or successful; verify actual PSP before release/retry. Quote price change requires review/assent to new quote, not another COD confirmation. Reorder previews current availability/price and explicit replacement if existing cart; no historical address reuse. Amendment prior to handover only, exact before/after and customer assent. Fulfillment: review exceptions → FEFO pick → complete pack → evidenced handover → one shipment → delivery attempt 1 → if failed verified prior notice → attempt 2 → RTS quarantine if failed; no third attempt or split. Return: request → policy review → actual intake quarantine → QC within 3 business days → authorized refund request → owner approval → verified payout; supplier claim separately. Finance: verified collection/payment → provider statement → actual company receipt → allocation → daily/weekly reconciliation → variance investigation → authorized append-only correction. No automatic refund on closure.

Admin catalog/purchasing dependency: draft category/SKU (owner-only F02) → PO draft/comparable quote → owner approval before commitment → receipt actual quantities → quarantine/QC → released eligible stock → approved pricing → evidence/eligibility/publication gates → lawful public SKU. No draft publication shortcut. Inventory count → snapshot → count/recount → independent checker → immutable correction. Each domain has stale-version, denied, unknown result and safe retry states.

## 8. Design batches and delivery sequence

| Batch | Focus / dependencies | Design handoff | Implementation authorization boundary |
|---|---|---|---|
| B0 | Audit existing tokens, component completeness, navigation shell, state patterns | Versioned DS, responsive/RTL samples, legacy map; approve visual direction | No code now; independent design |
| B1 | Identity and security (accepted synthetic) | CU-03..09, AD-01..04/29/48..50; challenge/reauth states; no provider activation | Restyle accepted behavior only later, separate authorized task |
| B2 | Admin draft catalog | AD-08..10 plus approval pattern; separate Stage A/B | Do not edit active F02 or interrupt CAT-A review; handoff after F02 acceptance and separate approval |
| B3 | Supply chain, stock, pricing, lawful catalog | AD-11..23/30, CU-01/02/10, restock shell; dependency-aware variants | Follow F07/F06 → F10/F02 roadmap; gated publication/price/eligibility |
| B4 | Customer purchase and order management | CU-11..16, AD-24/25; COD/online exception/reorder flows | F03/F04/F08 authorized slice after prerequisites |
| B5 | Fulfillment and finance | AD-26..28/31..37; customer delivery/payment status variants | F05/F08; integration gates remain |
| B6 | Returns, refunds, support, policies | CU-17..19, AD-38..42; accurate refund and support states | F09/F12; policy and permissions gates |
| B7 | Alerts, reports, operating hours, communications | AD-05..07/43..47/49/50, CU-20, order notification entry | F13/F11 only at authorized stage |
| B8 | Integrated visual/interaction acceptance | Cross-app prototype, responsive/RTL/a11y, edge cases and trace matrix | Does not replace runtime acceptance, operational evidence or deployment approval |

For each batch: read current HEAD, requirements/BR/TC, effective API index/OpenAPI and grants; inspect existing code read-only and Figma aliases; mark keep/revise/new/archive/gated; map every view to operation/DTO/permission/state and tests; resolve only affected design blockers; build component-linked Figma frames; prototype normal and failure paths; review against current source; owner approval of material design; deliver versioned implementation prompt only after separate coding authorization. Preserve original Figma pages and node IDs as reference. Proposed page structure inside same file: 00 Design System, 01 Customer Mobile, 02 Customer Web, 03 Super Admin, 04 Flow & State Matrix (or sections inside existing pages if fewer changes); archive superseded frames clearly. Do not create new file or duplicate components merely to reorganize.

## 9. React and Flutter handoff plan (no code)

- React: existing independent Customer/Admin apps, TypeScript, Vite, Tailwind/shadcn, feature Page → Section → Component → hook → typed API, TanStack Query, existing Axios and session isolation, RHF/Zod, i18next. Map semantic tokens into each app's existing theme without cross-app runtime imports. Reuse components before creating. Respect effective identity exchange and catalog capability projection. No new global state library or architecture. Keep safe public-only search URL params; no private query persistence or raw token/PII. Use exact server `ETag`/idempotency and authorization; preserve dirty input on version conflict; no optimistic stock/money success. Test AR/EN, narrow desktop/phone, keyboard, focus, reduced motion, error and offline states.
- Flutter: preserve existing Cubit/Bloc, GetIt, Repository/DataSource, ApiConsumer/CacheConsumer and existing theme/widgets; map same semantic design tokens to current theme and reusable widgets (not React code or new architecture), native Google/Firebase/Auth action-link and navigation handling. Respect native ID token and identity epoch guard. No Riverpod migration, no new storage service, no fake data treated as live. Existing SDK dependencies and provider boundaries only. Native OS permission/safe areas/keyboard, dynamic text, Android target, no iOS expansion implied. FCM optional only at assigned stage. Widget and existing integration tests for routes, states, identity changes and locale; device/provider evidence separately authorized.
- Laravel/MySQL remain business truth. API UI field matrix from current effective contracts, not raw DB tables; no invented API path/fields (list thumbnail, filter keys, dashboard counts, reports, eligibility are examples requiring review). Prices decimal strings, IDs strings, UTC instants displayed Cairo, unknown null not zero; localized error code mapping. All private evidence scoped, no raw credentials, no new integrations. Design can use clearly labelled synthetic sample data only.
- Handoff per view: screen ID, Figma node, locale and viewport, component/variant references, entry/exit, FR/BR/decision, exact operation IDs/DTO fields, grant & server allowed action, loading/empty/validation/error/denied/stale/pending/unknown, acceptance tests, gate and status. For any changed contract raise controlled change; do not implement undocumented fields. Local-first, affected apps only, no CI/deploy without owner permission, work on main only when authorized. No F02 modifications in UI-01.

## 10. Gate and risk schedule

| Gate | Affected design | Disposition |
|---|---|---|
| DEP-002/DG-06 | Restricted visibility/eligibility/proof | Design safe denied shell; matrix before exact affected design |
| DG-01 | Catalog publishing | Draft owner scope only; publishing gate remains |
| DEP-005/DG-03 | Coverage/address/fee | Design field shell and unavailable state; exact rules before final checkout |
| DEP-023 | Restock | Consent/copy/channel before live flow; shell only |
| DEP-032/DG-04/DEP-015 | Bundles/campaigns/loss pricing | Draft-only, formula/activation gated |
| CS-01 | Support authority/closure | Intake and own case safe; exact transition before affected design |
| DG-02/DEP-024 | Shortage, amendments | No auto substitute/cancel; safe exception/assent shell |
| DEP-010/011/039 | Returns and refund policy/payout | No invented windows, fees, deadline or route |
| DG-05/DEP-013/028/029/037 | Cost/reporting | Unknown/missing input states; no fabricated totals |
| DG-07/DEP-001/017/018 | Invoice, privacy, finance, grants | Exact policy and authorized evidence; no security bypass |
| DEP-022 | Customer auth | Approved synthetic design; runtime/email/OAuth/privacy/browser/device still open |
| DEP-026/C-14/DEP-008 | FCM/Gmail/notice evidence | No inbox; mandatory prior second-attempt evidence; integration stage |
| DEP-012/019/021/027/030/033/036/040 | SKU disclosure, terminology/hours/thresholds/claims | Use neutral safe states; exact proof/copy at affected batch |
| DEP-016/Q21 | Recovery | Operational plan, no new UI or invented targets |
| F02 CAT-A | Current coding task | Independent design only; implementation review remains CHANGES_REQUIRED |

## 11. UI-01 acceptance proposal and limitations

Approve reuse of the existing teal/Readex visual direction and the design-first batch plan; no blanket approval of the 89 logical groups, business policies, final copy or implementation. First deliver B0 final token/component audit and state matrix in Figma with original nodes preserved; then detailed review of B1/B2, with no coding. Before each batch approval verify actual screen-to-operation mapping, all affected permissions and error states, responsive/RTL and accessibility; review prototype links and actual code mapping. No actual contrast audit, exhaustive per-frame review, executable prototype review, app source audit, complete semantic FR/BR/operation trace, or runtime tests were executed in this session. No blockers to B0 planning; gates block only affected design/build/integration/launch. Counts and view grouping, breakpoints, proposed spacing/radius, navigation structure and batch grouping are design recommendations made under planning delegation and require review. This document is a downloadable proposed working plan, not a replacement of an approved source, not a GitHub or Project Files upload.