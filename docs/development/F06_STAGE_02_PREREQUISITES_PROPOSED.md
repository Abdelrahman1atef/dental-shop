# F06 Stage 2 Receiving & QC Prerequisites — PROPOSED

**Date:** 2026-12-10
**State:** READY_FOR_REVIEW / PROPOSED — design only
**Baseline:** `48370e80dc516cd762ecc1f80456b9cae7142987`
**Scope:** F06-API-001..009 only; no implementation authority.

## 1. Authority, accepted inputs and exclusions

This package applies DR-F07-F06-001/002, DR-F07-PO-001, the effective S01 v1.2 correction chain, S02 §2/§5, S03 and S05. It narrows the already accepted engineering direction in [F07/F06 integrated design](F07_F06_INTEGRATED_DESIGN_PROPOSED.md); it does not redesign Stage 1. Business traceability remains F06 `FR-ADM-SS02`, `FR-INV-001`, `BR-025/026/027/028`, `TC-FR-ADM-SS02`, `TC-FR-INV-001`, and relevant `TC-X001`; F07 committed PO invariants and `WF-04` remain dependencies.

Included operation IDs are F06-API-001..009. Excluded are F06-010..022, F07-018/019, F03 reservation integration, F09 returns, alerts, costing, expiry eligibility policy, supplier interaction, and every later stage. Existing API registry rows do not authorize routes. Do not edit Flutter, operation registry, OpenAPI activation, grants, migrations or runtime code in this task.

Source-supported requirements are marked **SOURCE** below; additions requiring controlled approval are **PROPOSED**. Missing permission/policy evidence means deny the affected action. All synthetic fixtures must use fake goods, users and files.

## 2. Nonfinancial committed PO lookup and representation ETag

### Why F07-API-011 is insufficient (SOURCE)

F06-API-006 needs the committed PO's parent precondition and the still-receivable quantity for each committed line. F07-API-011 is F-class, returns the financial `PO` projection, and is guarded by PERM-06/07. Giving receiving/QC staff that capability or OR-ing it with a receiving role would disclose purchase costs/owner approval details and widen PO access. Therefore it cannot serve this use case.

### Narrow contract candidate (PROPOSED controlled delta `D-F06-PO-READ-01`)

Add one read-only operation, proposed ID `F06-API-010R` (identifier placeholder pending collision-safe owner assignment; no registry change yet): `GET /admin/receipts/purchase-orders/{id}`. Keep the path segment `purchase-orders` literal registered before variable receipt routes. Class A, capability `F06-API-010R`, F-read semantics, no mutation/idempotency key, exact active-role source permission PERM-08 for receiving projection, and current active role/session/MFA rechecked on every request. The route must not accept an optional financial mode or fallback to F07-API-011.

Exact response DTO candidate `ReceivingPO`:

```text
{ id:id, status:enum(committed,partially_received), version:int,
  lines:{ id:id, sku_id:id, sku_code:s100, description:s180,
          ordered_qty:int, received_qty:int, remaining_qty:int }[] }
```

No distributor name, price, currency, tax, owner note, approval/evidence ID, terms, margin, landed cost, or financial audit data. Include only lines that have a committed quantity and derive `received_qty` from durable receipt lines; `remaining_qty = committed ordered quantity - cumulative received quantity`. Zero remaining lines may be returned with zero and are non-receivable. Return only committed/partially received POs that are within the exact eligible purchasing scope; draft, submitted, rejected, cancelled, missing and foreign IDs return the established non-enumerating not-found result. Unknown/unsupported status never falls back to a generic PO view.

Representation-specific strong ETag candidate: `"f06-rpo-{po_id}-{po_version}-{receipt_projection_version}"`, where `receipt_projection_version` is a monotonic version on the PO receipt projection root. The tag changes on every receipt that changes cumulative received/remaining quantities and on every committed PO revision/version change. `POST /admin/receipts` requires exactly one strong `If-Match` for this representation; missing, weak, wildcard, multiple, malformed or stale values are rejected (428/412 only if approved by S02 error registry; otherwise use its approved stale-precondition code without inventing one). Same idempotency key/body plus same original precondition replays only the exact safe receipt result after current authorization; changed intent conflicts; stale ETag never replays a different outcome. This ETag is not interchangeable with F07-API-011's financial `PO` ETag.

Candidate line input uses only S02 ReceiptInput fields: `{po_line_id:id, received_qty:int, manufacturer_lot?:s100|null, expiry_date?:date|null, manufactured_date?:date|null}` under `items[]`; top-level source-document evidence ID and received-at fields remain exactly as specified by S02. Reject duplicate PO-line IDs and unrecognized keys. Validate all requested lines against the selected committed PO. This is a proposal; exact current S02 DTO shapes and established error codes control until an additive contract is approved.

## 3. Exact authorization and typed evidence

Every authorization decision requires the operation capability **and** the matching permission in the same active role assignment, with a current authenticated admin session and current MFA as required by S02/S03. Capabilities are not role grants. No OR across roles, owner marker shortcut, client-projected capability as server authority, or permission inferred from `Owner REVIEW` is allowed.

| Operation | Canonical verb/flags | Source permission | Proposed disposition |
|---|---|---|---|
| F06-001 lots list | A; L | PERM-08/09/10 labels only | **PROPOSED** PERM-08 exact read grants receipt/lot operational projection only; absent approval deny. No costs. |
| F06-002 lot detail | A; read | PERM-08/09/10 labels only | Same narrow read mapping; never infer from record/release permission. |
| F06-003 stock movements | A; L | S02 says “authorized inventory read”; no exact permission identified | **DENY by default.** Proposed exact PERM-08 inventory movement read; requires controlled source mapping. PERM-10 adjustment request is not general read. |
| F06-004 receipt list | A; L | PERM-08 | Inventory `YES` and QC `YES` only as listed; Owner REVIEW is not executable authority. Exact operation capability also required. |
| F06-005 receipt detail | A; read | PERM-08 | Same as F06-004, fields limited to nonfinancial receipt projection. |
| F06-006 receipt create | A; I,V,G | PERM-08 | Inventory `YES` or QC `YES` source cells, with exact capability and source-document authorization. Proposed operational record only; no release. |
| F06-007 QC record | A; I,V,G | PERM-09 | QC `YES` may record an inspection/disposition. Inventory `RECORD` may record only non-release quarantine/reject/block observations; it cannot release. Release requires QC `YES` plus the separately approved policy gate and explicit release sub-capability. Owner REVIEW is not release authority. |
| F06-008 lot block | A; I,V (no G in S02) | PERM-09 | Inventory `RECORD` or QC `YES` may request/apply a protective block only if exact block capability and typed reason/evidence are approved. Preserve no-G flags; never make gate a G implicitly. |
| F06-009 lot unblock | A; I,V,G | PERM-09 | **DENY by default** pending explicit unblock permission, no-active-hold proof and DEP-012 eligibility. PERM-09 record/review cells do not imply unblock. Keep G. |

PERM-10 “Request stock adjustment” is outside F06-001..009 and does not grant stock-movement reading or lot blocking. PERM-10 lot-read references in S02 are descriptive only until exact read semantics are accepted. No owner review cell is converted to a production grant.

### Evidence delta (PROPOSED `D-F06-EVIDENCE-01`)

Reuse F14 private storage, typed evidence rows, scanner boundary, hash/length verification and authorization recheck mechanics, but add no generic access. Candidate exact types: `receipt_source_document`, `qc_inspection_record`, `lot_hold_reason`. Candidate per-type staging/binding is to the exact receipt, QC record or lot-hold event, with one subject and type, append-only binding, immutable SHA-256/MIME/byte length, opaque one-way handle hash, actor/session binding and expiry check. No raw handle in DB/DTO/audit. No retention/deletion/TTL policy is chosen; expired evidence is denied and not physically deleted.

Upload candidate DTO is the existing typed multipart boundary plus `{document_type, file, idempotency_key}`; bind only in the parent command and consume once. Parent DTO exposes only `{evidence_id, document_type, original_filename_safe, mime_type, byte_length, sha256, uploaded_at}` where the operation's authorized role can see it. No path, storage key, URL, token, raw private bytes, purchase cost or unrelated evidence metadata. Stage metadata is actor/session-bound; private download requires current exact operation capability, same-role permission, exact typed parent scope, current session/MFA, unexpired state, and post-I/O reauthorization before bytes/audit success. Historical read is not granted merely because an actor uploaded evidence: it requires current permission for that parent and type. Cross-domain, unbound, wrong-type and foreign-parent reads return non-enumerating denial. Replay validates current auth before returning the exact safe receipt; altered bytes/type/parent conflict; no repeat blob write. No distributor/quote or PO evidence permission is broadened.

## 4. Receipt, lot, QC and ledger integrity

Use only canonical S01 tables `goods_receipts`, `receipt_lines`, `lots`, `stock_balances`, `stock_movements`, `qc_records` plus the explicitly proposed typed hold history below. Preserve S01 unsigned BIGINT/FK RESTRICT/timestamp/index/check conventions and effective S02/S03 overlays. No new stock abstraction, duplicate balance table or client-supplied cost.

Canonical operational DTO fields remain S02 `Receipt` and `ReceiptLine`: receipt ID/number/PO ID/source evidence/received time/status/version/items; line IDs/receipt ID/PO-line ID/lot ID/received/accepted/rejected quantities. Never serialize `receipt_lines.unit_cost` or any cost into receiving, QC, lot, movement or admin-session operational projections. The server derives unit cost from the immutable committed PO line. Line input carries actual integer quantities and source-supported lot/expiry facts only; no accepted/rejected quantity is accepted at receipt creation. One internal lot per receipt layer, exactly one `receipt_lines.lot_id`, even for untracked SKU; manufacturer lot and dates remain nullable only where source and SKU policy permit. Actual arrival creates quarantine quantity only.

Under locked canonical PO and lines, enforce for each line `sum(received_qty) <= committed_ordered_qty`; reject excess with no accepted receipt, movement, lot or idempotency success. Partial receipts are allowed. PO receipt projection/version and status are updated atomically: committed → partially received when some quantity has arrived; completion semantics must follow the accepted PO state contract and must not imply QC completion. Receipt actual status follows S02 `draft/received/qc_pending/completed/disputed`; a newly arrived unresolved receipt is received then qc_pending as the command contract dictates. No arrival is inferred from evidence alone.

For QC, `quantity > 0`, cumulative dispositions per receipt line cannot exceed received quantity, and each append-only `qc_records` row has exactly one source (receipt line XOR future return line), result `release|reject|block`, inspector, time, unique operation key, optional typed evidence. Receipt QC changes quarantine/released/blocked physical buckets with matching immutable `stock_movements`, `stock_balances` projection, receipt line accepted/rejected totals, audit and idempotency result in one transaction. Conservation must hold: `released + quarantine + blocked = physical quantity`; `reserved <= released`; no negative bucket; accepted/rejected are disjoint and total not above arrived. Flag-only holds create no physical movement.

### Lock/order/retry specification

Preflight files/scanner outside the transaction, then recheck current auth and evidence fingerprints under transaction. Lock in approved global order: current admin role/session/MFA and idempotency receipt; PO root; all affected PO lines in ascending numeric ID; receipt roots if existing in ascending ID; lots in ascending ID; stock-balance roots in ascending lot ID; evidence/QC/hold rows in ascending ID; then append receipt/QC/movement/audit/idempotency completion. Re-read committed state, versions, grants and sums after locks. If a needed row set changes, roll back and replan; never acquire a late earlier-rank lock. Retry only bounded S03 deadlock cases with identical immutable intent. Unique operation keys and locked cumulative sums prevent duplicate quantity. Any audit, movement, balance, receipt completion or idempotency fault rolls back all DB effects; uncertain external file acceptance never deletes a possibly referenced blob.

## 5. Holds, reservation protection and return FK

### Overlapping hold reasons (PROPOSED `D-F06-HOLD-01`)

The integrated direction's single `lots.blocked` projection cannot prove that one unblock is safe when another active reason remains. Candidate canonical history table `lot_hold_events`: `id BIGINT UNSIGNED PK`, `created_at DATETIME(6)`, `lot_id BIGINT UNSIGNED NOT NULL FK RESTRICT`, `reason_code VARCHAR(40)`, `reason VARCHAR(500) NOT NULL`, `action ENUM(block,unblock)`, `evidence_id BIGINT UNSIGNED NULL FK RESTRICT`, `actor_admin_id BIGINT UNSIGNED NOT NULL FK RESTRICT`, `lot_version INT UNSIGNED NOT NULL`, `operation_key VARCHAR(120) UNIQUE`, timestamps as required by S01. Add indexes `(lot_id, created_at, id)` and `(lot_id, reason_code, created_at, id)` only if approved by S01 query/constraint review. One active hold is keyed by `(lot_id, reason_code)`; a block opens that reason, a reason-specific unblock closes only it. Reject duplicate active block and unblock of inactive reason. Keep `lots.blocked = exists(active hold)` as transactionally maintained projection. Concurrent block/unblock locks lot then active reason rows deterministically. If the schema/history delta is not approved or active reasons cannot be established, F06-008/009 hold command returns policy-not-approved and changes nothing. Do not implement the earlier ambiguous “unblock lot” as clearing all reasons.

F06-008 has no G flag in S02; preserve `A;I,V`. F06-009 retains `A;I,V,G` and remains deny-by-default. Unblock removes only its matching active reason and never changes quarantine/blocked stock buckets or releases reserved stock. It cannot override quality quarantine, a distinct system hold or unknown shelf-life policy.

Before F03 reservation tables/interfaces exist, use synthetic fixtures with `reserved_qty=0` only. Preserve invariant `reserved_qty = sum(held + committed + exception reservations)` and `reserved_qty <= released_qty`. Never clamp, drop or move protected reservations to satisfy a hold; no reservation schema/behavior is added here. For any future affected reservation set that is not completely knowable, fail closed without partial blocking and leave QC unresolved.

### QC return-source FK dependency (PROPOSED `D-F06-QC-XOR-01`)

S01 `qc_records` has nullable `receipt_line_id` and `return_line_id`, exactly one populated. `return_lines` belongs to excluded F09 and is not present. Do not silently omit the FK or create speculative F09 tables. Candidate staged schema order: create `qc_records` with both nullable columns and check XOR only if DB check is supported; add receipt-line FK now; add return-line FK in the separately authorized F09 migration before any return QC route/data is enabled. Until the second FK exists, reject any `return_line_id` at application/database boundary. If controlled migration policy requires both FKs at initial creation, defer the shared table and F06 QC implementation until F09's canonical parent is approved; no weakened integrity workaround.

## 6. Policy gates

DEP-003 physical site/QC SOP, DEP-004 real assortment/provenance, DEP-014 independent review path, DEP-017 storage/scanner/retention evidence and DEP-033 as applicable remain OPEN. DEP-012 blocks release/unblock based on shelf-life/legal eligibility and any expiry eligibility. Synthetic policy fixtures are permitted only for already authorized deterministic test cases; they do not permit live release. No invented shelf-life values, expiry defaults, cost allocation/tax, FEFO sale/pick, automatic QC outcome, disposal, excess-receipt approval, or owner waiver.

F06-007/009 preserve G flags and return policy-not-approved where policy is needed but absent. F06-008 remains without G. If a no-policy branch cannot be proven independent of policy, deny it. F07-005 remains absent/default-deny; owner-authored PO approval and quote-only submission remain fail-closed; CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy-blocked. No dependency or operational gate is closed here.

## 7. Admin Web slice and executable acceptance matrix

Only the existing Admin Web shell is in scope for later separately authorized implementation. Reuse its authenticated session projection, typed `adminApi` transport and principal/scope fencing; add exact `read_operations`/`write_operations` only after accepted operation grants. Do not infer access from role label or show menu as authorization. AR/EN and RTL/LTR strings, labels, validation, errors and accessibility states are required. Proposed screens: nonfinancial eligible PO lookup/selection with remaining quantities and exact representation ETag; receipt form with actual source evidence and line quantities; receipt detail with quarantine state; per-line QC screen with explicit record/block/release distinction; lot hold view showing each independent reason. Costs/owner notes must never enter browser DTO/cache/log. Mutations freeze body, ETag and idempotency key through uncertainty; retries reuse exact intent, stale ETag requires a fresh authorized read and deliberate resubmission. Principal/session/grant loss fences deferred reads, uploads, downloads and mutation feedback.

| Acceptance ID | Requirement / operation | Fixture and expected proof |
|---|---|---|
| F06-DES-01 | FR-ADM-SS02, F06-API-001..006, BR-025/027/028 | Exact safe DTO/OpenAPI candidates, nonfinancial PO response, eligible statuses/remaining quantities, source-document binding, exact ETag; no cost, uncommitted/foreign denial. |
| F06-DES-02 | F06-API-007..009, FR-INV-001, BR-025/026 | Record vs release permissions; inventory RECORD cannot release; QC YES alone cannot bypass DEP-012; no-G block flags preserved; no-G implication for unblock. |
| F06-DES-03 | PERM-08/09/10, F06-003 | Same-active-role capability+permission tests for every read/write; owner REVIEW denied; F06-003 denied until exact read mapping accepted. |
| F06-DES-04 | Receipt/QC/evidence | Wrong type, actor/session, MIME/hash, expiry, unbound/foreign parent, revoked grant/MFA/session and delayed post-I/O revoke produce no bytes or success audit; exact replay one blob/effect, changed intent conflicts. |
| F06-DES-05 | MySQL/schema/ledger | Clean install; populated upgrade; empty down/up; populated rollback refusal; all FK/check/index semantics; two independent workers for cumulative receipts, receipt vs commit, QC vs hold, competing QC/hold decisions; deterministic rollback/fault injections for balance, movement, audit and idempotency; bucket and receipt conservation. |
| F06-DES-06 | FR-INV-001, BR-025/026/028, TC-FR-INV-001 | Partial arrivals, exact last unit, over-receipt rejection, duplicate line, stale ETag, actual arrival quarantine, partial QC and no pre-QC sale/eligible stock. |
| F06-DES-07 | FR-ADM-SS02, Admin Web | DOM/MSW full AR/EN journey and denied states: no capability, wrong same-role permission, stale ETag, 409/422/503 uncertain retry, principal/scope revocation during pending evidence and response; original key/body/ETag preserved. Browser journeys excluded by project rule. |
| F06-DES-08 | FR-INV-001/002, reserved invariant | Synthetic reserved=0 only; prove block does not fabricate movement or mutate reservations; fail closed if affected set unknown. |

Run affected architecture suites against full graphs (Laravel `composer test:arch`, Admin Web `npm run test:arch`, root `python scripts/architecture/verify_architecture.py --scope backend` and separately `--scope admin-web`), META checker/runner tests when changed, direct PHPUnit/MySQL security/concurrency/contract tests, Admin Web full Vitest suite and lint/typecheck/format. If schema changes, run actual isolated MySQL clean/upgrade/empty rollback/populated refusal. No irrelevant app builds, browser, CI or deployment. Local-first commands must first verify unique disposable DB name/account/port, no owner DB; clean only task-created resources. Report unrun operational or browser evidence accurately.

## 8. Consolidated proposed owner acceptance statement

The following deltas require a later explicit owner decision after independent review of this package:

1. `D-F06-PO-READ-01`: collision-safe new operation ID/path; exact nonfinancial `ReceivingPO` DTO and receipt-projection version; strong representation ETag; stale/error semantics; same-role PERM-08/capability boundary.
2. `D-F06-GRANT-01`: exact read/record/block/release/unblock mapping for F06-001..009, including explicit F06-003 inventory-read resolution, no permission OR, no conversion of Owner REVIEW, and no release via Inventory RECORD.
3. `D-F06-EVIDENCE-01`: exact receipt/QC/lot-hold evidence type names, staging/upload/content/parent binding, safe metadata projection, same-role authorization, private-read/post-I/O checks, expiry/replay and historical access rules; no retention/deletion decision.
4. `D-F06-HOLD-01`: typed reason-keyed append-only history and active-reason projection/constraints needed to prevent premature unblock; no physical movement for flag-only hold.
5. `D-F06-QC-XOR-01`: staged FK handling for `qc_records` receipt/return XOR until canonical F09 `return_lines` exists; no missing integrity constraint.
6. `D-F06-LOCK-01`: exact cross-aggregate lock rank, PO receipt projection version update, idempotent retry, cumulative receipt/QC constraints and atomic ledger/audit/evidence effects as a reviewed S03 implementation contract.

The owner may accept only selected deltas and require their dependents to remain denied. This document itself is not acceptance, does not activate an operation or route, and does not grant Stage 2 implementation authority. Any future implementation requires explicit owner authorization after independent review. Independently safe follow-up is limited to documentation corrections, source traceability and architecture/meta-check maintenance that changes no business behavior or grants.

## 9. Status

**READY_FOR_REVIEW / PROPOSED.** Review this finite design package before any Stage 2 implementation. F07 Stage 1 bounded synthetic acceptance is recorded separately in [the owner decision](../governance/approvals/OWNER_DECISIONS_2026-12-10_F07_PO_ARCH_ACCEPTANCE.md). No F06 runtime code, migration, operation registry/OpenAPI activation, permission seed, route or UI was changed. Operational dependencies remain open.
