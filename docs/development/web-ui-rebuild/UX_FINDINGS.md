# WEB-00 findings

[Current implementation and phase authorization](WEB_DELIVERY.md) supersede earlier holds and font references. Original evidence remains dated to its baseline.

Open unless scoped below. C and A paths start at customer-web/src and admin-web/src. P0 blocks only the named workflows. P1 affects a primary journey or assurance gate, P2 consistency and recovery, P3 polish or housekeeping. Predicted impact requires later verification.

## Affected-workflow security gates

**UX-001 P0 · CW29–36 and authentication return**. C features/checkout/addressDraft.ts:32–61 reads and writes address data in sessionStorage. CheckoutPage.tsx:56,71,158,301,661 consumes draft continuity. F03-API-007–009. Before changing persistence characterize signed-out entry, same-document login, provider redirect, refresh, cancellation, timeout, account switch and completion against CheckoutPage.test.tsx:196,227,471. Prefer an ephemeral, scoped draft held above route changes. Bind to the originating flow, reject stale or foreign restoration, expire on exit and revalidate preview on edit. A full document redirect destroys memory. Prove an approved continuity mechanism or escalate that dependency before removal. Keep order intent and proof recovery separate. Require automated absence of PII in storage and logs plus successful return and isolation tests.

**UX-002 P0 · AW22–24 receipt and QC retry**. A features/receiving/ReceivingPanel.tsx:30–61,197–242,321,429 persists pending request bodies, keys and version context. F06-API-006/007 with F14-API-034 evidence grants. Manual block 008 remains disabled. Release 009 is separate. Characterize ReceivingPanel.test.tsx:52,216,274,829,930 including timeout before and after commit, refresh, stale ETag, permission loss, session switch and two tabs. Keep exact immutable payload, operation, scope, key and original tag in authorized memory. Freeze edits during unresolved outcomes. Reconcile with authorized reads. Only permit an explicitly supported identical retry after verified scope and outcome checks. No guessed success, fresh key, automatic replay or altered request. If reload loses correlation, require a proven safe reconciliation path or separate approved cross-layer resolution before removing persistence. Verify duplicate stock effects are impossible. No contract changes here.

## Register

|UX|Priority|Evidence and impact|Next check or decision|
|---|---|---|---|
|003|P1|C core/ui/ShopShell.tsx:147 sends search, features/catalog/CatalogPage.tsx:47–55 initializes empty|Test header query → results → back|
|004|P1|C features/catalog/ProductPage.tsx:385–388 handles success and finally only. cart/cartApi.ts addToCart can reject|Reject read, open and write separately, announce actionable failure|
|005|P2|C core/api/storefront.ts:40–45, catalogApi.ts:227–234 and storefrontTextApi.ts:27 repeat reads|Measure duplicate requests before deduplicating|
|006|P2|C index.html (app root):2 starts ar/rtl|Check English first paint and restoration|
|007|P2|C ProductPage.tsx:390 and A app/routes.ts:42–53 use inline labels|Audit translation parity, plurals and mixed codes|
|008|P2|A app/AdminNav.tsx and app/routes.ts:42–210 present many destinations|Group by task, preserve grants and anchors|
|009|P1|C app/router/index.tsx:3–13 and A app/IdentityPanel.tsx import feature views eagerly|Measure route splitting against build totals|
|010|P1|C app/router/index.tsx:37–48 lacks explicit localized paths|Verify public metadata, canonical, links, robots and missing-resource behavior separately|
|011|P3|shared/design/components.css:596–605 fixes shimmer highlight to a light color|Semantic token and reduced motion|
|012|P2|C CatalogPage.tsx and #363 show legacy loading and error styles|Reconcile draft, separate retry and empty|
|013|P2|C CatalogPage.tsx:47–60 persists category in URL but keeps other filters locally|Restore intended query and pagination on back|
|014|P2|shared/design/tokens.css and C index.html:2 lack complete theme selection flow|Controlled theme delta, test first paint|
|015|P2|C CartPage, OrdersPage and App share legacy selectors described in #363|Migrate by consumer, prevent early removal|
|016|P1|A core/theme/design.contract.test.ts:21 detects missing canonical tokens from shared/design/tokens.css:107–132|Resolve drift under design review, preserve byte check|
|017|P1|A test/adminReadCoverage.test.ts:45, three ledger failures|Investigate Windows relative separators against fixtures before changing checks|
|018|P1|A core/format/rawMoments.test.ts:47 scanner sentinel fails|Check path portability with positive and negative cases|
|019|P2|Both package.json font declarations absent from working installs|Clean locked builds succeeded, keep manifests unchanged|
|020|P2|Both package.json lint:css need stylelint missing locally|Use locked setup and supported Node patch|
|021|P1|docs/architecture/api-operation-index.json:1235 POST /admin/stock-adjustments differs from A features/counts/countsApi.ts:187 and backend/routes/api.php:242 nested adjustment|Contract owner to reconcile F06-API-018 separately|
|022|P2|C CatalogPage.tsx:86–118 depends on search text|Measure rapid typing, preserve cancellation and latest result|
|023|P2|C CatalogPage.tsx:66–83 catches category failures with partial rows|Distinguish partial rail from genuine empty|
|024|P2|C CatalogPage.tsx:128 and #364 review describe brand-as-search and phone filter depth|Evaluate first visible result, clear and long Arabic footer without inventing facets|
|025|P3|Both format:check scripts report CRLF differences|Keep normalization separate|
|026|P2|docs/development/PROJECT_STATUS.md initial table predates merged UI work|Use scoped handoff and refresh GitHub before continuation|
|027|P2|A core/theme/classNames.test.ts:30–42 lists eight deferred names against issue #214's original nine|Review fieldset, hint, list, list actions, list row, panel, panel error and settings list. The obsolete admin-button-primary was deleted. Issue #214 requests a coordinated pass. Confirm disposition before retiring exceptions with coverage|
