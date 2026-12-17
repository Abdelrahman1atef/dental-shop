# KelanCare web rebuild · Revision 2.0 handoff

17 December 2026 · WEB-00 discovery · [independent review recorded](TEST_AND_ACCEPTANCE.md#independent-review-on-17-december-2026), progression held. Start here on local main. The owner subsequently authorized [WEB-01 sizing and reference work](WEB_01_AUDIT.md). Keep the approved sequence. Do not start WEB-02, push, merge, open a PR, execute Actions, use a browser, capture screenshots or deploy. The exact documentation commit is available from git log -1 -- docs/development/web-ui-rebuild at handoff.

## Read in order

1. Root and scoped AGENTS.md, [documentation authority](../../README.md), Governance v39, latest [controlled decisions](../../governance/foundation-registers.md), effective S01 v1.2 through S05 and applicable F01–F14. Read global and React rules and [verification standard](../TESTING_AND_ARCHITECTURE_STANDARD.md).
2. [Status](../PROJECT_STATUS.md), [tasks](../TASK_REGISTER.md), [review](../REVIEW_FINDINGS.md), [evidence](../TEST_EVIDENCE.md) and [roadmap](../IMPLEMENTATION_ROADMAP.md). Earlier stage summaries are historical for this work.
3. [Findings](UX_FINDINGS.md), [customer](CUSTOMER_WEB_INDEX.md) and [admin](ADMIN_WEB_INDEX.md) indexes, [components](COMPONENT_INDEX.md), [operations](DATA_UX_MATRIX.md), [design gate](DESIGN_SYSTEM.md) and [acceptance](TEST_AND_ACCEPTANCE.md).

Keep the Single-Seller Pilot business behavior, design identity and density. Fix inconsistent sizing and usability. Preserve independent React applications, validated adapters, customer Firebase, separate admin session and TOTP, server permissions, audit, money, inventory, idempotency and concurrency. No backend, database, mobile, framework, new commerce or policy work. Missing approved presentation is tracked separately from gated workflows. A route or operation alone confers no authority.

## Repository and other-agent handoff

Clean local main, origin/main and fetched main agreed at 951fa248597c9f740955c53ebbec0e369197057e. GitHub open list checked 17 December. Three issues, two draft PRs. No comments on the three open issues at inspection. Links point to the original discussions.

- Already merged [#354](https://github.com/Abdelrahman1atef/dental-shop/pull/354) foundation, #355 shell, #356–357 home and fixes, #358 popular card, #359 shared catalogue grid. Preserve #353 no-axis purchase, #349 quiet sign-out, #346 identity wait and #350/#352 decoder regression gates. #347–348 picking evidence is historical only.
- [#363](https://github.com/Abdelrahman1atef/dental-shop/pull/363) f9d05f62cabf889fed5049270dccd5d50572198b migrates loading, empty and failure styles. [#364](https://github.com/Abdelrahman1atef/dental-shop/pull/364) 49f26f4eab1b5b55abc9abd651f491aa9ff3f892 migrates filter rail, strips, results and paging. Both change customer-web/src/features/catalog/CatalogPage.tsx and CatalogPage.test.tsx. #364 also changes customer-web/src/core/theme/{classNames.test.ts,design.contract.test.ts,index.css,storefront.css} and eight docs/design/3b-ii before/after images at 390, 768, 900 and 1440. Each has an approval comment scoped to its reviewed SHA. Both remain drafts. No inherited visual or merge authorization.
- Before WEB-01 refresh main, compare draft heads and review diffs together. Owner to choose disposition and ownership before touching overlap. Keep both sets of tests if retaining both changes. Reconcile against current main, rerun class, budget, state and navigation checks. Keep shared selectors until OrdersPage, App and other consumers migrate. Open design questions include 216px rail, pressed filter semantics, phone filter disclosure and clear action, Arabic card footer and edge alignment. Brands currently use search over visible results. A brands endpoint is outside scope.
- [#214](https://github.com/Abdelrahman1atef/dental-shop/issues/214) continues under UX-027. [#361](https://github.com/Abdelrahman1atef/dental-shop/issues/361) Docker image checker and [#190](https://github.com/Abdelrahman1atef/dental-shop/issues/190) MySQL fixture hygiene remain with CI and backend owners. No issue changes.
- Direct local main per current owner direction. A docs push matches .github/workflows/ci-meta.yml. Customer/backend and admin pushes can trigger e2e-purchase and e2e-admin respectively, backend/compose changes can trigger main-smoke. PR and dispatch gates remain untouched. Recheck triggers and obtain explicit authorization before remote synchronization.

## Scope classifications

Existing work includes the merged shell, cards, ordering and permission-filtered console. Defective or inconsistent behavior is listed in the findings. Missing presentation includes complete bilingual URL continuity, theme selection and deferred admin styles. Gated work includes provider-dependent capabilities, server-restricted actions, visual approval and the two security workflows. Marketplace, supplier dashboard, new payment methods, extra checkout steps, bulk approvals and new endpoints are outside the pilot rebuild. No unobserved API operation is presumed a missing screen.

## Approved sequence and dependencies

Each batch depends on preceding contracts and evidence. Independent checkpoints after 00, 03, 06, 09, 12, 13, 18, 21 and 22. Record deltas here and in official evidence. No automatic progression.

|WEB|Scope in order|Exit|
|---|---|---|
|00|Discovery and source baseline|Independent review of coverage, blockers and failed checks|
|01–03|01 design audit and sizing, 02 themes, 03 localization|Review token parity, reference direction, bilingual first paint and scoped preferences|
|04–06|04 local component showcase, 05 state and shimmer, 06 reads, recovery and storage|Reference approval before scaling, component and data contracts tested, affected security gates resolved before workflow changes|
|07–09|07 customer shell, 08 home, 09 catalogue and product|Discovery through configured add, navigation recovery and draft overlap resolved|
|10–12|10 account, 11 cart and checkout, 12 orders, fallback and SEO|Authenticated purchase and interrupted recovery evidence|
|13|Admin shell and identity|Verify direct entry, grants and MFA boundaries|
|14–18|14 catalogue and bundles, 15 orders through COD, 16 purchasing and inventory, 17 finance, 18 configuration and security|Authorized task paths with integrity, denied and unknown states|
|19–22|19 translation parity, 20 themes, responsive and accessibility, 21 performance, SEO and architecture, 22 cleanup and handoff|Separate acceptance decisions, unresolved risks explicit|

Original WEB-01 brief, now authorized. Reconcile #214 and draft ownership, compare canonical tokens and usage, document size exceptions, prepare representative designs and request visual direction review. Preserve density. No authority to repair security or test failures in WEB-00.

## WEB-01 revision 2 · 17 December 2026

[All 48 reference views and automated evidence](WEB_01_REFERENCES.md) are available for review. Revision 1 remains historical. Reviewer, owner decision and requested revisions pending. No runtime changes or successor approval.
