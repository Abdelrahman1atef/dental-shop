# 09 — GAP-19 Q1 / Repeated COD Refusals — Approved Business Rule / Implementation Working

| Field | Value |
|---|---|
| Document ID / Version | `GAP19-COD-2026-11-22.02` |
| Date | 2026-11-22 |
| Status | `APPROVED / OWNER OPTION B` for manual case-by-case review; implementation remains WORKING |
| Proposed source | `D-SS23` in `SS-PILOT/0.9` proposed ZIP `tables/decisions.csv` |
| Prior decision check | Current GAP-01…17 discuss two delivery attempts, COD collection/reservations and refunds, but do **not** approve recurring-customer COD refusal enforcement. GAP18 only covers language. |
| Change summary | Owner explicitly approved B on 2026-11-22; no auto-block, numeric threshold or blanket restriction; prior proposed numbers remain unapproved |
| Next action | No repeat of Q1; draft manual COD review SOP and acceptance tests; next independent candidate GAP-20 Q1 about order intake outside staffed hours |

## Scope boundary and source warning

- New decision-series `GAP-19`, not the legacy Hybrid GAP-19.
- Protect against repeat unjustified COD failures while avoiding unfair automatic restrictions, misclassifying a courier failure or customer exercising a legal right as misuse.
- **D-SS23 proposed a candidate '2 verified refusals in 30 days'. These numbers were NOT approved and are NOT policy.** No repeat count, time window, restriction duration, appeals SLA or personal-data retention is authorized by this draft.
- Existing two delivery attempts **per order** (GAP-12) is different from restrictions **across orders for one customer**. Do not change the two-attempt rule.

## Q1 — If the same customer repeatedly refuses or does not receive COD orders *without a justified reason*, how should the Pilot respond?

- **A:** Document cases, remind/contact customer, but no COD eligibility restriction during Pilot.
- **B (recommended):** Document verified causes, manual staff review and customer contact; permit an owner-reviewed **case-by-case** change to COD eligibility or request prepayment for future orders, with notice and opportunity to correct a mistake. No auto-block, and no numerical trigger is approved by choosing B.
- **C:** Automatic temporary COD restriction after repeated verified cases; a numeric threshold, duration, exceptions and customer remedy would need additional owner/Legal review **before implementation**.
- **D:** Defer policy choice until sufficient real delivery-refusal data and legal/operations review; no new restriction meanwhile.

**Approved answer / owner:** **B** on 2026-11-22: manual cause check and customer contact, case-by-case owner review before any future COD restriction or advance-payment condition, opportunity to correct errors; no automatic block or numerical trigger. Above A/C/D options are now historical alternatives, not pending questions.

## Criteria and responsibilities

- **BA decision close:** Choose response principle (or explicit defer with evidence trigger); assign owner and documented exceptions. Avoid made-up thresholds.
- **Implementation:** Track objective reason for failure (customer, courier, inventory, timing), no automatic COD restriction based merely on 'not delivered'; audit decision, approval and customer communication. Define manual review and reversible correction process if B selected. QA false positives; roles/access per GAP-17.
- **Launch:** `CONDITIONAL` for any proposed COD restriction function; real-world COD/provider/contracts/legal/consumer rights still have separate `BLOCKING` gates where applicable.
- **Responsible:** Owner/PO + Customer Support + Operations; Legal/Privacy review before applying restrictions to individuals.
- **External evidence:** Pilot delivery and cancellation data, courier failure codes, applicable customer rights and privacy guidance. Numeric threshold may be deferred pending actual data.


## Approved policy and acceptance evidence (LATEST — supersedes pre-approval text)

- **Source:** owner response «GAP-19 Q1: أختار B — التحقق من أسباب رفض COD المتكرر، والمراجعة اليدوية والتواصل مع العميل، ثم إمكانية تقييد COD أو طلب الدفع مقدمًا لكل حالة بمراجعة المالك، مع فرصة تصحيح الأخطاء وبدون حظر تلقائي أو حدود عددية معتمدة.».
- **Decision:** `APPROVED` / Option **B**, limited to manual, individually investigated, owner-reviewed COD eligibility decisions. No automatic bans/restrictions. A customer's justified refusal, operational failure, courier failure or statutory right cannot automatically count as misuse.
- **Implementation status:** `NOT_STARTED*` (source evidence not supplied; does not assert no work exists). Prepare a simple case log and manual review workflow; store original delivery evidence and a correction record; show proof of customer contact and owner sign-off before restricting COD or requiring prepayment; audit and reversible correction; test false positives and failure modes.
- **BA completion:** The choice of response principle is closed. No new numeric threshold/timeline question is warranted while delivery data/legal evidence is unavailable.
- **Launch readiness:** `CONDITIONAL` for any actual COD restriction feature, pending legal/privacy review, customer notice/rights checks and demonstrated UAT; independent payment, entity, courier and product launch blockers remain untouched.
- **No implied approvals:** two refusals / 30 days from proposed D-SS23, any restriction duration, appeal SLA, data retention time, or auto-scoring is **NOT APPROVED**.
- **Next:** draft SOP and test set; then `GAP-20 Q1` as one fresh operational policy trade-off if owner can decide the principle.
