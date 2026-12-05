# 04 — Active GAP Closure Matrix | Dental e-commirical

| Control | Value |
|---|---|
| Version / date | `GAP-MATRIX-2026-11-22.25` / 2026-11-22 |
| Decision baseline | PILOT-DECISIONS-2026-11-22.39 |
| Owner governance approval | `GOV-001`, 2026-11-22 — **APPROVED** |
| Status | `ACTIVE TRACKER / ANALYTICAL GAP CLASSIFICATIONS; NOT BUILD OR LAUNCH APPROVAL` |
| Change summary | GAP37/Q1/A approved exclusion of separate customer personal purchase analytics from Customer Web during Pilot; order history and Reorder stay in scope |
| Next action | Reconcile 21 P0 requirements and manual procedures from PROPOSED BA with approved decisions/evidence; ask no new owner GAP question until an actual missing answerable decision is verified |

> **Latest `RC-003` (2026-11-22):** Owner reconfirmed **GAP-01…17 NO CHANGE**. Rows below preserve their prior statuses. Older `RC-001`/`RC-002` next-step comments are historical and have been superseded by the `GAP-18` checkpoint. `GAP-17 Q21 = UNANSWERED`.

## Scope / status logic

**1P/Single-Seller؛ Customer Web وCustomer Mobile وSuper Admin فقط.** القرارات المالية GAP-17 Q1–Q20 محفوظة في `01` و`03` بدون تعديل. الـ`PROPOSED` ZIP مرجع دراسة فقط.

- **Decision:** `APPROVED` فقط للقرار المعتمد صراحة؛ `DEFERRED` يتطلب دليلًا محددًا؛ `NEEDS_OWNER_DECISION` عندما تتوفر بيانات قرار يمكن اتخاذه؛ `RECOMMENDED_ONLY` للمقترحات التي لا يقرها المالك. قد يجتمع قرار معتمد مع جزء مؤجل لنفس GAP.
- **Implementation:** `NOT_STARTED / IN_PROGRESS / IMPLEMENTED / VERIFIED`؛ الوضع أدناه `NOT_STARTED*` بمعنى **لا توجد أدلة تطوير موثقة في المصادر**، وليس إثباتًا لعدم بدء التطوير.
- **Launch:** `BLOCKING / CONDITIONAL / NON_BLOCKING / SATISFIED_WITH_EVIDENCE`؛ لا يوجد أي Gate في المصادر يحمل إثبات استيفاء مُراجع.
- **GOV-001:** الموافقة تخص **طريقة الإدارة وإعادة تصنيف Q21**؛ لا تخص سياسة نسخ/استرجاع أو فترات/SLAs أو اعتماد نتائج التدقيق كأوامر تنفيذية.

## GAP-01…17 current matrix

| GAP | Approved & open business position | Decision | Implementation | Launch | Responsible | Evidence / gate to unlock | Next action |
|---|---|---|---|---|---|---|---|
| `GAP-01` قانوني/ضريبي | لا سجل تجاري ولا ملف ضريبي — **أعيد التأكيد RC-001 / A، دون تغيير** | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Legal/Tax | مذكرة شروط تأسيس/تراخيص وسجل مستندات | يبقى فتح التأسيس/الامتثال مؤجلًا للدراسة؛ RC-001 موثق، والسؤال التالي GAP-03 بعد RC-002 |
| `GAP-02` المخزن | لا يوجد مخزن ولم يُحسم نموذج التخزين — **أعيد التأكيد RC-002 / A، دون تغيير** | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Ops/QC | اشتراطات حفظ لكل فئة وعروض مواقع | تجهيز شروط التخزين |
| `GAP-03` فئات المنتجات | 20–40 SKU هدف معتمد؛ فئات البدء مؤجلة | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Product/Research | Shortlist طلب/قانون/مخزون/هامش | جمع قائمة فئات أولية |
| `GAP-04` الجغرافيا | منطقة صغيرة معتمدة؛ المدينة مؤجلة | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Research/Logistics | مقارنة مناطق وتكلفة ومدى النقل | إعداد مقارنة مناطق |
| `GAP-05` التوريد | شراء خارجي من موزعين 1P معتمد؛ جهات التوريد مؤجلة | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Purchasing/QC | عروض وتتبّع منشأ وتعاقد وشروط رد | طلب عروض موثقة |
| `GAP-06` الأهلية | حسب الصنف معتمد؛ المستندات والصنف مؤجلان | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Legal/Product | مراجعة فئة/أهلية وإثبات صفة | مصفوفة أهلية حسب SKU |
| `GAP-07` الدفع | Online + COD معتمدان؛ مزود وCOD unsettled | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Finance/Tech | عقود PSP/COD وعينة Settlement ومطابقة | جمع عروض PSP/COD |
| `GAP-08` التوصيل | نموذج ومزود التوصيل مؤجلان | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Logistics | عروض ناقلين ومناطق ومسؤوليات | مقارنة ناقلين |
| `GAP-09` السيولة | رأس مال شراء المخزون مؤجل | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Finance | ميزانية أول دفعة ودورة النقد | إعداد ميزانية بعد عروض الأصناف |
| `GAP-10` Pilot targets | 20–40 SKU؛ 10–20 مشتريًا؛ 20–30 مدفوعًا ومسلَّمًا؛ 6 أسابيع | `APPROVED` | `NOT_STARTED*` | `CONDITIONAL` | المالك + BA/Product | مقاييس قابلة للتحقق وتقارير Pilot | تصميم تقرير KPI وتأكيد تعريف المقاييس |
| `GAP-11` الفريق | 2–3 بمن فيهم المؤسس؛ التعيين والمهام مؤجلان | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Operations | RACI وتغطية الوظائف وسجلات صلاحيات | نموذج توزيع أدوار بالتكاليف |
| `GAP-12` الإلغاء/التسليم | 30 دقيقة للإلغاء الذاتي ومحاولتان معتمدتان؛ رسوم فشل مؤجلة | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Logistics/Legal | عقد ناقل وحقوق عميل وسياسة منشورة | توثيق رسوم حالات الفشل |
| `GAP-13` المرتجعات | عزل وفحص خلال 3 أيام معتمد؛ المدد/رد الأموال مؤجلة | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Legal/Ops/PSP | سياسة حسب SKU/عميل وأدلة تنفيذ Refund | دراسة أحكام ومقدرات مزودين |
| `GAP-14` المخزون | Lot/FEFO وحجز 15 دقيقة وCOD 24 ساعة معتمدة؛ حد الصلاحية مؤجل | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Ops/QC/Tech | قواعد العمر المتبقي واختبارات الجرد/الحجز | تحديد مخاطر صلاحية الأصناف |
| `GAP-15` المشتريات | PO وموافقة المالك والتكلفة الشاملة معتمدة؛ التوزيع/المراجعة مؤجل | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Finance/Purchasing | SOP محاسبة PO/GRN وتوزيع مصروفات | صياغة Allocation بمراجعة محاسب |
| `GAP-16` التسعير | تسعير تكلفة+منافس؛ مساهمات >0 معتمدة؛ نسب/ميزانية مؤجلة | `DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Finance | Cost model وحد هامش وميزانية معتمدة | تجهيز نموذج Unit Economics |
| `GAP-17` المطابقة/الأمن | Q1–Q20 معتمدة؛ Q21 UNANSWERED؛ تصنيفه Security/DR APPROVED | `APPROVED + DEFERRED` | `NOT_STARTED*` | `BLOCKING` | المالك + Finance + Tech/Security | UAT مطابقة و2FA وAudit وRecovery ومصدر PSP | NFR-SEC-DR-01 + Finance UAT |

## إغلاق المراحل — Checklist محكوم بالدليل

### BA decision closure
1. كل قرار حقيقي ومتوافر له بيانات معتمد وصاحبه ومصدره؛ أو مؤجل رسميًا مع `owner + unlock evidence + recheck trigger`.
2. أي توصية غير معتمدة موسومة `RECOMMENDED_ONLY`؛ وما يتعلق بالأمن/الربط/القانون مُحوّل لتذكرة تنفيذ أو بحث محددة.
3. أي تحويل نهائي إلى Development Base يتطلب Requirements IDs + acceptance tests وربط المصدر + موافقة owner على النطاق؛ مجرد موافقة GOV-001 ليست Development Sign-off.

### Implementation closure
1. وجود نسخة مبنية/دليل إعداد أو SOP وتطبيق صريح للقاعدة في النظام/التشغيل.
2. سيناريوهات Test ID، بيانات اختبار، نتيجة فعلية، تاريخ، Reviewer، Defects؛ ثم `VERIFIED` عند إثبات النجاح.
3. اختبارات حالات الفشل/الاستثناء والضوابط المالية والأمنية مهمة، بما فيها Q21 تحت Security/DR بعد صياغة المتطلب.

### Launch readiness closure
1. تراخيص/تسجيل/تصنيف بحسب الفئة، عقود حقيقية، مورد موثق، مخزن ملائم، مزود دفع وشحن مؤهل، سيولة، سياسات العميل، تدريب وتحليل المخاطر.
2. اختبار قبول وتشغيل ومطابقة وRefund/Chargeback ونسخ واسترجاع **بأدلة قابلة للمراجعة**؛ لا يعني ذلك اعتماد أي مواعيد تقنية مسبقة.
3. اعتماد ممضي بالأدلة من المالك والأدوار المختصة؛ لا ترفع الحالة إلى `SATISFIED_WITH_EVIDENCE` دون مرفقات.

**For GAP-specific exact BA/Implementation/Launch closure criteria and external dependencies:** see `05_GAP_CLOSURE_AUDIT_WORKING_2026-11-22.md` sections `GAP-01` to `GAP-17` (audit classification, not policy approval).

## Active work queue and checkpoint

1. **Research evidence (NOW):** Candidate categories → legal/commercial/product restrictions → storage/eligibility → geo demand → distributor quotes → capital & margin → courier/PSP offers.
2. **BA/PO later:** أخذ قرار واحد فقط بعد توفر الدليل إذا كانت هناك مفاضلة أعمال حقيقية؛ A/B/C/D وتوصية، لا إعادة لقرارات .18 أو .19.
3. **Tech/Security:** تحضير `NFR-SEC-DR-01` كـDRAFT مع مراجعة مخاطر وRecovery tests؛ `GAP-17 Q21 = UNANSWERED`، ولا سؤال مالي تالي تلقائي.
4. **Implementation assessment:** احصل على دليل فعلي قبل ترقية حالة Implementation/Launch.

## Change history

- `2026-11-22 / v.02 / GOV-001 / Approved governance`: تحوّل هذا الملف من مجرد توصية إلى Tracker نشط وفق القواعد المعتمدة؛ **محتوى التقييم ذاته Working/Evidence-Pending**.
- Original `04` محفوظ بنصه في `Archive/2026-11-22_pre_GOV-001/`، ولم يُحذف.

## Reconfirmation log (incremental)

- `RC-001` / `GAP-01` / 2026-11-22 / **A — RECONFIRMED WITHOUT CHANGE**: لا يوجد سجل تجاري أو ملف/بطاقة ضريبية؛ القرارات القانونية مؤجلة للدراسة. `Decision=DEFERRED`, `Implementation=NOT_STARTED*` (no evidence supplied), `Launch=BLOCKING`. **Followed by:** `RC-002` / `GAP-02`. No new legal approval or launch evidence.
- `RC-002` / `GAP-02` / 2026-11-22 / **A — RECONFIRMED WITHOUT CHANGE**: لا يوجد مخزن ولم يُحسم نموذج التخزين؛ الاختيار `DEFERRED` لحين دراسة الفئات والميزانية والاشتراطات والتكاليف. `Implementation=NOT_STARTED*` (no evidence supplied), `Launch=BLOCKING`. **Next:** `GAP-03`. No storage compliance or operational approval implied.


## RC-003 — Bulk GAP-01…17 no-change validation

| Scope | Decision delta | Implementation delta | Launch delta | Owner | Date | Next |
|---|---|---|---|---|---|---|
| All 17 GAPs | None; retain each row's prior approved/deferred state | None; no new build evidence | None; launch evidence still absent | Project owner | 2026-11-22 | New `GAP-18 Q1` |

### New GAP-18 (decision series, not Hybrid legacy)

| GAP | Topic | Decision | Implementation | Launch | Owner | Evidence | Next |
|---|---|---|---|---|---|---|---|
| `GAP-18` | Customer Web/Mobile interface language | `NEEDS_OWNER_DECISION` — suggested A only, **not approved** | `NOT_STARTED*` — no source evidence | `CONDITIONAL` pending product requirements and verified UI | Owner + PO + Design/Tech | Owner A/B/C/D choice, language acceptance tests | Ask `GAP-18 Q1` only |

Source: `D-SS10` in `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip`; this is not the **old Hybrid `GAP-18`**, which concerned supplier-vs-admin conflict and is inapplicable to 1P.


## Owner approval after RC-003 — GAP18-Q1 / B

| GAP | Scope/decision evidence | Decision | Implementation | Launch | Owner / reviewer | Exact BA decision close | Implementation verification | Launch evidence | Next action |
|---|---|---|---|---|---|---|---|---|---|
| `GAP-18` | Owner option B on 2026-11-22; customer Web + Mobile **AR/EN from launch**, overrides source-proposed Arabic-first | `APPROVED` | `NOT_STARTED*` (no evidence supplied) | `CONDITIONAL` | Owner/PO; UX, Tech, QA, Product/Legal as relevant | Owner choice B recorded in active `01` + `08` and requirements scope identified (**met for business language choice**) | Check AR+EN copy, RTL/LTR, language switch preserving cart and checkout state, both apps, complete UAT evidence and content owner review | Translated customer journeys and product/safety text verified as applicable, smoke and regression results approved; only then `SATISFIED_WITH_EVIDENCE` for this gate | Write bilingual FR/UAT and validate translations |
| `GAP-19` | Candidate from `D-SS23` proposed BA, repeat refusal of COD orders; no prior approved policy found in current GAP-01…18 | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` | `CONDITIONAL` (policy not decided; not standalone legal permission) | Owner/PO + Operations/Support, Legal review when appropriate | Choose one risk-response principle or explicitly defer; **no numeric trigger by default** | After approval: track verified refusal reason, fair review/notice, prevent accidental restrictions, QA/audit log | Demonstrate compliant documented handling if feature is used | Ask one actionable A/B/C/D question |

**Latest wins over historical rows:** The `GAP-18` row preceding this block is the RC-003 pre-approval snapshot and **SUPERSEDED**. It is preserved for traceability only. GAP-01…17 original statuses are unchanged; `GAP-17 Q21 = UNANSWERED` in Security/DR. `NOT_STARTED*` = no evidence, not a claim about actual code progress.


## Latest live matrix delta — GAP-19 owner B; next GAP-20 candidate

| GAP | Business/source | Decision | Implementation | Launch | Responsible | BA decision-close evidence | Implementation test / launch evidence | Next |
|---|---|---|---|---|---|---|---|---|
| `GAP-19` | Owner explicit Q1/B, 2026-11-22; manual review of repeated unjustified COD refusals, owner sign-off before case-by-case restriction or prepayment, customer correction. D-SS23 numeric proposal superseded as **non-approved** | `APPROVED` (principle) | `NOT_STARTED*` (evidence absent) | `CONDITIONAL` to using restrictions | PO/Owner, Support, Ops, Legal/Privacy, Tech/QA | Owner B recorded in `01`,`09`,CHANGELOG; principle closed | Test review, evidence, courier vs customer cause, notification, decision logging, error correction; legal/privacy signoff and UAT needed before actual restriction | Draft SOP + FR/UAT, legal review; do **not** ask for invented thresholds |
| `GAP-20` (candidate) | Source `D-SS16` PROPOSED: operating schedule; separate choice about ordering outside staffed hours not previously owner approved | `NEEDS_OWNER_DECISION` for order-intake principle; hours/SLAs `DEFERRED` | `NOT_STARTED*` | `CONDITIONAL` depending chosen option | Owner/PO + Ops + QA | A/B/C/D owner answer, or deferred with staffing/courier evidence trigger | Test order-intake visibility, cutoff, messaging, and the already approved payment/COD reserve rules; publish real operating times only when confirmed | Ask one policy question, not actual unvalidated opening hours |

**Supersession rule:** Previous `GAP-19 NEEDS_OWNER_DECISION` row above is historical RC-003/v20 context; **this row is the active result**. No old GAP-01…18 statuses, Q21 Security/DR `UNANSWERED`, payment flow rules or legal launch gates are modified. `NOT_STARTED*` is evidence-limited.


## Latest ACTIVE matrix delta — Owner `GAP20-Q1 / A` approved; new GAP-21 undecided

| GAP | Approved rule / decision source | Decision | Implementation | Launch | Responsible | BA close | Implementation readiness | Launch evidence | Next |
|---|---|---|---|---|---|---|---|---|---|
| `GAP-20` | Explicit owner `GAP20-Q1/A` 2026-11-22: Web/Mobile accept full orders/payments 24/7, staffed review/packing/carrier handover during announced working hours; no actual schedule | `APPROVED` for policy; actual operating schedule `DEFERRED` | `NOT_STARTED*` evidence absent | `CONDITIONAL` | Owner/PO + Ops + UX/Tech/QA | Owner choice A in 01 and 10, no new hours or SLAs (**met for principle**) | AR/EN checkout messages, order/payment outside staffed hours, holiday tests, preserve GAP14 15-minute hold & COD unconfirmed 24-hour expiry; verified UAT required | Accurate public hours, qualified payment/shipper, proof of working checkout; never claim 24-hour staff availability | Draft FR/UAT, obtain actual staffed hours and provider pickup evidence |
| `GAP-21` *(new; not GAP17-Q21)* | New uncovered business trade-off: persistent customer account mandatory vs guest checkout; proposed WEB-SS03/05 do not specify this | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` evidence absent | `CONDITIONAL` | Owner/PO + UX/Tech, Legal/Privacy for restricted SKU eligibility | Owner A/B/C/D choice, or properly deferred with evidence; no decision presently | Test identity/contact, permissioned SKU eligibility and order status on Web/Mobile after approval | Verify permitted buyer identification & consumer notice/privacy, UAT for chosen flow | Ask one independent owner question, no repeated prior decisions |

**Supersession:** `GAP20=NEEDS_OWNER_DECISION` older row above is historical and **SUPERSEDED** by option A here. All previous GAP01–19 remain as before; `GAP17 Q21` still unanswered under Security/DR; `NOT_STARTED*` indicates lack of evidence rather than actual proof no development happened. Overall legal/contracting launch blockers remain `BLOCKING`.

## LATEST ACTIVE delta — Owner `GAP21-Q1 / A`; next independent candidate `GAP-22`

| GAP | Approved/source & still open | Decision | Implementation | Launch | Owner / roles | BA closure criterion | Implementation test & launch evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-21` | Owner 2026-11-22 option A, customer account + sign-in mandatory **before placing any order** on Web/Mobile; public browse permitted where lawful; no guest checkout. Identity assurance and product-specific eligibility still follow GAP06 + legal review | `APPROVED` for account policy; detailed identity/retention mechanisms not approved | `NOT_STARTED*` (no build evidence) | `CONDITIONAL` | Owner/PO + UX/Tech/QA, Legal/Privacy | Explicit A recorded in canonical 01 and 11; policy BA choice closed, no backend design inferred | Test browser + mobile blocked on unauthenticated purchase, signed-in path, login failures, API protection, account-order association, restricted SKU checks, consent/privacy; verified evidence and legal signoff where needed | Draft FR/UAT; no repeat question |
| `GAP-22` *(new candidate, not an approved answer)* | Super Admin language was **explicitly excluded** from GAP18 bilingual customer-facing decision; local operations UI language affects support/UX cost | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` (not assessed) | `CONDITIONAL` | Owner/PO + Operations + UX/Tech | Owner chooses one A/B/C/D, or records defer/staff-evidence trigger | Staff can execute PO/QC/inventory/orders/refunds/reconciliation in chosen language(s) with understandable labels/error messages; UAT after decision | Ask one independent scope-choice, no default approval |

**Supersession:** earlier GAP21 `NEEDS_OWNER_DECISION` row is historical. GAP01–17 `RC-003 NO CHANGE`; GAP18 bilingual customer, GAP19 manual COD, GAP20 24/7 checkout unchanged; GAP17 **Q21** stays `UNANSWERED` in Security/DR, separate from GAP21-Q1. Other launch gates remain `BLOCKING` pending evidence. `NOT_STARTED*` means documentary evidence absent, not verified absence of work.


## LATEST ACTIVE matrix delta — Owner `GAP22-Q1 / C` approved; `GAP23-Q1` new unapproved candidate

| GAP | Owner-approved / remaining rule | Decision | Implementation | Launch | Responsible | BA closure criterion | Implementation / launch evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-22` | Explicit owner 2026-11-22 C: **Super Admin bilingual AR+EN and language switch at initial Pilot**, alongside GAP18 customer AR+EN; no specific localization tooling approved | `APPROVED` (language policy) | `NOT_STARTED*` (no evidence of build) | `CONDITIONAL` | Owner/PO; UX/Tech/QA/Operations | Owner C recorded in canonical 01 + 12; policy decision stage closed | Staff verify AR/EN + RTL/LTR on PO, QC, stock, orders, refunds, finance approvals, reconciliation, role restrictions; translated medical/legal content checked where needed. No other launch blockers waived | Draft admin localization FR/UAT, train team and gather QA evidence |
| `GAP-23` *(unanswered new candidate)* | No approved rule for **visibility in customer catalogue of SKUs whose available-for-sale stock is 0**. Already-approved GAP14 prevents overselling but does not specify display or preorders | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` (no evidence) | `CONDITIONAL` | Owner/PO; Product/UX/Tech/QA; Operations/Legal if backorders contemplated | One explicit A/B/C/D answer, or `DEFERRED` with evidence; no default choice | For any chosen option verify catalogue, SKU page, cart/checkout, stock transitions, AR+EN, and prohibition on selling unreserved stock; launch controls cannot be inferred | Ask single new business question and record answer without inventing backorder policy |

**Supersession:** preceding GAP22 `NEEDS_OWNER_DECISION` historical matrix row is **SUPERSEDED** by this approved owner C decision. All GAP01–21 statuses unchanged; `GAP17-Q21 UNANSWERED` Security/DR, legal and commercial launch gates unchanged. `NOT_STARTED*` reflects no documentary implementation proof, not confirmation that no development is underway.


## LATEST ACTIVE matrix delta — `GAP23-Q1 / C` approved; `GAP24-Q1` candidate ONLY (2026-11-22)

| GAP | Owner-approved / open business rule | Decision | Implementation | Launch | Owner / reviewer | Exact BA decision closure | Evidence to verify implementation and launch | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-23` | Explicit owner C: display SKU with available-for-sale 0 and **non-binding** interest option. No preorders/paid reservations/guaranteed messages. Interest channel, consent, data retention, automated sending and interest login are **`DEFERRED`** for legal/ops evidence | **`APPROVED`** for visibility and interest principle; `DEFERRED` details | `NOT_STARTED*` (no build/test evidence submitted) | `CONDITIONAL` | Owner/PO; Product/UX/Tech/QA; Legal/Privacy/Ops | Owner C recorded in canonical `01` and `13`, remaining evidence-gated tasks listed in `02` | Verify product visible as unavailable in AR+EN, blocked order/cart/payment and backend bypass at zero stock; interest never produces order/financial record, permitted data collection/notification only after privacy review, verified functional tests and stakeholder signoff | Draft FR/UAT; consult Legal/Privacy for communication data, then implement/QA; do not ask for invented channel |
| `GAP-24` *(new candidate only)* | Customer post-confirmation order amendment policy not covered by GAP12 self-cancel within 30 minutes; no owner-approved ability to change address, items or quantity **after** order confirmation | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` (no proof) | `CONDITIONAL` if amendment workflow offered | Owner/PO + Operations/Support/Finance/Tech/QA | One explicit option A/B/C/D, or properly documented deferral; respect earlier controls | Test request state, available inventory, price/payment changes and refund audit, carrier handover cutoff if policy permits | Ask one new business question, avoid changing GAP12 or finance by implication |

**Historical supersession:** all previous rows treating `GAP23` as unanswered reflect the pre-approval checkpoint and are **SUPERSEDED** by option C. Earlier GAP01–22 decisions remain unchanged, and original legal/operational launch `BLOCKING` gates are still unresolved. `NOT_STARTED*` is evidence-limited, not a claim development has not begun.


## LATEST ACTIVE matrix delta — `GAP24-Q1/A` APPROVED; `GAP25-Q1` candidate only — 2026-11-22

| GAP | Approved / unapproved business item | Decision | Implementation | Launch | Owner / roles | BA decision closure criterion | Implementation / launch readiness exact evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-24` | Owner chose **A**: customer may **request**, through support, a manual change to products, quantities or delivery address **before carrier handover**, subject to state, stock, price/payment and delivery feasibility. **No guaranteed acceptance**, no automatic or self-service edit, no new SLA, no after-handover change rule, no new unauthorized finance permissions | `APPROVED` for policy, PSP/carrier technical details `DEFERRED` | `NOT_STARTED*` (no build/UAT evidence) | `CONDITIONAL` | Owner/PO; Support/Ops; Finance; Tech/QA; Legal/Privacy as needed | Explicit A owner response in `01` and `14`. Real provider constraints logged in `02`; no repeated question on manual principle | SOP and FR/UAT demonstrate accepted/rejected change before handover, no standard change promise after carrier handover; verify stock reservations, immutable before/after audit log, customer acceptance of financial differences, proper owner finance authorizations, no unintended refunds/extra charges, bilingual customer notice and role authorization | Draft FR/UAT and SOP, validate PSP/carrier contracts before production |
| `GAP-25` *(unanswered new candidate)* | Whether **one order** can be dispatched in multiple shipments at different times. Not the same as GAP15 distributor partial procurement or GAP24 post-confirmation customer amendment; no prior approved policy identified | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` (no evidence) | `CONDITIONAL` if split fulfillment offered | Owner/PO + Ops/Logistics + Finance/Tech/QA | One explicit owner answer A/B/C/D or `DEFERRED` with carrier cost/process evidence; no assumed charging, scheduling or customer permission | If selected, verify available inventory/QC, one-vs-many dispatch references, customer-facing clarity, courier integration and COD/online financial matching/returns/attempt counts per established rules. No launch gate closed without evidence | Ask one independent business question only |

**Supersession:** earlier GAP24 unanswered rows are historical; this latest `GAP24-Q1/A` row is authoritative. GAP01–23 remain unchanged; Q21 from GAP17 is UNANSWERED under Security/DR; no new launch evidence was submitted. `NOT_STARTED*` reflects documentary absence, not verified actual engineering state.


## LATEST ACTIVE matrix delta — `GAP25-Q1/A` APPROVED; `GAP26-Q1` new scope candidate (2026-11-22)

| GAP | Approved or unapproved business rule | Decision | Implementation | Launch | Responsible | BA decision stage closure | Implementation/UAT and launch evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-25` | Owner **A**: one consolidated dispatch/shipment for all items in each customer order during Pilot. If shortage/issue before dispatch, review with customer under GAP24/GAP12; no automatic partial or staged dispatch, no promised future supply; several cartons sent together not prohibited. No carrier/fee/financial innovations assumed | `APPROVED / A` | `NOT_STARTED*` (no documentary build/UAT proof) | `CONDITIONAL`, overall pre-launch blocking gates unchanged | Owner/PO; Ops/Logistics/Support; Finance; Tech/QA | Owner A recorded verbatim in canonical `01` + `15`; shipment policy decided. Courier process evidence/deferred tasks separate | Verify one dispatch record per order, complete picked/QC-approved eligible stock, stop-and-contact flow for insufficient/held line, order state & payment/COD matching, customer consent when amendment occurs, no split shipment workflow or unauthorized charges, UAT/contract evidence | Build SOP/FR/UAT and gather courier terms, no repeat question |
| `GAP-26` *(unanswered candidate)* | Whether to include one-click **reordering of past purchases** in Web/Mobile Pilot: `WEB-SS07`/`MOB-SS04` are P1/P2 **PROPOSED**, not existing approval; differs from normal ability to place a new order | `NEEDS_OWNER_DECISION` | `NOT_STARTED*` (not assessed) | `CONDITIONAL` only if chosen for initial Pilot; cannot claim cleared | Owner/PO; Product/UX/Tech/QA | Owner A/B/C/D scope choice, or `DEFERRED` tied to real scope/user research; no default approval | Confirm repeated order pulls historical SKU selection but never silently reuses old pack/shade, old price, stock, eligibility or payment; confirm new order explicitly, AR/EN behavior, and block absent/restricted SKUs | One independent choice; do not auto-include from proposal |

**Supersession:** historical matrix rows mark GAP25 unanswered before A; only this latest delta governs it. GAP01–24 and Q21 in GAP17 unchanged; implementation and launch evidentiary states are not upgraded by policy approval. `NOT_STARTED*` means missing proof, not definitive zero work.


## LATEST ACTIVE GAP MATRIX — `GAP26-Q1 / B` APPROVED; `GAP27-Q1` UNANSWERED (2026-11-22)

| GAP | Approved decision / open scope | Decision | Implementation | Launch | Roles | BA decision close criterion | Implementation/launch acceptance & evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-26` | Explicit owner **B**: include in initial Pilot Web & Mobile a signed-in customer's reorder shortcut that creates **new cart** from previously ordered items. Validate current SKU variant/pack, price, stock, eligibility and require new explicit checkout. No auto-order or auto-pay; historical `WEB-SS07`/`MOB-SS04` proposed phase no longer governs this feature | `APPROVED / B` | `NOT_STARTED*` documentary evidence absent | `CONDITIONAL`; global blocking gates remain | PO, Product/UX, Tech/QA, Finance/Operations and Legal for regulated goods | Owner B recorded verbatim in `01` and detailed `16`; no repeated scope question. Research/build specifics handled as tasks | UAT Web/Mobile AR+EN: repeated purchases with price and pack change, no stock, restricted eligibility, new cart/explicit confirmation, no saved old payment/automatic charge, no overselling, order→finance traceability, verified bug and acceptance evidence | Update backlog + FR/UAT, implement and test |
| `GAP-27` *(candidate)* | Optional **clinic assistant restricted draft delegation**. From proposed `WEB-SS08` P1 Phase P2, not previously owner approved and not inherent in customer account/eligibility rule | `NEEDS_OWNER_DECISION` (UNANSWERED) | `NOT_STARTED*` not evidenced | `CONDITIONAL` if included; no launch clearance | Owner/PO + UX/Tech/Security + Legal/Privacy | One explicit A/B/C/D scope decision or `DEFERRED` with buyer-account evidence; do not infer assistants' authority | If selected, demonstrate subaccount authorization, draft-only permissions, no assistant checkout/payment, authorized buyer final review and per-SKU legal eligibility checks; bilingual as relevant, audit and access revocation | Ask one distinct scope question; no technical authorization settings assumed |

**Supersession:** Historical `GAP-26` candidate rows in prior table sections are pre-approval, not current. GAP01–25 and GAP17 Q21 Security/DR `UNANSWERED` remain unchanged. `NOT_STARTED*` means missing evidence, not definitive nondevelopment.


## LATEST ACTIVE GAP MATRIX — `GAP27-Q1/A` APPROVED; `GAP28-Q1` UNANSWERED (2026-11-22)

| GAP | Owner decision / candidate | Decision | Implementation | Launch | Responsible | BA decision closure | Implementation / readiness evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| `GAP-27` | Explicit owner **A**: during Pilot do not provide in-app clinic assistant delegation to prepare draft carts. Authorized buyer manages own cart and checks out. Keep `WEB-SS08` as a **Post-Pilot possibility**, without committing implementation or timeframe | `APPROVED / A` initial Pilot exclusion; Post-Pilot `RECOMMENDED_ONLY` | `NOT_STARTED*` no supplied evidence; omitted feature requires no build | `NON_BLOCKING` for excluded feature; global gates unchanged | Owner/PO; Product/BA/Tech/QA | Explicit A recorded in `01` and `17`, so **do not re-ask**. Scope/backlog excludes delegated drafting | Verify buyer account is required and only authorized buyer can confirm/pay as already established. No assistant account or delegated draft feature required in Pilot; keep audit/eligibility tests in scope | Update feature traceability from proposed `WEB-SS08` to Post-Pilot candidate; verify scope exclusion |
| `GAP-28` *(new candidate only)* | Whether optional **proactive Mobile Push order-status notifications** (proposal `MOB-SS05`, P1 Phase P2) should be delivered in first Pilot; separate from order-status pages, pre-second-delivery-attempt notice and GAP23 restock communication | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` (no source evidence) | `CONDITIONAL` only if included; `NON_BLOCKING` if excluded | Owner/PO + UX/Tech/QA + Legal/Privacy | One A/B/C/D business scope answer, else explicit evidence-gated `DEFERRED`; no provider, consent or trigger assumptions | Verify selected scope, user permission/consent compliance, order event mapping, bilingual UX and failed-send handling if implementation selected | Ask one nonduplicate question only; do not assume Push, SMS or WhatsApp channels |

**Supersession:** Earlier `GAP-27` candidate row is historical, superseded by option A. GAP01–26 choices, all research-gated decisions, and GAP17 Q21 Security/DR UNANSWERED retain prior states. No launch gates upgraded without evidence.


## LATEST ACTIVE GAP MATRIX — `GAP28-Q1/B` APPROVED; `GAP29-Q1` UNANSWERED (2026-11-22)

| GAP | Approved decision / candidate | Decision | Implementation | Launch | Owner / role | BA decision closure | Implementation & launch verification evidence | Next task |
|---|---|---|---|---|---|---|---|---|
| `GAP-28` | Owner B: first-Pilot **optional Mobile Push on customer order-status changes**; no automatic enrollment or external channel. Proposed `MOB-SS05` elevated from Phase P2 to first Pilot for this feature only | `APPROVED / B` (scope); specific provider/event/consent mechanism `DEFERRED` | `NOT_STARTED*` no evidence supplied | `CONDITIONAL`; global `BLOCKING` gates unaffected | Owner/PO decision; UX/Product, Tech/QA, Legal/Privacy and Operations execution/research | Owner's explicit B captured in 01 and 18. No repeat; vendor/event/consent details are tasks/evidence, not new approval by inference | Document safe opt-in, provider/event decision, signed-in recipient ownership, AR/EN, permissions rejected, send failure, no unauthorized marketing; show legal review, QA, and actual functioning delivery before marking `VERIFIED` or `SATISFIED_WITH_EVIDENCE` | Update Pilot backlog/FR/UAT, gather provider and privacy evidence |
| `GAP-29` *(new candidate)* | Choose **Pilot scope** for near-expiry warnings in **Super Admin**. Proposed `ADM-SS13` P1/Phase P2; unlike GAP14 FEFO/Lot tracking and per-SKU expiry limits which remain `DEFERRED` pending quality/regulatory evidence | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` no evidence | `CONDITIONAL` if included, otherwise not itself a first-Pilot launch feature; expiry quality and legal gate remains independent | Owner/PO selection; Operations/Inventory/Quality, Regulatory, Tech/QA | A/B/C/D explicit choice on scope, or D evidence-gated deferral. No automatic reorder/disposal/180-day threshold inferred | If included: verify only approved product-specific thresholds drive accurate warnings; inventory lot, expiry, status, AR/EN, roles and no unauthorized auto-purchase. Regulatory SKU evidence required | Ask one new independent question, without assuming threshold |

**Supersession:** GAP28 old candidate line was historical; latest owner approval B supersedes it. GAP01–27 approvals and deferred evidence unchanged, GAP17 Q21 Security/DR `UNANSWERED`. This is not a release or legal clearance.


## LATEST ACTIVE GAP MATRIX — `GAP29-Q1 / B (MERGED)` APPROVED; `GAP30-Q1` UNANSWERED (2026-11-22)

| GAP | Approved decision or remaining scope | Decision | Implementation | Launch | Responsible | BA decision close criterion | Implementation/launch evidence and next task |
|---|---|---|---|---|---|---|---|
| `GAP-29` | Explicit owner **revised B**, merging prior B passive lot warnings and C proactive alerts: first-Pilot Super Admin **both** visible lot/expiry warning and proactive internal alert for responsible operational user; no automatic purchase/disposal, no external channel approval. Original B-only passive option **superseded** | `APPROVED / B (MERGED)` for feature scope; per-product expiry thresholds/frequency and operations `DEFERRED` | `NOT_STARTED*` (no build/UAT evidence available) | `CONDITIONAL` for feature; quality/regulatory underlying `BLOCKING` not satisfied | Owner/PO; Inventory/Ops/Quality + Regulatory; Product/UX, Tech/QA | Explicit owner merged choice recorded in `01`/`19`/CHANGELOG; never re-ask warning-vs-alert scope | Test accurate lot/expiry data and approved thresholds, warnings inside inventory view + proactive alerts visible to authorized admin, appropriate AR/EN UI, no automatic write-off or PO or external message. Obtain per-SKU quality/regulatory evidence before marking verified |
| `GAP-30` *(candidate)* | Whether initial Pilot supports multiple **saved customer delivery addresses** or **branch profiles** under a single customer account, as distinct from a delivery address on each order and the GAP24 support-mediated correction. Inspired by `MOB-SS06`/`WEB-SS09` expansion proposals, not owner-approved | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` documentary evidence absent | `CONDITIONAL` if implemented; `NON_BLOCKING` for advanced excluded scope | Owner/PO, UX/Product, Tech/QA; Legal/Privacy if branch identity matters | One explicit business scope A/B/C/D; otherwise `DEFERRED` with research if evidence truly needed | Validate only approved option; do not confuse saved branches with multiple orders or courier edits; ask one new question |

**Supersession:** Historical GAP29 unanswered rows are replaced by explicit merged B. GAP01–28 and `GAP17-Q21` Security/DR `UNANSWERED` remain unchanged. No build, legal permission or launch gate marked complete without evidence.


## LATEST ACTIVE GAP MATRIX — GAP30 approved A; GAP31 unanswered — 2026-11-22

| GAP | Approved rule vs remaining evidence | Decision | Implementation | Launch | Responsible | BA close criterion | Evidence for implementation/launch and next task |
|---|---|---|---|---|---|---|---|
| **GAP-30** | **APPROVED:** Customer Web/Mobile require a delivery address **entered for each new order**; different orders may have different addresses. No saved multi-address directory or clinic branch profile/role management in the first Pilot. Does not prohibit storing each actual order address for fulfillment/audit | `APPROVED / A`; geographical limits, validation details and privacy `DEFERRED` research | `NOT_STARTED*` — no proof provided | `CONDITIONAL` per-order address; `NON_BLOCKING` for excluded address-book/branch features; global legal/courier gates remain `BLOCKING` | Owner/PO; Product/UX, Tech/QA, Ops/Courier, Legal/Privacy | Explicit owner A recorded in `01` & `20`; no repeated question on multiple saved addresses or branches | Tested authenticated Web/Mobile checkout requiring per-order address; distinct addresses across orders; no saved-address UI; apply approved service area and privacy rules once evidenced; preserve GAP24 amendment controls |
| **GAP-31** *(scope candidate only)* | An optional *region-and-delivery-attempt cost analysis report inside Super Admin* is proposed in `ADM-SS16` (`P1, Phase P2`) but was never owner-approved. Distinct from existing order economics GAP16, COD reconciliation GAP17 and basic delivery attempt logs GAP12 | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` no evidence | `CONDITIONAL` if included; `NON_BLOCKING` if excluded; underlying reporting/cost controls unchanged | Owner/PO chooses scope; Ops/Finance, Product/Tech/QA research/implement | One A/B/C/D decision; do not assume reporting cadence, geographical scope, provider costs or formulas | If approved, define minimal data sources, report validation and UAT after area and courier evidence; otherwise backlog or manual review |

**Supersession:** Older lines claiming `GAP30-Q1 UNANSWERED` are historic, superseded by owner A. Existing BA decisions 01–29, GAP17 Q21 Security/DR `UNANSWERED`, and launch blockers remain unchanged. `NOT_STARTED*` indicates missing development evidence only.


## LATEST ACTIVE DELTA — GAP31/Q1/C APPROVED; GAP32/Q1 UNANSWERED — 2026-11-22

| GAP | Approved decision / evidence status | Decision | Implementation | Launch | Responsible | Exact BA closure and implementation/launch evidence | Next |
|---|---|---|---|---|---|---|---|
| `GAP-31` | Detailed Super Admin in-app analysis of delivery cost, delivery attempts and delivery results **by region** included in Pilot. No fixed region, KPI list/formula, data provider or implementation budget approved | `APPROVED / C` for feature; `DEFERRED` provider/data-driven details | `NOT_STARTED*` evidence unavailable, **not proof no development exists** | `CONDITIONAL` for approved feature; original mandatory gates unchanged | Owner/PO scope; Finance actual cost, Operations/Carrier delivery data, Tech/UX/QA feature and UAT | BA scope closed on C. Pending data: carrier fee/area/attempt mapping & accounting cost. Implementation: data lineage, region breakdown, documented missing data handling, verified comparisons & UAT. Launch: signed data tests & proper access with underlying legality/finance gates satisfied | FR/UAT + provider data dictionary; no invented SLA or rate |
| `GAP-32` *(new only)* | Whether **dedicated** Super Admin SKU/category margin, discounts and returns impact analytics are in initial Pilot; underlying product margin/order contribution already approved in GAP16 | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` evidence absent | `CONDITIONAL` if included, `NON_BLOCKING` if not; baseline finance reporting remains | Owner/PO + Finance/Product/Tech/QA | Owner A/B/C/D once; later real Cost/SKU and returns data and UAT if included | Only one new nonduplicate scope question |

**Supersession:** Older `GAP31-Q1 UNANSWERED` lines in historical sections are superseded by explicit owner C; GAP17 Q21 Security/DR still `UNANSWERED`, prior decisions intact.


## LATEST ACTIVE DELTA — GAP32/Q1/C APPROVED; GAP33/Q1 UNANSWERED — 2026-11-22

| GAP | Approved decision / evidence status | Decision | Implementation | Launch | Responsible | BA decision closure / implementation & launch evidence | Next |
|---|---|---|---|---|---|---|---|
| `GAP-32` | **Detailed in-Pilot Super Admin dashboard** comparing margins by SKU and product category and effect of discounts and returns. This is the scope inclusion of proposed `ADM-SS14` P1/P2 only. Underlying GAP16 arithmetic and GAP17 reconciliation **unchanged** | `APPROVED / C` feature inclusion; metric designs and real-cost/return evidence `DEFERRED` / technical specification `IMPLEMENTATION TASK` | `NOT_STARTED*` = no implementation evidence supplied, not a claim work is absent | `CONDITIONAL` pending tested feature/data sources; previous BLOCKING gates remain | Owner/PO; Finance/Accounting, Purchasing, Returns/Ops, UX/Tech/QA | BA choice approved from exact user reply, details recorded as open. Need verified landed cost, SKU category master, discounts, return/credit evidence, treatment of unknown and partial returns; then data dictionary and FR/UAT, permissions and bilingual UI validation, reconciled test data and acceptance before launch | Draft feature spec and financial dataset; no inferred KPIs/costs |
| `GAP-33` *(candidate only)* | Whether initial Pilot includes **low available stock** visual warnings and/or proactive replenishment alerts inside Super Admin; separate from expiry-warning GAP29 and inventory stock-control GAP14. Old `ADM-SS13` combines both but that proposed text is not blanket-approved | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` no evidence | `CONDITIONAL` if selected; `NON_BLOCKING` if excluded, while core stock controls remain launch critical | Owner/PO; Inventory/Purchasing/Finance; Tech/UX/QA | One genuine A/B/C/D scope choice only. If selected, approved SKU-level thresholds and data/QA are later dependencies. No automatic ordering or purchasing approval override | Ask one nonduplicate scope question, no assumed reorder point |

**Supersession:** Previous GAP32 candidate `UNANSWERED` row is historical; owner explicitly approved C. Existing GAP01–31 and `GAP17-Q21` Security/DR `UNANSWERED` remain unchanged. No gates silently closed.


## LATEST ACTIVE DELTA — GAP33/Q1/C APPROVED; GAP34/Q1 UNANSWERED — 2026-11-22

| GAP | Approved business scope / missing items | Decision | Implementation | Launch | Responsible roles | BA closure criterion / evidence | Next action |
|---|---|---|---|---|---|---|---|
| `GAP-33` | Approved C: **visual low-stock markers PLUS proactive internal Super Admin alerts** that prompt responsible employee to review replenishment. Per-SKU minimum available quantity, reorder thresholds, alert timing/frequency/routing remain `DEFERRED`. No automatic PO, purchase, inventory adjustment or outbound alert approval. Distinct from GAP29 expiry and GAP14 stock accounting | `APPROVED / C` for feature scope; threshold/timing `DEFERRED` evidence | `NOT_STARTED*` = no tested implementation evidence; not proof no development | `CONDITIONAL` for feature, pending rule approval+UAT; all preexisting legal/supplier/inventory launch gates unchanged | Owner/PO, Inventory/Purchasing, Finance, UX/Tech/QA | Owner C approved; BA scope closed but algorithm/test dataset depends on SKU balances, consumption and lead-time evidence. Verify correct available-vs-reserved logic, authorized bilingual UI, proactive alerts, no auto PO/change or duplicate notification. Evidence-backed tests before `VERIFIED` | Draft evidence-driven per-SKU threshold proposal + FR/UAT; don't invent numbers |
| `GAP-34` *(new candidate)* | In-Pilot dedicated Super Admin tracking of **claims to external distributors for supplier-side returns, refunds and credit notes**: proposed `ADM-SS15` P1/Phase P2. Different from existing GAP13 contractual return eligibility and GAP17 customer payment reconciliations. No new supplier contract, refund SLA, credit booking rule implied | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` no feature evidence | `CONDITIONAL` if included, `NON_BLOCKING` if excluded; core purchase/return financial controls remain applicable | Owner/PO; Purchasing/Finance/Legal; Tech/QA | One A/B/C/D choice for separate feature scope; data/acceptance after provider documents; no duplicate question about previously approved supplier return rights | Ask one new business-scope question only |

**Supersession:** older GAP33 `UNANSWERED` entries are historical and superseded by owner C. GAP01–32, RC003, GOV001 and GAP17/Q21 Security/DR `UNANSWERED` remain unchanged. `NOT_STARTED*` reflects missing proof, not a development-status assertion.


## LATEST ACTIVE DELTA — GAP34/Q1/C APPROVED; GAP35/Q1 UNANSWERED — 2026-11-22

| GAP | Business decision / open business dependencies | Decision | Implementation | Launch | Responsible | BA closure criterion | Implementation/launch criteria and next action |
|---|---|---|---|---|---|---|---|
| `GAP-34` | **Approved C:** detailed supplier-side claims for distributor returns/refunds/credit notes, disputes and delays tracked/analyzed inside Super Admin in first Pilot. **Deferred**: supplier contract terms, evidence and accepted claim types, delay time and aging, KPI/report design, accounting integration rules and technical estimates. No supplier dashboard, auto credit, auto purchase or unauthorized adjustment | `APPROVED / C` feature inclusion; operational terms/KPIs `DEFERRED` | `NOT_STARTED*` — no verified build/UAT evidence | `CONDITIONAL` for feature and financial proof; mandatory supplier/legal/finance gates keep `BLOCKING` as before | Owner/PO, Purchasing/Operations, Finance/Accounting, Legal, Tech/UX/QA | Feature-scope decision closed on explicit owner C; remaining clauses classified with required evidence; final signed BA FR/UAT awaits supplier contracts and real document examples | Identify distributor and PO/return case, credit-note/refund proof, dispute/delay status, data provenance, financial controls and authorized bilingual UI; run UAT with disputed/unpaid/partial documents; no claim closure or financial write-off absent evidence and owner approvals; verify separately before launch |
| `GAP-35` *(scope candidate only)* | Whether multi-item bundles / promotional campaign tooling belongs in Pilot. Existing GAP16 limited owner-approved discounts remain. Proposed `ADM-SS18` P2/P3 is **PROPOSED**, not approval | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` no evidence | `CONDITIONAL` if selected; `NON_BLOCKING` if excluded, basic approved pricing unchanged | Owner/PO; Finance/Pricing, Product/Tech/QA | Exactly one owner A/B/C/D for scope or `DEFERRED` with evidence, no repeat of standard discount policy | If selected, validate stock/price/margin/eligibility and approvals using approved GAP14/16, and obtain FR/UAT and launch evidence; no invented discount floor, revenue loss budget or campaign periods |

**Supersession / status guarantee:** Rows identifying GAP34 as `UNANSWERED` are historical and superseded by owner `C`. All decisions GAP01–33 and GOV001 unchanged. GAP17/Q21 remains `UNANSWERED` in Security/DR. No legal, implementation, accounting or launch condition marked satisfied by this choice.


## LATEST ACTIVE DELTA — `GAP35-Q1 / C` APPROVED; `GAP36-Q1` UNANSWERED — 2026-11-22

| GAP | Approved decisions / deferred essentials / technical implementation | Decision | Implementation | Launch | Responsible / external evidence | Exact closure and next action |
|---|---|---|---|---|---|---|
| **GAP-35** | **Approved:** include multi-SKU bundles **and** promotional campaign management in Super Admin for first Pilot (`ADM-SS18` promoted from BA `PROPOSED P2/P3` **only for this scope**). **Deferred:** campaign/bundle composition, customer eligibility, actual item prices/margins, discount stacking, start/end, budget, campaign approval details and returns treatment pending SKU/legal/finance evidence. **Technical:** configuration, permissions, pricing checks, bilingual UI, audit/UAT | **`APPROVED / C` for scope**; detailed rule decisions `DEFERRED` | `NOT_STARTED*` means no build proof, not proof work hasn't begun | `CONDITIONAL` for new feature; original `BLOCKING` core launch gates preserved | Owner/PO; Finance/Pricing, Product/Merchandising, Legal/Compliance, Tech/UX/QA; actual SKU shortlist, landed costs/margins, promotion constraints and approved offer examples | **BA scope closed** on explicit owner C; full FR/UAT needs evidence-backed policy. Verify no publish/discount without Owner approval GAP16, no oversell GAP14, correct returns GAP13, financial reconciliation GAP17, audit and AR/EN tests. Launch only upon tested and legally compliant feature evidence; prepare rule options rather than invent numbers |
| **GAP-36** *(new scope candidate)* | Dedicated Super Admin distributor offer-comparison and purchase-planning/supplier-alternative workflow; `ADM-SS17` in BA `PROPOSED P2/P3`, not yet owner approved. Existing basic purchase controls GAP05/15 remain | **`NEEDS_OWNER_DECISION / UNANSWERED`** | `NOT_STARTED*` — no verified implementation | `CONDITIONAL` if included; `NON_BLOCKING` if excluded; baseline procurement controls still launch-critical | Owner/PO; Purchasing, Finance, Tech/QA; supplier quotes/lead times/quality and commercial evidence will be needed to detail workflow | One A/B/C/D Pilot scope choice only; no procurement schedule, distributor agreement, price, automatic PO, automatic supplier replacement or supplier app inferred |

**Supersession:** Earlier `GAP35-Q1 UNANSWERED` row is historical, now replaced by Owner's explicit `C`. GAP17 Q21 is still `UNANSWERED` under Security/DR and prior GAP01–34 statuses unchanged.

## CURRENT appended control — GAP36 APPROVED / GAP37 UNANSWERED (baseline `.38`)

| GAP | Approved / open BA business decisions | Decision | Implementation | Launch | Responsible | Evidence / specific BA and launch closure | Next task |
|---|---|---|---|---|---|---|---|
| `GAP-36` | `B` approved: **basic quote comparison** for distributors inside Super Admin by **documented price/terms/quality**. Actual suppliers, comparison criteria, supporting documents, UI and cost still open. No auto supplier choice, scheduling, or PO. | **`APPROVED/B`** feature; evidence-based details `DEFERRED` | `NOT_STARTED*` no build/UAT evidence | `CONDITIONAL` feature; supplier/legal gates remain `BLOCKING` | Owner/PO, Purchasing, Quality, Finance, Tech/QA | **BA scope:** B is approved; detailed BA criteria after real quote records/standardized item-pack and quality proof; **implementation:** tested comparisons, audit and no auto procurement; **launch:** verified real evidence, accurate display, correct PO manual approval, regulatory/provider gates satisfied | Collect quote templates/examples from real distributors, draft FR/UAT, avoid inventing weights or supplier data |
| `GAP-37` *candidate only* | Customer aggregated purchasing statistics **inside Customer Web**, separately from approved order history and reordering, and **without** branch features rejected under GAP30/A; proposal source `WEB-SS09` `P2/P3` only | `NEEDS_OWNER_DECISION / UNANSWERED` | `NOT_STARTED*` no evidence | `NON_BLOCKING` until included; `CONDITIONAL` only if explicitly approved | Owner/PO, Product, UX, Tech/QA, Privacy | **BA:** one scope choice A/B/C/D; **implementation:** only for explicitly approved option; **launch:** no extra gate if excluded | Ask one new scope question; no fabricated analytics KPIs or app additions |

**Authority:** This most recent GAP36 B row supersedes historical `GAP36 UNANSWERED` lines above. No changes to GAP01–35 or GAP17 Q21 Security/DR `UNANSWERED`.

## CURRENT appended control — GAP37 APPROVED/A and requirements-alignment checkpoint (baseline `.39`)

| GAP | Approved business scope / essential deferrals / technical work | Decision | Implementation | Launch | Responsible | BA closure vs implementation/launch criterion | Next actionable task |
|---|---|---|---|---|---|---|---|
| **GAP-37** | Owner **A**: no separate **Customer Web** personal purchasing statistics dashboard in first Pilot. Existing buyer account, order history and Reorder remain (GAP21/GAP26). Proposed `WEB-SS09` statistics **excluded from Pilot**; the branch part already excluded under GAP30. No Mobile analytics automatically approved | `APPROVED / A` for exclusion; post-Pilot potential `RECOMMENDED_ONLY` | **No Pilot build required** for excluded analytics. `NOT_STARTED*` does not establish the build state of approved order history or Reorder | `NON_BLOCKING` for excluded analytics. Original regulatory/warehouse/payment/commerce blockers unchanged | Owner/PO (scope), BA/Product (traceability), UX/Tech/QA (test approved customer flows) | **BA:** Owner A documented, mark `WEB-SS09` stats out-of-scope; no question repeat. **Implementation:** retain and separately test approved history/Reorder without introducing unapproved analytics. **Launch:** excluded feature requires no evidence; approved core features need UAT | Update Pilot backlog and traceability, not new dashboard spec |
| **Next evidence task (not GAP38)** | `PROPOSED` BA P0 and manual-operation rows still need crosswalk to all approved/deferred owner decisions; legal/tax/SKU/provider evidence remains missing | `RECOMMENDED_ONLY` for workplan | `NOT_STARTED*` crosswalk evidence unavailable | Original global `BLOCKING` gates remain | BA/Product/Tech/QA + Purchasing/Finance/Legal | Produce evidence-driven P0/FR/UAT map and raise only a real, nonduplicate, answerable business trade-off | Run `28_REQUIREMENTS_P0_ALIGNMENT_WORKING.md` plan; no numerical GAP expansion |

**Authority:** This latest row supersedes historic `GAP37-Q1 UNANSWERED` candidate entries, preserving all GAP01–36 owner approvals and all evidence-dependent deferrals. GAP17 Q21 remains `UNANSWERED` under Security/DR. No Project Files upload verified.
