# 25 — GAP-35 / Bundled product offers & promotional campaign scope — APPROVED / IMPLEMENTATION EVIDENCE OPEN

| Control | Value |
|---|---|
| Date / version | `2026-11-22 / GAP35-BUNDLES-CAMPAIGNS.02` |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.37` |
| Status | `ACTIVE / APPROVED OWNER FEATURE SCOPE; EVIDENCE/IMPLEMENTATION STILL OPEN` |
| Change summary | Owner approved Option C: in-Pilot management of multi-product bundles and detailed promotional campaigns in Super Admin; detailed campaign rules, budget, discounts and technical cost still unapproved |
| Next action | Gather SKU, margins and legal evidence, draft controlled FR/UAT; next separate GAP36 supplier-comparison/planning scope is UNANSWERED |

## Source-backed non-duplication

- **Already approved GAP16:** limited discounts to selected products/customer segments only **after the owner's approval**, and no loss-making sales without approved loss budget. Owner approves *all* sale-price changes and discounts. This remains a live rule regardless of any GAP35 answer.
- BA ZIP (PROPOSED) `tables/requirements.csv` `ADM-SS18`: «حملات سعر/حزم مركبة بعد إثبات هامش» with proposed acceptance about not going below a price floor without approval. Priority P2, Phase P3; does **not** authorize a Pilot promotion feature or establish a numeric price floor.
- **New separate issue:** whether first Pilot should have structured **multi-item product bundles** or a configurable **promotion/campaign workflow** in Super Admin, beyond manually approved limited product discounts.

## Historical GAP35-Q1 options — OWNER HAS NOW APPROVED C (see active decision below)

- **A (recommend for focused Pilot):** No bundled-package product offers or separate campaign management in first Pilot. Keep already-approved manually authorized limited SKU/customer segment discounts, and reevaluate bundles/campaigns after Pilot.
- **B:** Include *simple pre-defined multi-product bundles* in first Pilot; bundles must be configured/reviewed and discounts authorized by Owner under GAP16. Exact price/margin/stock allocation/return handling after documented data and cost/legal review, not preapproved now.
- **C:** Include bundle offers **and detailed promotional campaign tools** inside Super Admin in first Pilot; rules, channels, budgets, eligibility, start/end, inventory and accounting treatment remain unapproved until evidence and specification.
- **D:** Defer scope decision until real SKU/customer demand, supplier cost and promotion economics are studied; do not automatically add a feature in Pilot.

| Dimension | Current classification |
|---|---|
| Decision | `NEEDS_OWNER_DECISION / UNANSWERED` |
| Implementation | `NOT_STARTED*` — no supporting build evidence, not proof of no work |
| Launch | `CONDITIONAL` if included; `NON_BLOCKING` if excluded; financial/law gates unaffected |
| Responsible | Owner/PO for scope; Finance/Pricing + Merchandising/Product for evidence; Tech/QA for estimates/tests; Legal as applicable |

**No automatic assumptions:** Do not change GAP16 discount approval, tax logic, profit/contribution formulas, FEFO, stock reservation, product legality, returns rules, or fixed numeric thresholds. Don't expand apps or create a third-party marketplace.


## ACTIVE OWNER APPROVAL — `GAP35-Q1/C` — 2026-11-22

**Owner's explicit message:** «GAP-35 Q1: أختار C — إضافة نظام لإدارة باقات المنتجات والحملات الترويجية داخل Super Admin خلال الـPilot، مع إبقاء شروط الحملات والميزانية والخصومات التفصيلية والتكلفة الفنية غير معتمدة لحين الدراسة. سجّل القرار أو التأجيل حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP ونقطة الاستئناف والإصدارات والأرشيف، ثم انتقل إلى سؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون اعتماد تفاصيل أخرى بالافتراض.»

- **Decision = `APPROVED / C`**: add **bundled multi-item product offers and promotional-campaign management** inside **Super Admin** during first Pilot. The separate Customer Web/Mobile offer displays and checkout calculations should be designed and tested only after the detailed rules are authorized. No other app added.
- **Unapproved and evidence-dependent:** actual bundles, SKU classification/legality, offer eligibility, specific promotions, percentage/amount, discount combining, launch/expiry times, prices/margin/loss budgets, customer segment criteria, coupons, forecast, channels, financial posting and return handling. Technical sizing/cost and UAT details not approved. Label these `DEFERRED` if linked to research, `IMPLEMENTATION TASK` for technical tasks; seek Owner decision only for actual policy trade-offs.
- **Nonnegotiable existing controls (not new approvals):** all sale price changes and discounts require Owner approval (GAP16); no loss making without approved loss budget + Owner approval; no sale of unavailable stock/incorrect lot FEFO (GAP14); cancellation/returns policies GAP12/GAP13 apply; reconciliation GAP17 remains mandatory; no autonomous offer launch or stock posting assumed.
- **Implementation = `NOT_STARTED*`** = no build proof available; **Launch = `CONDITIONAL`** for this approved in-Pilot feature, and core regulatory/provider/finance gates remain blocking.
- **BA scope closure:** approved C; detailed FR/UAT still requires real SKUs, landed cost and margin proofs, authorized campaign policy, legal review, clear tests for partial-stock, price change, discount conflict, return/credit cases and bilingual UI.
- **Responsible:** Owner/PO for feature+pricing authorization, Finance/Pricing and Merchandising for actual products and economics, Legal/Compliance for permitted promotion/claims, Tech/UX/QA for acceptance and audit.
- **Next separate new question:** GAP36 about **optional structured internal supplier offer comparison & purchase planning** (`ADM-SS17` PROPOSED), *not* the existing PO-approval rule. GAP36 is `UNANSWERED`.

**Supersession:** Historical status/choices above are preserved for decision provenance only; Owner `C` is authoritative.
