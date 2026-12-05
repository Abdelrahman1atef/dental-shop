# 18 — GAP-28 Q1 / Proactive customer order-status push notifications — APPROVED / B

| Field | Value |
|---|---|
| Version / date | `GAP28-ORDER-PUSH-2026-11-22.02` / 2026-11-22 |
| Status | `ACTIVE / APPROVED / B` — included in first Pilot as optional Customer Mobile order-status Push |
| Change summary | Owner B approved optional order-status Push in first Customer Mobile Pilot; provider/events/schedule/consent mechanism not approved |
| Next action | Draft Pilot FR/UAT and research provider, privacy/consent and event triggers. Do not ask same owner scope question again |

## Scope / why this is a distinct decision

- **Source:** `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` → `tables/requirements.csv`, `MOB-SS05`: «تنبيهات حالة الطلب بعد موافقة العميل», Priority `P1`, Phase `P2 توسيع`. **PROPOSED** only; not owner-approved or automatically part of first Pilot.
- **Already approved:** `WEB-SS06`/`MOB-SS03` proposed order-status views align with existing customer order tracking in approved workflow. GAP12 requires notice before the second failed-delivery attempt; GAP23's possible stockout notification has its own deferred privacy/channel considerations. None explicitly approves **optional proactive Mobile push notifications on order-status changes in initial Pilot**.
- **Impact:** Distinct feature with permission/consent UX and app push infrastructure. Details of triggers, integration provider, privacy, retention, delivery guarantees and legal compliance **not approved** by a scope vote.

## Q1 — HISTORICAL OPTIONS (ANSWERED B on 2026-11-22)

**هل نضيف إشعارات Push استباقية عن تغيّر حالة الطلب على تطبيق Customer Mobile من أول إصدار للـPilot، ولا نكتفي بمتابعة الحالة من الحساب والإخطارات التشغيلية المطلوبة؟**

- **A — Not part of first Pilot (recommended for minimal scope):** Keep customer order-status tracking and operational/legal notices already required (including before the second delivery attempt), but **exclude optional proactive order-status Push** from initial release. Track as Post-Pilot proposal without promise.
- **B — Include optional Mobile Push in first Pilot:** Customer may opt in to receiving proactive order-status Push for meaningful changes; actual consent, legal/privacy requirements, which events and provider capabilities are **evidence/implementation tasks** and must be approved if they create business tradeoffs. No guaranteed push delivery or third-party channel assumed.
- **C — Include customer-visible in-app notifications only:** Display a notification/inbox within the signed-in Mobile app on relevant order changes, without authorizing external Push/SMS/WhatsApp. UX/inbox implementation and permissions require specifications; distinct from simply reading the order status page.
- **D — DEFER deciding scope:** Research first Pilot customers' appetite, cost and integration feasibility; no proactive notification feature approved yet, and it remains out of committed first-release scope pending decision.

**Criteria:** Owner's explicit A/B/C/D; if D, research dependency with owner and evidence. `Implementation = NOT_STARTED*` (no evidence). `Launch = NON_BLOCKING` if feature excluded; `CONDITIONAL` if proactively notifying until legal/privacy, QA and provider testing. **Responsible:** Owner/PO scope; Product/UX/Tech/QA; Legal/Privacy/Operations. No user-visible communication promises or exact push frequency automatically adopted.


## Current owner-approved outcome — `GAP28-Q1 / B`

> GAP-28 Q1: أختار B — إضافة إشعارات Push اختيارية على Customer Mobile لتغيّرات حالة الطلب خلال الـPilot، مع عدم اعتماد مزود أو أحداث تفصيلية أو مواعيد إرسال أو آلية موافقة قبل الدراسة والتنفيذ.

- **Decision `APPROVED`:** Optional proactive Push notifications for order-status changes inside first **Customer Mobile** Pilot. The customer order-status page remains available; no mandatory opt-in inferred.
- **Still `DEFERRED`:** Provider/product, event list, timing/guarantee, exact permissions/consent flow, privacy basis, retention, channel fallbacks, budget and limits. Owner did not select any of these details.
- **FR/UAT:** Respect user choice and device permission, eligible signed-in customer and own order, chosen eligible order events only after validation, bilingual messages, safe failure handling without claiming order event never happened, audit/privacy requirements, no marketing by default.
- **Decision closure:** feature-in-Pilot principle explicitly approved; technical/legal evidence not provided. Implementation `NOT_STARTED*` evidence absence, Launch `CONDITIONAL` and global gates unchanged. Distinct from GAP12 second delivery notice and GAP23 possible restock communication.
- **Next action:** Move proposed `MOB-SS05` to committed Pilot backlog, then seek provider/legal evidence and write testable acceptance. `GAP29-Q1` is an unrelated tentative **UNANSWERED** feature-scope question for near-expiry warnings in Super Admin, without assuming expiry thresholds.
