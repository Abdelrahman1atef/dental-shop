# Review findings

## F06 Stage 3 prerequisite design — focused closure (2026-12-11)

COUNT-R01..04 are corrected in the [proposed package](F06_STAGE_03_PREREQUISITES_PROPOSED.md): candidate lot discovery has a separate count-read permission and PERM-10/PERM-11 scope fence; zero-delta request is an operation-level no-op without a fabricated adjustment or movement; adjustment basis and approval content are immutable and constrained; recount proof binds per event with history, hold identity and ETag rules. An internal read-only reviewer found the R01 unscoped checker exposure and R03/S03 lock-order ambiguity; both were fixed and rechecked. This is not independent acceptance. All deltas remain proposed and inactive; implementation/DDL/behavior tests remain NOT RUN pending explicit owner authorization.

After main advanced to `eb4cd6a354d512141af3c34f6d8944ae138e3527`, the architecture meta runner was re-executed and failed before executing checks because the newly merged area CI workflows conflict with existing ARCH-WF-002/003 manual-foundation workflow rules and command-scope expectations. The workflows and architecture tests were not modified under this bounded design task; reconcile the policy conflict under separate authority.

## F07 Stage 1 — PO implementation focused correction handoff (2026-12-09)

Independent review of implementation baseline `56fd3a39b6ba936c6315ba6ad6ad7da1892656a8` returned YELLOW / CHANGES_REQUIRED for PO-IMP-R01..R06. The owner's DR-F07-PO-001 already authorizes the exact corrected v2 package for bounded synthetic implementation; no new policy/delta acceptance is inferred. The finite correction below is READY_FOR_REVIEW and does not self-accept the findings. Actual local evidence and NOT RUN cases are itemized in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po-focused-implementation-corrections-2026-12-09).

| Finding | Local disposition submitted for review | Residual / evidence limit |
|---|---|---|
| PO-IMP-R01 — approval/hash/source proof | Commit now compares the current approval's PO subject, approved decision, latest revision number, approval hash and immutable revision hash; reconstruction and DB `UTC_TIMESTAMP(6)`/strict UTC timestamp checks remain required before effect. Rejection validates immutable historical revision integrity without requiring current source proof. The production canonicalizer matches the approved 999-byte v2 digest. | MySQL tests cover tampered hash and timestamp/state denial. Delayed read-revocation, unreadable/expired source variants and full source-proof fault matrix were not separately exercised here. |
| PO-IMP-R02 — typed proof replacement/history | Opaque SKU IDs are resolved to internal IDs; same-PO/SKU immutable proof history can be restored after removal without re-consuming stage. Added regression removes then restores proof after revoking F14-034; one history row and consumed stage remain. | Cross-PO/SKU adversarial permutations and delayed historical download grant changes are not exhaustively covered in this run. |
| PO-IMP-R03 — authorization/session/lock order | Corrected capability projection for F07-017 and PERM-06/07 OR evaluation; role/assignment rows are enumerated and locked in numeric order. Purchasing finance MFA classification now explicitly enumerates F-class operations so A-class F07-001..004 do not inherit finance MFA; a staff read test covers this. PO operations remain bound to current session, role and explicit grants. | The complete independent-process matrix for grant revocation during effect/file read and all lock races was not executed. Existing successful races are not treated as the full matrix. |
| PO-IMP-R04 — S02 transport/replay | Implemented allowlisted `sort_direction`, same-direction numeric tie-break and the separate list projection without commitment evidence. Decision reason is required; submit enforces an empty object; IDs and UTC date-time parsing are strict. Operation index/OpenAPI now reference the accepted PO overlay for F07-010 and PO-only F14-016. | A failing first foundation-validator run exposed missing controlled-source metadata; index and validator were corrected and final run passes. Not every wire/error/replay permutation has a distinct new test. |
| PO-IMP-R05 — Admin Web | Multi-line editor, reason, commit timestamp/evidence, exact capability gating, same-key/ETag uncertain create/submit handling and scope fencing are present. Existing Admin Web test suite passes. | No dedicated test in this correction pass exercises every multi-line edit, owner approve/reject and factual commitment journey or all grant-loss/stale-download cases. DOM/MSW is not rendered/browser evidence. |
| PO-IMP-R06 — migration evidence | Atomic check-constraint ALTER is verified by empty 000002 rollback/up on the isolated clean MySQL profile. Focused tests assert populated rollback refusal. | Prior populated identity/F02 upgrade evidence is carried forward, not repeated. This session did not capture before/after row fingerprints; do not claim a numeric preservation comparison. |
| Architecture gate ARCH-G01..06 | NOT RUN for this PO correction. Current main documents ARCH-BASELINE-01, but the executable architecture runner/suites have not yet been implemented. | Architecture conformance is not claimed; the separately registered ARCH-BASELINE-01 remains OPEN. Independent review must keep this limitation explicit. |

The bounded implementation is submitted READY_FOR_REVIEW after local checks; independent review and owner acceptance remain separate. No F07 DONE, operational readiness or gate closure is claimed. DEP-004/014/017/033 and all gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. F07-005, F06, receiving/QC and later stages remain excluded.

## F07 Stage 1 — PO & Approvals bounded implementation handoff (2026-12-09)

The owner explicitly approved corrected PO controlled delta v2 at baseline `aaa2830f3a7071f1faa1f5e7baca85369d2d777d`; the exact statement and accepted limits are recorded in [DR-F07-PO-001](../governance/approvals/OWNER_DECISIONS_2026-12-09_F07_PO.md). This authorizes bounded synthetic implementation only. The implementation is submitted READY_FOR_REVIEW; this record is not an independent review or acceptance. Local source and test evidence is in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po--approvals-bounded-implementation-2026-12-09). The earlier YELLOW PO-R01..R04 proposal corrections are preserved as history and superseded only as to owner acceptance; no operational gate is closed.

The owner-approved synthetic scope implements F07-API-010..017 and PO-scoped F14-016/017 read overlays using canonical PO, line, approval, revision and typed evidence-history records. Owner-authored approval fails closed pending DEP-014; unsupported quote-unit equivalence also fails closed. F07-005 remains absent. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 is NOT RUN and F02-API-015/022/023 remain policy BLOCKED. No real supplier commitment, production grant, retention/deletion, F06 or later stage is included.

## F07 Stage 1 PO controlled delta — focused review corrections (2026-12-09)

Independent review of `88cc0782eabf414f394deb9fcf6f9086045e5839` returned YELLOW for PO-R01..R04. The revised [controlled PO proposal v2](F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md) addresses the findings in one documentation-only package: PO-R01 adds distributor terms and exact quote identity/validity to a new canonical vector and fail-closed pack/authorship guards; PO-R02 defines append-only per-PO/SKU evidence history for full replacement/reject/resubmit; PO-R03 defines exact type-aware operation/source-PERM checks in one active role and a typed advisory session projection; PO-R04 scopes existing F14-016/017 reads to one PO and separates PO-bound post-bind access from uploader-session expiry. These remain proposed deltas, not owner approvals. The corrected vector was independently recomputed from UTF-8 bytes by Python and PowerShell: 999 bytes, SHA-256 `83bbd846b824ac9a1f2a10b643ea1405b5ce5425d2310a12961f734b5e697796`. Documentation validators and diff/secret-pattern checks are recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po-controlled-delta-focused-review-corrections-2026-12-09). No runtime/schema/registry/grant changed. Await independent re-review and explicit owner acceptance; DEP-004/014/017/033 and all gates remain open.

## F07 Stage 1 — Purchase Orders & Approvals controlled delta boundary (2026-12-09)

Independent source review of `68e4d99bc79e182c74b4116c3e33eb3a6c0569e4` is GREEN for the bounded synthetic distributor, procurement-evidence, and quotation source scope only. This is review disposition, not an owner decision, independent test execution, operational acceptance or F07 DONE. Residual evidence gaps (delayed file-read authorization revocation, idempotency receipt-completion rollback, ambiguous commit boundary, UI grant-transition edge cases and operational proxy log checks) remain tracked in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-01-purchase-orders--approvals-controlled-delta-2026-12-09).

The PO package [F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md](F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md) is PROPOSED / READY_FOR_REVIEW only. It verifies the actual absence of `approvals`, `purchase_orders`, `purchase_order_lines` and PO runtime routes; resolves the canonical immutable-revision vector, exact F07-010..017 source contracts/grants, PO evidence extension, migration ordering and lock graph. D-F07-01/02/05 and PO-specific D-F14/grant/DTO deltas remain unaccepted because DR-F07-PROC-001 excludes PO. No route, schema, registry/OpenAPI entry, permission seed, or application implementation was changed. Required next action is independent review and explicit acceptance of the exact package; no new owner decision ID is recorded or implied. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

[FD-01–FD-10](FOUNDATION_SETUP_REPORT.md) record the initial foundation work. The independent reviewer verified baseline `9a828daa6db8f5cddc33846fe0745cbe20495410`, original S01–S05, the app foundations, agent inventory and [baseline CI](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47522894299).

| ID | FOUNDATION-03 disposition |
| --- | --- |
| FA-01 | Corrected the OpenAPI pagination response to `current_page`. Contract fixtures cover required keys, types and bounds. |
| FA-02 | Registry parity and applicable controls are checked for progressively authored operations. Coverage distinguishes authored contracts, explicit release gates and missing definitions. |
| FA-03 | Both React clients project the known response fields and reject invalid known values. Synthetic fixtures verify additive compatibility and required fields. |
| FA-04 | [Project status](PROJECT_STATUS.md) and [test evidence](TEST_EVIDENCE.md) record the verified baseline and all five successful jobs. |
| FA-05 | [Root instructions](../../AGENTS.md) specify Arabic owner-facing communication and English engineering instructions. |
| FA-06 | PR submission workflow applied. Protected-main enforcement is blocked by current GitHub plan availability and owner authorization. See [Git governance](GETTING_STARTED.md#git-governance). |
| FA-07 | Current-session discovery verified within the observable limits below. |
| FA-08 | The [first slice package](IMPLEMENTATION_ROADMAP.md#first-identity-slice-preparation) defines two read-only contracts. Business implementation remains gated. |
| FA-09 | The [slice gate plan](IMPLEMENTATION_ROADMAP.md#decisions-and-build-evidence) details design decisions and required implementation evidence. |
| FA-10 | [Flutter](MOBILE_COMPATIBILITY.md) remains an independent checkout temporarily excluded from the root index. |

The initial FOUNDATION-03 submission awaited independent acceptance. The subsequent owner disposition is recorded below. Record decisions and gate changes in the [authoritative registers](../governance/foundation-registers.md).

## Agent discovery in this session

The root instructions were provided in the task context, and the project skills appeared in the native skill catalog. This establishes availability, with skill execution confirmed by explicitly opening the selected SKILL.md files. The backend and two React AGENTS.md files were located and read explicitly. Automatic scoped AGENTS.md injection was not observable in this root-scoped session. Rules and workflows were explicitly opened through the linked paths. The foundation script verifies the 17 rules, 21 skill files and 15 workflows plus local Markdown links. Other clients were not tested.

## Owner disposition — 2026-12-05

FOUNDATION-03 was accepted for Flutter integration. PR #1 was merged at the authorized head. The former protected-main and mandatory PR requirement was superseded on 2026-12-05 by the [controlled workflow override](../governance/foundation-registers.md#controlled-override--2026-12-05), which was itself superseded on 2026-12-11 and 2026-12-12 by the [branch and pull-request workflow](../governance/foundation-registers.md#controlled-override--2026-12-12--pull-request-review-workflow). This entry records the 2026-12-05 disposition, not the current workflow. The independent review of workflow commit `6aee5148b811562beec560e0dcfc150f7cf34b4d` is complete.

| ID | Status on 2026-12-05 | Required closure |
| --- | --- | --- |
| FA-11 | OPEN | Enforce exact customer/admin security scheme separation in the OpenAPI validator. |
| FA-12 | OPEN | Add negative contract tests for crossed customer/admin credential schemes. |
| FA-13 | OPEN | Complete operation-specific DTO and error-code validation. |
| FA-14 | OPEN | Complete effective physical schema definitions, including nullability, defaults, constraints and indexes, before affected migrations. |

See the [IDENTITY-01 dispositions](#identity-01-dispositions-for-fa-11fa-14) for the subsequent contract and physical design work. FOUNDATION-04 repository integration has separate verification requirements.

## FOUNDATION-04 Android build finding

The user-edited Android application ID `com.example.customer-mobile` contains a hyphen. After correcting the separate Java namespace in the isolated candidate, the original ID still fails Android package validation. The historical `com.example.almasader_base` passes the isolated package-name check. Choosing an application ID for the debug baseline requires explicit owner authorization. See the [stabilization evidence](TEST_EVIDENCE.md#foundation-04--toolchain-stabilization).

### Android build finding disposition

The owner approved `com.dentalshop.customer`. The final APK and its merged manifest verify this application ID. The historical finding above records the invalid pre-correction ID. At FOUNDATION-04 submission, FA-11 through FA-14 and the identity, security and consumer gates remained open. [Final verification](TEST_EVIDENCE.md#foundation-04--android-identity-and-integration).

## IDENTITY-01 — independent findings carried forward

| ID | Verified evidence and risk | Classification and timing | Disposition |
| --- | --- | --- | --- |
| FA-15 | Baseline Flutter `user_model.dart` used `int? id` and legacy field names. S02 requires an opaque 26-character customer ID and approved fields. | BUILD-BLOCKING before affected F01 consumer work | Customer projection correction and synthetic evidence in IDENTITY-01. Live F01 remains gated. |
| FA-16 | `general_constants.dart` enables `useFakeData`; `auth_di.dart` and `home_di.dart` select mocks. | INTEGRATION-BLOCKING before real API integration | Open. Synthetic success cannot serve as operational authentication or business success. |
| FA-17 | `retry_interceptor.dart` checks errors and statuses without checking the HTTP method. | INTEGRATION-BLOCKING before affected integration or mutations | Open. Apply safe-read retry and approved mutation idempotency at that stage. |
| FA-18 | `dio_consumer.dart` enables PrettyDioLogger request headers and request/response bodies in debug. | SECURITY / INTEGRATION-BLOCKING before real auth or sensitive integration | Open. Prevent credential, token and personal-data exposure. |
| FA-19 | Inherited auth `endpoints.dart` and OTP flow reference send-otp, verify-otp and resend-otp. | DEP-022 before actual customer authentication | Open. Inherited behavior does not authorize OTP. |
| FA-20 | Baseline Flutter `.agents/rules/01_role_and_workflow.md` specified branch and PR conventions and dev merges. | DOCUMENTATION-FIX before next Flutter implementation | Corrected by reference to the approved solo workflow and Local-first Testing policy. |
| FA-21 | `remote_config_service.dart` falls back to a placeholder and `network_config.dart` uses the inherited configuration. | INTEGRATION-BLOCKING before actual API integration | Open. Define approved environment URLs and trusted destinations. |
| FA-22 | `android/app/build.gradle.kts` uses debug signing for release. | LAUNCH-BLOCKING | Open. Configure and verify production signing without committed secrets. |
| FA-23 | `.github/workflows/foundation.yml` has backend, web and contract jobs. | NON-BLOCKING / ON-DEMAND | Flutter checks default to local. Optional manual cloud coverage needs justification and approval. |

### IDENTITY-01 dispositions for FA-11–FA-14

- FA-11 and FA-12: The validator checks the exact customer and admin security alternatives and the scheme transports. Regression cases cover crossed credentials, anonymous fallback and invalid schemes.
- FA-13: Both operations have explicit envelopes, response projections and status/code mappings. Correlation is required on all documented responses; the mobile bearer challenge applies on relevant customer 401s; 429 carries Retry-After. The customer versioned aggregate GET carries a strong ETag for F01-API-006. The admin session bootstrap has no published aggregate precondition. Exact deployment behavior for credential selection and authorization remains gated.
- FA-14: The affected four physical definitions are documented. MySQL constraint and upgrade evidence is deferred to the applicable migration review. See the [effective physical definitions](../architecture/effective-database.md#identity-01-physical-definitions).

## IDENTITY-01 — independent review corrections FA-24 through FA-28

The independent review of `73a9d3bb9269a0d3ea810aec501fcc099f317157` returned
**CHANGES_REQUIRED**. Foundation acceptance, local-first policy, manual-only
GitHub Actions, physical definitions and exact security alternatives were
accepted within their reviewed scope.

| ID | Correction submitted for independent review | Evidence and residual gates |
| --- | --- | --- |
| FA-24 | Both Vitest configs discover .test.ts and .test.tsx. | Verbose baseline and final runs list identity.test.ts in both apps. Earlier runs omitted these files. |
| FA-25 | S04 response fixtures validate known fields and strip additive and unexpected sensitive fields through the existing React clients. | Positive and negative fixture tests verify the returned projection, required fields, known values and wrong-audience rejection. Producer OpenAPI projections remain explicitly allowlisted. Outgoing validation is unchanged. |
| FA-26 | The customer read declares a strong representation-bound ETag under S03-G05. | Static tests reject weak, bare, empty-variant and otherwise malformed tags. React preserves the opaque header. Runtime generation, locking and cross-resource comparison remain gated. |
| FA-27 | The Flutter model exposes an explicit strict `fromCustomerJson` decoder. Legacy call sites continue to select `fromJson`. | Focused fixtures reject malformed, numeric-ID, missing-key and legacy-shaped canonical inputs. There is no Flutter GET /me consumer yet. Integration remains gated and this is model-only evidence. |
| FA-28 | Identity validation enforces required keys, property constraints, response status/code and headers, and required gate metadata. | Targeted schema and gate mutations fail. Both GETs retain 401 UNAUTHENTICATED and 403 FORBIDDEN. The customer 401 advertises the conditional bearer challenge. Admin bootstrap exposes MFA state; MFA_REQUIRED and CSRF_FAILED are outside these GET contracts. |

See the [local verification results](TEST_EVIDENCE.md#identity-01--independent-review-correction-evidence).
DEP-017, DEP-018 and DEP-022 and the applicable runtime gates remain open.

### Owner acceptance of IDENTITY-01

The owner approved `ffeeb4ca1748ff4ffb5916ff725c54af8b31fba4` following
independent review. FA-24 through FA-28 are accepted within the contract and
synthetic-test scope. Runtime implementation and integration gates remain open.


## IDENTITY-02 — synthetic implementation review

The owner approved design `9c27afea225e99b1d1566111f474d0019cd352c7`
for synthetic environments only. The route guard and migration require the
explicit test opt-in and the documented loopback MySQL testing connection.
Client visibility also requires explicit synthetic opt-in.

Independent review should check recovery transport continuity, atomic
revocation, last-proof loss, CSRF cookie and credential isolation, correctly
scoped owner grants, and rollback/lock evidence. The local HTTP tests use real
Laravel routes and the framework customer CSRF bootstrap in a shared cookie
jar. F01 routes remain unavailable, and no browser/deployment acceptance or
actual customer session integration is claimed. F14-API-013 stays gated for
unresolved grant mappings. Review real audit readers, notification procedure,
disposal/hold handling, backup restores and applicable legal/financial retention
before real-account use. DEP-017 is partially decided, not legally closed.
DEP-018 and applicable security and consumer runtime gates remain open for
independent review and operational evidence.


## IDENTITY-02 — independent review corrections FA-29–FA-35

The reviewer returned **CHANGES_REQUIRED** for
`8ad832145dd328b171ed8ac3298d77a500d7db20`. The approved business and
security design and synthetic-only boundary remain in force.

| ID | Correction and closure evidence |
| --- | --- |
| FA-29 | Final focused correction: each session, MFA and fresh-MFA deadline invalidates in-flight callbacks before clearing affected protected data. A `/me` response already past its deadline is sanitized before entering state. Same-session enrollment continuity and the one-time code acknowledgement flow remain. Delayed-response fake-timer regressions cover MFA and fresh-MFA deadline crossings. |
| FA-30 | Owner accepted the receipt-recovery correction with a tracked follow-up. The affected component now retains the original idempotency key and principal independently of sensitive response disposal, allows explicit sign-in after complete session expiry, and resumes receipt-only lookup with a newly entered current password. It does not retain the submitted password or display stale one-time codes. Focused regressions cover cancelled and late-success outcomes across full session expiry and reauthentication. This follow-up is recorded under FA-30 and is not a separate correction round. |
| FA-31 | Shared admin input boundary rejects duplicate decoded JSON keys, malformed or non-object JSON, query/body mixing and unknown or invalid fields. Strict path/CSRF/idempotency/version handling and localized correlation remain. |
| FA-32 | Verified offline aggregate of 10,898 local digests replaces the small list. Bootstrap, activation and password change share the same check and reject unavailable or corrupt bundles. [Provenance, license and update process](ADMIN_PASSWORD_BLOCKLIST.md). |
| FA-33 | Durable bounded security-denial audit executes outside aborted business transactions, using safe reason codes and correlation. Retention classifies denied attempts and honors holds; injected hold-store failure proves disposal rollback. |
| FA-34 | Replay checks current authorization, original key and input. Issuance receipts keep the original strong aggregate validator and redact codes. Fresh entity projections pair with their own validator. MySQL cases exercise intervening issuance, stale precondition, changed input, and revoked authorization. |
| FA-35 | Contract cases check nine approved operation shapes, headers and credential channels. Independent RFC 6238 SHA-1 vectors verify the production TOTP calculation. Runtime and component fixtures cover transitions and current-state recovery. Registry IDs are unchanged. |

See [executed correction evidence](TEST_EVIDENCE.md#identity-02-independent-correction-evidence).
The existing competing-PDO bootstrap and activation tests demonstrate database
locking only. Sequential route tests cover replay and one-use effects. No
complete parallel HTTP operations, real browser/deployment isolation or
authenticated customer acceptance are claimed. F14-API-013 remains gated.
Operational notifications, audit access and backup/restore procedures and legal
retention approval remain open.

### Owner acceptance of IDENTITY-02

On 2026-12-06 the owner accepted IDENTITY-02 at
`21a1934053d03c56137768438e458f92b0fd9515` for **synthetic progression**.
FA-29 and FA-31–FA-35 are accepted in the reviewed synthetic scope. FA-30 is
accepted with the tracked session-expiry follow-up above. The follow-up and its
affected regression tests were completed before reusing the Admin Web identity
path. This acceptance does not close privacy, security, consumer integration,
operational, or real-account gates.

The tracked FA-30 follow-up was submitted in commit
`78337067cc021e575c4b6ef0a4a21c6b3907207d`, directly on `main` with accepted
base `21a1934053d03c56137768438e458f92b0fd9515`. The owner accepted its
independent review for synthetic scope on 2026-12-06.

### FA-30 — pending state after epoch invalidation (tracked follow-up)

The tracked pending/busy follow-up is implemented within FA-30 in the current
working tree. Operation ownership ensures each invalidated operation releases
only its own busy state; stale responses remain ignored and cannot clear a newer
operation. Regression coverage exercises MFA expiry, fresh-MFA expiry, page hide,
late success/failure, newer-operation overlap, receipt recovery, and stale secret
suppression. Admin Web's 41-test suite, lint, typecheck, and build pass locally.
This is not an FA-30 reopening or independent acceptance; see exact evidence in
[TEST_EVIDENCE](TEST_EVIDENCE.md#identity-03-implementation-evidence).

## IDENTITY-03 implementation review

The approved Firebase design is recorded in [IDENTITY-03](IDENTITY-03_DESIGN.md)
under `DR-CUSTOMER-AUTH-001` (2026-12-06). The authorized synthetic work does
not close operational gates. The local implementation handoff is not an
independent acceptance.

| Decision or evidence gate | Scope and timing |
| --- | --- |
| DR-CUSTOMER-AUTH-001 | Approved: Firebase Email/Password and Google, mandatory verified email, mobile contact only, native reset/verification/linking, and no SMS/OTP or parallel Laravel customer password. |
| S03-G03/G04; S04-G03/G04 | Runtime evidence for Web cookie/CSRF isolation, session expiry/revocation, Mobile token lifecycle and recovery is required at the integration stage. It does not block the current design or properly isolated synthetic work. |
| S04-G01 / F14-API-013 | Approve least-privilege affected permission mappings in the next session/permissions phase. Admin TOTP/recovery approvals from IDENTITY-02 remain unchanged. |
| DEP-017 | Legal/Privacy, Security and Finance records schedule, data-rights/disposal model and corresponding operational procedures/evidence apply before real PII/operational acceptance. The limited engineering baseline is not legal approval. |
| DEP-016 | Restore targets and reviewed restore plan apply before relying operationally on identity/audit evidence; not a blocker for isolated design or synthetic tests. |

IDENTITY-03 remains IN_PROGRESS and is not submitted for independent
implementation review yet. Keep
DEP-016/017/018/022 runtime evidence, DG-06, S03-G03/S04-G03, S04-G01/F14-API-013,
provider/privacy and deployment gates open. Synthetic evidence does not close
them.

### Implementation limitations to review

Firebase Auth Emulator integration passes for synthetic email/password identity, verification state, ID Token and Session Cookie verification, and disabled-user rejection. Flutter customer journeys are implemented with existing Cubit/Bloc architecture and deterministic stale-response tests; native FlutterFire SDK journeys were not run because no Android/iOS device is available and browser automation is prohibited by local project rules. Google OAuth, email delivery and production crypto/revocation remain unverified. Independent-connection MySQL registration races and a full server-level Admin/customer session crossover/logout test now pass. See exact evidence in [TEST_EVIDENCE](TEST_EVIDENCE.md#identity-03-implementation-evidence).

### Consolidated corrections — 2026-12-06

Correction evidence is local synthetic evidence only; C01–C08 are prompt-local
groupings and are not new FA identifiers. C01 is addressed for the actual CSRF
route, no-store/Origin behavior, bound-CSRF restoration/rotation, stale-session
cookie clearing, seven-day absolute expiry, and same-UID email-sync cookie
clearing. Web session establishment always bootstraps CSRF so the server can
restore a bound proof or clear an expired/revoked handle before exchange. C02 now shares current
provider/local authorization checks across protected customer operations,
rechecks transaction state after provider calls, rejects stale token email
claims, and rejects authentication at or before the local cutoff second. C03
preserves the first 201 response on same-key replay, validates UUID v4,
rejects empty PATCH, and preserves no-op versions; Web and Flutter retain the
same key for an unchanged in-memory profile intent.

C04 and C05 have epoch and UID ownership guards in the Flutter repository,
interceptor, Cubit, Web auth flow, and Web logout completion. Deterministic
tests now discard late Cubit profile success/failure after logout or a newer
sign-in and stale Web logout and `/me` responses after a newer customer state.
Repository cache-write ordering, native Firebase restart and the full account
switch matrix have not been exercised end to end. C06 now covers actual
two-process barrier-synchronized MySQL races for identical idempotent replay,
same-UID distinct-key same/different profiles, same-key changed profile,
canonical email conflict across distinct UIDs, concurrent shared mobile,
rollback on audit failure, and case-sensitive UIDs. A same-process locked
profile update test injects authorization cutoff between middleware and the
transaction lock. A server-level HTTP test uses a real synthetic customer
Firebase session plus an Admin password/TOTP session in the same cookie jar,
verifies crossed access denial, and proves logout isolation in each direction.
C07 was rerun through Kreait against the local Auth Emulator for ID token,
session-cookie, and disabled-user behavior. FlutterFire native SDK journeys,
password recovery/linking/email-change emulator journeys, Google OAuth, and
email delivery remain unverified. Native device execution was unavailable
(`flutter devices` listed desktop and browser targets only; browser automation
is prohibited by local project rules). C08 evidence is updated in
[TEST_EVIDENCE](TEST_EVIDENCE.md#identity-03-implementation-evidence).

**Status at the 2026-12-06 handoff: IN_PROGRESS.** The cache/session race and
request-identity gaps named here were addressed in the consolidated
2026-12-07 synthetic correction below. Native FlutterFire/device integration
remains separate operational evidence. FA-30 remains within its accepted
tracked follow-up and was not reopened. F13 documentation is preserved without
F13 implementation. DEP-016/017/018/022, DG-06, S03-G03/S04-G03,
S04-G01/F14-API-013, provider/privacy and deployment gates remain open.

### Final synthetic corrections — 2026-12-07

F-SYN-01 through F-SYN-03 were addressed in the authorized working tree:

- Flutter captures immutable UID/session-epoch identity in each protected
  request and carries it through token acquisition, forced refresh, and queued
  safe-read retry. Stale operations cannot dispatch or invalidate a newer
  identity. Unsafe mutations are not retried.
- Flutter customer projection writes and cache invalidation share a recovering
  serialization queue; state is exposed only after successful persistence and
  credential cleanup. Restore clears legacy state and requires current `/me`.
- Web cookie-setting and clearing operations use one serialized queue, with
  epoch checks before queued dispatch and after response handling. Logout
  safely bootstraps the bound CSRF proof within that queue when its cookie is
  missing; failed or superseded logout remains explicitly unconfirmed.
- Backend profile writes and identity synchronization lock and reread the
  current Web session and CSRF binding inside the transaction. Customer JSON
  bodies reject malformed JSON, arrays/scalars, duplicate top-level keys, and
  query-string ambiguity.
- Actual isolated MySQL tests verify lock-time revocation and strict-body
  rejection. Web, Flutter repository/cache/interceptor tests cover identity
  switches, delayed operations, failures, stale responses, restart restoration,
  retry safety and queued cookie mutations.

The 2026-12-07 automated local suite passed (details in
[TEST_EVIDENCE](TEST_EVIDENCE.md#identity-03--final-synthetic-corrections-2026-12-07)).
The task is submitted as READY_FOR_REVIEW after the committed diff is published;
this is not owner or independent-review acceptance. Firebase client app records
were created in the owner-provided project only. Auth providers and production
configuration remain disabled/open. Do not infer native device, browser
topology, production Google OAuth, email delivery, production signing/revocation,
CI, or deployment verification from synthetic/local evidence.

### ID03-R01 — empty identity operation body (High, corrected 2026-12-07)

The strict Laravel JSON-object contract correctly rejects missing bodies, but
the shared Customer Web `exchangeIdentity()` transport omitted `data` when a
caller had no operation-specific payload. F01-API-002 session exchange and
F01-API-017 identity synchronization therefore could send no body. The shared
transport now supplies `{}` only when a caller does not provide a body. The
registration payload, bearer identity proof, CSRF header, and idempotency
header remain intact. MSW transport-boundary and isolated MySQL regressions
verify the request and backend contract. See the final focused correction row
in [TEST_EVIDENCE](TEST_EVIDENCE.md#identity-03--final-contract-correction-2026-12-07).
The follow-up authenticated-journey acceptance test now runs the actual App and
AppProviders with the shared API transport: successful verified login reaches
the matching `/me` customer projection, while failed exchange keeps customer
identity hidden. See [Customer Web journey evidence](TEST_EVIDENCE.md#identity-03--customer-web-authenticated-journey-acceptance-2026-12-07).


## IDENTITY-03 — owner acceptance for synthetic progression (2026-12-07)

Owner response: “ok go”, in response to the explicit request to accept IDENTITY-03 at `c1c3a4e5fdd60f4ffce2865665c579571a68eec2` for synthetic scope, retain all operational gates, record acceptance on GitHub and begin F02 Draft Catalog design.

Independent source review accepted the submitted synthetic scope, F-SYN-01..03, ID03-R01, the final App/AppProviders authenticated and denied journeys, and the tracked FA-30 pending-state correction. The final reviewed source is [`c1c3a4e5fdd60f4ffce2865665c579571a68eec2`](https://github.com/Abdelrahman1atef/dental-shop/commit/c1c3a4e5fdd60f4ffce2865665c579571a68eec2). Local results are recorded by the implementing agent in [test evidence](TEST_EVIDENCE.md#identity-03--customer-web-authenticated-journey-acceptance-2026-12-07); the independent reviewer inspected source, diffs and tests, but did not independently execute them. No further confirmed synthetic blocker was identified in that review. APPROVED for synthetic progression, not full DONE, runtime acceptance, or launch readiness.

Keep DEP-016/017/018/022, DG-06, S03-G03/S04-G03, S04-G01/F14-API-013 and all remaining provider, privacy, topology, browser/device, recovery, deployment and operational gates OPEN. CI NOT RUN. Firebase app registrations are configuration preparation only. No new Firebase service configuration or deployment authorized. F13-COMMS remains TODO. Begin only F02 draft catalog design under S05-D24; no F02 implementation authorized by this acceptance.


## F02-DRAFT-01 — integrated design review preparation (2026-12-07)

Owner approved draft actor only under [DR-F02-DRAFT-001](../governance/approvals/OWNER_DECISIONS_2026-12-07_CATALOG_DRAFT.md). Reviewed actual admin identity/session/permission implementation, migration/audit/receipt and React identity transport. Technical proposals resolve S01 category version omission via S02 R08, admin regulatory_class roundtrip, explicit scoped capability projection and private draft image preview candidate; no new route is registered or role changed. Core Stage A eight operations; Stage B subject to evidence and preview requirements. Design ready for review; implementation/test evidence NOT RUN, no CI/deployment. Publication and all operational gates open. See [design](F02_DRAFT_CATALOG_DESIGN_PROPOSED.md).


## F02-DRAFT-01 — design acceptance and coding authorization (2026-12-07)

Owner approved the integrated design at `444308da38c7bfc0484ee346f995e7d4d7d0e9e4` and authorized scoped synthetic coding under [DR-F02-DRAFT-002](../governance/approvals/OWNER_DECISIONS_2026-12-07_CATALOG_IMPLEMENTATION.md). Stage A required; Stage B conditional, including private preview contract. No independent implementation acceptance or test execution yet. All operational gates remain OPEN. Implementing agent uses the [single prompt](F02_DRAFT_CATALOG_IMPLEMENTATION_PROMPT.md).

## F02-DRAFT-01 — implementation review submission (2026-12-07)

Stage A provides the approved synthetic category/SKU vertical slice and remains subject to independent review. Current review limitations: component and API tests do not yet cover the full CAT-A matrix, separate-process race barriers, every auth/session denial boundary, lost-response retry intent preservation, or actual clean blank-schema installation. These checks must not be inferred from the passing focused suite. The approved integrated prompt's remaining applicable checks are listed as NOT RUN in test evidence.

Stage B is intentionally BLOCKED/DEFERRED operation by operation in the task evidence. No route or permission grant was added for blocked behavior. F02-API-026 is contract-only. All operational gates remain OPEN. This record is a review handoff, not self-approval.

## F02-DRAFT-01 — independent review corrections (2026-12-07)

The independent review of `2e4480a9cfa69425a6f7e080ef6871804c6e27c5` returned CHANGES_REQUIRED. Corrections in this continuation include current lock-time principal/session/grant authorization and hierarchy reread, unsigned category ID retrieval, public SKU Location, strict/null-aware PATCH handling, canonical invalid-state and CSRF errors, owner-first grant-upgrade seeding, and a paged/searchable Admin Web catalog backed by scoped TanStack Query and typed Zod API validation.

The continuation is not marked READY_FOR_REVIEW. Material acceptance remains open: catalog-specific deterministic multi-process MySQL barriers and grant-revocation races; separate upgrade rehearsal; full Stage A auth/read/replay/error matrix; UI unknown create outcome with same-key/body retry, refresh-after-commit failure and stale detail/mutation fencing; and full filter/field/range/locale behavior. Current exact local test outcomes are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--review-correction-continuation-2026-12-07). No independent execution or owner acceptance is claimed.

Conditional Stage B disposition: 015 remains blocked by the missing approved source-proof/tracking checklist; 022/023 remain blocked by missing approved buyer-class vocabulary. The media/evidence operations 018, 020/021, technical 026 runtime and scoped F14-API-022..024 are deferred as unfinished synthetic engineering: no private staging/scanner/decode/allowlist implementation or crash-safe orphan/retry lifecycle exists. Synthetic fixtures/adapters are allowed by the approved design; this is not a business blocker and must be reconsidered in a later continuation. No route/grant was activated. All operational gates remain OPEN.

## F02-DRAFT-01 — focused final acceptance continuation (2026-12-07)

Implemented R05–R09 corrections and added independent MySQL process barriers for opposing category reparenting, case-insensitive SKU duplicate creation, same-key create/replay after edit, conflicting key reuse, stale PATCH, and grant/session revocation while a request waits after its session read. Added actual Admin Web/MSW coverage for omitted searches, frozen ambiguous-create retry, definitive rejection/corrected intent, post-commit refresh failure, explicit 412 reload/reapply, stale detail fencing across rapid selection and session-scope change, capability reduction and draft SKU edit. The SKU edit journey exposed and fixed public ULID validation mistakenly using the internal BIGINT schema. Added and executed a separate populated pre-F02 identity-schema upgrade rehearsal.

Exact local test names and results, plus remaining acceptance gaps, are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--focused-final-acceptance-continuation-2026-12-07). CAT-A01..03 have named evidence but remain partial against the complete matrix; CAT-A04 remains incomplete for IdentityPanel/provider logout and principal lifecycle, hidden-page and delayed-mutation boundaries, and exhaustive locale/error coverage. Aggregate counts do not close those gaps. Disposition remains CHANGES_REQUIRED, not READY_FOR_REVIEW. The independent reviewer did not execute these checks; independent review and owner acceptance remain pending.

F02-API-015 and 022/023 remain blocked only by their approved policy prerequisites. F02-API-018, 020/021, F14-API-022..024 and F02-API-026 runtime remain deferred engineering scope, not external blockers; synthetic media/evidence implementation and verification are unfinished. No B route/grant was enabled. All operational gates remain OPEN.

## F02-DRAFT-01 — bounded Stage A closure (2026-12-07)

### R10–R12 correction record

R10 is corrected with compare-and-delete against the exact dispatched intent object, principal-keyed notification, explicit IdentityPanel logout cleanup, and in-memory same-principal frozen-body/key recovery. The actual IdentityPanel/MSW test delays a pre-logout create across logout and different-principal login while retrying the new principal's exact intent; a separate component test proves an old same-principal request cannot delete the newer intent.

R11 is corrected with operation tokens: invalidation releases only the current operation and an obsolete finalizer cannot change a newer busy state. Pagehide/logout/session-scope/permission changes clear forms and projections; query authorization failures revalidate once and block refetch loops. Named component/provider tests exercise late successful creates, principal/session changes and a list 401.

R12 is corrected with controlled category IDs, stable selected option insertion after detail reads, save blocking while selected detail is unresolved, and PATCH bodies containing only changed values. The SKU edit test omits the selected ID from the bounded 100-option response, loads it through detail, and asserts the minimal PATCH body to preserve concurrent untouched-field changes.

### Disposition

The finite named CAT-A01..04 matrix is **PASS LOCAL — SYNTHETIC** and the task is submitted **READY_FOR_REVIEW — SYNTHETIC**. This is not self-approval: independent review and owner acceptance have not occurred. Exact test methods and results, commands, counts and the Firebase emulator skip are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--bounded-stage-a-closure-2026-12-07).

Stage B remains separate: F02-API-015 is blocked by the missing approved proof/tracking checklist; F02-API-022/023 are blocked by missing approved buyer-class vocabulary; F02-API-018, 020/021, scoped F14-API-022..024 and F02-API-026 runtime remain deferred synthetic engineering. No Stage B runtime route/grant or real evidence approval is claimed. All operational gates remain OPEN.

## F02-DRAFT-01 — R13–R15 bounded final correction (2026-12-07)

Independent review of implementation `91b0a372cd37747ce330e3ed93986352c2dd719f` verified main `80bef867547b14a596b63baf26a09f52a5c828d6`, returned CHANGES_REQUIRED for Stage A only, and did not execute tests. This correction addresses those findings without reopening the accepted design or earlier matrix:

- **R13:** category and SKU conflicts now snapshot normalized dirty fields against the pre-conflict detail; explicit reload merges only those edits over the latest server projection and ETag. Tests assert exact selector retention, untouched server values, exact PATCH payload/If-Match, explicit save, no empty category PATCH, and draft-only editing.
- **R14:** list and selector requests fence authorization as their transport promises reject. 401/403/MFA failure clears scoped projections and advances the mutation/detail epoch before revalidation; an obsolete mutation completion cannot show success, refetch or release a newer operation. One safe read refresh follows verified revalidation; repeat denial remains blocked without a loop. Delayed committed-create and new-session tests exercise this path.
- **R15:** catalog audit events now use approved created/updated names; tests assert event kind, changed field/version metadata, replay/no-op stability and effect counts. MySQL constraint assertions identify errno/classification and the named case-insensitive SKU unique key with fresh noncolliding code/public-ID fixtures and per-case unchanged row counts. Existing history is preserved; no migration was added.

Named local results and exact commands are recorded in [R13–R15 test evidence](TEST_EVIDENCE.md#f02-draft-01--r13r15-bounded-final-correction-2026-12-07). All three findings PASS LOCAL — SYNTHETIC. Stage A is READY_FOR_REVIEW pending independent review and owner acceptance, not approved or DONE. No independent test execution is claimed. Stage B and operational gates remain as previously recorded and OPEN.

## F02-DRAFT-01 — Stage A owner acceptance and Stage B authorization (2026-12-07)

[DR-F02-DRAFT-003](../governance/approvals/OWNER_DECISIONS_2026-12-07_CATALOG_STAGE_A_ACCEPTANCE.md) accepts Stage A at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad` after independent source review and owner acceptance. CAT-A01..04 and R13–R15 accepted for exercised synthetic scope. Local 74 Laravel passed/1 skip, 1303 assertions, 61 Admin Web passed; independent execution, CI, browser/device and operational evidence NOT RUN. No F02 DONE or gate closure. Continue only [Stage B private evidence/media](F02_STAGE_B_IMPLEMENTATION_PROMPT.md): F02-API-018/020/021/026 and catalog-scoped F14-API-022..024; 015 and 022/023 remain policy-blocked. Apply DR-UI-FOUNDATION-001 within feature scope. No successor feature or live services. Historical dispositions superseded only to this extent.


## F02-DRAFT-01 — Stage B private evidence/media submission (2026-12-07)

After owner acceptance of Stage A under DR-F02-DRAFT-003, this authorized continuation implements catalog-only private evidence/media operations. Local named evidence is in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--stage-b-private-catalog-evidence-and-media-2026-12-07): 4 focused actual-MySQL tests/151 assertions; full Laravel 79 tests (78 passed, one Firebase emulator skip, 1,454 assertions); Admin Web 62 passed.

The implemented scope is submitted READY_FOR_REVIEW — SYNTHETIC, not independently reviewed or F02 DONE. CAT-B01 remains incomplete for unexecuted B-specific independent process races, staff/customer/wrong-audience/revoked-session cases across routes, and malformed/magic/decode/size boundary corpus. Do not infer those from aggregate counts. CAT-B02 is NOT RUN; 015 and F02-022/023 remain policy-blocked; all operational gates remain OPEN.


## F02-DRAFT-01 — Stage B R16–R20 bounded independent-review correction (2026-12-07)

The independent source review of `c1504464d58fb54471a5d5228f049376a4cc9a5a` returned **CHANGES_REQUIRED — Stage B only**. The correction remains under approved DR-F02-DRAFT-001/002/003 and does not reopen accepted Stage A.

- **R16:** private catalog storage is rooted at configured `CATALOG_PRIVATE_ROOT` and bound by a marker to the configured profile/database identity. The owner launcher points to `output/owner-preview/catalog-private`, invokes guarded binding before continuity import, clears inherited catalog storage/scanner overrides, and copies only allowlisted random evidence/media keys from SHA snapshots without deleting sources or overwriting mismatches. Cleanup is centralized in `CatalogPrivateStorage`, reference checked under the object lease; recovery scans only owned namespace keys. Local temporary fixture checks pass; `start-local.ps1` itself was not run and no owner preview DB was touched.
- **R17:** evidence images remain original validated bytes and scanner sees the bytes persisted; digest/size match the bounded verified download. PDF acceptance checks a bounded structural envelope (header, xref/xref-stream offset and EOF marker), not full PDF semantic safety. Media alone is reencoded using bounded temporary output with metadata removed. Existing OpenAPI child-array maximum 20 is enforced on writes/reads; list projections batch-load authorized children. Focused tests assert original PDF bytes/hash/length, truncated-PDF rejection and media metadata stripping.
- **R18:** upload replay performs current authorization then checks a completed receipt before scanning/staging a duplicate file. The panel freezes original media If-Match, key and payload; attach/unlink expose explicit exact-intent retry; operation ownership fences late finalizers; confirmed success clears intent before refresh. Tests cover a lost attachment response and a media refresh advancing SKU version. Distinct unknown unlink/media retry and independent upload race tests remain open.
- **R19:** denied responses advance panel epoch, clear/revoke private preview immediately and abort reads; preview ordering is fenced; download anchor creation follows a post-await grant/context check. Parent refresh checks current selection/session and rebases only dirty fields over fresh SKU detail. Required delayed IdentityPanel logout/principal/pagehide/grant-loss and concurrent mutation/read-denial tests are not all covered.
- **R20:** full local backend suite is 80 tests/79 passed/1 Firebase emulator skip/1,480 assertions; focused evidence suite is 5/177. The approved `dental_test` account cannot create an isolated database; a uniquely named `CREATE DATABASE` attempt failed with MySQL 1044, so a separate clean B install and populated Stage A→B rehearsal were not run. No privileged account was used. B-specific independent process races and the complete seven-route denial matrix remain NOT RUN.

Exact methods, commands and outputs are in [R16–R20 TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--stage-b-r16r20-bounded-independent-review-correction-2026-12-07). Stage B remains **CHANGES_REQUIRED**, not READY_FOR_REVIEW. Stage A remains owner-accepted synthetic at `871585fb143b1b2948dd43d9d7b8c1c1621dc2ad`. CAT-B02 is NOT RUN; F02-API-015 and F02-API-022/023 remain policy BLOCKED; F02-API-018/020/021, scoped F14-API-022..024 and runtime F02-API-026 remain separate synthetic engineering scope. All operational gates remain OPEN. No independent test execution is claimed.

## F02-DRAFT-01 — Stage B final bounded acceptance continuation (2026-12-08)

The three remaining synthetic acceptance groups are locally satisfied; this update supersedes the prior Stage B CHANGES_REQUIRED disposition while preserving the independent review’s finding and limits. Stage B is submitted **READY_FOR_REVIEW — SYNTHETIC**, not owner-approved, independently accepted or F02 DONE.

- **Authenticated audience boundary:** `CatalogEvidenceMySqlTest::test_all_seven_stage_b_routes_deny_without_the_exact_grant_and_have_no_effect` verifies a valid active staff session with an assigned role containing exact Stage B grants but without the separate owner bootstrap marker, and a valid customer bearer accepted by customer registration and `/api/v1/me`. All seven operations deny with canonical envelopes and unchanged evidence/link/media/SKU-version/receipt/audit/file state.
- **Pending write lifecycle:** actual `IdentityPanel` + provider + shared Axios/MSW tests cover a pending media upload when a protected read is denied and `/me` revalidation is pending then fails, visibility invalidation, and logout followed by a different-principal login. Delayed old completion causes no stale success, protected detail refresh or duplicate write. Existing Stage A same-principal intent/retry tests remain carried forward.
- **Media boundaries:** `CatalogEvidenceMySqlTest::test_catalog_upload_size_and_image_decode_boundary_corpus_has_no_rejected_effects` verifies a valid, decodable PNG of exactly 5 MiB is accepted and safely reencoded. Recognizable malformed PNG/JPEG inputs fail real GD decode and return 422 with no file/row/receipt/version/audit effects. Existing over-limit, evidence-integrity and metadata-strip cases remain in the same test.

Final local results: backend 86 tests, 85 passed, 1 Firebase emulator test skipped, 1,966 assertions; Admin Web 6 files and 70 tests passed. Independent review and owner acceptance remain pending. The Windows owner launcher remains NOT RUN and is tracked separately as owner-local smoke/operational evidence. Exact outputs and commands are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f02-draft-01--remaining-stage-b-acceptance-2026-12-08). CAT-B02 remains NOT RUN; 015 and 022/023 remain policy BLOCKED; all operational gates remain OPEN.

## F02 Stage B acceptance and UI foundation authorization (2026-12-08)

[DR-F02-DRAFT-004 and DR-UI-FOUNDATION-002](../governance/approvals/OWNER_DECISIONS_2026-12-08_STAGE_B_AND_UI_IMPLEMENTATION.md) record owner acceptance after independent source/diff review of `e738270a2175602dd88a3df70d0182a2d6d1c608`. Stage A/B accepted for finite synthetic progression; CAT-B01 local evidence 85 Laravel passed/1 skip, 1,966 assertions and 70 Admin Web passed. Independent test execution and full Windows launcher NOT RUN; existing warnings recorded. CAT-B02 NOT RUN; 015 and F02-022/023 policy BLOCKED. No F02 DONE or operational gate closure. The next authorized slice is [UI-FOUNDATION-01](UI_FOUNDATION_01_IMPLEMENTATION_PROMPT.md), inserted at sequence 3a, limited to existing implemented client journeys and shared visual foundation. No F07/F06, live service, CI or deployment authorized. Earlier historical task states superseded only to this extent.

## Reviewed owner Figma export — 2026-12-08

The four complete owner-supplied declaration exports are retained in the [local design reference](../design/figma-export-2026-12-08/README.md), with independently matched source Git blob hashes, 190 indexed AR/EN screen/state wrappers, variant details and explicit FIG-R01..07 conflict guardrails. UI-FOUNDATION-01 prompt now directs the agent to the actual source ranges. This is documentation/reference only, not visual runtime testing, a Figma edit, new business approval or a change to accepted scope. See the implementation handoff below.

## UI-FOUNDATION-01 focused review corrections (2026-12-08)

The proposed IDs UIF-R01..R06 were absent from the current register and are recorded here without collision. Dispositions and exact evidence are in [TEST_EVIDENCE](TEST_EVIDENCE.md#ui-foundation-01-focused-final-acceptance-2026-12-08).

- **UIF-R01 — CLOSED IN CODE:** removed the catalog placeholder from shell navigation. Identity links to a real workspace anchor. The catalog link appears only for an active, MFA-verified session with projected catalog read operations and targets the catalog section. Focused checks cover anonymous, denied and authorized states; no grant rule or API call was added.
- **UIF-R02 — PARTIAL / BUILD FAILED:** final Flutter tests and analyzer completed locally; the debug APK build exited 1 with Kotlin incremental-cache failures because plugin sources are under the C: Pub cache and the project is on D:. No APK from this build is valid evidence. No destructive cleanup or toolchain upgrade was attempted.
- **UIF-R03 — NOT RUN:** rendered browser/emulator checks and screenshots remain unconfirmed; project AGENTS instructs against browser test journeys. No source inspection or DOM test is represented as visual evidence.
- **UIF-R04 — NO CONFIRMED DEFECT FOUND:** the reachable Customer Web auth/account source was scanned for common mojibake sequences and inspected; no confirmed malformed Arabic text was found, so no copy or auth behavior changed.
- **UIF-R05 — CODE CORRECTION:** web field/control boundaries use a stronger semantic control color, focus remains visible, and affected CSS controls have 48px minimum heights. Flutter input borders use the stronger existing gray role in light and dark themes; Material buttons retain 48dp minimum dimensions. Source/token contrast checks are not rendered WCAG evidence.
- **UIF-R06 — DOCUMENTATION CORRECTED:** removed the duplicate handoff block and corrected navigation, target, dimension, artifact and inherited Flutter theme descriptions. Policy and operational gates are unchanged; CAT-B02 remains NOT RUN and F02-API-015/022/023 remain policy-blocked.

The bounded UI implementation remains **READY_FOR_REVIEW** for its implemented local scope, pending independent review and explicit owner acceptance. Operational gates remain OPEN; no successor feature is authorized.


## UI-FOUNDATION-01 — owner acceptance and next design (2026-12-08)

[DR-UI-FOUNDATION-003](../governance/approvals/OWNER_DECISIONS_2026-12-08_UI_ACCEPTANCE.md) accepts the bounded synthetic UI implementation at `781906abb2b17f7c11a141709efdfebcc6364e2a` after independent source/diff review and explicit owner approval. Task APPROVED, not DONE. Local tests: 31 Customer Web, 71 Admin Web, 59 Flutter; independent execution/CI NOT RUN. Android debug APK FAIL, rendered UIF-02 NOT RUN, catalog anchor predicate and Flutter outlined-button contrast tracked for affected reuse, full Customer Web formatting follow-up retained. No operational gate closes. CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Sequence 4 F07/F06 integrated design only is authorized; no application implementation until separate approval. Earlier pending states are historical and superseded only within this scope.

## F07/F06 integrated design (2026-12-08)

No new application finding is asserted because F06/F07 have no runtime implementation at reviewed baseline `b7e43e5898d7b1067f9577561074c7765ac563b0`; API IDs/DTOs are registered proposals only. The integrated design is submitted **READY_FOR_REVIEW — DESIGN ONLY** at [F07_F06_INTEGRATED_DESIGN_PROPOSED.md](F07_F06_INTEGRATED_DESIGN_PROPOSED.md). UIF-R01..R06 remain governed by DR-UI-FOUNDATION-003; this design carries the exact catalog list-grant predicate and contrast/evidence limits forward without claiming code corrections. Independent review must reconcile operation DTOs and dependency classifications against current source. No task DONE, gate closure, F07/F06 implementation authorization or operational proof is inferred. Documentation checks and limitations are recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07f06-integrated-design-only-2026-12-08).


## F07/F06 consolidated design-review corrections (2026-12-08)

The independent review of submission `2fd5f2732eab8a43f8ce765dc876fdbf72075389` returned CHANGES_REQUIRED (design only). Proposed IDs INV-R01..R08 were checked against the existing findings register and are recorded here as design correction dispositions, not application defects. The focused documentation revision resolves the requested design gaps; it does not imply owner acceptance or authorize code.

| Finding | Disposition |
|---|---|
| INV-R01 — preserve physical authority | RESOLVED IN DESIGN: §5 maps canonical effective S01 tables, types, nullability, constraints, FKs, indexes and version/ownership; alternative physical names withdrawn. Proposed deltas are isolated. |
| INV-R02 — reconcile 39 API contracts | RESOLVED IN DESIGN: §6 lists all exact indexed F06/F07 operations, source flags, DTOs, permission source, ETag/replay/error semantics and stage boundaries. No runtime/registry change. |
| INV-R03 — immutable PO approval/history | RESOLVED IN DESIGN: canonical content hash, version/revision distinction, append-only approval/rejection, draft-only edits, commitment proof/time guards and focused acceptance cases documented. |
| INV-R04 — protected reservation/systemic hold | RESOLVED IN DESIGN: hard reserved subset invariant, blocked lot eligibility behavior, protected exception lifecycle and numeric race cases documented; no clamping or implicit release. F03 is not implemented. |
| INV-R05 — deterministic lock graph | RESOLVED IN DESIGN: canonical S03 root ranks, per-command locks, implicit FK locks, retry/rollback and concrete independent-process races documented. No execution claimed. |
| INV-R06 — count/recount/adjustment | RESOLVED IN DESIGN: observation vs physical effect, recount history, independent checker, positive/negative/zero examples and safe hold path gap documented. F06-021/022, typed hold history and recount-history delta remain controlled proposals. |
| INV-R07 — permissions and typed evidence | RESOLVED IN DESIGN: exact PERM source or default-deny mapping per operation, action-specific current MFA and typed evidence prerequisite documented. F14 catalog evidence is not purchasing authority. |
| INV-R08 — downstream compatibility/stages | RESOLVED IN DESIGN: FEFO tie-break, alert operation separation, dependency classifications, TC-X001/TC-X008 mapping and synthetic/prerequisite/policy boundaries documented. |

The document and all operational gates remain **OPEN** for independent review and owner decision. MySQL migrations, app tests/builds, UI runtime evidence, CI and production evidence are **NOT RUN**. CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy BLOCKED. No F07/F06 feature is DONE or implementation-approved.


## F07/F06 — bounded design acceptance and Stage 1 authorization (2026-12-08)

[DR-F07-F06-001/002](../governance/approvals/OWNER_DECISIONS_2026-12-08_F07_F06_STAGE_1.md) records owner approval (“go”) following independent design review of `761d2d761d72587324718aa440d43964c6adf1f5`. Integrated design APPROVED within bounded engineering scope, not blanket delta approval or DONE. Stage 1 synthetic procurement (F07-API-001..017) authorized subject to prerequisite review/acceptance; D-F07-01/02/03/05, D-F14-01 and exact grant mappings remain controlled proposals until accepted. F07-005 remains default-deny pending review grant authority; track nonfinancial receipt PO reference/ETag, overlapping holds, and shared QC/return FK dependencies before their affected stages. No Stage 2/3/4 implementation, real commitment, policy closure, CI or deployment. All operational gates OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. Application/MySQL/build/runtime/CI evidence NOT RUN. Earlier design-only pending states are historical, superseded only within this authorization.

## F07-STAGE-01 prerequisite package (2026-12-08)

The bounded direction is submitted **READY_FOR_REVIEW — PREREQUISITES ONLY**. The repository has no F07 routes, services, migrations, grant projection/seed or purchasing UI; F14 private evidence remains catalog-scoped. No operation is independently safe to expose before the affected evidence and grant deltas are accepted. See [F07_STAGE_01_PREREQUISITES_PROPOSED.md](F07_STAGE_01_PREREQUISITES_PROPOSED.md): it preserves canonical S01 tables and all 17 source operation contracts/flags, specifies immutable PO snapshot/rejection/resubmission and commitment proof, recommends a nullable typed shared approval evidence FK subject to F14 impact review, withholds D-F07-03 additive compare fields, and keeps F07-005 default-deny. No application or runtime evidence is claimed. Independent review and explicit delta acceptance are the stop condition; operational gates remain OPEN, CAT-B02 NOT RUN, F02-API-015/022/023 policy BLOCKED.

## F07-STAGE-01 — conditional prerequisite closure and bounded implementation (2026-12-08)

Reviewed prerequisite submission `ba97d6ac0df6b0b46cb1766243273e8674996a43` was accepted with conditions. This continuation addresses those conditions at source/design level for the safe synthetic distributor foundation; MySQL runtime behavior remains NOT CONFIRMED because the isolated test server is unavailable. F07-API-001..004 are implemented with canonical DTOs, exact PERM-05 plus operation-code grants, current session/MFA checks, server-side ETags, scoped create idempotency, audit, and no evidence attachment. F07-005 remains default-deny; quotes, comparison, PO, procurement evidence and finance operations remain unimplemented until their exact controlled deltas/grants are accepted. D-F07-01/02/05 and D-F14-01 are not self-approved. DEP-004 and DEP-014 remain operational blockers for their real effects; no gate was closed. Owner `storage/` remains untouched. Automated evidence and limitations are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-01-bounded-synthetic-distributor-scope-2026-12-08).

CAT-B02 remains NOT RUN, F02-API-015/022/023 remain policy BLOCKED, and all operational gates remain OPEN. Submit only this bounded scope for independent review.


## F07 Stage 1 — distributor focused review correction (2026-12-08)

**Reviewed baseline:** `411e3bf9dc6ae474be76aa2f76548d6c7f6fd68f`. The proposed findings were checked against this register and recorded as F07-R01..R05. Local disposition is **RESOLVED — READY_FOR_INDEPENDENT_REVIEW** for F07-API-001..004 only; this is not independent acceptance, policy approval, or operational gate closure.

- **F07-R01 — RESOLVED LOCALLY:** isolated MySQL 8.4.13 clean install and identity/F02 populated upgrade passed; schema/constraints, empty down/up, populated rollback refusal, session/data preservation and no F07 grant seeds were verified. Actual independent process races passed. Exact database identities, commands, counts and limits are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-01-distributor-focused-correction-2026-12-08).
- **F07-R02 — RESOLVED LOCALLY:** list accepts only the S02 allowlist, including `sort_direction`, page/per_page, stable same-direction numeric ID tie-break and descending default. Actual MySQL HTTP tests cover filtering, wildcard escaping, page boundaries, invalid inputs, no-query detail/mutations, origin/CSRF and exact nullable evidence behavior. OpenAPI progressive coverage now includes only F07-API-001..004.
- **F07-R03 — RESOLVED LOCALLY:** Admin Web exposes list/detail/create/edit journeys only when their exact projected operation capabilities permit that action. List-only has no detail request/action; read-only detail has no inputs; create-only has an explicit new-record flow. No source or operation grant was added.
- **F07-R04 — RESOLVED LOCALLY:** bounded page/filter/sort requests, page navigation, loading/empty/error/stale states, separate read-only detail and explicit selected-record editing are covered by RTL/MSW tests. Rendered browser evidence remains NOT RUN under the root no-browser-journey instruction.
- **F07-R05 — RESOLVED LOCALLY:** list/detail/mutation continuations are fenced against unmount, changed session/scope and grant loss; auth failures use the existing refresh path. Create retry preserves the original body/key for timeout and REQUEST_IN_PROGRESS; PATCH uncertain/conflict behavior requires a fresh authorized detail read and retains the safe draft.

The scope was synthetic and bounded. F07-005..017, D-F07-01/02/03/05, D-F14-01, production grant assignments and all operational gates remained as previously recorded. CAT-B02 remained NOT RUN; F02-API-015/022/023 remained policy BLOCKED.

## F07 Stage 1 — distributor acceptance and quote/evidence continuation (2026-12-08)

The independent source review of `8f07bc4134f27ac94101814d03043146bc9a1aee` is **GREEN FOR BOUNDED SYNTHETIC PROGRESSION** for F07-API-001..004 only. Its disposition is recorded separately from local test execution, any owner acceptance of new deltas, operational acceptance and DONE. Findings F07-R05-A/B were not present as separate register entries and are tracked below. The prior MySQL local evidence remains the execution record; no independent execution, CI, rendered UI or operational proof is claimed here.

- **F07-R01/R02 — independently source-reviewed accepted; local MySQL evidence recorded:** see [focused distributor correction evidence](TEST_EVIDENCE.md#f07-stage-01-distributor-focused-correction-2026-12-08). The MySQL implementation checks are local, not independent execution.
- **F07-R03/R04 — independently source-reviewed accepted for reachable tested journeys:** create-only, list/detail/edit permission boundaries and paginated journey have automated RTL/MSW evidence. Detail-only remains intentionally undiscoverable absent an approved exact-ID entry route. Browser/rendered evidence is NOT RUN under root AGENTS instruction to validate through automated checks and not run browser test journeys; no visual or WCAG claim is made.
- **F07-R05-A — corrected locally; independent source review GREEN for bounded distributor scope, with targeted reuse follow-up retained:** receipt replay has a representation-specific `-receipt` ETag; the Admin Web treats the redacted replay as an acknowledgement, never a canonical record, and obtains full current details only with F07-API-002. Create-only users see a safe reference, not placeholder identity/contact data. Backend HTTP regression checks receipt ETag cannot satisfy PATCH If-Match. See continuation evidence.
- **F07-R05-B — corrected locally; independent source review GREEN for bounded distributor scope, with targeted reuse follow-up retained:** uncertain/network/412/5xx PATCH blocks reuse of the old ETag, refetches current authorized details, preserves the draft and requires explicit review; failed GET keeps save disabled and supports retry; auth denial uses existing identity refresh and stale state clearing. Same-session uncertain POST retains the original intent and idempotency key. Admin Web coverage includes failure/retry, 5xx after a possible commit, grant loss and same-session grant projection changes.


## F07 Stage 1 — quote/evidence proposal corrections (2026-12-08)

**Disposition: corrected proposals ready for exact controlled acceptance; implementation remains unavailable.** This records corrections against the continuation package and does not create an approval record or new decision ID.

- **D-F14-PROC-01:** corrected proposed classes to F+I for F14-034 and F for F14-035/036; enforced PERM-05 plus exact operation capability and current finance MFA. Bound downloads additionally require F07-002 or F07-007 according to the current typed subject. Report viewer is VIEW only; no role wildcard or grant seed. Canonical list response is `current_page`, `per_page`, `total`, `last_page`, `has_more`; request `page` remains unchanged. Replay is an explicit nullable-handle receipt without sensitive file metadata. Auth denials are 401/403; foreign/out-of-scope resources are 404.
- **D-F14-PROC-02:** removed cleanup-claim fields and worker from the proposed stage schema. Since `CatalogPrivateStorage::deleteIfUnreferenced()` refuses deletion while a `document_evidence` row references the blob, expiry now denies read/bind but retains metadata and bytes until a separately accepted DEP-017 deletion protocol. F07-004 cannot replace or clear an existing evidence link without typed history.
- **D-F07-03:** removed raw `pack_basis` mismatch as a non-comparability test. Before DEP-033 criteria, all rows deterministically report `unknown / criteria_unapproved`; after approval, evaluate rows independently under a versioned criterion and fixed missing-evidence priority.
- **Quote status guard:** removed the unsupported approved-distributor precondition from F07-008. Quote recording captures supplied source facts and makes no approval or commitment; downstream commitment remains separately gated.

No application code, API index, OpenAPI, route, migration, grants or runtime tests changed. Exact controlled acceptance is still required before implementing the proposed operation IDs/schema/DTO additions.

The R05-A/B follow-ups are narrow safeguards for future reuse and do not reopen accepted identity/F02 behavior or authorize quote/evidence implementation.

## F07 Stage 1 — bounded procurement evidence and quotations (2026-12-09)

The owner explicitly accepted the corrected D-F14-PROC-01, D-F14-PROC-02 and D-F07-03 package for bounded synthetic implementation only, recorded as DR-F07-PROC-001. The code and local verification are submitted READY_FOR_REVIEW. This is not independent acceptance, F07 DONE, production authorization or gate closure. Prior independent GREEN review for F07-API-001..004 is retained separately.

- **Scope implemented:** F14-API-034..036, F07-API-006..009, typed initial evidence linkage for approved distributor/quote fields, canonical quote/staging migration and scoped Admin Web panel. F07-005 remains absent/default-deny; no PO or later F07/F06 operation is implemented.
- **Comparison:** all returned rows show `unknown / criteria_unapproved`; DEP-033 criteria are not inferred and BR-061 is not claimed complete.
- **Evidence lifecycle:** synthetic staging is actor/session-bound, typed, scan-before-use and private. Expired content/binding is denied; no cleanup worker or physical deletion exists. DEP-017 remains OPEN.
- **Permissions:** exact synthetic operation capability plus PERM-05 and current applicable MFA; no role wildcard or production grant/seed. Existing F14 catalog grants remain unchanged.
- **Local evidence:** see [2026-12-09 test record](TEST_EVIDENCE.md#f07-stage-01-controlled-procurement-evidence-and-quotes-2026-12-09). The focused quote/evidence MySQL HTTP tests and full Laravel suite passed locally. Isolated clean/populated migration checks passed. An independent-process duplicate quote creation race passed; upload-replay and two-parent stage-consumption races, rendered browser evidence, independent execution and CI remain NOT RUN.

Disposition: no code defect finding is self-closed by this record. Independent review is required for this bounded implementation. All operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.

## F07 Stage 1 — final focused acceptance correction dispositions (2026-12-09)

Reviewed source baseline: `3670102089018e8963920fe2c82aaafb9c07ef2b`. This is the author's correction record for finite CHANGES_REQUIRED findings only. The earlier distributor scope remains accepted; D-F14-PROC-01/02 and D-F07-03 remain authorized under DR-F07-PROC-001. Status: READY_FOR_REVIEW pending independent recheck, not self-accepted.

| Finding | Local disposition | Evidence / residual |
|---|---|---|
| PROC-R01 / R01-C | Distributor terms initial attachment consumer added to existing panel. Uses only exact current F14-034 and F07-003/004 for staging/binding and F07-002 + F14-036 for download. Optional binding only; existing links cannot be replaced/cleared. | RTL/MSW and local MySQL tests cover create attachment, initial PATCH, same-ID/no-op and authorized download. No new route, DTO or grant. Browser rendering not run. |
| PROC-R02 | Existing distinct-ID/type checks and session binding preserved. | Full MySQL suite includes correct typed binding and independent two-parent stage consumption race; dedicated delayed same-session revocation barrier remains NOT RUN. |
| PROC-R03 | Missing or unreadable private object failures now map to generic 503; response does not include file content/path. | MySQL tests corrupt and remove accepted bytes and assert no successful content. Production proxy/access log redaction is NOT CONFIRMED. |
| PROC-R04 | Fault injection added for staging audit, distributor initial-binding audit, and quote audit transaction failures; stages/parents/receipts are asserted rolled back. | Focused MySQL 11 tests/364 assertions and full suite 99/98/1 skip, 2,495 assertions pass. Existing independent upload replay and competing-consumption races execute in the full suite. Idempotency receipt-completion fault injection and ambiguous database commit/crash recovery are NOT RUN; retain possibly committed files. |
| PROC-R05-C | Quote busy/action ownership is independent of the retry receipt and releases after success or definitive rejection, without letting stale action owners unlock a newer action. | RTL/MSW create-only second success, 422 correction, list refresh failure and late principal response; full Admin Web suite 101 tests. |
| PROC-R05-D | 5xx, cancel, network/timeout, REQUEST_IN_PROGRESS and malformed successful upload responses retain the exact file/type/key for explicit same-intent retry. A completed staged upload cannot be submitted again; pending file blocks quote submit; accepted quote clears native input. | RTL/MSW retries through 503, cancellation and malformed 201 using identical file/key; same-key/body quote recovery remains covered. |
| PROC-R05-E | Draft, file, cost, list/detail and async results are fenced/cleared on principal/scope or relevant grant loss; same-session unrelated grant changes preserve immutable intent; post-create reads check current exact list grant. | Automated deferred response/scope tests and permission UI tests. A delayed capability revocation during an actual in-flight DB command/file read remains NOT RUN. |

The local full Laravel run required separate disposable catalog and procurement private roots; an exploratory run that shared those roots failed unrelated catalog/F02 profile tests and is superseded by the final passing run. Migrations were not repeated because this correction changed no schema. No independent reviewer execution, CI, rendered UI, production storage/scanner, access-proxy verification or operational gate closure is claimed. All operational gates remain OPEN; DEP-017/033 remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 remain policy BLOCKED. No PO/F06/later stage work is included.

### Focused review correction dispositions — PROC-R01..R05 (2026-12-09)

These are implementation dispositions by the author, not independent acceptance. The bounded change is READY_FOR_REVIEW; residual evidence gaps are explicit below.

| Finding | Implementation disposition | Evidence and residual |
|---|---|---|
| PROC-R01 — distributor terms create/bind | **Corrected locally.** F07-003 now persists the validated evidence FK in the same transaction as consumption, audit and idempotency completion. PATCH compares normalized string IDs and leaves same-ID evidence unchanged. | MySQL HTTP tests assert FK, consumed stage, detail and authorized content; same-ID PATCH leaves version unchanged. Wrong type and missing F14-034 grant have no database effect. The Admin Web distributor-terms initial-attachment flow was not added; this exact consumer remains unimplemented. Separate cross-session and injected rollback cases remain unrun. |
| PROC-R02 — typed quote binding | **Corrected locally.** Duplicate non-null evidence IDs are rejected before effects; each field is checked against its own exact staged type. The F07-008 session is captured before secondary F14 authorization and compared to the reauthorized session. | MySQL tests cover duplicate-ID type exploit, reversed types, one valid/one missing stage, correct two-type binding and all-or-nothing consumption. Independent processes competing to consume one stage yield one quote effect. Dedicated actor/session renewal/revocation races remain unrun. |
| PROC-R03 — wire/read semantics | **Corrected locally.** Stage timestamps serialize as UTC ISO-8601 with microseconds. Content delivery revalidates current authorization, unchanged stage actor/session/type/state/expiry, hash/storage and parent binding after file I/O. Upload rejects query parameters. Quote detail GET no longer emits a quote-recording audit event. OpenAPI now declares CSRF on F14 reads, request ID and attachment headers; metadata 404 covers expired/foreign handles. | Real Laravel HTTP tests assert UTC wire format and expiry denial after session renewal while retaining the private blob. The OpenAPI validators pass. App/proxy access-log redaction has not been operationally verified. |
| PROC-R04 — replay/consumption races | **Corrected locally.** Completed upload intents are checked under fresh authorization before scanning or writing; changed digest/type returns conflict. Existing final transactional race and reference-checked compensation remain. | Independent PHP workers on separate MySQL connections proved same-key/same-file upload yields one evidence/stage/receipt/audit and one content-address-verified blob; changed bytes under the key yields 409 with no extra blob/evidence. Competing quote parents using one stage produced one committed quote and one 404 with no losing idempotency/audit effect. Scanner outage/corrupt bytes, injected audit/receipt failure and ambiguous-commit cleanup remain unrun. |
| PROC-R05 — Admin Web intent/privacy | **Corrected locally; focused coverage added.** Mutation lifetime is bound to principal/session scope, not unrelated grant projections; relevant grant loss clears private draft/intent, scope change invalidates stale work, file replacement and quote submit are blocked while upload is pending, and 5xx/contract-uncertain quote responses preserve the same intent. Detail shows canonical quote fields and authorized evidence actions. | Admin Web regression verifies 503 then retry uses the identical idempotency key and body. Full automated suite passes. Deferred upload 5xx, session switch/unmount and relevant-grant-loss races are not all separately exercised; browser/device evidence is NOT RUN under AGENTS.md. |

No schema, route or grant changed in this correction pass. Prior distributor scope remains independently GREEN as separately recorded; these new changes await independent review. Operational gates remain OPEN; no synthetic evidence is operational acceptance.

## ARCH-BASELINE-01 — verification source review (2026-12-09)

[Testing standard](TESTING_AND_ARCHITECTURE_STANDARD.md) consolidates current local test policy and xcross-inspired independent checker, workflow and golden-contract tests. [Inventory](TEST_VERIFICATION_SOURCE_INVENTORY.md) is a tracked-tree snapshot, not executed evidence. Current source lacks a dedicated cross-app architecture/meta-test baseline; [implementation brief](ARCH_BASELINE_01_IMPLEMENTATION.md) requires actual checks, rule reconciliation and negative fixtures. OPEN, no independent runtime verification. Existing PO correction findings remain applicable.

## ARCH-BASELINE-01 — implementation and local acceptance handoff (2026-12-09)

The owner-authorized implementation adds executable architecture checks for Laravel, both React applications and Flutter; checker and runner self-tests; shared API error-envelope goldens; a local scoped verification runner; and a rule-to-test matrix covering all 112 current instruction sources. Exact commands and results are in [TEST_EVIDENCE](TEST_EVIDENCE.md#arch-baseline-01-implementation-2026-12-09). Local status: **READY_FOR_REVIEW**; no independent acceptance is claimed.

| Finding / residual | Local disposition | Evidence / limit |
| --- | --- | --- |
| ARCH-G01..06 — app/checker/workflow/contract baseline | Implemented and locally executed. | See machine-readable `.architecture-runs/latest.json` from the final all-scope run and source matrix. Full Laravel suite has environment-dependent skips; no MySQL business suite or browser was run. |
| INS-AUDIT — rule/skill/workflow consistency | Current 112-source inventory mapped; stale generic Flutter guidance qualified for this app. | Matrix source drift test passed. This maps each instruction file and static/runtime/manual responsibility; it does not mean every sentence is mechanically enforced. |
| MOB-LEGACY-01 — intro language widget owns Cubit interaction/builders | **OPEN legacy deviation.** | `customer-mobile/lib/src/features/intro/presentation/widgets/language_bottom_sheet.dart`; existing View/Section/Widget rule; not refactored in this cross-cutting baseline. |
| MOB-LEGACY-02 — auth View contains state listener/builder | **OPEN legacy deviation.** | `customer-mobile/lib/src/features/auth/presentation/views/firebase_customer_auth_view.dart`; existing View/Section/Widget rule; no broad screen rewrite authorized. |
| MOB-LEGACY-03 — identity-settings View contains state builders | **OPEN legacy deviation.** | `customer-mobile/lib/src/features/auth/presentation/views/firebase_customer_identity_settings_view.dart`; same scope limit. |
| WEB-FORMAT-01 — full-app Prettier checks | **FAIL on existing unrelated files; changed files PASS.** | Admin Purchasing PO files and older Customer Web files listed in TEST_EVIDENCE. Do not interpret as an architecture checker failure. |

Root `AGENTS.md` prohibits browser test journeys. Flutter formatting is prohibited by the scoped mobile rule; no formatter was run for Flutter. No CI/workflow dispatch, deployment, provider access, MySQL business migration, unrelated app build or operational verification occurred. Existing PO review and all business/operational gates remain unchanged.

### ARCH-BASELINE-01 / F07 PO finite corrective acceptance — current disposition (2026-12-09)

Review baseline: `60e3085c3245cc0ba705f508d674ec7d60816184`. The current corrective pass is **CHANGES_REQUIRED**. It does not supersede prior PO or architecture acceptance records except where this table identifies a new local source correction. No independent execution was performed.

| Finding | Current local disposition | Evidence and remaining requirement |
|---|---|---|
| ARCH-R01 | Checker now discovers conventionally named feature controllers and distinguishes simple single-record updates from multi-write/lock commands. Feature-local positive/negative fixtures were added. | Production scan remains red with nine `ARCH-BE-005` methods in Identity/Purchasing, including `PurchaseOrderController::submit`; the PO orchestration extraction is NOT DONE. Do not suppress these with a broad path exemption. |
| ARCH-R02 | TypeScript checker resolves direct/aliased global fetch, bracket access, Axios re-export and shared-helper bypasses outside the approved API client boundary; source discovery rejects tsconfig omissions. | Checker suite 8/8 and Admin/Customer full suites pass. Dynamic runtime construction beyond static symbol/declaration evidence remains manual. |
| ARCH-R03 | Flutter checker scans all `lib/`, resolves relative conditional import/export targets, blocks feature direct transport use and retains current core/GetIt/Firebase conventions. Main entrypoint's internal import was normalized. | Full source scan/test fails on eight existing dependency cycles in core/router/locator/common-widget/extensions. The complete full-lib architecture gate remains open; these cycles are not ignored. |
| ARCH-R04/R05 | YAML duplicate-key parsing, job/scope command placement, failure masking checks, stale-report replacement, SHA+diff fingerprint, executed-v-blocked counts, strict summaries and timeout handling were added. | Corrected Python runner/source-matrix suite: 21 tests passed. Root all-scope runner is still executing/under review in this record and must not be inferred PASS; see TEST_EVIDENCE for its final result. |
| ARCH-R06 | Stable source inventory and existing rule IDs preserved; only the architecture summary rows in the matrix were updated. | No mass regeneration of the 3,680 traceability rows. |
| ARCH-R07 | Current Admin Web 108 and Customer Web 32 tests pass, including new checker fixtures. | Existing app formatting/build evidence is carried forward only; no new builds or browser tests were run. |
| PO-R08 | Approve/commit now validate empty query before replay, lock the I receipt before current authorization and return only an exact authorized completed result. Preflight failures recheck for a concurrently completed exact receipt. | Source correction plus pure unit suites only. MySQL concurrency/replay-after-state-change assertions NOT RUN in this environment. |
| PO-R09 | Preflight and in-transaction fingerprint checks now request F07-002 for distributor terms, F07-007 for quote terms/quality and F07-011 for PO proof, with their existing source permissions/MFA. | Four-case mapping unit test passes. Actual HTTP denial/revocation and delayed post-file-I/O authorization tests NOT RUN. |
| PO residual matrix | No schema, route, permission or business policy changed. | Receipt-completion rollback, approve-vs-reject/competing commit independent processes, complete Admin approve/reject/commit MSW journey, populated migration fingerprints and verified MySQL profile are NOT RUN. The task remains CHANGES_REQUIRED. |

Keep DEP-004/014/017/033 and all operational gates OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. No F07-005, F06, F07-018/019 or Stage 2 work is authorized here.

### ARCH-BASELINE-01 focused review corrections — superseding disposition

The implementation and earlier status table above predate the focused corrections at reviewed baseline `734c3d8bbe5f6e5cf93ee2dc4dcf9f58e2c687b1`; the old MOB-LEGACY-01..03 and WEB-FORMAT-01 rows are historical and are superseded only as follows. This is an author disposition, not independent acceptance.

| Finding | Current local disposition | Evidence / limitation |
| --- | --- | --- |
| ARCH-R01 | RESOLVED locally: Laravel AST/name resolution checks namespaces, aliases, FQCN references, layer edges and nontrivial controller/service responsibility. | Seven architecture tests/14 assertions; valid and adversarial fixtures. |
| ARCH-R02 | RESOLVED locally: TypeScript program checks transport bypasses, alias/re-export/import resolution and source completeness. | Six checker tests in each web app, plus actual golden tests and both full suites. |
| ARCH-R03 | RESOLVED locally: Flutter checker enforces View–Section–Widget, Cubit/repository/data-source/ApiConsumer/router BlocProvider/GetIt conventions; three recorded legacy compositions moved into Sections. | 64 Flutter tests and analyzer pass; no formatter/APK/build. No Flutter architecture redesign. |
| ARCH-R04 | RESOLVED locally: structural YAML workflow validation covers all workflow files and rejects disabled/bypassed/no-op/swallowed/automatic execution. | Positive/adversarial workflow fixtures pass; no workflow was dispatched or enabled. |
| ARCH-R05 | RESOLVED locally: runner rejects missing tools/suites/zero tests/stale reports/source mutation and records real exit/counts. | Fifteen meta tests and final 13/13 all-scope report. |
| ARCH-R06 | RESOLVED locally: stable rule-level IDs and executable/manual/runtime dispositions replace file-only inventory. | 112 source files and 3,680 rows; generated drift and uniqueness tests pass. |
| ARCH-R07 | RESOLVED locally: serial complete Customer Web suite succeeds and all full-app web formatting violations were corrected. | Customer Web 32 tests/7 files; Admin Web 108 tests/10 files; lint/typecheck/build/format pass in both. Existing build advisory warnings remain. |
| PO replay/upgrade evidence | PO source correction and local synthetic evidence are recorded separately from ARCH findings. | Focused MySQL suite 18/653, approve/commit concurrent replay 1/72, full Laravel 113 pass/1 Firebase skip/2,807 assertions; populated migration rollback/reapply preserved baseline row fingerprints. Remaining full PO concurrency/fault matrix is not claimed. |

Root `AGENTS.md` prohibits browser journeys; none were run. No CI, independent test execution or operational gate closure is claimed. Seven inherited F01 semantic warnings remain unchanged. PO and all business gates retain their existing statuses.

### ARCH-BASELINE-01 / F07 PO final focused corrections (2026-12-10)

Reviewed source baseline: `60e3085c3245cc0ba705f508d674ec7d60816184`. This local disposition supersedes only the immediately preceding `CHANGES_REQUIRED` correction table; it does not self-accept or close findings. Overall remains **CHANGES_REQUIRED**.

| Finding | Local disposition | Remaining evidence / risk |
|---|---|---|
| ARCH-R01 | Checker discovers conventional feature controllers and tests simple versus nontrivial handlers; PO submit orchestration now delegates to `PurchaseOrderSubmissionService`, and immutable revision construction is owned by `PurchaseOrderRevisionService`. | Eight legacy `ARCH-BE-005` handlers remain: `AdminIdentityController::{enrollment,recover,verify}`, `CustomerIdentityController::{register,synchronizeIdentity}`, `DistributorController::store`, `DistributorQuoteController::store`, and `ProcurementEvidenceController::stage`. They predate this narrow correction and are not broadly exempted; new/worsened findings fail the fixed-baseline assertion. Re-review these command paths before related feature reuse; broad Identity/Purchasing refactors remain outside this finite task. |
| ARCH-R02 | Static TS program resolves aliases/re-exports/dynamic literal import acquisition and rejects bypasses outside the approved API client; incomplete source discovery fails. | Checker/meta fixtures and both current web suites pass; arbitrary runtime-built transport remains a manual review boundary. |
| ARCH-R03 | Flutter test checker covers full `lib/`, relative/conditional graph edges and transport boundary. | Nine current `ARCH-MOB-004` cycles remain reported as legacy source findings; checker/test pass does not mean the graph is clean. |
| ARCH-R04/R05 | Structural workflow and hardened runner source corrections pass their positive/adversarial tests. | Stable final all-scope run: 13/13, zero blocked, no source change during run. No workflow dispatch. |
| ARCH-R06 | Stable IDs and existing inventory retained; only affected traceability row summaries changed. | No inventory-wide regeneration. |
| ARCH-R07 | Current Admin Web 108/108 and Customer Web 32/32 suites pass; Flutter 65/65 passes. | Dart targeted analysis clean. Web format/build/lint/typecheck evidence is carried forward because React app sources were unchanged by this corrective pass. No browser. |
| PO-R08 | Approve/commit replay source path validates query/input and exact hash, locks a completed receipt before current authorization and retries lookup after a state-sensitive preflight failure. | MySQL replay-after-state-change and deterministic completion-between-probe/preflight race are NOT RUN. No receipt-completion rollback or independent-process PO conflict test ran. |
| PO-R09 | Type-to-parent read mapping remains explicit; after file preflight, exact source/F14/parent grants are rechecked before business-root locks. Legacy distributor/quote reads stay uploader/session-bound; PO proof follows its separately authorized path. | Four pure unit tests / 13 assertions plus syntax/style only. HTTP/MFA/revocation/lock-rank and delayed file-read authorization tests are NOT RUN without a verified isolated MySQL profile. |

The ARCH-R01 boundary follows the current [backend architecture standard](TESTING_AND_ARCHITECTURE_STANDARD.md): approved simple descriptive CRUD may remain direct, while nontrivial command transactions delegate to cohesive services; no mass refactor by file length. The eight remaining paths are existing accepted feature surfaces intentionally outside this narrow correction. They remain visible and are not a broad Purchasing exception; rerun the checker before reusing these command paths in an adjacent feature and route any refactor through that feature's scoped review.

No schema, route, grant, seed, operation, policy or PO UI changed. PO and architecture evidence are separate. The accepted PO migration evidence is carried forward, not repeated because schema is unchanged. DEP-004/014/017/033 and every operational gate remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. No independent execution/acceptance or F07 DONE is claimed.


## ARCH-BASELINE-01 / F07 PO bounded evidence closure — 2026-12-10

Reviewed baseline `4e8ecb91fd2ac338ecebaaad2c8077e3c490ac33` remains **CHANGES_REQUIRED** pending independent review. This execution does not claim independent test execution or acceptance.

- **ARCH-R01 regression baseline:** corrected to an upper-bound comparison over normalized rule/path/symbol and transaction/lock/write evidence; new or worsened handlers fail, reduced/removed findings pass. Explicit AST assertion requires PO approve/reject/commit effects to delegate to `PurchaseOrderWorkflowService`. Eight nontrivial PHP handler findings remain OPEN under BE-D02/D04: `AdminIdentityController::enrollment`, `recover`, `verify`; `CustomerIdentityController::register`, `synchronizeIdentity`; `DistributorController::store`; `DistributorQuoteController::store`; `ProcurementEvidenceController::stage`. They are finite legacy debt, not approved exceptions; affected reuse milestone is the next change to each command path; remediation owner is project maintainers under architecture review.
- **Flutter cycle baseline:** exact normalized directed edge/SCC signatures are stored in `customer-mobile/test/architecture/legacy_cycle_baseline.json`, tied to source commit `4e8ecb...`. Historical DFS emitted nine cycle diagnostics; the exact SCC algorithm represents these as one existing SCC with 108 internal edges. This remains OPEN debt under `MOB-LEGACY-CYCLE-01`, not a clean scan or blanket exemption. Source authority is the Flutter dependency-layer rule and `.agents/rules/global/10-architecture-regression.md`; affected reuse milestone is the next change crossing a recorded cyclic edge; maintainers own scoped remediation.
- **PO-R08:** approval/commit receipt-completion fault injection rolls back, same-key completion succeeds, and exact completed commit replay returns the original safe representation. The deterministic receipt completion race between first lookup and state-sensitive preflight, authorization revocation/MFA/session replay matrix, approve-versus-reject conflict and distinct commit-intent conflict remain NOT CONFIRMED.
- **PO-R09:** source retains type-specific parent-read and fresh post-I/O authorization guards. The real MySQL HTTP suite covers prior owner/maker and typed access cases, but revocation during file read/preflight and all exact legacy uploader-session/expiry boundaries were not newly demonstrated in this pass.
- **Admin PO journey:** the new RTL/MSW case covers two-line edit, submit, reject-to-draft, resubmit and approve with reason, ETags and unique keys. Commit upload/commit UI, scope/grant loss during deferred responses, and uncertain replay across approval/commit are not covered by this new journey.

Local results are separated in [TEST_EVIDENCE](TEST_EVIDENCE.md#arch-baseline-01-and-f07-po-bounded-evidence-closure-2026-12-10). Operational dependencies and gates remain OPEN; no F07 DONE, CI or browser evidence is inferred.

## ARCH-BASELINE-01 / F07 PO final bounded runtime acceptance — 2026-12-10

This section supersedes the immediately preceding bounded-evidence status for the four finite runtime cases only. Independent source review accepts ARCH-BASELINE-01 for bounded non-regression verification; that is not full conformance or owner acceptance. The PO source scope is submitted **READY_FOR_REVIEW**, not self-accepted.

| Finding | Local disposition and evidence |
|---|---|
| PO-FINAL-01 — completion after empty receipt probe | PASS. `test_distinct_staff_maker_owner_approval_and_factual_commitment` uses a test-only after-probe transaction barrier and two independent MySQL worker processes. Approve and commit each complete between the initial probe and the first request's state-dependent preflight; the fallback returns the same authorized safe result. The test asserts single effects, receipt/audit/proof counts and fresh authorization denial before receipt disclosure. |
| PO-FINAL-02 — mutually exclusive commands | PASS. `test_independent_approve_and_reject_can_transition_one_submitted_revision_once` and `test_independent_distinct_commit_intents_commit_once_and_keep_losing_proof_staged` race independent intents over real MySQL connections. One decision and one commitment win; final status/version/history, audit/receipt and staged losing proof are asserted. |
| PO-FINAL-03 — type-specific read scope and delayed revocation | PASS for tested synthetic scope. `test_typed_po_proof_rechecks_read_scope_after_private_io_and_allows_current_historical_reader` reads actual isolated private bytes and revokes through another connection before post-I/O checks. F14-036, exact parent-read/source PERM, session and MFA loss deny without bytes or success audit; PO-only current authorized historical read remains separate. Existing legacy quote tests cover uploader/session renewal/expiry. |
| PO-FINAL-04 — Admin commitment and scope fencing | PASS in DOM/MSW. `PurchaseOrderPanel.test.tsx` covers the multi-line decision journey; uncertain approval and commitment 503 retries with the original key/body/ETag; commit upload is not repeated; deferred commit response and deferred evidence download after scope/principal loss do not surface stale private data, feedback or downloads. No browser journey was run. |

Complete current local suites: full isolated-MySQL Laravel 124 passed / one Firebase emulator skip / 3,012 assertions; Admin Web 10 files / 114 tests; Laravel architecture 11 tests / 32 assertions. Admin lint, typecheck, format and build passed; changed PHP Pint and syntax passed. An initial full Laravel invocation without `CATALOG_PRIVATE_ROOT` failed in unrelated catalog fixtures (503 and invalid path); the corrected run used a unique external task-owned root and passed. No schema changed; migration/preservation proof is carried forward. The exact tool commands and environment are in [TEST_EVIDENCE](TEST_EVIDENCE.md#f07-stage-1-po-final-bounded-runtime-acceptance-2026-12-10).

The eight exact PHP legacy handler findings and the one Flutter SCC with 108 internal directed edges remain OPEN and non-regression bounded, not accepted exceptions. Ambiguous process-crash/database-commit recovery, production proxy logging, production scanner/storage, browser/device evidence, independent test execution and CI remain NOT RUN. DEP-004/014/017/033 and all operational gates remain OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. No PO operation outside the bounded approved v2 slice, no F07 DONE and no Stage 2 work is claimed.
## Owner acceptance and F06 Stage 2 prerequisite design — 2026-12-10

Owner acceptance is recorded verbatim for bounded synthetic F07 Stage 1 and ARCH-BASELINE-01 at reviewed SHA `48370e80dc516cd762ecc1f80456b9cae7142987`: [decision record](../governance/approvals/OWNER_DECISIONS_2026-12-10_F07_PO_ARCH_ACCEPTANCE.md). Acceptance covers progression only; F07-005 is absent/default-deny, eight exact PHP architecture findings and the Flutter SCC with 108 internal directed edges remain OPEN debt, and no full architecture/operational acceptance is inferred.

Independent review of `9f89e2ad524284e51cc3cecfed60b29a3cbea1c1` returned YELLOW / DESIGN CHANGES_REQUIRED for F06-DES-R01..R06. The corrected [F06 Stage 2 prerequisite package](F06_STAGE_02_PREREQUISITES_PROPOSED.md) addresses them and is submitted `READY_FOR_REVIEW / PROPOSED`; this records no self-acceptance. The six exact deltas are D-F06-PO-READ-01, D-F06-GRANT-01, D-F06-EVIDENCE-01, D-F06-LOCK-01, D-F06-HOLD-01 and D-F06-QC-XOR-01. F06-003 remains default-deny; F06-009/unblock remains denied unless separately accepted with policy. Proposed F06-API-023 avoids both active registry IDs and unapproved integrated-design proposals F06-API-021/022; it is unregistered. No Stage 2 code, schema, route, grant, seed or OpenAPI activation was made. Stage 1 and ARCH-BASELINE-01 acceptance remain unchanged under the owner decision at `48370e80dc516cd762ecc1f80456b9cae7142987`.

Open gates/dependencies: DEP-003/004/012/014/017/033 and all operational gates; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED. No F07 DONE.


## F06 Stage 2 finite design closure — 2026-12-10

The latest owner-supplied correction prompt reviews baseline `1024c5546b1ea001ad9d4c415be0ecb012db358e` and requires design-only closure. R01–R06 findings are **locally addressed in the proposed package**, not independently accepted. The corrections reconcile BR-026 systemic consignment hold with quantity-level QC and flag-only F06-008; specify append-only QC allocation, safe detail IDs and hold version invalidation; restore canonical S02 Receipt and actual F14 type/permission semantics; and retain default-deny policy boundaries. One evidence DDL implementation detail—the composite hold target discriminator must be valid enforced MySQL FK/constraint syntax—remains a concrete schema review gate before any implementation. Stage 2 is READY_FOR_REVIEW / PROPOSED; no owner decision or runtime authority is inferred. F06-003, F06-009, live release, reinspection, F06-021/022 count proposals and all other gated behavior remain denied.

## F06 Stage 2 bounded implementation submission — 2026-12-10

The later owner decision [authorizes bounded synthetic implementation](../governance/approvals/OWNER_DECISIONS_2026-12-10_F06_STAGE_2.md) against reviewed design commit `92d574a028b6426449d8c966d245e5b0e841b68d`. The six mandatory corrections are implemented and the six controlled delta IDs remain preserved. Local implementation and verification are submitted READY_FOR_REVIEW; no independent implementation acceptance is claimed. The former review checkpoint above remains historical and is superseded only by this explicit owner authorization. Evidence is in [TEST_EVIDENCE](TEST_EVIDENCE.md#f06-stage-2-bounded-synthetic-implementation-2026-12-10). Exclusions and operational gates remain unchanged.

## F06 Stage 2 focused implementation corrections — 2026-12-10

Review baseline `67c3f58219f1fb0f51cd735e513b686081afcfbe` was dispositioned YELLOW / CHANGES_REQUIRED after bounded source review; reviewer did not independently repeat local commands. The owner-directed R01–R08 correction scope is recorded in [the Stage 2 package amendment](F06_STAGE_02_PREREQUISITES_PROPOSED.md#focused-implementation-correction-disposition--2026-12-10). R01–R05 and R07–R08 receive code/test corrections; affected local verification is recorded in [TEST_EVIDENCE](TEST_EVIDENCE.md#f06-stage-2-bounded-synthetic-implementation-2026-12-10), separately from independent execution, CI and acceptance.

**R06 / remaining owner disposition:** no authorized distinct F06-008 source branch exists. Every eligible QC block on a lot already creates the unique active `(lot_id, source_qc_record_id)` systemic hold. F06-008 therefore returns `POLICY_NOT_APPROVED` before durable effect; F06-009 is absent. The precise decision is whether to approve a genuinely distinct protective source with defined source/result eligibility and rejection semantics, or defer/remove the success path. Recommendation: defer until source semantics are explicitly approved. This correction does not reopen design or broaden the original owner authorization, and no F06 DONE or operational gate closure is claimed.

### Final owner disposition update — 2026-12-11

The formerly open R06 question is resolved by [OWNER_DECISIONS_2026-12-11_F06_FINAL_CLOSURE](../governance/approvals/OWNER_DECISIONS_2026-12-11_F06_FINAL_CLOSURE.md): F06-008 success is DEFERRED until a distinct protective source and eligibility policy are approved. Its identifier and no-effect `409 POLICY_NOT_APPROVED` behavior remain; F06-007 systemic consignment protection remains required. The R06 paragraph above is historical as of the earlier review and no longer requests owner disposition. Final finite runtime closure evidence is in [TEST_EVIDENCE](TEST_EVIDENCE.md#f06-stage-2-bounded-synthetic-implementation--2026-12-10).

**Final local closure state:** READY_FOR_REVIEW after the full Laravel and Admin Web suites, focused F06/F14 races/authorization, five ReceivingPanel cases, architecture and contract checks. Independent implementation review and independent test execution remain pending. Residual test boundary: the Admin typed upload retry test stubs the upload method; actual multipart transport and the complete late upload/mutation principal/session matrix are not claimed. No full F06 acceptance, DONE, operational gate closure or Stage 3 authority follows.

## F06 Stage 2 acceptance and Stage 3 prerequisite design — 2026-12-11

The owner subsequently accepted bounded synthetic Stage 2 at `8ed8c99d6a4d21685b6ac8943198dcb59082b1ed` within the documented residuals. **Bounded independent source review: GREEN** for the exact replay, competing QC/evidence reauthorization, and Admin source behavior enumerated in [the Stage 3 proposal](F06_STAGE_03_PREREQUISITES_PROPOSED.md#1-authority-review-and-boundary). This supersedes the prior pending source-review disposition only for that bounded Stage 2 scope; it does not convert agent-reported local runs into independent execution.

Residual acceptance evidence remains open: real multipart upload, real multi-line receiving transport, and delayed upload/mutation after grant/session/principal changes. Carry these into affected F06 reuse and integrated acceptance before any operational claim. DEP-014, exact maker/checker grant decisions, F06-003 read scope and operational gates remain open. F06-008 is still deferred; no Stage 3 implementation authority follows. The new Stage 3 prerequisites are READY_FOR_REVIEW / PROPOSED, not approved.

## WEB-00 controlled update - 2026-12-17

[UX-001 through UX-027](web-ui-rebuild/UX_FINDINGS.md) open for review. Checkout draft and receiving intent block affected workflows only. Preserve five admin failures and escalate F06-API-018 separately.

## WEB-00 independent review · 2026-12-17

UX-001 and UX-002 remain scoped blockers. Manual lot block stays disabled. UX-021 is a path discrepancy with an explicit Laravel operation ID. UX-016–018 reproduced. Draft ownership remains open. [Review of 3b100cc705da43da655401edb6d9dc9ff4cecc67](web-ui-rebuild/TEST_AND_ACCEPTANCE.md#independent-review-on-17-december-2026).

## WEB-01 · 17 December 2026

Owner authorized [WEB-01 sizing audit and two static references](web-ui-rebuild/WEB_01_AUDIT.md) on local main after fa45ed4. Token comparison found 17 missing admin names. SVG structure and rectangle checks passed. Existing regression failures remain open. Visual decision and WEB-02 authorization pending.

## WEB-01 reference completion · 17 December 2026

[Revision 2](web-ui-rebuild/WEB_01_REFERENCES.md) extends 255ce0539f85806c817315fbb9aedacf4cfc5eb0 with 48 static views. Structural, fallback width and sampled contrast checks passed. Review the phone order layout exception and both palettes. Owner approval, runtime validation and previous failure dispositions remain open.

## WEB-02 through WEB-22 · 17 December 2026

All web rebuild phases authorized without further owner pauses. [Delivery and open gates](web-ui-rebuild/WEB_DELIVERY.md) cover ef8b107c3a78dbbab53fb2efb92e7d4a233920c1 through dcec0516f2da41d695c0fb725940d56a5e31a19d. Customer 220 and admin 547 tests passed with three workers. Builds, lint, React architecture and meta checks passed. Partial delivery with UX-001, UX-002, UX-021, visual and independent evidence outstanding. No remote action.
