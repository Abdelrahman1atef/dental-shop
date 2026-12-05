# 14 — GAP-24 Q1 / Requests to amend a confirmed order — APPROVED / A

| Field | Value |
|---|---|
| Version / date | `GAP24-POST-CONFIRM-EDIT-2026-11-22.02` / 2026-11-22 |
| Status | `ACTIVE / APPROVED` owner chose **A** for manual request principle only |
| Change summary | Explicitly approved manual amendment request **before handover to carrier**; no guarantee; financial/provider details not inferred |
| Next action | Translate approved A into SOP/FR/UAT; obtain PSP/carrier evidence; GAP25 question is separate and unanswered |

## Why this is not a duplicate

- GAP12 covers **customer-initiated cancellation**: self-cancel within **30 minutes** of confirmed order, support review afterwards, two delivery attempts; it does not establish whether a customer may **change delivery address, item or quantity after confirmation**.
- GAP14 covers accurate prices/stock, reservations and FEFO. GAP17 covers payment, refund and reconciliation; no policy grants a post-order amendment without reconciling changes.
- GAP20 permits order intake 24/7, not round-the-clock staff action; GAP21 mandates account before placing orders. GAP23 is restock-interest only, unrelated to confirmed order changes.
- In reviewed proposed BA `D-SS..` list and current approved `01`–`04`, no explicit owner decision on amendments after confirmation was found. This is a **new business experience/cost/scope trade-off**, not a demand for implementation details.

## Original A/B/C/D options for audit — Q1 (answered A; not an open question)

**After an order has been confirmed, should the customer be able to request a change to the products, quantities or delivery address before the carrier handover?**

- **A — Manual request, subject to review (recommendation):** Customer contacts support; staff checks fulfillment stage, stock, price, payments and delivery feasibility. Any change is applied only after validation, customer consent to applicable differences and required owner financial approvals, without guaranteeing the request. Once handed to carrier, no standard amendment is promised; applicable legal rights remain.
- **B — No amendments after confirmation:** Customer may use existing **30-minute cancellation** where eligible or contact support afterwards for cancellation review under GAP12; a new order can then be placed. Statutory customer rights remain.
- **C — Limited address/contact correction only:** Support may review and correct delivery data before carrier handover; products and quantities are not editable after confirmation. No self-service or guaranteed timing assumed.
- **D — DEFER:** obtain real fulfillment/carrier/PSP process evidence and then decide whether any amendment workflow is feasible.

**No option here approves:** changing paid price without required customer/owner consent, refund shortcuts, unreserved inventory, reopening GAP12 30-minute cancellation, automatic edits after carrier handover or any specific request SLA.

**Roles:** Owner/PO for policy; Support/Operations + Finance + Tech/QA for feasibility and acceptance; Legal/Privacy for consumers/record modifications where needed.

**Historical pre-approval status (superseded by owner choice A below):** `NEEDS_OWNER_DECISION`. The latest owner-approved state is `APPROVED / A`; implementation evidence and launch verification remain pending.


## Owner-approved decision — `GAP24-Q1 / A` (2026-11-22)

> GAP-24 Q1: أختار A — السماح للعميل بطلب تعديل يدوي للمنتجات أو الكميات أو عنوان التوصيل قبل تسليم الشحنة للناقل، بعد مراجعة الدعم للمخزون وحالة الطلب والدفع وإمكانية التنفيذ، مع موافقات التغيير المالي المطلوبة، ودون ضمان قبول الطلب.

### Binding business policy

1. Customer can **request** manual amendment of order products, quantities or delivery address **after confirmation and before handover of the consignment to carrier**. Contact and review happen through support; no customer self-service editing granted.
2. Support checks actual order state, stock availability/reservation, existing paid/COD position, effect on price/financial documentation, dispatch readiness and carrier feasibility. Staff may deny infeasible request; request acceptance is **never guaranteed**.
3. Only execute an approved feasible amendment with necessary customer agreement to changes and all previously required financial authorizations. Record who requested/assessed/approved/executed what and when, order old/new values and inventory/payment impacts.
4. GAP12 self-cancel within **30 minutes** from confirmation remains untouched; after handover to carrier, this decision grants **no standard amendment entitlement**. Applicable cancellation/return rights remain in force.
5. GAP14 no overselling, price-confirmation and stock reservation, GAP17 financial/reconciliation and owner financial signoffs continue to apply. No new automatic refund/collection scheme or rate/SLA/fees approved.

### Open dependent items — `DEFERRED`, not missing re-approval of A

- Evidence from PSP and courier: which edits/refunds/authorizations are supported once payment/label exists, reconciliation mapping, cutoffs and costs (no numerical SLA assumed).
- Support/Operations/Finance/Tech produce workflow/SOP, controls for access to address/PII, approval exceptions and tested audit log. If any **new** business trade-off emerges from real provider limits, return that discrete choice to owner then; otherwise use implementation tickets.

### Acceptance / closure checkpoints

- BA business principle **CLOSED/APPROVED**: owner A recorded in canonical decision register; provider detail remains separately deferred.
- `Implementation=NOT_STARTED*` (no verified build proof): test allowed request, rejected request, order already handed to carrier, stock shortage, price and payment deltas, authorized vs unauthorized changes, partial refund/extra collection mapped to GAP17 and existing approval roles, customer notice AR/EN; verify no overselling and audit trail.
- `Launch=CONDITIONAL` only for this capability; lawful communications, tested customer refunds and PSP/carrier compatibility must be evidenced. Original entity/warehouse/product/commercial gates remain blocking.
- Responsible: Owner/PO (business); Support/Ops (case handling); Finance (payment effects); Tech/QA (implementation); Legal/Privacy (rights/data).
- **Next action:** finalize SOP/FR/UAT and provider validation; one **independent** owner question candidate `GAP25-Q1` about one versus multiple dispatches of an order is still **UNANSWERED**.
