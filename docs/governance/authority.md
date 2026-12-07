# Authority and approved deltas

1. Latest explicit approved owner decisions.
2. Governance v39 `PILOT-DECISIONS-2026-11-22.39` for unchanged decisions.
3. Development Documentation v1.1, draft engineering/design input.
4. Previous visual design artifacts, including design system and screen inventory v0.1: LEGACY / SUPERSEDED under the latest owner reset; no authority for new design. Functional requirements embedded in historical sources remain subject to levels 1–3.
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

B-01/B-02 and C-02 are resolved business-policy decisions. Their historical questions must not be reopened. IDENTITY-03's approved Firebase design controls customer verification/recovery; its controlled implementation and runtime evidence remain separate. C-14 notification evidence remains open. Preserve all other cancellation, inventory, finance, review and release controls.

The latest [design baseline reset](../design/README.md) supersedes all prior visual planning and screen-count targets. It preserves approved functional UI requirements and business gates. No new Figma design work during business/technical documentation correction.
