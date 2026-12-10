# F06 Stage 2 Receiving & QC Prerequisites — PROPOSED

**Date:** 2026-12-10; correction after review of 9f89e2ad524284e51cc3cecfed60b29a3cbea1c1
**State:** READY_FOR_REVIEW / PROPOSED — documentation only
**Scope:** F06-API-001..009 plus proposed F06-API-023; no implementation authority.

## 1. Authority and boundary

The accepted bounded F07 Stage 1 and ARCH-BASELINE-01 decision [remains unchanged](../governance/approvals/OWNER_DECISIONS_2026-12-10_F07_PO_ARCH_ACCEPTANCE.md); this correction does not reopen it. Apply DR-F07-F06-001/002, DR-F07-PO-001, effective S01 v1.2, S02 §§1–5, S03 §7.1/§11 and the current permission matrix. The [integrated F07/F06 design](F07_F06_INTEGRATED_DESIGN_PROPOSED.md) is accepted direction only; this package supersedes conflicting unapproved Stage 2 details.

Stage 2 covers F06-API-001..009. F06-API-010..020 remain distinct count/adjustment operations. Complete registry inspection confirms only F06-API-001..020 are active; the integrated design separately contains unapproved F06-API-021/022 count-hold proposals, so this lookup uses collision-free proposed F06-API-023. It is not registered or activated. F07-018/019, F03 reservations, F09 returns/runtime, costing, alerts, FEFO/picking and later stages are excluded. No runtime, route, grant, migration, registry/OpenAPI, Flutter or app change is authorized.

SOURCE = existing requirement/accepted contract. PROPOSED = controlled delta needing independent review and explicit owner approval. Missing authority denies the affected branch.

## 1A. Canonical Stage 2 operation contracts retained from S02

Paths below are relative to `/api/v1`. These nine registry rows remain unchanged. Query schemas are strict allowlists; mutation bodies are exact named S02 types, with unknown properties rejected. The permission decisions and the proposed response narrowing for QC are in §3/§6.

| Operation | Exact path, flags, request → response/status | Permission and operation-specific conditions |
|---|---|---|
| F06-001 | `GET /admin/inventory/lots`; A; L; `{sku_id?:id,blocked?:bool,expiry_before?:date,search?:s100,sort_by?:id|expiry_date}` → paged `Lot`, 200 | PERM-08/09/10 source labels; receiving-only read narrowing is proposed in D-F06-GRANT-01; 401/403/422 |
| F06-002 | `GET /admin/inventory/lots/{id}`; A; no I/V/G; `{}` → `Lot`, 200 and Lot ETag | PERM-08/09/10 source labels; same narrowing; scoped detail, foreign 404 |
| F06-003 | `GET /admin/stock-movements`; A; L; `{sku_id?:id,lot_id?:id,from?:date,to?:date,sort_by?:id|occurred_at}` → paged `Movement`, 200 | Exact source permission unresolved; deny by default pending proposed PERM-F06-MOVEMENT-READ; 403/404/422 |
| F06-004 | `GET /admin/receipts`; A; L; `{purchase_order_id?:id,status?:draft|received|qc_pending|completed|disputed,sort_by?:id|received_at}` → paged `Receipt`, 200 | PERM-08; proposed receiving-only source scope; 403/422 |
| F06-005 | `GET /admin/receipts/{id}`; A; no I/V/G; `{}` → `Receipt`, 200 and Receipt ETag | PERM-08; proposed receiving-only source scope; foreign 404 |
| F06-006 | `POST /admin/receipts`; A; I,V,G; exact `ReceiptInput` in §2 → `Receipt`, 201 (200 only if source identifies an existing resource) | PERM-08; committed PO/source proof/cumulative bound; arrival to quarantine; parent If-Match is proposed F06-023 ETag, not financial F07-API-011; replay; 409 `ALLOCATION_EXCEEDED`, 412 `VERSION_CONFLICT`, 428 `PRECONDITION_REQUIRED`, 422 |
| F06-007 | `POST /admin/receipts/{id}/qc`; A; I,V,G; exact `QCInput` in §6 → `Receipt`, 200 | PERM-09; Receipt ETag from F06-005; replay; policy error 409 `POLICY_NOT_APPROVED`; proposed scoped QC result DTO only if accepted |
| F06-008 | `POST /admin/inventory/lots/{id}/block`; A; I,V (no G); exact `DecisionInput={reason:s500,evidence_id?:evidence|null}` → `Lot`, 200 | PERM-09; immediate protective eligibility flag, reservations preserved, no balance patch; Lot ETag from F06-002; replay |
| F06-009 | `POST /admin/inventory/lots/{id}/unblock`; A; I,V,G; exact `DecisionInput={reason:s500,evidence_id?:evidence|null}` → `Lot`, 200 | PERM-09 source label; verified QC/legal eligibility; Lot ETag from F06-002; replay; 409 `POLICY_NOT_APPROVED`; deny until separate permission/policy acceptance |

S02 common rules still supply the standard success/error envelope, strict DTO validation, UUIDv4 Idempotency-Key header for I, current authorization, and the registered shared errors. No row above is activated or rewritten by this proposal.

## 2. F06-DES-R01 — nonfinancial PO lookup/version contract

S02 F07-API-011 is class F, returns the financial PO DTO and requires PERM-06/07; it contains cost, distributor, approval/commitment and provenance fields. It is not a safe F06-006 parent read. Do not grant it or OR its permissions with receiving access.

### D-F06-PO-READ-01 (PROPOSED)

Add F06-API-023 `GET /api/v1/admin/receiving/purchase-orders/{id}`; class A, read only; no body/query. Any query key → 422 VALIDATION_ERROR; a GET body → 400 BAD_REQUEST. Success 200 is exactly `{status:true,message:string,data:ReceivingPO}` in the S02 envelope, with the exact DTO below and a strong ETag; no Location. Errors use `{status:false,message:string,code:string,data:null,errors?:object<string,string[]>}` and only existing S02 codes. ID is canonical decimal BIGINT UNSIGNED 1..18446744073709551615, no sign/exponent/space/leading zero. Missing, foreign, uncommitted or fully received PO → non-enumerating 404 RESOURCE_NOT_FOUND.

~~~text
ReceivingPO = {
 id:decimal-string,
 status:enum(committed,partially_received),
 version:uint32>=1,
 lines:{id:decimal-string,sku_id:decimal-string,
   ordered_qty:positive uint32,received_qty:nonnegative uint32,
   remaining_qty:nonnegative uint32}[]
}
~~~

Sort lines by numeric purchase_order_lines.id ascending. No mutable SKU code/name/description, distributor, cost, currency, quote, owner note, approval/evidence ID, terms, margin or finance audit fields. ordered_qty is immutable committed Qty. received_qty is durable receipt_lines.received_qty summed for this PO line from `received`, `qc_pending`, `completed`, or `disputed` receipts; drafts are excluded. remaining_qty = ordered_qty - received_qty; received must not exceed ordered or projection fails closed. Only committed/partially_received are returned. Fully received, draft, submitted, approved-uncommitted, cancelled, missing/foreign return 404. Empty lines are invalid. DTO facts change only with purchase_orders.version; catalog metadata is omitted.

Strong ETag: `"v{purchase_orders.version}-f06-rpo-{po_id}-receiving-v1"`, where the literal suffix versions this fixed nonfinancial DTO shared by all authorized receiving readers. It differs from F07-API-011's financial tag. Increment existing `purchase_orders.version` once per successful receipt command, including final receipt; committed PO changes affecting this DTO use the same root. No `receipt_projection_version` or second counter.

F06-006 retains exact S02 ReceiptInput: {purchase_order_id:id,source_document_id:evidence,received_at:dt,items:{po_line_id:id,received_qty:qty,manufacturer_lot?:s100|null,expiry_date?:date|null,manufactured_date?:date|null}[]}. No body version. Exactly one strong `If-Match` from F06-023 is required: missing → 428 PRECONDITION_REQUIRED; repeated header, comma-list/multiple tags, malformed, weak (`W/`) or wildcard (`*`) syntax → 400 BAD_REQUEST; a syntactically valid strong tag for another PO/DTO variant or a stale version → 412 VERSION_CONFLICT. Authorization runs before disclosing current precondition. Unknown body field, duplicate line, malformed/overflow ID, invalid type/Qty → 422 VALIDATION_ERROR. Qty is integer 1..4294967295; aggregate committed bounds also apply. No alternative body version. `ALLOCATION_EXCEEDED` is the existing S02 409 code for over-receipt; reject the whole command without a receipt, lot, balance, movement, evidence consumption or completed idempotency result.

S02 I requires one UUIDv4 Idempotency-Key header, not multipart. Hash path, exact If-Match and semantic line order. Fresh authorization precedes precondition disclosure and replay. The exact safe command representation is `ReceiptResult={id:decimal-string,purchase_order_id:decimal-string,status:enum(qc_pending,completed),version:uint32>=1,received_at:UTC,items:{id:decimal-string,po_line_id:decimal-string,sku_id:decimal-string,lot_id:decimal-string,received_qty:uint32,accepted_qty:0,rejected_qty:0,unresolved_qty:uint32}[]}`; items sort by numeric receipt_line ID. It contains no cost, distributor, evidence ID/handle, file metadata, actor or private note. New success → 201 standard envelope, `Location: /api/v1/admin/receipts/{id}`, receipt ETag. Exact authorized replay returns original 201/body/receipt ID/receipt ETag before current PO status or ETag checks, including after final receipt made the PO fully received. Changed intent → 409 IDEMPOTENCY_CONFLICT; in-flight → 409 REQUEST_IN_PROGRESS (plus Retry-After if known); new stale request → 412 VERSION_CONFLICT. Other errors use only S02 registry codes: 401, 403, 404, 413 FILE_TOO_LARGE, 415 UNSUPPORTED_MEDIA_TYPE, 503 SERVICE_UNAVAILABLE. No new codes.

## 3. F06-DES-R02 — exact permission/capability/MFA matrix

Class A means named admin + active session + exact operation capability and source permission in the same active role. A is not F and has no blanket finance MFA. S02 requires current MFA for protected owner operations; Owner has REVIEW in PERM-08/09, so owner is denied. F14-034..036 keep accepted F/current MFA. Any stricter MFA below is explicitly an extra proposed guard.

| Operation | S02 flags | Role cell / same-role PERM | Capability | Allowed effect | MFA/default deny |
|---|---|---|---|---|---|
| F06-001 | A; L | Inventory YES or QC YES under proposed narrowed PERM-08 | F06-API-001 | Nonfinancial lot list, S02 filters | A; owner REVIEW/missing grant deny |
| F06-002 | A; - | Same read cell, subject-scoped | F06-API-002 | Nonfinancial Lot/Stock detail | A; mutation permission is not read |
| F06-003 | A; L | No exact source movement-read grant | F06-API-003 + proposed PERM-F06-MOVEMENT-READ | Movement list after acceptance | Deny until accepted; PERM-10 is not read |
| F06-004/005 | A; L / A; - | Inventory YES or QC YES under PERM-08 | respective exact cap | Safe receipt projection, no costs | A; Owner REVIEW denied |
| F06-006 | A; I,V,G | Inventory YES or QC YES under PERM-08 | F06-API-006 | Record actual arrival only | A; G-dependent effects remain gated |
| F06-007 | A; I,V,G | QC YES under PERM-09 only | F06-API-007 | QC result per §6 | A; proposed fresh MFA for release plus policy. Inventory RECORD cannot use endpoint/result |
| F06-008 | A; I,V (no G) | QC YES under PERM-09 for QC-linked hold. Inventory RECORD denied unless separate PERM-F06-LOT-BLOCK accepted | F06-API-008 | Protective flag/hold only | A; no physical movement; owner denied |
| F06-009 | A; I,V,G | QC YES in PERM-09 + exact F06-API-009 capability; proposed stricter PERM-F06-LOT-UNBLOCK is additional, not source | F06-API-009 | Remove only the named active hold, if policy/authority accepted | Owner REVIEW and Inventory RECORD denied; default deny under DEP-012 even for QC |
| F06-023 | A; - | Proposed PERM-F06-RECEIVING-PO-READ for Inventory/QC; never PERM-06/07 | F06-API-023 | ReceivingPO only | A; owner denied |

D-F06-GRANT-01 explicitly narrows S02 PERM-08/09/10 references for F06-001/002; those references are not a read grant by themselves. Proposed PERM-08 read covers nonfinancial receiving/QC projection only. PERM-09 QC YES governs F06-007; Inventory RECORD has no QC endpoint/result mapping. PERM-10 adjustment YES is not read. Do not invent a second observation mutation. Owner REVIEW is never executable. F07-005 remains absent/default-deny.

All new permission identifiers are proposals, not current grants/seeds. Proposed session projection: `receiving_access:{read_operations:F06APIID[],write_operations:F06APIID[]}`; read IDs are F06-API-001..005 and F06-API-023, write IDs are F06-API-006..009. It is populated only after acceptance. The operation capability IDs themselves guard each action; F06-007 release is the existing QCInput result under PERM-09 and its G/policy boundary, not an undefined release sub-capability. Server authorization remains authoritative; no role-name inference or role OR.

## 4. F06-DES-R03 — typed evidence; preserve accepted F14

Preserve accepted F14-034 POST /admin/procurement-evidence/staging (F+I), F14-035 GET /admin/procurement-evidence/staging/{opaque_handle} (F), F14-036 GET /admin/procurement-evidence/{evidence_id}/content (F). Idempotency-Key is UUIDv4 header, never multipart. F14-034 fields exactly file/document_type, evidence limit 10 MiB, PDF/JPEG/PNG sniffing, image limit 5 MiB, dimensions <=4096 and 12M pixels, fail-closed scanner, private storage lease/compensation. No URL.

~~~text
Initial 201 standard envelope data = {id:decimal-string,staging_handle:opaque-43-char,
 document_type,mime_type,byte_size:decimal-string,sha256:hex64,
 original_name:safe|null,expires_at:UTC}
Replay 201 standard envelope data = {id:decimal-string,staging_handle:null,
 state:enum(staged,consumed,expired)}
Metadata standard envelope data = {document_type,state:enum(staged,consumed,expired),
 mime_type,byte_size:decimal-string,sha256:hex64,expires_at:UTC}
~~~

Replay excludes name/MIME/size/hash/handle. Metadata exposes no evidence ID/content URL and rejects unknown query. F14-036 stays private binary, safe attachment, no-store/nosniff, exact length/MIME and persisted byte/hash verification. Preserve current rate limit, Origin/CSRF, current grants before replay, lease and no-delete-if-referenced uncertain commit. Raw handle is returned once on initial success only; database stores only its hash; never audit/log/replay it.

### D-F06-EVIDENCE-01 (PROPOSED)

Extend existing `procurement_evidence_staging` physical CHECK named `procurement_staging_type_check` to exactly `document_type IN ('distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','receipt_source_document','qc_inspection_record','lot_hold_reason')`; extend the matching `document_evidence` type allowlist with the same three F06 values only. Keep all six existing values/semantics. No generic table/API. The migration must refuse rollback if any of the three F06 types exist, then restore the prior six-value CHECK; it must not rewrite evidence rows.

| Type | Parent association | Bind/content authorization |
|---|---|---|
| receipt_source_document | goods_receipts.source_document_id → document_evidence.id, required, one receipt | F06-006 binds; F14-035/036 + proposed PERM-F06-EVIDENCE; content additionally same-role F06-005 + PERM-08 |
| qc_inspection_record | qc_records.evidence_id → document_evidence.id, nullable, one QC row | F06-007 binds; F14-035/036 + PERM-F06-EVIDENCE; content same-role F06-007 + PERM-09 for exact QC subject, not F06-005 |
| lot_hold_reason | proposed lot_hold_events.evidence_id → document_evidence.id, nullable, one hold | F06-008 binds; F14-035/036 + PERM-F06-EVIDENCE; content same-role F06-008 + PERM-09 or accepted PERM-F06-LOT-BLOCK, not F06-005/009 |

F14 currently requires PERM-05 for accepted procurement scope. Do not grant PERM-05 to Inventory/QC. Proposed PERM-F06-EVIDENCE is an alternative restricted to these three types; F14 ops remain F-class, exact capability and current MFA. Same active role also needs the exact F06 parent action. This is a stricter evidence access path, not class relabeling. F14-036 rechecks parent scope after binary I/O before bytes/audit.

| Evidence operation | Capability/role permission | Required parent scope |
|---|---|---|
| F14-034 stage | exact F14-034 capability + PERM-05 for existing procurement types; for the three proposed F06 types, exact F14-034 capability + proposed PERM-F06-EVIDENCE; class F/current MFA | actor/session binding recorded on stage; exact type allowlist |
| F14-035 metadata/replay | exact F14-035 capability + same applicable permission/type as staging; class F/current MFA | handle hash, same actor/session and staged/consumed/expired state; no body, strict empty query |
| Bind staged evidence | exact parent command capability and same-role PERM in §3; UUIDv4 idempotent command | same actor/session/type, state staged, expiry > now, exact parent and immutable fingerprints |
| F14-036 binary content | exact F14-036 capability + proposed PERM-F06-EVIDENCE for new types; class F/current MFA | same-role parent read action: F06-005 for receipt source, F06-007 for QC, F06-008 for hold; post-I/O reauthorization |

Binding requires exact actor/session/type, state staged, expiry > now, matching immutable hash/size/MIME, current parent authorization; consume in same transaction. Metadata does not authorize bind/content. Content requires bound parent and exact same-role parent access, with post-I/O session/grant/binding/hash/type checks. Historical bound read only while bound and currently authorized; staging expiry does not erase history/file. Unbound expired evidence cannot bind/download. No retention/deletion/TTL decision.

Receipt source evidence required; QC/hold evidence optional per S02. One evidence ID binds to one parent only. QC response is scoped QC result/line, not full F06-005 receipt projection. Proposed optional metadata DTO only {id,document_type,mime_type,byte_size,sha256,original_name,created_at}|null; no path/handle/URL/key/bytes. If parent permission does not allow metadata, omit it or expose safe presence only. F14 replay unchanged. Until approval, F06 evidence routes/binding remain denied.

## 5. F06-DES-R04 — versions, receipt state and S03 locks

Use canonical S01 goods_receipts, receipt_lines, lots, stock_balances, stock_movements, qc_records plus proposed hold tables. Existing PO migration has purchase_orders.version INT UNSIGNED DEFAULT 1 CHECK >=1 and states committed/partially_received/received; it has no receipt quantity. Existing procurement evidence staging type check exists. No F06 runtime/migration exists. S01 lots lacks version, despite S02 Lot and F06-008/009 V. Propose add lots.version INT UNSIGNED NOT NULL DEFAULT 1, backfill existing rows to 1, named enforced MySQL 8.4 CHECK lots_version_check(version>=1); no index. No second receipt version.

Version/ETag rules: PO uses `"v{purchase_orders.version}-f06-rpo-{po_id}-receiving-v1"` and increments once per successful receipt command, including final; committed PO fields/status changes visible in `ReceivingPO` use the same root. Receipt uses `"v{goods_receipts.version}-receipt-{receipt_id}-v1"` and increments once per successful receipt or QC mutation. Lot uses `"v{lots.version}-s{stock_balances.version}-lot-{lot_id}-inventory-v1"` because S02 Lot embeds Stock; `lots.version` increments once when its own fields (`blocked`, `block_reason`) change, and the existing balance version makes the composite validator change on bucket/reservation representation changes. StockBalance uses `"v{stock_balances.version}-stock-{stock_balance_id}-v1"` if represented independently; increment once per changed balance row only. These use existing aggregate counters; no new counter is added except proposed `lots.version`, required because S01 has none. Overflow fails closed. Backfill all existing lots to 1; enforce named CHECK; no index is needed for the version column. Preserve S01 FK/index constraints. Rollback may drop the proposed version column only when no F06-dependent lot/hold evidence exists; populated rollback refuses.

F06-006 exact S02 ReceiptInput only; received_at actual UTC/nonfuture; nonempty lines, unique PO-line IDs, Qty 1..4294967295. Derive SKU and exact unit_cost DECIMAL(18,6) from committed PO line; create one internal lot and one receipt_line per PO line, initialize its stock_balance buckets at zero, then atomically apply the physical arrival movement `quarantine_delta=+received_qty`. Preserve U(receipt_lines.lot_id). No client cost/accepted/rejected Qty/status/actor/movement/URL/version. Dates only per source/SKU policy. Cost remains historical receipt_lines data, never operational DTO. Receipt does not create a customer sale, reservation/customer allocation, finance entry, approval, settlement or other financial effect.

Cumulative actual quantity sums receipt_lines for the PO line only from parent receipts in `received`, `qc_pending`, `completed`, or `disputed`; only `draft` is excluded. No new dispute intake is introduced: existing `disputed` rows count as actual physical arrival if present. Sum must not exceed committed ordered Qty. Excess rejects whole command with 409 ALLOCATION_EXCEEDED; no receipt/lot/balance/movement/evidence consumption/completed idempotency result. Partial receipt is allowed. PO status is `partially_received` while any committed PO line has physical cumulative arrival below ordered Qty; it changes atomically to `received` only when every committed line is fully physically arrived, independent of QC.

New receipt commits directly as qc_pending: arrival entered quarantine with unresolved QC; no externally visible intermediate draft/received state. QC remains qc_pending until each line terminally accepted/rejected and no block remains; then completed. disputed is in S02 enum but no Stage 2 operation defines dispute intake; never set by inferred logic.

### S03 §7.1 lock protocol

Rank: scoped I row → current actor/session/role/grant guard → PO/receipt/version roots → SKU PKs ascending → lots ascending → balances by lot ID → stable details by type then numeric ID (PO lines, receipt lines, evidence/staging, QC, holds) → append movement/audit/completed idempotency. PO lines are details after SKU. Keep Stage 1 distributor-before-PO if both ever required; F06-006 does not lock distributor. Resolve complete systemic lot set before locks; incomplete/changed set rolls back and replans, never partial. F06-001..005/021 are authorized read projections, no mutation version/locks.

| Operation | Pre-resolve and lock set |
|---|---|
| F06-006 | Resolve PO-line/SKU IDs before TX; scan outside TX; I→fresh auth→PO/cumulative receipt serialization root→SKU PKs sorted→new receipt/lot/balance→PO-line and typed details sorted; receipt rows are the details, not an earlier lock; PO version once |
| F06-007 | Resolve receipt/lines/lots and complete systemic set; scan outside TX; I→auth→PO→receipt→SKUs→lots→balances→receipt/PO lines/evidence/QC/hold rows stable order |
| F06-008 | Resolve lot/SKU; I→auth→SKU→lot→balance if needed→active hold/evidence; systemic set fully resolved |
| F06-009 | Resolve lot/SKU/active holds/policy; I→auth→SKU→lot→balance if needed→exact hold rows; currently denied |

After I/O, recheck session/MFA/grant, parent and staging fingerprints before roots. Review FK implicit locks/query plan at implementation. Never acquire lower-ranked row discovered after root; rollback/replan. Retry only verified S03 transient/deadlock, rollback whole transaction, max three total attempts, same intent, no I/O in transaction. Unique keys and locked sums protect quantity. Receipt/balance/movement/QC/hold/audit/evidence/I faults rollback together. No deleting possibly referenced object. Replay after fresh authorization and before stale-version guard.

## 6. F06-DES-R05 — QC state, quantity and overlapping holds

QCInput remains S02 {items:{line_id:id,quantity:qty,result:enum(release,reject,block),reason?:s500|null,evidence_id?:evidence|null}[]}; receipt source only. QC YES + PERM-09 + F06-007 only. Reject/block require reason, evidence optional. Reject duplicate line IDs and quantities exceeding that line's still-unresolved amount. Inventory RECORD cannot call this mutation.

Because F06-007 is QC-only while F06-005 is a separate PERM-08 read, propose a scoped response DTO delta under D-F06-GRANT-01: QCReceiptResult={receipt_id:id,status:enum(qc_pending,completed),version:int,items:{receipt_line_id:id,lot_id:id,received_qty:int,accepted_qty:int,rejected_qty:int,unresolved_qty:int,result:enum(release,reject,block),quantity:int}[]}. Include only touched lines and exact command result, no costs or unrelated lines. S02 currently names Receipt as the response; this variant must be explicitly accepted and does not authorize F06-005. Until accepted, do not expose F06-007 to an actor lacking the exact S02 Receipt response scope.

| Result/event | quarantine_qty | released_qty | blocked_qty | Counters | State |
|---|---:|---:|---:|---|---|
| Arrival q | +q | 0 | 0 | unchanged | qc_pending; movement required |
| release q | -q | +q | 0 | accepted +q | terminal accepted; live release denied by DEP-012 |
| reject q | -q | 0 | +q | rejected +q | terminal isolated reject; no disposal/return |
| block q | 0 | 0 | 0 | unchanged | nonterminal unresolved Qty remains quarantined; no physical movement |

For each line accepted+rejected <= received; unresolved=received-accepted-rejected includes QC `block` quantities. A QC `block` is a nonterminal inspection disposition: quantity remains in `quarantine_qty` and unresolved; it does not call F06-008, set the lot-wide protective flag, or move quantity. F06-008 is a separate lot eligibility hold for already released inventory: it changes only `lots.blocked` and hold history, never QC counters or stock buckets. It cannot substitute for QC disposition. Block cannot overlap/reuse quantity. If canonical schema cannot identify uninspected allocation, deny second overlapping QC command; no allocation table. Receipt completes only when every Qty terminal and no QC block remains. No Stage 2 reinspection/resolution path: QC-blocked Qty stays unresolved and cannot be reused/released/rejected/disposed until separately approved; this unapproved branch remains OPEN pending an explicit source policy and permission. Neither flag-only hold nor QC block creates a zero-delta movement (S01 requires nonzero physical movement). Physical total released+quarantine+blocked conserved; reserved<=released. Use reserved=0; no F03 behavior.

BR-026 systemic quality issue holds whole consignment. Resolve all affected receipt lots from QC source before locks; unknown/incomplete → deny and leave QC unresolved. Flag-only hold changes lots.blocked and immutable hold/audit history, not buckets or stock_movements. No sale/pick of quarantine/rejected/unresolved/held stock.

### D-F06-HOLD-01 (PROPOSED)

No cause taxonomy. Hold identity is typed QC source record + lot, not reason text. Stage 2 permits QC-linked protective holds only; no manual/dispute hold. Unblock must reference server-issued hold_event_id. Proposed immutable history plus active projection:

~~~text
lot_hold_events:
 id BIGINT UNSIGNED PK AUTO_INCREMENT
 lot_id BIGINT UNSIGNED NOT NULL FK lots(id) RESTRICT
 source_qc_record_id BIGINT UNSIGNED NOT NULL FK qc_records(id) RESTRICT
 action VARCHAR(20) NOT NULL CHECK IN ('block','unblock')
 reason VARCHAR(500) NOT NULL
 evidence_id BIGINT UNSIGNED NULL FK document_evidence(id) RESTRICT
 actor_admin_id BIGINT UNSIGNED NOT NULL FK admin_users(id) RESTRICT
 lot_version INT UNSIGNED NOT NULL CHECK >=1
 operation_key VARCHAR(120) NOT NULL UNIQUE
 target_event_action VARCHAR(20) NULL
 hold_event_id BIGINT UNSIGNED NULL
 occurred_at DATETIME(6) NOT NULL
 UNIQUE KEY lot_hold_events_scope_action_unique(id,action,lot_id,source_qc_record_id)
 CONSTRAINT lot_hold_events_action_check CHECK (action IN ('block','unblock'))
 CONSTRAINT lot_hold_events_target_check CHECK (
   (action='block' AND hold_event_id IS NULL AND target_event_action IS NULL) OR
   (action='unblock' AND hold_event_id IS NOT NULL AND target_event_action='block'))
 CONSTRAINT lot_hold_events_lot_fk FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT
 CONSTRAINT lot_hold_events_source_qc_fk FOREIGN KEY (source_qc_record_id) REFERENCES qc_records(id) ON DELETE RESTRICT
 CONSTRAINT lot_hold_events_evidence_fk FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT
 CONSTRAINT lot_hold_events_actor_fk FOREIGN KEY (actor_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT
 CONSTRAINT lot_hold_events_target_fk FOREIGN KEY (hold_event_id, target_event_action, lot_id, source_qc_record_id)
   REFERENCES lot_hold_events(id,action,lot_id,source_qc_record_id)
   ON DELETE RESTRICT
 CONSTRAINT lot_hold_events_version_check CHECK (lot_version >= 1)
 UNIQUE KEY lot_hold_events_operation_key_unique(operation_key)
 UNIQUE KEY lot_hold_events_unblock_once_unique(hold_event_id,action)
 KEY lot_hold_events_lot_time_index(lot_id,occurred_at,id)
 KEY lot_hold_events_source_index(source_qc_record_id,lot_id,id)

lot_active_holds:
 hold_event_id BIGINT UNSIGNED NOT NULL
 hold_event_action VARCHAR(20) NOT NULL DEFAULT 'block'
 lot_id BIGINT UNSIGNED NOT NULL
 source_qc_record_id BIGINT UNSIGNED NOT NULL
 opened_at DATETIME(6) NOT NULL
 CONSTRAINT lot_active_holds_pk PRIMARY KEY (hold_event_id)
 CONSTRAINT lot_active_holds_action_check CHECK (hold_event_action='block')
 CONSTRAINT lot_active_holds_lot_fk FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT
 CONSTRAINT lot_active_holds_source_qc_fk FOREIGN KEY (source_qc_record_id) REFERENCES qc_records(id) ON DELETE RESTRICT
 UNIQUE KEY lot_active_holds_one_reason_unique(lot_id,source_qc_record_id)
 CONSTRAINT lot_active_holds_block_fk FOREIGN KEY (hold_event_id,hold_event_action,lot_id,source_qc_record_id)
   REFERENCES lot_hold_events(id,action,lot_id,source_qc_record_id)
   ON DELETE RESTRICT
 KEY lot_active_holds_source_index(source_qc_record_id,lot_id)
~~~

Block inserts event+active row atomically. Same source/lot and same I key replays; same key with changed intent returns 409 IDEMPOTENCY_CONFLICT. A different key for the already-active source/lot returns 409 INVALID_STATE_TRANSITION. The composite FK permits an unblock event only when the target is a block event for the same lot and QC source, and permits an active projection only for such a block event. Unblock appends event referencing original block ID and removes only its active row; `UNIQUE(hold_event_id,action)` on history permits only one unblock per block. Exact same-key unblock replays; a new key targeting an already inactive hold returns 409 INVALID_STATE_TRANSITION. Event history remains immutable. `lots.blocked = EXISTS(active hold for lot)`; `lots.block_reason` is NULL when none are active, otherwise the reason text on the active event with the lowest numeric hold_event_id (stable deterministic projection, never identity). Increment `lots.version` once if either legacy projection field changes. No stock-bucket update may clear the flag. Future dispute/manual sources excluded; future coexistence preserves blocked=any active reason.

S02 DecisionInput has no reason identifier. Candidate additive DTOs only: BlockLotInput {source_qc_record_id:id,reason:s500,evidence_id?:evidence|null}; UnblockLotInput {hold_event_id:id,reason:s500,evidence_id?:evidence|null}. Server generates block ID. Reason is audit prose, not identity; source QC record + lot is the source key, and no business cause taxonomy is inferred. F06-008 remains A;I,V (no G) and may allow QC-linked hold. F06-009 remains A;I,V,G, QC YES under PERM-09 plus proposed stricter PERM-F06-LOT-UNBLOCK, but default-deny pending separate explicit grant and policy acceptance. If allowed, remove only named active reason; never change stock buckets/QC counters/reservations/other holds. DEP-012 eligibility and no other active hold required. Otherwise hold stays; no auto release/clear.

## 7. F06-DES-R06 — DB-enforced QC XOR

Canonical qc_records has nullable receipt_line_id and reserved nullable return_line_id; positive quantity, result release/reject/block, reason, inspector FK/time, unique operation_key, optional evidence FK. Exact Stage 2 named constraints:

~~~sql
CONSTRAINT qc_records_receipt_line_id_foreign
 FOREIGN KEY (receipt_line_id) REFERENCES receipt_lines(id) ON DELETE RESTRICT,
CONSTRAINT qc_records_inspected_by_foreign
 FOREIGN KEY (inspected_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
CONSTRAINT qc_records_evidence_id_foreign
 FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
CONSTRAINT qc_records_operation_key_unique UNIQUE (operation_key),
CONSTRAINT qc_records_quantity_check CHECK (quantity > 0),
CONSTRAINT qc_records_result_check CHECK (result IN ('release','reject','block')),
CONSTRAINT qc_records_stage2_receipt_only_check
 CHECK (receipt_line_id IS NOT NULL AND return_line_id IS NULL)
~~~

return_line_id BIGINT UNSIGNED NULL remains without FK until F09 canonical return_lines exists. Stage2 CHECK forbids return pointer and null receipt; no orphan or app-only check. Migration order: principals/SKU/evidence/PO/receipt parents, then QC table; F09 excluded. Separately authorized F09 creates return_lines, adds qc_records_return_line_id_foreign, then replaces receipt-only CHECK with qc_records_source_xor_check enforcing exactly one nonnull source before F09 QC data/route. Preserve receipt FK. MySQL 8.4 enforces CHECK. Empty down/up only empty; populated rollback refuses. At implementation direct SQL tests null/null, return-only pre-F09, both, zero Qty, invalid result, missing FK, clean/upgrade/rollback on isolated MySQL. No F09 implementation.

## 8. Policies and acceptance matrix

DEP-003/004/012/014/017/033 and operational gates stay OPEN. DEP-012 blocks live release/unblock and expiry eligibility. Synthetic policy fixtures test reviewed branches only. No invented shelf-life/cause taxonomy/disposal/cost allocation/tax/FEFO sale/reservations/excess approval/owner waiver/automatic outcome. F07-005 absent/default-deny; PO owner-authored/quote-only submission fail closed; CAT-B02 NOT RUN; F02-015/022/023 policy-blocked.

Later separately authorized Admin Web may project only accepted receiving_access and typed contracts. AR/EN, RTL/LTR, nonfinancial PO, receipt, QC/hold views, immutable retry and async principal/session/grant fencing required. Costs/owner notes never enter DTO/cache/log.

| Acceptance | Traceability | Required evidence, not run here |
|---|---|---|
| F06-DES-01 | FR-ADM-SS02, FR-INV-001, F06-023/006, BR-025/027/028, TC-FR-ADM-SS02, TC-FR-INV-001 | Registry and proposal collision check; DTO/ETag; strict input; ID/Qty bounds; fully received 404; final replay; no costs; uncommitted/foreign denial |
| F06-DES-02 | PERM-08/09/10, F06-001..009/021 | Same-role matrix; owner REVIEW denied; Inventory RECORD cannot invoke QC; MFA/session; F06-003 denied |
| F06-DES-03 | F14-034..036 | Responses/limits/UUID header, binding, one evidence→one parent, post-I/O revoke, no raw handle, no generic read |
| F06-DES-04 | FR-INV-001, BR-025/026/028 | MySQL clean/upgrade/rollback refusal; over/full/partial/final receipt; versions; atomic faults; receipt/commit races |
| F06-DES-05 | FR-INV-001, BR-025/026 | QC transition table; QC/QC and QC/hold races; no block reuse; no pre-QC sale; systemic set; reserved=0 |
| F06-DES-06 | F06-008/009, D-F06-HOLD-01 | duplicate active pair denied; overlapping sources; exact hold-ID unblock; no clear-all/movement; ETag/race |
| F06-DES-07 | D-F06-QC-XOR-01, S01 QCRecord | Direct SQL constraint tests; F09 migration only if authorized; no Stage2 return ID |
| F06-DES-08 | Architecture/testing standard, Admin Web | affected architecture/security/contracts/MySQL/concurrency, RTL/MSW, lint/type/format; no browser/CI/deploy |

## 9. Consolidated proposed owner approval statement

Independent review may accept/reject each delta; none implies another or a gated branch.

1. **D-F06-PO-READ-01:** F06-API-023 `GET /api/v1/admin/receiving/purchase-orders/{id}`, A/read, no body/query, exact ReceivingPO/200/404, strong variant ETag using existing PO version only, fully received 404, safe final replay after auth, exact S02 preconditions/errors, proposed PERM-F06-RECEIVING-PO-READ; no PERM-06/07.
2. **D-F06-GRANT-01:** exact §3 matrix; narrow F06-001/002 PERM-08/09/10 references; F06-003 denied pending PERM-F06-MOVEMENT-READ; QC-only PERM-09 YES for F06-007; Inventory RECORD denied; optional F06-008 Inventory block only with PERM-F06-LOT-BLOCK; F06-009 QC YES in PERM-09 remains necessary but insufficient under DEP-012, with additional PERM-F06-LOT-UNBLOCK proposed as a stricter guard; exact receiving_access projection; no role OR/seed. A remains A.
3. **D-F06-EVIDENCE-01:** add only the three F06 evidence types; preserve accepted F14 contracts/class/MFA; exact parent FKs, one-to-one binding, proposed PERM-F06-EVIDENCE limited to those types and same-role parent reads; no retention/deletion or PO/quote/catalog widening.
4. **D-F06-LOCK-01:** S03 §7.1 lock/retry; one PO increment per receipt; exact root versions; atomic arrival/ledger/audit/evidence/idempotency; exact qc_pending/completed and partially_received/received; no dispute, API cost, excess or finance effect.
5. **D-F06-HOLD-01:** typed QC-source history/active projection; source key (lot, QC record), server hold ID, action/reason/evidence/actor/version/key/time; no cause taxonomy; flag-only no movement; unblock only if explicitly accepted.
6. **D-F06-QC-XOR-01:** Stage2 receipt-only CHECK/FK/positive Qty/result/key; nullable reserved return_line_id; separate F09 adds canonical FK and replaces check with XOR before F09 QC; no F09 table/route in Stage2.

Deny/defer for release, unblock, movement read, Inventory block, evidence access or F09 link leaves that branch blocked while other design work proceeds. All six deltas remain proposed; no placeholder, permission or speculative authority activates. Stage 2 stays READY_FOR_REVIEW / PROPOSED and does not change Stage 1/ARCH acceptance. No implementation/schema/seed/route/registry/OpenAPI change was made.
