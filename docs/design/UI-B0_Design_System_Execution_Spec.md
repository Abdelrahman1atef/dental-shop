# UI-B0 — Design System & Layouts: execution specification

> **Effective owner disposition — 2026-12-07:** [DR-UI-FOUNDATION-001](../governance/approvals/OWNER_DECISIONS_2026-12-07_UI_FOUNDATION.md) accepts this document as a flexible visual/planning reference, not a fixed implementation specification. All screen counts, layouts, component inventories and visual values are adaptable within approved requirements. Figma authoring is deferred and non-blocking; no Figma access, completion, pixel-match or design sign-off is required before otherwise authorized coding. The original text below records the earlier planning snapshot; its prior approval prerequisites, Figma-only workflow, blocked status, task state and references to no Git writes are historical, not current instructions. Current repository status and approved business/security/API/architecture rules take precedence.

**Date:** 2026-12-07 | **Visual direction: APPROVED** | **Figma authoring: BLOCKED — MCP Starter plan rate limit**

Owner evidence: “أعتمد الاتجاه البصري الحالي، ابدأ B0 واستكمل Design System داخل ملف Figma الموجود دون تعديل كود التطبيقات.” Approval covers existing visual direction and B0 Figma work only; it does not approve all UI-01 screen counts, open business decisions, application changes, or release.

Target: [existing Design System page](https://www.figma.com/design/PKaBuSpv5U3tiSyComVusC/?node-id=0-1). Source: `UI-01_Design_System_and_Master_Plan_PROPOSED.md` §§1–4,8–10, S04 WEB-D13/15–18, effective IDENTITY-03, F02-DRAFT-01 and F13 decisions recorded in UI-01. The prior read-only snapshot was `f16f1085e96c98072836dd748c5d078f5a14406f`; current HEAD not refreshed during this blocked attempt. Prior Figma inventory: 190 screen/state wrappers across six locale sections, existing DS section `2:4`, board `5:3`. Current session created a Figma session and discovered available libraries; library search returned no matches for table/dialog/pagination/checkbox/skeleton/sidebar. The subsequent read-only local inventory failed with the Starter plan MCP limit. No Figma mutation was attempted or confirmed. Preserve existing screen nodes and original component IDs. Do not modify GitHub, app code, F02, provider configuration, CI or deployment.

## 1. Foundations — retain and extend

Use existing variables and text styles rather than duplicate collections. Reinspect exact IDs, bindings, modes and published state before any write. Add missing semantic aliases only; no dark mode or external library dependency needed. Proposed code mappings are handoff labels, not claims that current CSS or Dart identifiers exist. Align with actual app theme at later authorized implementation.

| Role | Existing value | B0 disposition |
|---|---|---|
| Brand primary / on-primary | #0E6E78 / #FFFFFF | Preserve |
| Brand subtle / soft | #E7F3F4 / #CFE7EA | Preserve |
| Text primary / secondary | #12262E / #3D5159 | Preserve |
| Text muted | #6B7C83 | Proposed accessible replacement #596C74 for ordinary text; inspect dependencies before changing |
| Disabled text | #9AA9AF | Preserve only for inactive controls; not normal text |
| Surface / background | #FFFFFF / #F5F8F9 | Preserve |
| Decorative lines | #DDE5E8 / #EEF2F4 | Preserve; not sole interactive boundary |
| Interactive outline | new semantic role | Proposed #75868E; use where visible border is necessary |
| Focus | primary | Visible 2px outline + 2px offset, not color alone |
| Success / subtle | #1F7A50 / #E6F4EC | Preserve |
| Warning / subtle | #8F5B0C / #FCF3E3 | Preserve |
| Danger / subtle | #B3342C / #FBEAE8 | Preserve |
| Info / subtle | #2F5FA7 / #EAF0FA | Preserve |
| TBD | #7A4FB5 / #F3EDFB | Design-only annotation; no production UI |

Calculated WCAG relative luminance contrast (sRGB): primary/white 5.97; ink/white 15.64; ink-2/white 8.33; muted/white 4.34; muted/background 4.07; candidate muted/white 5.49; candidate muted/background 5.15; success/success-subtle 4.68; warning/warning-subtle 5.20; danger/danger-subtle 5.24; info/info-subtle 5.53; primary/brand-subtle 5.26. Decorative lines on white ~1.28 and 1.13, insufficient as sole necessary control outlines. Check all actual adjacent surfaces and interaction variants before approval. Normal text target 4.5:1; large text and necessary UI indicators 3:1 as applicable. Disabled controls have separate applicability; avoid unreadable instructions. No complete WCAG audit claimed.

Typography: keep Readex Pro and existing styles H1 22/30 bold; H2 18/26 semibold; H3 15/22 semibold; body 14/21 regular and semibold; small 12/18 regular and semibold; button 15/20 semibold; small button 13/18 semibold; price 16/22 bold. Add 16/24 body-large for mobile legibility only as needed; do not overwrite all existing typography. Validate font availability before creation. Locale-aware text with logical alignment, no fixed-height long copy; mixed-direction phone, EGP, SKU and email use bidi isolation at implementation. Never mirror non-directional icons or brand marks.

Spacing tokens: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64. Radius: 6, 8, 12, 16, full. Use existing compatible tokens if present. Mobile touch targets 48dp; existing 36px visual controls can have larger tap targets. Proposed responsive layouts: mobile 360/390/430; customer web 360/768/1024/1440; admin 1024/1280/1440, narrow safe overflow and compact nav, not a new admin mobile app. Light theme only. Native OS safe areas, keyboard and text scaling. No fabricated OS chrome in code. Use Auto Layout, fill/hug and logical start/end. Document style semantics for React and Flutter separately; no code changes in B0.

## 2. Component inventory and build order

Existing family source IDs are evidence from UI-01 Figma metadata, some are enclosing review frames rather than actual component-set IDs. Resolve live child set before editing. Keep existing names and instances intact; extend missing variants without breaking consumers. New families must be actual Figma components with token bindings and meaningful names. Show sample instances separately. Use existing icon components rather than new artwork.

| Family | Reuse / add | Required visual states and properties |
|---|---|---|
| Button (board frame 6:125) | Extend | Primary/secondary/ghost/danger; S/L; default, hover, pressed, focus, disabled, busy; text/icon props; busy blocks duplicate submission |
| Input (8:133) | Extend | Default, placeholder, focus, invalid, disabled, read-only; label/helper/error text; optional leading/trailing icon; password and email field patterns; no secret display by default |
| Badge (6:201) | Extend | Neutral/success/warning/danger/info/primary; label; independent status axes; text plus cue |
| Chip (6:277) | Extend | Default/selected/disabled/focus; optional removable filter; actual supported filters only |
| Notice (8:227) | Extend | Info/success/warning/error; title/body/action; wrap long labels |
| Stepper (6:311) | Extend | Min/max, disabled, busy, invalid quantity; server limits authoritative |
| Radio card (8:275) | Extend | Checked/unchecked/disabled/focus; one valid selected value; method unavailable reason |
| Tab bar (8:439) | Reuse | Catalog/categories/cart/orders/account; AR/EN; no invented inbox or guest cart |
| Hold timer (6:333) | Reuse | Server-authoritative deadline, expired and checking states; online only; no COD timer |
| Product card (8:735) | Extend | Available/OOS/restricted/unknown; no image fallback; null price unavailable; no unsupported list thumbnail/fake offer; gated restock |
| Checkbox / radio / switch | Add | Unselected/selected/mixed as applicable, disabled, focus; visible label; no inferred consent |
| Select / textarea / search / date range | Add | Empty, filled, focus, invalid, disabled, read-only; keyboard and clear action; no invented API filter |
| File upload | Add | Empty, selected, uploading, scanning, rejected, retryable failure; private preview with scope; no fake acceptance |
| Skeleton / empty / error | Add | List/detail loading, empty vs no results, safe retry, error boundary; no fake data |
| Operation feedback | Add | Pending/unknown, completed only with proof, version conflict, denied, session expiry; accessible non-color cue and recovery action |
| Dialog / sheet | Add | Heading, body, dismiss/primary/secondary, danger confirm, busy, long content; focus restoration; no second COD confirmation |
| Pagination / tabs / breadcrumbs | Add | Prev/next unavailable, active page/tab, keyboard focus, responsive overflow; server paging |
| Data table | Add | Header, typed cell, row, empty/loading/error, page and sort patterns; responsive scroll, permission-safe action column |
| Page header / detail panel | Add | Heading, summary, metadata, back/actions, loading, denied and overflow; responsive |
| Commerce summary / line item | Add pattern | Quantity, subtotal, price breakdown, null vs zero, invalid line, no saved address or unsupported guest order |
| Order status / timeline | Add pattern | Separate order/payment/delivery/refund states; pending/unknown distinct, not client-invented transition |
| Approval / version diff | Add pattern | Current vs proposed, reason, evidence, stale, denied, busy; exact revision; no generic approval privilege |
| Inventory / finance display | Add pattern | Lot, QC status, stock buckets; reconciliation difference, actual amounts and unknown; no direct balance or ledger edit |
| Auth / reauth form shell | Add pattern | Email/password fields, Google slot with verified brand asset in B1, admin separate password/TOTP; errors and recovery; do not fabricate Google mark |

Avoid unnecessary variant explosion: separate textual properties from state, use direction only when arrangement actually changes. Do not create every possible Cartesian combination. Reusable component variants are not an excuse to invent business behavior. Domain-specific pattern specimens show synthetic content only. B1–B7 refine exact fields and workflows; B0 supplies visual patterns, not final feature design.

## 3. Layout specimens

Create a new named section `B0 — Foundations & Components` adjacent to existing design board, and `B0 — Responsive Layouts` in the same DS page, without moving/deleting legacy screens. Confirm free canvas positions first. Separate main components from review instances. Specimen sizes are examples, not fixed runtime layouts.

| Specimen | Regions | Responsive / permission behavior |
|---|---|---|
| Customer Web desktop | Header brand, search, locale, account/cart/order entries; category nav; catalog content/filter column; footer | 1440 and 1024; collapse filters to drawer at narrow width; logical mirroring; public vs protected entry |
| Customer Web narrow | Compact header/search; category chips; content; footer | 360 and 768; no horizontal body overflow; accessible controls and focus; no guest-cart promise |
| Customer Mobile | Native safe area; top app bar/search; content; existing tab bar; optional sticky action | 360/390/430; content scroll; bottom actions clear OS insets and keyboard; no push inbox |
| Customer Auth | Focused form card and secure entry/exit pattern | Web centered, mobile scroll with keyboard; actual B1 verified email/Google flows; no phone auth |
| Admin desktop | Sidebar, header, page header, filter bar, list/table or detail content | 1440/1280/1024; capability-derived nav, current MFA, finance hidden without grant; no fake counts |
| Admin compact | Collapsible sidebar/nav drawer, header, content/table | Narrow layout without unrelated admin mobile app; scroll only where table needs it; access remains backend-controlled |

Create representative RTL and LTR versions of each shell, use real component instances rather than copied flat artwork. Layout specimens use labelled synthetic data; no private data, invented fees, actual user identity or operational success. Prototype interactions only where explicitly meaningful and not dependent on policy; B0 must not start F02 implementation or B1 feature work.

## 4. Acceptance and resumption

1. Recheck Figma edit capability, target page, exact components, variables, fonts and style IDs; preserve legacy IDs and check name collisions. Never bypass the tool's rate limit or claim access not available. Recheck current Git HEAD and task register read-only before relying on current contracts.
2. Build missing variable aliases and foundations first, then primitives, composite patterns and responsive layout instances. Preserve original visual direction. Apply accessible muted and outline values as routine proposed corrections; verify actual usage and record before/after. Do not bulk-recolor existing screens blindly.
3. Verify component types, variant names, component properties, token binding coverage, text styles, layout constraints, absence of duplicate components, and source nodes still present. Confirm sample instances reference the intended main components.
4. Render representative boards at readable scale; fix clipping, overlapping variants, long AR/EN labels, contrast and focus failures. Verify narrow layouts with text scaling. Design verification does not prove browser/device runtime accessibility.
5. Return actual node IDs and links, changed token/component inventory, screenshots or verified review evidence, and open issues. Mark B0 READY_FOR_REVIEW only when the Figma changes and applicable checks exist. Owner approval of the result is separate from approved direction. No application implementation without separate authorization.

**Current status:** BLOCKED at Figma authoring. Existing file unchanged by this attempt; no new nodes or variable IDs, no completed B0 acceptance, no tests/CI, no Git writes. All new values and states in this file are proposed design/engineering details. Resume B0 from the same file and existing foundations after tool access is restored; do not regenerate the original 190 screen/state wrappers. F02 continues independently.