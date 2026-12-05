# 19 — GAP-29 Q1 / Near-expiry inventory warnings in Super Admin — ACTIVE / APPROVED (MERGED B)

| Control | Value |
|---|---|
| Version / date | `GAP29-EXPIRY-ALERT-2026-11-22.02` / 2026-11-22 |
| Status | `ACTIVE / APPROVED / B (REVISED MERGED B+C)` — feature scope approved; numeric policy and implementation open |
| Change summary | Owner selected revised B merging passive visual expiry warnings with proactive internal Super Admin alerts. Expiry thresholds, timing, repeat cadence and automatic actions remain unapproved |
| Next action | Create FR/UAT for combined internal visual + proactive alert in Pilot; gather SKU/Quality/Regulatory evidence for valid thresholds. Ask no repeat B/C question |

## Provenance and no-duplication test

- **PROPOSED baseline:** `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip`, `tables/requirements.csv`, `ADM-SS13`: «إنذارات قرب الصلاحية وإعادة الطلب وفق قواعد مصدق عليها». Classified `P1 / Phase P2`, **not an owner-approved first-Pilot requirement**.
- **Already approved in GAP14:** actual Lot/Expiry capture, stock controls and FEFO; these require recording/managing expiry but do **not by themselves** approve proactive near-expiry alerts or automatic restocking.
- **Still evidence-gated:** per-SKU/regulatory minimum remaining shelf life (`D-SS13` and GAP14) needs validated product/legal information. Do not invent 90/180-day thresholds, notify vendors, change stock availability or auto-create purchase orders by this question.
- **Scope distinction:** decision whether expiry warnings feature exists in **Super Admin first Pilot**, distinct from choosing numeric thresholds and implementing inventory screens/FEFO.

## Q1 — HISTORICAL ORIGINAL CHOICES, NOW ANSWERED BY REVISED B

**بالنسبة لمنتجات المخزون المسجَّلة بالـLot وتاريخ الصلاحية، هل عايز تنبيهات عن اقتراب انتهاء الصلاحية داخل Super Admin خلال الـPilot؟**

- **A — متابعة يدوية فقط خلال الـPilot:** عرض تواريخ الصلاحية في سجل المخزون والتقارير التشغيلية اللازمة، والموظف يراجع يدويًا. لا نضيف تنبيهات قرب صلاحية تلقائية من أول إصدار.
- **B — علامات تحذير داخل Super Admin (الترشيح):** إظهار حالة تحذير واضحة للدفعات القريبة من الانتهاء وفق حدود تتحدد بعد دراسة الأصناف، بدون إرسال تنبيهات خارجية أو أوامر شراء تلقائية.
- **C — تنبيهات تشغيلية استباقية داخل Super Admin:** إشعار للمستخدم المسؤول عند اقتراب انتهاء صلاحية دفعة، وفق معايير ومواعيد لاحقة موثقة؛ بدون شراء أو شطب تلقائي.
- **D — تأجيل قرار نطاق التنبيهات:** لحين دراسة الأصناف وحدود الصلاحية والتكلفة التشغيلية؛ لا تُضاف التنبيهات للـPilot تلقائيًا.

**Historical status (SUPERSEDED):** `NEEDS_OWNER_DECISION` before owner revised B.  **Implementation:** `NOT_STARTED*` as no evidence available. **Launch:** `CONDITIONAL` only if feature selected; product legal/quality controls `BLOCKING` remain independent. **Owner:** Owner/PO selects Pilot scope; Ops/Inventory/Quality and Regulatory supply per-SKU evidence; Tech/QA implement/test approved outcome.


## Owner final answer — 2026-11-22 — `GAP29-Q1 / B (REVISED MERGED)`

> GAP-29 Q1 — بعد توضيح الفرق بين التحذيرات والتنبيهات، أختار B: دمج تحذيرات الصلاحية الظاهرة على الدفعات مع التنبيهات الاستباقية داخل Super Admin خلال الـPilot، بدون اعتماد حدود زمنية أو آلية تكرار أو إجراءات تلقائية. سجّل القرار، وحدّث الوثائق والأرشيف، وانتقل لسؤال أعمال جديد واحد فقط إن لم يكن مكررًا.

- The **final B** is the **revised option after the B/C difference was explained**. Unlike original B (only visible warning), this approved package comprises **both** (1) lot-row or inventory detail **visual near-expiry warning** and (2) **proactive internal Super Admin alert** to the responsible staff member, without requiring manually inspecting each SKU one-by-one.
- **Scope approved:** first Pilot, **Super Admin only**, internal visual + proactive warnings for products with relevant Lot/Expiry records, to prompt human review.
- **Explicitly not approved:** any days-before-expiry rule, SKU thresholds, repeated alert cadence, alert delivery schedule, external e-mail/SMS/WhatsApp/Push, automatic restocking/purchasing/stock write-off, product discount, disposal or return. No blanket threshold such as 90/180 days.
- **Evidence dependencies:** actual Pilot product groups and SKU-level expiry regulatory/quality rules; inventory data accuracy, permissions, processing criteria, monitoring and recovery, documented procedures for appropriate human action. These must be analyzed as evidence and implementation tasks; owner approval needed only for later real business trade-offs.
- **Owner/roles:** Owner/PO for approved feature scope; Operations/Inventory/Quality with Regulatory for allowed expiry thresholds and reaction policy; Product/UX, Tech and QA for FR/UAT, AR/EN and access rules.
- **Decision status:** `APPROVED / B (MERGED)`; **Implementation:** `NOT_STARTED*` evidence missing; **Launch:** `CONDITIONAL` for feature, global legal/product-quality `BLOCKING` gates remain unaffected.
- **BA decision close:** merged warning/alert feature scope closed now. **Implementation close:** verified accurate lot/expiry conditions, timely in-product visibility and proactive admin display using documented approved per-SKU conditions; responsible permissions, bilingual UI, no automatic stock or finance action, human process and exception scenarios tested. **Launch evidence:** signed QA/Regulatory approvals and UAT before feature claimed `VERIFIED`.
- **Next action:** update Pilot feature list/FR/UAT, investigate per-SKU policy evidence. Separate possible `GAP30-Q1` multi-address/clinic-branch stored profiles is **UNANSWERED**.
