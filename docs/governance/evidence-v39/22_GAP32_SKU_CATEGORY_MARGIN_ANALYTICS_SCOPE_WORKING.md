# 22 — GAP-32 Q1 / Detailed SKU-category profitability analytics — APPROVED / C

| Control | Value |
|---|---|
| Version / date | `GAP32-SKU-CATEGORY-ANALYTICS-2026-11-22.02` / 2026-11-22 |
| Status | `DECISION APPROVED / C; REQUIREMENTS & EVIDENCE WORKING; NOT IMPLEMENTED OR LAUNCH VERIFIED` |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.34` |
| Change summary | Owner selected option C for detailed Super Admin Pilot SKU/category margin + discount/return-impact analysis. Supersedes the prior UNANSWERED scope choice |
| Next action | Finance-validated landed-cost and return/discount data dictionary; draft FR/UAT and technical estimate; no guessed KPI/figures |

## Exact owner approval

> GAP-32 Q1: أختار C — إضافة لوحة تحليل تفصيلية داخل Super Admin لهوامش SKU والفئات وتأثير الخصومات والمرتجعات خلال الـPilot، مع إبقاء المؤشرات والتكلفة الفنية للدراسة. سجّل القرار أو التأجيل حسب حالته، وحدّث السجلات والأرشيف ونقطة الاستئناف، ثم انتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون اعتماد تفاصيل أخرى بالافتراض.

## Approved business scope

Super Admin includes a **detailed SKU/category margin dashboard** during initial Pilot, including comparative views/graphs regarding effects of **discounts and returns**. There is no supplier dashboard or 3P seller accounting. This promotes the specific PROPOSED requirement `ADM-SS14` (`P1 / P2 توسيع`) to first-Pilot scope; it does not approve proposed mock values or the entire BA ZIP.

## What remains DEFERRED or technical research, not silently approved

- Data and evidence: selected SKUs, category taxonomy, real landed cost, finance allocation/tax treatment, price/discount snapshots, returns and refunds/credit events and verified source records.
- Implementation design: metrics/comparison formulas *consistent with approved GAP16*, report periods/filters, graph forms, data refresh, access control, audit trail, bilingual UX. Proposed formulas need Finance validation where not already approved. No fixed technical budget or provider choice.
- Data trust: unknown/incomplete values must be distinguishable from zero profit or zero expense. Order-delivered and cash-reconciled are different events (GAP17). Do not imply settled refund from mere return request.

## Closure criteria and ownership

- **Decision closure:** owner choice `C / APPROVED` recorded without inventing specific indicators, financial amounts or underlying data. Linked to `ADM-SS14`, GAP16, GAP17, inventory and returns cases.
- **Implementation closure:** Finance-reviewed data mapping and FR/UAT; test at least contrasting SKUs/categories, discounts and returns (including partial/unknown data) against authoritative records, plus permissions, Arabic/English and auditability; evidence before `VERIFIED`.
- **Launch closure:** tested integration on actual verified/reconciled data and signed acceptance, with all mandatory legal/operational gates independently fulfilled; only then `SATISFIED_WITH_EVIDENCE`.
- **Responsible:** Owner/PO scope; Finance/Accounting calculations and evidence; Purchasing/Inventory costs and categories; Returns/Ops lifecycle; UX/Engineering/QA build and verification.
- **Decision:** `APPROVED / C`; **Implementation:** `NOT_STARTED*` meaning no proof of build; **Launch:** `CONDITIONAL` for this approved feature, external gate statuses unchanged.
