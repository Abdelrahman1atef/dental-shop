# F06 Stage 2 Receiving & QC — BOUNDED SYNTHETIC IMPLEMENTATION

**Date:** 2026-12-10; correction after review of 9f89e2ad524284e51cc3cecfed60b29a3cbea1c1
**State:** Owner-authorized bounded synthetic implementation at reviewed commit `92d574a028b6426449d8c966d245e5b0e841b68d`; local implementation submitted READY_FOR_REVIEW, independent implementation review pending.
**Scope:** F06-API-001..002, F06-API-004..008, F06-API-023 and typed F14 evidence extensions, within the owner decision recorded in `OWNER_DECISIONS_2026-12-10_F06_STAGE_2.md`.

### Focused implementation correction disposition — 2026-12-10

This amendment implements the finite R01–R08 review corrections against main baseline `67c3f58219f1fb0f51cd735e513b686081afcfbe`; it supersedes inconsistent implementation claims below without changing business policy or any of the six controlled delta IDs. Shared receipt/lot projections now produce truthful QC counters and blocked availability; exact ETags include the stock version for lots and approved aggregate forms; input, filter, same-role evidence grant, immutable byte fingerprint, replay and lock-order checks are reconciled. Admin Web scopes its reads/actions and retries to the current immutable intent and supports multi-line receiving and QC reasons.

**F06-008 disposition: explicitly fail-closed/deferred.** F06-007 creates an active consignment hold for every lot in the receipt using the exact `(lot_id, source_qc_record_id)` pair. The proposed F06-008 source eligibility accepts only a `block` QC record on that exact lot, so every normal F06-007 block already occupies the unique active pair. No distinct source-linked branch is authorized by the current design. F06-008 returns `409 POLICY_NOT_APPROVED` with no idempotency completion, evidence consumption, audit, hold or movement; F06-009 remains absent/default-deny. One owner disposition is needed to define a genuinely distinct eligible protective source and its source/result eligibility/rejection rules, or explicitly defer/remove the F06-008 success path. Recommendation: defer its success path until such source semantics are approved.

Corrected representations: lot ETag is `"v{lots.version}-s{stock_balances.version}-lot-{lot_id}-inventory-v1"`; receipt ETag is `"v{goods_receipts.version}-receipt-{receipt_id}-v1"`. Receipt lists omit `qc_summary`; detail and command responses derive it from append-only QC allocations, validate persisted counters and never clamp inconsistent values; `qc_records` remains detail-only. Receipt command replay returns its originally stored safe DTO and ETag after fresh authorization. A blocked lot has zero `available_qty` while physical bucket quantities remain unchanged by flag-only protection. MySQL schema/migrations were not altered by this corrective pass; previously recorded clean install, populated preservation and rollback evidence is carried forward.

## 1. Authority and boundary

The accepted bounded F07 Stage 1 and ARCH-BASELINE-01 decision [remains unchanged](../governance/approvals/OWNER_DECISIONS_2026-12-10_F07_PO_ARCH_ACCEPTANCE.md); this correction does not reopen it. Apply DR-F07-F06-001/002, DR-F07-PO-001, effective S01 v1.2, S02 §§1–5, S03 §7.1/§11 and the current permission matrix. The [integrated F07/F06 design](F07_F06_INTEGRATED_DESIGN_PROPOSED.md) is accepted direction only; this package supersedes conflicting unapproved Stage 2 details.

Stage 2 covers the bounded operations authorized above. F06-003 and F06-009 remain fail-closed. F06-API-010..020 remain distinct count/adjustment operations. Complete registry inspection confirms only F06-API-001..020 were active at the reviewed baseline; the integrated design separately contains unapproved F06-API-021/022 count-hold proposals, so this lookup uses collision-free F06-API-023. F07-018/019, F03 reservations, F09 returns/runtime, costing, alerts, FEFO/picking and later stages are excluded. Synthetic release behavior is test-fixture-only and isolated.

SOURCE = existing requirement/accepted contract. The six controlled deltas below are authorized only for the bounded synthetic implementation recorded in the owner decision; independent implementation review remains pending. Missing authority denies the affected branch.

## 1A. Canonical Stage 2 operation contracts retained from S02

Paths below are relative to `/api/v1`. These nine registry rows remain unchanged. Query schemas are strict allowlists; mutation bodies are exact named S02 types, with unknown properties rejected. The permission decisions and the approved response narrowing for QC are in §3/§6.

| Operation | Exact path, flags, request → response/status | Permission and operation-specific conditions |
|---|---|---|
| F06-001 | `GET /admin/inventory/lots`; A; L; `{sku_id?:opaque-sku-public-id,blocked?:bool,expiry_before?:date,search?:s100,sort_by?:id|expiry_date,sort_direction?:asc|desc}` → paged `Lot`, 200 | Receiving-only PERM-08; 401/403/422 |
| F06-002 | `GET /admin/inventory/lots/{id}`; A; no I/V/G; `{}` → `Lot`, 200 and Lot ETag | Receiving-only PERM-08; scoped detail, foreign 404 |
| F06-003 | `GET /admin/stock-movements`; A; L; `{sku_id?:id,lot_id?:id,from?:date,to?:date,sort_by?:id|occurred_at}` → paged `Movement`, 200 | Exact source permission unresolved; deny by default pending separate PERM-F06-MOVEMENT-READ authorization; 403/404/422 |
| F06-004 | `GET /admin/receipts`; A; L; `{purchase_order_id?:id,status?:draft|received|qc_pending|completed|disputed,sort_by?:id|received_at,sort_direction?:asc|desc}` → paged `Receipt`, 200 | PERM-08; receiving-only source scope; 403/422 |
| F06-005 | `GET /admin/receipts/{id}`; A; no I/V/G; `{}` → `Receipt`, 200 and Receipt ETag | PERM-08; receiving-only source scope; foreign 404 |
| F06-006 | `POST /admin/receipts`; A; I,V,G; exact `ReceiptInput` in §2 → canonical S02 `Receipt` with explicit additive safe QC summary, 201 | PERM-08; committed PO/source proof/cumulative bound; arrival to quarantine; parent If-Match is F06-023 ETag, not financial F07-API-011; authorized exact replay; 409 `ALLOCATION_EXCEEDED`, 412 `VERSION_CONFLICT`, 428 `PRECONDITION_REQUIRED`, 422 |
| F06-007 | `POST /admin/receipts/{id}/qc`; A; I,V,G; exact `QCInput` in §6 with required nonblank reject/block reason → canonical S02 `Receipt` with additive safe QC summary, 200 and Receipt ETag; no Location | QC YES/PERM-09 only; Inventory RECORD denied; Receipt ETag from F06-005; exact replay; release denied with 409 `POLICY_NOT_APPROVED` |
| F06-008 | `POST /admin/inventory/lots/{id}/block`; A; I,V (no G); `BlockLotInput` → `POLICY_NOT_APPROVED`, 409; no success path enabled | Fail-closed pending owner disposition: current F06-007 already owns the exact QC/lot active pair; no distinct source-linked branch is authorized. No effect/evidence/audit/movement. |
| F06-009 | `POST /admin/inventory/lots/{id}/unblock`; A; I,V,G; future-only `UnblockLotInput` in §6 → `Lot`, 200 | QC YES/PERM-09 plus bounded PERM-09 authorization; default-deny under DEP-012; no initial implementation |

S02 common rules still supply the standard success/error envelope, strict DTO validation, UUIDv4 Idempotency-Key header for I, current authorization, and the registered shared errors. The bounded rows authorized at the reviewed commit are implemented under the six recorded corrections; excluded rows remain fail-closed.

## 2. F06-DES-R01 — nonfinancial PO lookup/version contract

S02 F07-API-011 is class F, returns the financial PO DTO and requires PERM-06/07; it contains cost, distributor, approval/commitment and provenance fields. It is not a safe F06-006 parent read. Do not grant it or OR its permissions with receiving access.

### D-F06-PO-READ-01 (AUTHORIZED BOUNDED SYNTHETIC)

Add F06-API-023 `GET /api/v1/admin/receiving/purchase-orders/{id}`; class A (not F), read only; no body/query; Owner REVIEW denied. PERM-F06-RECEIVING-PO-READ is stricter nonfinancial access, not an S02 MFA reclassification. Any query key → 422 VALIDATION_ERROR; a GET body → 400 BAD_REQUEST. Success 200 is exactly `{status:true,message:string,data:ReceivingPO}` in the S02 envelope, with the exact DTO below and a strong ETag; no Location. Errors use `{status:false,message:string,code:string,data:null,errors?:object<string,string[]>}` and only existing S02 codes. ID is canonical decimal BIGINT UNSIGNED 1..18446744073709551615, no sign/exponent/space/leading zero. Missing, foreign, uncommitted or fully received PO → non-enumerating 404 RESOURCE_NOT_FOUND.

~~~text
ReceivingPO = {
 id:decimal-string,
 status:enum(committed,partially_received),
 version:uint32>=1,
 lines:{id:decimal-string,sku_id:opaque-sku-public-id,
   ordered_qty:positive uint32,received_qty:nonnegative uint32,
   remaining_qty:nonnegative uint32}[]
}
~~~

Sort lines by numeric purchase_order_lines.id ascending. No mutable SKU code/name/description, distributor, cost, currency, quote, owner note, approval/evidence ID, terms, margin or finance audit fields. ordered_qty is immutable committed Qty. received_qty is durable receipt_lines.received_qty summed for this PO line from `received`, `qc_pending`, `completed`, or `disputed` receipts; drafts are excluded. remaining_qty = ordered_qty - received_qty; received must not exceed ordered or projection fails closed. Only committed/partially_received are returned. Fully received, draft, submitted, approved-uncommitted, cancelled, missing/foreign return 404. Empty lines are invalid. DTO facts change only with purchase_orders.version; catalog metadata is omitted.

Strong ETag: `"v{purchase_orders.version}-f06-rpo-{po_id}-receiving-v1"`, where the literal suffix versions this fixed nonfinancial DTO shared by all authorized receiving readers. It differs from F07-API-011's financial tag. Increment existing `purchase_orders.version` once per successful receipt command, including final receipt; committed PO changes affecting this DTO use the same root. No `receipt_projection_version` or second counter. `If-Match` is exactly one strong tag: missing 428 PRECONDITION_REQUIRED; malformed, weak, wildcard, duplicate header or comma-list 400 BAD_REQUEST; a valid but wrong PO/variant/stale tag 412 VERSION_CONFLICT. Authorize before disclosing current precondition. Do not mint error codes absent from S02.

F06-006 retains exact S02 ReceiptInput: {purchase_order_id:id,source_document_id:evidence,received_at:dt,items:{po_line_id:id,received_qty:qty,manufacturer_lot?:s100|null,expiry_date?:date|null,manufactured_date?:date|null}[]}. No body version. Exactly one strong `If-Match` from F06-023 is required: missing → 428 PRECONDITION_REQUIRED; repeated header, comma-list/multiple tags, malformed, weak (`W/`) or wildcard (`*`) syntax → 400 BAD_REQUEST; a syntactically valid strong tag for another PO/DTO variant or a stale version → 412 VERSION_CONFLICT. Authorization runs before disclosing current precondition. Unknown body field, duplicate line, malformed/overflow ID, invalid type/Qty → 422 VALIDATION_ERROR. Qty is integer 1..4294967295; aggregate committed bounds also apply. No alternative body version. `ALLOCATION_EXCEEDED` is the existing S02 409 code for over-receipt; reject the whole command without a receipt, lot, balance, movement, evidence consumption or completed idempotency result.

S02 I requires one UUIDv4 Idempotency-Key header, not multipart. Hash path, exact If-Match and semantic line order. Fresh authorization precedes precondition disclosure and replay. The exact safe command representation is canonical S02 `Receipt` with all required fields, including authorized `source_document_id`, and enum (`draft,received,qc_pending,completed,disputed`), plus only the proposed safe version-bound `items[].qc_summary={accepted_qty,rejected_qty,blocked_pending_qty,uninspected_qty,unresolved_qty}`; items sort by numeric receipt_line ID. It contains no cost, distributor, staging handle, file metadata, actor or private note. The authorized evidence identifier does not authorize F14 metadata or content reads. New success → 201 standard envelope, `Location: /api/v1/admin/receipts/{id}`, receipt ETag. Exact authorized replay returns original 201/body/receipt ID/receipt ETag before current PO status or ETag checks, including after final receipt made the PO fully received. Changed intent → 409 IDEMPOTENCY_CONFLICT; in-flight → 409 REQUEST_IN_PROGRESS (plus Retry-After if known); new stale request → 412 VERSION_CONFLICT. Other errors use only S02 registry codes: 401, 403, 404, 413 FILE_TOO_LARGE, 415 UNSUPPORTED_MEDIA_TYPE, 503 SERVICE_UNAVAILABLE. No new codes.

## 3. F06-DES-R02 — exact permission/capability/MFA matrix

Class A means named admin, active session, exact operation capability and matching permission cell in the same active role. It is not class F; protected owner operations follow S02 MFA, while owner REVIEW is non-executable. No blanket MFA is inferred for A. F14-034..036 retain class F/current MFA. No extra F06 MFA requirement is proposed unless explicitly separately accepted.

| Operation | S02 flags | Role cell / same-role PERM | Capability | Allowed effect | MFA/default deny |
|---|---|---|---|---|---|
| F06-001 | A; L | Receiving-only PERM-08 | F06-API-001 | Nonfinancial lot list | A; owner REVIEW denied |
| F06-002 | A; - | Receiving-only PERM-08 | F06-API-002 | Safe Lot/Stock detail | A; no mutation authority inferred |
| F06-003 | A; L | No source read grant | F06-API-003 + proposed PERM-F06-MOVEMENT-READ | Movement list only after acceptance | Default deny; PERM-10 is not read |
| F06-004/005 | A; L / A; - | Receiving-only PERM-08 | exact respective capability | Safe receipt projection | A; owner REVIEW denied |
| F06-006 | A; I,V,G | Inventory YES/QC YES PERM-08 | F06-API-006 | Actual arrival only | A; source G flag retained; no cost/finance effect |
| F06-007 | A; I,V,G | QC YES PERM-09 only | F06-API-007 | QC and BR-026 hold effects | A; Inventory RECORD cannot reject/block/release here; release denied |
| F06-008 | A; I,V; no G | QC YES PERM-09 for source-linked protective command; Inventory RECORD denied absent separately accepted authority | F06-API-008 | Protective hold per §6 | A; no implicit release |
| F06-009 | A; I,V,G | QC YES PERM-09 plus exact capability and not-yet-authorized PERM-F06-LOT-UNBLOCK | F06-API-009 | Future removal contract only | Default deny all roles until policy/permission accepted |
| F06-023 | A; no flags | PERM-F06-RECEIVING-PO-READ for Inventory/QC; never PERM-06/07 | F06-API-023 | Nonfinancial ReceivingPO | Owner REVIEW denied |

D-F06-GRANT-01 explicitly narrows F06-001/002 PERM-08/09/10 source list to receiving-only PERM-08. F06-003 remains explicitly denied pending its own read permission. F06-007 is QC YES/PERM-09 only; Inventory RECORD is not QC authority. F06-008 is QC YES/PERM-09 source-linked protection; Inventory RECORD receives no implicit block permission. F06-009 remains denied. Preserve A/L/I/V/G flags exactly. F07-005 remains absent/default-deny.

`PERM-F06-RECEIVING-PO-READ`, `PERM-F06-EVIDENCE-STAGE`, and `PERM-F06-EVIDENCE-READ` are limited to their approved bounded operations/types. Session projection is `receiving_access:{read_operations:string[],write_operations:string[],evidence_read_types:string[]}`; read IDs F06-001/002/004/005/023, writes F06-006/007/008; evidence content reads remain empty in this Stage 2 projection. Server checks exact operation capability and same-role permission each time; no role OR, role-name inference or hidden release sub-capability.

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

### D-F06-EVIDENCE-01 (AUTHORIZED BOUNDED SYNTHETIC)

Extend existing `procurement_evidence_staging` physical CHECK named `procurement_staging_type_check` to exactly `document_type IN ('distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','receipt_source_document','qc_inspection_record','lot_hold_reason')`; extend the matching `document_evidence` type allowlist with the same three F06 values only. Keep all six existing values/semantics. No generic table/API. Add the named one-parent unique constraints above in the same migration after parent columns/FKs; every association FK is ON DELETE RESTRICT. The migration must refuse rollback if any of the three F06 types exist, then restore the prior six-value CHECK and remove only empty added constraints; it must not rewrite evidence rows.

| Type | Parent association | Binding and private-content scope |
|---|---|---|
| receipt_source_document | goods_receipts.source_document_id → document_evidence.id, required, unique one receipt (`goods_receipts_source_document_unique` + existing typed FK) | F06-006 binds; same actor/session/type/staged/unexpired, one receipt; F14-035/036 remain limited to exact PERM-F06-EVIDENCE-READ plus same-role F06-005 + PERM-08 and actor/session/expiry checks |
| qc_inspection_record | qc_records.evidence_id → document_evidence.id, nullable, unique one QC row (`qc_records_evidence_id_unique`) | F06-007 binds; same actor/session/type/staged/unexpired, one QC row; F14-035/036 remain limited to exact PERM-F06-EVIDENCE-READ plus same-role F06-005 and actor/session/expiry checks; F06-007 write is not read |
| lot_hold_reason | lot_hold_events.evidence_id → document_evidence.id, nullable, unique one block event (`lot_hold_events_evidence_id_unique`) | F06-008 binds; same actor/session/type/staged/unexpired, one block event; F14-035/036 remain limited to exact PERM-F06-EVIDENCE-READ plus same-role F06-002 and actor/session/expiry checks; F06-008 write is not read |

The existing six types retain the accepted matrix: distributor_terms/quote_terms/quote_quality use PERM-05; po_line_source uses PERM-06; po_owner_decision uses PERM-07 and owner-only; po_commitment uses PERM-06 OR PERM-07 in the same active role. Parents remain F07-002, F07-007 and F07-011 respectively. No history/expiry change. Do not grant PERM-05 to Inventory/QC. For the three new types only, use separate PERM-F06-EVIDENCE-STAGE (write) and PERM-F06-EVIDENCE-READ (read, exact type/parent); F14 remains F/current MFA. Same role needs exact parent command for binding; read requires narrow read scope, not F06-007/008 write capability. Actual Stage 1 controller enforces per-type permissions and rechecks after file I/O. Preserve F14-035 actor/session/expiry checks for every opaque staging handle; expired handles are not readable. F14-036 retains its existing type-specific parent authorization and content semantics. F14-034 initial success fields, replay-null-handle fields, F14-035 metadata fields, and F14-036 private binary response are the exact source-verified DTOs above, not generic summaries. Receipt responses retain canonical `source_document_id`; permission to see that identifier does not grant metadata or private-content access.

| Evidence operation | Capability/role permission | Required parent scope |
|---|---|---|
| F14-034 stage | exact F14-034 capability plus existing type permission matrix below; for new types PERM-F06-EVIDENCE-STAGE; class F/current MFA | actor/session binding; exact type allowlist; authorize before replay |
| F14-035 metadata/replay | exact F14-035 capability plus same applicable type permission; for new types PERM-F06-EVIDENCE-READ; class F/current MFA | handle hash, same actor/session and staged/consumed/expired state; no body, strict empty query |
| Bind staged evidence | exact parent command capability and same-role PERM in §3; UUIDv4 idempotent command | same actor/session/type, state staged, expiry > now, exact parent and immutable fingerprints |
| F14-036 binary content | exact F14-036 capability plus existing type permission; for new types PERM-F06-EVIDENCE-READ; class F/current MFA | F06-005 read for receipt source; separate narrow evidence-read scope for QC/hold, never the F06-007/008 write capability; post-I/O reauthorization |

Binding requires exact actor/session/type, state staged, expiry > now, matching immutable hash/size/MIME, current parent authorization; consume in same transaction. Metadata does not authorize bind/content. Content requires bound parent and exact same-role parent access, with post-I/O session/grant/binding/hash/type checks. Historical bound read only while bound and currently authorized; staging expiry does not erase history/file. Unbound expired evidence cannot bind/download. No retention/deletion/TTL decision.

Receipt source evidence is required; QC/hold evidence optional per S02. One evidence ID binds once to one receipt, QC record or hold event only. No new evidence metadata is added to Receipt/Lot/QC DTOs; only `evidence_attached:boolean` is proposed where permitted, never ID, name, hash, handle, URL or bytes. F14 replay unchanged. F06 evidence metadata/content remains limited to the named type, parent operation and same-role grant checks; no generic evidence access is authorized. Expired handles are unreadable.

## 5. F06-DES-R04 — versions, receipt state and S03 locks

Use canonical S01 goods_receipts, receipt_lines, lots, stock_balances, stock_movements, qc_records plus hold tables. Existing PO migration has purchase_orders.version INT UNSIGNED DEFAULT 1 CHECK >=1 and states committed/partially_received/received; it has no receipt quantity. Existing procurement evidence staging type check exists. No F06 runtime/migration exists. S01 lots lacks version, despite S02 Lot and F06-008/009 V. Propose add lots.version INT UNSIGNED NOT NULL DEFAULT 1, backfill existing rows to 1, named enforced MySQL 8.4 CHECK lots_version_check(version>=1); no index. No second receipt version.

Version/ETag rules: PO uses `"v{purchase_orders.version}-f06-rpo-{po_id}-receiving-v1"` and increments once per successful receipt command, including final; committed PO fields/status changes visible in `ReceivingPO` use the same root. Receipt uses `"v{goods_receipts.version}-receipt-{receipt_id}-v1"` and increments once per successful receipt or QC mutation. Lot uses `"v{lots.version}-s{stock_balances.version}-lot-{lot_id}-inventory-v1"` because S02 Lot embeds Stock; `lots.version` increments once when its own fields (`blocked`, `block_reason`) change, and the existing balance version makes the composite validator change on bucket/reservation representation changes. StockBalance uses `"v{stock_balances.version}-stock-{stock_balance_id}-v1"` if represented independently; increment once per changed balance row only. These use existing aggregate counters; no new counter is added except `lots.version`, required because S01 has none. Overflow fails closed. Backfill all existing lots to 1; enforce named CHECK; no index is needed for the version column. Preserve S01 FK/index constraints. Rollback may drop the proposed version column only when no F06-dependent lot/hold evidence exists; populated rollback refuses.

F06-006 exact S02 ReceiptInput only; received_at actual UTC/nonfuture; nonempty lines, unique PO-line IDs, Qty 1..4294967295. Derive SKU and exact unit_cost DECIMAL(18,6) from committed PO line; create one internal lot and one receipt_line per PO line, initialize its stock_balance buckets at zero, then atomically apply the physical arrival movement `quarantine_delta=+received_qty`. Preserve U(receipt_lines.lot_id). No client cost/accepted/rejected Qty/status/actor/movement/URL/version. Dates only per source/SKU policy. Cost remains historical receipt_lines data, never operational DTO. Receipt does not create a customer sale, reservation/customer allocation, finance entry, approval, settlement or other financial effect.

Cumulative actual quantity sums receipt_lines for the PO line only from parent receipts in `received`, `qc_pending`, `completed`, or `disputed`; only `draft` is excluded. No new dispute intake is introduced: existing `disputed` rows count as actual physical arrival if present. Sum must not exceed committed ordered Qty. Excess rejects whole command with 409 ALLOCATION_EXCEEDED; no receipt/lot/balance/movement/evidence consumption/completed idempotency result. Partial receipt is allowed. PO status is `partially_received` while any committed PO line has physical cumulative arrival below ordered Qty; it changes atomically to `received` only when every committed line is fully physically arrived, independent of QC.

New receipt commits directly as qc_pending: arrival entered quarantine with unresolved QC; no externally visible intermediate draft/received state. QC remains qc_pending until each line terminally accepted/rejected and no block remains; then completed. disputed is in S02 enum but no Stage 2 operation defines dispute intake; never set by inferred logic.

### S03 §7.1 lock protocol

Rank: scoped I row → current actor/session/role/grant guard → PO/receipt/version roots → SKU PKs ascending → lots ascending → balances by lot ID → stable details by type then numeric ID (PO lines, receipt lines, evidence/staging, QC, holds) → append movement/audit/completed idempotency. PO lines are details after SKU. Keep Stage 1 distributor-before-PO if both ever required; F06-006 does not lock distributor. Resolve complete systemic lot set before locks; incomplete/changed set rolls back and replans, never partial. F06-001..005 are read projections, no mutation locks; F06-023 is nonfinancial PO detail read only.

| Operation | Pre-resolve and lock set |
|---|---|
| F06-006 | Resolve PO-line/SKU IDs before TX; scan outside TX; I→fresh actor/session/role/grant guard→PO/receipt/version roots→SKU numeric ascending→new receipt/lot/balance→stable typed details (PO lines after SKU)→append movement/audit/completed receipt; preserve Stage 1 distributor-before-PO only if both needed; PO version once |
| F06-007 | Resolve receipt/QC source and complete receipt lot set before TX; after file I/O reauthorize before roots; I→fresh auth→PO/receipt roots→SKU ascending→lot ascending→balances by lot ID→stable QC/evidence/hold details→append movement/audit/completed receipt; incomplete set fails closed |
| F06-008 | Resolve full affected scope; I→fresh auth→PO/receipt roots if receipt-bound→SKU ascending→lot ascending→balance by lot ID→active hold/evidence detail→append history/audit; flag-only does not write balance |
| F06-009 | Resolve named hold and full systemic group; I→fresh auth→PO/receipt roots→SKU ascending→lot ascending→balance by lot ID→hold details→history/audit; currently denied |

After I/O, recheck session/MFA/grant, parent and staging fingerprints before roots. Review FK implicit locks/query plan at implementation. Never acquire lower-ranked row discovered after root; rollback/replan. Retry only verified S03 transient/deadlock, rollback whole transaction, max three total attempts, same intent, no I/O in transaction. Unique keys and locked sums protect quantity. Receipt/balance/movement/QC/hold/audit/evidence/I faults rollback together. No deleting possibly referenced object. After fresh authorization, return exact original idempotent result before stale-version guard. New receipt insertion has no existing receipt version root: lock PO root, create receipt at version 1.

## 6. F06-DES-R05 — quantity QC, systemic hold, identity and concurrency

Canonical QCInput remains S02 `{items:{line_id:id,quantity:qty,result:enum(release,reject,block),reason?:s500|null,evidence_id?:evidence|null}[]}`. Response remains canonical S02 `Receipt` with authorized version-bound additive `items[].qc_summary={accepted_qty,rejected_qty,blocked_pending_qty,uninspected_qty,unresolved_qty}`. One item per line per command; duplicate line is 422 VALIDATION_ERROR. For each line, `D=sum(all append-only qc_records.quantity)`; `uninspected=received_qty-D`; accepted/rejected/blocked_pending sum quantities by result; `unresolved=received_qty-accepted-rejected=blocked_pending+uninspected`. New quantity must be <= locked `uninspected`, else whole command 409 ALLOCATION_EXCEEDED. Mixed results on distinct lines count once; same-key exact replay adds no row/effect; changed intent is IDEMPOTENCY_CONFLICT; different-key repeat of dispositioned quantity is ALLOCATION_EXCEEDED; concurrent QC serializes on receipt/QC roots and recomputes D. Completion iff accepted+rejected=received and blocked_pending=uninspected=0. Any block stays unresolved/qc_pending. No reinspection/recovery without separate approval.

| Event | quarantine | released | blocked | Result |
|---|---:|---:|---:|---|
| Physical arrival q | +q | 0 | 0 | QC pending; physical movement |
| Release q | -q | +q | 0 | accepted +q; live branch denied by DEP-012 / POLICY_NOT_APPROVED |
| Reject q | -q | 0 | +q | rejected +q; no disposal/return |
| Quantity QC block q | 0 | 0 | 0 | blocked_pending +q; remains quarantined; no fake zero-delta ledger |
| Protective systemic hold | see below | see below | see below | separate hold state, not QC counters |

Physical total is conserved. Movement only for nonzero physical bucket delta. Stage 2 fixtures require reserved=0; no F03 schema/behavior. Systemic mutation with nonzero reservations is denied until separately approved F03 exception semantics. Hold removal never releases quarantine, rejected, or blocked quantity.

### BR-026 systemic consignment hold

Trigger/source is an authorized F06-007 QCInput item `result=block`; its immutable QC record scopes the systemic hold to every lot belonging to that exact `goods_receipt_id` (not other receipts for the PO). This is separate from the quantity-level unresolved QC row and F06-008 flag-only lot protection. Requires QC YES + PERM-09 + F06-API-007 in the same active role; Inventory RECORD and Owner REVIEW deny. Verify QC record, receipt line, lot and complete receipt lot set before mutation. Missing/mismatched/incomplete set fails closed, no partial effects, QC remains unresolved.

Atomically set `lots.blocked=true` for all affected lots and create one active consignment member hold per lot. For each already released quantity, reclassify released to blocked (minus/plus equal nonzero movement); keep quarantine/rejected unchanged. Already-quarantined lots get hold flag/history but no movement. Example before: R/L1 released4 quarantine2 blocked0, L2 released3 quarantine1 blocked0, L3 released0 quarantine5 blocked0; reserved=0. QC block 1 on L3 leaves it quarantined and unresolved. Systemic effect moves L1 released4→0/blocked0→4 and L2 released3→0/blocked0→3, with real movements; L3 remains q5, gets flag/history, no movement. Totals remain 6/4/5; all lots ineligible. L3 counters received5, accepted/rejected0, blocked_pending1, uninspected4, unresolved5; receipt remains qc_pending. No release/reinspection/disposal/return invented. All effects are all-or-nothing.

F06-008 is a separate flag-only command: it may set one lot's eligibility flag and immutable reason history, with no bucket/QC changes or movement. It requires verified in-scope source and authorized QC role; Inventory RECORD has no approved authority. The bounded permission/capability mapping is authorized by the owner record. No zero-delta ledger. No partial success for either command.

### Detail projections and exact hold DTOs

Add fields on detail only. F06-005 same PERM-08 receipt detail adds each line's `qc_records:[{id:decimal-string,quantity:uint32,result:release|reject|block,inspected_at:UTC}]`, numeric ID ascending; `[]` if none. These are the source IDs consumers may use. F06-002 same source read permission adds `active_holds:[{hold_event_id:decimal-string,source_qc_record_id:decimal-string,goods_receipt_id:decimal-string,scope:lot|consignment,reason:s500,created_at:UTC}]`, numeric hold ID ascending, always `[]` if none. No costs/private evidence. No list fields/routes.

`BlockLotInput={source_qc_record_id:id,reason:s500,evidence_id?:evidence|null}`. Server validates QC type/result, exact receipt/lot or receipt-scoped systemic set, and current state; unrelated IDs are denied. Future-only `UnblockLotInput={hold_event_id:id,reason:s500}`; no evidence field because unblock evidence binding is deferred while F06-009 stays default-deny. IDs come only from authorized projections; no guessed-ID contract. Reason is prose, not identity/taxonomy.

### D-F06-HOLD-01 (AUTHORIZED BOUNDED SYNTHETIC)

Add `lots.version INT UNSIGNED NOT NULL DEFAULT 1 CHECK lots_version_check(version>=1)` (§5). Proposed immutable `lot_hold_events`: id BIGINT UNSIGNED PK AUTO_INCREMENT; lot_id/source_qc_record_id/goods_receipt_id BIGINT UNSIGNED NOT NULL FK RESTRICT; scope ENUM(lot,consignment) NOT NULL; action ENUM(block,unblock) NOT NULL; reason VARCHAR(500) NOT NULL; evidence_id nullable FK document_evidence RESTRICT; actor_admin_id FK admin_users RESTRICT; lot_version INT UNSIGNED CHECK >=1; operation_key VARCHAR(120) NOT NULL UNIQUE; target_hold_event_id nullable; created_at DATETIME(6) NOT NULL per S01. Exact named constraints/order: `lot_hold_events_pk`; unique target key `lot_hold_events_target_key(id,action,lot_id,source_qc_record_id,goods_receipt_id,scope)`; `lot_hold_events_action_check`; `lot_hold_events_target_check` requiring `(action='block' AND target_hold_event_id IS NULL AND target_action IS NULL) OR (action='unblock' AND target_hold_event_id IS NOT NULL AND target_action='block')`; `lot_hold_events_lot_fk`, `_source_qc_fk`, `_receipt_fk`, `_evidence_fk`, `_actor_fk` all ON DELETE RESTRICT; `lot_hold_events_target_fk(target_hold_event_id,target_action,lot_id,source_qc_record_id,goods_receipt_id,scope)` references the unique target key ON DELETE RESTRICT; unique `lot_hold_events_unblock_once_unique(target_hold_event_id,action)`; indexes `lot_hold_events_lot_time_index(lot_id,created_at,id)` and `lot_hold_events_source_index(source_qc_record_id,lot_id,id)`. `target_action ENUM('block') NULL` is the constrained discriminator column and action CHECK requires it for unblock; this is enforced DDL, not application-only validation.

`lot_active_holds`: `hold_event_id BIGINT UNSIGNED NOT NULL PRIMARY KEY`; `action ENUM('block','unblock') NOT NULL DEFAULT 'block'`; `lot_id`, `source_qc_record_id`, `goods_receipt_id` BIGINT UNSIGNED NOT NULL; `scope ENUM('lot','consignment') NOT NULL`; `created_at DATETIME(6) NOT NULL`. The event table uses the same `action` ENUM. Exact compatible unique key `lot_hold_events_target_key(id,action,lot_id,source_qc_record_id,goods_receipt_id,scope)` is referenced by `lot_active_holds_event_fk(hold_event_id,action,lot_id,source_qc_record_id,goods_receipt_id,scope)` with ON DELETE RESTRICT. A child CHECK enforces `action='block'`, so this discriminator cannot represent an unblock in the active projection. All FK columns match signedness, integer width and ENUM definitions; validate FK column order, supporting indexes and enforced `INFORMATION_SCHEMA` constraints on MySQL 8.4. Keep `lot_active_holds_one_reason_unique(lot_id,source_qc_record_id)` plus the lot/source/receipt RESTRICT FKs. No cascade. Rollback refuses if any hold/history/F06 evidence exists. Event history is immutable; active table is projection.

### Mandatory implementation corrections — reviewed and owner-approved scope

1. API SKU references and `sku_id` filters use the opaque SKU public ID. Internal numeric `skus.id` is confined to database joins, locks and FKs.
2. The active-hold composite FK uses a same-type block-only discriminator and references an exact compatible unique key; migration verification must inspect the live MySQL constraint and its ordered column/type correspondence.
3. Preserve all six F14 type mappings. `po_commitment` accepts PERM-06 OR PERM-07 inside one active role, never a union across roles and never both permissions as a requirement.
4. Retain canonical `Receipt.source_document_id`. Its authorized identifier projection is separate from F14 metadata/content authorization.
5. Preserve F14-035 actor/session/expiry checks. Expired opaque handles return non-enumerating not-found and cannot reveal metadata or content.
6. Reconcile affected DTOs, version rules, permission matrices and acceptance claims with these corrections; do not add business policy.

Every active membership add/remove increments each affected `lots.version` once even if `blocked` and displayed reason text remain identical. `blocked=EXISTS(active holds)`; `block_reason` is reason on lowest numeric active event, NULL only when empty. Two identical strings remain distinct by event ID/source. Exact same-key replay returns original immutable response; changed intent is IDEMPOTENCY_CONFLICT. New key repeating active source/lot is denied; after removal, re-add requires a distinct new QC source and explicit fresh authorization, never automatic reopen.

F06-009 remains default-deny under DEP-012. Future separately authorized removal names one lot reason, or removes the complete consignment group atomically; partial group removal is denied. Recompute blocked from remaining holds, so removing one cannot clear another. Every changed membership bumps version. Removal is history only: no physical movement, bucket/QC/reservation/status change and never saleability. Tests: two identical reason texts/IDs, same-key replay, stale ETag, two concurrent distinct hold changes, remaining reason preserves blocked=true, systemic group all-or-nothing. No clear-all or stock-bucket unblock. No cause taxonomy, expiry/shelf-life rule, dispute hold, return/disposal/reinspection workflow.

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
| F06-DES-02 | PERM-08/09/10, F06-001..009/023 | Same-role matrix; owner REVIEW denied; Inventory RECORD cannot invoke QC; MFA/session; F06-003 denied |
| F06-DES-03 | F14-034..036 | Existing six exact type-scope fixtures and new three type fixtures; initial/replay/metadata/content DTOs; UUID header; same-key replay; wrong parent; revoke during I/O; one-use binding; no raw handle or generic read |
| F06-DES-04 | FR-INV-001, BR-025/026/028 | MySQL clean/upgrade/rollback refusal; over/full/partial/final receipt; versions; atomic faults; receipt/commit races |
| F06-DES-05 | FR-INV-001, BR-025/026 | Append-only quantity invariant; mixed/duplicate/repeat QC; QC/QC and QC/hold races; no block reuse or pre-QC sale; systemic full-set effects; reserved=0 |
| F06-DES-06 | F06-008/009, D-F06-HOLD-01 | duplicate active pair denied; overlapping sources; exact hold-ID unblock; no clear-all/movement; ETag/race |
| F06-DES-07 | D-F06-QC-XOR-01, S01 QCRecord | Direct SQL constraint tests; F09 migration only if authorized; no Stage2 return ID |
| F06-DES-08 | Architecture/testing standard, Admin Web | affected architecture/security/contracts/MySQL/concurrency, RTL/MSW, lint/type/format; no browser/CI/deploy |

## 9. Consolidated bounded owner authorization recorded

### Owner disposition — F06-API-008 success path (2026-12-11)

The explicit owner decision [OWNER_DECISIONS_2026-12-11_F06_FINAL_CLOSURE](../governance/approvals/OWNER_DECISIONS_2026-12-11_F06_FINAL_CLOSURE.md) supersedes the former open source-semantics question: defer F06-API-008 success until a distinct protective source and eligibility policy are approved. Keep the operation identifier and current `409 POLICY_NOT_APPROVED` fail-closed response with no effects. Do not mark it implemented or remove its requirement. F06-007 systemic consignment protection remains required. Successful F06-008 source binding/content is deferred; no Stage 3 authority is granted. The six controlled delta IDs and all exclusions remain unchanged.

Independent review may accept/reject each delta; none implies another or a gated branch.

1. **D-F06-PO-READ-01:** F06-API-023 `GET /api/v1/admin/receiving/purchase-orders/{id}`, A/read, no body/query, exact ReceivingPO/200/404, strong variant ETag using existing PO version only, fully received 404, safe final replay after auth, exact S02 preconditions/errors, PERM-F06-RECEIVING-PO-READ; no PERM-06/07.
2. **D-F06-GRANT-01:** exact §3 matrix; narrow F06-001/002 PERM-08/09/10 references; F06-003 denied pending PERM-F06-MOVEMENT-READ; QC-only PERM-09 YES for F06-007; Inventory RECORD denied; optional F06-008 Inventory block only with PERM-F06-LOT-BLOCK; F06-009 QC YES in PERM-09 remains necessary but insufficient under DEP-012, with additional PERM-F06-LOT-UNBLOCK proposed as a stricter guard; exact receiving_access projection; no role OR/seed. A remains A.
3. **D-F06-EVIDENCE-01:** add only the three F06 evidence types; preserve accepted F14 contracts/class/MFA; exact parent FKs, one-to-one binding, PERM-F06-EVIDENCE-STAGE and separate PERM-F06-EVIDENCE-READ limited to those types and same-role parent reads; no retention/deletion or PO/quote/catalog widening.
4. **D-F06-LOCK-01:** S03 §7.1 lock/retry; one PO increment per receipt; exact root versions; atomic arrival/ledger/audit/evidence/idempotency; exact qc_pending/completed and partially_received/received; no dispute, API cost, excess or finance effect.
5. **D-F06-HOLD-01:** typed QC-source history/active projection; source key (lot, QC record), server hold ID, action/reason/evidence/actor/version/key/time; no cause taxonomy; flag-only no movement; unblock only if explicitly accepted.
6. **D-F06-QC-XOR-01:** Stage2 receipt-only CHECK/FK/positive Qty/result/key; nullable reserved return_line_id; separate F09 adds canonical FK and replaces check with XOR before F09 QC; no F09 table/route in Stage2.

Live release, unblock, movement read, generic evidence access and F09 linkage remain fail-closed. All six named deltas remain preserved and are active only within the bounded synthetic scope in the owner authorization; no placeholder or speculative authority activates. Stage 2 implementation is submitted READY_FOR_REVIEW pending independent implementation review and does not change Stage 1/ARCH acceptance. Runtime routes and additive API contracts are limited to the authorized operations documented in this package and the operation registry.
