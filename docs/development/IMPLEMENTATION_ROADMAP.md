# Implementation roadmap

### F06 Stage 3 implementation — review branch (2026-12-12)

Stage 3 is implemented on `feat/f06-stage3-count-adjustment` and open as PR #3 for review: schema, count and adjustment reads, maker and checker commands, the count-line dispute pair that replaced the proposed lot hold, MySQL integration and unit coverage, a smoke lifecycle test, and the Admin Web count workspace. It is not merged to main. F06-API-024, Admin Web browser evidence and dispute evidence upload remain open; DEP-014 and all operational gates stay open.

### F06 Stage 3 prerequisite design — focused closure (2026-12-11)

COUNT-R01..04 are reconciled in the [Stage 3 proposal](F06_STAGE_03_PREREQUISITES_PROPOSED.md), with exact delta and acceptance matrices. The root agent instructions now point to one canonical mandatory first-pass quality gate in the global workflow. The read-only internal review's two findings are addressed. This remains PROPOSED/READY_FOR_REVIEW: no implementation, active contract, schema, grant, UI, or later-stage authority. Await independent design review and separate explicit owner authorization before build.

### F06 Stage 2 bounded acceptance / Stage 3 prerequisite design — 2026-12-11

The owner accepted bounded synthetic Stage 2 at `8ed8c99d6a4d21685b6ac8943198dcb59082b1ed` within recorded limits and authorized **Stage 3 prerequisite design only**. Bounded source review is GREEN; runtime results remain agent-reported and independent execution is not claimed. See the [design proposal](F06_STAGE_03_PREREQUISITES_PROPOSED.md) and [acceptance/evidence record](TEST_EVIDENCE.md#f06-stage-2-acceptance-and-stage-3-prerequisite-design-2026-12-11). Stage 3 remains READY_FOR_REVIEW / PROPOSED; separate explicit owner authorization is required before implementation. F06-008 remains deferred, F06 is not DONE, DEP-014 and operational gates remain open, and no Stage 4 work is authorized.

### F06 Stage 2 corrective implementation status — 2026-12-10

The bounded Stage 2 implementation remains authorized; finite runtime closure is tracked against `f5d4e7ab2acd0c12eb4f21106951c06398e5d761`. Preserve the six controlled delta IDs and accepted F07/PO and ARCH-BASELINE-01 evidence. Owner decision 2026-12-11 explicitly defers F06-008 success pending a distinct protective source and eligibility policy; its operation remains registered and fail-closed, while F06-007 systemic protection stays required. Closure tests and status are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f06-stage-2-bounded-synthetic-implementation-2026-12-10) and [REVIEW_FINDINGS](REVIEW_FINDINGS.md#f06-stage-2-focused-implementation-corrections-2026-12-10). No Stage 3 or operational use is authorized.

The final finite runtime correction pass is submitted **READY_FOR_REVIEW**. Current local evidence is recorded in TEST_EVIDENCE: Laravel 139/140 (one emulator skip), Admin Web 119, F06 focused 14/587, ReceivingPanel 5, contracts 7/7. Independent review and execution remain pending; no stage progression follows.

### Sequence 4/10 — F06 Stage 2 finite design closure (2026-12-10)

The owner-approved bounded synthetic F07 Stage 1 and ARCH-BASELINE-01 decision remains accepted at reviewed SHA `48370e80dc516cd762ecc1f80456b9cae7142987`. Following the YELLOW review baseline `1024c5546b1ea001ad9d4c415be0ecb012db358e`, the six-delta package now locally addresses the finite correction findings and is READY_FOR_REVIEW / PROPOSED, not independently accepted or owner-approved. It authorizes no implementation. F06-API-001..009 plus proposed unregistered F06-API-023 only; 021/022 remain separate unapproved count-hold proposals. DEP-003/004/012/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

### Sequence 4/10 — ARCH-BASELINE-01 / F07 PO finite corrective pass (2026-12-10)

The independent source review accepts ARCH-BASELINE-01 for bounded non-regression verification; eight PHP handler findings and one Flutter SCC/108 internal edges remain OPEN. PO-FINAL-01..04 are READY_FOR_REVIEW after local execution: full isolated-MySQL Laravel 124 passed/1 Firebase skip/3,012 assertions; Admin Web 114 tests plus lint/typecheck/format/build pass. Focused evidence and exact race ordering are in the [final evidence](TEST_EVIDENCE.md#f07-stage-1-po-final-bounded-runtime-acceptance-2026-12-10). This is not independent test execution or F07 DONE. Current roadmap work remains sequence 4/10, F06 Stage 2 prerequisite correction/review; no percentage-complete claim is made. No Stage 2 implementation began. DEP-004/014/017/033 and all operational gates stay OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

### Sequence 4/10 — F07 Stage 1 PO focused implementation corrections (2026-12-09)

Independent source review of `56fd3a39b6ba936c6315ba6ad6ad7da1892656a8` returned YELLOW / CHANGES_REQUIRED for PO-IMP-R01..R06. The owner-authorized v2 implementation has received a focused local correction and is again submitted READY_FOR_REVIEW, not approved/DONE. Evidence is in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po-focused-implementation-corrections-2026-12-09). The previous distributor/evidence/quote scope remains accepted for synthetic progression. Stage 1 is still PO & Approvals; Stage 2 receiving/QC, Stage 3 counts/adjustments and Stage 4 landed cost/alerts remain future work. No percentage-complete or launch-readiness claim is made. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

### Sequence 4/10 — F07 Stage 1 PO controlled-delta correction v2 (2026-12-09)

Review of `88cc0782eabf414f394deb9fcf6f9086045e5839` was YELLOW. The single package [F07 PO & Approvals controlled delta v2](F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md) corrects PO-R01..R04 and remains PROPOSED / READY_FOR_REVIEW. Independent review and explicit owner acceptance of the exact manifest are required before F07-010..017 or affected F14-016/017/evidence behavior. No PO or read-overlay runtime, schema, grant or OpenAPI change is present. PO & Approvals remains the current Stage 1 slice; receiving/QC, counts/adjustments and landed cost/alerts remain later work. DEP-004/014/017/033 and all operational gates remain open.

### Sequence 4/10 — F07 Stage 1 bounded PO & Approvals implementation (2026-12-09)

The owner accepted corrected delta v2 under [DR-F07-PO-001](../governance/approvals/OWNER_DECISIONS_2026-12-09_F07_PO.md). F07-API-010..017 and PO-only F14-016/017 read/evidence overlays are implemented for synthetic fixtures and submitted READY_FOR_REVIEW; see [local evidence](TEST_EVIDENCE.md#f07-stage-1-po--approvals-bounded-implementation-2026-12-09). The prior YELLOW proposal record remains historical. This is not independent acceptance, F07 DONE, or operational readiness. Roadmap remains sequence 4 of 10, Stage 1 Procurement; receiving/QC, inventory count/adjustment, and landed cost/alerts remain later work. DEP-004/014/017/033 and all operational gates remain OPEN.

### Sequence 4/10 — F07 Stage 1 PO & Approvals prerequisite boundary (2026-12-09)

The independent source review of `68e4d99bc79e182c74b4116c3e33eb3a6c0569e4` is GREEN for the bounded distributor/evidence/quote source scope; this does not establish independent test execution, operational readiness or F07 DONE. [PO & Approvals delta package](F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md) is PROPOSED / READY_FOR_REVIEW. No PO routes, schema, grants or OpenAPI entries are added until exact controlled acceptance. Roadmap position is sequence 4 of 10, not a feature completion percentage. PO submission/approval is next after acceptance; receiving/QC, count/adjustment, and landed cost/alerts remain later F07/F06 stages. DEP-004/014/017/033 and all operational gates remain open.

Use S05-D24 and the [cross-layer traceability index](../architecture/cross-layer-traceability.md). Each slice starts with its Fxx source requirements and the [operation registry](../architecture/api-operation-index.json). Use S05 Appendix C to identify DB entities, backend owner, web owner, scenarios and tests for the affected IDs. Check the [gate register](../governance/foundation-registers.md) before scheduling implementation. Record exact IDs and validation evidence in the review handoff for the slice commit.

| Sequence | Slice | Dependencies to reconcile |
| --- | --- | --- |
| 1 | Foundation | Runtime, contracts, local isolation and validation |
| 2 | F14/F01 Identity and Security | Principal separation, scoped authorization, verification, recovery, MFA and consumer evidence |
| 3 | F02 Draft Catalog | Approved administration permissions and draft product contracts |
| 3a | UI-FOUNDATION-01 — existing client UI foundation | DR-UI-FOUNDATION-002; shared visual tokens/components/layouts; existing journeys only; no new business scope |
| 4 | F07/F06 Purchasing, Receiving, QC and Inventory | Draft SKU identifiers, inventory integrity and concurrency |
| 5 | F10/F02 Pricing and Publication | Approved pricing authority, eligibility and publication gates |
| 6 | F03/F04/F08 Cart, Checkout, Orders and Payment Foundations | Inventory and price snapshots, reservations, idempotency and PSP guards |
| 7 | F05/F08 Fulfillment and Finance | Verified handover, payment state, approvals and reconciliation |
| 8 | F09/F12 Returns and Customer Service | Historical order evidence, return decisions and refund controls |
| 9 | F13/F11 Notifications and Reports | [Communications plan](F13_COMMUNICATIONS_PLAN.md): approved initial Gmail API and mobile FCM provider direction; event/channel/consent, privacy, runtime and reporting gates remain open |
| 10 | Integrated acceptance | Actual end-to-end evidence and applicable launch gates |

F14/F01 is the first implementation slice after foundation blockers are addressed and the owner authorizes business implementation. Apply localization and security from the start.

## F13 communications — approved provider direction (2026-12-06)

[DR-F13-COMMS-001](../governance/approvals/OWNER_DECISIONS_2026-12-06_COMMUNICATIONS.md) approves Gmail API for operational email and FCM for existing optional mobile order-status push. Follow [F13 communications plan](F13_COMMUNICATIONS_PLAN.md). Preserve Firebase Auth native email verification/reset and Admin TOTP. Keep F13 at sequence 9; earlier owning slices prepare minimal source-event contracts and mandatory C-14/refund communication controls at the appropriate stages. No new feature scope, live provider configuration, implementation authorization or gate closure. Current priority is authorized F02 draft catalog synthetic implementation after synthetic identity acceptance; the earlier SMS-first design is superseded by approved IDENTITY-03 and preserved only as historical evidence.

## IDENTITY-03 implementation status

IDENTITY-03 is **APPROVED for synthetic progression** at [`c1c3a4e5fdd60f4ffce2865665c579571a68eec2`](https://github.com/Abdelrahman1atef/dental-shop/commit/c1c3a4e5fdd60f4ffce2865665c579571a68eec2) following independent source review and owner acceptance on 2026-12-07. ID03-R01 and the App/AppProviders login-to-session-to-`/me` and denied journey evidence are accepted along with F-SYN-01..03 and the tracked FA-30 follow-up. See [acceptance](REVIEW_FINDINGS.md#identity-03--owner-acceptance-for-synthetic-progression-2026-12-07). No operational or release gate closes.

Execute [F02 Draft Catalog](F02_DRAFT_CATALOG_DESIGN_PROPOSED.md) at sequence 3. DR-F02-DRAFT-001/002 approve owner-only draft management and the integrated design plus Stage A and conditional Stage B synthetic coding. Follow the [implementation prompt](F02_DRAFT_CATALOG_IMPLEMENTATION_PROMPT.md). Effective grant/runtime evidence, publication, restricted-product, operational, privacy, restore, topology and deployment gates remain open. Do not activate live Firebase or publish catalog items.

| Work area | Status | Evidence or remaining work |
| --- | --- | --- |
| Approved design and controlled schema/API deltas | PASS LOCAL | Decision `DR-CUSTOMER-AUTH-001`; migration and contracts documented. |
| Backend identity boundary and MySQL | PASS LOCAL | MySQL 8.4 tests include lock-time reread after session revocation, malformed/non-object/duplicate-key/query-ambiguous payload rejection, and the previously passing independent-connection race matrix. |
| Customer Web | PASS LOCAL | Cookie-mutating requests are serialized and queued stale exchanges are dropped; React tests, lint, typecheck, and build pass. Browser-topology evidence remains open. |
| Customer Mobile | PASS LOCAL | Request identity is pinned through token acquisition/retry; cache operations serialize and recover after failures; whole-app tests, analyzer, and Android debug build pass. Native Firebase device integration and production provider verification remain open. |
| FA-30 | PASS LOCAL | Busy-state correction and requested invalidation regressions run in Admin Web tests. |
| Operational integration | OPEN | Provider configuration, privacy/legal, restore, browser/device, and deployment gates remain open. |

## First identity slice preparation

The approved IDENTITY-01 contract-readiness scope under S05-D24 covers read-only current-principal introspection for the customer app and admin app, using only isolated synthetic identities in implementation tests until the release gates are resolved. The two GETs share a vertical acceptance criterion: each audience sees only its current valid identity and published DTO fields, with no cross-audience or privileged data. Release requires owner authorization for implementation and the evidence below.

| Operation | Request and response contract | Requirements and acceptance |
| --- | --- | --- |
| F01-API-005 `GET /api/v1/me` | Empty request, no identity selector. S02 `Customer` in the 200 success envelope: required string `id` (public ID), Egyptian `mobile`, nullable `email`, `display_name`, `locale`, and required `status`, integer `version`. | FR-ACC-001/005 and BR-069, within read scope. Accept only the current active customer via their web cookie or applicable customer bearer. Return their own projection and preserve nulls. No internal ID, hash or unrelated account. |
| F14-API-003 `GET /api/v1/admin/me` | Empty request, no identity selector. S02 `AdminSession` in the 200 success envelope: required `user: AdminUser`, `mfa_required`, `mfa_verified`. AdminUser contains decimal string `id`, `username`, `display_name`, `status`, `version`, `role_codes`. | FR-AUD-001/004 and BR-056/057 safeguards, within read scope. Authenticate the named admin cookie session, use current role assignments, expose MFA flags from verified session state and enforce authorization server-side. Roles alone grant no UI capability. |

[OpenAPI design definitions](../architecture/openapi-draft.json) include the S02 shapes, security channels and response codes. Symbolic cookie names represent unresolved deployment settings only. Unauthorized credentials must fail closed with the canonical 401/403 envelope and correlation header. No path, query or body parameters are declared. Enrollment, login, registration, recovery, token issuance and mutation routes are outside this slice.

### Physical scope and ownership

Apply the [effective S01 corrections](../architecture/effective-database.md) to the [S01 physical tables](../01_Database_Design_and_Rules_PROPOSED.md). These are preparation references, with executable migrations deferred.

The [IDENTITY-01 physical definitions](../architecture/effective-database.md#identity-01-physical-definitions) are the slice reference.

Create principal and role tables before assignments. Review framework session storage separately after deployment and retention choices. Keep gated credential workflows and proof storage out of this slice. Required real MySQL checks include constraints on normalized unique mobile/public ID and username, role/assignment FK restrictions, one active assignment with historical revoked rows, invalid enum/version rejection, independent revision and auth-version counters, clean and upgrade migration paths, and high unsigned BIGINT ID reads without integer coercion (S03-G01). Use synthetic fixtures.

Proposed Laravel ownership: separate Customer and AdminUser models/providers; audience-specific guard middleware; CustomerMeController and AdminMeController; CustomerResource and AdminSessionResource with explicit allowlists; policy checks before resource projection. Role assignment resolution belongs to the admin security scope. Customer Web owns its customer-session query, Admin Web owns its admin-session query. Use separate caches, scope epochs and fail-closed route guards. Fixture tests may prove renderer/DTO behavior. Integration acceptance requires real isolation, and Flutter compatibility uses its existing consumer path.

### Decisions and build evidence

1. **Independent engineering work:** review synthetic DTO, AR/EN and authorization fixtures, lossless IDs and DB constraints. The existing CSRF bootstrap proves only framework handling. Map AT-X11/AT-X12 and AT-F01-API-005-01..06 and AT-F14-API-003-01..06 to contract evidence where applicable. Defer their real credential, session and grant acceptance assertions to the authorized integration slice. Trace the read-only parts of TC-FR-ACC-001/005 and TC-FR-AUD-001/004. Keep SC-35 and finance/MFA acceptance open for that separate scope. Include guest 401, wrong-audience denial, disabled and stale credentials, preserved nullable fields and no raw credentials in outputs.
2. **Unresolved policy and approvals:** Security/Tech must present named admin provisioning, factor, recovery and role/grant design under DEP-018. Security/Tech/Privacy must present customer identification, verification and recovery design under DEP-022, retaining DR-C02-CONTACT-001. Legal/Privacy, Security and Finance must resolve the applicable records, data-rights, retention and disposal decisions under DEP-017. Obtain owner approval of decisions that affect assurance, privileges, privacy, operating policy or scope. Cookie topology, expiry and revocation choices need documented security design and approval through project change control where they affect security or business policy. No OTP, factor, recovery method, host, retention duration or permission mapping is assumed.
3. **Build evidence:** S03-G03/G04 and S04-G03 require API and automated browser tests of simultaneous sessions, independent session/CSRF cookies and logout, rejection of admin bearer and crossed or ambiguous credentials, auth-version invalidation on disable/credential change, current grants and MFA, stale callback suppression, and exact CORS/headers. S04-G01 needs approved least-privilege mapping or explicitly approved compatible projection before affected UI work. S02-V01/V02/V03 require affected MySQL migrations/constraints, actual Flutter/React consumer checks and verified route/DTO contracts. V04, V06 and V07 remain applicable for policy, traceability and privacy/security. Record genuine failures and gaps. Business-route, consumer integration and session-isolation acceptance are **NOT RUN** in FOUNDATION-03.

## F02-DRAFT-01 — synthetic implementation evidence (2026-12-07)

Implementation and local verification are recorded under [test evidence](TEST_EVIDENCE.md#f02-draft-01--synthetic-implementation-2026-12-07). Independent review and owner acceptance are pending. Stage B operations remain explicitly blocked or deferred by their listed prerequisites; no operational gate was closed.

## F02-DRAFT-01 continuation after CHANGES_REQUIRED review

The correction continuation added fixes and reran full backend and Admin Web local checks; details and actual counts are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--review-correction-continuation-2026-12-07). The task remains CHANGES_REQUIRED because catalog-specific independent connection races, complete Stage A denial/replay and UI unknown-outcome journeys, and separate upgrade rehearsal remain incomplete. Stage B media/evidence work is deferred implementation scope; only approved checklist and buyer-class vocabulary are external blockers for 015 and 022/023. Do not start a successor task.

## F02-DRAFT-01 focused final acceptance continuation (2026-12-07)

At this historical checkpoint, R05–R09 corrections, a populated identity-schema upgrade rehearsal, and selected independent MySQL and actual Admin Web/MSW scenarios were recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--focused-final-acceptance-continuation-2026-12-07); CAT-A01..03 were partial and CAT-A04 incomplete. The later bounded Stage A and R13–R15 sections below supersede that disposition. Do not start F07/F06/F10/F13 or treat deferred Stage B engineering as a business blocker. All operational gates remain open.

### Bounded Stage A closure (2026-12-07)

The R10–R12 continuation adds identity-aware create-intent cleanup and recovery, pagehide/session fencing, selected category option retention, dirty-only reapply after 412, and representative database/request/authorization boundaries. The named local CAT-A01..04 matrix passes synthetically; task disposition is READY_FOR_REVIEW — SYNTHETIC pending independent review and owner acceptance. The Firebase emulator test remains explicitly skipped. Stage B 015 and 022/023 remain policy-blocked; authorized synthetic engineering for 018, 020/021, scoped F14-API-022..024 and F02-API-026 runtime is still deferred. Keep all operational gates open and do not start a successor feature.

### R13–R15 bounded final correction (2026-12-07)

The final focused correction preserves dirty fields and controlled selectors over conflict reload, fences in-flight mutations immediately on catalog authorization denial, uses the approved audit event names and verifies MySQL constraint failure classes with fresh fixtures. Named actual results are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--r13r15-bounded-final-correction-2026-12-07). Stage A is submitted READY_FOR_REVIEW — SYNTHETIC, not accepted/DONE; independent review and owner acceptance remain pending. Stage B work and operational gates remain open; no successor slice is authorized.

## F02-DRAFT-01 — Stage A owner acceptance and Stage B authorization (2026-12-07)

[DR-F02-DRAFT-003](../governance/approvals/OWNER_DECISIONS_2026-12-07_CATALOG_STAGE_A_ACCEPTANCE.md) accepts Stage A at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad` after independent source review and owner acceptance. CAT-A01..04 and R13–R15 accepted for exercised synthetic scope. Local 74 Laravel passed/1 skip, 1303 assertions, 61 Admin Web passed; independent execution, CI, browser/device and operational evidence NOT RUN. No F02 DONE or gate closure. Continue only [Stage B private evidence/media](F02_STAGE_B_IMPLEMENTATION_PROMPT.md): F02-API-018/020/021/026 and catalog-scoped F14-API-022..024; 015 and 022/023 remain policy-blocked. Apply DR-UI-FOUNDATION-001 within feature scope. No successor feature or live services. Historical dispositions superseded only to this extent.


### F02-DRAFT-01 — Stage B private media/evidence synthetic submission (2026-12-07)

The authorized catalog-only F14-API-022/023/024, F02-API-018, F02-API-020/021 and existing F02-API-026 are implemented and submitted READY_FOR_REVIEW — SYNTHETIC for named local cases. Focused real-MySQL tests are 4/151 assertions; full backend is 78 passed/1 Firebase emulator skip/1,454 assertions; Admin Web is 62 passed. [Exact evidence and limitations](TEST_EVIDENCE.md#f02-draft-01--stage-b-private-catalog-evidence-and-media-2026-12-07). CAT-B01 is partial: independent B-specific process races and the listed session/audience/file-boundary cases remain unexecuted.

## F02-DRAFT-01 — Stage B R16–R20 correction (2026-12-07)

The review of `c1504464d58fb54471a5d5228f049376a4cc9a5a` requires changes. Corrections and local evidence are recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--stage-b-r16r20-bounded-independent-review-correction-2026-12-07). Stage B remains CHANGES_REQUIRED: no separate Stage B clean schema/populated A→B upgrade because the approved test account lacks CREATE DATABASE, no independent B process races, and the delayed authorization-loss UI cases are incomplete. Stage A remains accepted. Keep 015 and 022/023 policy-blocked, CAT-B02 NOT RUN, and all operational gates OPEN. No successor sequence starts.

F02-API-015 stays BLOCKED pending the approved proof/tracking checklist; F02-API-022/023 stay BLOCKED pending buyer-class vocabulary. CAT-B02 is NOT RUN. Production storage/scanner/retention and operational gates remain OPEN. No successor roadmap slice is authorized before independent review and owner progression.

### Remaining Stage B acceptance (2026-12-08)

The finite CAT-B01 synthetic matrix is locally satisfied and submitted **READY_FOR_REVIEW — SYNTHETIC**. The final full local run is 86 Laravel tests (85 passed, 1 Firebase emulator skip, 1,966 assertions) and 70 Admin Web tests; the new staff/customer-bearer denials, pending B-write lifecycle tests and exact 5 MiB / malformed decode checks pass. See [named test and command evidence](TEST_EVIDENCE.md#f02-draft-01--remaining-stage-b-acceptance-2026-12-08). Stage A remains owner-accepted at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad`.

This handoff is not independent acceptance or F02 DONE. CAT-B02 is NOT RUN; F02-API-015 and F02-API-022/023 remain policy-blocked; the owner Windows launcher and all operational gates remain OPEN/NOT RUN. Wait for independent review and explicit owner progression before any successor sequence.

## F02 Stage B acceptance and UI foundation authorization (2026-12-08)

[DR-F02-DRAFT-004 and DR-UI-FOUNDATION-002](../governance/approvals/OWNER_DECISIONS_2026-12-08_STAGE_B_AND_UI_IMPLEMENTATION.md) record owner acceptance after independent source/diff review of `e738270a2175602dd88a3df70d0182a2d6d1c608`. Stage A/B accepted for finite synthetic progression; CAT-B01 local evidence 85 Laravel passed/1 skip, 1,966 assertions and 70 Admin Web passed. Independent test execution and full Windows launcher NOT RUN; existing warnings recorded. CAT-B02 NOT RUN; 015 and F02-022/023 policy BLOCKED. No F02 DONE or operational gate closure. The next authorized slice is [UI-FOUNDATION-01](UI_FOUNDATION_01_IMPLEMENTATION_PROMPT.md), inserted at sequence 3a, limited to existing implemented client journeys and shared visual foundation. No F07/F06, live service, CI or deployment authorized. Earlier historical task states superseded only to this extent.

### UI-FOUNDATION-01 final correction handoff (2026-12-08)

UI-FOUNDATION-01 remains READY_FOR_REVIEW for its implemented client UI scope. The permission-aware catalog anchor and semantic interactive boundaries are corrected. Final local React checks and Flutter tests/analyzer pass; the Android debug build fails on Kotlin incremental caches spanning C: Pub plugin sources and the D: project. Rendered UIF-02 evidence is NOT RUN under the project’s no-browser-journey instruction. See [finding dispositions and exact evidence](TEST_EVIDENCE.md#ui-foundation-01-focused-final-acceptance-2026-12-08). Independent review and owner acceptance are pending. All policy and operational gates remain OPEN, CAT-B02 remains NOT RUN, F02-API-015 and 022/023 remain policy-blocked; no successor slice starts.


## UI-FOUNDATION-01 — owner acceptance and next design (2026-12-08)

[DR-UI-FOUNDATION-003](../governance/approvals/OWNER_DECISIONS_2026-12-08_UI_ACCEPTANCE.md) accepts the bounded synthetic UI implementation at `781906abb2b17f7c11a141709efdfebcc6364e2a` after independent source/diff review and explicit owner approval. Task APPROVED, not DONE. Local tests: 31 Customer Web, 71 Admin Web, 59 Flutter; independent execution/CI NOT RUN. Android debug APK FAIL, rendered UIF-02 NOT RUN, catalog anchor predicate and Flutter outlined-button contrast tracked for affected reuse, full Customer Web formatting follow-up retained. No operational gate closes. CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Sequence 4 F07/F06 integrated design only is authorized; no application implementation until separate approval. Earlier pending states are historical and superseded only within this scope.

## Sequence 4 — F07/F06 integrated design handoff (2026-12-08)

[Integrated proposed design](F07_F06_INTEGRATED_DESIGN_PROPOSED.md) is **READY_FOR_REVIEW — DESIGN ONLY** at inspected main baseline `b7e43e5898d7b1067f9577561074c7765ac563b0`. It records actual absence of F07/F06 runtime code and proposes a dependency-aware procurement → custody/QC → count/correction sequence, with cost/alert behavior isolated behind its own evidence gates. This roadmap note does not authorize implementation. Independent design review and explicit owner implementation authorization are required before any application change. CAT-B02 remains NOT RUN, F02-API-015/022/023 remain policy BLOCKED, and all operational gates remain OPEN.


### Sequence 4 — consolidated design corrections (2026-12-08)

The `2fd5f2732eab8a43f8ce765dc876fdbf72075389` submission received CHANGES_REQUIRED. The single corrected design is now submitted **READY_FOR_REVIEW — DESIGN ONLY** with INV-R01..R08 dispositions. It maps canonical S01 entities and all 39 S02 operations, adds no approved routes or grants, and makes typed evidence, count-dispute authority, DEP-014 and policy gates explicit stage prerequisites. The recommended order remains procurement/PO integrity → receipt/quarantine/lot hold/QC → count/recount/independent adjustment → gated landed costs/alerts. Synthetic test work is separately bounded and does not prove operational readiness. Application implementation remains unauthorized pending independent design review and explicit owner authorization. All gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.


## F07/F06 — bounded design acceptance and Stage 1 authorization (2026-12-08)

[DR-F07-F06-001/002](../governance/approvals/OWNER_DECISIONS_2026-12-08_F07_F06_STAGE_1.md) records owner approval (“go”) following independent design review of `761d2d761d72587324718aa440d43964c6adf1f5`. Integrated design APPROVED within bounded engineering scope, not blanket delta approval or DONE. Stage 1 synthetic procurement (F07-API-001..017) authorized subject to prerequisite review/acceptance; D-F07-01/02/03/05, D-F14-01 and exact grant mappings remain controlled proposals until accepted. F07-005 remains default-deny pending review grant authority; track nonfinancial receipt PO reference/ETag, overlapping holds, and shared QC/return FK dependencies before their affected stages. No Stage 2/3/4 implementation, real commitment, policy closure, CI or deployment. All operational gates OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Application/MySQL/build/runtime/CI evidence NOT RUN. Earlier design-only pending states are historical, superseded only within this authorization.

### F07-STAGE-01 prerequisite review boundary (2026-12-08)

The task is now **READY_FOR_REVIEW — PREREQUISITES ONLY** in [F07_STAGE_01_PREREQUISITES_PROPOSED.md](F07_STAGE_01_PREREQUISITES_PROPOSED.md). It resolves minimum technical proposals for canonical PO revision history, commitment evidence, typed shared approval evidence, comparison projection, procurement evidence scope and exact operation grants. No operation is safe to expose yet: the app has no F07 implementation, and catalog grants/evidence cannot authorize purchasing. Independent review plus explicit acceptance of affected deltas is required before Stage 1 coding. F06 and later stages remain unauthorized; all gates stay open.

### F07-STAGE-01 conditional prerequisite closure (2026-12-08)

The reviewed prerequisite package was ACCEPTED WITH CONDITIONS. This continuation addressed those conditions for the source-supported synthetic distributor operations F07-API-001..004 against the canonical table and exact PERM-05 plus per-operation grants. The earlier NOT CONFIRMED MySQL statement is superseded by the focused correction record: isolated clean/populated MySQL 8.4 install, upgrade, constraints, rollback guard and independent process races now have local evidence. Canonical POInput remains `{distributor_id, items[...]}`; PO numbers and EGP are server-controlled. I-command lock ordering and current authorization/MFA-before-replay are corrected. D-F14-01 remains a controlled proposal; no procurement evidence routes are enabled. F07-005..017 remain unavailable until affected deltas/grants are accepted; F06 and all later stages remain unauthorized. See [F07 Stage 1 correction evidence](TEST_EVIDENCE.md#f07-stage-01-distributor-focused-correction-2026-12-08).


### F07 Stage 1 distributor correction handoff (2026-12-08)

The focused independent review correction addresses F07-R01..R05 for F07-API-001..004 only. Isolated clean/populated MySQL migration evidence and independent-process race tests now pass locally; the precise commands and the expected populated rollback refusal are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-01-distributor-focused-correction-2026-12-08). Admin Web automation and affected app checks pass. Status: READY_FOR_REVIEW for independent recheck, not accepted or DONE. F07-005..017, controlled evidence/PO deltas, F06, production role assignment and all operational gates remain unchanged/open. CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy BLOCKED.

### F07 Stage 1 continuation — distributor acceptance and quote/evidence prerequisites (2026-12-08)

Independent review of `8f07bc4134f27ac94101814d03043146bc9a1aee` is GREEN for bounded synthetic F07-API-001..004 source scope. R05-A/B corrections are submitted for independent recheck. The next quote slice is not implementation-authorized: the prerequisite artifact withdraws `F14-PROC-*` candidate labels, proposes F14-API-034..036 evidence operations and an additive F07-009 comparison DTO, and preserves F07-008's canonical evidence-ID request shape. Obtain controlled acceptance for D-F14-PROC-01/02 and D-F07-03 before routes/schema/grants. F07-005 stays default-deny; D-F07-01/02/05, PO and later work remain outside this boundary. No operational gates close. Exact local evidence and NOT RUN boundaries: [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-01-distributor-acceptance-and-procurement-evidence-quote-prerequisites-2026-12-08).


### F07 Stage 1 quote/evidence controlled acceptance boundary (2026-12-08)

The current continuation corrected the proposed F14-API-034..036 evidence contracts, staging lifecycle and F07-009 comparison projection. It did not register or implement them. The independent GREEN review is limited to distributor APIs 001..004. Next action is explicit owner acceptance of corrected D-F14-PROC-01/02 and D-F07-03; no repeated broad design round is needed. Until that exact acceptance, do not add operation registry entries, OpenAPI paths, routes, grants or schema. DEP-017 controls retention/deletion, DEP-033 controls comparison criteria. F07-005 remains default-deny; PO and F06 stages remain outside current authority.

### F07 Stage 1 — accepted bounded procurement evidence and quotes (2026-12-09)

DR-F07-PROC-001 explicitly accepts the corrected D-F14-PROC-01/02 and D-F07-03 for synthetic implementation. The bounded F14-API-034..036 and F07-API-006..009 slice is implemented and submitted READY_FOR_REVIEW, pending independent review; it is not F07 DONE. Next work must wait for that independent review. F07-005, PO operations/F07-010..019 and F06 remain excluded. DEP-017, DEP-033 and every operational gate stay OPEN; no production grant, retention/deletion, external supplier or operational evidence is authorized. CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. See [exact implementation evidence](TEST_EVIDENCE.md#f07-stage-01-controlled-procurement-evidence-and-quotes-2026-12-09).

Focused corrections PROC-R01..R05 were implemented at reviewed baseline 96d8a1e. The roadmap remains at sequence 4 of 10; no feature-completion percentage or operational readiness is inferred. Local independent-process evidence now covers same-key upload replay and two quote commands competing to consume one stage. The remaining UI attachment and unrun edge-case evidence are listed in the current test record; stop for independent review.

### F07 Stage 1 final focused acceptance corrections (2026-12-09)

The finite correction pass adds the existing-capability distributor terms initial-attachment journey and closes the quote busy lock, uncertain upload retry, and principal/scope async-fencing source defects. Synthetic private storage now converts missing/unreadable object failures into a no-detail 503. Focused MySQL: 11/11 tests, 364 assertions; full affected Laravel suite: 99 tests, 98 passed, one Firebase skip, 2,495 assertions. Admin Web: 101 tests; lint, typecheck, full format and build pass. No schema changed; clean/populated migration evidence is carried forward. The task remains READY_FOR_REVIEW at roadmap sequence 4 of 10; independent review is still required. Procurement evidence/quote scope is under final review; PO approvals remain next only after acceptance; receiving/QC, inventory adjustment, and landed cost/alerts remain later. No feature completion percentage, operational readiness, or gate closure is inferred. See [final focused evidence](TEST_EVIDENCE.md#f07-stage-01-final-focused-acceptance-corrections-2026-12-09).

## Cross-cutting verification support — ARCH-BASELINE-01 (2026-12-09)

[Testing standard](TESTING_AND_ARCHITECTURE_STANDARD.md), [implementation task](ARCH_BASELINE_01_IMPLEMENTATION.md), and [rule-to-test matrix](../architecture/architecture-test-matrix.md) record the owner-authorized local architecture/meta-check baseline. Implementation and local suites are complete and **READY_FOR_REVIEW**; independent review remains pending. Existing Flutter view/widget composition and full-app web-format findings are listed in TEST_EVIDENCE. This support task does not change business roadmap sequence 4/10 or authorize F06/next business stage. Keep existing PO correction scope and gates.

### ARCH-BASELINE-01 focused correction status (2026-12-09)

The historical Flutter composition and full-app formatting follow-ups above are closed locally by the final correction pass: 3 Flutter View/Section extractions, complete Customer Web current-source tests, and full Admin/Customer Web format checks now pass. Structural Laravel/React/Flutter/workflow enforcement, runner self-tests and rule-level traceability are executable. The final all-scope local runner passes 13/13. See [the exact evidence and remaining limits](TEST_EVIDENCE.md#arch-baseline-01-focused-corrections-and-final-local-verification-2026-12-09). The task remains READY_FOR_REVIEW, not independently accepted. Roadmap remains sequence 4/10; Stage 1 PO work remains separately READY_FOR_REVIEW; no Stage 2 work or operational gate closure is implied.

### F07 Stage 1 bounded acceptance and Stage 2 design handoff (2026-12-10)

The owner accepted bounded synthetic F07 Stage 1 and ARCH-BASELINE-01 at reviewed commit `48370e80dc516cd762ecc1f80456b9cae7142987`; see [decision record](../governance/approvals/OWNER_DECISIONS_2026-12-10_F07_PO_ARCH_ACCEPTANCE.md) and [current test evidence](TEST_EVIDENCE.md#f07-stage-1-bounded-acceptance-and-f06-stage-2-prerequisite-design-2026-12-10). This permits synthetic progression only; it does not mark F07 DONE or close any gate. F07-005 remains absent/default-deny. The next task, [F06 Stage 2 Receiving & QC prerequisites](F06_STAGE_02_PREREQUISITES_PROPOSED.md), covers F06-API-001..009 as design only and is READY_FOR_REVIEW / PROPOSED. Independent design review and a separate explicit owner decision are required before implementation. Sequence remains 4/10; DEP-003/004/012/014/017/033 and operational gates remain open; CAT-B02 NOT RUN; F02-015/022/023 policy-blocked.

## WEB-00 controlled update - 2026-12-17

[React workstream](web-ui-rebuild/README.md) runs within existing pilot authority. WEB-00 only, independent review outstanding. Require composed visual references and owner approval before broad rollout.

## WEB-00 independent review · 2026-12-17

Independent WEB-00 review recorded. No successor authorized. Preserve draft work pending owner disposition. [Review of 3b100cc705da43da655401edb6d9dc9ff4cecc67](web-ui-rebuild/TEST_AND_ACCEPTANCE.md#independent-review-on-17-december-2026).

## WEB-01 · 17 December 2026

Owner authorized [WEB-01 sizing audit and two static references](web-ui-rebuild/WEB_01_AUDIT.md) on local main after fa45ed4. Token comparison found 17 missing admin names. SVG structure and rectangle checks passed. Existing regression failures remain open. Visual decision and WEB-02 authorization pending.

## WEB-01 reference completion · 17 December 2026

[Revision 2](web-ui-rebuild/WEB_01_REFERENCES.md) extends 255ce0539f85806c817315fbb9aedacf4cfc5eb0 with 48 static views. Structural, fallback width and sampled contrast checks passed. Review the phone order layout exception and both palettes. Owner approval, runtime validation and previous failure dispositions remain open.

## WEB-02 through WEB-22 · 17 December 2026

All web rebuild phases authorized without further owner pauses. [Delivery and open gates](web-ui-rebuild/WEB_DELIVERY.md) cover ef8b107c3a78dbbab53fb2efb92e7d4a233920c1 through dcec0516f2da41d695c0fb725940d56a5e31a19d. Customer 220 and admin 547 tests passed with three workers. Builds, lint, React architecture and meta checks passed. Partial delivery with UX-001, UX-002, UX-021, visual and independent evidence outstanding. No remote action.
