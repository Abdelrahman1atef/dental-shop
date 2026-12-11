# Cross-layer traceability

Join [authority](../governance/authority.md) and [GAP decisions](../governance/gap-decisions.json) to [requirements and owners](../audit/requirements-traceability.json), then use [S05 Appendix C](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md) for the DB, API, backend, web and scenario mapping. [S05 Appendices A and B](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md) retain technical checks and business scenarios. Use the [original test index](../audit/test-traceability.json) and [dependency records](../delivery/dependencies.md).

This mapping is structural. Slice delivery must attach executed test evidence to the affected identifiers.

## F06 Stage 2 receiving and QC — bounded synthetic implementation (DR-F06-STAGE2-OWNER-01)

Corrective disposition: local R01–R08 implementation fixes are recorded in the [amended package](../development/F06_STAGE_02_PREREQUISITES_PROPOSED.md#focused-implementation-correction-disposition--2026-12-10). F06-008 is present only as an explicitly fail-closed `POLICY_NOT_APPROVED` operation until a distinct authorized source branch is decided; it creates no effect. Six controlled delta IDs and all stage exclusions remain unchanged. Local verification is not independent acceptance.

| Requirement / rule | Operations | Implemented scope | Evidence / disposition |
| --- | --- | --- | --- |
| FR-INV-001, F06-DES-01..08 | F06-API-001/002/004/005/006/007/008/023 | Canonical lot, receipt, QC, hold history, immutable movements and balance projections; opaque SKU public IDs; cumulative receiving; QC reject/block; systemic consignment holds; F06-008 success deferred pending distinct authorized source semantics | `InventoryProjection`, receiving controllers/services, migration `2026_12_10_000001`; MySQL acceptance in [F06 implementation evidence](../development/TEST_EVIDENCE.md#f06-stage-2-bounded-synthetic-implementation--2026-12-10). |
| F14 typed evidence, F14-035 actor/session/expiry | F14-API-034/035/036 extensions | Three additive F06 evidence types preserve existing six permission mappings; identifiers are not content grants; expired handles stay unreadable | `ProcurementEvidenceController`, `PurchasingAuthorization`; permission and expiry checks in `ProcurementQuotesMySqlTest`. |
| Bounded change control | Six retained F06 delta IDs | F06-003/009 and live release/reinspection stay absent or fail-closed; no excluded F03/F07/F09/later-stage behavior | Owner authorization at reviewed commit `92d574a028b6426449d8c966d245e5b0e841b68d`; READY_FOR_REVIEW only, independent implementation review pending. |

## F06 Stage 3 count and adjustment prerequisite design — PROPOSED, no runtime authority

| Requirement / rule | Existing S02 operations | Proposed data/service/UI mapping | Status and evidence |
| --- | --- | --- | --- |
| FR-ADM-SS03, FR-INV-003; BR-030/031; TC-FR-ADM-SS03, TC-FR-INV-003 | F06-API-010..020 unchanged; F06-003 read remains denied; F06-021/022/024 are proposed/unregistered only | Canonical `stock_counts`, `stock_count_lines`, `stock_adjustments`, immutable recount/outcome records; Count/Adjustment services; Super Admin count/recount/checker journey | [Corrected Stage 3 prerequisite proposal](../development/F06_STAGE_03_PREREQUISITES_PROPOSED.md), READY_FOR_REVIEW / PROPOSED. All behavior tests NOT RUN; no schema, route, grant, registry/OpenAPI or UI activation. DEP-014 remains launch-blocking. |
| D-F06-01/02 refinement; `D-F06-COUNT-ACCESS-01` / COUNT-R01 | Proposed F06-API-024 candidate read; unscoped PERM-10 only, PERM-11 parent-scoped | Nonfinancial count candidate discovery and same-role permission boundary; no reuse of F06-001/002 PERM-08 or QC PERM-09 | Proposed only. F06-012 must revalidate under lock; no route/grant activation. |
| `D-F06-COUNT-ZERO-01` / COUNT-R02; `D-F06-COUNT-ADJUSTMENT-SNAPSHOT-01` / COUNT-R03 | F06-018 response refinement; F06-019/020 binding retained | No-op operation result without fake resource; immutable adjustment source/balance/movement basis and approval hash | Proposed contract/DDL only; acceptance matrix covers no-op, stale snapshots, constraints and atomic posting; all NOT RUN. |
| `D-F06-COUNT-EVIDENCE-01` / COUNT-R04; `D-F06-COUNT-LEDGER-READ-01` | Recount evidence schema refinement; F06-003 remains denied | Per-event typed proof, detail-only event history, exact conditional hold event ID, Count/Lot ETag invalidation | Proposed only; no F14 type/grant, hold operation, ledger endpoint or OpenAPI activation. |

F06 Stage 2 owner acceptance and F06-008 deferral are recorded separately; acceptance of Stage 2 does not approve any Stage 3 proposal. Preserve all F06-008/009, F06-003, F03, F09, F07 and later-stage boundaries.

## F07 Stage 1 procurement evidence and quotations — synthetic scope (DR-F07-PROC-001)

| Requirement / rule | Operations | Implemented scope | Evidence / disposition |
| --- | --- | --- | --- |
| FR-PUR-002, WF-04, PERM-05 | F07-API-006/007/008 | Finance/MFA scoped quote list/detail/append-only facts, canonical `distributor_quotes`, exact decimal strings, staged typed initial evidence; distributor approval state is not changed | `DistributorQuoteController`, migration, `ProcurementQuotesMySqlTest`, Admin Web `DistributorQuotePanel`; local evidence in [bounded implementation record](../development/TEST_EVIDENCE.md#f07-stage-01-controlled-procurement-evidence-and-quotes-2026-12-09). |
| FR-PUR-002, BR-061 proposal only, DEP-033 | F07-API-009 | Stable paginated comparison projection reports `unknown / criteria_unapproved` for every row; no ranking or selection | Same backend/UI contract tests; BR-061 is not fully satisfied and DEP-033 remains OPEN. |
| F14 typed private evidence, DEP-017 | F14-API-034/035/036; F07-003/004/008 typed link fields | Synthetic staging, authorized metadata/content, actor/session-bound one-way handle, scan-before-use, initial typed link only; no cleanup/deletion worker | `ProcurementEvidenceController`, `PurchasingAuthorization`, existing private storage/scanner boundary and MySQL tests. DEP-017 and operational storage/scanning remain OPEN. |
| Prior bounded distributor facts | F07-API-001..004 | Independently reviewed GREEN source scope, preserved and extended only for authorized initial terms binding | Prior exact evidence and review disposition remain separately recorded; current implementation does not claim new independent acceptance. |

F07-005 remains absent. At the time of the preceding quote/evidence slice, F07-010..019 were not yet implemented; the bounded PO implementation is recorded in the following DR-F07-PO-001 section. No receiving, stock, production grant or operational evidence behavior is included.

## F07 Stage 1 PO & Approvals — bounded synthetic scope (DR-F07-PO-001)

| Requirement / rule | Operations | Implemented scope | Evidence / disposition |
|---|---|---|---|
| FR-PUR-001, BR-024, WF-04, PERM-06/07, DEP-014 | F07-API-010..017 | Canonical PO draft/list/detail/PATCH, immutable submit revision, reject-to-draft history, designated-owner approval guard, and off-platform commitment assertion; typed evidence uses the accepted `po_line_source`, `po_owner_decision`, and `po_commitment` types. | `PurchaseOrderController`, `PurchasingAuthorization`, migrations `2026_12_09_000001/000002`, Admin Web `PurchaseOrderPanel`; local tests in [PO implementation evidence](../development/TEST_EVIDENCE.md#f07-stage-1-po--approvals-bounded-implementation-2026-12-09). |
| F14-016/017 PO-only overlay; DEP-014/017 | F14-API-016/017; F14-API-034..036 | Approval history is restricted to a specifically readable PO; PO-bound evidence content requires the current authorized PO reader and type-specific grant. Catalog evidence remains unchanged. | OpenAPI and backend routes/controllers follow DR-F07-PO-001. Synthetic scope only; no general approval browsing, operational retention/deletion or production storage claim. |

Owner approval of the bounded technical delta is recorded separately from implementation review. Submission status is READY_FOR_REVIEW, not independent acceptance or DONE. Owner-authored PO approval remains denied pending DEP-014; PO submission without established unit/provenance evidence fails closed. DEP-004/014/017/033 and all operational gates remain OPEN. F07-005, F06, receiving/QC, inventory and later stages remain excluded.

[FOUNDATION-01](../development/TASK_REGISTER.md) records S02 transport, S03 exception handling and S04 web foundation evidence. Its fixtures cover shared mechanics only. Operation-specific DTO, route and consumer evidence remains open at the affected gates.


[IDENTITY-02](../development/IDENTITY-02_DESIGN.md) maps FR-AUD-001/004,
BR-056/057 and PERM-21 to the admin MySQL slice, Laravel identity boundary,
Admin Web client and [synthetic acceptance evidence](../development/TEST_EVIDENCE.md#identity-02-implementation-verification).
The effective registry preserves the original F14 operation IDs and adds
F14-API-025–033 under the approved design delta. F14-API-013 remains gated.


[FA-29–FA-35](../development/REVIEW_FINDINGS.md#identity-02--independent-review-corrections-fa-29fa-35)
attach local evidence to F14 authentication, staff command and recovery contracts,
S03-G05/G06/G14 and S05-R05/R06. Receipt-only recovery retains the approved
operation IDs. It cannot initiate an effect on a missing receipt. See the
[correction evidence](../development/TEST_EVIDENCE.md#identity-02-independent-correction-evidence).

[IDENTITY-03](../development/IDENTITY-03_DESIGN.md) implements the approved
Firebase customer-auth design for F01 FR-ACC-001/005, BR-002/069 and
F01-API-001..017. The controlled delta partially supersedes
DR-C02-CONTACT-001 (email required and verified for identity, mobile remains
contact only), supersedes historical TC-C02-EMAIL-OPTIONAL, and retains
TC-FR-ACC-001/005, WF-10, FR-AUD-001/004 and BR-056/057 without expanding
their business scope. F01-API-003, 007..010 are retired; 017 is identity
synchronization. DEP-022 runtime, DEP-017 privacy, DEP-016 recovery, S03-G03,
S04-G03, DEP-018, DG-06, S04-G01/F14-API-013 and provider/deployment gates
remain open. See the corresponding test evidence; synthetic evidence does
not close these gates.

## F02-DRAFT-01 — current traceability disposition (2026-12-07)

| Requirement / rule | Operations | Implemented scope | Evidence / disposition |
| --- | --- | --- | --- |
| FR-CAT-001, FR-CAT-003; BR-004, BR-005 | F02-API-007..014 | Synthetic category and draft SKU administration, guarded by explicit owner grants; no publication, price or stock mutation | `DraftCatalogController`, migration, independent-process MySQL feature tests and Admin Web/IdentityPanel transport tests. CAT-A01..04 PASS LOCAL — SYNTHETIC, including focused R13–R15 corrections; approved audit events are `catalog.category_created`, `catalog.category_updated`, `catalog.sku_created`, and `catalog.sku_updated`. Submitted READY_FOR_REVIEW; independent acceptance remains pending. |
| F02 review workflow | 015 | Blocked pending approved source-proof/tracking checklist | No runtime route or grant |
| F02 eligibility rules | 022/023 | Blocked pending approved buyer-class vocabulary; do not activate rules | No runtime route or grant |
| Private catalog evidence | F14-API-022/023/024 | Synthetic catalog_product_evidence upload, scoped metadata read and private download; no generic evidence access | Local Stage B MySQL/controller tests; independent review pending; operational storage/scanner gates OPEN |
| Pending product evidence link | F02-API-018 | Draft SKU linkage only, `pending`, parent ETag/version/audit/receipt; no approval transition | Local Stage B MySQL/controller tests; independent review pending |
| Private draft media | F02-API-020/021/026 | Private JPEG/PNG upload, unlink with retained bytes, same-origin authorized private preview | Local Stage B MySQL/controller tests; DEP-017 retention and deployment/storage/scanner gates OPEN |
The operation index/OpenAPI draft describe contract coverage, not production route availability. Stage A remains READY_FOR_REVIEW — SYNTHETIC. Stage B synthetic implementation evidence is in [TEST_EVIDENCE](../development/TEST_EVIDENCE.md); independent review remains pending. Stage B is not DONE. 015 and 022/023 remain policy-blocked. DEP-017 retention, operational storage/scanner, S04-G01, DEP-018/036, DG-01/DG-06, Firebase/provider/topology/deployment gates remain OPEN.
