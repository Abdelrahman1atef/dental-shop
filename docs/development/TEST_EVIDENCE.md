# Test evidence

## F06 Stage 3 implementation — 2026-12-12 (review branch, not merged)

Branch `feat/f06-stage3-count-adjustment`, PR #3. Every result below is CI or local execution on that branch; nothing is merged to main and no operational gate moves.

| Evidence category | Result and limits |
|---|---|
| CI Backend (GitHub Actions) | `Laravel (PHP 8.3)` and `Laravel (MySQL 8.4 integration)` pass on the commits up to `59dc6f3`. The MySQL job applies the Stage 3 migration and runs `--filter 'MySqlFoundationTest|F06Count'`. |
| MySQL integration coverage | `backend/tests/Feature/F06CountMySqlTest.php`: create and idempotent replay, duplicate and malformed observations, missing precondition and grant, recount against a stale ETag and a moved balance, submit freshness, adjustment derivation and single posted movement, a ledger that moved after the request, a positive released correction staying policy-blocked, the dispute raise/resolve path, and the `Group('smoke')` lifecycle test. |
| Unit coverage | `backend/tests/Unit/F06CountProjectionTest.php`: canonical count and adjustment representations, key order, UTC timestamps, string delta, both ETag shapes. No database. |
| Admin Web | `countsApi` and `CountsPanel` with grant-gated controls; `src/features/counts/CountsPanel.test.tsx` (3 cases). `tsc --noEmit`, `eslint` and `prettier --check src` pass locally. |
| Architecture | `python scripts/architecture/verify_architecture.py --scope meta` passes on the branch after the two-gate reconciliation. |
| Known local failures, not from this work | `src/features/catalog/DraftCatalog.test.tsx` (2) and `src/features/purchasing/DistributorPanel.test.tsx` (1) fail on a clean checkout of the branch with the Stage 3 work stashed. They are carried as pre-existing and are not caused by this slice. |
| Preview provisioning | `identity:bootstrap-preview-staff` and its `--check` mode are covered by a MySQL test that provisions both staff accounts, asserts their grants, and asserts a rerun neither duplicates nor resets them. The admin session projection is covered by the existing purchasing-projection assertions plus the new `count_access` block. |
| Not covered | No rendered browser evidence for the count journey; the Admin Web count panel has no end-to-end browser run; evidence upload on dispute resolution is not built (D-F06-COUNT-EVIDENCE-01); the Windows launcher and its PowerShell were reviewed by reading only, not executed on Windows. |

## F06 Stage 2 acceptance and Stage 3 prerequisite design — 2026-12-11

**Owner acceptance:** received 2026-12-11 and recorded verbatim in [OWNER_DECISIONS_2026-12-11_F06_STAGE_2_ACCEPTANCE_STAGE_3_DESIGN](../governance/approvals/OWNER_DECISIONS_2026-12-11_F06_STAGE_2_ACCEPTANCE_STAGE_3_DESIGN.md). Accepted implementation SHA: `8ed8c99d6a4d21685b6ac8943198dcb59082b1ed`. The acceptance is bounded synthetic Stage 2 only. The same instruction authorizes Stage 3 prerequisite design only; it does not authorize implementation or close any operational gate.

**Independent source review:** GREEN for the bounded source scope at the accepted SHA. Inspected receive/QC preflight evidence failure fallback and completed-replay re-probe; completed-only replay preserves saved logical status/body/ETag/Location after fresh current authorization. Reviewed the deterministic post-empty-probe independent worker barriers and assertions for receive and QC, plus changed-intent/current-authorization behavior. Inspected distinct reject/block QC competition (single winner, losing proof remains staged), typed current same-role parent content and post-private-I/O grant revocation, deferred F06-008 projection/409/no-effect behavior, and ReceivingPanel immutable retry/source fencing. Relevant source anchors: `backend/app/Inventory/ReceivingCommandService.php`; `backend/tests/Feature/ProcurementQuotesMySqlTest.php::test_f06_receipt_same_key_race_replays_after_proof_consumption`, `::test_f06_qc_same_key_race_replays_after_proof_consumption`, `::test_f06_competing_distinct_qc_commands_with_same_etag_consume_only_winner_proof`, typed evidence/revocation and F06-008 tests; `admin-web/src/features/receiving/ReceivingPanel.test.tsx`. This is bounded source review, not an independent test run, full F06 acceptance or operational review.

| Evidence category | Result and limits |
|---|---|
| Previous-session local runtime report (not rerun here) | Agent-reported disposable MySQL 8.4.13 Laravel 140 total / 139 passed / 1 Firebase emulator skip / 3,625 assertions; focused F06 14/587; Admin Web 119 across 11 files; ReceivingPanel 5; Laravel Architecture 11/32; contracts runner 7/7; OpenAPI coverage 23; affected PHP Pint; Admin lint/typecheck/format/build; docs/foundation validators. This remains local execution, distinct from independent review and independent execution. |
| Owner-accepted residuals | Actual multipart upload transport is stubbed; actual multi-line HTTP receiving submission is not demonstrated by the focused retry case; remaining late upload/mutation/session/principal change matrix is not demonstrated. Carry forward as required targeted reuse/integrated-acceptance tests; NOT PASS. Existing build warnings and architecture debt ceilings remain. |
| Migration evidence | Stage 2 schema did not change in the acceptance correction, so the previously recorded disposable MySQL clean-install, populated preservation/fingerprints, constraints, empty rollback/reapply and populated destructive rollback refusal are carried forward. No Stage 3 migration exists or was run in this design task. |
| This documentation task | Documentation-only; no Laravel/Admin application suites, MySQL runtime, browser, CI, production or owner database run. |
| Documentation validation — `python docs/audit/validate_docs.py` | PASS, exit 0; 75 FR, 69 BR, 90 test refs, 64 entities, 353 fields; no broken navigation links. The validator reports its existing seven FR/BR literal differences and semantic-acceptance limitation. |
| OpenAPI design coverage — `python docs/audit/test_openapi_coverage.py` | PASS, 23 tests. No OpenAPI or operation registry change was made. |
| Foundation — `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,320 local link targets across 192 Markdown files and S01 digest. It reports existing 71/289 design coverage and blocked release/operational gates; it does not measure runtime coverage. |
| Architecture meta — `python scripts/architecture/verify_architecture.py --scope meta` | PASS, 1/1 check. This is checker/meta validation only; no application architecture or functional suite ran. |
| Whitespace — `git diff --check` | PASS, exit 0. |
| Targeted secret-pattern review | PASS: changed proposal/decision/register diff reviewed; no credential, private key, or access-token pattern detected. Untracked prompt and `storage/` excluded and unchanged. |

Stage 3 proposal: [F06_STAGE_03_PREREQUISITES_PROPOSED.md](F06_STAGE_03_PREREQUISITES_PROPOSED.md), READY_FOR_REVIEW / PROPOSED. It retains F06-010..020 canonical operations, proposes refinements to D-F06-01/02 and scoped access/evidence/movement-read deltas, and leaves all routes/schema/grants/UI inactive. F06-008 success stays deferred with no effect; F06-007 remains required; F06-009 absent/deny. DEP-014 and operational gates remain open. No Stage 4 authority.

## F06 Stage 2 bounded synthetic implementation — 2026-12-10

**Disposition: READY_FOR_REVIEW — bounded implementation corrections only.** The owner authorized Stage 2 against design commit `92d574a028b6426449d8c966d245e5b0e841b68d`; bounded source review of implementation baseline `67c3f58219f1fb0f51cd735e513b686081afcfbe` returned YELLOW / CHANGES_REQUIRED. The reviewer did not independently rerun local commands. Independent implementation review remains pending. The six original controlled delta IDs are retained. F06-003/009, live release/reinspection, F03, F06-010..022, F07-005/018/019, F09, costing, alerts, later stages and operational gates remain excluded/open.

### F06 final runtime closure — 2026-12-11

The closure started at reviewed `main` `f5d4e7ab2acd0c12eb4f21106951c06398e5d761`. Final verification is local execution only; independent implementation review/test execution remains pending. The current targeted PHP Pint check passed, Admin Web full suite passed **119 tests across 11 files**, lint/typecheck/format/build passed, with existing Zod annotation and >500 kB chunk warnings, and the stable contracts architecture runner passed **7/7 checks**. `git diff --check` passed. The exact earlier complete Laravel and focused F06 runs are recorded below. No schema changed, so prior disposable-MySQL clean-install, populated-upgrade preservation/fingerprints, FK/CHECK enforcement, empty rollback/reapply and populated destructive rollback refusal are carried forward rather than repeated.

The Admin retry case asserts the exact ETag, key and body across 503, but typed upload uses a stub; actual multipart transport remains unverified. Delayed read-grant loss is tested. The full late upload/mutation principal/session-change matrix remains unverified. No browser, CI, deployment, unrelated application build, Flutter build/format, production or owner database was used.

The new explicit owner decision defers the F06-API-008 success path pending a distinct protective source and eligibility policy. The identifier and 409 behavior remain; no effects are permitted. F06-007 remains required. No Stage 3 authority is granted. The API registry, OpenAPI and approved feature/development overlays identify this disposition. F06-008 remains deferred and is not accepted or implemented as a success path.

**Additional local evidence:** on the already verified disposable MySQL 8.4.13 container `dental-f06-stage2-clean-20261210`, port 3318, `dental_shop_test`/`dental_test`, `APP_ENV=testing`, synthetic identity and per-run private root outside the repository:

| Case | Result |
|---|---|
| F06 receive identical-key race after staged proof consumption; exact body/status/ETag/Location and one ledger/audit/receipt | PASS: 1 test, included in the combined result below. |
| F06 QC identical-key race after typed proof consumption; same safe logical response/ETag and one QC/movement/audit/evidence consumption | PASS: 1 test, included in the combined result below. |
| F06 distinct reject-vs-block QC race, common receipt ETag, one winner, loser proof remains staged, projection/ledger/hold/audit reconciliation | PASS: 1 test / 49 assertions. |
| F06 typed grant revoked at actual private storage stream read; no receipt, movement, evidence consumption, completed idempotency or success audit | PASS: 1 test, included in the 14-test focused run. |
| F06-008 deferred active projection; staged lot evidence remains unbound/unconsumed; 409 with no durable effect; F14-036 content remains denied | PASS: 1 test, included in the 14-test focused run. |
| Focused F06 closure suite after cross-role and preflight-error fencing additions | PASS: `--filter=test_f06_`: 14 tests / 587 assertions. Includes replay races, distinct QC conflict, F06 evidence content same-role/missing permission/cross-role/post-I/O revocation, and deferred hold behavior. |
| Admin Receiving DOM/MSW | PASS: 5 focused component tests. Actual receiving/QC mutation transport asserts original ETag/key/body across 503 recovery; QC block works without an evidence-upload grant; 412 causes authorized detail refresh and no automatic retry; delayed receipt detail is discarded after read-grant loss; F06-008 remains unavailable. Typed staging is stubbed in the receive-retry test; actual multipart upload transport was not verified in jsdom. |

These are local results, distinct from source review, independent execution, CI and owner acceptance. F14-036 authorized current bound-parent content, missing read grant, cross-role separation and post-I/O revocation are included in the final focused F06 suite below. Remaining gaps are the full Admin matrix for late upload/mutation/principal changes and actual multipart storage transport, as recorded explicitly.

#### Final complete verification — 2026-12-11

After final source changes, the verified disposable MySQL 8.4.13 profile completed the whole Laravel suite: **140 tests, 139 passed, 1 Firebase emulator skip, 3,625 assertions**. Private roots for Catalog and Procurement were distinct and outside the repository. The F06-only subset was separately rerun after the last relevant source/test changes: **14/14, 587 assertions**. `vendor/bin/pint --test` passed on every changed PHP file after formatting. Laravel Architecture passed **11 tests / 32 assertions**.

Admin Web final suite passed **119 tests across 11 files**, including its architecture checker tests; `npm run lint`, `npm run typecheck`, `npm run format:check`, and `npm run build` passed. Build emitted existing Zod annotation and >500 kB chunk warnings. Focused ReceivingPanel passed **5 tests**, including receipt retry, optional-proof QC block retry, stale 412 refresh and delayed read-grant loss. Upload transport remains a mocked boundary in its test and is explicitly not claimed as exercised.

OpenAPI coverage passed **23 tests**; docs, OpenAPI and foundation validators passed. Contract architecture runner was rerun after source stability and passed 7/7 checks. No schema changed: prior clean-install, populated-upgrade preservation/fingerprints, enforced FK/CHECK and populated rollback-refusal/empty down-up evidence remains carried forward; these migration scenarios were not repeated in this closure. One earlier full-suite invocation without the separate Catalog roots failed two Catalog concurrency paths; it was corrected and the final complete rerun above passed. These are local execution results, not independent test execution, CI, browser evidence, owner acceptance or operational readiness.

### R01–R08 corrective implementation coverage

One `InventoryProjection` now supplies canonical lot and receipt fields, exact version ETags and fail-closed QC counters. QC command responses are persisted as immutable safe replay results; list/detail field differences are retained. Blocked lots report zero availability while physical buckets remain unchanged by flag-only state. Receipt-bound writers use PO/receipt-root locking, stable SKU/detail ordering, outside-lock evidence I/O and immutable file/stage fingerprint rechecks. Parent/type grants are fresh, same-role and rechecked before effect/replay; dates, reasons, filters, headers and JSON intent are normalized strictly. F06 list filters follow the shared descending default and stable same-direction ID tie-break. Super Admin now scopes loaded data/callbacks by principal and grants, retries original key/body/ETag for uncertain outcomes, stages typed evidence with stable upload intent, supports multi-line receipt inputs and QC rejection/block reasons, and does not expose F06-008/release/unblock actions.

**F06-008 is explicitly fail-closed/deferred.** Current F06-007 already creates the exact QC/lot active pair required by the proposed F06-008 eligibility, so no distinct source-linked success branch is reachable under current approved semantics. It returns `409 POLICY_NOT_APPROVED` without I completion, evidence consumption, hold, movement or audit. Owner disposition is required to define a genuinely distinct authorized source/result branch or confirm deferral. F06-009 stays absent/default-deny.

### Local verification (current run)

| Check | Result |
|---|---|
| Disposable MySQL | MySQL 8.4.13 container `dental-f06-stage2-clean-20261210`, loopback 3318, disposable label, no mounted volumes; scoped synthetic credentials; no owner DB or repository storage used. The independent worker guard is limited to verified disposable ports 3316/3318, loopback, `dental_shop_test`, and `dental_test`. |
| Migration install/preservation/rollback | PASS: clean `migrate:fresh`; populated upgrade preserved three pre-existing typed F14 evidence rows; FK ordered columns/types and enforced `CHECK` verified through INFORMATION_SCHEMA. Populated rollback with F06 typed evidence refused and left tables/migration/data intact; after removing only the synthetic F06 fixture, empty rollback and reapply passed, preserving baseline evidence. |
| Full Laravel suite | PASS on disposable MySQL 8.4.13: 134 tests, 133 passed, 1 Firebase emulator skip, 3,367 assertions. |
| Focused F06/F14 | PASS: `--filter=test_f06_` = 8 tests / 327 assertions; receipt-list projection/default and explicit sorting case = 1 test / 59 assertions; PO commitment same-role OR plus expired F06 evidence handle = 2 tests / 57 assertions. Independent cumulative receipt race passes on separate MySQL worker processes; same-key replay and audit rollback are covered in the full suite. |
| Laravel architecture/API exception | PASS: 11 Architecture tests and 12 `ApiExceptionTest` tests / 46 assertions. |
| Admin Web | PASS: full suite 116 tests / 11 files; Admin architecture checker self-tests 9/9 plus contract test 1/1; lint, typecheck, Prettier check and production build pass. Build emitted existing dependency annotation and >500 kB chunk warnings. |
| OpenAPI/contracts/docs | PASS: `test_openapi_coverage.py` 23/23; `validate_openapi_coverage.py`, `validate_foundation.py`, and `validate_docs.py`. |
| PHP formatting | PASS: Pint format and `pint --test` for all affected PHP files. |
| MySQL migration preservation | No schema/migration changed in this correction pass. Prior isolated MySQL 8.4 clean install, populated baseline preservation/fingerprints, exact enforced FK/CHECK inspection, populated destructive rollback refusal and empty down/up evidence is carried forward. Clean `migrate:fresh` was also rerun after restoring the disposable container. |

The test results are local execution only, not independent review, production/operational acceptance, CI or browser evidence. No browser test or CI was run. The F06-008 source-semantics disposition is the only owner decision needed to resolve the deferred authorized branch; it does not block review of the remaining corrections.

#### Final verification rerun — 2026-12-11

Re-ran against the same verified disposable MySQL 8.4.13 container after explicitly setting the synthetic profile (`APP_ENV=testing`, `ADMIN_IDENTITY_ENABLED=true`, `DENTAL_MYSQL_TEST=1`, port `3318`, schema `dental_shop_test`, user `dental_test`) and per-run private roots under the system temporary directory. `php artisan migrate:fresh --force` passed on that isolated schema. After the final sort-default correction, `php artisan test --display-errors` passed: 134 tests, 133 passed, one Firebase emulator skip, 3,367 assertions. The initial verification invocation had omitted `ADMIN_IDENTITY_ENABLED=true`; it failed during synthetic-identity setup (59 passed, 6 failed, 68 errors, 1 skipped) and is not counted as passing evidence. The correctly configured clean rerun is the accepted local result; no owner database was contacted.

The final rerun also passed Admin Web `npm test` (116/116 across 11 files), lint, typecheck, Prettier check and build; the build retained the existing dependency annotation and 500 kB chunk warnings. `vendor/bin/pint.bat --test` passed for all affected PHP files; Laravel Architecture passed 11 tests/32 assertions and `ApiExceptionTest` passed 12/46. The architecture runner passed backend 2/2, Admin Web 1/1 and contracts 7/7 checks. OpenAPI coverage tests passed 23/23; foundation, OpenAPI coverage and docs validators passed. No source schema changed in this correction pass, so populated-upgrade preservation and destructive rollback refusal remain carried-forward evidence; clean MySQL install was re-run here. The runner results remain local checks, not independent review or CI.

### F07 Stage 1 PO final bounded runtime acceptance (2026-12-10)

**Disposition: READY_FOR_REVIEW — bounded PO runtime evidence only.** Local execution is not independent test execution, owner acceptance, full F07 completion or launch readiness. The reviewed source baseline was `d390cba83d7b992c0a9ed893dcb0a003cf0d667e`; the checkout and `origin/main` matched before changes. Architecture and PO evidence remain separate. No schema changed and migration rehearsals are carried forward, not repeated. Untracked `storage/` was preserved.

#### PO-FINAL-01..04

| Case | Exact tests and evidence | Result / boundary |
|---|---|---|
| PO-FINAL-01 — receipt completion between initial probe and state preflight | `ProcurementQuotesMySqlTest::test_distinct_staff_maker_owner_approval_and_factual_commitment`; command `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php --display-errors --filter='distinct_staff_maker_owner_approval_and_factual_commitment'`; PASS, 1 test / 101 assertions. A test-only worker barrier pauses after a real MySQL transaction commits its empty receipt probe. A second independent process completes the same approved intent; the first then enters the actual state-dependent preflight/fallback. Both approve and commit return equivalent original safe replies, with one effect/receipt/audit/proof consumption. The test also checks changed intent, forbidden query and fresh operation/source/MFA/session denial before receipt disclosure. | Deterministic interleaving was exercised in independent PHP processes/connections. Barrier exists only in test support. This does not simulate a machine crash or ambiguous database commit. |
| PO-FINAL-02 — opposing approval decisions and distinct commitments | `test_independent_approve_and_reject_can_transition_one_submitted_revision_once` and `test_independent_distinct_commit_intents_commit_once_and_keep_losing_proof_staged`; command `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php --display-errors --filter='independent_approve_and_reject|independent_distinct_commit'`; PASS, 2 tests / 88 assertions. | Real independent workers/DB connections produced one approval-or-rejection transition and one competing commitment. Assertions cover final version/status and approval pointer, revision/decision, audit/receipt counts, and the losing commitment proof remaining staged. No stock/receiving effect occurred. |
| PO-FINAL-03 — typed evidence scope and authorization revoked after file I/O | `test_typed_po_proof_rechecks_read_scope_after_private_io_and_allows_current_historical_reader`; command `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php --display-errors --filter='typed_po_proof_rechecks'`; PASS, 1 test / 57 assertions. The test reads actual bytes from the isolated private disk, then a second DB connection revokes access before post-I/O checks. Cases include F14-036, exact parent read and same-role source permission, active session, MFA, and approval preflight; the current authorized PO reader can read PO-bound history after the uploader session expires. | Denied reads deliver no protected bytes and create no success download audit; denied preflight creates no approval, audit, receipt or proof effect. Existing quote-evidence test separately covers legacy uploader/session expiry and retained bytes. No operational proxy log, production scanner or retention claim. |
| PO-FINAL-04 — Admin commit and scope fencing | `PurchaseOrderPanel.test.tsx` includes `runs the multi-line edit, submit, reject/resubmit and approval journey`, `retries an uncertain approval with the original decision body, ETag and key`, `retries a commitment with its original UTC body, ETag and key without restaging proof`, `drops deferred PO reads, mutation feedback and evidence downloads after scope loss`, `does not surface a deferred commit result after the authenticated scope changes`, and `does not retain a pending commitment intent or private fields for a different principal`. Focused file: 12 tests / 1 file PASS. | DOM/MSW verifies uncertain approval and commit retries preserve original key/body/ETag, typed commitment upload is not repeated, and no stale private response/download is surfaced across principal/scope loss. Browser/rendered evidence is NOT RUN under root instructions. |

#### Verified local environment and complete affected suites

The test target was the task-labeled disposable MySQL 8.4.13 container `dental-f07-proc-clean-20261209`, bound only to loopback `127.0.0.1:3316`, labels `codex.disposable=true` and `codex.scope=F07-PROC-001`, no mounted volumes. Read-only verification confirmed schema `dental_shop_test`, scoped account `dental_test`, strict SQL mode (`STRICT_TRANS_TABLES`, `NO_ZERO_DATE`, `NO_ENGINE_SUBSTITUTION`) and UTC `+00:00`. Runtime used `APP_ENV=testing`, `DENTAL_MYSQL_TEST=1`, synthetic identity, owner preview disabled, and separate per-run `CATALOG_PRIVATE_ROOT` and `PROCUREMENT_TEST_PRIVATE_ROOT` directories under the system temporary directory. Credentials are omitted. No owner DB, port 3309, development profile or repository `storage/` was used.

| Scope | Exact command/result |
|---|---|
| Focused procurement MySQL | `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php --display-errors` — PASS, 21 tests / 829 assertions. |
| Complete Laravel suite, isolated MySQL | `php artisan test --display-errors` — PASS, 125 tests total; 124 passed, 1 Firebase emulator skip, 3,012 assertions. |
| Laravel architecture suite | `php artisan test --testsuite=Architecture --display-errors` — PASS, 11 tests / 32 assertions. This is a bounded regression gate; eight exact PHP legacy handlers remain OPEN. |
| Unified architecture regression runner | `python scripts/architecture/verify_architecture.py --scope all` — PASS, 13/13 checks, none blocked, all 13 executed. The final report records matching baseline/post-run HEAD and working-diff fingerprints with `source_changed_during_run=false`. This is a local regression gate, not proof of clean architecture conformance. |
| Architecture runner/meta self-tests | `python -m unittest discover -s scripts/architecture -p 'test_*.py' -v` — PASS, 21 tests. |
| Admin Web complete test command | `npm run test -- --reporter=dot --maxWorkers=1` — PASS, 10 files / 114 tests; includes architecture/checker fixtures and API golden tests. |
| Admin Web quality/build | `npm run lint`, `npm run typecheck`, `npm run format:check`, `npm run build` — PASS. Build retains two existing Zod/Rollup annotation warnings. The first format check flagged the edited test; Prettier was applied to that file and the final full format check passed. |
| PHP quality | `vendor/bin/pint --test tests/Feature/ProcurementQuotesMySqlTest.php tests/Support/procurement_worker.php`; `php -l` on both changed PHP files — PASS. |
| Documentation/contract validators | `python docs/audit/validate_docs.py`; `python docs/audit/test_openapi_coverage.py`; `python docs/audit/validate_foundation.py` — PASS. OpenAPI coverage: 23 tests; foundation: 1,271 local links, 274 operations, 144 requirements/rules and 90 test references. Seven inherited F01 literal differences remain unchanged. |
| Migration/preservation evidence | No migrations rerun because schema did not change. Previously recorded clean/populated upgrade fingerprints, empty rollback/up and populated rollback refusal remain carried forward and unchanged. |

One initial full Laravel invocation omitted the catalog private root: the catalog concurrency test returned 503 and a storage test reported an invalid path. It was not counted as a pass. After supplying separate task-owned catalog/procurement roots outside the repository, the complete suite passed as shown above. No database reset, schema write or profile substitution was made.

#### Architecture disposition and remaining limits

The independent source-review disposition for ARCH-BASELINE-01 is acceptable for its bounded non-regression verification scope only. The exact eight PHP handler findings and one Flutter SCC with 108 directed internal edges remain OPEN, not accepted exceptions or a clean-conformance claim. Existing architecture runner/meta evidence is retained separately; no Flutter source changed, so Flutter was not rerun. No CI, browser, independent test execution, production proxy/log, scanner/storage assurance, external commitment, or operational gate closure is claimed. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 remain policy BLOCKED. F07-005, F06, F07-018/019 and Stage 2 remain excluded. No F07 DONE or percentage-complete claim is made.

### ARCH-BASELINE-01 / F07 PO final corrective execution (2026-12-10)

**Disposition: CHANGES_REQUIRED.** This is local execution only, not independent acceptance. Architecture-checker evidence and F07 PO behavior evidence are separate. Baseline was reviewed `60e3085c3245cc0ba705f508d674ec7d60816184`; local HEAD and `origin/main` were synchronized before work. Untracked `storage/` was preserved. No schema, route, grant, permission seed, business policy or feature status changed.

| Scope | Exact command / result | Limit |
|---|---|---|
| Unified architecture/documentation verification | `python scripts/architecture/verify_architecture.py --scope all` — PASS, 13/13 planned and executed, zero blocked; exit 0. Machine report had identical pre/post HEAD `60e3085c3245cc0ba705f508d674ec7d60816184`, identical pre/post diff fingerprint, `source_changed_during_run=false`. | The runner covers scoped architecture/checker/golden/meta/doc commands. It is not the full backend or full web suite and does not establish source conformance where an exact legacy baseline remains open. No CI was run. |
| Laravel architecture + exact fixtures | `php artisan test --testsuite=Architecture` — PASS, 8 tests / 18 assertions. Route controller identities are resolved from parsed route declarations as well as conventional names; a non-conventional routed `Endpoint` fixture fails for a multi-write command, while a simple update remains allowed. | PO submission is delegated to `PurchaseOrderSubmissionService`, with canonical source-bound revision behavior in `PurchaseOrderRevisionService`. Eight legacy `ARCH-BE-005` handlers remain in Identity and other accepted Purchasing flows; the checker does not suppress them. They remain named below and must not grow or worsen. This suite is not a green full-conformance claim. |
| PO source-scope and canonical-vector unit checks | `php artisan test --filter='ProcurementEvidenceReadScopeTest|PurchaseOrderProofScopeTest|PurchaseOrderRevisionServiceTest'` — PASS, 4 tests / 13 assertions. PHP syntax checks passed for all changed PHP source/test files; targeted Pint passed. | Tests establish the type-to-parent mapping, pure legacy uploader-session gate, and approved canonical revision byte/hash vector only. No HTTP/MySQL authorization, lock-rank, replay race, or file-read revocation result is inferred. |
| React checker and API golden | In both web apps, `npm run test:arch` — PASS, 10 checks per app (9 TypeScript checker fixtures + 1 actual API golden); Admin source scan 20 files / 32 resolved edges, Customer 10 files / 11 edges. | Static symbol/declaration analysis cannot prove arbitrary runtime-generated transport. Approved client boundary remains scoped. |
| React full suites | `npm test -- --run` — Admin 108 tests / 10 files PASS; Customer 32 tests / 7 files PASS. | Frontend source did not change after these current-source runs; the final corrections in this pass were backend, Flutter checker test, and docs only. App lint/typecheck/build were not rerun because app code was unchanged. Browser testing is prohibited by root `AGENTS.md`. |
| Flutter | `flutter test --no-pub` — PASS, 65 tests. `dart analyze lib/main.dart test/architecture/architecture_rules_test.dart` — PASS, no issues. | The architecture fixture scan still records nine existing `ARCH-MOB-004` cycles; they remain visible and unresolved. No formatter or APK/build was run, per scoped mobile instructions and task boundary. |
| Runner/source inventory tests | `python -m unittest scripts.architecture.test_runner scripts.architecture.test_source_matrix -v` — PASS, 21 tests. | Covers structural workflow bypass fixtures, stale report invalidation, source SHA+diff changes, missing tools/results, zero/all-skipped suites, strict summaries and source matrix drift. Workflows were validated but not dispatched. |
| Documentation/API validators | In the unified run, `validate_docs.py`, `test_openapi_coverage.py` (23 tests), `validate_foundation.py` and progressive backend/web/mobile API golden checks all PASS. | Seven inherited F01 semantic differences are unchanged. These validators do not prove PO runtime behavior. |
| PO MySQL/HTTP/independent-process acceptance | NOT RUN: no verified disposable MySQL test profile/private root was available (`DENTAL_MYSQL_TEST` and `PROCUREMENT_TEST_PRIVATE_ROOT` were not configured for this run). | No owner DB, port 3309, SQLite substitution, or unverified DB was used. Approve/commit receipt replay after state changes, completion-vs-preflight race, receipt/audit fault rollback, delayed authorization revocation during file I/O, conflicting approve/reject and competing distinct commit intents are NOT RUN. Prior migration proof is carried forward because no schema changed; it was not repeated. |
| PO Admin journey | NOT RUN in this pass. | No current full multi-line create/edit/submit/approve/reject/commit MSW journey evidence was added. |

**Finding dispositions:** ARCH-R01's PO-submit extraction is implemented as a focused service delegation; eight exact legacy controller handlers remain outside this finite refactor. ARCH-R02, ARCH-R04/R05, ARCH-R06 and current-source test evidence for ARCH-R07 pass locally. ARCH-R03 checker fixtures and Flutter suite pass, but nine source cycles remain open. PO-R08 has a source correction for replay probing and exact safe receipts, without requested MySQL linearizability evidence. PO-R09 now selects the correct typed parent-read operation, performs post-file-preflight reauthorization before business-root locking, verifies legacy uploader/session binding for distributor/quote proof, and keeps PO proof under its separate current-authorized rule; only pure scope tests ran. Runtime authorization, lock ordering, replay concurrency, rollback and file-read revocation remain unconfirmed. Overall status is **CHANGES_REQUIRED**, not READY_FOR_REVIEW or accepted.

Roadmap remains sequence 4/10, Stage 1 Procurement. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F07-005, F06, F07-018/019 and Stage 2 remain excluded; F02-API-015/022/023 remain policy BLOCKED. No browser, CI, deployment, provider, real data, Flutter formatter, APK or unrelated app build was used.

| Final hygiene check | Actual local result |
|---|---|
| `git -c core.whitespace=cr-at-eol diff --check` | PASS. Plain `git diff --check` reports the changed CRLF line in `customer-mobile/lib/main.dart` as trailing whitespace because `/customer-mobile/** -text` intentionally preserves Flutter line endings; no added space was present. Git also emitted configured `core.autocrlf` LF-to-CRLF notices for other edited text files. No line-ending attributes or Flutter formatting were changed. |
| Changed-file secret signature scan | PASS: 23 intended changed paths scanned, excluding untouched `storage/`; no AKIA key, private-key block, Stripe live-key or GitHub-token signature matched. This is a limited pattern scan, not a comprehensive secret audit. |

### ARCH-BASELINE-01 and F07 PO finite corrective acceptance (2026-12-09)

**Disposition: CHANGES_REQUIRED.** This local correction is not independent acceptance. Architecture evidence and PO behavior evidence are separate. Baseline was `60e3085c3245cc0ba705f508d674ec7d60816184`; working tree began synchronized with `origin/main`. The untracked owner `storage/` directory was not accessed. No MySQL, owner database, port 3309, CI, browser, deploy, Flutter format or provider call was used.

| Area | Command / result | Scope and limit |
|---|---|---|
| Backend AST architecture | `php artisan test --testsuite=Architecture` — **FAIL**, 8 tests, 7 passed, 1 failed (production source graph assertion). | Nine current `ARCH-BE-005` findings remain: AdminIdentityController lines 103/148/194; CustomerIdentityController 73/374; DistributorController 71; DistributorQuoteController 82; ProcurementEvidenceController 27; PurchaseOrderController `submit` at line 214. Feature-local controller and simple-update fixtures pass. This task did not extract PO command orchestration or refactor unrelated accepted Identity/Catalog behavior. |
| PO proof-scope unit | `php artisan test --filter=PurchaseOrderProofScopeTest` — PASS, 1 test / 4 assertions. | Asserts the typed F07-002/F07-007/F07-011 parent-read mapping only; it does not prove HTTP authorization or MySQL locking. |
| PHP syntax/style | `php -l` for the four changed PHP files — PASS. `vendor/bin/pint` applied to changed PHP files; `vendor/bin/pint --test` passed before the subsequent small fixture adjustment? | Exact final Pint verification is required after the final edit; no application regression suite result is inferred. |
| React checker | Admin and Customer `npm run test:arch` — PASS, each 8 TypeScript checker tests plus 1 API golden test. | Source scan: Admin 20 files/32 edges; Customer 10 files/11 edges. New alias, global bracket, re-export and shared-helper fixtures pass. |
| React full suites | `npm test -- --run` — Admin 108/108 tests; Customer 32/32 tests. | Both include architecture and API golden commands. Builds/lint/typecheck were not rerun because only the shared checker/test tooling changed. |
| Flutter architecture | `flutter test --no-pub test/architecture/architecture_rules_test.dart` — FAIL, 5 tests total, 4 passed, 1 failed. `flutter test --no-pub` — FAIL, 65 tests, 64 passed, 1 failed. | Full `lib/` discovery exposes eight existing `ARCH-MOB-004` import cycles across core/router/locator/common widgets/extensions. Relative/conditional edges and feature transport fixtures pass. Flutter analyzer initially reported one info lint in the new test; braces were corrected afterward, final analyzer rerun not confirmed. Flutter formatter was not run. |
| Python runner/matrix | `python -m unittest scripts.architecture.test_runner scripts.architecture.test_source_matrix -v` — PASS, 21 tests. | Covers stale-report failure, duplicate keys, wrong job/scope, command masking, all-skipped backend, missing child evidence/tool, clean HEAD change and timeout behavior. No workflow was dispatched. |
| Documentation/contract validators | `python docs/audit/validate_docs.py` — exit 0 (seven historical F01 literal differences); `python docs/audit/validate_foundation.py` — PASS; `python docs/audit/test_openapi_coverage.py` — PASS, 23 tests. | These checks do not prove app architecture or PO runtime behavior. |
| Unified runner | `python scripts/architecture/verify_architecture.py --scope all` — current execution result is recorded after completion below. | Must not infer a pass from individual suites; backend and Flutter source gates have known failures. |
| PO MySQL / replay / rollback / concurrency | NOT RUN. | No verified isolated MySQL test profile was present (`DENTAL_MYSQL_TEST` and `PROCUREMENT_TEST_PRIVATE_ROOT` unset). No substitute SQLite or unverified database was used. PO-R08/R09 source changes lack runtime/independent-process proof. Receipt-completion rollback, replay race, revocation during I/O, conflicting approve/reject or distinct commit intent, populated-upgrade preservation, and complete PO Admin UI journey remain open. |

**PO source changes:** `PurchaseOrderController` now validates no-query before approve/commit replay, locks the idempotency receipt before fresh authorization, compares the exact request body hash and safe receipt, and rechecks a concurrently completed identical receipt if state preflight fails. Typed source-proof preflight and locked revalidation now use the correct parent read operation per evidence type. No schema/route/grant or operational policy changed. These are source corrections only pending real isolated MySQL evidence.

**Acceptance:** ARCH-R01 remains incomplete; ARCH-R02 and runner/meta subsets pass locally; ARCH-R03 full production scan remains failing; R04/R05 self-tests pass; R06 inventory IDs were preserved; R07 full web tests pass. PO-R08/R09 have source/unit progress but requested MySQL proof remains NOT RUN. Overall status is **CHANGES_REQUIRED**, not READY_FOR_REVIEW. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. No F07 DONE or Stage 2.

### F07 Stage 1 PO focused implementation corrections (2026-12-09)

**Disposition:** READY_FOR_REVIEW for the owner-authorized bounded synthetic PO implementation only. Independent source review of `56fd3a39b6ba936c6315ba6ad6ad7da1892656a8` was YELLOW / CHANGES_REQUIRED; this local correction is not self-acceptance, independent test execution, operational acceptance, or F07 DONE. This addendum is the final-state evidence for this correction pass; earlier PO totals below remain historical.

| Command / case | Actual local result |
|---|---|
| `php artisan test --filter=ProcurementQuotesMySqlTest` on the verified disposable MySQL profile | PASS: 18 tests, 638 assertions. Includes approved v2 canonicalizer bytes/hash through the production method, tampered approval hash denial, current approval/revision guards, exact UTC time checks, S02 request/filter validation, rollback refusal, and rejection → draft edits → resubmission with removal and restoration of same-PO/SKU historical source proof after F14-034 upload capability was removed. The consumed stage and one immutable history row remained unchanged on restore; historical proof download remains scoped after current-line removal. |
| Independent upload replay barrier, focused MySQL case | PASS: 1 test, 33 assertions; verified MySQL profile and two independent PHP workers. |
| First final full-suite attempt | FAILED: 1 of 106 tests, at the independent upload workers' startup barrier. Under full-suite load the 30-second startup deadline expired before both workers reached the barrier. No product assertion failed. The test-only startup wait is now bounded at 120 seconds; the worker's post-barrier release wait remains bounded. |
| `php artisan test --display-errors` on verified disposable MySQL 8.4.13, after barrier correction | PASS: 106 tests total, 105 passed, 1 Firebase emulator skip, 2,769 assertions; exit 0. Profile: disposable container `dental-f07-proc-clean-20261209`, label `codex.disposable=true`, scope `F07-PROC-001`, bound only to `127.0.0.1:3316`; database `dental_shop_test`, account `dental_test@%`, strict SQL mode, `APP_ENV=testing`, synthetic identity, separate private procurement/catalog roots outside the repository. No owner DB or port 3309. |
| Empty migration `rollback --step=1` then `migrate --force` | PASS, both exit 0 on that verified disposable profile. PO evidence migration 000002 rolled back and reapplied; post-check confirmed both PO migrations registered, and zero owner bootstrap, PO, approval or procurement staging rows. Migration 000001 was not rolled back. |
| Populated upgrade / full schema comparison | NOT REPEATED in this correction pass. The prior local upgrade evidence is carried forward; only migration 000002's check-constraint DDL was changed to a single atomic ALTER and the empty down/up was rerun. The earlier populated profile/container is no longer running, and this run did not record before/after row fingerprints. Do not infer a numeric preservation comparison from the migration registry. |
| `npm test -- --run` in `admin-web` | PASS: 9 files, 107 tests. PO component assertions cover exact list projection, list-only/create-only/detail-only access, no detail call without F07-011, create and uncertain submit replay with original key/ETag. The full suite also covers all existing purchasing components. This is DOM/MSW evidence, not rendered/browser acceptance. |
| `npm run lint`, `npm run typecheck`, `npm run format:check`, `npm run build` | PASS, exit 0. Build transformed 284 modules, JS 499.29 kB (157.74 kB gzip), CSS 15.91 kB. Rollup emitted two existing Zod `@__PURE__` annotation placement notices from `node_modules`; no app-source build error. |
| `php -l` and `vendor/bin/pint --test` on the six changed PHP files | PASS, exit 0. Pint formatting was applied to those files before final tests. |
| `python docs/audit/validate_docs.py` | PASS, exit 0; the seven historical F01 FR-ACC-005/BR-069 literal differences are unchanged. |
| `python docs/audit/test_openapi_coverage.py`; `python docs/audit/validate_openapi_coverage.py` | PASS; 23 tests. Progressive design coverage is 63/288 defined, 225 incomplete (66 carry S02 G flags); this does not claim runtime coverage. |
| First post-sync `python docs/audit/validate_foundation.py` | FAIL: the assertion expected 17 rule files, but latest main added `.agents/rules/global/10-architecture-regression.md`, making the actual count 18. The validator's exact inventory expectation was updated to 18; no rule was suppressed. |
| Final `python docs/audit/validate_foundation.py` | PASS, exit 0 after adding the accepted PO contract source to the validator allowlist and reconciling its rule inventory to latest main. Reports 1,242 local links across 184 Markdown files, 274 source operations, 144 requirements/rules and 90 test references; operational/release gates remain OPEN/BLOCKED. |
| ARCH-G01..06 executable architecture suite | NOT RUN. The newly synchronized main contains the ARCH-BASELINE-01 implementation brief, but no executable architecture suite/runner exists yet. This PO correction does not claim architecture conformance; baseline implementation and review remain separately tracked as ARCH-BASELINE-01. |

**Focused residual evidence:** PO-IMP-R01..R06 corrections are submitted for independent review, not self-accepted. The production canonicalizer matched the exact 999-byte SHA vector. Same-session historical proof removal/restoration and class-A distributor read without an inherited finance-MFA requirement now have focused MySQL regressions. The suite does not establish the complete requested concurrent PO matrix (notably submit-vs-approval/rejection, duplicate commit with competing distinct intents, revocation during file I/O, and injected idempotency-receipt completion failure). Deterministic ambiguous commit/recovery remains NOT RUN. The full PO UI does not yet have dedicated tests for every multi-line edit, owner approve/reject, and commitment sequence; the listed Admin Web totals must not be read as that complete journey matrix. Populated-upgrade before/after row fingerprints are NOT RUN in this pass. Operational proxy/access-log redaction, production scanner/storage, browser/rendered/WCAG, CI and independent reviewer execution remain NOT RUN. No physical retention/deletion worker or new role seed was introduced.

All gates remain OPEN, including DEP-004/014/017/033; CAT-B02 is NOT RUN and F02-API-015/022/023 remain policy BLOCKED. F07-005, F06, receiving/QC, inventory, landed cost and later stages remain excluded.

### F07 Stage 1 PO & Approvals bounded implementation (2026-12-09)

**Disposition:** READY_FOR_REVIEW — bounded synthetic implementation under owner decision [DR-F07-PO-001](../governance/approvals/OWNER_DECISIONS_2026-12-09_F07_PO.md), approved at baseline `aaa2830f3a7071f1faa1f5e7baca85369d2d777d`. Local execution is not independent acceptance, operational proof, or F07 DONE.

| Command/check | Actual local result |
|---|---|
| PO migrations on disposable MySQL profiles | PASS: migration registry applied the two PO migrations to verified MySQL 8.4.13 test profiles on loopback ports 3316 (clean) and 3317 (populated upgrade). The clean profile used `dental_shop_test`/`dental_test`; strict SQL mode was enabled. The populated upgrade completed, but this session did not capture before/after row counts, so preservation is supported by successful migration and schema review, not a numeric row-count comparison. No owner database or port 3309 was accessed. |
| `vendor\\bin\\phpunit tests\\Feature\\ProcurementQuotesMySqlTest.php --testdox` | PASS: 16 tests, 565 assertions on the disposable MySQL 8.4.13 profile. Covers PO DTO rejection, create/list/detail/PATCH, revision/reject/resubmit and owner-authored fail-closed behavior, a distinct synthetic staff-maker/designated-owner approval/factual-commit flow, evidence binding, rollback injection, and independent PHP processes for same-key create, same-ETag PATCH, quote replay, upload replay and competing evidence consumption. |
| `php artisan test --display-errors` (run before adding distinct-maker positive case) | PASS: 103 tests total, 102 passed, 1 Firebase emulator skip, 2,650 assertions; exit 0 on verified disposable MySQL 8.4.13 with separate outside-repository roots. This run predates the final additional backend test and is not final-state full-suite proof. |
| `php artisan test --display-errors` (final run) | PASS: 104 tests total, 103 passed, 1 Firebase emulator skip, 2,696 assertions; exit 0 after the distinct-maker/owner test addition. Verified disposable MySQL 8.4.13, loopback 3316, `dental_shop_test`/`dental_test`, strict mode, `APP_ENV=testing`, synthetic identity, and separate outside-repository procurement/catalog roots (`PROCUREMENT_TEST_PRIVATE_ROOT`, `CATALOG_TEST_PRIVATE_ROOT`, `CATALOG_PRIVATE_ROOT`). |
| `npm test -- --run` in `admin-web` | PASS: 9 files, 105 tests, including PO capability-gated UI journeys. |
| `npm run lint`, `npm run typecheck`, `npm run build`, `npm run format:check` | PASS, all exit 0. Vite build: 284 modules; JS 499.25 kB / 157.72 kB gzip. Two pre-existing Rollup notices report Zod `@__PURE__` annotation placement in `node_modules`; build succeeded. |
| `php -l` on 8 changed Laravel PHP files; `vendor/bin/pint --test` on the same files | PASS, exit 0; no PHP syntax/style issues. |
| `python docs/audit/validate_docs.py` | PASS, exit 0; seven inherited F01 FR-ACC-005/BR-069 literal differences remain unchanged. |
| `python docs/audit/test_openapi_coverage.py`; `python docs/audit/validate_openapi_coverage.py` | PASS, exit 0; 23 OpenAPI coverage tests. Validator reports 63/288 operation contracts defined and 225 incomplete (66 carry S02 G flags); runtime coverage is not inferred. |
| `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,203 local link targets / 180 Markdown files; 274 source operations, 144 requirements/rules and 90 test references. Existing release gates are reported OPEN/BLOCKED. |
| First full Laravel invocation (without the suite's `CATALOG_PRIVATE_ROOT` variable) | FAILED as an environment setup run: a pre-existing catalog storage process test errored on an invalid path and the catalog concurrency test returned 503; one Firebase emulator test skipped. The missing environment variable was then supplied with a separate disposable outside-repository root and the full suite passed as shown above. The failed invocation is retained, not counted as a pass. |
| `git diff --check` | PASS, exit 0; Git emitted only existing LF→CRLF working-copy notices for two edited identity React files. |
| Changed-file secret-pattern scan | PASS: zero matches for key/token/private-key patterns in the explicit changed application, migration, test, OpenAPI and documentation files. `storage/` was excluded and left untouched. |

Implemented scope is F07-API-010..017 plus PO-scoped F14-016/017 and the accepted PO evidence type extension. The PO controller uses canonical server-generated PO numbers, EGP and six-place decimal strings, immutable revision snapshots, approval history and explicit owner-authored/DEP-014 fail-closed behavior. No external supplier commitment is performed. F07-005, receiving/inventory operations, F06, production grants, retention/deletion and operational policies remain excluded/open. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 is NOT RUN; F02-API-015/022/023 remain policy BLOCKED. Browser/device, CI and live provider/scanner/storage evidence are NOT RUN. No rendered or WCAG claim is made.

Migration limitations: both new migrations were applied via the actual registry on the disposable clean profile and the populated identity/F02 profile. This continuation did not run empty down/up and did not capture numeric before/after row counts on the populated profile; the successful populated upgrade is not claimed as a row-by-row preservation comparison. Populated rollback refusal was asserted by the focused feature suite. No owner database was used.

During development of the distinct-maker test, its first cleanup attempt failed because the test deleted the approval before clearing the PO's restricted pointer. The cleanup now transitions the fixture row to a constraint-valid draft, then deletes the approval and PO; the isolated fixture residue was removed only after checking the exact loopback disposable DB and expected synthetic owner/staff/PO identifiers. The 16-test focused suite and final full suite above were rerun after that correction and passed.

### F07 Stage 1 PO controlled delta focused review corrections (2026-12-09)

**Disposition:** documentation-only corrected proposal v2, READY_FOR_REVIEW; the review of `88cc0782eabf414f394deb9fcf6f9086045e5839` was YELLOW/PO-R01..R04. No PO or F14 read route, schema, permission, grant, API-index/OpenAPI operation, UI or application behavior changed. No owner acceptance is implied. Application/MySQL tests, builds, CI, browser and operational checks were **NOT RUN**.

| Command/check | Actual result |
|---|---|
| Corrected v2 canonical JSON extraction + SHA-256, Python stdlib | PASS: exact fenced UTF-8 bytes are 999 bytes; SHA-256 `83bbd846b824ac9a1f2a10b643ea1405b5ce5425d2310a12961f734b5e697796`. |
| Independent extraction + SHA-256, PowerShell/.NET | PASS: 999 bytes; same digest. Historical v1 digest is retained and marked superseded. |
| `python docs/audit/validate_docs.py` | PASS, exit 0; seven inherited F01 FR-ACC-005/BR-069 literal differences remain unchanged. |
| `python docs/audit/test_openapi_coverage.py` | PASS, exit 0; 23 tests. No proposed PO/read operation was registered. |
| `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,188 local link targets / 179 Markdown files; 274 source operations, 144 requirements/rules and 90 test references; design coverage 53/288. Operational gates remain OPEN/BLOCKED. |
| `git diff --check` | PASS, exit 0. |
| Changed-document secret-pattern scan | PASS, exit 0; zero sensitive-pattern matches in the changed documentation diff. |

The package remains PROPOSED pending independent review and explicit owner acceptance. D-F07-01/02/05, PO evidence types/access, and PO-only F14-016/017 reads are not approved. DEP-004/014/017/033 and all operational gates remain OPEN; F07-005 absent; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

### F07 Stage 1 Purchase Orders & Approvals controlled delta (2026-12-09)

**Disposition:** documentation-only prerequisite package, PROPOSED / READY_FOR_REVIEW. Independent source review GREEN for the prior bounded distributor/evidence/quote scope is recorded separately; it does not accept PO deltas. No PO route, migration, API registry/OpenAPI path, grant, UI or runtime test was added. Application/MySQL tests, builds, CI, browser and operational checks were **NOT RUN** for this design-only boundary.

| Command/check | Actual result |
|---|---|
| `python docs/audit/validate_docs.py` | PASS, exit 0. Seven inherited F01 FR-ACC-005/BR-069 literal differences remain; F01 unchanged. |
| `python docs/audit/test_openapi_coverage.py` | PASS, exit 0; 23 tests. No PO operation or path was registered. |
| `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,180 local link targets / 179 Markdown files; 274 source operations, 144 requirements/rules, 90 test references. OpenAPI design coverage remains 53/288; runtime coverage is not inferred; existing release gates remain OPEN/BLOCKED. |
| Canonical PO snapshot vector | PASS, exit 0 using PowerShell UTF-8 SHA-256 over the exact documented line without newline: 761 UTF-8 bytes, `5baf4f32c0f9448f71178dd9ddd05ab6b76455cfacb71bc23f28173f1b49b984`. |
| `git diff --check` | PASS, exit 0. |
| Changed-diff secret-pattern scan | PASS, zero sensitive-pattern matches. |

The actual migration registry has no `approvals`, `purchase_orders`, `purchase_order_lines` or PO revision migration; PO and approval runtime routes/services are absent. This documentation records a proposed canonical shared approvals table and exact dependent migration order without claiming implementation. The PO hash vector is a synthetic test fixture, not supplier evidence. No independent test execution is claimed. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Source proposal: [F07 PO & Approvals controlled delta](F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md).

### F07 Stage 1 final focused acceptance corrections (2026-12-09)

This local correction pass starts from independent review baseline `3670102089018e8963920fe2c82aaafb9c07ef2b`; it does not reopen the accepted distributor foundation or alter the accepted D-F14-PROC-01/02 and D-F07-03 contracts. DR-F07-PROC-001 remains the authority. No schema, route, permission, OpenAPI operation, business policy, or production grant changed. The new distributor-terms UI uses only existing F14-034/F07-003/004/F07-002/F14-036 capabilities.

| Command / case | Actual local result |
|---|---|
| `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php --display-errors` on the verified disposable MySQL profile | PASS: 11 tests, 364 assertions. In addition to previous quote/evidence contract and independent-process races: scanner unavailable/rejected and malformed PDF cause no evidence/stage/receipt/audit/blob; corrupt bytes and missing accepted bytes produce no successful content; injected audit failures roll back staging, distributor initial binding, and quote binding/consumption/idempotency. The missing-object path is normalized to a no-detail 503. |
| Full `php artisan test --display-errors` on verified disposable MySQL 8.4.13, loopback 3316, `dental_shop_test`/`dental_test`, strict SQL mode, `APP_ENV=testing`, synthetic identity, separate outside-repo private roots for procurement and catalog | PASS: 99 tests total, 98 passed, 1 Firebase emulator skip, 2,495 assertions. This run includes the existing independent PHP-process same-key upload and competing stage-consumption races. |
| MySQL migration rehearsals | NOT REPEATED: no schema/migration changed; carry forward exact earlier clean install, populated upgrade, constraints and populated rollback refusal from the preceding 2026-12-09 evidence. |
| `npm test -- --reporter=dot` in `admin-web` | PASS: 8 files, 101 tests. Includes distributor initial terms create/edit/download with exact grants, quote success/definitive-rejection unlock, list-refresh failure, same-key upload retry across 503/cancellation/malformed 2xx, native input reset, late prior-principal response suppression, and same-session grant loss/restoration retaining the exact uncertain quotation intent. |
| `npm run lint`, `npm run typecheck`, `npm run format:check`, `npm run build` | PASS. Existing Rollup notices remain limited to installed Zod pure-annotation comments; bundle 497.67 kB JS / 157.41 kB gzip. |
| `php -l app/Catalog/CatalogPrivateStorage.php`; `php -l tests/Feature/ProcurementQuotesMySqlTest.php`; `vendor/bin/pint --test` on both changed PHP files | PASS, no syntax/style errors. |

Earlier failures during test development were not reported as passes: one missing-object assertion first observed a generic 500 and prompted the safe storage failure normalization; a test-only audit hook initially leaked across test operations and was replaced with a one-shot fault hook. A full-suite run using the same private root for catalog and procurement produced unrelated F02/catalog profile failures; the final full run used separate roots and passed. The disposable database was checked back to zero owner-bootstrap rows after those exploratory failures. Remaining task-specific cases NOT RUN include deterministic authorization revocation exactly during the file-read barrier, injected idempotency-receipt completion failure, uncertain database commit/crash recovery and independent execution/CI. Existing request-time reauthorization, audit-failure rollback, MySQL process races and prior test evidence remain distinct. Operational access/proxy log redaction and live storage/scanner assurance are not established.

PROC-R01-C and PROC-R05-C/D/E are corrected locally and submitted for independent review, not self-accepted. R01-C is optional initial binding only: no existing evidence replacement/clear, new route, or grant. Browser/rendered screenshots remain NOT RUN under root AGENTS automated-check-only instruction. DEP-017, DEP-033, all operational gates, CAT-B02, and F02-API-015/022/023 dispositions are unchanged.

Documentation verification after this addendum: `python docs/audit/validate_docs.py` exit 0 with seven inherited F01 FR-ACC-005/BR-069 literal differences; `python docs/audit/test_openapi_coverage.py` exit 0, 23 tests; `python docs/audit/validate_foundation.py` exit 0 with 1,171 local link targets / 178 Markdown files, 274 source operations, 144 requirements/rules, and 90 test references. Progressive OpenAPI design coverage remains 53/288; runtime coverage is not inferred and all listed release gates remain OPEN/BLOCKED. `git diff --check` exit 0 (only expected LF→CRLF working-copy notices on edited Admin Web files). The changed-diff secret-pattern scan returned 0 matches. Owner `storage/` remains untracked and excluded.

## F07 Stage 1 — controlled procurement evidence and quotes (2026-12-09)

**Authority:** owner approval DR-F07-PROC-001, verbatim statement and bounded scope at [the decision record](../governance/approvals/OWNER_DECISIONS_2026-12-09_F07_PROCUREMENT.md). **Submission status:** READY_FOR_REVIEW — bounded synthetic implementation. Previous independent source GREEN for F07-API-001..004 is recorded separately; no independent execution of this new slice is claimed.

### Local MySQL and Laravel

The test profile was verified before writes: Docker context `desktop-linux`; pinned `mysql:8.4` image digest `sha256:dda33f…`; MySQL 8.4.13; strict mode `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`; `dental_test` account on database `dental_shop_test` with no CREATE DATABASE privilege. Clean disposable container `dental-f07-proc-clean-20261209` (id `c31a57a5e40e…`) was labeled `codex.disposable=true`, `codex.scope=F07-PROC-001`, bound only to `127.0.0.1:3316`; populated upgrade container `dental-f07-proc-upgrade-20261209` (id `9eb22a161a49…`) used scope `F07-PROC-001-UPGRADE`, bound only to `127.0.0.1:3317`. Both were MySQL 8.4.13. A previously visible owner preview at 3309 was not accessed. Test roots were outside the repository; no owner DB or `storage/` file was used. The task-specific disposable containers remain available; no volume/container cleanup was performed.

| Check | Actual result |
| --- | --- |
| Clean `php artisan migrate --force` on isolated 3316 | PASS, all 9 registered migrations including the quote/staging migration. |
| Populated upgrade on isolated 3317 from accepted identity/F02 A/B schema | PASS. Before/after counts for synthetic admin, role, assignment, owner bootstrap, session, audit, category, SKU, document evidence and pending distributor remained 1 each; role permissions remained `PERM-05`; no F07 grants were seeded. New migration applied through the actual registry. |
| New migration empty down then up on disposable upgrade schema | PASS. Empty down/up succeeded before a synthetic quote row was added. |
| Populated rollback guard | PASS as expected refusal: exit 1, `Procurement evidence and quote history prevent destructive rollback.` Quote and both tables remained. |
| MySQL constraints | PASS: restricted distributor/SKU/evidence deletes, negative cost, non-EGP currency and unsupported evidence type rejected; a `0.000001` EGP quote persisted exactly. Schema inspection confirmed unsigned BIGINT IDs, DECIMAL(18,6), the approved unique/composite indexes, FKs and CHECK constraints. |
| Focused `php artisan test --filter=ProcurementQuotesMySqlTest --display-errors` (3316) | PASS: 3 tests, 113 assertions. Covers typed private staging/replay, quote binding/consumption, exact cost string, pending distributor unchanged, paging/detail/compare unknown, private download headers, invalid fields/queries, denied F07-005 and unauthorized evidence binding. An independent two-process same-key quote create verified one quote row, one idempotency record and one audit event. |
| Full `php artisan test --display-errors` (3316, `APP_ENV=testing`, `ADMIN_IDENTITY_ENABLED=true`, `DENTAL_MYSQL_TEST=1`) | PASS: 91 tests, 90 passed, 1 Firebase Auth Emulator skip, 2,244 assertions. This is the final run after adding the independent quote race and applying Pint. `CATALOG_PRIVATE_ROOT` and `PROCUREMENT_TEST_PRIVATE_ROOT` pointed outside the repository. |
| `php artisan route:list --path=procurement-evidence` and `--path=distributor-quotes` | PASS: exactly seven registrations (F14-034/035/036 and F07-006/007/008/009), within the existing synthetic-enabled route group; `/compare` precedes `/{id}`. F07-005 is absent. |

**Concurrency limitation:** duplicate quote creation was raced with independent PHP processes/connections. Independent-process duplicate upload/replay and two-parent consumption of one evidence stage were not run. Prior F07 distributor process-race evidence is separate and is not substituted. Scanner and storage integration are synthetic only; production scanner/storage assurance and any expiry deletion are NOT RUN/not authorized.

### Admin Web and static checks

| Command | Actual result |
| --- | --- |
| `npm test -- --run src/features/purchasing/DistributorQuotePanel.test.tsx` | PASS: 1 file, 3 tests, including detail-only grant path. |
| `npm test -- --reporter=dot` | PASS: 8 files, 93 tests. |
| `npm run lint` | PASS, exit 0. |
| `npm run typecheck` | PASS, exit 0. |
| `npm run format:check` | PASS after Prettier corrected the newly added test file; first check identified only that formatting issue. |
| `npm run build` | PASS. Vite reported existing Rollup pure-annotation notices in installed Zod files; bundle 497.67 kB JS / 157.41 kB gzip. |
| `php -l` on new Laravel controller/service/migration files | PASS, no syntax errors. |
| `vendor/bin/pint --test` on changed Laravel files | PASS after Pint applied formatting to four changed files; no behavior changes intended. |
| `python docs/audit/test_openapi_coverage.py` | PASS: 23 tests. Progressive design coverage is 53/288; incomplete paths and release gates remain explicitly OPEN/BLOCKED. |
| `python docs/audit/validate_foundation.py` | PASS: 1,168 local links across 178 Markdown files; 274 source operations, 144 requirement/rule references, 90 test references; expected release-gate output remains OPEN/BLOCKED. |
| `python docs/audit/validate_docs.py` | PASS; seven inherited F01 FR-ACC-005/BR-069 literal differences remain unchanged. |
| `git diff --check` | PASS; Git emitted only line-ending conversion notices for two existing identity files. |

### Not run and scope retained

Independent-process upload replay and double-consume races, production storage/scanner, actual rendered browser/device screenshots, CI, independent test execution, Customer Web, Flutter, deployment and live integrations are **NOT RUN**. Root AGENTS.md requires automated checks instead of browser test journeys; therefore no rendered or WCAG claim is made. No F07-005, PO, F06, later F07, production grant, retention/deletion or comparison criterion is implemented. DEP-017, DEP-033 and all operational gates remain OPEN; CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy BLOCKED.

### Focused procurement correction evidence at reviewed baseline 96d8a1e (2026-12-09)

This addendum supersedes the preceding upload/double-consume NOT RUN statements only for the synthetic concurrency cases explicitly listed below. Prior database migration results carry forward because this correction changed no migration/schema. MySQL was the verified disposable 8.4.13 instance dental-f07-proc-clean-20261209, label codex.disposable=true, scope F07-PROC-001, loopback port 3316, dental_shop_test / dental_test; strict SQL mode was verified before test writes. Private test files remained under the task-specific temp root outside the repository. Owner storage/, owner database and preview 3309 were not accessed.

| Command / case | Result |
|---|---|
| `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php` (explicit verified MySQL 8.4 profile, loopback 3316) | PASS: 9 focused tests, 287 assertions. Actual MySQL HTTP and persisted effects cover UTC timestamps, expired metadata/query rejection, expiry denial after session renewal with bytes retained, distributor terms FK/stage/detail/download headers and same-ID PATCH no-op, denied wrong-type/missing-grant bindings, duplicate evidence-ID rejection, correct distinct quote evidence types, reversed types, invalid second evidence, typed quote save, replay, compare labels and private content. |
| Independent PHP workers: same F14-034 key/file/type | PASS: two processes, separate MySQL connections; both HTTP results 201, same evidence ID, exactly one initial handle, evidence row, stage, idempotency receipt and audit; exactly one accepted private blob with matching SHA-256. Changed bytes under the same key returned 409 with no second accepted blob/evidence. |
| Independent PHP workers: two F07-008 parents consume one staged quote_terms ID | PASS: separate processes/connections; one 201 and one 404, one quote FK, consumed stage, one quote audit and one completed idempotency row. |
| `php artisan test --display-errors` with the verified 3316 synthetic profile | PASS: 97 tests, 96 passed, one Firebase Auth Emulator skip, 2,418 assertions. Run after the final source/test corrections; full run was local, not independent execution or CI. |
| npm test -- --run in Admin Web | PASS: 8 files, 94 tests. Includes exact same-key/body quotation retry after HTTP 503 and full quote detail-only behavior. |
| npm run lint, npm run typecheck, npm run build | PASS. Build retains upstream Rollup pure-annotation notices from installed Zod; output 497.67 kB JS / 157.41 kB gzip. |
| npx prettier --write on the changed DistributorQuotePanel source/test, then npm run format:check | PASS after the final formatting correction. |
| Changed PHP php -l and vendor/bin/pint --test | PASS after applying Pint to the changed controller, test and worker files. |
| python docs/audit/test_openapi_coverage.py; python -m openapi_spec_validator docs/architecture/openapi-draft.json | PASS: 23 tests; OpenAPI 3.1 draft valid. |
| python docs/audit/validate_docs.py; python docs/audit/validate_foundation.py | PASS. Docs validator reports seven inherited F01 FR-ACC-005/BR-069 literal differences; no F01 content changed. Final foundation validation after documentation updates: 1,169 local links / 178 Markdown files, 274 operations, 144 requirement/rule references and 90 test references; expected release gates remain OPEN/BLOCKED. |

### PROC-R01..R05 limits that remain

- No distributor-terms upload/attachment journey was added to the distributor Admin Web panel; backend path is covered but that consumer is not.
- The process races above do not establish scanner/storage operational readiness. Scanner outage, corrupt stored bytes, injected audit/receipt failure, uncertain commit reconciliation and every actor/session-revocation permutation were not all executed.
- The Admin Web suite does not individually exercise every deferred upload 5xx, file-switch, unmount, principal-switch and relevant-grant-loss race. The 503 quotation retry test proves exact original key/body reuse.
- Rendered browser/device evidence is NOT RUN under root AGENTS.md; no visual/WCAG claim. CI and independent execution are NOT RUN.

These test results do not mean PROC-R01..R05 are independently accepted. The bounded change remains READY_FOR_REVIEW. No migration or route changed in this correction. DEP-017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

## 2026-12-05 — FOUNDATION-01

Environment: Windows, PHP 8.3.36, Composer 2, Node 24.12.0, npm 11.8.0, Python 3.10 and isolated MySQL 8.4. The [status](PROJECT_STATUS.md) records the Git identity available for this run.

| Result | Command or check | Observed evidence |
| --- | --- | --- |
| PASS | Backend `composer install --no-interaction --prefer-dist` | Existing lock accepted. Composer completed package discovery. |
| PASS | Backend `composer validate`, `composer check-platform-reqs`, `composer audit` | Manifest and platform passed. No advisories. |
| FAIL | Backend `composer validate --strict` | Existing exact Laravel pin produces a Composer advisory and strict mode exits 1. The manifest and lock are consistent. The pin was retained. |
| PASS | Backend `php vendor/bin/pint --test` | Formatting passed after targeted fixes. |
| PASS | `DENTAL_MYSQL_TEST=1 php artisan test` in backend | 15 tests, 53 assertions, including localized API failure envelopes, preserved headers, framework CSRF bootstrap, and isolated MySQL integrity. |
| PASS | `docker compose -f compose.foundation.yml config --quiet` and `docker compose -f compose.foundation.yml up -d --wait --wait-timeout 100 testing` | Compose validated. Test service healthy on loopback. |
| PASS | Backend `DENTAL_MYSQL_TEST=1 php artisan test --filter MySqlFoundationTest` | One test and eight assertions. Independent connections, UTC, strict mode, MySQL 8.4, CHECK enforcement, row lock contention and rollback. |
| PASS | Backend `php artisan route:list --json` | Framework routes `/up` and `/sanctum/csrf-cookie`. Zero business routes. |
| PASS | Both web apps `npm ci` and `npm audit` | Independent locks install. Zero reported vulnerabilities. The first generated locks needed a second `npm install --package-lock-only` resolution pass before `npm ci` accepted AJV dependencies. |
| PASS | Both web apps `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test`, `npm run build` | Five Vitest tests per app. Both builds succeeded with upstream Zod annotation warnings. |
| PASS | Local Node HTTP probe using each actual Vite configuration and a synthetic upstream | Both proxies forwarded the exact CSRF bootstrap path and API v1 fixture. An unrelated Sanctum path did not reach the upstream. |
| PASS | `npx playwright install --only-shell chromium` and both web apps `npm run test:e2e` | One smoke passed per app using the required Chromium headless revision 1255 and the repository Playwright configurations. Initial runs failed because the required revision was absent. The first full browser download timed out, and the headless-only install succeeded. |
| PASS | Both web apps `npx playwright test --config=<temporary configuration>` | One shell smoke per app using the preinstalled Chromium headless revision 1248 through an explicit executable override. The project configuration is unchanged. |
| PASS | `python docs/audit/validate_foundation.py` | 274 canonical operation rows, 144 requirements and rules, 90 source tests, 158 checklist records, 40 scenarios, 41 gate references, agent inventory, 565 local links across 152 Markdown files, and the original S01 digest. The validation also passed from an index-only checkout. |
| PASS | `python docs/audit/validate_docs.py` on an isolated staged snapshot | Historical preservation checks passed, including archived tooling hashes and local navigation. |
| FAIL | `python docs/audit/validate_business_baseline.py` on an isolated staged snapshot | The legacy business-only export filter rejected monorepo links under `exported_navigation_targets_and_anchors`. The active repository links passed foundation validation. |
| PASS | `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | OpenAPI 3.1 draft structure and shared schemas valid. Zero operation paths. |
| BLOCKED | Full OpenAPI operation and DTO validation | S02-V03 remains open. The canonical operation registry is available as source evidence. |
| PASS | Parse `.github/workflows/foundation.yml` and inspect its references | Workflow YAML and backend, web and contract job definitions checked. Referenced local checks ran as recorded here. |
| PASS | `git check-ignore -v`, `git add -n --all`, `git ls-files --stage`, and isolated `git checkout-index --all` | Staged snapshot includes the three locks, workflow, source and documentation. Local variables, generated dependencies, delivery exports and nested Flutter are excluded. Zero Gitlinks. |
| PASS | `git diff --cached --check` on maintained application, workflow and documentation paths | Targeted check passed. |
| FAIL | `git -c core.whitespace=cr-at-eol diff --cached --check` over the full unborn baseline | 99 existing whitespace findings in 28 retained source documents. Original evidence and Markdown hard breaks were preserved. |
| PASS | Pattern and inventory scan of staged Git blobs with Python, ZIP recursion and PDF text and attachments | No matches for common key, token, credential and dump patterns. Scanned 335 staged files and four prior local exports, covering 22,365 nested archive members and 79 PDFs. The previous exports are excluded from Git. |
| NOT RUN | GitHub Actions, PHP 8.4 and Flutter tests | Remote and baseline authorization are pending. Local PHP is 8.3.36. Flutter belongs to the independent checkout. |
| N/A | Business API acceptance and provider sandbox tests | No F01–F14 operations or provider adapters were implemented in this task. Review the [existing gates](../governance/foundation-registers.md) before scheduling affected work. |

The React unit tests use synthetic MSW fixtures. Local checks cover shared mechanics. Live customer/admin cookie isolation, session transitions and the Flutter consumer contract require separate evidence under the affected gates.

## FOUNDATION-02 — Verified remote baseline

[Foundation run 47522894299](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47522894299) for `9a828daa6db8f5cddc33846fe0745cbe20495410` completed successfully. PASS: backend PHP 8.3.36 and 8.4 with isolated MySQL integration, customer-web and admin-web including Playwright, and contracts. This completes the pending baseline remote and PHP 8.4 checks above.

## FOUNDATION-03 — Correction branch

| Result | Command or check | Observed evidence |
| --- | --- | --- |
| PASS | `php vendor/bin/pint --test`; `DENTAL_MYSQL_TEST=1 php artisan test` | Pint passed. 15 tests, 53 assertions on local PHP 8.3.36. |
| PASS | `docker compose -f compose.foundation.yml up -d --wait --wait-timeout 100 testing`; `DENTAL_MYSQL_TEST=1 php artisan test --filter MySqlFoundationTest` | Dedicated real MySQL service healthy, 1 test and 8 assertions. Service stopped after verification. |
| PASS | Both apps: `npm ci`, `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test`, `npm run build`, `npm run test:e2e` | 13 tests per app and one Playwright smoke per app with pinned Chromium. Clean installs reported no vulnerabilities. Existing ESLint deprecation and Zod Rollup warnings remained. |
| PASS | `python docs/audit/validate_foundation.py`, `python docs/audit/test_openapi_coverage.py`, `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | Canonical registry parity, local documentation and agent references, six fixtures, and valid OpenAPI structure. Design coverage 2/274, both authored operations gated for release. |
| PASS | Staged Git diff and recursive secret-pattern scan | Scope and ignored paths checked. No credential or database dump signatures in the staged snapshot. |
| BLOCKED | GitHub protected-main API | main is unprotected. Private-repository controls returned HTTP 403 under the current plan. |
| NOT RUN | F14/F01 business acceptance, actual session isolation, Flutter consumer fixtures | Preparation only. CSRF shell and foundation checks supply no session isolation evidence. |

Use the GitHub PR checks for the latest remote results associated with the correction branch SHA.

## FOUNDATION-04 — Workflow and pre-integration checks

- PASS — The reviewed FOUNDATION-03 commit was merged as `da8bca49a19162df4ff5a1e4a250577d9c887dcf` and local main was fast-forwarded. All five jobs in [Foundation run 47526380445](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47526380445) passed.
- PASS — The Flutter recovery ZIP was read-tested and restored outside the repository. Restored SHA-256 hashes, HEAD, refs and full Git status matched; `git fsck --full --no-dangling` and `git bundle verify` passed. Historical and snapshot scans found no matches for checked key, credential, dump and sensitive file patterns across seven commits and 322 source candidates.
- PASS — In a separate snapshot, `flutter --version`, `dart --version` and `flutter doctor -v` confirmed Flutter 3.47.0, Dart 3.13.0 and an available Android toolchain.
- FAIL (pre-existing) — `flutter pub get --enforce-lockfile` exited 65 before any import. The current `pubspec.yaml` package name `customer-mobile` contains a hyphen and is rejected as a Dart identifier. This file is preserved. Dependency resolution and publish eligibility remain blocked.

## FOUNDATION-04 — Package correction and integration verification

The owner authorized the minimal Dart rename. The six changed mobile files are `pubspec.yaml`, `lib/main.dart`, `test/auth_models_test.dart`, `test/cache/app_cache_consumer_test.dart`, `test/cache/cache_policy_test.dart` and `docs/superpowers/specs/2026-08-03-base-intro-auth-design.md`. Verification ran on a separate snapshot.

| Result | Command or check | Observed evidence |
| --- | --- | --- |
| PASS | Working-tree and candidate comparison | All 322 restored source hashes verified against the recovery manifest. The 320-file candidate has 314 byte-identical files including all 54 agent files and the lockfile. Existing display names, platform identifiers and in-progress user edits were preserved. The prior candidate excludes the local editor settings and generated Gradle HTML report. Both remain in the source checkout and historical Git objects. |
| PASS | `git bundle verify`, `git fsck --full --no-dangling`, candidate tree and parent inspection | The verified bundle includes the nested refs and complete seven-commit history at `154ca1f383e8ca903fbcc2e6d8dc8b756078962f`. The prepared local merge `147adc4e60fd8d1dc480c6dd539e0eb9f66cc9db` has the reviewed root main and original Flutter HEAD as its two parents and carries `customer-mobile/` as a tree. The recovery artifacts and prepared merge were preserved. The six corrections are local working-tree edits. |
| PASS | Secret-pattern and size scan | Scanned all seven Flutter commits (346 historical blob/path pairs) and 320 corrected snapshot files for credential signatures, sensitive filenames, database dumps and files at or above 50 MiB. The scan found zero matches. Largest files were 138,564 bytes in history and 91,748 bytes in the candidate snapshot. |
| FAIL | `flutter pub get --enforce-lockfile` | Flutter 3.47.0 passed the Dart package-name check, then exited 65 with seven required version changes: characters, intl, matcher, material_color_utilities, meta, test_api and vector_math. Flutter 3.44.0 also failed strict resolution, requiring five changes: characters, matcher, material_color_utilities, meta and test_api. Lock SHA-256 remains `225a916a1af8b1037a6126d6ad148a965fd6a3a96866afc6d53c78c69551db46`. The declared dependency versions and locked graph are preserved. Runtime resolution of that graph remains unverified. |
| FAIL | `flutter analyze --no-pub` | 3,230 diagnostics, identical to the prior attempt after normalizing the checkout path and package name. Dependencies were unresolved in both attempts. A clean dependency-backed analysis is still required. |
| BLOCKED | `flutter test --no-pub` | Flutter could not resolve `flutter_test` or `test` without the generated package configuration. No tests ran. |
| BLOCKED | `flutter build bundle --no-pub` | Missing `.dart_tool/package_config.json`. |
| FAIL | `flutter build apk --debug --no-pub` | Gradle `assembleDebug` exited 1 while applying the Flutter plugin. The existing Gradle wrapper is 8.12.0 and Flutter 3.47.0 requires at least 8.14.0. |
| NOT RUN | iOS build | Windows Flutter does not expose the iOS build subcommand. |
| PASS | GitHub Actions on reviewed main | [Run 47528187474](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47528187474) passed contracts, both web apps and both backend PHP jobs for `6aee5148b811562beec560e0dcfc150f7cf34b4d`. |
| PASS | `python docs/audit/validate_foundation.py`, `python docs/audit/test_openapi_coverage.py`, and Git whitespace checks | Foundation validation passed and all six existing contract-validator tests passed. |
| NOT RUN | GitHub Actions on integrated main | Publication requires successful Flutter checks. Main remains at the reviewed SHA. |

The Android checkout already declares `com.example.customer-mobile` in the application ID and namespace and uses a hyphenated Kotlin package declaration. The Dart correction preserves all three. Identity and API consumer validation, including FA-11 through FA-14, remains open.

## FOUNDATION-04 — Toolchain stabilization

The owner authorized minimum toolchain, lock and build changes while requiring the application ID and signing identity to be preserved. The independent checkout and recovery candidate remain intact. The stabilized source and local evidence were saved separately in `dental-foundation-04-stabilization-44451bae` alongside the monorepo.

| Check | Observed evidence |
| --- | --- |
| Flutter 3.35.4 and Dart 3.9.2 historical comparison | Existing lock reproduced with strict resolution before any version changes. Normal resolution and repeated strict resolution passed, analysis reported no issues, and 27 tests passed. The SDK inferred from the original lock is older than the Android toolchain needed by the existing SDK 37 plugin. |
| `flutter doctor -v` | PASS with Flutter 3.44.0 first on PATH. Android SDK 37.0.0 and Temurin JDK 17.0.19+10 were detected. |
| `flutter pub get` and `flutter pub get --enforce-lockfile` | PASS with the candidate lock under Flutter 3.44.0. The recorded graph contains 207 nodes including the application. No direct dependency or manifest constraint changed in this stabilization pass. |
| `flutter analyze --suggestions` | PASS. Flutter reported the original AGP 8.9.1 and Kotlin 2.1.0 incompatible. The candidate pairing of Gradle 9.5.0, AGP 9.1.1, Kotlin 2.4.0 and Java 17 passed the compatibility check. |
| `flutter analyze` | PASS, no issues found after dependency resolution. No Dart source fixes were needed beyond the prior package rename. |
| `flutter test` | PASS, 27 tests in the resolved Flutter 3.44.0 environment. |
| Android namespace and application ID | The original Android build failed on the invalid namespace. After the namespace correction, `:app:processDebugMainManifest --offline` passed. SDK 37 AAPT2 rejected the actual merged manifest with exit 1 because its application ID `com.example.customer-mobile` is invalid. The historical ID `com.example.almasader_base` passed the isolated package-name control with exit 0. [Android application ID rules](https://developer.android.com/build/configure-app-module). |
| `flutter build apk --debug` | FAIL. The same-drive retry passed Gradle script configuration and entered Android build tasks without the earlier cross-drive errors. It produced no APK and exited 1 after the isolated Gradle daemon was stopped at 419.6 seconds during stalled Maven artifact retrieval. The independent SDK 37 AAPT2 check also rejected the application ID as a manifest package override. |
| Android retries | AGP 9 and Kotlin 2.4 exposed legacy script APIs. Migrating the app to the public application extension and `compilerOptions` cleared script configuration. A subsequent JVM native-memory crash was addressed with a local two-worker, 2.5 GiB Gradle run. That run exposed Kotlin incremental cache failures because the project and package cache were on different Windows drives. A strict Pub run passed again with all hosted packages on the same drive as the candidate. The lock hash remained identical. |
| iOS build | Deferred to macOS. |
| GitHub Actions | All five jobs remain green for reviewed main SHA `6aee5148b811562beec560e0dcfc150f7cf34b4d`. Integrated main CI is pending publication. [Foundation run 47528187474](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47528187474). |

The five lock changes are Flutter SDK transitive pins. The framework pins `characters` **1.4.0 → 1.4.1**, `material_color_utilities` **0.11.1 → 0.13.0** and `meta` **1.16.0 → 1.18.0**. The bundled test SDK pins `matcher` **0.12.17 → 0.12.19** and `test_api` **0.7.6 → 0.7.11**. The generated lock records a Dart floor of `>=3.10.0-0 <4.0.0`. No overrides or upgrades to direct Dart dependencies were introduced. Candidate lock SHA-256 is `cd0b31c34adfba90811b931e30d17e07f9ab804b196ed3130055e3ebb0340a29`.

The Android candidate updates the Gradle wrapper, AGP and Kotlin versions, uses AGP’s public application extension and Kotlin `compilerOptions`, sets `compileSdk = 37` for `permission_handler_android` and enables core library desugaring with Java/Kotlin target 17 for `flutter_local_notifications`. It restores the historical Kotlin package in `MainActivity.kt` and the matching namespace in `android/app/build.gradle.kts`. Flutter generates `android.newDsl=false` and `android.builtInKotlin=false` for the existing third-party plugins during the AGP 9 transition. [Flutter migration guide](https://docs.flutter.dev/release/breaking-changes/migrate-to-built-in-kotlin/for-app-developers). The application ID remains verbatim. [Android plugin compatibility](https://developer.android.com/build/releases/about-agp) · [Notification plugin setup](https://pub.dev/packages/flutter_local_notifications/versions/20.1.0).

The prior package rename remains in `pubspec.yaml`, `lib/main.dart`, three tests and the mobile design document. The 320-file candidate scan and the full seven-commit history scan found no matching secret patterns, sensitive files, dumps or files at or above 50 MiB across 346 historical blob/path pairs. The candidate inventory identifies all 12 changed files, including the six prior Dart rename files, five Android files and the lockfile. All 54 mobile agent files are byte-identical. The candidate inventory allowlists those 320 source files and excludes build outputs, package caches, logs and local Android configuration. The original seven-commit history and 320-file integration inventory remain intact. No business feature or API gates were closed.

## FOUNDATION-04 — Android identity and integration

Public Google Play returned HTTP 404 for the two previous IDs and the approved ID. No GitHub releases were listed for either repository. Project inspection found Firebase placeholder configuration, a launcher-only intent filter, dynamic Play links and no tracked App Links association or signing credentials. Private Play Console or Firebase registrations were outside available access.

| Check | Observed evidence |
| --- | --- |
| Identity delta | `android/app/build.gradle.kts` sets the application ID and namespace to `com.dentalshop.customer`. `MainActivity.kt` moved from `com/example/almasader_base/` to `com/dentalshop/customer/` and declares the matching package. The relative `.MainActivity` manifest entry resolved to the approved fully qualified name. |
| Android build correction | `android/build.gradle.kts` applies existing Kotlin to the locked `file_picker` Android module. The first build found no `FilePickerPlugin` bytecode when the plugin assumed built-in Kotlin under AGP 9. The targeted configuration keeps the existing toolchain and dependency versions. |
| Flutter verification | Strict lock resolution and toolchain suggestions passed. Analysis reported zero issues. All 27 tests passed. |
| Android APK | Debug build passed. The merged manifest and APK badging both identify `com.dentalshop.customer`; APK badging reports `com.dentalshop.customer.MainActivity` as launcher. APK size 168826619 bytes, SHA-256 `c065095ef0cdf3847afb5a4f7aa4e6e3f3365a4add48d32ce4ac1c517bc67d49`. |
| Android smoke | PASS on the Pixel_9_Pro_XL AVD. ADB installed the APK, cold-launched MainActivity successfully, and verified that the application process remained alive. |
| iOS | Deferred to macOS. |
| Preservation | The merge retains original Flutter HEAD `154ca1f383e8ca903fbcc2e6d8dc8b756078962f` and all seven commits. The 320-file source snapshot has 54 byte-identical agent files. The original live checkout and recovery backups are retained outside the monorepo. |
| Snapshot checks | Imported history and staged source scanned for secrets, generated outputs and oversized files. The scan included 346 historical blob/path pairs, 657 tracked files and 7,726 archive members. The exact pre-existing local Compose password sample was confirmed synthetic and allowlisted by blob hash. Local dependency caches, build products and credentials are outside the tracked mobile tree. |

Relative to the preserved candidate, the exact mobile delta consists of `android/app/build.gradle.kts`, `android/build.gradle.kts`, `android/gradle.properties`, `android/gradle/wrapper/gradle-wrapper.properties`, `android/settings.gradle.kts`, the `MainActivity.kt` move from `com/example/almasader_base/` to `com/dentalshop/customer/`, `docs/superpowers/specs/2026-08-03-base-intro-auth-design.md`, `lib/main.dart`, `pubspec.yaml`, `pubspec.lock`, `test/auth_models_test.dart`, `test/cache/app_cache_consumer_test.dart` and `test/cache/cache_policy_test.dart`. The changed paths pass Git whitespace validation against the preserved candidate. Legacy whitespace in imported files was preserved. Existing identity, security and API consumer gates, including FA-11 through FA-14, remain open.

## IDENTITY-01 — local acceptance evidence

Baseline: `c6ed9152c3778a2ad36a102fc909a46729b42fe2`. GitHub Actions:
**NOT RUN by owner instruction**. No browser rounds were used.

| Check | Result |
| --- | --- |
| `python docs/audit/validate_foundation.py` | PASS. 274 registered operations, 2 authored identity contracts, both gated. |
| `python -m openapi_spec_validator docs/architecture/openapi-draft.json` (0.9.0) | PASS. |
| `python docs/audit/test_openapi_coverage.py` | PASS. 15 tests covering security alternatives, DTO constraints, response headers, error code and registry checks. |
| Local `actionlint` 1.7.7 and parsed dispatch scope evaluation | PASS. Only workflow_dispatch exists. All selects backend, web and contracts. Each individual selection enables exactly its named job. |
| `npm run lint`, `npm run typecheck`, `npm test` in both React apps | PASS for 13 discovered tests in each app. FA-24 later confirmed that these runs excluded `identity.test.ts`. |
| Prettier check of each changed React test | PASS. Repository-wide `npm run format:check` flagged the pre-existing, untouched `src/core/api/client.ts` and `src/core/api/client.test.tsx` in both apps. |
| Flutter 3.44.0 `flutter pub get --enforce-lockfile` | PASS with the existing lock. |
| Flutter 3.44.0 `flutter test --no-pub test/auth_models_test.dart` and `flutter test --no-pub` | PASS. 6 focused tests and 29 total tests. |
| Flutter 3.44.0 `flutter analyze --no-pub` | PASS. The initial pass found the legacy integer return type on the session getter. The final pass reported no issues after preserving the string ID through that getter. |
| `php artisan test --filter ApiExceptionTest` | PASS. 11 tests and 39 assertions. |
| `git -c core.whitespace=cr-at-eol diff --cached --check` and staged secret signature scan | PASS. Existing Flutter CRLF is preserved. |
| React production builds | NOT REQUIRED. Changes are limited to fixture tests and contributor documentation. |
| Android APK build | NOT REQUIRED. The Dart change is confined to DTO decoding and serialization. No native configuration, dependencies, build behavior or startup wiring changed. |
| Identity migrations, MySQL constraints, runtime session and authentication acceptance | NOT REQUIRED for this contract-only slice. Deferred to the affected authorized implementation. |

A preliminary Flutter 3.47 run resolved different transitive SDK pins. Restored
its generated changes and reran on the approved 3.44.0 toolchain.

FR-ACC-001/005 and FR-AUD-001/004 have synthetic projection and envelope
evidence. BR-069 and the relevant BR-056/057 scope are retained in the contracts.
AT-X11/X12 and AT-F01-API-005-01..06 / AT-F14-API-003-01..06 have partial
contract evidence only. Synthetic 401/403 responses do not verify runtime
credential rejection, session separation, CSRF, invalidation, MFA or grants.
DEP-017, DEP-018 and DEP-022 remain open.

## IDENTITY-01 — independent review correction evidence

Reviewed baseline: `73a9d3bb9269a0d3ea810aec501fcc099f317157`.
GitHub Actions: **NOT RUN**. Production builds and APK builds: **NOT REQUIRED**.
Changes affect test discovery, test fixtures, static contracts and Flutter model decoding.

| Check | Result |
| --- | --- |
| `npm test -- --reporter=verbose`, discovery fix only | PASS. The runs list `src/core/api/identity.test.ts` in each app. Customer Web 19, Admin Web 20. |
| `npm test -- --reporter=verbose`, final suites | PASS. Customer Web 21 across 3 files, including 8 identity tests. Admin Web 22 across 3 files, including 9 identity tests. Both runs explicitly list `src/core/api/identity.test.ts`. |
| `npm run lint`, `npm run typecheck`, and Prettier check of `vite.config.ts` and `src/core/api/identity.test.ts` in both apps | PASS. Prior app-wide formatting findings in untouched `client.ts` and `client.test.tsx` remain outside this correction. |
| `python docs/audit/validate_foundation.py` and `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS. The draft still covers 2 of 274 registered operations. Both remain release-gated. |
| `python docs/audit/test_openapi_coverage.py` | PASS. 21 tests, including targeted DTO, strong ETag, error, header and release metadata mutations. |
| Flutter 3.44.0 `flutter test --no-pub test/auth_models_test.dart` and `flutter test --no-pub` | PASS. 6 focused and 29 total. Strict decoder fixtures include missing keys and legacy-shaped payloads. |
| Flutter 3.44.0 `flutter analyze --no-pub` and SDK `dart format --output=none --set-exit-if-changed` on the two changed Dart files | PASS. Analyzer reported no issues. |
| `git -c core.whitespace=cr-at-eol diff --cached --check` and staged secret-signature scan | PASS. |

Flutter has no GET /me consumer. These tests cover model decoding only.
Runtime ETag binding, session isolation, authentication, MFA, authorization,
and DEP-017, DEP-018 and DEP-022 remain gated.


## IDENTITY-02 implementation verification

Approved design and implementation base:
`9c27afea225e99b1d1566111f474d0019cd352c7`. Verification used the isolated
synthetic MySQL 8.4 testing service at `127.0.0.1:3308/dental_shop_test`.
The working base, app environment and test-only opt-in were checked before
applying the admin migration. No deployment or real accounts were used.

| Command | Result |
| --- | --- |
| `python docs/audit/validate_foundation.py` | PASS. Historical 274 operations preserved, 9 approved additions, 23 authored of 283. Release gates retained. |
| `python -m openapi_spec_validator docs/architecture/openapi-draft.json` and `python docs/audit/test_openapi_coverage.py` | PASS. OpenAPI 3.1 validation and 21 contract regression tests. |
| `docker compose -f compose.foundation.yml up -d --wait --wait-timeout 100 testing` | PASS. Only the isolated testing service was started and became healthy. |
| Isolated `php artisan migrate --force`, then scoped `migrate:rollback --step=1 --path=database/migrations/2026_12_06_000003_create_admin_identity_tables.php --force`, and `migrate --force` | PASS. Created on the test baseline, verified zero admin rows before the rollback, and reapplied the migration. No rollback against other environments was attempted. |
| `php vendor/bin/pint --test` and full `php artisan test` with `DENTAL_MYSQL_TEST=1` | PASS. 30 tests and 404 assertions. |
| Default `php artisan route:list --path=admin`, then explicit testing opt-in | PASS. No matching routes in default configuration; 22 admin/framework routes in isolated mode. |
| Admin Web scoped Prettier, `npm run lint`, `npm run typecheck`, and `npm test` | PASS. 25 tests in 4 files, including the actual admin identity client and recovery-panel fixture. |
| Admin Web `npm run build` with `VITE_ADMIN_IDENTITY_ENABLED=true` | PASS. Existing Zod pure-annotation messages and a 507.05 kB chunk-size warning were reported. No unrelated application was built. |
| `git diff --cached --check` and staged signature scan | PASS. No whitespace failures or matches for common provider-token/private-key/URL credential signatures. |
| GitHub Actions, deployment and real-account/browser integration | NOT RUN. Owner requires local verification, and operational gates remain open. |

Laravel exercised real middleware/route dispatch and isolated MySQL, including
cookie and CSRF coexistence with the Laravel customer framework bootstrap in
one cookie jar, wrong admin bearer/customer-cookie and CSRF rejection,
scoped owner/staff access, password tail sensitivity beyond bcrypt-style
lengths, transactional bootstrap/audit rollback, independent competing MySQL
connections, activation reissue/replay, 24-hour activation/staff authorization,
2-minute challenges, 30-minute idle, 8-hour absolute, 60-minute MFA, five-minute
freshness and 10-minute restricted recovery limits. Ordinary and emergency
recovery, lost redemption response, consumed proof, cross-session TOTP reuse
and hold-aware audit disposal run with synthetic fixtures. The customer
principal, real application origins, browser session deployment and real
notification delivery remain outside this evidence. F14-API-013 remains gated
for unresolved grant mappings. Keep DEP-017/018 and applicable security and
integration evidence open for operational acceptance.


## IDENTITY-02 independent correction evidence

Reviewed implementation: `8ad832145dd328b171ed8ac3298d77a500d7db20`.
Independent review found changes required (FA-29–FA-35). The owner-approved
design and synthetic execution boundary remain in force.

| Check | Actual result |
| --- | --- |
| `python docs/audit/validate_foundation.py` and pinned `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS. Existing 274 baseline operations and nine controlled additions are identical to the reviewed registry. 23 of 283 authored operations. |
| `python docs/audit/test_openapi_coverage.py` | PASS. 23 tests covering operation-specific shapes and required headers, exact channels, receipt-only lookup metadata and gate mutations. |
| `php vendor/bin/pint --test`, isolated `php artisan migrate --force`, and `php artisan test` with `DENTAL_MYSQL_TEST=1` | PASS. Test migration was current. 35 tests and 494 assertions. Includes independently published RFC 6238 SHA-1 known answers, strict JSON, three password entry points, denied audit and retention/hold rollback, and replay after intervening state and revocation. |
| Admin Web changed-file Prettier, `npm run lint`, `npm run typecheck`, and `npm test` | PASS. 29 tests in five files. Fake-timer fixtures cover same-session revalidation, challenge expiry, stale callbacks, code acknowledgement and repeat submissions after ambiguous outcomes. |
| Admin Web `npm run build` with `VITE_ADMIN_IDENTITY_ENABLED=true` | PASS for the changed client boundary and UI. The synthetic chunk size warning remains (512.23 kB), along with two Zod pure-annotation warnings. No unrelated builds. |
| `git diff --cached --check` and staged secret signature scan | PASS. The credential screening corpus contains only local digests with verified bundle checksum and an upstream license notice. |
| GitHub Actions, deployment and real data | NOT RUN / NOT USED. Synthetic-only execution. |

The competing-connection tests exercise MySQL row/marker locking, rather than
two complete parallel HTTP requests. Replay and proof consumption run through
sequential actual Laravel requests. The tests with the shared cookie jar use
the framework customer CSRF bootstrap only; they do not establish browser,
deployed or authenticated customer isolation. F14-API-013 and operational
privacy/security gates remain open.

### IDENTITY-02 — final focused FA-29/FA-30 correction evidence

Reviewed base: `2616c868cf04b21987631409c850c898f4d2047a`. Corrections remain
synthetic-only and retain the accepted FA-31–FA-35 implementation and evidence.

| Command | Actual result |
| --- | --- |
| `npm ci` in `admin-web/` | PASS. 363 packages installed; audit reported zero vulnerabilities. npm reported the existing ESLint version deprecation notice. |
| `npm exec prettier -- --write src/features/identity/IdentityPanel.tsx src/features/identity/identityApi.ts src/features/identity/IdentityContinuity.test.tsx` | PASS. |
| `npm run lint` | PASS. |
| `npm run format:check` | PASS. All matched files formatted. |
| `npm run typecheck` | PASS. |
| `npm test` | PASS. 35 tests across five files, including delayed protected responses crossing MFA and fresh-MFA expiry; rotation receipt recovery with a re-entered password and original key; MFA step-up; and absent, denied and unresolved receipt outcomes. |
| `$env:VITE_ADMIN_IDENTITY_ENABLED='true'; npm run build` | PASS. Only Admin Web built. Existing Zod annotation notices and the 514.80 kB chunk-size warning remain. |
| GitHub Actions, deployment, real accounts and browser acceptance | NOT RUN / NOT USED. The synthetic boundary and operational gates remain in force. |

The rotation receipt intent stores only its idempotency key and principal, not
the submitted password. Receipt lookup resends the current password only after
the user enters it and uses the existing receipt-only request header. A 404
enables a distinct explicit replacement action; denied access and network or
contract failures retain the unresolved intent. FA-31–FA-35 remain accepted
within their independently reviewed synthetic scope. DEP-017, DEP-018,
DEP-022, F14-API-013 and other applicable operational gates remain open.

### IDENTITY-02 — FA-30 session-expiry follow-up

Owner-accepted base: `21a1934053d03c56137768438e458f92b0fd9515`.
This completes the tracked FA-30 follow-up before reusing the affected Admin
Web identity path. It is part of FA-30, not a separate correction round.

| Command | Actual result |
| --- | --- |
| `npm ci` in `admin-web/` | PASS. 363 packages installed; audit reported zero vulnerabilities. npm emitted the existing ESLint deprecation notice. |
| `npm exec prettier -- --write src/features/identity/IdentityPanel.tsx src/features/identity/IdentityContinuity.test.tsx` | PASS. |
| `npm run lint` | PASS. |
| `npm run format:check` | PASS. |
| `npm run typecheck` | PASS. |
| `npm test` | PASS. 37 tests across five files. Two new fake-timer regressions cover cancelled and late-success rotation outcomes after full session expiry, explicit login before the stale request settles, discarding one-time codes, and receipt lookup using the original key plus a newly entered password. |
| `$env:VITE_ADMIN_IDENTITY_ENABLED='true'; npm run build` | PASS. The Admin Web bundle built. Existing Zod annotation notices and the 515.79 kB chunk-size warning remain. |
| GitHub Actions, deployment, real accounts and browser acceptance | NOT RUN / NOT USED. Owner requires local-first checks; operational gates remain open. |

The component now records only the original receipt key and principal as safe
intent metadata when rotation begins. On complete session expiry it clears
protected state and permits login while preserving that metadata. Receipt
lookup remains unavailable until the user signs in again; it then requires a
freshly entered current password. A late response cannot restore one-time
recovery codes or clear a newer login's pending state. The response body and
submitted password are not retained.
The first new regression run exposed that expiry could happen before the
receipt outcome was recorded; the implementation was corrected and the final
37-test run passed.

### FA-30 — pending/busy after MFA or page-hide invalidation

Owner-requested follow-up after independent acceptance of
`78337067cc021e575c4b6ef0a4a21c6b3907207d`. Required regression: when the
request epoch is invalidated by MFA expiry or page hiding, `pending`/`busy`
must settle, the stale protected callback must remain discarded, and a later
valid session must not be blocked or cleared by the old request finalizer.

**Status: PASS LOCAL.** The Admin Web identity panel now releases only the
invalidated operation's pending state; stale callbacks remain ignored and an
old finalizer cannot clear a newer operation. The full Admin Web suite passed
41 tests across five files. Regressions cover MFA expiry, fresh-MFA expiry,
page hiding, stale success/failure, overlapping operations, receipt continuity,
and stale secret suppression. This resolves the tracked FA-30 correction for
synthetic scope, not independent review acceptance.

## IDENTITY-03 — implementation evidence

Environment: Windows 11 local workspace, synthetic credentials/data only.
Backend MySQL tests use isolated MySQL 8.4 on local test port 3308 and database
`dental_shop_test`; no provider credentials or real customer data are used.

| Check | Result |
| --- | --- |
| `DENTAL_MYSQL_TEST=1 php artisan test --filter=CustomerIdentityMySqlTest` (PowerShell: `$env:DENTAL_MYSQL_TEST='1'; php artisan test --filter=CustomerIdentityMySqlTest`) | PASS LOCAL. 8 tests, 88 assertions on actual MySQL. Covers schema constraints, fake identities, registration/profile, conflict, session exchange/logout isolation, identity sync, stale auth/profile ETag and provider outage cases included by the suite. No independent-connection concurrency test. |
| Customer Web `npm run test` | PASS LOCAL. 4 files, 22 tests after provider-conflict handling and email/password registration test. |
| Customer Web `npm run typecheck` / `npm run lint` | PASS LOCAL after the final customer identity UI changes. |
| Customer Web `npm run build` / `npm audit --omit=dev` | PASS LOCAL. Build completed; existing Zod annotation notices and 616.53 kB chunk warning remain. Production dependency audit reports zero vulnerabilities. |
| Admin Web `npm run test` | PASS LOCAL. 5 files, 41 tests, including FA-30 regressions. |
| Admin Web `npm run lint` / `npm run typecheck` / `npm run build` | Lint and typecheck PASS LOCAL; build PASS LOCAL with existing Zod notices and 492.89 kB bundle. |
| Flutter `flutter test` | PASS LOCAL. 33 tests after profile identity settings and opaque ETag handling changes. |
| Flutter `flutter analyze` | PASS LOCAL. `No issues found!` (80.3 seconds). The analyzer's generated platform/build exclusions in `analysis_options.yaml` were restored. |
| Firebase Auth Emulator — `firebase emulators:start --only auth --project demo-dental-shop --non-interactive`, then `$env:DENTAL_FIREBASE_AUTH_EMULATOR='1'; $env:FIREBASE_AUTH_EMULATOR_HOST='127.0.0.1:9099'; php artisan test --filter=CustomerFirebaseAuthEmulatorTest` | PASS LOCAL. 1 test, 7 assertions: synthetic email/password identity, verified email, ID Token, Session Cookie, disabled-user rejection. This does not prove production signing, provider behavior, Google OAuth, or production revocation. |
| `composer validate --strict` | PASS with warning: existing exact `laravel/framework` constraint `13.45.0`; lock is current. |
| `composer audit` / `composer check-platform-reqs` | PASS LOCAL. No advisories; PHP 8.3.36/platform requirements pass. |
| Android debug Gradle build — `android/gradlew.bat assembleDebug --no-daemon --max-workers=1 -Pkotlin.compiler.execution.strategy=in-process -Pkotlin.incremental=false` | PASS LOCAL. Final `BUILD SUCCESSFUL` in 2m 13s after all Flutter identity changes. Existing AGP/Kotlin plugin deprecation warnings remain. This is a synthetic debug build, not a signed release or device acceptance. |
| Full Laravel `php artisan test` without gated integration env | PASS LOCAL. 44 tests discovered: 15 passed, 29 skipped (MySQL and Auth Emulator suites require their explicit isolated environment flags), 51 assertions. |
| Actual Google OAuth, email delivery, browser/device integration, production security, CI/GitHub Actions, deployment | NOT RUN / NOT AUTHORIZED. |
| `python docs/audit/validate_foundation.py` and `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS LOCAL. 650 local Markdown links, 274 source operations, 144 requirement/rule references, and 90 test references validate; OpenAPI draft is valid. Current design coverage is 27/284 operations defined, 257 incomplete (67 carry the S02 G flag); runtime coverage is not measured. Release gates remain OPEN. |

The fake verifier is test-only and Firebase runtime configuration fails closed
when absent. Passing fake-verifier or MySQL tests is not evidence of Firebase
signature verification against production keys, provider behavior, email
delivery, Google OAuth, deployed cookie topology, or production revocation.

### IDENTITY-03 — consolidated completion/correction cycle (2026-12-06)

Repository reference: `343cb623b874c728e4139da04c458d78bb186901` on `main`.
The following evidence is synthetic and local. It does not close provider,
privacy, topology, operational or deployment gates.

| Command / scenario | Actual result |
| --- | --- |
| `$env:APP_ENV='testing'; $env:ADMIN_IDENTITY_ENABLED='true'; $env:DB_CONNECTION='mysql'; ...; $env:DENTAL_MYSQL_TEST='1'; php artisan test --filter='CustomerIdentityMySqlTest|AdminIdentityMySqlTest'` against isolated MySQL 8.4 at `127.0.0.1:3308/dental_shop_test` | PASS LOCAL. 43 tests, 742 assertions. Customer subset: 23 tests / 267 assertions; Admin subset: 20 tests / 475 assertions. Covers routed CSRF 204/origin/no-store, bound CSRF restoration/rotation and stale-session cookie clearing, seven-day absolute cookie/server deadline, identity sync, cutoff boundary and lock-time invalidation, duplicate/replay/idempotency, rollback on audit failure, case-sensitive UID mapping, shared mobile, and independent-connection races for same key/same UID, same UID with distinct keys, changed payload conflicts, canonical-email conflict across UIDs, and shared-mobile customers. Server isolation creates a real synthetic Firebase-backed customer Web session and Admin password/TOTP session together, verifies each principal projection, denies crossed credentials, and verifies each logout leaves the other session usable. This is server-level HTTP integration, not browser-topology evidence. |
| `$env:FIREBASE_AUTH_EMULATOR_HOST='127.0.0.1:9099'; $env:DENTAL_FIREBASE_AUTH_EMULATOR='1'; php artisan test --filter=CustomerFirebaseAuthEmulatorTest` | PASS LOCAL. 1 test, 7 assertions against Auth Emulator. Covers synthetic email/password identity, verified state, ID Token, Session Cookie and disabled identity rejection. Does not cover FlutterFire native journeys, recovery/linking/email-change, Google OAuth, email delivery or production signature/revocation behavior. |
| `php vendor/bin/pint <changed backend PHP files>`; `php vendor/bin/pint --test` | PASS LOCAL after formatting. |
| `composer validate --no-check-publish`; `composer check-platform-reqs`; `composer audit` | PASS LOCAL. Composer manifest valid with the existing exact Laravel version constraint warning; PHP 8.3.36 platform requirements pass; no reported dependency advisories. |
| Customer Web `npm run lint`, `npm run typecheck`, `npm test -- --run`, `npm run build` | PASS LOCAL. 5 test files / 24 tests pass, including deferred stale logout and `/me` responses after a newer customer state. Build passes with existing Zod annotation notices and a 617.34 kB chunk warning. No browser E2E was run. |
| Flutter `dart format`, `flutter analyze`, and `flutter test` | PASS LOCAL. Analyzer: no issues found (108.2 seconds); 37 tests pass, including deterministic Cubit stale success/failure after logout/new auth, identity-sync recovery state, and transient Firebase network classification. The analyzer's generated platform exclusions in `analysis_options.yaml` were restored. |
| Android `cd customer-mobile/android; .\gradlew.bat assembleDebug --no-daemon --max-workers=1 '-Pkotlin.compiler.execution.strategy=in-process' '-Pkotlin.incremental=false'` | PASS LOCAL. `BUILD SUCCESSFUL` in 2m 57s; synthetic debug build only. Existing Android Gradle Plugin/Kotlin plugin and Gradle deprecation warnings remain. |
| `python docs/audit/validate_foundation.py`; `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS LOCAL. 667 local Markdown links across 159 Markdown files; source operation/requirement/test-reference checks and draft JSON validation pass. OpenAPI draft validates. The validator reports design coverage 27/284 (257 incomplete, 67 S02-G flagged); it does not measure runtime coverage. |
| Full Laravel suite without gated integration flags | PASS LOCAL. 60 tests discovered: 15 passed, 45 skipped; 51 assertions. MySQL and Auth Emulator suites require their explicit isolated environment flags and were run separately above. |
| FlutterFire native emulator/device journeys | NOT RUN. `flutter devices` lists Windows, Chrome and Edge only; `adb` is unavailable and project instructions prohibit browser automation. The deterministic Cubit tests above are not native SDK integration evidence. |
| Real device/browser provider integration, GitHub Actions, live Firebase, real email/Google OAuth, production deployment | NOT RUN / NOT AUTHORIZED. |

**Submission status: IN_PROGRESS, not READY_FOR_REVIEW.** Deterministic Cubit
and Web provider stale-response tests and a broad independent-connection MySQL
race matrix now pass. FlutterFire native emulator/device journeys and deeper
repository/cache-epoch and app-restart regressions remain open. Preserve FA-30 within its
accepted tracked follow-up and retain all operational gates as OPEN.

### IDENTITY-03 — final synthetic corrections (2026-12-07)

The local continuation began from clean `main` at `83996af8f151a386c9d8455f870e8e369b1b0a93`,
equal to `origin/main`. All identities and data were synthetic. The tests below
were executed locally; no browser automation, CI, deployment, or production
provider operation was performed.

| Command / scenario | Actual result |
| --- | --- |
| Backend MySQL: `$env:APP_ENV='testing'; $env:ADMIN_IDENTITY_ENABLED='true'; $env:DB_CONNECTION='mysql'; $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3308'; $env:DB_DATABASE='dental_shop_test'; $env:DB_USERNAME='dental_test'; $env:DB_PASSWORD='synthetic-local-test'; $env:DENTAL_MYSQL_TEST='1'; php artisan test --filter='CustomerIdentityMySqlTest|AdminIdentityMySqlTest'` | PASS LOCAL. Actual isolated MySQL 8.4, 46 tests, 773 assertions. Includes revoke and expiry before lock-time authorization, malformed JSON, array input, top-level duplicate keys including a nested-value evasive form, query ambiguity, plus the customer/Admin MySQL suites. |
| Backend Auth Emulator: `$env:APP_ENV='testing'; $env:ADMIN_IDENTITY_ENABLED='true'; $env:FIREBASE_AUTH_EMULATOR_HOST='127.0.0.1:9099'; $env:DENTAL_FIREBASE_AUTH_EMULATOR='1'; php artisan test --filter='CustomerFirebaseAuthEmulatorTest'` | PASS LOCAL. 1 test, 7 assertions against the local Auth Emulator. This does not establish production signature, Google, email delivery or revocation behavior. |
| Customer Web `npm test -- --run` | PASS LOCAL. 5 files, 26 tests. Includes ordered cookie-setting operations, suppression of an obsolete queued operation, and safe bound-CSRF bootstrap before retrying logout when the CSRF cookie is missing. |
| Customer Web `npm run lint`, `npm run typecheck`, `npm run build` | PASS LOCAL. Vite build succeeded. Existing Zod annotation notices and 620.18 kB minified chunk warning remain. No browser E2E was run. |
| Admin Web `npm test -- --run` (FA-30 tracked regressions; no Admin source modified in this continuation) | PASS LOCAL. 5 files, 41 tests, including FA-30 pending/busy invalidation, stale-response suppression, and rotation-receipt continuity regressions. |
| Customer Mobile `flutter test` | PASS LOCAL. 59 tests across the complete app suite, including immutable identity through token acquisition, forced refresh and backoff, unsafe mutation suppression, public/stale 401 handling, transient provider and forced-request 503 handling without false logout, delayed cache save/delete ordering, A-to-B writes, cleanup error reporting/recovery, repository account-switch cancellation, shared provider-operation serialization, profile/sync-required restore errors, and `/me`-gated restart restoration. |
| Customer Mobile `flutter analyze` | PASS LOCAL. `No issues found!` (84.7 seconds) after final test additions. The analyzer's auto-added generated-path exclusions in `analysis_options.yaml` were restored after execution. |
| Customer Mobile `dart format --output=none --set-exit-if-changed <changed Dart files>` | PASS LOCAL. Final check formatted 13 changed Dart files with zero changes. |
| Android `cd customer-mobile/android; .\gradlew.bat assembleDebug --no-daemon --max-workers=1 '-Pkotlin.compiler.execution.strategy=in-process' '-Pkotlin.incremental=false'` | PASS LOCAL for the final source/test set. `BUILD SUCCESSFUL` in 2m 30s (16 tasks executed, 764 up-to-date). The first default parallel invocation failed after 210 seconds with Kotlin incremental-cache close errors; serialized in-process retries completed, including the last Flutter lifecycle changes. Flutter/Kotlin/Gradle/plugin deprecation notices remain. Synthetic debug build only; not a signed release or device test. |
| Backend `composer audit`; `composer check-platform-reqs` | PASS LOCAL. No advisories; current PHP 8.3.36 runtime platform requirements pass. |
| Final changed-file credential-pattern scan | PASS LOCAL. No Firebase API key/private-key/client-secret/token signature patterns found in reviewed changed source and documentation. No provider credentials or real identity data were added. |
| Backend `composer validate --no-check-publish`; `vendor/bin/pint --test` | PASS LOCAL. Manifest valid with the existing exact Laravel version constraint warning; Pint passed. |
| Repository `git -c core.whitespace=cr-at-eol diff --check` | PASS LOCAL at review time; expected CRLF treatment in Flutter is specified by the repository `.gitattributes`. |
| `python docs/audit/validate_foundation.py`; `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS LOCAL after documentation edits. 669 local Markdown link targets across 160 Markdown files and unchanged S01 source digest; 274 source operations, 144 requirements/rules and 90 test references validate. OpenAPI draft validates. Existing design-only coverage remains 27/284; runtime coverage is not measured. The validator correctly reports release gates blocked/open; synthetic completion does not close them. |
| Real Firebase project authentication, production email/Google, browser/device integration, GitHub Actions, and deployment | NOT RUN / NOT AUTHORIZED. Two client app registrations exist in the owner-provided project; no providers/domains/email/OAuth configuration were enabled. |

The earlier 2026-12-06 row and status below this section are historical evidence
for that earlier checkpoint. This 2026-12-07 section supersedes its listed
pending synthetic cache/request-epoch/cookie-ordering defects. FA-30 remains in
its accepted tracked correction scope; no Admin Web source was changed in this
continuation. All operational gates remain OPEN.

**Submission status: READY_FOR_REVIEW** after final diff/secret review and
publication of the authorized commit. This is not independent acceptance.

### IDENTITY-03 — final contract correction (2026-12-07)

This focused correction started at `b489ed645d12f45f26bf9b13e08ddcf33cebb4ba`.
Only synthetic identities were used. No browser automation, CI, deployment,
or live Firebase operation was performed.

| Command / scenario | Actual result |
| --- | --- |
| Customer Web `npm test -- --run` | PASS LOCAL. 5 files, 29 tests. Includes MSW HTTP transport assertions that session exchange and identity synchronization send `{}` with `application/json`, `Authorization: Bearer ...`, and `X-Customer-CSRF`; registration preserves the JSON profile payload and adds its idempotency header. Successful API envelopes are schema-validated by the actual shared transport. |
| Backend MySQL: `$env:APP_ENV='testing'; $env:ADMIN_IDENTITY_ENABLED='true'; $env:DB_CONNECTION='mysql'; $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3308'; $env:DB_DATABASE='dental_shop_test'; $env:DB_USERNAME='dental_test'; $env:DB_PASSWORD='synthetic-local-test'; $env:DENTAL_MYSQL_TEST='1'; php artisan test --filter='CustomerIdentityMySqlTest'` | PASS LOCAL. Isolated MySQL 8.4, 26 tests, 302 assertions. Session exchange accepts an explicit empty JSON object and rejects a missing body; strict malformed/non-object input regressions remain covered. |
| Customer Web `npm run lint` | PASS LOCAL. |
| Customer Web `npm run typecheck` | PASS LOCAL. |
| Customer Web `npm run build` | PASS LOCAL. Vite build completed; existing Zod comment notices and 620.20 kB minified chunk warning remain. |
| `python docs/audit/validate_foundation.py` | PASS LOCAL. 669 local Markdown link targets across 160 Markdown files; 274 source operations, 144 requirements/rules, 90 test references, agent catalog and navigation validate. The validator reports applicable release gates as blocked/open; synthetic checks do not close them. |
| `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS LOCAL. OpenAPI draft valid. |
| Browser automation, Flutter/Admin rebuild, GitHub Actions, live Firebase/provider/email/OAuth, production deployment | NOT RUN / NOT AUTHORIZED for this correction. |

The Web and Android registrations in the owner-provided Firebase project remain app
registration records for configuration preparation only. This correction did
not enable authentication providers, OAuth, domains, billing, email delivery,
or production authentication. All operational gates remain OPEN. Prior
F-SYN-01 through F-SYN-03 evidence is preserved above and is not reopened.

### IDENTITY-03 — Customer Web authenticated-journey acceptance (2026-12-07)

| Command / scenario | Actual result |
| --- | --- |
| Customer Web `npm test -- --run` | PASS LOCAL. 6 files, 31 tests. Includes actual `App` + `AppProviders`, Firebase SDK boundary fakes only, MSW for HTTP, and the shared Axios API transport. Starts signed out after `/me` returns 401, authenticates a synthetic verified Firebase user, bootstraps CSRF, sends an empty JSON session exchange with the ID Token and CSRF header, then resolves `/me` and renders the matching customer email/mobile. Negative case rejects session exchange and confirms private identity is not rendered. |
| Customer Web `npm run lint` | PASS LOCAL. |
| Customer Web `npm run typecheck` | PASS LOCAL. |
| Customer Web build | NOT RUN in this continuation: no application source changed; the successful build from the prior correction remains applicable to unchanged application source. |
| Backend, Flutter, Admin Web, browser automation, CI, live Firebase/provider/email/OAuth, production deployment | NOT RUN / NOT AUTHORIZED in this continuation. |

The new `.env.test` contains synthetic client-only test values needed to
exercise Firebase configuration while mocking Firebase app initialization
and Auth SDK calls. It is only loaded by local test mode and is not production
configuration or a server credential. All operational gates remain OPEN.

## Prior IDENTITY-03 design validation (historical)

| Check | Result |
| --- | --- |
| `python docs/audit/validate_foundation.py` | PASS. 646 local Markdown link targets across 156 files; S01 source digest unchanged; 274 source operations, 144 requirement/rule references, 90 test references, agent catalog and draft JSON valid. The validator reports the existing 23/283 OpenAPI design coverage and affected release-gated operations; runtime coverage is not measured. |
| Customer application tests/builds | NOT RUN. This delivery changes the proposed design and traceability documents only; no F01 code or Flutter source changed. |
| DEP-022 approval, provider delivery, real sessions/accounts, browser/device integration, deployment | NOT RUN / NOT AUTHORIZED. Owner decision and later stage gates remain open. |

## F02-DRAFT-01 — synthetic implementation (2026-12-07)

**Implemented locally:** Stage A operation handlers F02-API-007..014, MySQL draft schema and explicit owner grant bootstrap/upgrade seed, exact session capability projection, protected synthetic routes, bounded/filterable API queries, draft category/SKU allowlists, ETag patching and create idempotency receipts; Admin Web draft category/SKU editor and scoped capability checks. Registry/OpenAPI, traceability and project records are updated. F02-API-026 is contract-only. Stage B runtime remains absent as recorded in the [traceability table](../architecture/cross-layer-traceability.md#f02-draft-01--current-traceability-disposition-2026-12-07).

**Executed local checks:**

- Backend focused MySQL 8.4: `APP_ENV=testing`, `ADMIN_IDENTITY_ENABLED=true`, `DB_CONNECTION=mysql`, isolated `dental_shop_test` at `127.0.0.1:3308`, `DENTAL_MYSQL_TEST=1`; `php artisan test --filter='catalog_'` — **3 passed, 103 assertions**. This exercised the existing synthetic identity schema plus the F02 migration as an upgrade; it is not the full requested race/clean-install matrix.
- Affected backend regression file under the same MySQL environment: `php artisan test tests/Feature/AdminIdentityMySqlTest.php` — **23 passed, 580 assertions**. The complete Laravel suite was not run.
- Backend style/syntax: `php vendor/bin/pint --test app/Catalog/DraftCatalogController.php app/Identity/IdentityInput.php app/Identity/AdminIdentity.php tests/Feature/AdminIdentityMySqlTest.php` — passed; `php -l` controller and migration — passed.
- Admin Web: `npm test -- --run` — **6 files, 43 tests passed**, including component/MSW catalog transport and denial coverage; `npm run typecheck`, `npm run lint`, and `npm run build` passed. Vite emitted dependency annotation warnings for Zod; build completed.
- Contract and repository checks: `python docs/audit/test_openapi_coverage.py` — **23 passed**; `python -m openapi_spec_validator docs/architecture/openapi-draft.json` — passed; `python docs/audit/validate_foundation.py` — passed, 715 local Markdown links; `git diff --check` — passed.

**NOT RUN / remaining acceptance gaps:** the full CAT-A01..04 matrix, clean blank MySQL install, independent-process duplicate-code/category-cycle/stale-version/idempotency/grant-invalidation races, full auth/session/CSRF/MFA denial matrix, elevated unsigned IDs, database check/collation edge cases, Composer platform/audit, full backend suite, retry-intent after lost create response, full Admin Web create/edit/conflict/localization journeys, and scanner/media Stage B tests. Browser automation, GitHub Actions/CI, deployment, production Firebase/provider operations, and release verification were not run. No status should be inferred for them.

Stage B dispositions: F02-API-015 deferred without an approved proof/tracking checklist; F02-API-018 and 020/021 deferred without evidence/media persistence and safe private scanning/storage; 022/023 deferred without approved buyer-class vocabulary; F02-API-026 contract-only, runtime deferred with media prerequisites; F14-API-022..024 not registered/enabled because the prerequisite evidence store and scanner are absent. No B operation is reported PASS. All operational gates remain OPEN. Task state is **CHANGES_REQUIRED** pending the remaining synthetic acceptance checks and independent review; this is not F02 DONE.

## F02-DRAFT-01 — review-correction continuation (2026-12-07)

| Check | Actual result |
| --- | --- |
| Isolated MySQL 8.4 clean migration install | PASS LOCAL on the disposable `dental-f02-agent-r04` container at 127.0.0.1:3309; all Laravel migrations completed. Owner preview container `dental_shop-testing-1` at 3308 was not used or stopped. |
| Backend focused catalog tests | PASS LOCAL: `php artisan test --filter='catalog_'` — 4 tests, 167 assertions. |
| Admin identity MySQL regressions | PASS LOCAL: `php artisan test tests/Feature/AdminIdentityMySqlTest.php` — 24 tests, 644 assertions. |
| Customer identity MySQL regressions | PASS LOCAL: `php artisan test tests/Feature/CustomerIdentityMySqlTest.php` — 26 tests, 302 assertions, including its existing independent-process registration barrier tests after making the worker honor the disposable port. |
| Full Laravel suite | PASS LOCAL: `php artisan test` — 66 passed, 1 skipped, 67 total. |
| Pint / PHP syntax | PASS LOCAL after formatting: Pint `--test` on all modified PHP files passed; `php -l` controller and F02 migration passed. |
| Composer platform/audit | PASS LOCAL: `composer check-platform-reqs` succeeded; `composer audit` reported no security vulnerability advisories. |
| Admin Web | PASS LOCAL: 6 test files, 43 tests; `npm run typecheck`, `npm run lint`, and `npm run build` passed. Vite emitted the existing Zod annotation notices; build completed. |
| OpenAPI and docs | PASS LOCAL: OpenAPI coverage script 23 tests; `openapi_spec_validator` valid; foundation validator 718 local links across 164 Markdown files and unchanged S01 digest; `git diff --check` passed. The validator reports release gates open and OpenAPI design coverage 36/285; it does not measure runtime coverage. |
| CAT-A01..04 completion | INCOMPLETE. No catalog-specific independent MySQL process barriers for opposing hierarchy changes, concurrent stale writes, duplicate SKU races, or grant revocation while waiting; no complete auth denial/replay matrix; no full create lost-response retry / refresh-failure journey. UI filters include paged search/sort, but complete actual S02 filter matrix and all selection/context race cases are not demonstrated. These are not PASS by inference. |
| Migration upgrade preserving accepted identity grants | NOT RUN as a separate committed-baseline upgrade rehearsal in this continuation. Focused tests exercise migration behavior, but do not replace that rehearsal. |
| Stage B | 015 blocked without approved proof/tracking checklist; 022/023 blocked without approved buyer-class vocabulary. 018, 020/021, 026 runtime and scoped F14-API-022..024 deferred because private staging, actual scanner adapter, decode/allowlist handling, and orphan/retry/retention safety were not implemented. A synthetic adapter is technically feasible; this is an implementation deferral and must not be represented as an external prerequisite. 026 stays contract-only; no B routes/grants enabled. |
| CI, browser automation, deployment, live Firebase/providers | NOT RUN / not authorized. All operational gates remain OPEN. |

During an initial combined backend run, Customer parallel tests failed because their process worker still hardcoded port 3308. The worker was corrected to use `DENTAL_MYSQL_TEST_PORT`; the complete CustomerIdentityMySqlTest then passed 26/302 and the full Laravel suite passed 66 with one skip. The owner preview service was never contacted by the test harness.

Correction implementation commit: `28846140bfeb0d50fb69422686efccf8b31acfea` (pushed to `origin/main`). The independent review disposition remains CHANGES_REQUIRED; this commit does not claim READY_FOR_REVIEW or owner acceptance.

## F02-DRAFT-01 — focused final acceptance continuation (2026-12-07)

This continuation addresses focused review findings R05–R09. Evidence below is local execution only; the independent reviewer did not execute these tests.

### CAT-A01 — schema installation and upgrade

| Scenario | Actual evidence | Result / limitation |
| --- | --- | --- |
| Clean installation | Disposable MySQL 8.4 at loopback port 3310; `php artisan migrate --force` on a fresh schema | PASS LOCAL; all migrations completed. The test container was verified by exact `codex.disposable=true`, `codex.scope=F02-DRAFT-01` labels. Existing service at 3308 and the owner-preview endpoint at 3309 were not connected, stopped, migrated or modified. |
| Upgrade from accepted identity schema | `php tests/Support/f02_upgrade_rehearsal.php` against a disposable pre-F02 identity schema seeded with owner, PERM-20/21, customer and active admin/customer sessions | PASS LOCAL; grants added without removing PERM-20/21; owner role/auth versions advanced once; affected admin session revoked; customer/auth version and customer session preserved; one grant audit; repeat migration changed no versions/audit count. |
| Eight category/SKU list-detail-create-PATCH contracts, type/null/no-op semantics, filters and page boundaries | `AdminIdentityMySqlTest::test_catalog_category_and_sku_stage_a_contracts_and_receipts` | PASS LOCAL for exercised assertions: inactive category create and regulatory-class round trip; ETag updates/no-op version; SKU public `Location`/ETag/GET, draft state, current-price null, null versus empty description, no-op version, strict bool/integer/string and prohibited-field rejection; exact AR/EN search, trimming/wildcard escaping, category/SKU filters, explicit empty search, bounded page and invalid filter/sort/ID errors. |
| Constraints, high IDs and empty-search contract | `AdminIdentityMySqlTest::test_catalog_preserves_unsigned_ids_above_php_signed_range_and_public_ids_are_binary`; `DraftCatalogConcurrencyMySqlTest::test_list_omitted_search_and_explicit_empty_search_are_distinct` | PASS LOCAL for high unsigned IDs, exact public ID case, and omitted versus explicit empty search. Not an exhaustive standalone audit of every check/collation/FK edge. |
| Synthetic profile isolation | `MySqlFoundationTest::test_admin_synthetic_profile_guard_rejects_non_test_and_preview_mismatches` | PASS LOCAL on the isolated test endpoint: valid dental_test profile accepted; wrong user/password, non-loopback host, wrong configured schema, DB URL, socket and mismatched preview flag rejected. The dedicated owner-preview credential profile was not connected. |
| Category cycles | `AdminIdentityMySqlTest::test_catalog_cycle_rejection_and_audit_failure_roll_back_receipt_and_category`; opposing reparent race in `DraftCatalogConcurrencyMySqlTest::test_independent_mysql_processes_serialize_catalog_conflicts_and_current_authorization` | PASS LOCAL; cycle rejected and independent requests leave no two-node cycle. |

### CAT-A02 — contracts, serialization and replay

| Scenario | Actual evidence | Result / limitation |
| --- | --- | --- |
| Case-insensitive duplicate SKU race | `DraftCatalogConcurrencyMySqlTest::test_independent_mysql_processes_serialize_catalog_conflicts_and_current_authorization` | PASS LOCAL with separate PHP processes/MySQL connections; one 201, one `DUPLICATE_REFERENCE` 409, one row. |
| Same-key/same-body create and replay after edit | Same test checks both 201 responses, one public ID, matching public `Location`/ETag, one row/receipt, then current projection/ETag after edit without replay audit | PASS LOCAL. |
| Same key/different body and simultaneous stale PATCH | Same test | PASS LOCAL: 201 plus `IDEMPOTENCY_CONFLICT` 409; same-ETag concurrent PATCH yields 200/412 and one version increment. |
| Lock-time authorization after session read | Same test, `assertLockTimeGrantRevocationDeniesWaitingCreate`; worker barrier waits after session read while owner row is locked, then grant/auth version/session change before release | PASS LOCAL: waiting request receives 401; no category or receipt effect. |
| Audit failure, no-op and high identifier behavior | `AdminIdentityMySqlTest::test_catalog_cycle_rejection_and_audit_failure_roll_back_receipt_and_category`, `...::test_catalog_category_and_sku_stage_a_contracts_and_receipts`, `...::test_catalog_preserves_unsigned_ids_above_php_signed_range_and_public_ids_are_binary` | PASS LOCAL for the named assertions. The concurrent matrix does not inject receipt/audit failure inside a race worker. |
| Complete request boundary matrix | Catalog contract/access tests and full Laravel suite | PARTIAL: not every malformed header, foreign validator, body/query bound, duplicate-key parser case, and physical constraint combination has an individual catalog assertion. |

### CAT-A03 — actual identity, MFA and protected routes

| Scenario | Actual evidence | Result / limitation |
| --- | --- | --- |
| Real synthetic admin login/TOTP and route dispatch | `DraftCatalogConcurrencyMySqlTest::loginOwner` and both route tests; `AdminIdentityMySqlTest::test_catalog_access_is_denied_without_admin_session_and_untracked_expiry_is_invalid` | PASS LOCAL for exercised paths. |
| Fresh versus normal MFA | `AdminIdentityMySqlTest::test_five_minute_freshness_and_sixty_minute_proof_are_distinct` | PASS LOCAL: normal-MFA catalog read succeeds; expired fresh proof prevents write with no row effect. |
| Revocation while waiting; CSRF/origin and identity regressions | Concurrency test above and existing AdminIdentityMySqlTest CSRF/origin/session/authorization tests | PASS LOCAL for named assertions. |
| Complete denial/replay matrix | Existing tests plus lock-time race | PARTIAL: not every customer/public bearer, staff/disabled, expired/revoked/mismatched-session, removed-grant read/write/replay, or wrong-resource ETag variation is individually covered for catalog. |

### CAT-A04 — Admin Web component and shared transport

`admin-web/src/features/catalog/DraftCatalog.test.tsx` runs the component, providers, shared Axios client and MSW. Its eleven tests are: `loads authorized catalog projections through the real API transport`; `fails closed when no catalog read operation is granted`; `omits empty initial and cleared search values on list and parent-option transport requests`; `recovers an ambiguous create using the frozen body and same idempotency key`; `releases a definitive validation rejection so corrected fields can start a new intent`; `keeps dirty category edits on 412 and explicitly reloads a fresh ETag before reapplying`; `ignores an older category detail response after a faster selection`; `fences a pending detail when the authenticated session scope changes`; `clears a pending edit when write capability drops while retaining normal-MFA read access`; `creates an SKU once through the shared transport with a strict normalized body and idempotency headers`; and `edits only a draft SKU with the detail ETag through the shared PATCH transport`.

Observed coverage includes omitted blank searches, bounded category option/list paging and filters, frozen same-key/body retry after server-side create effect, corrected intent after definitive 422, post-commit list-refresh recovery, dirty 412 plus explicit fresh ETag/reapply, stale category detail suppression across rapid selection and session-scope change, capability reduction, one-request double-click SKU create, and draft SKU detail/edit using the exact public ULID and returned `If-Match` ETag. The edit test exposed and fixed an erroneous BIGINT validator on SKU detail/PATCH paths.

CAT-A04 remains **INCOMPLETE**: a component-level scope change fences a stale detail, but there is no full IdentityPanel/provider logout or principal-transition journey; hidden-page and delayed-mutation finalizers remain untested; and denied/empty/error plus Arabic/English RTL accessibility coverage is not exhaustive. Only the scenarios above are claimed.

### Consolidated commands and results

| Check | Actual result |
| --- | --- |
| Fresh MySQL migration and Laravel suite | `php artisan migrate --force` PASS; `php artisan test --display-errors` — **70 tests: 69 passed, 1 skipped, 1134 assertions**. The skip requires Firebase Auth Emulator and is separate from catalog acceptance. |
| Independent MySQL catalog processes | Included in the full suite; `DraftCatalogConcurrencyMySqlTest` passes against the isolated MySQL profile; no SQLite race substitute. |
| Admin Web | `npm test -- --run` — **6 files, 52 tests passed** after the SKU edit/public ULID and session-scope fencing corrections; `npm run lint`, `npm run typecheck`, `npm run build` PASS. Build emitted dependency Zod annotation warnings and completed. `npx prettier --check` on the four modified Admin Web files PASS; full `npm run format:check` reports only pre-existing unmodified `src/features/identity/IdentityContinuity.test.tsx`. |
| PHP style/syntax and Composer | Pint `--test` on modified PHP files PASS; `php -l` on modified controller/tests/support files PASS; `composer check-platform-reqs` PASS; `composer audit` found no advisories. |
| API/docs | `python docs/audit/test_openapi_coverage.py` — 23 passed; `python -m openapi_spec_validator docs/architecture/openapi-draft.json` PASS; `python docs/audit/validate_foundation.py` PASS (725 Markdown links/164 files; unchanged S01 digest). `python docs/audit/validate_docs.py` exited 0 with pre-existing semantic/literal warnings; its unrelated generated `docs/audit/acceptance-validation.json` output was discarded. |
| Independent acceptance, CI, browser automation, deployment, live Firebase/provider | NOT RUN. No independent execution or owner acceptance is claimed. |

**CAT-A01:** PASS LOCAL for named install/upgrade/scenarios, exhaustive physical constraints partial. **CAT-A02:** PASS LOCAL for named independent races and receipt cases, malformed/range/failure combinations partial. **CAT-A03:** PASS LOCAL for named route/MFA/CSRF/session scenarios, full denial/replay matrix partial. **CAT-A04:** INCOMPLETE. Overall Stage A remains CHANGES_REQUIRED and is not READY_FOR_REVIEW.

An initial run of the new synthetic-profile guard test exposed that the guard checked the connected schema but not the configured schema name. The guard now requires both to be `dental_shop_test`; the focused MySQL guard test and final full suite pass with the wrong-schema profile rejected. No owner-preview connection was made.

### Conditional Stage B disposition

| Operations | Disposition |
| --- | --- |
| F02-API-015 | BLOCKED by missing approved source-proof/tracking checklist. No route/grant. |
| F02-API-022/023 | BLOCKED by missing approved buyer-class vocabulary. No route/grant. |
| F02-API-018, 020/021; scoped F14-API-022..024; F02-API-026 runtime | DEFERRED as unfinished, feasible synthetic engineering: private storage/preview, type/size/sniff/decode/reencode allowlists, fail-closed scanner fixture contract, stable evidence linkage and transaction/audit/receipt, orphan/retry/lifecycle tests remain unimplemented. This is not an external business blocker. F02-API-026 remains contract-only; no runtime route/grant was added. |

All operational gates remain OPEN, including DG-01 publication, DG-06, DEP-002/012/017/036, residual S04-G01/F14-API-013 and provider/topology/restore/launch gates. No publication, stock/price change, purchasing, F13, CI or deployment occurred.

## F02-DRAFT-01 — bounded Stage A closure (2026-12-07)

This is the evidence update on reviewed starting HEAD `f16f1085e96c98072836dd748c5d078f5a14406f` (prior delivered correction `70efe1c0a5ed89c17596e1294264fd75c77dafee`). It supersedes the earlier counts and incomplete CAT labels above. All checks below are local synthetic evidence; independent review and owner acceptance are still pending.

| Matrix | Named executed evidence | Result |
|---|---|---|
| CAT-A01 clean install and accepted-schema upgrade | Prior disposable MySQL 8.4 clean migration: `php artisan migrate --force`; populated upgrade rehearsal: `php tests/Support/f02_upgrade_rehearsal.php`. Prior evidence records existing owner, PERM-20/21, customer and sessions preserved; grants/version/auth_version/audit/session invalidation changed atomically and repeat migration was idempotent. Not repeated in this closure per instruction. | PASS LOCAL, carried forward from the prior named run. Port 3310 service identity is `codex.disposable=true`, scope `F02-DRAFT-01`; owner preview 3309 and existing 3308 were not touched. |
| CAT-A01 category schema and domain | `AdminIdentityMySqlTest::test_catalog_category_and_sku_stage_a_contracts_and_receipts`; `...::test_catalog_cycle_rejection_and_audit_failure_roll_back_receipt_and_category`; `...::test_catalog_mysql_constraints_reject_invalid_fk_versions_flags_tracking_price_and_pack_without_effect`; `...::test_catalog_preserves_unsigned_ids_above_php_signed_range_and_public_ids_are_binary`; `DraftCatalogConcurrencyMySqlTest::test_list_omitted_search_and_explicit_empty_search_are_distinct`. | PASS LOCAL: create inactive/roundtrip, no-op version, AR/EN search and paging/filter boundaries, cycle and opposing reparent race; actual MySQL FK, restrict delete, positive version, active boolean, untracked expiry/threshold, pack units and nonnegative price checks reject writes without effects; case-insensitive SKU code, binary public ID and exact high unsigned IDs covered. |
| CAT-A02 exact resource contracts and request bounds | `AdminIdentityMySqlTest::test_catalog_category_and_sku_stage_a_contracts_and_receipts`; `...::test_catalog_category_and_sku_precondition_headers_reject_missing_weak_multiple_and_foreign_tags`; `...::test_catalog_cycle_rejection_and_audit_failure_roll_back_receipt_and_category`; `DraftCatalogConcurrencyMySqlTest::test_independent_mysql_processes_serialize_catalog_conflicts_and_current_authorization`. | PASS LOCAL: first/replay public `Location`/ETag, replay after edit, duplicate-code and same-key races, conflicting key reuse, stale PATCH, null/empty/zero/strict types, forbidden price, malformed and duplicate JSON, >64KiB body, duplicate/unknown query, missing/weak/multiple/cross-resource validators, failure rollback, current version and persisted row/receipt/audit assertions. |
| CAT-A03 current authorization, MFA and denial | `AdminIdentityMySqlTest::test_bootstrap_activation_sessions_and_admin_boundary`; `...::test_catalog_access_is_denied_without_admin_session_and_untracked_expiry_is_invalid`; `...::test_catalog_read_and_create_replay_are_denied_after_current_session_revocation`; `...::test_catalog_read_rejects_disabled_admin_and_expired_current_session_without_leaking_rows`; `...::test_five_minute_freshness_and_sixty_minute_proof_are_distinct`; `DraftCatalogConcurrencyMySqlTest::test_independent_mysql_processes_serialize_catalog_conflicts_and_current_authorization`. | PASS LOCAL for the finite synthetic matrix: anonymous/customer bearer, unprivileged staff, disabled/expired/revoked session, removed write grant before replay with unchanged counts, normal versus fresh MFA, CSRF/origin regression and independent lock-time grant/session revocation. Denied reads expose no data; denied replay creates no receipt/audit/effect. |
| CAT-A04 actual Admin Web / IdentityPanel / shared Axios and MSW | `admin-web/src/features/catalog/DraftCatalog.test.tsx` (15 named tests at this baseline; see source); `admin-web/src/features/identity/IdentityPanel.test.tsx::fences an old pending catalog create across IdentityPanel logout and different-principal login`; existing `src/App.test.tsx::starts in Arabic and switches to English with LTR layout`. | PASS LOCAL: actual category/SKU transport and bodies/headers; R05–R09 create retry, filter, pagination, detail, refresh and 412 cases retained; R10 identity-aware intent compare/delete and provider logout/principal switch; R11 401 revalidation, scope/permission fencing and pagehide with late mutation result; R12 selected category survives absence from the bounded option page and dirty-only SKU PATCH proves no unrelated field overwrite; Arabic empty/search labels and English/RTL shell are asserted. |

### Final executed checks

| Check | Result |
|---|---|
| Backend | At this baseline `php artisan test --display-errors` on isolated MySQL 8.4 port 3310 — **74 tests, 73 passed, 1 skipped, 1254 assertions**. Skip is the Firebase Auth Emulator test; it is not catalog acceptance. Independent-process catalog cases ran in this suite. |
| Admin Web | At this baseline `npm test -- --run` — **6 files, 57 tests passed**; `npm run lint`, `npm run format:check`, `npm run typecheck` PASS. Production build PASS with existing Zod Rollup annotation warnings. |
| PHP quality / dependencies | Pint `--test` all changed PHP and worker files PASS; `php -l` on modified PHP/test-worker files PASS; `composer check-platform-reqs` PASS; `composer audit` no advisories. |
| Contract/docs | `python docs/audit/test_openapi_coverage.py` — 23 passed; `python -m openapi_spec_validator docs/architecture/openapi-draft.json` PASS; `python docs/audit/validate_foundation.py` PASS (729 local Markdown links/162 Markdown files; S01 digest unchanged). `validate_docs.py` exited 0 with its known legacy source/narrative literal differences and “semantic acceptance incomplete” notice; this does not represent application acceptance. |
| Independent review / CI / browser / live services | NOT RUN. No claim of independent execution or owner acceptance. Firebase emulator integration is the one explicit test skip. No deployment, production Firebase, browser automation, publication or other operational action occurred. |

**Disposition:** CAT-A01, CAT-A02, CAT-A03 and CAT-A04 are **PASS LOCAL — SYNTHETIC** on the named executed scenarios. Stage A is **READY_FOR_REVIEW — SYNTHETIC**, not approved or DONE. The independent reviewer must verify the new code/evidence and may still request changes. Production/device/browser/CI and operational requirements remain outside this synthetic milestone.

## F02-DRAFT-01 — R13–R15 bounded final correction (2026-12-07)

Reviewed implementation `91b0a372cd37747ce330e3ed93986352c2dd719f`; independent review found R13–R15 material but did not execute tests. Reconciled onto verified `origin/main` `80bef867547b14a596b63baf26a09f52a5c828d6`. Prior clean install, populated identity upgrade, independent process races and accepted CAT-A cases are carried forward and were not rerun.

| Finding | Named focused evidence and assertions | Result |
|---|---|---|
| R13 — conflict rebase preserves edit intent | `DraftCatalog.test.tsx::rebases category dirty fields and controlled parent after 412 without overwriting untouched server fields`; `...::rebases SKU dirty category and text edits over the latest draft and sends only those fields with fresh ETag`; `...::does not send an empty category PATCH when edits are reverted`. Actual MSW/shared Axios requests assert exact first and reapply bodies and old/fresh If-Match; refreshed untouched Arabic name/brand/active and changed server parent/category are visible, while the intended user selector remains selected. No write occurs between reload and explicit save. | PASS LOCAL. Second conflict recomputes dirty fields against the refreshed baseline; non-draft SKU detail remains non-editable. |
| R14 — authorization denial fences in-flight effects | `DraftCatalog.test.tsx::fences a committed create after list denial until revalidation, then isolates the new session`; `...::revalidates once and clears protected list state after an authorization failure`; prior `IdentityPanel.test.tsx::fences an old pending catalog create across IdentityPanel logout and different-principal login`. A committed delayed POST resolves before pending `/me` revalidation; assertions cover hidden projections, absent success feedback and write controls, then the new session refresh. Guarded list/selector reads invalidate the mutation/detail epoch as the denial arrives and permit one read retry after successful revalidation, with no retry loop. | PASS LOCAL. |
| R15 — approved audit names and physical constraint accuracy | `AdminIdentityMySqlTest::test_catalog_audit_uses_approved_create_update_names_and_skips_replay_and_noop`; existing `...::test_catalog_category_and_sku_stage_a_contracts_and_receipts`, `...::test_catalog_mysql_constraints_reject_invalid_fk_versions_flags_tracking_price_and_pack_without_effect`, and SKU replay assertions in `DraftCatalogConcurrencyMySqlTest::test_independent_mysql_processes_serialize_catalog_conflicts_and_current_authorization`. Audit assertions distinguish category/SKU created vs updated, exact changed fields/versions and no replay/no-op event. Constraint fixtures use fresh noncolliding SKU code/public ULID and assert MySQL errno 1452/1451 FK, 3819 CHECK, 1062 named `skus_code_unique`, plus unchanged row counts per rejected case. | PASS LOCAL on isolated MySQL 8.4. Historical event rows are untouched; no migration added. |

### New correction checks

| Check | Actual result |
|---|---|
| Backend full suite | `php artisan test --display-errors` on verified disposable MySQL 8.4 at loopback 3310 with `dental_shop_test`/`dental_test` — **75 tests, 74 passed, 1 skipped, 1303 assertions**. The skipped test is Firebase Auth Emulator integration. |
| Admin Web full suite | `npm test -- --run --reporter=dot` — **6 files, 61 tests passed**. |
| Admin Web quality/build | `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm run build` PASS. Build emitted the existing Zod Rollup annotation-removal warnings. |
| Backend quality/dependencies | `vendor/bin/pint --test` on modified PHP files PASS; `php -l` on modified controller/tests PASS; `composer check-platform-reqs` PASS; `composer audit` reports no advisories. |
| Contract/docs | `python docs/audit/test_openapi_coverage.py` — 23 passed; OpenAPI spec validator PASS; foundation validator PASS (758 local links/167 Markdown files; S01 digest unchanged). `validate_docs.py` exited 0 with its existing narrative literal mismatch/semantic acceptance notice. |
| Review/operations | This is local synthetic verification only. The independent source reviewer did not execute tests; independent review/owner acceptance remain pending. No CI, live Firebase, browser automation, deployment, publication or operational gate closure. |

**Disposition:** R13, R14 and R15 are corrected with the named local tests. Prior CAT-A01..04 evidence remains valid for only its exercised cases. Stage A is submitted **READY_FOR_REVIEW — SYNTHETIC**, not approved or DONE. Stage B and all operational gates remain as separately recorded below.

### Separate Stage B tracking

| Operation | Current disposition |
|---|---|
| F02-API-015 | BLOCKED by absent approved proof/tracking checklist. |
| F02-API-022/023 | BLOCKED by absent approved buyer-class vocabulary. |
| F02-API-018, 020/021; scoped F14-API-022..024; F02-API-026 runtime | DEFERRED ENGINEERING, not an external business blocker. Outstanding authorized synthetic work: private staging/storage, file type/size/sniff/decode/re-encode allowlists, isolated scanner fail-closed fixtures, scoped preview, stable evidence linkage, version/audit/receipt transaction safety, orphan/retry/lifecycle checks. F02-API-026 stays contract-only and no B route/grant is enabled. Do not treat Stage A review as F02 DONE or as approval to start a later feature. |

All operational gates remain OPEN, including DG-01 publication, DG-06, DEP-002/012/017/036, S04-G01 residual/F14-API-013, identity/provider/topology/restore/launch and deployment gates.


## F02-DRAFT-01 — Stage B private catalog evidence and media (2026-12-07)

Starting Stage A baseline: `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad`. This is local synthetic evidence only; Stage A evidence is carried forward, not repeated. Disposable MySQL 8.4 was explicitly verified on loopback port 3310 with project/scope labels `codex.disposable=true` / `F02-DRAFT-01`, database `dental_shop_test`, account `dental_test`; ports 3308 and owner preview 3309 were not accessed or stopped.

| Acceptance | Exact executed evidence | Result / limit |
|---|---|---|
| CAT-B01 migration and catalog evidence/media paths | `php artisan test --filter=CatalogEvidenceMySqlTest`: `CatalogEvidenceMySqlTest::test_private_evidence_media_link_preview_unlink_and_replay_contract` and `CatalogEvidenceMySqlTest::test_evidence_audit_failure_rolls_back_receipt_and_removes_unlinked_file` — 4 passed, 151 assertions, actual MySQL 8.4 + real HTTP kernel/session/TOTP. Additional named `CatalogEvidenceMySqlTest::test_catalog_evidence_reads_and_writes_require_the_exact_owner_grant` and `...::test_evidence_read_uses_normal_mfa_while_writes_require_fresh_mfa_and_csrf` prove exact missing-grant denial before effect, capability projection, normal-MFA read after fresh-proof expiry, fresh-MFA write denial and canonical CSRF denial. Other assertions verify same-key/different-file conflict with no extra object, cross-site preview denial, rejected scanner with no receipt/object and PDF rejection for the media purpose. `php artisan migrate:status --no-interaction` on the same verified 3310 schema confirms `2026_12_07_000002_create_catalog_evidence_tables` Ran after the accepted identity and Stage A migrations. Existing Stage A clean-install and populated identity-upgrade evidence at the named prior CAT-A01 rows is carried forward, not rerun. | PASS LOCAL for exercised synthetic scope: private evidence upload/detail/download; pending SKU link; media re-encode/upload, scoped preview and soft unlink; same-key replay without duplicate effect; stale/mismatched reference and scanner-unavailable denial; audit failure rolls back row/receipt/file; orphan recovery preserves referenced objects. |
| CAT-B01 API/security constraints | `test_private_evidence_media_link_preview_unlink_and_replay_contract`, `test_evidence_audit_failure_rolls_back_receipt_and_removes_unlinked_file`, `test_catalog_evidence_reads_and_writes_require_the_exact_owner_grant`, and `test_evidence_read_uses_normal_mfa_while_writes_require_fresh_mfa_and_csrf`. Assertions cover actual owner login, exact missing-grant denial, normal-MFA read/fresh-MFA writes, CSRF/origin, response DTO/Location/ETag, no raw storage key, private/no-store/nosniff, duplicate and changed-file key conflicts, preview after unlink/cross-site rejection, clean and rejected/unavailable scanner outcomes, invalid PDF-for-media rejection, no record/receipt on denials and audit rollback. | PASS LOCAL for these cases. Not executed: exhaustive staff/customer/session/grant revocation permutations for every B route, independent cross-process B races, malformed/magic/decode/size boundary corpus. Those remain reviewable gaps before claiming complete CAT-B01. |
| CAT-B01 actual Admin Web/MSW transport | `DraftCatalog.test.tsx::uses shared transport for private evidence, pending attachment, media upload and scoped preview` — focused run PASS; asserts actual shared Axios/MSW requests, CSRF, idempotency key, SKU If-Match, pending link/media results, private preview fetch and explicit retry after ambiguous lost response with same key. | PASS LOCAL for named journey. UI test does not assert every multipart byte field; backend HTTP tests assert persisted metadata/file behavior. Browser/device automation NOT RUN. |
| Full affected regressions | `php artisan test --compact` on verified 3310: **79 tests, 78 passed, 1 skipped, 1,454 assertions**. `npm test -- --reporter=dot`: **6 files, 62 tests passed**. | PASS LOCAL. The one skipped test is Firebase Auth Emulator integration, unrelated to synthetic catalog scope. |
| Quality and contracts | Admin `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm run build`; backend `vendor/bin/pint --test`, PHP syntax, `composer validate --no-check-publish`, `composer check-platform-reqs`, `composer audit`; `python -m unittest test_openapi_coverage` (23 passed); `python -m openapi_spec_validator architecture/openapi-draft.json`; `python audit/validate_openapi_coverage.py`; `python audit/validate_foundation.py`. | PASS LOCAL. Composer emitted the existing exact Laravel pin warning; no advisories. Build emitted two existing Zod/Rollup annotation warnings. Foundation validator reports 745 links/165 Markdown files, 274 historical source operations and 42/285 defined design contracts; release gates correctly remain blocked/open. `validate_docs.py` exits 0 with existing legacy literal-mismatch and semantic-acceptance notice. |
| Independent review and operations | No CI, browser automation, live service, deployment, real scanner/storage, publication or operational gate action. | Independent review pending; no claim of independent test execution or owner acceptance. All operational gates remain OPEN. |

### Per-operation disposition

| Operation | Stage B result | Remaining boundary |
|---|---|---|
| F14-API-022 | Implemented synthetic catalog-only evidence upload (`catalog_product_evidence`) with private random key, original digest/provenance, file validation, fail-closed scan contract and receipt/audit transaction. | No live malware assurance/provider. |
| F14-API-023 | Implemented scoped metadata read for catalog evidence only. | No generic evidence access. |
| F14-API-024 | Implemented authorized private attachment download. | No public/secret URL; operational storage/retention remain open. |
| F02-API-018 | Implemented pending evidence link to draft SKU with parent ETag/version/audit/receipt. | Never implies legal approval. |
| F02-API-020 | Implemented private JPEG/PNG media upload with bounded decode/re-encode and metadata stripping. | Synthetic scanner only; no production scanner/storage. |
| F02-API-021 | Implemented transactional soft unlink; object retained for retention safety. | Disposal/retention policy remains open. |
| F02-API-026 | Implemented using the already registered contract ID for authorized private preview. | No duplicated ID, public URL or production activation. |
| F02-API-015 | BLOCKED by approved proof/tracking checklist prerequisite. | No route/grant enabled. |
| F02-API-022/023 | BLOCKED by approved buyer-class vocabulary prerequisite. | No route/grant enabled. |

**Disposition:** implemented operation rows are submitted **READY_FOR_REVIEW — SYNTHETIC** for independent review, not self-approved or DONE. CAT-B01 remains explicitly limited to the named cases above; listed unexecuted denial/race/negative-file scenarios are not reported as passing. CAT-B02 remains NOT RUN/BLOCKED by policy. Stage A acceptance remains carried forward.


## F02-DRAFT-01 — Stage B R16–R20 bounded independent-review correction (2026-12-07)

Starting verified remote main: `c1504464d58fb54471a5d5228f049376a4cc9a5a`. Stage A remains owner-accepted synthetic at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad`. This record supersedes the prior Stage B READY_FOR_REVIEW disposition: this correction is **CHANGES_REQUIRED**, not self-approved.

| Finding / acceptance | Exact evidence executed in this continuation | Result and remaining limit |
|---|---|---|
| R16 stable root and migration safety | `CatalogEvidenceMySqlTest::test_catalog_private_root_persists_across_app_instances_and_rejects_a_mismatched_profile` in the actual MySQL suite. `scripts/migrate-owner-catalog-storage.ps1` was executed against temporary synthetic fixture directories: copy/hash/source-retention assertion and conflicting-target refusal assertion both passed. Read-only inspection of the two existing local owner SHA snapshots found no `storage/app/private/catalog` directories or evidence/media objects; the owner database on 3309 was not accessed. | PASS LOCAL for profile binding, two service instances sharing one configured DB/root, mismatch denial, non-destructive copy, and conflict stop. `start-local.ps1` was not launched; Windows full launcher/Compose integration NOT RUN. Future legacy objects are copied only from owned SHA snapshot namespace and never overwritten/deleted; destination conflict stops launch. No scanner default was enabled. |
| R17 immutable bytes, bounded reads and DTOs | `CatalogEvidenceMySqlTest::test_private_evidence_media_link_preview_unlink_and_replay_contract` now asserts byte-for-byte original PDF storage/download, SHA-256 and byte-size equality, exact `Content-Length`, malformed/truncated PDF rejection with no row effect, and metadata stripping on stored catalog PNG. Current `DraftCatalogController::skuProjections()` batches authorized child projections; current OpenAPI already bounds each images/documents array to 20, now enforced on writes and reads. | PASS LOCAL for these named byte/validation/projection cases. No destructive repair or rewrite of preexisting records. No legacy mismatched evidence objects were found in the two inspected snapshots; other snapshots/owner DB were not inspected. Full malformed/magic/size/decode boundary corpus and over-limit-image fixture remain NOT RUN. |
| R18 exact B-write replay | `DraftCatalog.test.tsx::uses shared transport for private evidence, pending attachment, media upload and scoped preview` uses real shared Axios/MSW. It now loses the first attachment response after the handler receives it, requires the explicit retry control, and asserts same request key, body, CSRF and original ETag. The same journey advances SKU version during the post-media refresh and still shows confirmed save. Backend upload code now checks an authorized completed receipt before invoking scanner or staging a duplicate object; the normal write path still reauthorizes/locks and rechecks receipt. | PASS LOCAL for exact attach recovery, existing exact evidence upload retry, media write, and version-advancing refresh. Named separate unknown unlink and media-upload-after-refresh retry sequences remain NOT RUN. No unsafe automatic mutation retry was added. |
| R19 lifecycle and authorization fencing | Catalog panel scope no longer includes SKU version, own-operation tokens fence finalizers, denied authorization advances epoch and clears/revokes protected preview immediately, preview reads are abortable and latest-request fenced, downloads create/click anchors only after post-await grant/context checks, and parent detail refresh uses current selection/session fences while merging only dirty editor fields over fresh SKU detail. Existing `DraftCatalog.test.tsx` 20 tests and provider/Auth tests were run as noted below. | PASS LOCAL for exercised current component paths. The full requested delayed preview/download after grant loss/pagehide/logout, IdentityPanel principal switch with a pending B write, and concurrent mutation plus pending `/me` deny/revalidation scenarios are NOT RUN. R19 is not closed by unrelated existing identity tests. |
| CAT-B01 clean install / populated Stage A→B upgrade | `php artisan migrate:status --no-interaction` read the existing verified disposable MySQL 8.4 schema on `127.0.0.1:3310`; Stage B migration `2026_12_07_000002_create_catalog_evidence_tables` is Ran after accepted identity/Stage A migrations. Attempt to create a uniquely named disposable schema with the approved `dental_test` account failed: MySQL `1044 Access denied ... to database ...` (no CREATE DATABASE grant). No elevated account was used and no database was reset/deleted. | Existing migrated schema is verified. A new isolated clean schema and separate populated Stage A→B rehearsal were NOT RUN because the test account cannot create a database; this exact privilege gap is an environmental blocker. Prior Stage A clean install/upgrade evidence is carried forward only for Stage A and does not satisfy this B migration check. |
| CAT-B01 actual MySQL regressions | `php artisan test --env=testing` with exact isolated endpoint/account selection (`127.0.0.1:3310`, `dental_shop_test`, `dental_test`, `DENTAL_MYSQL_TEST=1`, `DENTAL_MYSQL_TEST_PORT=3310`): **80 tests, 79 passed, 1 skipped, 1,480 assertions**. Focused `--filter=CatalogEvidenceMySqlTest`: **5 passed, 177 assertions**. New named storage test above plus existing `test_private_evidence_media_link_preview_unlink_and_replay_contract`, `test_evidence_audit_failure_rolls_back_receipt_and_removes_unlinked_file`, `test_catalog_evidence_reads_and_writes_require_the_exact_owner_grant`, and `test_evidence_read_uses_normal_mfa_while_writes_require_fresh_mfa_and_csrf`. | PASS LOCAL for executed scope. The skip is the preexisting Firebase Auth Emulator integration test; it is not catalog evidence. Independent B-process same-key upload, changed-content collision, cleanup-vs-lease, child-write-vs-stale-parent, and lock-time B grant/session revocation barriers remain NOT RUN. Across all seven routes, anonymous/customer/staff/wrong-audience/revoked-session denial matrix remains PARTIAL. |
| CAT-B01 actual Admin Web/MSW | Final `npm run test -- --run`: **6 files, 62 passed** including the expanded `DraftCatalog.test.tsx::uses shared transport for private evidence, pending attachment, media upload and scoped preview`; focused post-edit run also returned **1 file, 20 passed**. `npm run lint`, `npm run typecheck`, and `npm run build` passed. Build retains two existing Zod/Rollup comment-position warnings. `npm run format:check` reports formatting issues in unchanged `src/core/api/client.ts` and `src/features/identity/IdentityPanel.tsx`; every changed catalog TS/TSX file was formatted. | PASS LOCAL for named transport paths. R19 delayed authorization-loss and preview/download lifecycle coverage remains NOT RUN. Browser/device automation NOT RUN. |
| Contracts, PHP and docs | `vendor/bin/pint --test` on six changed PHP files PASS; `php -l` on all seven changed PHP files PASS; `composer validate --no-check-publish` PASS with existing exact Laravel version pin warning; `composer check-platform-reqs` PASS; `composer audit` PASS with no advisories. `python -m unittest test_openapi_coverage` from `docs/audit`: 23 passed; `python audit/validate_openapi_coverage.py` PASS; `python -m openapi_spec_validator architecture/openapi-draft.json` PASS; `python audit/validate_foundation.py` PASS (760 links/167 Markdown files, operational gates correctly blocked/open); `python audit/validate_docs.py` PASS with existing literal mismatches and semantic acceptance notice. | PASS LOCAL for commands listed. No CI, deployment, live Firebase, owner preview 3309, agent MySQL 3308, live scanner/provider, publication, or gate activation was performed. |

### Current R16–R20 disposition

- **R16:** implementation and focused synthetic evidence added; owner Windows launcher execution remains NOT RUN.
- **R17:** original evidence bytes, digest, size and download length now agree; bounded child DTOs match the existing OpenAPI `maxItems: 20`; malformed/boundary file corpus remains partial.
- **R18:** upload receipt precheck and frozen attach/media/evidence UI intents corrected for the exercised cases; independent races and every unknown-outcome variant remain untested.
- **R19:** stale preview/download/mutation and selection fences improved; requested identity/provider lifecycle barriers are not all covered.
- **R20:** full local regressions pass for executed cases, but B-specific independent-process races, a separate B upgrade/clean install, and all-route denial/UI lifecycle rows remain open.

**Disposition: CHANGES_REQUIRED — Stage B only.** Keep Stage A accepted. Stage B is not READY_FOR_REVIEW until the remaining finite CAT-B01 tests listed above pass. CAT-B02 is NOT RUN. F02-API-015 and F02-API-022/023 remain BLOCKED by their approved policy prerequisites. F02-API-018, F02-API-020/021, scoped F14-API-022..024 and runtime F02-API-026 remain implemented synthetic scope under correction review; production storage/scanner/retention and every operational gate remain OPEN. Independent review did not execute these local tests.

| Operation | Current Stage B disposition | Remaining condition |
|---|---|---|
| F14-API-022 | Implemented synthetic scoped evidence upload; original bytes and receipt precheck corrected locally. | Independent race/upgrade and full malformed/size matrix remain open; no live scanner. |
| F14-API-023 | Implemented catalog-only evidence metadata read. | Seven-route deny matrix and production retention/storage remain open. |
| F14-API-024 | Implemented authorized private evidence download with byte/hash/length verification. | Full denial matrix, live storage and retention remain open. |
| F02-API-018 | Implemented pending evidence attachment with SKU ETag and frozen UI retry intent. | Independent unknown-outcome race and complete UI lifecycle tests remain open. |
| F02-API-020 | Implemented private catalog media upload/replay and bounded projection. | Independent same-key/cleanup races, file boundary corpus and live scanning remain open. |
| F02-API-021 | Implemented soft unlink preserving the private file. | Unknown unlink retry and concurrent cleanup/lease evidence remain open. |
| F02-API-026 | Implemented authorized private media preview. | Delayed revoke/download/preview lifecycle and operational storage gates remain open. |
| F02-API-015 | BLOCKED | Approved proof/tracking checklist prerequisite absent. |
| F02-API-022/023 | BLOCKED | Approved buyer-class vocabulary prerequisite absent. |
| CAT-B02 | NOT RUN | Policy-gated review/approval behavior remains out of scope. |

## F02-DRAFT-01 — Stage B final bounded acceptance continuation (2026-12-08)

Starting verified `origin/main` was `96d5f2a4a14589dac41c6fe959642e9ad8b0245c`; Stage A remains owner-accepted synthetic at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad`. This continuation supersedes the R16–R20 migration/environment and aggregate-count rows above only where it records newer execution. It remains local evidence, not independent execution or acceptance.

### Isolated migration evidence

Two newly created disposable MySQL 8.4.13 containers were verified by Docker context, exact container IDs, `codex.disposable=true` / `codex.scope=F02-DRAFT-01` labels, isolated volume/network, and loopback-only endpoint. The blank rehearsal used port 3311; the populated Stage A→B rehearsal used 3313. A separate first attempt at 3312 was also created for this run and contains only synthetic rehearsal data. On the successful instances, `SELECT VERSION(), DATABASE(), CURRENT_USER()` returned `8.4.13`, `dental_shop_test`, and `dental_test@%`. No CREATE DATABASE grant was added. Ports 3308, 3309 and 3310 were not accessed or modified; no owner launcher, preview DB, scanner setting or data was used.

| CAT-B01 migration row | Exact execution | Result |
|---|---|---|
| Blank install | On isolated 3311, `php artisan migrate --force` applied the seven migrations; a second `php artisan migrate --force` reported nothing pending; `php artisan migrate:status --no-interaction` reported all Ran; `php artisan catalog:bind-private-storage` succeeded using an independent fixture root. | PASS LOCAL for clean install and idempotent migration rerun. |
| Populated accepted Stage A → Stage B | `php tests/Support/f02_stage_b_upgrade_rehearsal.php` on isolated 3313 created the accepted identity schema, synthetic owner, Stage A schema, then committed owner/customer identities, PERM-20/21 and A grants, admin/customer sessions, category/SKU, receipt and audit before applying only the Stage B migration. Result JSON: `passed`; owner/customer and category/SKU/receipt/audit preserved; admin session revoked and customer session preserved; exactly seven B grants added; admin auth_version and owner role version each increased once; one grant audit recorded; repeat migration caused no change/audit. | PASS LOCAL. The first harness attempt had an incorrect admin-session lookup; it was corrected to `handle_hash` and rerun successfully on the separate 3313 container. No existing database was migrated/reset. |

### New finite CAT-B01 evidence

| Row | Exact tests and result | Remaining limit |
|---|---|---|
| File bytes, size, decode, constraints and scan | `CatalogEvidenceMySqlTest::test_private_evidence_media_link_preview_unlink_and_replay_contract`; `...::test_catalog_upload_size_and_image_decode_boundary_corpus_has_no_rejected_effects`; `...::test_evidence_audit_failure_rolls_back_receipt_and_removes_unlinked_file`; `...::test_stage_b_mysql_constraints_reject_duplicate_fk_and_check_writes`. Actual MySQL and HTTP kernel assertions cover byte-identical original PDF store/download, SHA-256/size/Content-Length, exact 10 MiB evidence acceptance, empty and >10 MiB evidence rejection, >5 MiB media rejection, disallowed MIME, 4097-pixel axis and >12 MP rejection, JPEG and PNG metadata stripping, truncated PDF rejection, scanner unavailable/rejected no record/receipt/object, audit rollback, retained soft-unlinked media, duplicate storage key/link rejection (1062), invalid B table FKs (1452/1451) and evidence positive-size check (3819). | PASS LOCAL for those cases. PDF envelope screening is not a general PDF parser or malware assurance. Exact 5 MiB media acceptance and malformed/truncated image corpus are NOT RUN. |
| Seven-route authorization denial | `CatalogEvidenceMySqlTest::test_all_seven_stage_b_routes_deny_without_the_exact_grant_and_have_no_effect` — real owner-authenticated HTTP dispatch with one missing exact grant per operation, then anonymous and revoked-session dispatch across all seven F14-API-022/023/024, F02-API-018/020/021/026 routes; **1 test, 202 assertions**. Canonical FORBIDDEN/UNAUTHENTICATED envelopes returned, with no protected response data and no evidence/link/media/version/receipt/audit/file effect. `DraftCatalogConcurrencyMySqlTest::test_stage_b_upload_is_denied_when_owner_grant_and_session_are_revoked_while_waiting` separately proves lock-time grant+session revocation before a B effect. | PASS LOCAL for anonymous, revoked-session and missing-exact-grant cases across all seven routes, plus lock-time upload denial. Named staff and valid wrong-audience customer bearer across all seven routes remain NOT RUN. Earlier MFA/CSRF evidence remains limited to its named operations. |
| Actual Admin Web and transport | `DraftCatalog.test.tsx::keeps one exact media intent across grant loss and hides retry until the grant returns`; `...::retries an unknown unlink with its original key and ETag before allowing a new unlink`; `...::discards delayed preview and download responses after principal or grant changes`; `...::blocks evidence projections synchronously on preview denial until one shared revalidation completes`; `...::preserves edits made while the post-media SKU refresh is pending`; `...::uses shared transport for private evidence, pending attachment, media upload and scoped preview`. Real component/MSW/shared Axios calls assert same media key and original If-Match after grant restoration, no mutation request while the grant is absent, unknown unlink exact retry then new key/fresh ETag, no URL/anchor effect after a stale binary response, immediate projection block during one deferred revalidation, serialization during refresh, and preservation of newer dirty edits over delayed detail. | PASS LOCAL for named component paths. B-write completion concurrent with the parent pending `/me` revalidation and pagehide/logout while a B mutation is pending remain NOT RUN; earlier Stage A IdentityPanel lifecycle tests are carried forward only for their named create case. |
| Storage snapshot continuity | Prior R16 evidence remains valid for `CatalogEvidenceMySqlTest::test_catalog_private_root_persists_across_app_instances_and_rejects_a_mismatched_profile` and the synthetic temporary snapshot-copy fixture in `scripts/migrate-owner-catalog-storage.ps1` (matching copy, conflict refusal without replacing source, repeat-copy safety). The previous evidence also records read-only inspection of two SHA snapshots with no legacy evidence/media objects. | PASS LOCAL for only those fixture cases. Full owner `start-local.ps1`/Compose integration remains NOT RUN; owner DB/preview remains untouched. |
| B independent-process races | `DraftCatalogConcurrencyMySqlTest::test_independent_processes_serialize_stage_b_uploads_and_child_preconditions` — real workers race same-key/same-file evidence upload (both 201, one record/receipt/audit/file), same-key/different-content upload (201/409, one additional record/receipt/audit/file), and evidence attachment vs parent PATCH with the same ETag (one succeeds, one 412, one aggregate version/audit effect and exact link/receipt/file counts). `...::test_stage_b_upload_is_denied_when_owner_grant_and_session_are_revoked_while_waiting` changes exact grant/auth version/session after the independent upload worker reaches its post-session-read barrier; response is UNAUTHENTICATED with no evidence/receipt/audit/file effect. `CatalogEvidenceMySqlTest::test_independent_recovery_process_waits_for_upload_lease_then_removes_only_orphan` holds a real per-key upload lease while an independent recovery worker runs; the object remains until release, then reference-checked recovery removes it. | PASS LOCAL for the finite named B races. Earlier accepted Stage A process results remain separate evidence. |

### Final local regressions and validators

| Command | Actual result |
|---|---|
| `php artisan test --env=testing` on verified isolated MySQL 8.4 port 3311, account `dental_test`, DB `dental_shop_test` | Final full run: **86 tests, 85 passed, 1 skipped, 1,868 assertions**. The single skip is Firebase Auth Emulator integration. |
| `npm test -- --run` | Final full run including R18/R19 retry, stale-binary and denial/revalidation tests: **6 files, 67 tests passed**. |
| Admin `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm run build` | All PASS. Build emits the two existing Zod/Rollup annotation warnings. Previously unformatted `src/core/api/client.ts` and `src/features/identity/IdentityPanel.tsx` were formatted only; final full format check passes. |
| `vendor/bin/pint --test`; PHP lint over `app,bootstrap,config,database,routes,tests` | PASS. |
| `composer check-platform-reqs`; `composer audit` | PASS; no advisories. `composer validate --strict` exits 1 solely for the existing exact Laravel framework version pin warning. |
| `docs/audit/validate_openapi_coverage.py`; `docs/audit/test_openapi_coverage.py`; `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | PASS; 23 OpenAPI coverage tests passed. |
| `docs/audit/validate_foundation.py`; `docs/audit/validate_docs.py` | Both exit 0. Foundation reports 763 local link targets/167 Markdown files and leaves gates blocked/open. Docs validator emits existing source/narrative literal mismatches and semantic acceptance notice. |
| Independent review execution, CI, deployment, browser/device, live scanner/provider, publication | NOT RUN. No operational gate changed. |

**Disposition: CHANGES_REQUIRED — Stage B only.** Clean and populated B migration rehearsals, the finite B independent-process races, selected file constraints/boundaries, seven-route anonymous/revoked-session/missing-exact-grant denials, and the exercised Admin Web component cases now have local evidence. CAT-B01 remains incomplete because named staff and valid wrong-audience customer-bearer denial across all routes, plus pagehide/logout and pending `/me` revalidation during a B mutation, remain unexecuted. Do not mark READY_FOR_REVIEW. Stage A remains accepted. CAT-B02 remains NOT RUN; F02-API-015 and F02-API-022/023 remain policy-blocked. All seven implemented operations remain separate synthetic engineering scope, not F02 DONE. All operational gates remain OPEN. The independent reviewer has not executed these tests.

## F02-DRAFT-01 — remaining Stage B acceptance (2026-12-08)

This continuation started from verified `origin/main` `095fcf4bf81c876a3092f94782055973b7504ae0`. Stage A remains owner-accepted synthetic at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad`. The three remaining CAT-B01 groups are locally satisfied. This is synthetic local evidence only; no independent execution or Stage B owner acceptance is claimed.

### CAT-B01 remaining acceptance rows

| Group | Named test and actual assertions | Result |
|---|---|---|
| Authenticated audience and named staff | `CatalogEvidenceMySqlTest::test_all_seven_stage_b_routes_deny_without_the_exact_grant_and_have_no_effect`. The helper first creates and authenticates staff through actual owner user provisioning, activation and login. The staff fixture is attached to the seeded owner role containing all seven exact Stage B grants but has no `admin_owner_bootstrap` owner marker; `/admin/me` confirms a valid active session and route calls use current CSRF. A synthetic customer token is accepted by customer registration and `/api/v1/me` before being sent to all seven B routes. All seven staff calls return 403/FORBIDDEN; all seven customer bearer calls return 401/UNAUTHENTICATED. Each response has no protected data, and per-operation before/after snapshots assert no evidence, link, media, SKU version, receipt, catalog audit or storage file effect. Existing anonymous/revoked-session/missing-grant checks remain in this test. | PASS LOCAL on isolated MySQL 8.4.13, within the existing HTTP kernel and identity boundary. Focused run: 1 method/280 assertions; together with the exact media corpus, 2 tests/351 assertions. |
| Pending B write authorization and lifecycle | `IdentityPanel.test.tsx::fences a pending Stage B upload when a protected read is denied during unresolved IdentityPanel revalidation`; `...::fences a pending Stage B upload after IdentityPanel visibility invalidation and does not refresh protected data`; `...::discards an old Stage B completion on IdentityPanel logout and a different-principal login`. These render the actual `IdentityPanel`, Query provider, catalog component and shared Axios/MSW transport. Deferred upload responses resolve while `/me` is pending/fails, after `visibilitychange`, and after logout/new-principal login. Assertions cover no stale “Saved” message, no old SKU detail GET/refetch, no old retry under a new identity, removal of protected UI pending reauthentication, distinct old/new intent keys, and a newer principal’s upload remaining disabled/pending until its own response resolves. | PASS LOCAL. These are the requested pending B media mutation lifecycle cases; they complement the previously recorded preview/download/grant-loss tests. |
| Exact media limit and malformed decode | `CatalogEvidenceMySqlTest::test_catalog_upload_size_and_image_decode_boundary_corpus_has_no_rejected_effects`. A generated valid PNG with padded valid metadata is exactly 5 MiB; the test independently verifies its byte size and GD decode/dimensions, posts it through Laravel’s HTTP kernel and confirms 201 plus bounded, decodable re-encoded output. A valid JFIF-identifiable but structurally truncated JPEG and a PNG with recognizable signature/IHDR but invalid compressed image data are independently confirmed to fail GD decode, return 422/VALIDATION_ERROR, and preserve the full effect snapshot (rows/files/receipt/version/audit). Existing same-method 5 MiB+1 media rejection, 10 MiB evidence boundary/integrity, dimension/pixel limits and JPEG/PNG metadata stripping remain. | PASS LOCAL for the application/kernel boundary. No Apache/Nginx or external HTTP body-size limit is claimed or tested. |

The isolated test service was MySQL 8.4.13 at `127.0.0.1:3314`, `dental_shop_test`, `dental_test`, with `APP_ENV=testing`, `ADMIN_IDENTITY_ENABLED=true`, `DENTAL_MYSQL_TEST=1`, explicit `DENTAL_MYSQL_TEST_PORT=3314`, and a task-specific temporary private-storage root. Container, volume and network labels were verified as `codex.disposable=true`, `codex.scope=F02-DRAFT-01`. No elevated database account or CREATE DATABASE privilege was used. Existing 3308/3309/3310/3311/3313 services and the owner launcher/data were not accessed. The task-created 3314 resources are removed after final evidence capture and ownership-label verification.

### Final commands and results

| Command/check | Result |
|---|---|
| `php artisan test --env=testing --filter='test_all_seven_stage_b_routes_deny_without_the_exact_grant_and_have_no_effect|test_catalog_upload_size_and_image_decode_boundary_corpus_has_no_rejected_effects'` with the explicit isolated 3314 environment | 2 passed, 351 assertions. |
| `php artisan test --env=testing --filter='test_independent_processes_serialize_stage_b_uploads_and_child_preconditions'` | 1 passed, 56 assertions. The worker now validates the explicit disposable profile and enables only the synthetic scanner fixture; no application scanner default changed. |
| `php artisan test --env=testing` with the explicit isolated 3314 environment | **86 tests, 85 passed, 1 skipped, 1,966 assertions.** The skipped case is Firebase Auth Emulator integration; it is not evidence for a passed emulator or live scanner. |
| `npm test` | **6 files, 70 tests passed.** |
| `npm run format:check`; `npm run lint`; `npm run typecheck`; `npm run build` | PASS. Build includes the existing Zod/Rollup annotation-removal warnings. |
| `vendor/bin/pint --test tests/Feature/CatalogEvidenceMySqlTest.php tests/Feature/DraftCatalogConcurrencyMySqlTest.php tests/Support/draft_catalog_worker.php`; `php -l` on those three changed PHP files | PASS. |
| `composer check-platform-reqs`; `composer audit`; `composer validate --no-check-publish`; `composer validate --strict` | Platform requirements pass; no advisories. Non-strict validation reports the existing exact `laravel/framework` version pin warning. `composer validate --strict` exits 1 solely for that same existing warning; it is not counted as a pass. |
| `python docs/audit/test_openapi_coverage.py`; `python -m openapi_spec_validator docs/architecture/openapi-draft.json`; `python docs/audit/validate_openapi_coverage.py` | 23 tests passed; OpenAPI document valid; design coverage reports 42/285 with 243 incomplete (67 S02-G flagged), and explicitly does not measure runtime coverage. Existing release gates remain blocked/open. |
| `python docs/audit/validate_foundation.py`; `python docs/audit/validate_docs.py` | Foundation passes (764 local links/167 Markdown files, 274 operations, 144 requirement/rule refs, 90 test refs; S01 digest unchanged). Docs validator exits 0 with its existing source/narrative literal mismatches and semantic-acceptance notice. |

`identityApi.ts` now accepts the exact Stage B capability IDs already emitted by the approved backend projection, so the real IdentityPanel parses and exposes Stage B grants; malformed/unrecognized capability data remains rejected by the Zod schema. No API contract, grant policy, operation ID or production route was added or changed. A prior synthetic race assertion was corrected to identify the attach winner by its actual 201 status and to count a parent SKU audit only when the parent PATCH wins.

The owner `start-local.ps1` full Windows integration remains **NOT RUN** and separately tracked as owner-local smoke/operational evidence. The previously passing temporary snapshot migration/storage-root checks are carried forward; no Windows execution or owner 3309 access is claimed. Scanner remains disabled by default outside isolated tests.

### Per-operation disposition

| Operation | Disposition |
|---|---|
| F14-API-022 | Implemented synthetic catalog-only evidence upload, scoped `catalog_product_evidence` type, immutable original bytes/provenance and fail-closed fixture scan. No live scan assurance. |
| F14-API-023 | Implemented authorized evidence detail projection; raw storage keys are not returned. |
| F14-API-024 | Implemented authorized private download with verified original SHA-256 and byte length; no public link. |
| F02-API-018 | Implemented pending evidence attachment to draft SKU with aggregate ETag/version, audit and receipt behavior. It does not approve evidence. |
| F02-API-020 | Implemented private JPEG/PNG SKU media upload with bounded decode/re-encode and metadata stripping. Scanner remains synthetic/fail-closed. |
| F02-API-021 | Implemented authorized media unlink with retained private object; physical retention/disposal policy remains open. |
| F02-API-026 | Existing canonical operation implemented for authorized private media preview; no duplicate operation ID or public URL. |
| F02-API-015 | BLOCKED pending the approved proof/tracking checklist. |
| F02-API-022/023 | BLOCKED pending the approved buyer-class vocabulary. |
| CAT-B02 | NOT RUN. |

**Disposition: READY_FOR_REVIEW — SYNTHETIC for finite CAT-B01.** Stage A remains owner-accepted. The seven Stage B operations F14-API-022/023/024, F02-API-018, F02-API-020/021, and existing F02-API-026 are separate synthetic scope; no legal approval, publication, stock, price or public media effect is claimed. F02-API-015 remains BLOCKED by its approved proof/tracking checklist prerequisite; F02-API-022/023 remain BLOCKED by approved buyer-class vocabulary. CAT-B02 is NOT RUN. All operational gates remain OPEN. Independent review and owner acceptance are pending; this is not F02 DONE and no successor feature starts.

## UI-FOUNDATION-01 (2026-12-08)

Implementation scope and material deviations: see [UI foundation implementation record](../design/UI_FOUNDATION_01_IMPLEMENTATION.md). UI-FOUNDATION-01 changes only presentation/tokens in current client journeys; no backend, API, grant, data or auth logic changed.

### Automated local checks

| Client/check | Command | Result |
|---|---|---|
| Customer Web | `npm.cmd test -- --run` | **6 files, 31 tests passed**. Includes auth/provider regression suite and Arabic/English document direction plus keyboard-focus check. |
| Customer Web | `npm.cmd run lint`; `npm.cmd exec prettier -- --check src/App.tsx src/App.test.tsx src/core/theme/index.css`; `npm.cmd run typecheck`; `npm.cmd run build` | PASS. Vite build emits the two existing Zod/Rollup misplaced annotation warnings. A full-app `format:check` still flags three pre-existing unrelated files (`App.identity.test.tsx`, `core/api/client.test.tsx`, `core/api/client.ts`); changed-file Prettier check passes. |
| Admin Web | `npm.cmd test -- --run` | **6 files, 70 tests passed**. |
| Admin Web | `npm.cmd run lint`; changed-file Prettier check for App/theme/IdentityPanel/DraftCatalog/CatalogEvidencePanel; `npm.cmd run typecheck`; `npm.cmd run build` | PASS. A full-app `format:check` passed on the final changed files and currently reported all files formatted. |
| Customer Mobile | `flutter analyze --no-pub` from `customer-mobile/` | **No issues found.** The first analyze invocation upgraded `analysis_options.yaml` automatically; it was restored to HEAD and is absent from the final diff. |
| Customer Mobile | `flutter test --no-pub`; `flutter build apk --debug --no-pub` | NOT RUN for final code state. Earlier sessions stalled without returning exit status and were interrupted; their artifacts predate the final narrowed Flutter diff and are not accepted as proof. |
| Repository | `git diff --check` | PASS after normalizing changed Dart files to LF; Git prints expected local LF-to-CRLF conversion warnings for web sources. |

### Visual and manual evidence

No browser, emulator or screenshot inspection was run. UIF-02 responsive rendered evidence at Web 360/768/1440, Admin 1024/1440 and Mobile 360/390 therefore remains **NOT RUN**. Styling uses semantic classes, logical flow, native controls, explicit focus outline and scrollable mobile lists; these code properties do not replace rendered visual acceptance. No owner preview (3309), browser session, live provider or production data was accessed.

### Disposition

**READY_FOR_REVIEW** for implemented local presentation scope, pending independent review and owner acceptance. Known limits: no rendered visual inspection; Flutter test/APK exit status not captured; pre-existing mojibake Arabic literals remain; operational and F02 gates are unchanged. No F07/F06 or other business implementation is authorized.

> Historical initial submission record above is retained. The following focused correction section supersedes its Flutter test/build, mojibake and handoff statements for final acceptance evidence.

## UI-FOUNDATION-01 focused final acceptance (2026-12-08)

This correction pass follows reviewed submission `a171cfb0229c5879b17678c3824b7242aa29d616`. New proposed UIF-R01..R06 identifiers were checked against the register and had no prior entries; see [reconciled dispositions](REVIEW_FINDINGS.md#ui-foundation-01-focused-review-corrections-2026-12-08). Changes remain presentation-only: truthful admin anchors, semantic control boundaries and theme corrections. No backend retest, F07/F06, auth logic, API, provider or Flutter architecture changes were made.

### Final local commands

| Client/check | Command | Result |
|---|---|---|
| Admin Web | `npm.cmd test -- --run` | **PASS: 6 files, 71 tests.** Includes anonymous, denied and authorized catalog navigation states and verifies the authorized anchor resolves to the actual catalog section. |
| Admin Web | `npm.cmd run lint`; `npm.cmd run format:check`; `npm.cmd run typecheck`; `npm.cmd run build` | **PASS.** The build retains two existing Zod/Rollup misplaced annotation warnings. |
| Admin Web changed-file formatting | `npm.cmd exec prettier -- --check src/App.tsx src/features/identity/IdentityPanel.tsx src/features/identity/IdentityPanel.test.tsx src/features/catalog/DraftCatalog.tsx src/core/theme/index.css` | **PASS.** Full-app Prettier check also passes. |
| Customer Web | `npm.cmd test -- --run` | **PASS: 6 files, 31 tests.** |
| Customer Web | `npm.cmd run lint`; `npm.cmd exec prettier -- --check src/core/theme/index.css`; `npm.cmd run typecheck`; `npm.cmd run build` | **PASS.** Build retains two existing Zod/Rollup annotation warnings and the existing >500 kB bundle warning. |
| Customer Web full-app format | `npm.cmd run format:check` | **FAIL (format only):** Prettier reports `src/App.identity.test.tsx`, `src/App.tsx`, `src/core/api/client.test.tsx`, and `src/core/api/client.ts`. The changed theme file passes its focused check; those four files are unchanged in this correction diff. |
| Customer Mobile | `flutter test --no-pub` | **PASS: 59 tests; all passed.** Exit 0. |
| Customer Mobile | `flutter analyze --no-pub` | **PASS: no issues found.** Final-state exit 0; analyzer ran 25.7 seconds. |
| Customer Mobile formatting | `dart format --output=none --set-exit-if-changed lib/core/theme/app_theme.dart` | **PASS: 1 file, 0 changed.** |
| Customer Mobile debug APK | `flutter build apk --debug --no-pub` | **FAIL: exit 1 after 64.9 seconds** on the final code state. Ten Kotlin plugin compilation tasks failed while closing incremental caches; the trace reports plugin source under `C:\Users\man12\AppData\Local\Pub\Cache` and the Android project under `D:\Programing\Projects\dental_shop\customer-mobile` (“this and base files have different roots”), plus duplicate cache registration. Flutter also emitted its existing Kotlin Gradle Plugin integration warning. No cache cleanup, toolchain upgrade or destructive process action was taken. |
| Existing APK provenance | `customer-mobile/build/app/outputs/flutter-apk/app-debug.apk` | A 203,307,615-byte artifact exists with SHA-256 `0FD4A9C3A98CED7FBD526E7CDC544B2425E79BC99CC41CA6F6C81CDA5F2F5609`, last modified `2026-12-06T23:43:42.7645849Z`. It predates this correction and is explicitly **not accepted** as evidence. The failed Dec 8 build produced no confirmed final APK. |
| Documentation | `python docs/audit/validate_foundation.py`; `python docs/audit/validate_docs.py` | **PASS, exit 0.** Foundation validator checked 1,077 local links across 173 Markdown files, 274 source operations, 144 requirements/rules and 90 test references. It reports release gates as blocked/open as expected. Archive validator completed; it reports its historical semantic/application evidence as incomplete/NOT RUN. |
| Repository whitespace | `git -c core.whitespace=cr-at-eol diff --check` | **PASS** with the repository’s exact-byte Flutter CRLF convention (`customer-mobile/** -text`) recognized. Plain `git diff --check` flags carriage returns on the three modified Dart lines because those files are intentionally unnormalized; no spaces or other trailing whitespace were introduced. |

### Focused visual and text checks

No browser or emulator journeys/screenshots were performed: the project AGENTS instruction prohibits browser test journeys. UIF-02 remains **NOT RUN** for Customer Web 360/768/1440, Admin Web 1024/1440 and narrow overflow, Mobile 360/390, rendered Arabic/English states, focus/keyboard/text scaling, empty/error/busy/conflict layouts and actual touch-target geometry. DOM regression tests and source inspection are not substituted for rendered visual evidence. No owner preview (3309), production data, live Firebase or credentials were accessed.

The reachable Customer Web auth/account TypeScript source was scanned for common UTF-8 mojibake markers (`Ø`, `Ù`, `Ã`, replacement characters) and visible Arabic/English literals inspected; no confirmed mojibake was found, so no auth copy or locale behavior was changed. Contrast calculations from the implemented role colors: `#596C74` normal text is 5.49:1 on white and 5.15:1 on `#F5F8F9`; `#75868E` focus/control boundary is 3.78:1 on white, 3.54:1 on `#F5F8F9`, 4.25:1 on Flutter dark surface `#182326`, and 4.67:1 on dark background `#111A1D`. These calculations cover the named colors only and do not establish rendered WCAG conformance. The previous `#687A81` placeholder measured 4.48:1 on white and was replaced by the existing muted text role. Enabled/focus/error boundaries use distinct semantic theme roles; disabled styling remains intentionally muted. CSS and Material theme sources set affected control/button minimum heights to 48px/48dp; the effective rendered target width and scaling are unverified.

### Disposition

UI-FOUNDATION-01 is **READY_FOR_REVIEW** for the implemented presentation scope. UIF-R01 and UIF-R05 corrections are in code; UIF-R02 is partial (tests/analyzer pass, debug build failed); UIF-R03 remains NOT RUN; UIF-R04 found no confirmed defective text; UIF-R06 is corrected in the current handoff. Independent review and explicit owner acceptance remain pending. All operational gates remain OPEN; CAT-B02 remains NOT RUN; F02-API-015 and F02-API-022/023 remain policy-blocked. No successor feature or deployment is authorized.

## F07/F06 integrated design only (2026-12-08)

**Baseline:** inspected synchronized `main` SHA `b7e43e5898d7b1067f9577561074c7765ac563b0`. **Disposition:** READY_FOR_REVIEW — DESIGN ONLY; no application code changed and no F07/F06 implementation authorization is granted.

The source inspection confirmed canonical IDs F06-API-001..020 and F07-API-001..019 in `docs/architecture/api-operation-index.json` / S02 §5, but `rg` found no matching backend route, runtime class or migration. Current concrete schemas are identity, F02 categories/SKUs/idempotency, and F02 catalog evidence/media. No existing F07/F06 React screen or grant seed exists. Current SKU draft rows include tracking/expiry/threshold fields, which are not an approved runtime policy. Full FR/BR/TC/WF inventory and proposed operation/schema/authorization/lock/UX acceptance detail are in [the design](F07_F06_INTEGRATED_DESIGN_PROPOSED.md).

| Check | Actual result |
|---|---|
| `git status --short --branch`; `git rev-parse HEAD` after `git merge --ff-only origin/main` | `## main...origin/main`, HEAD `b7e43e5898d7b1067f9577561074c7765ac563b0`; owner `storage/` remained untracked and untouched. |
| Source requirement inventory via `rg '^### (TC-|SC-|BR-|FR-)' docs/features/F07.md docs/features/F06.md` | F07 all listed source FR/BR/TC IDs (including TC-X008) mapped; F06 all listed source FR/BR/TC IDs (including TC-X001) mapped; WF-03/WF-04 retained. No source ID was marked executed. |
| Operation inventory via S02 §5 + operation-index JSON | All 20 F06 and 19 F07 operation IDs/paths verified. They are registry/design rows, not runtime endpoints. |
| UI reference review | Read export README, Design System details and screen index; reviewed raw Super Admin ranges A11 33936–34015, A02 39384–39473, A17 47321–47380, A03 52262–52351 and raw Design System 1–110. These inform proposed semantic AR/RTL layout only; no F07/F06 rendered screen or screenshot exists. |
| Dependency/gate source read | DEP-002,003,004,012,013,014,017,027,030,033 and DG-01/05/06/07 checked against current registers. Their current statuses remain unchanged; named effects remain gated. |
| Runtime/app tests, MySQL, React/MSW, Flutter, browser/emulator, builds, CI, provider, deployment | **NOT RUN** (design-only, no app code changed). No test counts, screenshot or operational evidence claimed. |
| Independent design review / owner acceptance | **NOT RUN / pending**. |

Documentation and repository hygiene checks on the final design/documentation working tree:

| Command | Actual result |
|---|---|
| `python docs/audit/validate_docs.py` | Exit 0. 75 FR, 69 BR, 90 source tests, 64 entities, 353 fields, 50 relationships and 40 dependencies observed; no field attribute mismatches and no broken navigation links. It reports seven literal differences for existing F01 FR-ACC-005 / BR-069 narrative attributes (the F01 source is unchanged); validator labels semantic acceptance incomplete. This is repository preservation validation, not feature acceptance. |
| `git diff --check` | Exit 0 on tracked documentation changes. |
| `git diff --cached --check` | Exit 0 after staging all seven scoped documentation files, including the new design. |
| Sensitive-pattern scan of changed documentation | Two matches are pre-existing synthetic local test database variable values on unchanged historical TEST_EVIDENCE lines 370 and 404; no match was introduced by the new design or appended evidence. No live credential or secret was read or added. |
| Application/runtime checks | NOT RUN, by design; no application code changed. |

Preserve CAT-B02 **NOT RUN**, F02-API-015 and 022/023 **policy BLOCKED**, and every operational gate **OPEN**.


## F07/F06 consolidated design-review corrections (2026-12-08)

**Reviewed submission:** `2fd5f2732eab8a43f8ce765dc876fdbf72075389` (main and origin/main matched at correction start). **Scope:** documentation only; no application source, migration, OpenAPI contract, runtime operation, permission seed, provider, CI or deployment was changed. The final record remains READY_FOR_REVIEW — DESIGN ONLY pending independent review and explicit owner authorization.

The corrected design is [F07_F06_INTEGRATED_DESIGN_PROPOSED.md](F07_F06_INTEGRATED_DESIGN_PROPOSED.md). It resolves proposed INV-R01..R08 in design: effective S01 physical mapping, exact 39 indexed operations, PO history/hash, protected reservations, canonical S03 locks, count/recount, exact permissions/evidence prerequisites and stage-specific dependency boundaries. D-F07-01..05, D-F06-01..03, D-F14-01 and the operation-grant mapping remain proposals; no route/schema change is authorized. The catalog migration currently permits `draft/review/published/disabled` publication states; this repository contains no committed operational SKU rows or seeder. Test-only SKU codes remain synthetic, and the owner database was not queried.

| Command | Actual result |
|---|---|
| `python docs/audit/validate_docs.py` | Exit 0. 75 FR, 69 BR, 90 source tests, 64 entities, 353 fields, 50 relationships, 40 dependencies; no field attribute mismatches, no broken navigation links, 15 audit tooling hashes unchanged. Existing semantic validator reports 7 literal F01 FR-ACC-005/BR-069 narrative differences; F01 source was not changed. Semantic acceptance is explicitly incomplete. |
| `python docs/audit/test_openapi_coverage.py` | Exit 0; 23 operation-registry/pagination coverage validator tests passed. This checks progressive draft coverage, not F07/F06 runtime implementation. |
| Scripted comparison of design operation rows with `docs/architecture/api-operation-index.json` | 39/39 F06/F07 IDs, methods, paths, auth classes, and exact I/V/G/L flags matched; zero missing/extra/mismatched rows. Request/response semantics were cross-read against S02 §5. |
| `python docs/audit/validate_foundation.py` | PASS, exit 0. 1,110 local link targets across 175 Markdown files and S01 digest; 274 source operations, 144 requirements/rules, 90 test references, agent catalog, foundation navigation and draft JSON validated. OpenAPI reports 42/285 defined, 243 incomplete (67 S02 G-flagged), expected progressive coverage; runtime coverage is not measured. Existing release dependencies are reported BLOCKED/OPEN. |
| `git diff --check` | PASS (exit 0); no whitespace errors in tracked edits. |
| Changed-document secret/pattern inspection | No credentials or private key material added. Existing historic test database configuration text is not part of this correction diff. Owner `storage/` remains untracked and untouched. |
| Laravel/MySQL migrations/process races, React tests/build, Flutter checks/build, browser/emulator/rendered UI, CI, providers/deployment | **NOT RUN**, as required for this design-only correction. No application test result, screenshot or operational evidence is claimed. |

**Limits and gates:** synthetic F07/F06 cases are proposed, not executed. Evidence authorization and exact operation grants are prerequisites; F07-005 and F06-003 remain default-deny; F06-021/022 and all schema/DTO/evidence deltas are not approved. DEP-003/004/014 remain pre-launch blocking only for their real operational effects; conditional dependencies remain open for their affected behaviors. All policy/operational gates remain OPEN; CAT-B02 remains NOT RUN; F02-API-015 and F02-API-022/023 remain policy BLOCKED.

The final corrected commit SHA is recorded in the owner handoff after commit/push verification.

## F07-STAGE-01 prerequisite package (2026-12-08)

**Disposition:** READY_FOR_REVIEW — PREREQUISITES ONLY. **Baseline:** local `main` synchronized to `25820242c870166b0dfe04875cf59514ce21328f`; `storage/` remained untracked and untouched. The package is [F07_STAGE_01_PREREQUISITES_PROPOSED.md](F07_STAGE_01_PREREQUISITES_PROPOSED.md). No application, schema, registry, permission or route files changed.

| Check | Result |
|---|---|
| Source inspection | Confirmed canonical S02/index entries F07-API-001..017; no corresponding runtime route/service/migration/grant/UI. Existing F14 upload/detail/download remain catalog-scoped. No owner DB/3309 access. |
| Application tests, MySQL migrations/races, React tests/build, browser/rendered UI, CI, providers/deployment | **NOT RUN**; no implementation occurred and this submission is the prerequisite-only review boundary. |
| `python docs/audit/validate_docs.py` | Exit 0; 75 FR, 69 BR, 90 source tests, 64 entities, 353 fields, 50 relationships, 37 GAP records, 40 dependencies; no field-attribute mismatches or broken links. Seven existing F01 FR-ACC-005/BR-069 literal differences remain; F01 was not changed. |
| `python docs/audit/test_openapi_coverage.py` | Exit 0; 23 tests passed. This validates registry/pagination tooling, not runtime F07 coverage. |
| `python docs/audit/validate_foundation.py` | Exit 0; 1,132 local link targets across 177 Markdown files and S01 source digest; 274 operations, 144 requirements/rules, 90 test references; OpenAPI 42/285 defined, 243 incomplete as progressive draft (67 S02 G-flagged). Existing release gate reports remain OPEN/BLOCKED. |
| `git diff --check` | Exit 0; no whitespace errors. |
| Changed-file secret-pattern scan | Exit 1 with no matches (no credential/password/secret/private-key/API-key/token assignment patterns in new prerequisite artifact). |

No synthetic evidence or operational readiness is claimed. CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy BLOCKED; all operational gates remain OPEN. Independent review and explicit delta acceptance are required before application implementation.

## F07 Stage 1 bounded synthetic distributor scope (2026-12-08)

**Baseline:** `ba97d6ac0df6b0b46cb1766243273e8674996a43` (local `main` and `origin/main` matched at start). **Scope:** F07-API-001..004 only: canonical distributor list/detail/create/fact edit. No F07-005..017 operation is enabled. Owner `storage/` remained untracked and untouched.

| Command/check | Result |
|---|---|
| `npm test` in `admin-web` | PASS, 7 test files, 75 tests. Includes four DistributorPanel/MSW cases for capability-gated navigation, session-scope clearing and stable idempotent retry. |
| `npm run lint`; `npm run typecheck` in `admin-web` | PASS, exit 0. Session fixtures updated for the additive `purchasing_access` projection. |
| `npm run build` in `admin-web` | PASS, exit 0. Existing Rollup warnings about comment annotations in installed Zod package sources; bundle 496.44 kB JS / 157.10 kB gzip. |
| `npx prettier --check` on all changed Admin Web source/test files | PASS, all files formatted. Full-app formatter was not run. |
| `php -l` on changed AdminIdentity, DistributorController, migration, API routes and AdminIdentityMySqlTest | PASS, 5 files. |
| `vendor/bin/pint` then `vendor/bin/pint --test` on the five changed PHP files | Initial `--test` identified style in the new controller; Pint applied the configured fixers and the final `--test` passed. |
| `APP_ENV=testing ADMIN_IDENTITY_ENABLED=true php artisan route:list --path=admin/distributors` | PASS; exactly F07-API-001..004 registered in the synthetic testing environment. No database access in route registration. |
| `php artisan test` under the default SQLite test profile | PASS: 87 tests, 15 passed, 72 skipped, 51 assertions. MySQL-specific suites are skipped without explicit isolated-MySQL opt-in. |
| Focused `php artisan test --filter=test_synthetic_distributor_facts_require_exact_grants_and_preserve_canonical_contract` under default profile | SKIPPED (1): requires isolated MySQL. No API behavior assertion was executed. |
| Explicit isolated migration/test attempt with APP_ENV=testing, synthetic admin, `127.0.0.1:3308/dental_shop_test`, `dental_test` | NOT RUN: migration failed before execution with SQLSTATE[HY000] [2002], connection actively refused at 127.0.0.1:3308. TCP probes to 3308, 3309, 3310, 3311 and 3313 all returned false. No service was started, upgraded, or reconfigured. |
| `python docs/audit/validate_docs.py` | PASS, exit 0; source inventory validated. Seven historical F01 literal differences remain and F01 source was not changed. |
| `python docs/audit/test_openapi_coverage.py` | PASS, exit 0; 23 tooling tests. This does not assert runtime route coverage. |
| `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,134 local link targets across 177 Markdown files; 274 operations, 144 requirements/rules, 90 test references. Draft OpenAPI coverage 42/285; release gates are still OPEN/BLOCKED as registered. |
| `git diff --check` | PASS, exit 0; Git emitted expected working-copy LF-to-CRLF notices for files under configured Windows attributes. |

**Condition dispositions:** POInput documentation now follows S02 `{distributor_id,items}`; PO number and EGP are server-generated, and unsupported client `po_number` is covered by a MySQL test that is presently NOT RUN. Scoped I commands lock the idempotency key before current principal/session/grant/MFA; future PO lock ordering is documented but not executable because PO routes are absent. D-F14-01 remains a controlled proposal specifying typed actor-bound single-use pre-parent staging, expiry, hash/scan and subject binding; no procurement evidence route or F14 catalog grant was broadened. F07-001..004 use exact operation capability plus PERM-05; no role-label authority or owner wildcard. F07-005 remains default-deny.

**Not confirmed:** the distributor migration, feature-test behavior, MySQL constraints, populated upgrade, clean install, FK/unique lock effects and independent connection/process races. Rendered browser/device evidence was not requested or claimed; Admin Web evidence here is automated MSW/RTL. Synthetic application scope is READY_FOR_REVIEW only. DEP-004/014 and all operational gates remain open; CAT-B02 NOT RUN; F02-API-015/022/023 remain policy BLOCKED. Independent review is pending.


## F07 Stage 1 distributor focused correction (2026-12-08)

**Reviewed baseline:** `411e3bf9dc6ae474be76aa2f76548d6c7f6fd68f`. **Scope:** F07-API-001..004 only. This section supersedes the earlier Stage 1 entry's MySQL NOT CONFIRMED status. Results are local synthetic evidence, not independent execution, CI or operational acceptance. Owner `storage/` was left untracked and untouched.

### Isolated MySQL profile and migration evidence

Two task-specific disposable MySQL 8.4.13.1 services were used: `dental_f07_stage_01_clean` (`127.0.0.1:3314`) and `dental_f07_stage_01_upgrade` (`127.0.0.1:3315`), image `mysql:8.4` digest `sha256:dda33f32f0a2dce4cdbf3ffc3ea4db2a99d8f3fa4f22ad41986995f5b9fa46e5`, labels `codex.disposable=true`, `codex.scope=F07-STAGE-01`. Both use only the isolated `dental_shop_test` schema and `dental_test` account, with privileges scoped to that schema and no CREATE DATABASE privilege. MySQL returned version 8.4.13 and `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. No owner database or production credentials were used.

| Command / verification | Actual result |
|---|---|
| `php artisan migrate:fresh --force` on clean port 3314, actual repository migration registry | PASS; all 8 migrations completed, including canonical `distributors` migration. |
| `php artisan migrate:rollback --step=1 --force` then `php artisan migrate --path=database/migrations/2026_12_08_000001_create_distributors_table.php --force` on the empty clean fixture | PASS; only the last F07 migration rolled back, then re-applied. `migrate:status` showed it ran in the new batch. |
| Populated baseline rehearsal on port 3315 using `tests/Support/f07_stage_01_upgrade_rehearsal.php seed`, migrations through accepted identity/F02 A/B, then F07 migration | PASS; retained one admin, role/assignment, active session, category, SKU, evidence, audit and idempotency row. F07 added no grant seed. |
| `php artisan migrate:rollback --step=1 --force` on populated upgrade DB | Expected refusal, exit 1 with `Distributor facts are historical records; destructive rollback is not allowed.` The F07 migration remained `Ran`; follow-up verifier confirmed original baseline rows/session intact, distributor rows retained, evidence FK restrict, and no F07 grant seed. |
| `php tests/Support/f07_stage_01_upgrade_rehearsal.php verify` | PASS after rollback refusal. Preserved counts: 1 admin/role/assignment/session/category/SKU/document/audit/idempotency record, 2 synthetic distributors; session active; F07 grant not seeded. |
| Focused identity/distributor MySQL class: `php artisan test --env=testing --filter=AdminIdentityMySqlTest` with the explicit isolated port 3314 environment | PASS LOCAL: 30 tests, 961 assertions. Includes the distributor contract, current grants/MFA/session/audience/CSRF, canonical create/list/detail/PATCH, paging/filter/sorting, nullable evidence fail-closed, ETag, replay, audit/rollback, MySQL column/constraint checks, and unsigned high-ID DTO/ETag roundtrip. |
| `php artisan test --env=testing --filter=DistributorConcurrencyMySqlTest` | PASS: 1 test, 40 assertions using independent PHP processes and MySQL connections. Simultaneous same-key create and conflicting body, same-ETag PATCH race, and grant revocation/current replay behavior verified by persisted row/audit/receipt counts. |
| Full affected Laravel suite: `php artisan test --env=testing --display-errors` with isolated port 3314 and a unique temporary `CATALOG_PRIVATE_ROOT` | PASS LOCAL: 88 tests, 87 passed, 1 Firebase Auth Emulator skip, 2,130 assertions. The first run without the private root had one unrelated setup error; a subsequent run with that root passed. |

MySQL constraints were checked against `information_schema`: `id` and nullable `terms_document_id` are `BIGINT UNSIGNED`; `version` is `INT UNSIGNED`; actual MySQL CHECK rejects unsupported status and version 0. A distributor ID above signed 64-bit range (`9223372036854775815`) round-tripped through an authorized HTTP detail DTO and ETag without precision loss. The upgrade rehearsal verified the canonical evidence FK with `ON DELETE RESTRICT` by attempting evidence deletion while referenced. Clean and populated tests used separate disposable servers because the authorized test account cannot create databases. The historical 3308 Compose profile was not used or modified.

### API and Admin Web

- List contract is allowlisted: status, search, `sort_by`, `sort_direction=asc|desc` (default `desc`), page and per_page (1..100, default 20). Same-direction numeric ID tie-break is deterministic; sort by ID avoids duplicate ordering. Tests cover equal-name pagination, explicit directions/default ordering, status/search, escaped `%`/`_`, invalid filters/directions, out-of-range page, missing/invalid IDs and query rejection on non-list methods. Origin/CSRF/read guards use the existing Admin Web session contract.
- OpenAPI progressive coverage adds only F07-API-001..004 and the canonical Distributor DTO. Nullable terms evidence is documented; non-null remains `POLICY_NOT_APPROVED` and no procurement evidence permission or endpoint was added. The source S02 operation index and its request DTOs remain unchanged.
- Exact operation/source permission cases include named staff with both PERM-05 and the operation code, source-only and operation-only denial, owner without operation grant, owner stale MFA, customer bearer, wrong origin, invalid CSRF, session/grant revocation, and unknown F07-005 absence. The I receipt stores only ID, status and version; names, contact details and evidence are omitted from `safe_result`. Replay returns a redacted summary with the original ID/status/version/ETag under fresh authorization. Existing MFA policy is unchanged; no role-label wildcard or production grant seed.
- `npm test -- --reporter=dot` in `admin-web`: PASS, 7 files, 85 tests. MSW/RTL covers list-only, list+detail/edit, read-only detail, create-only, pagination/filter requests, timeout after server acceptance with original-key replay, REQUEST_IN_PROGRESS, stale detail after read-grant loss, mutation after scope change/unmount, stale ETag recovery and preserved draft, and list error recovery.
- `npm run lint`, `npm run typecheck`, `npm run build`, and full `npm run format:check`: PASS, exit 0. Build retains two existing Rollup warnings from installed Zod comment annotations; output 496.44 kB JS / 157.10 kB gzip. Changed-file Prettier check also passed.
- Changed PHP `php -l` (8 files) and `vendor/bin/pint --test` (8 files): PASS. `APP_ENV=testing ADMIN_IDENTITY_ENABLED=true php artisan route:list --path=admin/distributors` confirms exactly operations 001–004; F07-005 is absent.
- Rendered browser checks and screenshots: NOT RUN under root project instruction prohibiting browser test journeys. No rendered or WCAG claim is made. Flutter, Customer Web, CI, providers and deployment were not run or changed.

### Documentation and finding dispositions

- F07-R01..R05 are RESOLVED LOCALLY and READY_FOR_INDEPENDENT_REVIEW, not accepted/closed. R01 has actual isolated MySQL install/upgrade/constraints/refusal/race evidence. R02 has exact S02 list behavior and progressive OpenAPI contracts. R03–R05 have exact-grant journey, bounded list/detail UI and async/retry fencing checks.
- `python docs/audit/test_openapi_coverage.py`: PASS, 23 tests. `python docs/audit/validate_foundation.py`: PASS; 1,139 local link targets across 177 Markdown files; 274 source operations, 144 requirements/rules, 90 test references; OpenAPI progressive coverage 46/285 (239 incomplete, 67 S02 G-flagged); all operational release gates remain reported OPEN/BLOCKED.
- `python docs/audit/validate_docs.py`: PASS with the 7 inherited F01 FR-ACC-005/BR-069 literal differences; F01 was not changed.
- `git diff --check`: PASS. Changed-file secret-pattern scan matched only the documented disposable synthetic MySQL test credential in test helpers and historical evidence; no production credential or key material was found. `storage/` remains untouched/untracked.

**Limits:** only the synthetic distributor foundation is submitted. F07-005..017, D-F07-01/02/03/05, D-F14-01, later PO/evidence/quote slices and production grant assignment remain gated/unaccepted. Rendered UIF-03 evidence remains NOT RUN. CAT-B02 remains NOT RUN; F02-API-015 and F02-API-022/023 remain policy BLOCKED. Every operational gate remains OPEN. Independent review and owner acceptance are still required.


## F07 Stage 1 distributor acceptance and procurement evidence/quote prerequisites (2026-12-08)

**Reviewed baseline:** `8f07bc4134f27ac94101814d03043146bc9a1aee`; local `main` and `origin/main` matched at start. Independent review disposition is GREEN FOR BOUNDED SYNTHETIC PROGRESSION for the earlier F07-API-001..004 source scope only. This section records local focused corrections and a proposal for later quote/evidence work. Independent execution, owner acceptance of new deltas, operational acceptance, CI and rendered UI are not claimed. Owner `storage/` remained untracked and untouched.

### Local Admin Web results

| Command | Result |
|---|---|
| `npm test -- --reporter=dot` in `admin-web` | PASS: 7 test files, 90 tests. Focused DistributorPanel cases cover replay acknowledgement/create-only, authorized detail fetch before edit, same-session grant projection preserving create key, uncertain PATCH/5xx reconciliation, failed GET retry, identity refresh on grant loss and explicit draft review. |
| `npm run lint` | PASS, exit 0 after changing the revocation-test render holder to a `const` ref object. An earlier lint attempt found that test-only `prefer-const` issue; it was corrected and rerun. |
| `npm run typecheck` | PASS, exit 0. |
| `npm run build` | PASS, exit 0. Existing Rollup notices concern pure-annotation comments in installed Zod sources; output 496.44 kB JS / 157.10 kB gzip. |
| `npm run format:check` | PASS, entire Admin Web tree formatted. |
| Rendered browser/device journey or screenshot | **NOT RUN**. RTL/MSW is not rendered visual evidence; no WCAG/visual acceptance claim. |

### Local isolated MySQL / Laravel results

The existing task-specific disposable container `dental_f07_stage_01_clean` was verified by `codex.disposable=true`, `codex.scope=F07-STAGE-01` labels before start and was bound only to `127.0.0.1:3314`. A read-only runtime query confirmed `dental_shop_test`, MySQL `8.4.13`, account `dental_test@%`, and SQL mode `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Test runs used `APP_ENV=testing`, `ADMIN_IDENTITY_ENABLED=true`, `DENTAL_MYSQL_TEST=1`, port 3314 and `dental_test`; no owner DB, 3309 preview, production credential or privileged account was used. The verified disposable container was stopped afterward; no container/volume cleanup was performed. No migration changed in this continuation; earlier clean/populated migration rehearsals remain the evidence and were not rerun.

| Command | Actual result |
|---|---|
| `php artisan test --env=testing --filter=MySqlFoundationTest` with isolated profile | PASS: 2 tests, 15 assertions; test-profile guard and independent connections verified. |
| `php artisan test --env=testing --filter=test_synthetic_distributor_facts_require_exact_grants_and_preserve_canonical_contract` | PASS: 1 test, 126 assertions. Confirms replay receipt ETag cannot be used as canonical PATCH If-Match. |
| `php artisan test --env=testing --filter=AdminIdentityMySqlTest` | PASS: 30 tests, 963 assertions. This shared Identity/F02/distributor class is not 30 distributor-only cases. |
| `php artisan test --env=testing --filter=DistributorConcurrencyMySqlTest` | PASS: 1 test, 40 assertions using independent PHP workers/DB connections; the previously recorded race cases remain unchanged. |
| `php artisan test --env=testing --display-errors` | PASS: 88 tests total, 87 passed, 1 Firebase Auth Emulator skip, 2,132 assertions. An exploratory attempt omitted `ADMIN_IDENTITY_ENABLED=true` and failed its synthetic profile assumptions; the corrected explicit profile and final full suite passed. |

This validates local MySQL HTTP behavior for the existing distributor foundation. No quote, procurement-evidence, cleanup or F14 operation ran. Migration tests were not repeated because this continuation adds no migration.

### Source/style/documentation checks and limits

`php -l` on the changed DistributorController and AdminIdentityMySqlTest: PASS, exit 0. `vendor/bin/pint --test app/Purchasing/DistributorController.php tests/Feature/AdminIdentityMySqlTest.php`: PASS, exit 0. `python docs/audit/validate_docs.py`: exit 0; 75 FR, 69 BR, 90 source tests, 64 entities, 353 fields, 50 relationships, 37 GAP records, 40 dependencies; seven inherited F01 FR-ACC-005/BR-069 literal differences remain and F01 was untouched. `python docs/audit/test_openapi_coverage.py`: exit 0, 23 tests passed. `python docs/audit/validate_foundation.py`: exit 0; 1,156 local links / 177 Markdown files, 274 source operations, 144 requirements/rules, 90 test references; progressive OpenAPI 46/285 defined (239 incomplete, including 67 S02 G-flagged); expected release-gate OPEN/BLOCKED output. Final `git diff --check`: PASS, exit 0. Added-line secret scan for private-key markers, cloud tokens and credential assignments: 0 matches. This continuation changes only the distributor controller/test, Admin Web panel/tests, and development documentation. No quote/evidence migration, route, permission seed, operation index, OpenAPI path, Customer Web, Flutter, provider, CI or deployment changed. Quote/evidence tests and behavior are **NOT RUN** because exact routes/schema/grants remain unaccepted proposals. Historical prerequisite-only NOT RUN statements remain accurate for that checkpoint; later successful local MySQL evidence supersedes them for F07-API-001..004 only.

**Disposition:** local corrections and this controlled proposal are READY_FOR_REVIEW, not APPROVED/DONE. Next decision boundary is independent review plus explicit accept/reject of D-F14-PROC-01 (F14-API-034..036), D-F14-PROC-02 (staging schema/lifecycle), and D-F07-03 (F07-009 comparison DTO). F07-005 remains default-deny; quote/evidence routes remain unavailable. D-F07-01/02/05 and PO work are out of scope. Operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.


### F07 Stage 1 — corrected quote/evidence proposal checks (2026-12-08)

This was a documentation-only correction against the current synchronized `main` baseline `9911efc224185936c0b360fc89d5353eda8d613e`. The independent GREEN source review and local synthetic test evidence for F07-API-001..004 remain as recorded in the preceding section; neither is repeated or upgraded here.

- Reviewed canonical S02 pagination, F07-006..009 contracts, PERM-05/MFA classifications, F07 FR-PUR-002/WF-04, current catalog evidence authorization, private storage reference deletion behavior, and the current S01 `distributor_quotes`/`document_evidence` schema.
- Corrected proposal text for F-class evidence operations, capability + parent-read authorization, replay response variants, expiry behavior without deletion, F07-004 evidence-link replacement restriction, quote recording without an invented distributor status guard, and deterministic DEP-033 comparison labels.
- No application code, route, API index, OpenAPI, grant, migration, database, MySQL profile, private storage, Admin Web, Flutter, provider, CI or deployment was changed or exercised. Quote/evidence HTTP tests, MySQL migrations/races, UI tests/build and rendered journey are **NOT RUN** because controlled acceptance is absent and the operations remain unavailable.
- No independent execution is claimed. Operational gates remain OPEN; CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy BLOCKED.

Validation actually run from the repository root: `python docs/audit/validate_docs.py` exited 0 with seven inherited F01 FR-ACC-005/BR-069 literal differences (F01 unchanged); `python docs/audit/test_openapi_coverage.py` exited 0 (23 tests); `python docs/audit/validate_foundation.py` exited 0 (1,156 local links across 177 Markdown files; 274 source operations; expected release gates OPEN/BLOCKED); `git diff --check` exited 0 after removing one trailing blank line. Changed-document secret-pattern scan for private-key headers and common cloud/API credential assignments found 0 matches. No test was added or run because this is a documentation-only prerequisite correction.

## ARCH-BASELINE-01 — documentation only (2026-12-09)

Source review at f0d1850f4248b781a13221a8f28dbb916051668a and external xcross 2b4f55fa418a2a69fd47c774be13443f11ec310b; non-truncated tracked inventories recorded in [verification source inventory](TEST_VERIFICATION_SOURCE_INVENTORY.md). [Testing standard](TESTING_AND_ARCHITECTURE_STANDARD.md) and [implementation brief](ARCH_BASELINE_01_IMPLEMENTATION.md) prepared. No application/test implementation, local test execution, migration, build, browser, CI or operational check performed; all new architecture/meta-check execution NOT RUN. No earlier test results upgraded.
## ARCH-BASELINE-01 implementation (2026-12-09)

**Disposition:** `READY_FOR_REVIEW` for the architecture verification support task. Local execution only; independent review/acceptance remains pending. Roadmap remains sequence 4/10. Baseline was synchronized `main` at `5287b18e14bac48c2ad90b9c97f9d7ebcfa83fbe` (`HEAD == origin/main` before edits). The final source SHA and all-scope runner report are recorded at commit handoff.

### Implemented verification coverage

- `ARCH-BE-001..003`: Laravel source discovery, PHP syntax parsing and business/HTTP dependency checks, with valid/invalid fixture tests.
- `ARCH-WEB-001..006`: AST-based import graph/source checks independently for Admin Web and Customer Web. The Admin Web `IdentityPanel` composition aggregate was moved from `features/identity` to `src/app` to align the actual graph with S04; its imports and existing tests were updated, with no behavior change.
- `ARCH-MOB-001..005`: Dart AST source discovery, syntax/import/cycle checks and positive/negative fixtures, using the already locked `analyzer` package as a direct test-only dependency. No production Flutter dependency changed.
- `ARCH-CONTRACT-001`: a shared synthetic API failure envelope is consumed by Laravel's actual response renderer, both React Zod schemas and Flutter's actual Dio mapper, with malformed-contract tests.
- `ARCH-WF-001..005`, `ARCH-RUN-001..003`, `META-INVENTORY`: runner scope/failure/no-op/manual-only checks, current result reporting, Windows batch dispatch and a test proving each of the 112 current instruction files appears exactly once in the generated matrix.
- Comprehensive source inventory: 112 instruction documents (29 rules, 56 skills, 23 workflows, 4 `AGENTS.md` files), with S01–S05 authority traced separately in [the matrix](../architecture/architecture-test-matrix.md). No xcross source code, copied test code or dependency was added.

### Actual local runs

| Command | Result |
| --- | --- |
| `composer test` from `backend/` | Exit 0; project PHPUnit runner: 112 tests, 21 passed, 91 skipped, 67 assertions. The repository runner reports the aggregate skip count but did not emit individual skip reasons. No MySQL business test profile was enabled for this architecture-support task. |
| `php artisan test --testsuite=Architecture` | Exit 0; 5 tests, 9 assertions. |
| `php artisan test tests/Feature/ApiExceptionTest.php` | Exit 0; 12 tests, 46 assertions, including actual response-renderer golden contract. |
| `php -l` on the three changed PHP test files; `vendor/bin/pint` then `vendor/bin/pint --test` on those files | Syntax checks passed. The first Pint check identified three normal formatting fixers; targeted Pint corrected only the changed tests, and the repeated check passed. |
| `npm test -- --reporter=dot --maxWorkers=1` from `admin-web/` | Exit 0; 108 tests in 10 files. Includes TypeScript architecture AST self-tests and the actual client golden test. A prior default-worker attempt under host memory pressure exited 1 with 17 failures, led by 5-second IdentityContinuity timeouts; the affected continuity suite passed in the serial run after its mock path was aligned with the moved composition component. |
| Customer Web full-suite runs | An earlier `npm test -- --reporter=dot` exited 0 with 32 tests in 7 files before a type-only `ApiFailure` inference correction. On the current source, `npm test -- --reporter=dot --maxWorkers=1` exited 1: 13 passed, 3 timed out at 5 seconds, and a Vitest fork worker failed to start; only 16 tests across six files were reported before the worker error. The current-source `test:arch` and golden suites pass in the all-scope runner; lint, typecheck, build and changed-file formatting also pass. Host memory was 80–95% during these repeated runs. Treat the complete Customer Web current-source suite as **NOT CONFIRMED** due process/worker timeouts, not as a code pass. |
| `npm run lint && npm run typecheck && npm run build` in both React apps | Exit 0 in each app. Vite emitted existing Rollup/Zod annotation warnings; Customer Web also emitted its existing >500 kB bundle-size warning. |
| Changed-file Prettier checks in both React apps | Exit 0 for every changed TS/TSX file. Full-app `npm run format:check` exited 1 on existing untouched files: Admin `src/features/purchasing/purchaseOrderApi.ts`, `PurchaseOrderPanel.test.tsx`, `PurchaseOrderPanel.tsx`; Customer `src/App.identity.test.tsx`, `src/App.tsx`, `src/core/api/client.test.tsx`. These unrelated format deviations were not rewritten. |
| `flutter analyze` from `customer-mobile/` | Exit 0; “No issues found” (317.6 seconds). |
| `flutter test` from `customer-mobile/` | Exit 0; 63 tests passed, including architecture and shared-golden tests. |
| `python -m unittest discover -s scripts/architecture -p 'test_*.py' -v` | Exit 0; 8 runner/source-inventory regression tests passed. |
| `python scripts/architecture/source_inventory.py` | Exit 0; generated matrix contains 112 instruction sources. |

`flutter pub get --offline` resolved the existing locked `analyzer` 10.0.1 as a direct development-only dependency; it did not upgrade package versions. Flutter tooling auto-added platform/build excludes to `analysis_options.yaml`; that incidental change was restored. No Dart/Flutter formatter or code generator was run, in accordance with mobile rules.

`python scripts/architecture/verify_architecture.py --scope all` previously exited 0 with **13/13 checks PASS**: backend architecture/API golden; Admin Web; Customer Web; Flutter; the three documentation/OpenAPI/foundation validators; backend, Admin, Customer and Flutter contract goldens; and runner/meta tests. A final re-run is performed after the runner's Flutter commands were changed to `--no-pub`, avoiding SDK auto-migration of tracked Flutter settings. The machine-readable `.architecture-runs/latest.json` records each run timestamp, pre-commit baseline SHA, diff fingerprint, check names and exact exits. The runner executes only local source/tests/docs checks, no CI or browser.

### Open findings and exclusions

- Three existing Flutter composition deviations remain open and are named in [the matrix](../architecture/architecture-test-matrix.md): `features/intro/presentation/widgets/language_bottom_sheet.dart` directly reads/builds Cubit state in a Widget; `features/auth/presentation/views/firebase_customer_auth_view.dart` hosts a listener/builder in a View; `features/auth/presentation/views/firebase_customer_identity_settings_view.dart` hosts state builders in a View. They were not refactored or allowlisted in this baseline.
- The two full-app Prettier checks remain failed on the unrelated files listed above; changed-file format checks pass.
- No business MySQL migration/clean-upgrade/rollback/race, Flutter APK/build, Customer Web/Flutter UI browser/device run, CI dispatch, deployment, provider/live service, production log/storage/scanner or operational gate was exercised. Browser journeys are explicitly prohibited by root `AGENTS.md`; Flutter APK is not required for this static/test-support task.
- No change to approved feature contracts, business rules, grants, production capability, F07/PO behavior, or open operational decisions. Existing seven historical F01 semantic differences were not modified.

## ARCH-BASELINE-01 — focused corrections and final local verification (2026-12-09)

This dated addendum supersedes the earlier unresolved ARCH-R01..R07 rows above where explicitly stated. Baseline was reviewed `734c3d8bbe5f6e5cf93ee2dc4dcf9f58e2c687b1`; source review and local execution are distinct. Current outcome is **READY_FOR_REVIEW**, not independent acceptance. PO evidence is separately identified and does not expand the architecture task.

| Finding | Local disposition | Evidence |
| --- | --- | --- |
| ARCH-R01 Laravel | Corrected. AST/name resolution checks namespace, alias and fully-qualified boundaries plus controller/service responsibility; valid and adversarial fixtures. | `php artisan test --testsuite=Architecture`: 7/7, 14 assertions; Pint and PHP syntax pass. |
| ARCH-R02 React | Corrected. TypeScript program discovery/resolution detects Axios/fetch bypasses, aliases/re-exports, unresolved internal edges, and tsconfig-excluded source; fixtures cover valid and adversarial imports. | Both web `test:arch`: six checker tests plus actual golden test; included again in both full suites. |
| ARCH-R03 Flutter | Corrected in checker and three legacy compositions, preserving View–Section–Widget/GetIt conventions. | `flutter test --no-pub`: 64 tests passed; `flutter analyze`: no issues. Flutter formatter and APK/build were not run under mobile instructions/scope. |
| ARCH-R04 workflows | Corrected using parsed YAML structure across all workflow files; checks disabled steps, comments/no-op commands, conditions/bypass, swallowed failures and triggers. | Python runner/meta suite covers positive and negative workflow fixtures. |
| ARCH-R05 runner | Corrected: required scopes/tools, nonzero test counts, stale report invalidation, source-change fingerprint, exit checks, UTF-8 and Flutter count parsing. | 15 Python meta tests; final all-scope runner report confirms 13/13 checks, source unchanged during execution. |
| ARCH-R06 traceability | Corrected: stable rule-level IDs; each source section maps to executable checks or explicit manual/runtime disposition. | Matrix generated from 112 current instruction sources; 3,680 rule/section rows; unique/stable ID and drift tests pass. |
| ARCH-R07 Customer Web | Corrected. Full current-source tests and outstanding formatting violations resolved without removing tests. | Customer Web: 7 files/32 tests, lint/typecheck/build/format pass. Admin Web: 10 files/108 tests and same checks pass. |

### Final architecture and application commands

| Command | Result |
| --- | --- |
| `python scripts/architecture/verify_architecture.py --scope all` | Exit 0; 13/13 checks. Machine report `.architecture-runs/latest.json`, run id `2026-12-09T20:49:55.716127+00:00`, baseline `734c3d8...`, `source_changed_during_run=false`. Includes backend AST/golden, both web AST/golden, Flutter architecture/golden, docs/OpenAPI/foundation validators and Python meta tests. |
| `php artisan test --testsuite=Architecture` | Exit 0; 7 tests, 14 assertions. |
| `php -l app/Purchasing/PurchaseOrderController.php`; `php -l tests/Feature/ProcurementQuotesMySqlTest.php`; `vendor/bin/pint --test ...` | All exit 0. |
| `python -m unittest discover -s scripts/architecture -p 'test_*.py' -v` | Exit 0; 15 tests. Includes runner failure/zero-count/source-change and workflow structure regressions plus matrix IDs. |
| `python docs/audit/validate_docs.py` | Exit 0; seven pre-existing F01 FR-ACC-005/BR-069 literal differences remain unchanged. |
| `python docs/audit/test_openapi_coverage.py` | Exit 0; 23 tests. |
| `python docs/audit/validate_foundation.py` | Exit 0; 1,258 local link targets across 185 Markdown files; 274 source operations, 144 requirements/rules and 90 test references validated. Operationally blocked/open source operations are expected. |
| `git -c core.whitespace=cr-at-eol diff --check` | Exit 0. Repository tracks Flutter files with CRLF and `-text`; this setting treats those line endings correctly. Plain `git diff --check` reports CR as trailing whitespace on added Dart lines. |
| `npm test -- --reporter=dot --maxWorkers=1` in `customer-web/` | Exit 0; 7 files/32 tests. Serial one-worker mode avoids prior host worker-start/timeouts and runs all suites. |
| `npm test -- --reporter=dot --maxWorkers=1` in `admin-web/` | Exit 0; 10 files/108 tests. |
| Web `npm run lint`, `npm run typecheck`, `npm run build`, `npm run format:check` | All four checks passed in each web app. Builds retain existing Vite/Zod annotation notices; Customer Web retains its bundle-size advisory. |
| `flutter test --no-pub`; `flutter analyze` | Exit 0; 64 tests and no analyzer issues. No Flutter formatter/APK/build. |

### PO evidence — separately traceable scope

`PurchaseOrderController::completedReplay()` now consumes the already-parsed canonical request array, so exact approve/commit retries no longer throw while decoding an array as JSON. Focused `ProcurementQuotesMySqlTest` passed 18 tests/653 assertions; its independent approve/commit replay race test passed 1 test/72 assertions. The final full isolated MySQL Laravel suite passed 114 tests (113 passed, one Firebase emulator skip), 2,807 assertions. The concurrency test uses independent worker processes/connections and proves one durable effect with equivalent safe replies.

Verified disposable MySQL 8.4.13 profiles were loopback ports 3316 and 3317, labeled `codex.disposable=true` with task-specific scope. Strict SQL mode and database-scoped test account were verified before writes. On the populated-upgrade profile, the final two PO migrations were rolled back and reapplied. Counts and serialized-row SHA-256 fingerprints remained unchanged for identity, roles/assignments, sessions, owner bootstrap, catalog/SKUs, evidence, audit/idempotency and distributor/quote rows. PO tables and PO-specific stages/history were empty before and after. No owner DB, preview port 3309, real credentials or `storage/` files were accessed. This does not cover all PO-IMP-R01..R06 concurrency/fault vectors, close DEP-004/014/017/033, or imply PO independent acceptance.

Populated-profile preservation fingerprints (ordered rows serialized by the existing verification script; before and after rollback/reapply values were identical):

| Table | Rows | SHA-256 |
| --- | ---: | --- |
| `admin_users` | 1 | `7b99c7179f42f4e1e182e82dfa5d04995be2e4b69a2e030dd51b588044fab817` |
| `admin_roles` | 1 | `09da4065d58c03f65636583119b2c8259cc818124ce3665832a9f29320fd41ea` |
| `admin_role_assignments` | 1 | `207dc6966f18fe376387479da040a90e2a1766f7ba487c449292fa96d65c038d` |
| `admin_sessions` | 1 | `ed0191b4f3f2410151a289e7f34056d3956b598b651b417243d43e5449215dc5` |
| `admin_owner_bootstrap` | 1 | `76ad4b4b85d77b9c3b8548324b7ff022846e9adefba6a83e5179a4f7c9859591` |
| `categories` | 1 | `a1cd34441b83bbe33976dea511577981298cef5dcc558a4c38892a27aa0e09c4` |
| `skus` | 1 | `73e23a29570c5fda73ce93d829c8567a06a760998e7f11d9eb56b0d67e001a4d` |
| `document_evidence` | 1 | `d645ade79ccecbcc81f4d0d1cf223afe352c62ba2ca9db7024da9b069f44b523` |
| `audit_events` | 1 | `71d3d446e4fcb5db68de4521ecab7850005de9e0edce3934e40b45b6cf126f8a` |
| `idempotency_records` | 0 | `35786c7117b4e38d0f169239752ce71158266ae2f6e4aa230fbbb87bd699c0e3` |
| `distributors` | 1 | `d71fc02e2ae26a3fc3fe6b0bf770e83add133ab033a7cff49738b0de6d18d066` |
| `distributor_quotes` | 1 | `902d06a988640dcb0f9f846a176a1729c8ebf2afc1dde44d0f46e028d8b1d387` |

The migration registry showed the two PO migrations in the final migration batch. Rollback was performed against that verified disposable profile only; identity/F02 and accepted distributor/quote rows remained populated and byte-stable by the fingerprints above. PO aggregate/revision/approval and PO-specific evidence tables had zero rows; this rehearsal demonstrates populated-upgrade preservation, not populated PO rollback behavior.

### Resolved earlier attempts and limits

Earlier in this correction pass, focused PO tests exposed two replay failures; the decoder/hash implementation was corrected and the final focused/full suites above passed. An initial worker race returned 503 because the worker lacked the private synthetic root; the fixture now passes that root and the independent race passes. The first source-matrix generation exposed broken prose links; link rendering was corrected and final documentation validation passes. The first unified runner attempt failed its own test-count parser on UTF-8 Node output and Flutter progress beginning `+0`; parser tests were added and the final run passes. These initial failures are retained rather than hidden.

No browser journey was run because root `AGENTS.md` prohibits it. No independent reviewer test execution, CI dispatch, deployment, production logging/proxy, live scanner/storage or launch evidence is claimed. Seven inherited F01 semantic warnings remain out of scope. All operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 remain policy BLOCKED. No Stage 2 work is included.


## ARCH-BASELINE-01 and F07 PO bounded evidence closure — 2026-12-10

**Reviewed baseline:** `4e8ecb91fd2ac338ecebaaad2c8077e3c490ac33`. **Local checkout before edits:** same SHA as `origin/main`; no pre-existing tracked modifications were present. `storage/` was untracked and left untouched. This is a corrective local execution record, not independent reviewer execution or acceptance.

### Verified isolated MySQL profile

The authorized foundation testing service at loopback 3308 was inspected and left untouched because it has a persistent volume and pre-existing synthetic rows. The active test target was the task-labeled disposable MySQL container `dental-f07-proc-clean-20261209`, bound only to loopback port 3316, with no mounts and labels `codex.disposable=true`, `codex.scope=F07-PROC-001`. Read-only verification confirmed MySQL 8.4.13, database `dental_shop_test`, database-scoped account `dental_test`, strict SQL mode including `STRICT_TRANS_TABLES`/`NO_ZERO_DATE`/`NO_ENGINE_SUBSTITUTION`, and UTC `+00:00`. The test profile used `APP_ENV=testing`, synthetic identity, owner preview disabled, `DENTAL_MYSQL_TEST=1`, and private roots under `C:\Users\man12\AppData\Local\Temp\dental-shop-procurement-test-2622aad229d145bbb7972a068d711c95`. Credentials are omitted. No owner DB, port 3309, real files, tracked storage or migrations were used. Existing migration fingerprints and rollback/refusal evidence are carried forward because no schema changed.

### New and repeated local execution

| Check | Exact command / scope | Result |
| --- | --- | --- |
| Focused PO + procurement HTTP/MySQL | `php artisan test tests/Feature/ProcurementQuotesMySqlTest.php --display-errors` with the verified profile | PASS: 18 tests, 673 assertions. Includes the new receipt completion fault rollback for approve and commit, successful same-key retries, completed commit replay returning equivalent safe data, changed-intent conflict, forbidden query rejection, and existing independent same-key approval/commit process races. |
| Laravel architecture suite | `php artisan test --testsuite=Architecture --display-errors` | PASS: 11 tests, 32 assertions. Includes exact normalized PHP legacy upper-bound fixtures and AST delegation of PO approve/reject/commit effects to `PurchaseOrderWorkflowService`. |
| Admin Web focused PO UI | `npm test -- --run src/features/purchasing/PurchaseOrderPanel.test.tsx` | PASS: 7 tests. New journey covers two-line draft edit, submit, reject-to-draft, resubmit, approve, required reason, exact ETags and operation keys. It does not cover the commit/upload UI or deferred permission-loss journey. |
| Flutter full suite | `flutter test --no-pub` | PASS: 67 tests. Exact cycle baseline tests distinguish nine historical DFS diagnostics from one SCC and 108 cyclic directed edges; equal-count replacement/addition fail, reduction/removal pass. |
| Flutter focused analysis | `dart analyze lib/main.dart test/architecture/architecture_rules_test.dart` | PASS: no issues found. No formatter was run. |
| PHP changed-file formatting/syntax | `vendor/bin/pint` on the two changed PHP tests, followed by architecture test and changed-file syntax checks | PASS after targeted formatting. First Pint `--test` identified expected format changes in those two test files; fixed with Pint. |

A first new focused replay assertion failed because PHP compared JSON-object key insertion order; it was corrected to compare decoded object semantics and the final focused MySQL test passed. Two early DOM attempts exposed test sequencing/matcher mistakes; after replacing unsupported matcher use and waiting for action ownership to release, the focused 7-test run passed. These were test-harness issues; no production behavior was changed to accommodate them.

### Exact architecture debt baseline

The PHP regression suite records eight open existing handlers keyed by normalized rule/path/symbol, with transaction/lock/write ceilings: `AdminIdentityController::enrollment`, `recover`, `verify`; `CustomerIdentityController::register`, `synchronizeIdentity`; `DistributorController::store`; `DistributorQuoteController::store`; `ProcurementEvidenceController::stage`. No new handler is auto-accepted. A known finding may be removed or reduced; an added/worsened finding fails. These are open pre-existing BE-D02/D04 deviations, not accepted exceptions and not proof that controller behavior is correct. They must be reviewed before reuse of the affected command path; project maintainers own scoped remediation.

Flutter's immutable [`legacy_cycle_baseline.json`](../../customer-mobile/test/architecture/legacy_cycle_baseline.json) is pinned to source commit `4e8ecb91fd2ac338ecebaaad2c8077e3c490ac33` and contains normalized repository-relative SCC members and exact directed internal edges. The historical DFS emitted nine cycle diagnostics; Tarjan SCC representation is one component with 108 edges. This remains an open `ARCH-MOB-LEGACY-CYCLE-01` finding under the existing Flutter dependency-layer rule, not a clean scan or a blanket core exemption. The checker prevents new/worsened edges and permits reduction/removal; dynamic runtime dependencies remain outside static proof.

### Still NOT CONFIRMED

- The deterministic interleaving where an identical receipt completes between the initial receipt probe and the state-sensitive preflight was not exercised. Existing independent worker tests still prove same-key approve and commit return one durable effect, but do not prove this exact fallback interleaving.
- A conflicting approve-vs-reject race and competing distinct commit intents were not added. No claim is made that these mutually exclusive races were tested by the same-key cases.
- The new pass did not test revoking F14-036, parent read, source PERM, MFA or session during private-file read/preflight; nor did it exhaustively repeat legacy uploader/renewed-session/expiry combinations. The source still has preflight and post-I/O authorization guards, but runtime timing evidence is open.
- The new Admin journey stops after approval. Commit upload/commit control, uncertain approval/commit same-key retry, stale download, and permission/session-loss deferred callbacks are NOT RUN in this pass.
- Final full-suite and runner results are recorded below. No independent test execution, CI, browser, scanner/proxy or production evidence is implied.

Architecture and PO evidence are separate. Roadmap remains sequence 4/10, F07 Stage 1 PO & Approvals. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. F07-005, F06, F07-018/019 and Stage 2 remain excluded.

### Final suite and verification closure — 2026-12-10

| Scope | Command | Result |
| --- | --- | --- |
| Full Laravel on verified disposable MySQL | `php artisan test --display-errors` | PASS: 122 tests, 121 passed, 1 Firebase emulator skip, 2,856 assertions. |
| Admin Web full suite | `npm run test -- --reporter=dot --maxWorkers=1` | PASS: 10 files, 109 tests. |
| Admin Web lint/type/build/format | `npm run lint`; `npm run typecheck` (cmd.exe, profiles disabled); `npm run build`; `npm run format:check` | PASS. Build emitted two existing Zod/Rollup annotation warnings. |
| Flutter suite and focused analysis | `flutter test --no-pub`; `dart analyze lib/main.dart test/architecture/architecture_rules_test.dart` | PASS: 67 tests; analyzer reported no issues. No Flutter formatter/build. |
| Architecture meta tests | `python -m unittest discover -s scripts/architecture -p 'test_*.py' -v` | PASS: 21 tests. |
| Unified architecture verification | `python scripts/architecture/verify_architecture.py --scope all` | PASS: 13/13 planned checks, 0 blocked, source unchanged during execution. Report run ID and final SHA/diff fingerprints are in `.architecture-runs/latest.json`; this is a regression/evidence runner, not a claim of clean architecture conformance. |
| Documentation/API/foundation validators | `python docs/audit/validate_docs.py`; `python docs/audit/test_openapi_coverage.py`; `python docs/audit/validate_foundation.py` | PASS; OpenAPI coverage 23 tests. Seven inherited F01 semantic warnings remain. Foundation validator checked 1,269 links, 274 operations, 144 requirement/rule refs, 90 test refs; operational gates remain open. |
| Changed PHP style/syntax | `vendor/bin/pint --test` on changed PHP files; `php -l` on each changed PHP file | PASS. |
| Diff whitespace | `git -c core.whitespace=cr-at-eol diff --check` | PASS (run after final documentation edits). |

The unified runner initially failed because the new source inventory duplicated a literal rule path; the citation was changed to a link label and the meta suite plus runner then passed. Earlier application test-harness and formatter findings were fixed and final affected suites pass. No CI, browser, independent reviewer execution, production scanner/proxy or live data is claimed.

**Final disposition: CHANGES_REQUIRED.** Remaining NOT CONFIRMED items are the deterministic receipt-completion interleaving between initial lookup and preflight; conflicting approve/reject and distinct commit-intent races; delayed current-authorization revocation during file I/O plus exhaustive legacy uploader-session/expiry cases; and Admin commit/upload, uncertain approval/commit retry and deferred permission/session-loss flows. These gaps are bounded runtime evidence, not evidence that the commands failed. The eight PHP architecture findings and one Flutter SCC/108-edge legacy cycle remain open, with regression ceilings preventing new/worsened findings. No schema changed; prior migration fingerprints and rollback/refusal evidence are carried forward, not repeated. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.
## F07 Stage 1 bounded acceptance and F06 Stage 2 prerequisite design (2026-12-10)

**Accepted input SHA:** `48370e80dc516cd762ecc1f80456b9cae7142987` (confirmed equal to fetched `origin/main` before edits). Owner statement is recorded in [the acceptance decision](../governance/approvals/OWNER_DECISIONS_2026-12-10_F07_PO_ARCH_ACCEPTANCE.md). The acceptance is bounded synthetic F07 Stage 1 progression plus ARCH-BASELINE-01 non-regression verification, not full architecture conformance, independent test execution, F07 DONE or operational acceptance. F07-005 remains absent/default-deny.

**Design artifact:** [corrected F06 Stage 2 prerequisites](F06_STAGE_02_PREREQUISITES_PROPOSED.md), status `READY_FOR_REVIEW / PROPOSED`, F06-API-001..009 plus proposed, unregistered F06-API-023. It avoids both active registry IDs and unapproved integrated-design proposals 021/022. This corrects YELLOW / DESIGN CHANGES_REQUIRED review `9f89e2ad524284e51cc3cecfed60b29a3cbea1c1`. Six controlled deltas are proposed; none is activated or owner-approved. Stage 1/ARCH-BASELINE-01 acceptance remains unchanged.

| Check | Result | Notes |
|---|---|---|
| `git fetch origin main`, compare `HEAD` and `origin/main` | PASS | For this focused correction, both were reviewed commit `9f89e2ad524284e51cc3cecfed60b29a3cbea1c1`; no incoming commit. |
| Documentation validator `python docs/audit/validate_docs.py` | PASS, exit 0 | Rerun after correction: 75 FR, 69 BR, 90 tests, 64 entities, 353 fields; no broken navigation links. Seven inherited FR/BR literal differences remain reported. |
| OpenAPI coverage validator `python docs/audit/test_openapi_coverage.py` | PASS, exit 0 | Rerun after correction: 23 tests. No API contract/registry/OpenAPI activation. |
| Foundation validator `python docs/audit/validate_foundation.py` | PASS, exit 0 | Rerun after correction: 1,284 links, 188 Markdown files, source digest passed; 274 operations, 144 requirements/rules, 90 test refs. Existing blocked release gates and 63/288 OpenAPI design coverage are reported; runtime coverage not measured. |
| `python scripts/architecture/verify_architecture.py --scope meta` | PASS, exit 0 | Rerun after correction: 1/1 check; 21 meta tests. No app suites were invoked. |
| `python scripts/architecture/verify_architecture.py --scope contracts` | NOT RUN to completion | Runner executes unrelated Laravel API exception and three web/mobile golden suites after documentation validators. It entered the Laravel command and was stopped before app-suite results; no contracts-scope PASS claimed. |
| Targeted secret-pattern scan | PASS | Reviewed tracked docs diff; exact credential/token/private-key patterns returned no matches. This is a targeted hygiene check, not a repository-wide secret scanner. Existing untracked prompt and `storage/` are preserved and excluded from the commit. |
| `git -c core.whitespace=cr-at-eol diff --check` | PASS | Rerun after correction; documentation diff has no whitespace errors. |

The focused documentation checks were rerun after the F06 correction. No app suites/builds, MySQL, CI, browser, deployment or operational checks were run. Results below replace the earlier pre-correction validator rows if they differ.

Prior reviewed local runtime evidence remains at [PO final bounded acceptance](#arch-baseline-01-f07-po-final-bounded-runtime-acceptance-2026-12-10): Laravel 124 pass/one Firebase skip/3,012 assertions; procurement focused 21/829; Admin Web 114; PO-FINAL-01..04 pass within their named boundaries. Those results are carried forward and are not tests executed by this documentation-only task. No MySQL migration, browser, CI, deployment, provider or operational test was run for this task. DEP-003/004/012/014/017/033 and operational gates remain open; CAT-B02 NOT RUN; F02-API-015/022/023 policy-blocked.


## F06 Stage 2 finite design closure — 2026-12-10

**Baseline:** `1024c5546b1ea001ad9d4c415be0ecb012db358e` on synchronized `main`. Source-review corrections are locally addressed and submitted READY_FOR_REVIEW / PROPOSED; they are not independently accepted. The six existing controlled delta IDs are preserved. Owner accepted F07 Stage 1/ARCH-BASELINE-01 remains at `48370e80dc516cd762ecc1f80456b9cae7142987`.

| Check | Result |
|---|---|
| Documentation validator `python docs/audit/validate_docs.py` | PASS, exit 0; 75 FR/69 BR/90 tests/64 entities/353 fields, no broken navigation; seven historical literal differences |
| OpenAPI coverage `python docs/audit/test_openapi_coverage.py` | PASS, 23 tests; no API activation |
| Foundation `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,284 links/188 Markdown files/source digest passed; existing release gates remain blocked, design coverage 63/288 |
| Architecture meta `python scripts/architecture/verify_architecture.py --scope meta` | PASS, 1/1 check and 21 meta tests |
| App suites/builds, MySQL, CI, browser, deployment, operational tests | NOT RUN (out of scope for this documentation-only correction) |
| Stage 2 runtime/migration/grant/route/registry/OpenAPI activation | NOT RUN; none authorized or changed |
| CAT-B02; F02-API-015/022/023 | NOT RUN; remain blocked as recorded |

Preserve prior accepted PO runtime and migration evidence unchanged. No test result is inferred from the design.

## F06 Stage 3 design closure corrections — 2026-12-11

Started at main commit `6c076372db6afa7df5dd33774a701e9d5621e5ed`. After fetch, `origin/main` had advanced to `eb4cd6a354d512141af3c34f6d8944ae138e3527`; reviewed the intervening CI/standards, preview migration guard and launcher commits, fast-forwarded main, and reapplied this documentation-only diff without conflict. A read-only adversarial reviewer subagent identified two material design risks (unscoped checker lot discovery and adjustment insert/root lock ordering); both were corrected and rechecked. This is source review, not independent design acceptance.

| Check | Result |
|---|---|
| `python docs/audit/validate_docs.py` | PASS, exit 0; 75 FR, 69 BR, 90 tests, 64 entities, 353 fields, no broken navigation; seven historical literal differences remain. |
| `python docs/audit/test_openapi_coverage.py` | PASS, 23 tests. No active OpenAPI contract changed. |
| `python docs/audit/validate_foundation.py` | PASS, exit 0; 1,323 local links across 192 Markdown files; existing release gates remain blocked; design coverage 71/289. |
| `python scripts/architecture/verify_architecture.py --scope meta` | PASS, 1/1 check on the original `6c076372db6afa7df5dd33774a701e9d5621e5ed` baseline before fetch. After fast-forward to `eb4cd6a354d512141af3c34f6d8944ae138e3527`, rerun FAIL 0/1 checks (0 executed): the upstream `.github/workflows/ci-{backend,web,mobile}.yml` conflict with existing ARCH-WF-002/003 rules (push triggers; expected manual foundation scopes/commands). This task did not change CI or weaken the architecture tests. |
| `git -c core.whitespace=cr-at-eol diff --check` | PASS. |
| `python scripts/architecture/source_inventory.py` | PASS; regenerated the inventory at 112 sources and 3,691 rule/section entries. Preserved the curated ARCH-BE-LEGACY-01..08 and ARCH-MOB-LEGACY-CYCLE-01 non-regression ceilings in the matrix. |
| Application suites, MySQL, migration, UI, browser, CI, deployment | NOT RUN; documentation/design-only scope. All Stage 3 behavior matrix rows remain NOT RUN. |

The documentation validator reports seven existing literal differences, and the foundation validator reports existing blocked release gates; neither is a newly introduced failure. The current-main meta failure is an inherited upstream architecture/CI policy mismatch and must be reconciled under separate authority before claiming the meta gate passes. Architecture matrix changes arise from the canonical quality gate addition and refreshed source inventory, while the curated legacy ceilings are preserved. No application/runtime contract, schema, permission seed, registry, route or OpenAPI activation was made.

## WEB-00 controlled update - 2026-12-17

[Local WEB-00 evidence](web-ui-rebuild/TEST_AND_ACCEPTANCE.md) at 951fa24. Both architecture suites and clean builds passed. Customer 213 passed. Admin 538 passed and five failed. No browser, Actions or deployment.

## WEB-00 independent review · 2026-12-17

Local repeat passed both React architecture suites and 213 customer tests. Admin passed 538 with five failures. Meta had one failure in 138 tests. [Review of 3b100cc705da43da655401edb6d9dc9ff4cecc67](web-ui-rebuild/TEST_AND_ACCEPTANCE.md#independent-review-on-17-december-2026).

## WEB-01 · 17 December 2026

Owner authorized [WEB-01 sizing audit and two static references](web-ui-rebuild/WEB_01_AUDIT.md) on local main after fa45ed4. Token comparison found 17 missing admin names. SVG structure and rectangle checks passed. Existing regression failures remain open. Visual decision and WEB-02 authorization pending.

## WEB-01 reference completion · 17 December 2026

[Revision 2](web-ui-rebuild/WEB_01_REFERENCES.md) extends 255ce0539f85806c817315fbb9aedacf4cfc5eb0 with 48 static views. Structural, fallback width and sampled contrast checks passed. Review the phone order layout exception and both palettes. Owner approval, runtime validation and previous failure dispositions remain open.

## WEB-02 through WEB-22 · 17 December 2026

All web rebuild phases authorized without further owner pauses. [Delivery and open gates](web-ui-rebuild/WEB_DELIVERY.md) cover ef8b107c3a78dbbab53fb2efb92e7d4a233920c1 through dcec0516f2da41d695c0fb725940d56a5e31a19d. Customer 220 and admin 547 tests passed with three workers. Builds, lint, React architecture and meta checks passed. Partial delivery with UX-001, UX-002, UX-021, visual and independent evidence outstanding. No remote action.

## 2026-12-18 · Three web catalogs

[Scope and contract supplement](THREE_WEB_CATALOGS.md). Base cef7502c524b9c79d16b07583d0c09a499d7e0ab on review/kelancare-web-rebuild. Remote main 951fa248597c9f740955c53ebbec0e369197057e was 17 commits behind that branch. Stacked feature branch feat/three-web-catalogs. No Flutter changes.

Windows, Node 24.12.0, npm 11.8.0, PHP 8.3.36. All three npm ci --offline --no-audit --no-fund installs completed. npm run lint and npm run build (including tsc --noEmit) passed in all three. npm run test:arch passed in each app. The admin check used the isolated submission tree. The graph checks scanned 39 customer, 70 admin and 5 supplier files. npm warned about the engine range of stylelint and write-file-atomic. Prettier --check . --end-of-line auto passed in customer and isolated admin, npm run format:check passed in supplier. Default format checks in the original Windows checkouts reported line-ending drift.

| Verification | Result |
| --- | --- |
| customer-web, vitest run --maxWorkers=3 | 221 passed in 28 files. Includes filter clearing and preferences when no store announcement is available. |
| supplier-web, npm test | 5 passed. Invalid key, field validation, exact retry, sign-out, status and locale, forbidden fields and design tokens. |
| admin-web, vitest run --maxWorkers=3 --testTimeout=20000 | 553 passed in 57 files in the isolated tree. A concurrent run hit three timing failures. The focused rerun passed 49 tests, followed by the clean full run. |
| backend, composer install, composer check-platform-reqs and php vendor/bin/pint --test | Completed. The install could not reach Packagist in the sandbox. The separate online composer audit reported 34 advisories across 9 existing packages. No backend dependencies changed. |
| php artisan test --testsuite=Unit,Feature,Architecture | 80 passed, 646 assertions, 518 skipped. Includes Windows path fixture and production surface probe fixes. Architecture alone also passed 12 tests. |
| MySQL 8.4, isolated dental_shop_test on 127.0.0.1 port 3397 | php artisan migrate --force --no-interaction, migrate:rollback --step=1 and migrate again passed. php artisan test --filter=test_supplier_scope_replay_and_review_are_atomic tests/Feature/DraftCatalogConcurrencyMySqlTest.php passed 1 test with 61 assertions. Covers admin MFA login, CSRF denial, account replay, supplier isolation, invalid inputs, submission replay and conflict, draft acceptance, competing decision rollback, decline, history and revoked access. The disposable container was stopped. |
| Contract and launcher checks | python docs/audit/validate_foundation.py passed with the committed skills catalog in an isolated copy. The working copy has two additional untracked skills and fails the exact count. python docs/audit/test_openapi_coverage.py passed 23 checks. python -m openapi_spec_validator docs/architecture/openapi-draft.json passed for the existing draft only. PowerShell parser and bash -n passed for the launchers. |

An initial combined working-copy admin run had 17 failures including existing unstaged sign-in, navigation and stylesheet changes. Submission checks used an export of the base plus the selected files to keep those edits separate. The isolated negative test removed the SKU-create guard and cleared the review source at selection. SupplierPanel.test.tsx failed both the reader restriction and prefilled review tests as expected. The test copy was restored.

Independent code review found stale key visibility, pending-intent handling after a competing decision, missing initial SKU category option and a late supplier sign-out callback. All four were addressed. Full MySQL suites, simultaneous supplier process races, live launcher smoke, visual checks, Playwright, deployment and independent acceptance are NOT RUN. CI status belongs to the pull request.

PR #366 follow-up. The initial GitHub architecture meta run at 506f35d9109f519bd2c8e4edc9c00cc424f2d714 failed test_every_filtered_event_has_a_row_with_the_same_branches_and_paths. Added the supplier filter to CI_TRIGGER_PATHS.md. python -m unittest scripts.architecture.test_ci_trigger_paths passed 13 tests. python scripts/architecture/verify_architecture.py --scope meta passed in the isolated copy using the committed instruction inventory and updated workflow and trigger table. In the working tree the two source matrix checks report the extra local skills.
