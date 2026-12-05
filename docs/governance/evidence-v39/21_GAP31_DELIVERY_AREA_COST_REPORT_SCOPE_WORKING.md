# 21 — GAP-31 Q1 / Super Admin: delivery cost and attempt report by region — APPROVED / OPEN IMPLEMENTATION EVIDENCE

| Control | Value |
|---|---|
| Version / date | `GAP31-REGION-DELIVERY-REPORT-2026-11-22.02` / 2026-11-22 |
| Status | `OWNER APPROVED / C`; metrics and integration detail deferred / evidence pending |
| Change summary | Owner selected C, detailed delivery cost and attempt/outcome dashboard segmented by region in Super Admin during first Pilot |
| Next action | Convert approved scope to FR/UAT, request carrier + cost data and define metrics through evidence, not assumptions; next independent GAP32 candidate only |

## Source and nonduplication check

- `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` → `tables/requirements.csv`, proposed **`ADM-SS16` (`P1 / Phase P2`)**: «تقرير تكاليف توصيل والمحاولات لكل منطقة». Acceptance example: difference between a 2-day promised delivery and 3-day actual delivery is visible in a report. This is a **proposal only**, not owner approval.
- `GAP16` already approves measuring **order contributions** and economics. `GAP17` approves financial reconciliation and actual receipts. `GAP12` delivery attempts and `ADM-SS07` delivery evidence are separate underlying operational records. **None expressly approves an extra built-in region/attempt comparison report in Super Admin.**
- Region, shipping prices/fees, courier contract and exact delivery SLA remain data-dependent. This question is **only first-Pilot report feature scope**, not a demand to set any cost or target today. The sample '2 days / 3 days' is **not** a committed SLA.

## GAP31-Q1 — UNANSWERED

**هل نضيف تقريرًا مخصصًا داخل Super Admin يقارن تكاليف التوصيل ومحاولات التسليم حسب المنطقة خلال الـPilot؟**

- **A — بدون تقرير تحليلي مخصص في أول Pilot (recommended lean choice):** تفضل بيانات التسليم والمحاولات والتكاليف الفعلية موثقة في سجلات التشغيل والمالية حسب القواعد المعتمدة، ويُحلَّل أداء المناطق يدويًا إذا توفرت بيانات. لا شاشة مقارنة مناطق إضافية. لا تسقط متطلبات تسجيل التكاليف أو مطابقتها.
- **B — تقرير أساسي داخل Super Admin:** تقرير واحد يعرض عدد الطلبات ومحاولات التوصيل والتكلفة الموثقة حسب المنطقة، بعد تحديد المناطق وفئات التكاليف ومصدر البيانات. من غير رسوم بيانية أو تنبؤات متقدمة مفترضة.
- **C — لوحة تحليل تفصيلية:** تقارير/مقارنات ورسوم بيانات متعددة لمصاريف التوصيل والمحاولات ونتائج التسليم حسب المناطق. تعريف المؤشرات والحقول والتكلفة التقنية يظل للتصميم والدراسة.
- **D — DEFER:** تأجيل قرار إدراج تقرير المناطق المخصص لحين اختيار المنطقة وشركة الشحن والحصول على بيانات تكلفة فعلية، مع عدم اعتماده تلقائيًا.

**Decision stage:** `NEEDS_OWNER_DECISION / UNANSWERED`. **Implementation:** `NOT_STARTED*` evidence unavailable. **Launch:** `NON_BLOCKING` for excluded/additional analytics; if approved in initial Pilot, `CONDITIONAL` until tested; underlying accounting/delivery launch gates remain in force. **Responsible:** Owner/PO for scope; Operations/Finance for actual definitions and provider evidence; Product/UX/Tech/QA for FR/UAT. **No new business decision is pre-approved.**


## ACTIVE OWNER DECISION — `GAP31-Q1 / C` — `APPROVED` (overrides unanswered draft above)

- **Owner response, 2026-11-22:** «GAP-31 Q1: أختار C — إضافة لوحة تحليل تفصيلية داخل Super Admin لمصاريف التوصيل والمحاولات ونتائج التسليم حسب المناطق خلال الـPilot، مع بقاء تصميم المؤشرات والتكلفة الفنية للدراسة. سجّل الإجابة وفق حالتها، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة الإغلاق ونقطة الاستئناف والإصدارات والأرشيف، وانتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون اعتماد تفاصيل إضافية بالافتراض.»
- Detailed analytics dashboard within **Super Admin** is **included in first Pilot**, to analyze delivery expense, number of delivery attempts, and delivery outcomes by region. The report's underlying source records and calculations must be traceable. No region definition, completed metric list, formulas, data-refresh cadence, provider integration, budgets or development approach were approved.
- **Not a new finance rule:** GAP16 order/unit contributions remain the prescribed basis; GAP17 cash reconciliation rules remain untouched; COD delivered is not automatically cash-reconciled; GAP12 delivery attempts must use evidence.
- **Owner** scope done; `Data/Provider evidence = DEFERRED`; `Implementation = NOT_STARTED*` (no proof supplied); `Launch = CONDITIONAL` for feature and pre-existing legal/commercial gates still BLOCKING. Operations/Carrier owns delivery events evidence; Finance actual cost and reconciliation; Product/Tech/QA owns specification and test cases.
- **Test criteria to elaborate:** show multiple regions when genuine data exists, segment documented attempts and final results, handle missing/uncertain fees explicitly, reconcile totals against underlying order/finance records, validate permissions and bilingual Super Admin UX. No numerical metrics or regional rates adopted by this decision.
- Next: `GAP32-Q1` candidate only; no assumption that one chart equals required KPI formulas or that dashboard has been implemented.
