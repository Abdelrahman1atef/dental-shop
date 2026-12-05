# 26 — GAP-36 / Distributor quote comparison feature — OWNER APPROVED B / IMPLEMENTATION OPEN

| Control | Value |
|---|---|
| Date / version | `2026-11-22 / GAP36-DISTRIBUTOR-COMPARISON-PLANNING.02` |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.38` |
| Status | `ACTIVE / OWNER APPROVED OPTION B / REQUIREMENT DETAILS DEFERRED` |
| Change summary | Owner GAP36/Q1/B approved simple documentary comparison of distributor offers by price, terms and quality inside Super Admin during Pilot, without automated selection or procurement; proposed ADM-SS17 broader scheduling not approved |
| Next action | Collect quote/quality evidence to draft GAP36 FR/UAT, then one separate GAP37 personal customer purchasing statistics scope question |

## Grounding and no duplication

- **Approved/recorded elsewhere:** business is Single-Seller 1P purchasing physical inventory from external distributors; GAP05 distributor/terms selection depends on real market and contract evidence; GAP15 requires **Owner approval on every PO** and evidence-based procurement costs; GAP14 low stock/FEFO; GAP33 internal low-stock alert; GAP34 detailed supplier return/credit disputes. None of these automatically establishes a built-in comparison/scheduling/alternative-supplier workflow.
- **Source:** BA ZIP `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` → `tables/requirements.csv`, `ADM-SS17`: «جدول مشتريات واستبدال موردين بالجملة باختبار جودة», priority `P2`, `Phase P3 لاحق`. This is only **PROPOSED**. No supplier quote, lead time, service quality test, agreed price, procurement date or new buying authority exists in the evidence.
- **New decision:** whether first Pilot needs extra functionality for purchase planning/side-by-side distributor quote comparison/alternative sourcing **inside Super Admin**, over and above its base PO/receipt/cost records. This is a feature-scope business choice, not a request to pick a supplier today.

## GAP36-Q1 — one new owner question / UNANSWERED

**هل نضيف في Super Admin خلال الـPilot خاصية مخصصة لمقارنة عروض الموزعين وتخطيط الشراء/البدائل، أم نكتفي بسجلات المشتريات المعتمدة؟**

- **A (lean recommendation):** Keep approved PO/receiving/costing functions only during Pilot; compare distributors outside the system as needed. Reconsider the dedicated planning tool after Pilot.
- **B:** Add a simple **internal distributor quote comparison record** (e.g. quoted items/cost/terms supported by evidence), but no automated selection, scheduling, PO creation or vendor switching.
- **C:** Include a **structured procurement planning and distributor-alternative comparison workflow** in Super Admin, subject to real quotes, quality checks and Owner review/approval of every PO. Workflow/criteria/KPIs remain to be specified after evidence, no automatic supplier replacement or purchase.
- **D:** Defer this feature-scope decision until supplier offers, purchase cadence, volume and development cost evidence are available; not automatically included in Pilot.

| Dimension | Current classification |
|---|---|
| Decision | `NEEDS_OWNER_DECISION / UNANSWERED` — no option selected |
| Implementation | `NOT_STARTED*` means no build evidence, not proof of no work |
| Launch | Feature `CONDITIONAL` if approved for Pilot, otherwise `NON_BLOCKING`; base procurement/contract/quality gates still `BLOCKING` |
| Responsible | Owner/PO scope and every PO; Purchasing/Finance supplier data; Legal/Quality supplier contracts/source checks; Tech/UX/QA FR/UAT |

**No implied approval:** No distributor contract or replacement plan, fixed price or price comparison methodology, purchase dates, automatic reorder/PO, supplier login/dashboard, new app or waiver of the Owner's purchase authorization.

## ACTIVE OWNER DECISION — `GAP36-Q1 / B` — 2026-11-22

**Owner message:** «GAP-36 Q1: أختار B — إضافة مقارنة أساسية داخل Super Admin لعروض الموزعين بناءً على السعر والشروط والجودة الموثقة، دون اختيار أو شراء تلقائي. سجّل الإجابة حسب حالتها، وحدّث الوثائق والأرشيف ونقطة الاستئناف، وانتقل إلى سؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.»

- **Decision = `APPROVED / B`**: simple internal comparison of distributor quotes in **Super Admin**, by **documented price, commercial terms and quality** during the first Pilot. Only that limited comparison feature is approved.
- **Not approved:** richer procurement plans/scheduling, vendor replacement, automated ranking/selection, automatic PO/payment, supplier login/dashboard, contract terms, prices, supplier choices, scoring formulas, delivery SLAs, technical budgets or interfaces outside the existing three applications. **GAP15 owner must approve every PO.**
- **`DEFERRED`:** real distributor quotations, substantiated source/quality documents, comparability of product packs, tax/transport basis where relevant, and any policy tradeoff from evidence. Technical workflow, audit trail and tests are tasks, not new owner policy.
- **Responsible:** Purchasing, Finance, Quality/Compliance, Owner, Product/Tech/QA.
- **Status:** `Implementation=NOT_STARTED*` (no verified build evidence), `Launch=CONDITIONAL` for feature; broad legal/sourcing/payment/warehouse launch gates still `BLOCKING`.
- **BA / UAT:** verify two or more documentary quotes if/when obtained, display provenance, item/pack/term quality distinctions and missing fields; comparison alone cannot select supplier or issue PO; editable data audited; no false claim of provider integration or actual prices.
- **Separate next:** GAP37 aggregated customer personal purchasing analytics in **Customer Web** (`WEB-SS09` PROPOSED component only) **UNANSWERED**, distinct from rejected branch profiles GAP30, order history, and reorder GAP26.

**Supersession:** Historical `GAP36 Q1 UNANSWERED` above is preserved for provenance but superseded by this approved B. No policy or implementation evidence implied.
