# 24 — GAP-34 / Supplier return claims, credits, disputes — APPROVED C

| Control | Value |
|---|---|
| Date / version | `2026-11-22 / GAP34-SUPPLIER-CREDIT-TRACKING.02` |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.36` |
| Status | `ACTIVE / APPROVED OWNER FEATURE SCOPE / DETAILS DEFERRED` |
| Change summary | Owner approved C: detailed Super Admin in-Pilot monitoring and analysis of supplier return/refund claims, credit notes, disputes and delays. Timelines, KPIs, technical cost still unapproved |
| Next action | Obtain real supplier contracts, return cases and credit/refund evidence; design audited workflow/reporting FR/UAT; open distinct GAP35 scope question only |

## Owner approval and reference

- **Explicit owner response, 2026-11-22:** «GAP-34 Q1: أختار C — إضافة نظام متابعة وتحليل تفصيلي داخل Super Admin لمطالبات رد الموزعين والإشعارات الدائنة والنزاعات والتأخيرات، مع تأجيل تفاصيل المدد والمؤشرات والتكلفة الفنية للدراسة. سجّل الاختيار حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP ونقطة الاستئناف والإصدارات والأرشيف، ثم انتقل لسؤال أعمال جديد واحد فقط إن كان غير محسوم وغير مكرر، دون افتراض أي قرارات إضافية.»
- `ADM-SS15` in BA `PROPOSED` originally P1/P2; choice C elevates chosen **supplier claims feature**, not unrelated assumptions or all P1/P2 requirements.
- Existing GAP13 supplier return/quality policy, GAP15 PO/receipt/costs, GAP17 evidence-based reconciliation and owner approvals remain in force.

## Approved feature scope — `Decision=APPROVED / C`

- A **detailed** Super Admin internal claim-tracking and analytical workflow for distributor-side returned stock, refund/credit-note claims, contested cases and delays during the **first Pilot**.
- Analytics/dispute/late-case visibility is in-scope as a feature level; not a fixed KPI library, fixed SLA or specific dashboard layout.
- This is internal to the company's 1P operations. **No Supplier Dashboard, no 3P, no seller commissions/settlements**.

## Explicitly NOT approved / evidence dependencies

- Any supplier obligation or allowed return time, claim deadline, aging threshold, financial amount, refund completion schedule, settlement method, credit note format, dispute classification, automated reconciliation adjustment, stock write-off, provider API, scorecard KPI, dashboard visual design or technical budget.
- Do not treat claim submitted, refund promised or credit note requested as receipt of cash/credit actually proven. Do not auto-post or auto-close a financial settlement or write off stock without applicable approvals and supporting records.
- **Evidence to unlock:** signed distributor contracts and policies, actual PO/receipt/return documents, credit notes, bank/payment evidence and finance chart-of-accounts, dispute/denial samples, Legal/Privacy constraints, approved data-source definitions.

## Status, ownership and acceptance

| Dimension | State | Requirement |
|---|---|---|
| Decision | `APPROVED / C` | Feature scope fully decided; only documentary and rule-level details deferred |
| Implementation | `NOT_STARTED*` | Not independently verified; product/technical team to write traceable FR/UAT after examples |
| Launch | `CONDITIONAL` | Feature requires tested workflows and evidence; underlying supplier/payment/legal gates remain `BLOCKING` |
| Business rules pending | `DEFERRED` | Real contracts, time thresholds, case definitions, true finance matching and indicators |
| Responsible | Owner/PO; Purchasing/Ops; Finance/Accounting; Legal; UX/Tech/QA | Owner scope approval; each specialist documents and tests only its evidentiary domain |

**Suggested acceptance test cases (not new owner approval):** submit a supplier claim linked to PO and affected item/lot, show a disputed claim without making it settled, identify a late claim once a **documented** time rule is adopted, receive partial credit or refund with finance verification before marking completion, exclude vendor access to Super Admin, preserve audit and AR/EN labels. Exact events/fields and case names must follow reviewed real documents and provider data.

**Next BA question:** GAP35-Q1 about optional **bundles/promotional campaign management** in first Pilot, from proposed `ADM-SS18` P2/P3. **UNANSWERED**, distinct from GAP16 limited approved discounts.
