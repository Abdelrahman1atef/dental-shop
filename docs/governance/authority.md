# Authority and approved deltas

1. Latest explicit approved owner decisions.
2. Governance v39 `PILOT-DECISIONS-2026-11-22.39` for unchanged decisions.
3. Development Documentation v1.1, draft engineering/design input.
4. Visual references have no business or engineering authority. Under DR-UI-FOUNDATION-001 the specified existing Figma and UI-01/B0 are accepted as flexible, non-blocking preferences; other prior visual design artifacts remain LEGACY / SUPERSEDED. Functional requirements embedded in historical sources remain subject to levels 1–3.
5. Earlier development documentation, BA proposals and historical snapshots.

[Original owner register](approvals/LATEST_OWNER_DECISIONS_REGISTER_2026-11-22.md). [2026-12-06 communications approval](approvals/OWNER_DECISIONS_2026-12-06_COMMUNICATIONS.md). [Unmodified v39](approvals/Governance_v39_Original_UNMODIFIED.zip).

| Decision | Approved effect |
|---|---|
| DR-CLOSE-001 | Single Seller 1P: Customer Web, Customer Mobile, Super Admin. Supplier Dashboard/self-service and marketplace excluded. No automatic future authorization. |
| DR-CLOSE-002 | 62-finding review TRIAGED / ACTIONS TRANSFERRED. Outstanding actions/evidence remain; no implementation or launch approval. |
| DR-GAP14-COD-001 | Successful COD Checkout confirms once, reserves stock, locks price and starts 30-minute self-cancellation. No second confirmation or 24-hour expiry for its absence. Electronic 15-minute hold unchanged. |
| DR-C02-CONTACT-001 | Historical contact decision: Egyptian mobile mandatory; optional-email/authentication wording superseded by the owner's approved 2026-12-06 IDENTITY-03 Firebase design. No implied marketing consent. Restricted-SKU eligibility separate. |
| DR-CUSTOMER-AUTH-001 | Approved 2026-12-06: controlled partial supersession of DR-C02-CONTACT-001. Firebase Authentication is the sole customer identity provider; verified email and Egyptian mobile are mandatory. Mobile is not an authentication/recovery factor. Synthetic implementation is authorized; operational gates stay open. |
| DR-F13-COMMS-001 | Gmail API initial operational email provider; FCM for existing optional mobile order-status push. Preserve approved IDENTITY-03; provider direction only, no implementation or operational gate closure. See [decision](approvals/OWNER_DECISIONS_2026-12-06_COMMUNICATIONS.md). |
| DR-F02-DRAFT-001 | Approved 2026-12-07: named OWNER only for F02-DRAFT-01 draft management, explicit scoped grants; publication and all other gates remain open. [Decision](approvals/OWNER_DECISIONS_2026-12-07_CATALOG_DRAFT.md). |
| DR-F02-DRAFT-002 | Approved 2026-12-07: integrated F02-DRAFT-01 design and scoped synthetic implementation authorized; Stage A and conditional Stage B, no operational gate closure. [Decision](approvals/OWNER_DECISIONS_2026-12-07_CATALOG_IMPLEMENTATION.md). |

| DR-UI-FOUNDATION-001 | Approved 2026-12-07: flexible Figma/UI-01/B0 visual foundation; Figma authoring deferred and non-blocking, routine presentation adaptations permitted within approved scope. No implementation, feature, gate or F02 acceptance. [Decision](approvals/OWNER_DECISIONS_2026-12-07_UI_FOUNDATION.md). |
| DR-F02-DRAFT-003 | Approved 2026-12-07: Stage A accepted for synthetic progression; scoped Stage B evidence/media authorized. No F02 DONE or operational gate closure. [Decision](approvals/OWNER_DECISIONS_2026-12-07_CATALOG_STAGE_A_ACCEPTANCE.md). |
| DR-F02-DRAFT-004 | Approved 2026-12-08: Stage B finite synthetic progression accepted; no F02 DONE or gate closure. [Decision](approvals/OWNER_DECISIONS_2026-12-08_STAGE_B_AND_UI_IMPLEMENTATION.md). |
| DR-UI-FOUNDATION-002 | Approved 2026-12-08: bounded UI-FOUNDATION-01 implementation at sequence 3a, before purchasing/inventory; existing client journeys only. [Decision](approvals/OWNER_DECISIONS_2026-12-08_STAGE_B_AND_UI_IMPLEMENTATION.md). |
| DR-UI-FOUNDATION-003 | Approved 2026-12-08: UI-FOUNDATION-01 accepted for synthetic progression only; remaining evidence tracked; sequence 4 F07/F06 design only authorized. [Decision](approvals/OWNER_DECISIONS_2026-12-08_UI_ACCEPTANCE.md). |
| DR-F07-F06-001 | Approved 2026-12-08: bounded integrated design acceptance; controlled deltas and affected prerequisites remain open. [Decision](approvals/OWNER_DECISIONS_2026-12-08_F07_F06_STAGE_1.md). |
| DR-F07-F06-002 | Approved 2026-12-08: Stage 1 synthetic procurement only, subject to prerequisite acceptance. No operational or successor-stage authorization. [Decision](approvals/OWNER_DECISIONS_2026-12-08_F07_F06_STAGE_1.md). |
| DR-F07-PROC-001 | Approved 2026-12-09: corrected D-F14-PROC-01/02 and D-F07-03 for bounded synthetic implementation only; exact evidence/quote scope and exclusions are recorded in the [owner decision](approvals/OWNER_DECISIONS_2026-12-09_F07_PROCUREMENT.md). DEP-017/033 and all operational gates stay OPEN; no production grants, physical retention/deletion, F07-005 or PO stages. |
| DR-F07-PO-001 | Approved 2026-12-09 at baseline `aaa2830f3a7071f1faa1f5e7baca85369d2d777d`: corrected F07 PO controlled delta v2 for bounded synthetic implementation only, including exact PO schema/revision/history, F07-010..017, PO-only F14-016/017, PO evidence type/read additions and scoped authorization. See [owner decision](approvals/OWNER_DECISIONS_2026-12-09_F07_PO.md). DEP-004/014/017/033 and operational gates remain OPEN; owner-authored approval and unproven quote pack equivalence fail closed; F07-005 and successor scope excluded. |
| F06 Stage 2 final runtime disposition | Approved 2026-12-11: defer the F06-API-008 success path pending distinct protective source and eligibility policy; retain its identifier and fail-closed 409 with no effects; F06-007 systemic consignment protection remains required. [Decision record](approvals/OWNER_DECISIONS_2026-12-11_F06_FINAL_CLOSURE.md). No Stage 3 authority. |
| F06 Stage 2 acceptance / Stage 3 prerequisite design | Approved 2026-12-11: accept the bounded synthetic Stage 2 implementation at `8ed8c99d6a4d21685b6ac8943198dcb59082b1ed` within recorded review limitations, preserve F06-008 deferral, and authorize Stage 3 prerequisite design only. [Verbatim owner record](approvals/OWNER_DECISIONS_2026-12-11_F06_STAGE_2_ACCEPTANCE_STAGE_3_DESIGN.md). No Stage 3 implementation, F06 DONE, operational readiness, or Stage 4 authority. |

B-01/B-02 and C-02 are resolved business-policy decisions. Their historical questions must not be reopened. IDENTITY-03's approved Firebase design controls customer verification/recovery; its controlled implementation and runtime evidence remain separate. C-14 notification evidence remains open. Preserve all other cancellation, inventory, finance, review and release controls.

The [design entry point](../design/README.md) preserves the historical reset and records the latest flexible visual foundation. Screen-count targets are not binding. Approved functional UI requirements and business gates remain unchanged; Figma completion is not a coding gate.
