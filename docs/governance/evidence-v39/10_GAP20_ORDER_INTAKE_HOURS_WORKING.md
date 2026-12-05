# 10 — GAP-20 Q1 / Customer Order Intake Outside Operating Hours — WORKING

| Field | Value |
|---|---|
| Document ID / Version | `GAP20-ORDER-HOURS-2026-11-22.02` |
| Date | 2026-11-22 |
| Status | `OWNER-APPROVED / CHOICE A` for order-intake principle; actual hours/SLAs `DEFERRED`; implementation evidence absent |
| Provenance | `D-SS16` in `Reference/...BA_Proposed.zip` `tables/decisions.csv`: ساعات العمل وCOD handover/closing, proposed Sun–Thu 09–17 but **NOT APPROVED** |
| Prior approved decision check | GAP-12 two delivery attempts; GAP-14 reservation 15 minutes electronic payment, COD 24-hour unconfirmed expiry; GAP-17 financial reconciliation. No explicit answer to whether a customer can submit a purchase outside staffed operating hours. |
| Change summary | Owner approved `GAP20-Q1/A` 24/7 Web/Mobile checkout; no actual operating schedule, staffing SLAs or provider terms approved |
| Next action | Document FR/UAT and customer disclosures for out-of-hours checkout; research actual staffed operating hours and provider handovers; do not re-ask Q1 |

## Question Q1 — What should the Pilot allow outside published staffed processing hours?

- **A (recommended):** Customer Web/Mobile can place and pay for orders anytime, but review/packing/confirmation and carrier handover happen in the next **published** operating window; show clear text to avoid promising immediate processing. The 15-minute payment reservation and 24-hour unconfirmed COD rule remain as previously approved.
- **B:** Browsing anytime but accepting new orders / checkout only during declared staffed service hours (requires accurately published business-hour calendar and checkout gating).
- **C:** Browsing anytime and submit a nonbinding request outside hours, while formal order/payment only after team review; new conversion/process impact requires acceptance design, must not silently override existing payment/COD flow.
- **D:** Defer this choice pending actual team shifts and courier/PSP capability; evidence = staffed processing windows, delivery pickup cutoffs, customer-service availability.

**Historical pre-approval options above; owner selected A on 2026-11-22.** Exact workdays, opening/closing hours, COD transfer schedule, response SLAs and courier pickup cutoffs are **DEFERRED** awaiting staffing/contracts. The example in source D-SS16 was only a PROPOSED assumption. No automatic promises or new financial rules.

## Stage closure and roles

- **Owner:** Project Owner/PO for order-intake principle; Operations/Fulfillment to propose real schedules after evidence.
- **BA decision closure:** explicit owner A/B/C/D and any exception boundaries, or defer with evidence trigger.
- **Implementation:** conditional order/checkout availability, status/cutoff explanations, accurate checkout confirmation, preserving GAP-14 inventory locks and GAP-17 payment handling; QA cases outside shift, holiday, reservation expiry and failed payment.
- **Launch:** `CONDITIONAL` until service-time disclosures and tests verified; existing legal/entity/provider `BLOCKING` gates not affected.


## Owner-approved resolution — ACTIVE (supersedes the pre-approval question above)

- **Owner source:** «GAP-20 Q1: أختار A — استقبال وإتمام طلبات العملاء والدفع عبر Web/Mobile في أي وقت 24/7، مع تنفيذ المراجعة والتجهيز والتسليم للناقل خلال ساعات التشغيل المعلنة، ودون اعتماد ساعات عمل رقمية أو تغيير قواعد الحجز السابقة.»
- **Decision `APPROVED / A`:** Web/Mobile accept and complete purchases and payments anytime 24/7; staff review/packing and carrier handover take place during published working hours, with disclosure during checkout/order confirmation. The choice concerns intake policy, not round-the-clock staffed operation or availability SLA.
- **Not approved / `DEFERRED`:** exact opening days/hours, public holidays schedules, response/delivery cutoffs, courier pickup and COD collection schedules; legal and PSP/transport contractual validation where relevant.
- **Preserved:** electronic checkout inventory reservation 15 min; unconfirmed COD 24h expiry; owner-approved policies GAP-01…19 and security Q21 unanswered.
- **Implementation acceptance (`NOT_STARTED*`, no evidence):** successful and failed payment outside hours, order confirmation with realistic processing message, Arabic/English UX on both apps, daylight/holiday/weekend operations, expiry and refund exceptions, no promise of immediate fulfillment. Formal verified tests required for `VERIFIED`.
- **Launch `CONDITIONAL`:** demonstrable working-hours disclosure, accurate order handling and QA, with unrelated blockers retained.
- **Next:** draft user-facing wording and test cases, get actual Ops schedule, and only consider *new* unrelated business question `GAP-21 Q1`.
