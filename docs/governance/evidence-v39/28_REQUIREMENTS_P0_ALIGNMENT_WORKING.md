# 28 — Proposed P0 requirements and manual-process alignment — WORKING (not a new GAP)

| Control | Value |
|---|---|
| Date / version | `2026-11-22 / P0-ALIGNMENT-WORKPLAN.01` |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.39` |
| Status | `WORKING / RECOMMENDED_ONLY / EVIDENCE AND TRACEABILITY TASK` |
| Change summary | GAP37 closed A; no justified GAP38 established; shift to checking proposed P0 requirement baseline rather than extending the questionnaire |
| Next action | Prepare actual requirement-by-requirement traceability map and evidence log before asking for any new business trade-off |

## Evidence and safeguards

- The `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` is `PROPOSED`, not automatic approval of 21 P0 requirements or any operational SLAs.
- `tables/requirements.csv` contains 21 rows marked `P0`; some allow manual execution. Their implementation priority and acceptance examples should be checked against latest Owner decisions GAP01–37 and GOV001. Treat acceptance examples with numbers only as examples, not approved policy.
- GAP17 Q1–Q20 finance decisions are approved; Q21 backup/DR remains `UNANSWERED`. GAP01–17 group confirmation `RC-003` retains evidence-dependent deferrals. New Pilot features approved after GAP17 must be explicitly added to requirement traceability, without silent promotion of other BA PROPOSED assumptions.
- Core launch evidence remains missing for legal/tax, product classifications, warehouse and distribution, payment/COD, carrier and margin/working capital. **No launch authorization**.

## BA/controller work sequence

1. For each P0 proposed requirement and manual-allowed procedure, show source ID, current owner-approved business rule (or none), original proposal wording, risk, evidence dependency, implementation UAT and launch gate. Label `APPROVED`, `PROPOSED_ONLY`, `DEFERRED_EVIDENCE`, `IMPLEMENTATION_ONLY`, or `POSSIBLE_CONFLICT` without changing the owner's decisions.
2. Crosswalk new approved Pilot features from GAP18–36 separately (AR/EN apps, COD review, 24/7 order intake, login requirement, out-of-stock interest, manual amendment, one shipment, reorder, push, expiry and low-stock alerts, delivery and margin dashboards, supplier claims, bundles/campaigns, quote comparison). Exclude GAP27 assistant delegation, GAP30 saved addresses/branches and GAP37 customer analytics from Pilot.
3. Request real supplier/finance/carrier/legal evidence for deferred trade-offs. Produce FR/UAT drafts based only on approved rules; estimate feasibility/cost before asking Owner to change feature scope.
4. **Do not automatically open GAP38.** New single A/B/C/D owner question requires an identified nonduplicate business choice, the evidence to decide now, and a reference showing absence from owner approvals. If none, report none.

## Closure / owner communications

This is **a planned review**, not a completed P0 audit or new owner approval. BA stage closure requires reconciliation with source citations and signed-off requirement mapping; implementation/launch remain separate. Project Files upload not verified.
