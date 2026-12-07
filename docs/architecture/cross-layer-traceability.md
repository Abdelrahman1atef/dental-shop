# Cross-layer traceability

Join [authority](../governance/authority.md) and [GAP decisions](../governance/gap-decisions.json) to [requirements and owners](../audit/requirements-traceability.json), then use [S05 Appendix C](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md) for the DB, API, backend, web and scenario mapping. [S05 Appendices A and B](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md) retain technical checks and business scenarios. Use the [original test index](../audit/test-traceability.json) and [dependency records](../delivery/dependencies.md).

This mapping is structural. Slice delivery must attach executed test evidence to the affected identifiers.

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
