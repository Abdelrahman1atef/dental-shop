# KelanCare web delivery · 17 December 2026

The [owner direction](../../governance/foundation-registers.md#web-rebuild-progression--17-december-2026) authorizes WEB-00 through WEB-22. No phase permission remains outstanding. This record describes a partial implementation across those phases. Acceptance and launch remain separate.

Source before implementation was ef8b107c3a78dbbab53fb2efb92e7d4a233920c1. Last engineering commit was dcec0516f2da41d695c0fb725940d56a5e31a19d on local main. Remote main was 951fa248597c9f740955c53ebbec0e369197057e. No GitHub state was changed.

## Implemented scope

|Area|Local changes and limits|
|---|---|
|WEB-00–01|Keep the discovery, review and two initial studies plus the [48 compositions](WEB_01_REFERENCES.md). All 50 SVGs specify Cairo first. Viewing them standalone requires that font installed locally. The earlier fallback width estimates do not validate Cairo text fit.|
|WEB-02–03|Both apps bundle variable Cairo for letters and numbers. Each reads its own light/dark preference before React starts, falls back to the system preference and tolerates blocked storage. The existing admin language key remains intact. Customer preference is allowlisted and explicit language paths take priority.|
|WEB-04–06|[Local samples](../../../shared/design/showcase.html) use the shared design files without runtime routes or API access. Only the palette switch is interactive. Centralized status, surface and shimmer colors. Kept private request and session controllers unchanged. Recovery gates below remain open.|
|WEB-07–09|Customer shell settings are accessible on phones. Public home and catalogue include localized metadata. Catalogue query, category, sort, stock, size and page restore from the URL. Failed reads offer retry and partial category failures are reported. Product add failure points to cart reconciliation without automatic replay. Invalid product identifiers are rejected before fetching.|
|WEB-10–12|Account loads separately. Account, cart, checkout, orders and unknown routes have client-side noindex handling. Order tables have keyboard-focusable named scroll regions. Existing purchase and identity workflows are preserved.|
|WEB-13–18|Admin shell has scoped appearance control and static noindex. All eight live #214 names have rules, with no class allowlist exceptions. Named keyboard scroll regions cover draft catalogue, orders, shipment, collection, stock and expense tables. Preserve existing server grants, MFA, approvals and operational handlers. This is shared presentation work, not a per-workflow redesign of all 34 units.|
|WEB-19–22|Arabic and English public home, catalogue and products/:id routes coexist with legacy paths. Public metadata is based on localized content and the current origin. Filter parameters are excluded from canonical links. The existing unprefixed navigation remains supported. Admin and customer theme sources are byte-identical to canonical copies. Tests and build evidence follow.|

## Verification

Local Windows runs with Node 24.12.0 and npm 11.8.0. Installed the locked Cairo package and removed Inter from both dependency trees. No backend, database, Flutter or CI changes.

|Check|Customer|Admin|
|---|---|---|
|npm.cmd run build, including typecheck|Pass|Pass|
|npm.cmd run lint, ESLint and stylelint|Pass|Pass|
|npm.cmd run test:arch|39 sources, 88 edges, 9 checker tests and 1 contract pass|68 sources, 180 edges, 9 checker tests and 1 contract pass|
|vitest run --maxWorkers=3|220 passed in 28 files|547 passed in 56 files|
|Changed TS, TSX, HTML and CSS in each app, Prettier with end-of-line auto|Pass|Pass|
|Entry JS gzip, kB|179.63 plus 38.05 deferred account|253.74|
|CSS gzip, kB|11.60|10.28|

The first unrestricted parallel admin run hit a navigation test timeout and a subsequent sign-in assertion failed. The bounded run passed without changing either test or its timeout. The identity storage test now requires exactly the allowlisted customer language value after explicitly choosing English. No credential or profile keys are permitted. The Windows scanner fixes normalize separators at comparison and diagnostic boundaries. The original ledger and grant assertions remain active. The repository meta suite passed using python scripts/architecture/verify_architecture.py --scope meta.

Inspected both builds with FontTools for Arabic sample letters, English upper and lowercase letters and digits. The CSS copies matched, all 50 SVG files parsed, and computed token pairs passed sampled text and control contrast thresholds. Customer entry gzip dropped about 16.4% from 214.95 kB. Admin remains above the proposed budget. Vite warns about both large entry chunks. The customer reduction defers account code and does not measure end-to-end load time.

## Open work and evidence limits

- UX-001 and UX-002 remain blocking for changes to sensitive persistence. Checkout address data still uses session storage. Receiving still persists pending request bodies. Preserve redirect continuity, original keys and version context until safe recovery and isolation are demonstrated. Manual lot blocking stays disabled.
- UX-021 remains a stock-adjustment contract discrepancy. No route, permission, financial or inventory rule changed.
- PRs #363 and #364 remained drafts at f9d05f62 and 49f26f4e. The catalogue controller and tests now overlap those files. Reconcile both drafts against local changes before any future integration. No draft was merged. Issue #214 remains open remotely.
- Remaining evidence includes per-screen FR/TC coverage, complete AR/EN and link continuity, duplicate-read measurement, administration bundle reduction, actual public sitemap inputs, structured product data and server status handling. No fabricated offers or new endpoints were introduced.
- No browser, visual review, screenshots, keyboard walkthrough, E2E, CI, deployment or field performance measurement. Responsive layout, font clipping, contrast across all compositions, accessibility and independent phase acceptance remain unverified. Source-level controls and unit tests cannot certify those outcomes.

## Pull request handoff

The owner subsequently requested submission of the local changes for review against main. The review branch adds this note to f9bfce54d5ff324803ab54ebd542552c3ce4b187. The existing no-CI instruction remains in force. Required checks may remain pending. No merge or deployment authorized.
