## 2026-12-12 — F06 Stage 3 implementation on a review branch (PR #3)

- Implemented the Stage 3 slice on `feat/f06-stage3-count-adjustment`: schema, count and adjustment reads (F06-API-010/011/016/017), maker commands (012/013/014/018), checker commands (015/019/020) and the count-line dispute pair (021/022).
- Replaced the proposed count-dispute lot hold with a count-line dispute. A count discrepancy is a bookkeeping question, not a stock state: a maker raises it on a discrepant line in review, a checker distinct from every maker resolves it as recount, accept_variance or dismiss, and no dispute step moves stock, changes `blocked_qty`, or can raise or clear a quality hold. A count with an open dispute cannot close. See [3.2 and 3.2.1](F06_STAGE_03_PREREQUISITES_PROPOSED.md).
- Added the Admin Web count workspace (`countsApi`, `CountsPanel`) with grant-gated controls.
- Added unit coverage for the canonical projections and a Group('smoke') lifecycle test over real MySQL.
- Architecture meta check now passes: the checker separates the manual Foundation gate from the declared push-triggered area gates while keeping the no-bypass, no-masking and no-no-op step rules on both.
- `identity:bootstrap-preview-staff` provisions the two synthetic preview staff accounts (`preview.inventory`, `preview.checker`) with their count grants, idempotently and without resetting an existing password, because the owner account is refused on every F06 operation.
- The admin session projection now carries a `count_access` block, so a staff account holding the count grants actually sees the count workspace.
- Historical snapshot at entry time: PR #3 was open and not yet merged. Later GitHub state: PR #3 merged on 2026-12-12 at `b0d6fa321a586776896232364064779754ef4963` from head `61aa777434a8d69ccce0c29efda01cc363215366`. Merge does not establish independent implementation or owner acceptance. DEP-014 and every operational gate remain open; F06 is not DONE.

## 2026-12-10 — F06 Stage 2 finite design closure (PROPOSED)

- Corrected the same prerequisite package against review baseline `1024c5546b1ea001ad9d4c415be0ecb012db358e`; retained all six controlled delta IDs.
- Reconciled BR-026 whole-consignment protective hold, nonterminal QC block quantities and F06-008 flag-only behavior; added safe detail projections and hold identity/version rules.
- Restored canonical S02 Receipt response and the actual six F14 type-specific permission scopes; proposed narrow read/write scopes for three new types.
- Documentation only. Source findings are locally addressed, not independently accepted or owner-approved. No Stage 2 implementation/migration/grant/route/registry/OpenAPI activation. Gates remain open; CAT-B02 NOT RUN; F02-015/022/023 blocked.

## 2026-12-08 — F07/F06 design review correction

- Corrected the integrated purchasing/receiving/QC/inventory proposal against effective S01 v1.2, S02 exact operation contracts, S03 lock groups, permissions and current dependency classifications.
- Added the exact 39-operation matrix, canonical physical-table mapping, controlled delta register, protected reservation and count invariants, typed evidence prerequisite, and staged synthetic/operational boundaries.
- Updated task/status/review/roadmap/evidence records. Documentation only; no application code, migrations, runtime routes, permission seeds, tests, builds, CI or operational gates changed. READY_FOR_REVIEW — DESIGN ONLY; independent review and explicit implementation authorization remain required.

# Engineering changelog

## 2026-12-11 — F06 final runtime closure

- Recorded owner disposition to defer F06-API-008 success pending a distinct protective source and eligibility policy; retained operation identifier, fail-closed no-effect response and required F06-007 systemic consignment protection.
- Corrected receive/QC exact replay across staged-proof consumption race with a narrow, freshly authorized completed-result fallback; extended independent MySQL worker evidence to compare saved response headers and payload.
- Added independent receive/QC replay races, distinct reject-vs-block QC race, actual private-storage I/O grant revocation and deferred hold projection/no-effect tests.
- Excluded F06-008 from active receiving capability and F14-036 lot-hold content projection while retaining F14 type identity and staged-only evidence semantics.
- Extended Admin Receiving MSW retry evidence to exercise actual upload transport, exact If-Match/key/body reuse, HTTP 503 recovery and pending-intent fencing.
- Final isolated-MySQL Laravel suite passed 139/140 with one explicit Firebase emulator skip and 3,625 assertions; focused F06 passed 14/14/587. Admin Web passed 119 tests, with lint/typecheck/format/build, architecture and contract validators passing. Submission is READY_FOR_REVIEW, not F06 DONE; actual multipart upload transport remains unverified. No Stage 3 authority or operational gate closure.

## 2026-12-10 — F07 PO final bounded runtime evidence

- Added deterministic test-only MySQL barriers for receipt completion between the initial replay probe and state-dependent preflight, plus independent approve/reject and distinct commitment races.
- Added delayed post-file-read authorization revocation and current PO historical-proof access assertions on the verified disposable MySQL profile.
- Added Admin DOM/MSW evidence for uncertain approval and commitment retries with the original key/body/ETag, no commitment restaging, and deferred mutation/download fencing across principal/scope changes.
- Full isolated MySQL Laravel and Admin Web suites, changed PHP style/syntax, Admin lint/typecheck/format/build and architecture checks passed. One initial full-suite environment invocation without `CATALOG_PRIVATE_ROOT` failed and was corrected with a separate temporary root; see the test evidence for exact results.
- Submitted the finite PO scope READY_FOR_REVIEW. Architecture independent source review accepts bounded regression only; legacy debt and all operational gates remain open. No schema, business rule, route, grant or Stage 2 scope changed.

## 2026-12-10 — ARCH / PO bounded evidence closure update

- Replaced count-only PHP and Flutter architecture tolerances with exact reviewed non-regression evidence; added a route-handler effect-delegation assertion for the extracted PO workflow service.
- Added PO MySQL assertions for approval/commit receipt-completion rollback, same-key recovery, completed commit replay and malformed-query/changed-intent rejection.
- Added Admin Web multi-line draft edit and reject/resubmit/approve DOM coverage. Commit UI and selected revocation/concurrency races remain open as documented.
- Re-ran Flutter full tests/analyze and focused isolated MySQL/architecture/Admin suites. Full Laravel/Admin and unified final runner results are recorded separately; no schema or feature contract changed.


## 2026-12-10 — ARCH-BASELINE-01 / F07 PO finite corrections

- Extended Laravel controller discovery to parsed route identities plus conventions, and tested a routed non-conventional handler. PO submission now delegates to a cohesive command service; eight existing nontrivial handlers remain precisely tracked.
- Extracted PO submit effects to `PurchaseOrderSubmissionService` and canonical revision/source logic to `PurchaseOrderRevisionService`; corrected typed PO evidence reauthorization so parent-read/MFA checks occur before business-root locks and retained uploader-session scope for legacy distributor/quote proof.
- Added pure session-scope and approved canonical-byte-vector tests. Eight legacy nontrivial controller findings remain tracked; the exact checker baseline still detects new/worsened cases.
- Fixed Flutter architecture-test path normalization and removed an unused AST fixture helper. The final unified local architecture runner passed 13/13; Flutter passed 65 tests; current React suites passed 108 and 32 tests.
- PO MySQL replay/rollback/concurrency and delayed revocation evidence remain NOT RUN. Status is CHANGES_REQUIRED, not independent acceptance. No schema, route, grant, business policy, CI, deployment or Stage 2 scope changed; all operational gates remain open.

## 2026-12-09 — ARCH-BASELINE-01 local architecture verification

- Added local source architecture suites for Laravel, Admin Web, Customer Web and Flutter, including valid/invalid checker fixtures, workflow/runner self-tests and shared API error-envelope golden tests against actual producers/consumers.
- Added the scoped `python scripts/architecture/verify_architecture.py --scope ...` runner, fresh local result report, and generated rule-to-test matrix for 112 current `AGENTS.md`/rule/skill/workflow sources.
- Corrected conflicting generic mobile guidance for Cubit-only state, Flutter commands/no-format, generated mocks/serialization, project discovery and conditional provider workflows. Moved Admin Web's identity composition panel to the app root so the source graph respects existing layer boundaries.
- Local verification is recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#arch-baseline-01-implementation-2026-12-09). Status: READY_FOR_REVIEW, not independently accepted. Three existing Flutter view/widget composition deviations and full-app web formatting warnings remain open; no business feature, CI trigger, deployment or operational gate changed.

## 2026-12-09 — F07 Stage 1 PO implementation focused corrections

- Corrected S02 list sorting/projection metadata and the API registry's reference to the owner-accepted PO controlled source; the foundation validator now accepts this exact decision-backed overlay.
- Hardened PO approval/commit revision/hash and UTC time checks, strict decision reason/ID/body validation, PERM-06/07 source evaluation and class-A versus finance-MFA classification. Preserved same-PO/SKU typed source proof through reject/edit/resubmit, including removal and restoration without a second upload capability.
- Updated PO Admin Web evidence/retry/state handling and focused regression tests. No new operation ID, grant seed, business policy, supplier integration or production behavior was added.
- Local verification and residual NOT RUN cases are recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po-focused-implementation-corrections-2026-12-09). Status: READY_FOR_REVIEW; independent review remains pending. Operational gates remain open.

## 2026-12-09 — F07 Stage 1 bounded PO & Approvals implementation

- Recorded the owner's exact DR-F07-PO-001 approval for corrected controlled delta v2 at baseline `aaa2830f3a7071f1faa1f5e7baca85369d2d777d`.
- Added canonical PO/line/approval/revision/evidence-history migrations, F07-API-010..017, PO-only F14-016/017 reads and accepted PO evidence-type authorization overlays; no production grants or seeds.
- Added a capability-gated Admin Web PO journey and focused MySQL/API and UI regressions.
- Local evidence is recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po--approvals-bounded-implementation-2026-12-09). Status is READY_FOR_REVIEW, not independently accepted or F07 DONE. DEP-004/014/017/033 and all operational gates remain OPEN; F07-005 and later stages remain excluded.

## 2026-12-09 — F07 PO controlled delta review corrections v2

- Corrected the proposed immutable PO snapshot, unit/source checks, monotonic owner-authorship gate and typed proof history across draft line replacement.
- Added type-specific same-role permission/MFA rules, a PO-only F14-016/017 historical approval read overlay, and a separate post-bind PO proof-read rule; all remain unaccepted proposals.
- Recorded YELLOW review of `88cc078` and dispositions for PO-R01..R04. Documentation only; no schema, operation, grant, route, OpenAPI, UI or runtime behavior changed. READY_FOR_REVIEW pending independent review and explicit owner acceptance.

## 2026-12-09 — F07 Stage 1 PO & Approvals controlled delta proposal

- Added one focused proposal for D-F07-01/02/05, PO-specific typed evidence, exact F07-010..017 authority mapping, canonical submission hash vector, schema/migration order and S03 lock/test requirements.
- Recorded independent GREEN source review of the prior bounded distributor/evidence/quote scope separately from owner decisions and local execution. DR-F07-PROC-001 still excludes PO; no new owner decision was created.
- Documentation-only. No PO migration, route, permission, API registry/OpenAPI, application code or runtime test was added. PROPOSED / READY_FOR_REVIEW pending independent review and explicit controlled acceptance; operational gates remain open.

## 2026-12-09 — F07 Stage 1 final focused acceptance corrections

- Added the optional distributor-terms initial upload/bind/download journey using existing projected F07/F14 grants; no new route or permission.
- Corrected quote action ownership and uncertain evidence upload retry behavior across success, definitive errors, 5xx, cancellation, malformed successful responses, principal changes and native file-input reset.
- Added focused MySQL failure tests for scanner failure, corrupt/missing bytes and atomic rollback of evidence staging, distributor binding and quote consumption. Private storage read failures return a generic 503.
- Local verification: full Laravel 99 tests (98 passed, 1 Firebase skip, 2,495 assertions); Admin Web 101 tests; lint/typecheck/full format/build passed. See [evidence](TEST_EVIDENCE.md#f07-stage-01-final-focused-acceptance-corrections-2026-12-09).
- READY_FOR_REVIEW pending independent review. No self-acceptance, new policy, production grant, schema change, gate closure, PO/F06/later stage, CI or deployment.

## 2026-12-09 — F07 Stage 1 procurement evidence and quotations (synthetic)

- Recorded owner decision DR-F07-PROC-001 accepting corrected D-F14-PROC-01/02 and D-F07-03 for bounded synthetic implementation only.
- Added scoped F14-API-034..036 typed private evidence staging/metadata/content and F07-API-006..009 quote list/detail/append-only create/unknown comparison projection, plus canonical quote and staging schema.
- Added current PERM-05 + exact-operation + MFA enforcement and typed initial evidence binding; F14 catalog permissions remain isolated, F07-005 absent, and no production grants or seeds added.
- Added the scoped Admin Web quote journey with explicit unknown comparison state. No ranking, PO, supplier approval, cleanup/deletion or operational retention behavior was added.
- See [local test evidence](TEST_EVIDENCE.md#f07-stage-01-controlled-procurement-evidence-and-quotes-2026-12-09). Implementation is READY_FOR_REVIEW; DEP-017/033 and all operational gates remain OPEN.

## 2026-12-09 — focused procurement review corrections

- Persisted typed distributor evidence in the canonical FK and made an unchanged normalized evidence ID a PATCH no-op; rejected duplicate quote evidence IDs and retained independent destination-type checks.
- Added pre-storage authorized upload-replay lookup, UTC ISO-8601 timestamps, post-read stage/binding revalidation, strict upload query rejection, and removed quote-recording audit events from GET detail.
- Hardened Admin Web quote/upload intent fencing, uncertain 5xx retries, busy/file replacement prevention, and canonical detail/evidence actions. Added independent MySQL process tests for upload replay and competing stage consumption.
- Updated only the affected OpenAPI transport declarations and review evidence. No schema or route changes. No distributor-terms attachment journey was added; it remains an explicit UI coverage gap. READY_FOR_REVIEW for independent review only.

## 2026-12-08 — F07 Stage 1 bounded synthetic distributor foundation

- Added the synthetic-only canonical `distributors` table and F07-API-001..004 routes for permission-aware list/detail/create/fact edit; evidence-bearing mutations remain fail-closed.
- Added per-operation purchasing session projection and exact PERM-05 checks, scoped create idempotency, current principal/session/MFA authorization, ETags, and append-only audit events.
- Added a permission-aware AR/EN distributor panel; no quote, PO, cost or review workflow is exposed.
- Corrected prerequisite documentation for canonical POInput/server-generated PO number/EGP, S03 lock order and proposed typed pre-parent procurement-evidence lifecycle. D-F07-01/02/05 and D-F14-01 remain unaccepted proposals.
- Verification and limitations are in the dated F07 Stage 1 section of [TEST_EVIDENCE](TEST_EVIDENCE.md). All operational gates remain open.

## 2026-12-08 — UI-FOUNDATION-01 implementation

- Applied semantic teal/neutral tokens and responsive visual primitives to Customer Web and Super Admin, including existing authentication/account and permission-scoped identity/catalog/evidence journeys.
- Updated the existing Flutter light/dark palettes and Material form/button/card themes; styled active Firebase customer auth and identity settings views without changing Cubit, DI, route or provider architecture. Cairo remains the bundled font fallback.
- Added Web RTL/keyboard focus regression assertions and recorded implementation scope, design deviations, actual local check results and visual-check limitations. No new dependency, API, permission, backend behavior, feature or route was added.

## 2026-12-05 — FOUNDATION-01

- Extended the shared Laravel exception pipeline and regression coverage for S02/S03 transport errors and correlation.
- Added validated API transport, CSRF bootstrap, retry policy, and Arabic defaults to both independent React apps. Added missing npm locks and React Hooks checks.
- Prepared root Git tracking and linked project status, task, findings and evidence records for owner and reviewer handoffs. See [foundation findings and validation](FOUNDATION_SETUP_REPORT.md).

## FOUNDATION-03

- Corrected the Pagination response and added progressive OpenAPI registry checks.
- Added the two gated F14/F01 current-principal read contracts and compatible React response fixtures.
- Synchronized baseline CI evidence and recorded the branch protection and agent discovery findings.

## FOUNDATION-04 — Solo Git workflow

- Recorded the 2026-12-05 owner override for direct main commits, CI verification and independent SHA-based review.
- Recorded verified recovery and Flutter pre-integration evidence. The existing package name blocks dependency resolution and publication of the mobile candidate.

## 2026-12-06 — IDENTITY-01

- Recorded FOUNDATION-04 approval and the Local-first Testing override. Foundation workflow execution is available through manual dispatch with scope selection.
- Audited the two current-principal contracts and exercised synthetic response fixtures through both React clients and the Flutter user decoder.
- Consolidated four identity table definitions and recorded the independent findings and their required timing.


## IDENTITY-02 — synthetic admin authentication

- Registered approved F14 authentication and recovery contract additions
  while retaining historical S02 IDs and existing release gates.
- Added isolated MySQL identity schema and opt-in Laravel/Artisan flows for
  named admin provisioning, activation, credentials, MFA, recovery, sessions
  and identity audit. The Admin Web panel is separately opt-in.
- Added local route and MySQL evidence for activation, replay, session and
  recovery boundaries. Operational identity, customer authentication and
  deployment remain outside the delivery.
- Corrected Admin Web deadline callback invalidation and rotation receipt
  recovery for FA-29/30. Focused evidence preserves accepted FA-31–FA-35 scope;
  see the final correction record in [test evidence](TEST_EVIDENCE.md).
- Recorded owner acceptance of IDENTITY-02 for synthetic progression at
  `21a1934053d03c56137768438e458f92b0fd9515`. Completed the tracked FA-30
  full-expiry follow-up before reusing its Admin Web path: explicit
  reauthentication retains only the original receipt key and principal while
  stale one-time-code responses are discarded. The owner later accepted the
  independent review at that commit for synthetic scope; its new pending/busy
  follow-up remains tracked under FA-30.

## IDENTITY-03 — approved Firebase implementation (2026-12-06)

- Recorded owner acceptance of the synthetic FA-30 review at
  `78337067cc021e575c4b6ef0a4a21c6b3907207d` and added its new tracked
  pending/busy-on-invalidation regression requirement without opening a
  separate correction round.
- Recorded owner approval `DR-CUSTOMER-AUTH-001` for Firebase customer
  authentication and the controlled partial supersession of the earlier
  SMS-first proposal. Implemented the Laravel/MySQL identity boundary, Customer
  Web Firebase and cookie-session flow, FlutterFire email/password and Google
  flow, API/schema contract deltas, synthetic tests, and focused FA-30 UI fix.
  Local verification and known gaps are recorded in TEST_EVIDENCE.md. Firebase
  project activation, privacy/legal, provider integration and deployment remain
  gated; this entry does not claim independent acceptance.
## 2026-12-06 — F13 communications provider decision

- Recorded DR-F13-COMMS-001 and scheduled Gmail API operational email and optional mobile FCM within existing F13/F11 sequence; no new feature scope. DEP-026 provider direction selected, remaining gates open. Documentation only; no implementation, configuration, tests, CI or deployment. Preserve approved Firebase IDENTITY-03 and its assigned controlled reconciliation.

## 2026-12-06 — IDENTITY-03 consolidated corrections

- Corrected customer CSRF bootstrap transport and bound-session recovery,
  absolute seven-day browser cookie expiry, stale-email synchronization
  invalidation, shared local authorization checks and PATCH preconditions.
- Preserved original registration replay status and same-intent idempotency
  keys in Web and Flutter; added an actual two-process isolated MySQL race.
- Added request epoch and UID guards to customer Web/Flutter async identity
  flows, with deterministic stale Web logout/`/me` and Flutter Cubit success/
  failure regressions. Expanded actual MySQL races across idempotency, UID,
  profile, canonical email, shared mobile, rollback and opaque UID comparison.
- Verified simultaneous synthetic customer Firebase and Admin password/TOTP
  sessions, crossed-request denial and independent logout in both directions.
- Kept FlutterFire native/device journeys and deeper repository cache/epoch and
  app-restart regressions open; recorded precise evidence and limitations.
- Retained IDENTITY-03 IN_PROGRESS and all operational gates. No F13
  implementation, CI dispatch, real provider activation or deployment.

## 2026-12-07 — IDENTITY-03 final synthetic corrections

- Pinned immutable customer UID/session epochs through Flutter API dispatch,
  token refresh and eligible retries; serialized local customer projection
  saves/clears and protected restore on current `/me`.
- Serialized Customer Web cookie-setting and logout operations and suppressed
  queued stale-identity requests. Added safe bound-CSRF bootstrap recovery for
  logout when the browser CSRF cookie is missing.
- Revalidated the current Web session/CSRF binding after acquiring the business
  transaction lock and rejected malformed, non-object, duplicate-key and
  query-ambiguous customer JSON input.
- Added deterministic Flutter, Web and actual MySQL regression tests; all
  current app suites and documented local checks are in
  [TEST_EVIDENCE](TEST_EVIDENCE.md#identity-03--final-synthetic-corrections-2026-12-07).
- Registered Web and Android client app records in the owner-provided Firebase
  project without enabling Auth providers, live registration, OAuth, email, or
  production configuration. F13 documentation was preserved and operational
  gates remain open.

## 2026-12-07 — IDENTITY-03 final contract correction

- Corrected Customer Web `exchangeIdentity()` to send an explicit empty JSON
  object for operations without an operation-specific body. Explicit profile
  registration data and Firebase identity/CSRF/idempotency headers are retained.
- Added MSW tests at the actual HTTP transport boundary for F01-API-002 session
  exchange, F01-API-017 identity synchronization, and registration payload
  preservation; added backend coverage that confirms missing bodies remain
  invalid while `{}` remains accepted for the documented empty-object contract.
- Firebase Web and Android app registrations remain configuration preparation
  only. No provider, OAuth, domain, billing, email, or production authentication
  service was enabled. All operational gates remain open.

## 2026-12-07 — IDENTITY-03 Customer Web acceptance

- Added an integrated React journey test using the actual Customer Web App,
  AppProviders, and shared Axios client with MSW at HTTP boundaries. Only
  Firebase SDK identity operations are synthetic.
- Verified signed-out restoration, verified Firebase login, CSRF bootstrap,
  empty JSON session exchange, canonical `/me` resolution and matching customer
  rendering; verified a rejected session exchange never reveals private
  customer data.
- Test-only Firebase client settings remain synthetic and app scoped. No live
  Firebase, provider configuration, browser automation, CI or deployment.


## 2026-12-07 — IDENTITY-03 synthetic acceptance and F02 design preparation

- Owner accepted the final reviewed IDENTITY-03 baseline `c1c3a4e5fdd60f4ffce2865665c579571a68eec2` for synthetic progression; independent source review and local test evidence are distinct. All operational gates remain OPEN; no CI or deployment.
- Started F02-DRAFT-01 design under S05-D24. Added proposed draft catalog design and explicit draft grant decision; no F02 code, role changes, publishing, or implementation approval. F13 unchanged.


## 2026-12-07 — F02 draft authority and integrated design

- Recorded approved DR-F02-DRAFT-001 owner-only draft permissions, partial DG-01 decision. No new live grants or publication authorization.
- Completed proposed Stage A and conditional Stage B engineering design, exact affected contracts, storage and transaction controls, UI capability projection and acceptance matrix. Proposed private preview route is not registered. No implementation, CI or runtime tests. All operational gates open.


## 2026-12-07 — F02 draft design approval

- Recorded DR-F02-DRAFT-002 and approved the integrated F02-DRAFT-01 design for scoped synthetic coding, Stage A and conditional Stage B. Private preview technical contract accepted, not registered or implemented yet.
- Added one implementation prompt and aligned task/roadmap/status/permission records. No application code, tests, CI, production grants or deployment in this authorization commit. All operational gates remain OPEN.

## 2026-12-07 — F02-DRAFT-01 synthetic implementation

- Implemented Stage A draft category and SKU management, explicit owner-scoped grants and session capability projection, MySQL persistence/idempotency, synthetic Admin Web access and controlled API contracts. All catalog records remain non-published with unset price.
- Registered F02-API-026 contract-only under DR-F02-DRAFT-002. Stage B runtime operations remain disabled pending their approved checklist, evidence/media, private storage/scanner and buyer-class prerequisites.
- Recorded test results and known acceptance gaps in `TEST_EVIDENCE.md`. No CI, deployment, public catalog, production Firebase, or operational gate closure.

## 2026-12-07 — F02-DRAFT-01 review-correction continuation

- Corrected authorization to use current locking reads at the user/session/grant and catalog-row transaction boundary; fixed unsigned ID projection and public SKU `Location` handling, strict patch semantics and canonical CSRF/state errors.
- Improved the Admin Web draft catalog with scoped TanStack Query, paged search/sort, typed Zod payload/response validation, explicit detail-read checks, and stable in-memory create intents.
- Corrected the test worker to honor the disposable MySQL port. Local full backend and Admin Web suites now pass as recorded in TEST_EVIDENCE.
- Independent acceptance remains CHANGES_REQUIRED: CAT-A01..04 race barriers, complete auth/replay and unknown-outcome UI journeys remain incomplete. Stage B 015 and 022/023 remain policy-blocked; media/evidence operations remain deferred synthetic implementation. All operational gates stay OPEN.

## 2026-12-07 — F02-DRAFT-01 focused final acceptance continuation

- Corrected empty optional search serialization, category/SKU filters and selectors, typed public identifiers, frozen create-intent recovery, authorization-context fencing, refresh-after-commit handling and explicit 412 reload/reapply behavior in the existing Admin Web flow.
- Added actual MSW/shared-transport assertions and independent MySQL 8.4 process/barrier tests for opposing category moves, duplicate SKU codes, idempotent create/replay and conflict, stale PATCH and lock-time grant/session revocation. Rehearsed upgrade from a populated accepted identity schema.
- Recorded exact CAT-A01..04 evidence and residual gaps. Local checks do not equal independent review; Stage A remains CHANGES_REQUIRED, Stage B is separately deferred/blocked per approved prerequisites, and operational gates remain open.

## 2026-12-07 — F02-DRAFT-01 bounded Stage A closure

- Corrected exact in-memory create intent ownership and logout/principal fencing; added actual IdentityPanel/MSW delayed-result recovery coverage.
- Reset only the invalidated busy operation and protected editor projections; revalidate list/detail authorization failures without loops; retain selected category IDs beyond current selector pages and send dirty-only updates after explicit conflict reload.
- Added representative MySQL schema/request/validator/rollback/session-denial tests. Final local evidence: 74 Laravel tests (73 passed/1 Firebase emulator skip) and 57 Admin Web tests; lint/format/typecheck/build and contract/docs checks passed.
- Set F02-DRAFT-01 to READY_FOR_REVIEW — SYNTHETIC pending independent review and owner acceptance. Stage B remains separately open; no operational gates changed.

## 2026-12-07 — F02-DRAFT-01 R13–R15 bounded final correction

- Preserved normalized category/SKU dirty fields and controlled selections over explicit 412 reload/reapply, including latest untouched server values and fresh ETags; prevented empty PATCH writes.
- Fenced in-flight catalog effects immediately on 401/403/MFA read denials and constrained revalidation to one safe read retry. Aligned catalog audit events with approved create/update names and strengthened MySQL constraint tests to assert exact failure classes and per-case no-effect row counts.
- Local verification: full backend 75 tests (74 passed, 1 Firebase emulator skip, 1303 assertions); Admin Web 61 tests passed; lint, format, typecheck, build, Pint, PHP syntax, Composer, OpenAPI and foundation checks passed. Stage A returns READY_FOR_REVIEW — SYNTHETIC pending independent review; no operational gates changed.

## F02-DRAFT-01 — Stage A owner acceptance and Stage B authorization (2026-12-07)

[DR-F02-DRAFT-003](../governance/approvals/OWNER_DECISIONS_2026-12-07_CATALOG_STAGE_A_ACCEPTANCE.md) accepts Stage A at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad` after independent source review and owner acceptance. CAT-A01..04 and R13–R15 accepted for exercised synthetic scope. Local 74 Laravel passed/1 skip, 1303 assertions, 61 Admin Web passed; independent execution, CI, browser/device and operational evidence NOT RUN. No F02 DONE or gate closure. Continue only [Stage B private evidence/media](F02_STAGE_B_IMPLEMENTATION_PROMPT.md): F02-API-018/020/021/026 and catalog-scoped F14-API-022..024; 015 and 022/023 remain policy-blocked. Apply DR-UI-FOUNDATION-001 within feature scope. No successor feature or live services. Historical dispositions superseded only to this extent.


## F02-DRAFT-01 — Stage B private evidence and media (2026-12-07)

- Added synthetic-only catalog evidence tables, explicit owner grants, scoped F14 evidence upload/read/download, pending SKU attachment, private media upload/unlink and the already registered F02 preview operation. Historical source contracts remain intact; controlled overlay rows are in the effective index.
- Added private local storage, bounded image decode/re-encode and metadata stripping, a fail-closed scanner interface with testing-only fixtures, per-key orphan cleanup locks, and an AR/EN Admin Web evidence panel on shared transport. No public URL, generic evidence access, approval, or unsafe physical deletion is exposed.
- Local evidence: 4 focused MySQL tests/151 assertions; full Laravel 79 tests (78 passed/1 Firebase emulator skip/1,454 assertions); Admin Web 62 passed; quality/OpenAPI/foundation checks passed. Exact limits and per-operation disposition are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--stage-b-private-catalog-evidence-and-media-2026-12-07). Independent review pending; operational gates remain OPEN.

## 2026-12-07 — F02-DRAFT-01 Stage B R16–R20 bounded correction

- Bound private catalog objects to the configured synthetic profile/database root, made owner-preview storage stable across SHA snapshots, and added verified non-destructive import of owned legacy object keys. Recovery and reference-checked cleanup use the single storage service.
- Preserved original evidence bytes and verified persisted digest/size at download; bounded encoded media output, validated PDF structure envelope, enforced the existing OpenAPI 20-item child projection bound, and batched list child projections.
- Added authorized upload-receipt precheck before repeat scanning/staging; froze attach/unlink/upload request identity and validator; fenced preview/download and parent-refresh callbacks; preserved dirty editor fields after aggregate refresh.
- Local results: full Laravel 80 tests (79 passed, 1 Firebase emulator skip, 1,480 assertions), focused evidence 5 tests/177 assertions, Admin Web 62 passed and targeted catalog 20 passed. `dental_test` cannot create a new database (MySQL 1044), so separate B clean-install/populated upgrade and B process-race tests remain NOT RUN. Admin whole-repo Prettier check still flags unchanged shared client and IdentityPanel files.
- Stage B disposition is CHANGES_REQUIRED pending finite CAT-B01 completion and independent review. Stage A acceptance remains intact. No operation gate changed; CAT-B02 remains NOT RUN, 015 and 022/023 remain policy-blocked, and no successor feature started.

## 2026-12-08 — F02-DRAFT-01 Stage B final bounded acceptance continuation

- Provisioned and verified isolated disposable MySQL 8.4.13 services on loopback ports 3311/3313. Clean Stage B migration and populated accepted Stage A→B upgrade both pass; no CREATE DATABASE privilege was granted and reserved 3308/3309/3310 services were untouched.
- Added actual HTTP/MySQL denial assertions for all seven Stage B routes (anonymous and missing exact grant), and file boundary/integrity cases for exact 10 MiB evidence, rejected oversize/dimensions, original download digest/length, JPEG stripping, scanner failure and rollback.
- Added Admin Web/MSW coverage for media intent retention through grant reduction, immutable If-Match/key retry, unknown unlink retry, delayed preview/download fencing, synchronous denial blocking/revalidation and edits during parent refresh. Full local results: Laravel 85 passed/1 Firebase emulator skip (1,868 assertions), Admin Web 67 passed; quality and schema/doc validators passed with existing warnings recorded.
- Stage B remains CHANGES_REQUIRED: named staff/customer-bearer wrong-audience denials across all routes and pending `/me`/pagehide/logout during a B write are NOT RUN. Five independent B process-race scenarios and anonymous/revoked-session/missing-grant route denials pass locally. Stage A remains accepted; CAT-B02 NOT RUN; 015 and 022/023 remain policy-blocked; all operational gates OPEN. No F02 DONE or successor slice.

## 2026-12-08 — F02-DRAFT-01 remaining Stage B synthetic acceptance

- Added real MySQL HTTP-kernel denial coverage across the seven catalog evidence/media operations for an authenticated staff principal with exact catalog role grants but no named-owner marker, and for a valid customer bearer authenticated through the customer boundary. Both audiences are denied without protected reads or writes.
- Added actual IdentityPanel/provider/shared Axios/MSW coverage for a pending media upload during denied-read `/me` revalidation, visibility invalidation, and logout followed by a different-principal login. Old completions cannot show success or refetch protected SKU state.
- Added a valid exactly-5-MiB decodable PNG media upload and malformed recognizable PNG/JPEG decode failures with no rejected side effects. Isolated the child-process scanner fixture behind the explicit disposable test profile; production/default scanner behavior is unchanged.
- Corrected concurrency-test winner/audit assertions to reflect the actual 201 attachment response and parent-only SKU audit. Fixed Admin Web capability-schema parsing for the exact Stage B operation IDs already emitted by the backend; no API endpoint, grant or policy was added.
- Final local evidence: 86 Laravel tests (85 passed, one Firebase emulator skip, 1,966 assertions), 70 Admin Web tests, and affected lint/format/type/build, PHP/Pint/Composer and OpenAPI/docs checks. See [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--remaining-stage-b-acceptance-2026-12-08). Stage B is submitted READY_FOR_REVIEW — SYNTHETIC pending independent review and owner acceptance; all operational gates remain open.

## F02 Stage B acceptance and UI foundation authorization (2026-12-08)

[DR-F02-DRAFT-004 and DR-UI-FOUNDATION-002](../governance/approvals/OWNER_DECISIONS_2026-12-08_STAGE_B_AND_UI_IMPLEMENTATION.md) record owner acceptance after independent source/diff review of `e738270a2175602dd88a3df70d0182a2d6d1c608`. Stage A/B accepted for finite synthetic progression; CAT-B01 local evidence 85 Laravel passed/1 skip, 1,966 assertions and 70 Admin Web passed. Independent test execution and full Windows launcher NOT RUN; existing warnings recorded. CAT-B02 NOT RUN; 015 and F02-022/023 policy BLOCKED. No F02 DONE or operational gate closure. The next authorized slice is [UI-FOUNDATION-01](UI_FOUNDATION_01_IMPLEMENTATION_PROMPT.md), inserted at sequence 3a, limited to existing implemented client journeys and shared visual foundation. No F07/F06, live service, CI or deployment authorized. Earlier historical task states superseded only to this extent.

## 2026-12-08 — UI-FOUNDATION-01 focused review corrections

- Replaced the nonfunctional admin catalog navigation placeholder with a workspace anchor and a catalog anchor shown only for an active, MFA-verified session with projected catalog read operations. Added anonymous/denied/authorized navigation regressions.
- Strengthened semantic web control boundaries and Flutter input/outlined-button borders; retained subtle decorative dividers and 48px/48dp minimum control sizing. Customer Web auth/account source scan found no confirmed mojibake, so no copy or authentication behavior changed.
- Corrected the implementation record and task/status/review/evidence/roadmap handoff; removed the duplicate UI handoff paragraph and recorded each proposed review finding disposition.
- Final local React suites and Flutter tests/analyzer pass. Flutter debug APK build exits 1 on a Kotlin incremental-cache path-root failure spanning the C: Pub cache and D: project. Existing Dec 6 APK is stale and excluded. Rendered UIF-02 browser/emulator evidence remains NOT RUN under the project no-browser-journey instruction. Independent review and owner acceptance remain pending; policy and operational gates remain open.

## Reviewed owner Figma export — 2026-12-08

The four complete owner-supplied declaration exports are retained in the [local design reference](../design/figma-export-2026-12-08/README.md), with independently matched source Git blob hashes, 190 indexed AR/EN screen/state wrappers, variant details and explicit FIG-R01..07 conflict guardrails. UI-FOUNDATION-01 prompt now directs the agent to the actual source ranges. This is documentation/reference only, not visual runtime testing, a Figma edit, new business approval or a change to accepted scope. UI-FOUNDATION-01 remains TODO; all policy/operational gates unchanged.


## UI-FOUNDATION-01 — owner acceptance and next design (2026-12-08)

[DR-UI-FOUNDATION-003](../governance/approvals/OWNER_DECISIONS_2026-12-08_UI_ACCEPTANCE.md) accepts the bounded synthetic UI implementation at `781906abb2b17f7c11a141709efdfebcc6364e2a` after independent source/diff review and explicit owner approval. Task APPROVED, not DONE. Local tests: 31 Customer Web, 71 Admin Web, 59 Flutter; independent execution/CI NOT RUN. Android debug APK FAIL, rendered UIF-02 NOT RUN, catalog anchor predicate and Flutter outlined-button contrast tracked for affected reuse, full Customer Web formatting follow-up retained. No operational gate closes. CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Sequence 4 F07/F06 integrated design only is authorized; no application implementation until separate approval. Earlier pending states are historical and superseded only within this scope.

## F07/F06 integrated purchasing and inventory design (2026-12-08)

Added one proposed, implementation-ready integrated design covering source traceability, current backend/UI inventory, proposed F07/F06 operation contracts and grants, MySQL schema and migration plan, state/stock invariants, concurrency locks, admin UX, dependency gates and executable future acceptance cases. No application code or runtime tests were changed/run. The design is READY_FOR_REVIEW only; implementation remains unauthorized pending independent review and explicit owner approval. Exact documentation validation results are recorded in TEST_EVIDENCE.


## F07/F06 — bounded design acceptance and Stage 1 authorization (2026-12-08)

[DR-F07-F06-001/002](../governance/approvals/OWNER_DECISIONS_2026-12-08_F07_F06_STAGE_1.md) records owner approval (“go”) following independent design review of `761d2d761d72587324718aa440d43964c6adf1f5`. Integrated design APPROVED within bounded engineering scope, not blanket delta approval or DONE. Stage 1 synthetic procurement (F07-API-001..017) authorized subject to prerequisite review/acceptance; D-F07-01/02/03/05, D-F14-01 and exact grant mappings remain controlled proposals until accepted. F07-005 remains default-deny pending review grant authority; track nonfinancial receipt PO reference/ETag, overlapping holds, and shared QC/return FK dependencies before their affected stages. No Stage 2/3/4 implementation, real commitment, policy closure, CI or deployment. All operational gates OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Application/MySQL/build/runtime/CI evidence NOT RUN. Earlier design-only pending states are historical, superseded only within this authorization.

## 2026-12-08 — F07 Stage 1 prerequisite proposal

- Added a finite prerequisite package for synthetic F07-API-001..017: canonical S01 tables, immutable PO revisions and commitment proof, shared typed approval evidence, exact contract/flag/grant mapping, private procurement evidence allowlist, and lock graph.
- Submission is READY_FOR_REVIEW — PREREQUISITES ONLY. No application source, migration, route, OpenAPI contract, grant seed or runtime behavior changed. No F07 operation is exposed until affected deltas are independently reviewed and explicitly accepted.
- F07-005 remains default-deny. F06/later stages, operational gates, CAT-B02 and F02 policy blocks are unchanged.


## 2026-12-08 — F07 Stage 1 distributor focused corrections

- Corrected F07-API-001..004 list validation/order/pagination contract, exact PERM-05 plus operation grants, Admin Web permission-specific list/detail/create/edit journeys, and stale-session/grant/mutation fencing with safe create retry behavior. Non-null procurement evidence remains fail-closed; F07-005 is absent.
- Added MySQL-backed constraint assertions, current-grant and replay regressions, independent connection/process races, populated identity/F02 migration rehearsal, and progressive OpenAPI coverage for only the four implemented operations.
- R01..R05 are resolved locally and submitted READY_FOR_REVIEW for independent recheck. Local suite evidence and limits are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-01-distributor-focused-correction-2026-12-08). No later F07/F06 operation, policy delta, operational gate, provider, CI or deployment is approved or closed.


## 2026-12-08 — F07 Stage 1 continuation and quote/evidence prerequisites

- Distinguished redacted create-replay receipts from canonical distributor representations using a receipt-specific ETag; Admin Web shows an acknowledgement and fetches canonical detail only under its exact grant. Uncertain PATCH/5xx paths require fresh authorized state and explicit user review; failed reconciliation keeps saving disabled and same-session create intent/key is preserved.
- Recorded independent GREEN disposition for the prior F07-API-001..004 synthetic scope separately from local execution and owner acceptance. Historical prerequisite-only MySQL NOT RUN evidence remains intact and is superseded only by the later local MySQL section.
- Added a finite controlled proposal for F14-API-034..036 and D-F07-03, withdrawing noncanonical F14-PROC operation labels. No quote/evidence routes, migrations, grants, registry entries, PO behavior, F06 work or operational gates changed.
- See [continuation evidence](TEST_EVIDENCE.md#f07-stage-01-distributor-acceptance-and-procurement-evidence-quote-prerequisites-2026-12-08); deltas remain unavailable pending independent review and exact controlled acceptance.


## 2026-12-08 — F07 quote/evidence controlled proposal correction

- Corrected the proposed evidence operation classes, permission/read-scope predicates, canonical pagination response, replay DTO variants, and HTTP authorization distinctions.
- Removed a cleanup worker/claim schema because current private storage refuses deletion while evidence metadata references a blob; expiry denies access and retains the object pending DEP-017. Added the F07-004 bound-evidence replacement restriction.
- Removed the unsupported approved-distributor quote-recording guard. Made F07-009 comparison status deterministic until DEP-033 criteria exist and removed raw pack-text mismatch as proof.
- Documentation only. No operation registry, OpenAPI, route, grant, schema or application behavior changed. Explicit controlled owner acceptance remains required.

## 2026-12-09 — ARCH-BASELINE-01 consolidated verification guidance

Added testing and architecture verification standard, source inventory and implementation brief, with links and support-task status/evidence. Documentation-only; no executable test or workflow trigger changed. Preserve prior architecture gate, PO correction obligations and all operational exclusions.

## 2026-12-09 — ARCH-BASELINE-01 focused enforcement and PO replay correction

- Added AST/name-resolved Laravel boundaries, TypeScript resolved import/transport checks, Flutter convention enforcement, structural workflow validation, hardened all-scope result runner and adversarial checker/meta fixtures.
- Corrected three existing Flutter View/Widget compositions through Sections; completed Customer Web full-suite execution and full web format checks; generated stable rule-level traceability for 112 current instruction sources.
- Corrected PO completed-replay request decoding and added independent MySQL approve/commit same-key replay coverage. PO tests and populated-upgrade preservation are tracked separately from architecture evidence.
- Local final all-scope verification passed 13/13; all affected app suites/checks and docs validators are recorded in TEST_EVIDENCE. READY_FOR_REVIEW only; no independent acceptance, CI, browser run, deployment, Stage 2 or operational gate closure.
## 2026-12-10 — bounded F07 Stage 1 owner acceptance and F06 Stage 2 design handoff

- Recorded the owner's bounded acceptance of synthetic F07 Stage 1 and ARCH-BASELINE-01 at reviewed SHA `48370e80dc516cd762ecc1f80456b9cae7142987`; F07-005 remains absent/default-deny and operational gates remain open.
- Added F06 Stage 2 Receiving & QC prerequisite design for F06-API-001..009: proposed nonfinancial PO lookup/ETag, exact permission boundaries, typed evidence, receipt/QC ledger and locks, overlapping hold reasons, and deferred return-line FK.
- Updated task, status, review, roadmap and test-evidence records. Documentation-only; no runtime, schema, route, operation registry/OpenAPI activation, seed, UI, CI or deployment changes. Stage 2 remains `READY_FOR_REVIEW / PROPOSED`; independent review and explicit owner authorization required before implementation.

## 2026-12-10 — F06 Stage 2 focused prerequisite design correction

- Corrected the prerequisite design after YELLOW / DESIGN CHANGES_REQUIRED review of `9f89e2ad524284e51cc3cecfed60b29a3cbea1c1`; retained the six controlled delta IDs and made approval boundaries explicit.
- Updated project status, roadmap, task register, review findings and test evidence. Proposed F06-API-023 avoids both the active registry and unapproved F06-API-021/022 integrated-design proposals; it is not registered. F06 Stage 2 remains READY_FOR_REVIEW / PROPOSED. No runtime, migration, grant, route, registry/OpenAPI activation, UI, CI or deployment work was done.

## 2026-12-10 — bounded synthetic F06 Stage 2 implementation

- Recorded the explicit bounded owner authorization at reviewed design commit `92d574a028b6426449d8c966d245e5b0e841b68d` and preserved all six controlled delta IDs.
- Implemented canonical receiving tables, typed evidence extensions, immutable arrival/QC/hold ledgers, safe read projections, cumulative receipt/QC commands, systemic consignment protection, source-linked lot holds and corresponding Super Admin UI.
- Updated operation registry, OpenAPI, F06 prerequisite contracts, requirements traceability, task/status/review and test evidence. Local checks are reported in TEST_EVIDENCE; final independent implementation review is pending.
- F06-003/009 and live release/reinspection remain fail-closed. No Stage 3, unrelated application, Flutter, CI, browser testing, deployment or operational gate closure.

## 2026-12-11 — F06 Stage 2 finite runtime closure

- Corrected exact receipt/QC completed replay across staged-proof consumption races and added independent MySQL competing-QC, in-I/O authorization revocation, F14-036 parent-scope, and deferred F06-008 no-effect coverage.
- Added targeted ReceivingPanel evidence for exact retry intent/ETag, optional-proof QC, 412 re-evaluation and delayed read-grant loss. Recorded the owner decision deferring F06-008 success pending approved distinct source and eligibility semantics.
- Local verification: Laravel 139 passed/1 Firebase emulator skip/3,625 assertions; focused F06 14/587; Admin Web 119/11 files; ReceivingPanel 5 focused; contract architecture 7/7; PHP Pint, Admin lint/typecheck/format/build and docs/OpenAPI checks passed. Migration preservation/rollback evidence is carried forward because schema did not change.
- READY_FOR_REVIEW only. Actual multipart retry transport and the complete late Admin upload/mutation principal/session matrix remain unverified. No Stage 3, CI, browser, deployment, or operational gate closure.

## 2026-12-11 — F06 Stage 2 bounded acceptance and Stage 3 design-only authorization

- Recorded the owner's verbatim bounded synthetic Stage 2 acceptance at `8ed8c99d6a4d21685b6ac8943198dcb59082b1ed` and Stage 3 prerequisite-design-only instruction, with actual approval date 2026-12-11.
- Recorded bounded independent source-review GREEN separately from agent-reported local test execution and preserved the multipart, multi-line HTTP retry, and delayed upload/mutation/session/principal residuals.
- Added the proposed Stage 3 prerequisite package, source traceability, exact operation/permission/evidence/lock proposals, and count/recount/adjustment/hold acceptance matrix. All new deltas and F06-021/022 remain unapproved, unregistered and inactive.
- Updated status, task register, review findings, roadmap, evidence, authority, feature and cross-layer traceability. No application/runtime/migration/grant/route/registry/OpenAPI/UI changes. F06-008 remains deferred; no Stage 3 build or Stage 4 authority.

## 2026-12-11 — Stage 3 design closure and permanent quality gate

- Integrated the mandatory first-pass quality and delivery gate in the global workflow and linked to it from root `AGENTS.md`, avoiding duplicate detailed instructions.
- Closed COUNT-R01..04 in the proposed Stage 3 package: narrow count-only lot discovery and role fencing; zero-delta operation result without a fake resource; immutable adjustment snapshot/approval binding and staleness; per-event recount evidence/history, hold identifier and ETag rules.
- Added the proposed F06-API-024 and exact proposed delta/acceptance traceability. No active registry, OpenAPI, route, grant, schema or runtime behavior changed.
- Corrected and rechecked two findings from internal read-only adversarial review. Documentation, OpenAPI coverage, foundation and whitespace checks passed. Architecture meta passed on the original baseline, then failed before executing checks after main fast-forward due to upstream CI workflow conflicts with ARCH-WF-002/003; see TEST_EVIDENCE. No application/MySQL suite was run.
- Submission remains READY_FOR_REVIEW / PROPOSED. F06-008 remains deferred, F06-003 denied, F06-009 absent/default-deny, DEP-014 and operational gates open; no Stage 3 implementation or Stage 4 authority.


## 2026-12-12 — F06 Stage 3 branch selection and workflow port

- Preserved the 2026-12-11 bounded implementation authorization and recorded the 2026-12-12 owner direction selecting PR #3; added an evidence crosswalk that distinguishes source-reported checks from independent acceptance.
- Reconciled repository guidance with the owner-directed one-branch-per-phase, pull-request and review-before-merge workflow. Kept 2026-12-11 affected-area CI authorization and manual-only Foundation verification.
- Split Admin and Customer Web CI and added architecture/documentation meta validation while retaining the backend MySQL integration and contract jobs. The alternate count-hold Stage 3 implementation and its tests were not transferred.
