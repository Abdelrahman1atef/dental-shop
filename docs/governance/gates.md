# Stage-specific readiness

Maintain DESIGN-BLOCKING, BUILD-BLOCKING, INTEGRATION-BLOCKING, LAUNCH-BLOCKING, DOCUMENTATION-FIX and HOLD / POST-PILOT. A gate blocks its affected stage/function, not every part of a feature.

| Gate | Decision |
|---|---|
| DG-01 | Catalog publishing/approval permissions |
| DG-02 | Missing products and customer non-response before dispatch |
| DG-03 | Delivery coverage/validation |
| DG-04 | Bundle/campaign calculations |
| DG-05 | Contribution/reporting calculations |
| DG-06 | Restricted-product buyer eligibility |
| DG-07 | Invoice, privacy, finance and security design |

C-14 remains INTEGRATION-BLOCKING and operational evidence: notification before second delivery attempt. GAP-17 Q21 remains unresolved; no RPO/RTO, backup schedule, retention or provider assumed.

## Customer identity — IDENTITY-03

`DR-CUSTOMER-AUTH-001` was approved on 2026-12-06. This closes the DEP-022
customer authentication **design decision only**. Runtime Firebase project and
provider configuration, privacy/processor review, deployed Web session
topology, actual Google/email delivery evidence, recovery evidence, and
deployment authorization remain OPEN. Isolated synthetic implementation and
testing may proceed; synthetic evidence does not close any operational gate.
See [DEP-022](../delivery/dependencies.md#dep-022) and the
[IDENTITY-03 implementation record](../development/IDENTITY-03_DESIGN.md).

[Detailed gate actions](../architecture/supporting/Design_Gates_After_C02_2026-11-22.md). [Updated 62-finding triage](approvals/Dental_Pilot_Gap_Triage_After_C02_2026-11-22.xlsx). [Dependencies](../delivery/dependencies.md).

Documentation completeness, business approval, design/build/integration/launch readiness and implementation/test verification are independent. Legal, capital, storage, supplier, payment, courier, staffing, privacy, recovery and acceptance evidence obligations remain intact.


## F02-DRAFT-01 — DG-01 partial decision

[DR-F02-DRAFT-001](approvals/OWNER_DECISIONS_2026-12-07_CATALOG_DRAFT.md) resolves the draft-management actor decision only. Publication, document approval and legal/eligibility decisions are still OPEN. S04-G01 requires effective server capability projection, least-privilege enforcement and tests before affected UI acceptance. Evidence/media and legal dependencies apply only to their affected operations. See [design](../development/F02_DRAFT_CATALOG_DESIGN_PROPOSED.md). No operational gate closed.


[DR-F02-DRAFT-002](approvals/OWNER_DECISIONS_2026-12-07_CATALOG_IMPLEMENTATION.md) accepts the integrated design and authorizes scoped synthetic coding. S04-G01 runtime grant/capability evidence, all publication/legal and operational gates remain OPEN; no blocked operation may be activated merely because its shape is designed. Stage B is conditional.
## F02-DRAFT-01 implementation status (2026-12-07)

Stage A was implemented for synthetic local verification only. F02-API-007..014 have explicit owner grants and gated runtime routes. The OpenAPI contract for F02-API-026 is recorded, but its runtime route/grant is absent. Operations 015, 018, 020..023 and F14-API-022..024 remain BLOCKED/DEFERRED: no approved proof checklist, evidence/media schema and safe private preview store/scanner, or approved buyer-class vocabulary is present. All publication and deployment gates stay OPEN. See [task register](../development/TASK_REGISTER.md), [evidence](../development/TEST_EVIDENCE.md) and [review findings](../development/REVIEW_FINDINGS.md).
