# Dental Shop documentation

The business documentation baseline v1.0 remains a **candidate for owner acceptance** with independent review pending. Apply approved owner decisions and Governance v39 when determining implementation authority.

1. Read [scope and business purpose](business/product.md) and [approved authority/owner decisions](governance/authority.md).
2. Choose from the [14 feature specifications](features/README.md). Each preserves requirements, rules, data and source scenarios and specifies actors, guarded workflows, exceptions and functional UI behavior.
3. Apply [shared contracts](architecture/contracts.md), [permissions](architecture/permissions.md), [nine NFR](architecture/non-functional.md) and [detailed approved rules](governance/business-rules.md).
4. Use [open decisions and feature design readiness](delivery/readiness-matrix.md), [dependency evidence](delivery/dependencies.md) and [business gates](governance/gates.md).
5. Inspect [requirement-level source traceability](audit/requirements-traceability.json), [provenance](source-provenance.json), [maintenance ownership](architecture/representation-policy.md) and [actual validation/limitations](audit/final-validation-report.md).

COD confirms once at successful Checkout, reserves stock, freezes price and starts the 30-minute self-cancel window. Online holds stay 15 minutes. Egyptian mobile is mandatory; email is mandatory and verified for customer identity under approved IDENTITY-03 (`DR-CUSTOMER-AUTH-001`, 2026-12-06). Firebase Authentication is the sole customer credential provider; no SMS/OTP customer auth. This controlled supersession does not imply marketing consent. Runtime Firebase configuration, privacy/legal, provider integration and deployment gates remain open.

[New design inputs and legacy reset](design/README.md): every previous visual artifact and screen count is LEGACY / SUPERSEDED and excluded from authoritative reading. Functional requirements and business design gates remain. The separate legacy archive preserves historical evidence; no application source is changed and no new visual design is created.

Supporting XLSX, original SRS, workflow and ERD files are frozen functional evidence; maintained feature contracts and approved deltas control over stale labels. Evidence-internal historical links use their original archive context; they are not developer navigation. No exhaustive comparison of obsolete visuals or irrelevant historical snapshots is required.

## Technical foundation

Read the owner and Governance sources above first, then the [approved stack](Dental_Shop_Tech_Stack_v1.0.md), [technical handoff](Dental_Shop_Technical_Design_Master_Handoff_v1.0_AR.md) and S01–S05. S05 controls technical consolidation within the approved business scope.

- [01_Database_Design_and_Rules_PROPOSED.md](01_Database_Design_and_Rules_PROPOSED.md) (original evidence, apply the effective database reference)
- [02_API_Design_and_Rules_APPROVED.md](02_API_Design_and_Rules_APPROVED.md)
- [03_Laravel_Backend_Architecture_and_Rules_APPROVED.md](03_Laravel_Backend_Architecture_and_Rules_APPROVED.md)
- [04_React_Web_Architecture_and_Rules_APPROVED.md](04_React_Web_Architecture_and_Rules_APPROVED.md)
- [05_Final_Technical_Review_and_Agent_Rules_APPROVED.md](05_Final_Technical_Review_and_Agent_Rules_APPROVED.md)
- [Effective database authority](architecture/effective-database.md)
- [Operation index](architecture/api-operation-index.json) and [incomplete OpenAPI draft](architecture/openapi-draft.json)
- [Decision and gate registers](governance/foundation-registers.md)
- [Cross-layer traceability](architecture/cross-layer-traceability.md)
- [Development setup](development/GETTING_STARTED.md)
- [Flutter consumer compatibility](development/MOBILE_COMPATIBILITY.md)
- [Foundation report](development/FOUNDATION_SETUP_REPORT.md)
- [Implementation sequence](development/IMPLEMENTATION_ROADMAP.md)
- [Project status](development/PROJECT_STATUS.md), [task register](development/TASK_REGISTER.md), [engineering changelog](development/CHANGELOG.md), [test evidence](development/TEST_EVIDENCE.md) and [review findings](development/REVIEW_FINDINGS.md)
- [F06 Stage 3 implementation acceptance evidence crosswalk](development/F06_STAGE_03_IMPLEMENTATION_ACCEPTANCE.md)
- [F06 Stage 3 owner authorization (2026-12-11)](governance/approvals/OWNER_DECISIONS_2026-12-11_F06_STAGE_3_IMPLEMENTATION_AND_WORKFLOW.md) and [branch-selection direction (2026-12-12)](governance/approvals/OWNER_DECISIONS_2026-12-12_F06_STAGE_3_BRANCH_SELECTION.md)

## Testing and architecture verification

- [Testing and Architecture Verification Standard](development/TESTING_AND_ARCHITECTURE_STANDARD.md)
- [Verification source inventory](development/TEST_VERIFICATION_SOURCE_INVENTORY.md)
- [ARCH-BASELINE-01 implementation brief](development/ARCH_BASELINE_01_IMPLEMENTATION.md)
- [Architecture rule-to-test matrix](architecture/architecture-test-matrix.md)
- Local runner: `python scripts/architecture/verify_architecture.py --scope all` (or `backend`, `admin-web`, `customer-web`, `customer-mobile`, `contracts`, `meta`); produces a fresh local-only report in `.architecture-runs/`.
