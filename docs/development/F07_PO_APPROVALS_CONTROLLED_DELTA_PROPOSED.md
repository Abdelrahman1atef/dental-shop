# F07 Stage 1 — Purchase Orders & Approvals Controlled Delta

**Status:** PROPOSED — controlled acceptance required before dependent schema, routes, grants, or UI.

**Reviewed baseline:** `68e4d99bc79e182c74b4116c3e33eb3a6c0569e4` (`main`, 2026-12-09).

**Authority:** DR-F07-F06-001/002 allows bounded synthetic Stage 1 after affected prerequisites are accepted. DR-F07-PROC-001 accepts distributor/evidence/quotation deltas only and explicitly excludes PO operations. Independent source review at this baseline is GREEN for bounded synthetic distributor, procurement-evidence, and quote source scope. It is not independent test execution, full feature DONE, operational acceptance, or owner approval of this package.

This is one focused proposed contract/schema/grant package for F07-API-010..017. It supersedes older PO candidate wording in [F07_STAGE_01_PREREQUISITES_PROPOSED.md](F07_STAGE_01_PREREQUISITES_PROPOSED.md) only where more precise; accepted D-F14-PROC-01/02 and D-F07-03 remain unchanged. No API registry/OpenAPI path, migration, runtime route, grant seed, or frontend capability is added here.

## 1. Scope and source reconciliation

Sources: effective S01 v1.2 (original S01 §4 plus S02 §§2/4/5 and R14, S03 §§7.1/7.2/11 and Appendix A, S05 §3); S02 PO DTOs, PERM-06/07 and AP-01; F07 FR-ADM-SS01/02/03, FR-PUR-001, BR-001/024/027/028, WF-04, TC-FR-ADM-SS01 and TC-FR-PUR-001; dependencies DEP-004/014/017/033.

The current migration registry has distributors, quotes, procurement staging, document evidence, SKUs, identity and idempotency roots, but **no** `approvals`, `purchase_orders`, `purchase_order_lines`, or revision table. `backend/app` and `backend/routes` have no PO or approval runtime service/routes. F14-API-016/017 exist only as source contracts. Thus older prerequisite wording that called `approvals` “existing” is not a runtime fact. A future PO schema must create the canonical shared S01 `approvals` table before `purchase_orders`, not an alternate approval model.

Accepted staging currently allows only `distributor_terms`, `quote_terms`, and `quote_quality`. Reuse the accepted private storage boundary: PDF/JPEG/PNG, 10 MiB total and 5 MiB images, magic/MIME/decode/size checks, SHA-256, scan-before-use and fail-closed scanner. No expiry deletion, production retention value, scanner/storage assurance or proxy behavior is inferred; DEP-017 stays open.

## 2. Proposed deltas (all unaccepted)

| Delta | Exact proposal | Rationale and fail-closed alternative |
|---|---|---|
| D-F07-01 | Add immutable `purchase_order_revisions` containing exact submitted UTF-8 canonical bytes and SHA-256, unique by `(purchase_order_id,revision_no)`. Approval `subject_version` is revision number; `purchase_orders.version` remains aggregate ETag version. | A mutable PO/lines cannot reconstruct rejected/resubmitted content. Do not overload ETag, mutable JSON or audit metadata. Without it F07-014/015/016 stay absent. |
| D-F07-02 | Add nullable `purchase_orders.commitment_evidence_id` FK to `document_evidence`, status-dependent checks, and a scoped nullable `commitment_evidence_id` addition to PO response. F07-017 binds staged proof and supplied factual time atomically. | Canonical S01 has no place for S02 F07-017 proof. No audit-only pointer, general attachment route or external call. Without this field/DTO F07-017 stays absent. |
| D-F07-05 | Create canonical S01 `approvals` and include nullable `evidence_id BIGINT UNSIGNED` FK to `document_evidence`. Store optional PO DecisionInput proof only as typed `po_owner_decision`. Add nullable `evidence_id` to F14-API-017 detail only; preserve F14-016 list and all other F14 projections. | S02 DecisionInput allows optional evidence; if present it must persist and remain historically discoverable. All non-PO approvals retain null semantics. If shared paths cannot be proven compatible, keep non-null PO decision evidence and dependent binding unavailable. |
| D-F14-PO | Extend accepted F14-034/035/036 allowlist with `po_line_source`, `po_owner_decision`, `po_commitment`, using existing operation IDs/lifecycle and exact destination fields below. | Needed for typed PO source, optional decision and commitment proof. No new route, generic attachment model, catalog grant reuse, cleanup worker or expiry deletion. |
| DTO/grant overlay | Add only PO `commitment_evidence_id` and F14-017 `evidence_id` nullable fields; require the source PERM plus exact capability/current applicable F-MFA. | No silent DTO expansion, role assignment, owner wildcard or generic Finance role. Canonical S02 request shapes and I/V/L/G flags remain. |

These changes are technical proposals, not business-policy decisions or accepted deltas.

## 3. Physical schema and migration proposal

All IDs are internal `BIGINT UNSIGNED`; times UTC `DATETIME(6)`; money strings at API and exact MySQL `DECIMAL(18,6)`; InnoDB; FKs `ON DELETE RESTRICT`; no hard delete. Hash fields use ASCII binary collation. PK/FK-supporting indexes, named unique/index keys and checks are required.

| Canonical entity | Fields and constraints |
|---|---|
| `approvals` (currently absent) | S01: `id BIGINT UNSIGNED PK AI`, `created_at DATETIME(6) NOT NULL`, `subject_type VARCHAR(40) NOT NULL`, `subject_id BIGINT UNSIGNED NOT NULL`, `subject_version INT UNSIGNED NOT NULL`, `subject_hash CHAR(64) ascii_bin NOT NULL`, `decision VARCHAR(40) NOT NULL`, `approver_id BIGINT UNSIGNED NOT NULL`, `requested_by BIGINT UNSIGNED NULL`, `reason VARCHAR(500) NULL`, `decided_at DATETIME(6) NOT NULL`, `operation_key VARCHAR(120) NOT NULL`; D-F07-05 nullable `evidence_id BIGINT UNSIGNED`. Admin/evidence RESTRICT FKs; `U(operation_key)`; `I(subject_type,subject_id,subject_version)`; CHECK decision approved/rejected and subject_version≥1. Polymorphic subject ID has no generic FK. Append-only. |
| `purchase_orders` | S01: `id BIGINT UNSIGNED PK AI`, created/updated UTC DATETIME(6), `po_number VARCHAR(50) NOT NULL`, `distributor_id BIGINT UNSIGNED NOT NULL`, `status VARCHAR(40) NOT NULL`, `owner_approval_id BIGINT UNSIGNED NULL`, `committed_at DATETIME(6) NULL`, `created_by BIGINT UNSIGNED NOT NULL`, `currency CHAR(3) NOT NULL DEFAULT 'EGP'`, `version INT UNSIGNED NOT NULL DEFAULT 1`; D-F07-02 nullable `commitment_evidence_id BIGINT UNSIGNED`. Distributor/approval/admin/evidence RESTRICT FKs; `U(po_number)`, `I(distributor_id,status)`; CHECK exact source status enum `draft,submitted,approved,committed,partially_received,received,cancelled`, currency EGP, version≥1. Approved and later states require owner approval; committed/partially_received/received require both time and evidence; other states require both commitment fields null. Application verifies the approval subject/revision/hash. No cancel operation. |
| `purchase_order_lines` | S01 + S02-R14: `id BIGINT UNSIGNED PK AI`, created/updated DATETIME(6), `purchase_order_id BIGINT UNSIGNED NOT NULL`, `sku_id BIGINT UNSIGNED NOT NULL`, `ordered_qty INT UNSIGNED NOT NULL`, `unit_cost DECIMAL(18,6) NOT NULL`, nullable `distributor_quote_id BIGINT UNSIGNED`, nullable `source_document_id BIGINT UNSIGNED`. PO/SKU/quote/evidence RESTRICT FKs; `U(purchase_order_id,sku_id)`; CHECK qty>0 and cost≥0. At submit each line needs quote or typed source proof. |
| `purchase_order_revisions` | D-F07-01: `id BIGINT UNSIGNED PK AI`, `created_at DATETIME(6) NOT NULL`, `purchase_order_id BIGINT UNSIGNED NOT NULL`, `revision_no INT UNSIGNED NOT NULL`, `canonical_content LONGTEXT utf8mb4_bin NOT NULL`, `content_hash CHAR(64) ascii_bin NOT NULL`. PO RESTRICT FK; `U(purchase_order_id,revision_no)`, `I(purchase_order_id,content_hash)`, CHECK revision_no≥1 and JSON_VALID. Insert-only per successful submit. |
| `procurement_evidence_staging.document_type` | Existing CHECK becomes exactly the three accepted types plus the three proposed PO types. Preserve all existing data/columns/lifecycle. Discover/verify the current CHECK in `information_schema`; do not assume an autogenerated name. |

**Migration order:** widen staging CHECK; create canonical approvals after admin/evidence roots; create purchase_orders after distributor/approvals; create purchase_order_lines after PO/SKU/quote/evidence; create revisions after PO. Approvals subject is a typed scalar, so no circular mandatory FK. No `received_qty` physical column: S02 projection is 0 before receipts and derived from accepted receipt-line facts in later receiving work. Current baseline has no legacy PO rows; if a target unexpectedly has any PO/approval tables, abort on schema fingerprint mismatch, never replace them.

**Upgrade/rollback:** clean install and populated identity/F02/distributor/quote upgrade preserve users, roles, documents, sessions, quotes and current staging rows; verify exact MySQL FKs/checks/indexes. No grant seeds. Rollback of new staging types refuses if any staged row uses them; PO migration refuses if PO/revision/line rows exist; shared approvals rollback refuses if any approval row exists. Never destructive rollback of populated history; use reviewed forward repair. DDL partial failure needs explicit MySQL rehearsal. No migration has run for this proposal.

## 4. Immutable submission revision and exact hash vector

`purchase_orders.version` is the strong aggregate ETag and increments on every state change. `revision_no` increments only on successful submit. Approval fields bind `subject_type='purchase_order'`, PO ID, `subject_version=revision_no`, and `subject_hash=content_hash`. Reject preserves the immutable revision and appends a rejected approval; resubmit creates the next revision.

Proposed canonical bytes: fixed property order below; compact RFC 8259 JSON; UTF-8 without BOM; unescaped Unicode and `/`; only required JSON escapes; no whitespace. Preserve valid stored UTF-8 exactly without Unicode normalization. IDs are decimal strings, quantities JSON integers, costs fixed six-place strings. Sort lines by numeric internal SKU ID using length+lexicographic decimal-string comparison (never native integer casts). Snapshot includes server PO number, distributor, EGP, line quote/source IDs, quote facts and applicable immutable evidence hashes; excludes actor/session, timestamps, status, ETag version and totals. Reject float/exponent cost, malformed UTF-8, duplicate SKU, invalid cost scale and unpaired nullable evidence ID/hash.

Test fixture source bytes are exactly `quote terms synthetic fixture v1` and `po source synthetic fixture v1`; their hashes below are SHA-256 of those UTF-8 bytes. Example internal IDs are decimal strings; SKU 7 sorts before 20. This is a test vector, not actual supplier data:

```text
{"schema":"F07-PO-REVISION-1","purchase_order_id":"42","revision_no":1,"po_number":"PO-2026-000042","distributor_id":"19","currency":"EGP","items":[{"sku_id":"7","ordered_qty":2,"unit_cost":"12.340000","distributor_quote_id":"9001","source_document_id":null,"source_document_sha256":null,"quote_source":{"quote_date":"2026-12-01","unit_cost":"12.340000","pack_basis":"box of 2","terms_document_id":"501","terms_sha256":"47919d5c6e1214e58ddf82ef49b01e9b18774a6dfbc599e8124fe08d04731491","quality_document_id":null,"quality_sha256":null}},{"sku_id":"20","ordered_qty":1,"unit_cost":"8.000000","distributor_quote_id":null,"source_document_id":"7001","source_document_sha256":"1b69f94a6aef64cd9dbc83d5dcbf7dbda9d8f2ce1b6db244cc2306bc496ae0cc","quote_source":null}]}
```

Expected SHA-256 over those exact bytes, no newline: `5baf4f32c0f9448f71178dd9ddd05ab6b76455cfacb71bc23f28173f1b49b984`.

`quote_source` is copied from the immutable quote row: quote date, source cost, pack text and terms/quality evidence IDs and hashes when present. Quote-only proof has null direct source ID/hash; do not fabricate one. A direct source ID requires its exact stored SHA. When quote and source coexist, source is the documented deviation material visible to the owner before approval. A quote must match PO distributor, SKU, pack and cost unless that direct proof supports a documented deviation reviewed in the approved snapshot; no auto-conversion/ranking/selection. Unknown remains null.

## 5. Exact operation and permission matrix (S02 requests unchanged)

| Operation / exact method+path / flags | Canonical request → response | Proposed authority and guards |
|---|---|---|
| F07-010 `GET /admin/purchase-orders`; `F; L` | `{distributor_id?:id,status?:enum(draft,submitted,approved,committed,partially_received,received,cancelled),search?:s100,sort_by?:enum(id,created_at),sort_direction?:enum(asc,desc),page?:int,per_page?:int}` → `L(PO)` 200 | Exact F07-010 capability + PERM-06 **or** PERM-07 + current finance MFA. Stable allowlisted pagination/sort, same-direction numeric ID tie-break. Response uses `current_page,per_page,total,last_page,has_more`. |
| F07-011 `GET /admin/purchase-orders/{id}`; `F; -` | `{}` → PO 200 + strong ETag | Exact F07-011 + PERM-06 or 07 + current F-MFA; unknown/foreign 404. Proposed nullable `commitment_evidence_id` is the only PO base DTO addition. External SKU IDs remain opaque. `received_qty` is 0 before receipts, derived later. |
| F07-012 `POST /admin/purchase-orders`; `F; I` | `POInput={distributor_id:id,items:[{sku_id:opaque public SKU ID,ordered_qty:positive int,unit_cost:DECIMAL(18,6) string,distributor_quote_id?:id|null,source_document_id?:evidence|null}]}` → draft PO 201 + Location/ETag | Exact F07-012 + PERM-06 + current F-MFA. Server generates PO number and EGP; reject client `po_number`, `currency`, unknown fields and float money. Unique SKU per PO. |
| F07-013 `PATCH /admin/purchase-orders/{id}`; `F; V` only | PATCH notation from S02 §4: `{distributor_id?:id,items?:full nonempty POInput item array}`, at least one key → draft PO 200 + ETag | Exact F07-013 + PERM-06 + current F-MFA. Draft only; provided `items` replaces the full line set. Preserve any already-consumed source document ID; clearing/removing/replacing it is 409 `INVALID_STATE_TRANSITION` until a typed proof-history delta is accepted. No idempotency key. |
| F07-014 `POST /admin/purchase-orders/{id}/submit`; `F; I,V` | `{}` → submitted PO 200 | Exact F07-014 + PERM-06 + current F-MFA. Strong PO If-Match; draft; valid distributor/source; each line has quote or direct proof. Append canonical revision and transition atomically. |
| F07-015 `POST /admin/purchase-orders/{id}/approve`; `F; I,V,G` | S02 `DecisionInput={reason:s500,evidence_id?:evidence|null}` → approved PO 200 | Exact F07-015 + PERM-07 + currently designated active owner + current F-MFA. G is AP-01 / owner-authored review gate, not a grant. Exact submitted revision/hash. Optional evidence only `po_owner_decision`. Owner-authored PO remains denied absent DEP-014 independent data-review proof/accepted authority. |
| F07-016 `POST /admin/purchase-orders/{id}/reject`; `F; I,V` | S02 `DecisionInput` → draft PO 200 | Exact F07-016 + PERM-07 + active designated owner + current F-MFA. Append rejected proof, clear current `owner_approval_id`, return draft with new aggregate version. No rejected PO status. Optional proof typed `po_owner_decision`. |
| F07-017 `POST /admin/purchase-orders/{id}/commit`; `F; I,V` | `{evidence_id:evidence,committed_at:UTC dt}` → committed PO 200 | Exact F07-017 + PERM-06 or 07 + current F-MFA. Current executing actor is authorized independently; need not equal historical approver. Recheck current approved pointer/revision/hash/decision and `decided_at < committed_at <= DB UTC now`; bind only staged `po_commitment`. One local record, no external call. |

S02 I commands use UUIDv4 key scoped by actor and exact operation. Recheck authorization/grants/MFA before replay, then exact body/path/original If-Match hash. Same intent safely replays declared DTO; different hash 409 `IDEMPOTENCY_CONFLICT`; processing 409 `REQUEST_IN_PROGRESS`. Missing If-Match is 428 `PRECONDITION_REQUIRED`; stale/malformed is 412 per S02. Input is 422; auth/grant denial 401/403; foreign record 404; invalid state/unapproved gate 409 (`INVALID_STATE_TRANSITION`/`POLICY_NOT_APPROVED`); 503 only before durable acceptance. No new error codes. Audit/error/receipt contains no file bytes, private path, raw handle, filename or contact facts.

S02 gives F07-010/011 PERM-06/07; 012/013/014 PERM-06; 015/016 owner-only PERM-07; 017 PERM-06/07. The proposal interprets paired permissions as source permission OR plus exact operation capability; current F-MFA is still required. No role assignment is inferred. Report viewer, Inventory, QC, customer bearer, source-only/op-only, role-label-only and owner-without-exact-capability are denied. Historical approver is not required to be logged in or retain current grants when another currently authorized actor commits.

## 6. Typed evidence scope and capabilities

Each type is an additive allowlist proposal on already accepted F14-034/035/036. Exact F14 operation capability, current actor/session/grant and current F-MFA are required. Stage is actor/session/type/expiry/hash bound; bind is atomic with parent, audit and receipt. No ID alone grants access.

| Type | Only target | Source permission and operation path | Content parent read |
|---|---|---|---|
| `po_line_source` | `purchase_order_lines.source_document_id` via 012/013 | F14-034/035 + PERM-06 + F-MFA; binding also exact F07-012/013 | F14-036 + F07-011 + PERM-06 + F-MFA |
| `po_owner_decision` | `approvals.evidence_id` for PO subject/revision/decision via 015/016 | F14-034/035 + PERM-07 + active owner + F-MFA; bind exact 015/016 | F14-017 detail is scoped by F07-011; download F14-036 + F07-011 + PERM-07 + F-MFA |
| `po_commitment` | `purchase_orders.commitment_evidence_id` via 017 | F14-034/035 + PERM-06 or 07 + F-MFA; bind exact 017 | F14-036 + F07-011 + relevant PERM-06/07 + F-MFA |

For PO approval history, F14-016 remains its existing list operation; finance subjects require F. F14-017 detail returns the proposed nullable `evidence_id` addition. For PO subjects, detail also requires current F07-011 read authority and the relevant source permission; F14-036 rechecks current parent binding after file I/O. Existing F14-016/017 are source contracts but have no current Laravel runtime route. No generic attachment route, F14 catalog permission crossover, new operation ID, production grant or grant seed is proposed.

## 7. Lock graph and transaction proof

Authority is S03 §§7.1/7.2 and Appendix A `PO`: I receipt → current actor authorization → distributor/PO roots (distributor first) → SKU numeric ascending → detail/source/evidence rows → audit/receipt. This table fixes the earlier conflicting PO/SKU order. Resolve candidate sets before locking; current-lock and revalidate all FKs. FK checks may implicitly lock referenced rows, so prelock roots in rank. Evidence bytes/scanner/filesystem/network stay outside business locks. If a referenced set changes, rollback and replan before acquiring lower ranks. Bounded whole-transaction deadlock retry is at most three attempts.

| Command | Proposed ordered locks/effects |
|---|---|
| 012 | I receipt → actor/session/grant/MFA → distributor → insert new PO under distributor serialization (never lock nonexistent PO ID) → SKU IDs ascending → quote/evidence/stage IDs stable type then numeric order → insert lines → consume stages → audit → complete receipt. |
| 013 | Resolve old/new distributor IDs → lock sorted union → PO → revalidate current distributor/status/version and restart if set changed → SKU ascending → stage/evidence refs → line details by ID → update draft, preserving consumed proof IDs → audit. V only. |
| 014 | I receipt → actor → distributor → PO → SKU ascending → proof/evidence roots → lines by ID → validate → insert immutable revision/update state+version → audit → complete receipt. |
| 015/016 | I receipt → current designated owner/session/grant/MFA → distributor → PO → SKU ascending → optional decision stage/evidence → lines/revision → append approval → PO pointer/status/version → audit → receipt. |
| 017 | I receipt → current execution actor → distributor → PO → SKU ascending → commitment stage/evidence → lines/revision/current approval → set evidence/time/status/version → audit → receipt. Do not reauthorize the historical approver as the current actor. |
| 010/011 | Current read authorization and scoped consistent read; no business write locks. |

Race expectations: duplicate same-key command gives one durable effect and safe replay; changed payload conflicts. Edit vs submit serializes on PO/ETag; approval vs rejection on a revision yields exactly one decision; rejected revision stays immutable and resubmit creates N+1; commit duplicates/commit-vs-reject serialize to one valid transition; two PO parents cannot consume one stage; grant revocation serializes with current actor lock (revocation first denies; authorized command first commits before revocation); audit or receipt-completion failure rolls back parent, lines, revision, approval, evidence consumption, audit and receipt. An ambiguous DB commit is distinct from precommit fault injection; retain possibly referenced blobs and report NOT RUN if no deterministic ambiguity harness exists.

## 8. Future acceptance matrix and residuals

These cases are proposed, **not run**. Use isolated MySQL 8.4, disposable labeled loopback profile, unique outside-repository private roots, and independent connections/processes.

| Family | Required assertions |
|---|---|
| Schema / migrations | Clean install; populated identity/F02/distributor/quote upgrade preserving all prior data/session/grants; exact constraints/indexes/FK RESTRICT; lossless max unsigned IDs; EGP/DECIMAL scale; empty-only rollback refusal; new staging CHECK migration preserves existing rows. |
| Contract / permissions | Exact methods/paths/flags/status, POInput rejects client PO number/currency/unknown fields, PATCH optional/minimum/full-replacement semantics, decimal IDs as strings, public SKU IDs opaque, `current_page` pagination/sorts, named staff/owner, no grant/source-only/op-only/report viewer/customer audience, stale MFA/session/grant and replay denial. F07-005 absent. |
| Revision / approval | Exact bytes+SHA vector; numeric ID sort around 9/10 and unsigned max; reject malformed cost/float/Unicode/duplicate SKU; submit once; approval subject version/hash; immutable reject→draft→edit→resubmit; historical reconstruction; forbidden submitted/approved/committed edits; maker/owner and DEP-014 negative cases. |
| Evidence / commit | Correct types/targets; missing proof; quote distributor/SKU/pack/cost mismatch and documented deviation; cross-domain/actor/session/type/reuse/expiry/revocation/MFA denial; scanner/corrupt bytes fail closed; commit future/equal/preapproval time, stale approval, missing commitment file and duplicate commit deny; no external call. |
| Concurrency / rollback | Independent same-key/different-key create/submit; same-ETag edit vs submit; approval vs reject; reject/resubmit; duplicate commit; grant revocation vs replay; two-parent stage consume. Assert persisted rows/hash/version/audit/receipt. Inject audit and receipt-completion failure after tentative writes and prove all-or-nothing rollback. Ambiguous commit separately, or mark NOT RUN. |
| Web | Exact capability-gated maker/owner journeys, no finance leakage, stable I retry, V re-read/review on conflict, session/grant invalidation, stale response/download fence, AR/EN keyboard/accessibility. DOM tests are not rendered/WCAG evidence. |

Carry forward before reusing evidence primitives: delayed current-authorization revocation at file-read barrier; idempotency receipt-completion rollback; independent crash/ambiguous-commit boundary; relevant UI grant-loss restoration/stale callback/download; synthetic application log redaction. Runtime/proxy logs, production scanner/storage and retention remain operationally unconfirmed; do not repeat previous clean/populated migration rehearsals unless the accepted implementation changes schema.

## 9. Acceptance boundary and excluded work

The one consolidated controlled decision needed is accept/reject/defer this exact package: D-F07-01, D-F07-02, D-F07-05, the three PO evidence types and type-specific permission extension on existing F14-034/035/036, the two nullable DTO additions, and the per-operation source PERM/capability matrix. Acceptance would be synthetic-only. It would not close DEP-004/014/017/033, add production grants, permit real supplier data/commitment, or authorize F07-005, F06 or later work. The prior “go” and DR-F07-PROC-001 do not imply this acceptance.

After acceptance, proposed minimum slices are: (1) canonical drafts/list/detail/create/PATCH; (2) immutable submit revisions and owner approve/reject; (3) typed commitment proof; (4) Admin Web journeys only for implemented exact capabilities. Owner-authored PO remains gated by DEP-014. No receipt/QC/count/adjustment/landed-cost, external call, stock movement or automatic supplier selection. Carry forward nonfinancial PO reference/ETag for future receiving; do not grant Inventory/QC cost access.

**Current disposition:** PROPOSED / READY_FOR_REVIEW. No PO runtime test, route, migration, API-index/OpenAPI entry or grant was added. Stop here for independent review and explicit controlled acceptance. Keep all operational gates OPEN; CAT-B02 NOT RUN; F02-API-015/022/023 policy BLOCKED.
