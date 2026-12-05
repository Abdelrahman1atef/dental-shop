# 15 — GAP-25 Q1 / Split dispatches for a single confirmed customer order — APPROVED / A

| Field | Value |
|---|---|
| Version / date | `GAP25-SPLIT-SHIPMENT-2026-11-22.02` / 2026-11-22 |
| Status | `ACTIVE / APPROVED / A` (owner-approved single consolidated dispatch only) |
| Change summary | Owner approved option A for one consolidated dispatch; prior candidate/options retained below as historical question, not active |
| Next action | Translate one-dispatch policy into SOP/FR/UAT and obtain courier evidence; GAP26 candidate scope question separate |

## Non-duplication and scope

- GAP15 permits **partial receipt from a distributor into our inventory**; it does not authorize **partial shipment of a customer's order**.
- GAP12 sets 2 delivery attempts **per order** and cancellation/failed delivery rules. It does not specify sending different parts of **one confirmed order at different dates/times**.
- GAP24 newly permits a **customer-requested manual change** to an existing order before carrier handover. It does not define an **operations-initiated** decision to send the same order in multiple deliveries.
- GAP14 stock reservations/prevention of overselling remain mandatory; GAP07/17 payment/COD/reconciliation rules remain intact. Splitting parcels on same dispatch due to weight/packaging is **not** the question; focus is distinct fulfillment dispatches at different times.
- Search of live approved `01`/`02`/`04`, GAP12–17 and 18–24 and the proposed 1P BA did not establish owner-approved split-dispatch policy. The old Hybrid GAP numbering is unrelated.

## Single owner question — Q1

**في Pilot، لو الطلب المؤكَّد فيه أكتر من منتج، هل تسمح بإرسال أجزاء الطلب في شحنات منفصلة في أوقات مختلفة؟**

- **A — One consolidated dispatch per customer order (recommendation):** Ship the whole order together when it is ready; if an item becomes unavailable/held, notify customer for manual resolution consistent with GAP24/GAP12 and financial/stock controls. No promise of partial or automatic later delivery.
- **B — Split only after manual review and explicit customer agreement:** A request for two dispatches can be evaluated by support/owner-appropriate roles, after verifying inventory, courier services, extra costs, payment/refund and approval requirements; no automatic splitting or unapproved fees.
- **C — Allow automatic split shipments when some items are ready:** This would require separate carrier/tracking/payment/COD/return handling and any charged costs or timelines still need new owner approvals and verified provider feasibility; no automatic implementation authorization implied.
- **D — DEFER:** Wait for actual carrier/PSP contracts, shipping cost and fulfillment constraints before deciding if one order may be sent in multiple dispatches.

**Historical decision state before owner answer (SUPERSEDED):** `NEEDS_OWNER_DECISION`. **Current decision:** `APPROVED / A` (see below). **Implementation:** `NOT_STARTED*` evidence absent. **Launch:** `CONDITIONAL` for consolidated workflow; all prior `BLOCKING` legal/commercial gates unchanged. **Owner:** Project Owner/PO; Logistics, Finance, Support, Tech/QA to assess acceptance and provider evidence. No guarantees of restock/backorder, no extra charge or promise without approval. 


## Owner-approved `GAP25-Q1 / A` — 2026-11-22 (CURRENT)

> GAP-25 Q1: أختار A — شحنة واحدة مجمّعة لكل طلب عميل خلال الـPilot، ولو ظهر نقص أو مشكلة تتم مراجعة الحالة والتواصل مع العميل قبل الشحن وفق قواعد GAP-24 وGAP-12، دون شحن جزئي افتراضي.

### Binding policy and limits

1. During the Pilot, every customer order is picked, QC-checked, packed and sent in **one consolidated carrier dispatch**. Do not ship a subset at one date and remaining items in a later dispatch by default.
2. If an item becomes missing, held, unfit or otherwise creates a problem **before handover**, Support/Operations must review the actual status and contact the customer to resolve it prior to dispatch according to already approved GAP24 manual amendment policy and GAP12 cancellation/review rules. Staff **cannot** silently swap SKUs, auto-reduce quantity, charge differently or promise later supply.
3. This concerns **separate dispatches at different dates/times**, not the physical number of cartons handed over together in a single consignment. No carrier tracking/label design assumption is approved.
4. Continue GAP14 FEFO and no-overselling/inventory controls; GAP07/17 payment/COD/reconciliation; GAP12 self cancellation within 30 minutes and delivery attempts per order; GAP24 optional manually reviewed amendment. Do not infer carrier contract terms, fees, separate shipments, payment rules or service times.

### Stage status and criteria

| Stage | State | Criteria/evidence |
|---|---|---|
| BA Decision | `APPROVED / A` | Owner explicit answer in canonical `01` and here; exact policy defined. No additional question for same choice |
| Remaining research | `DEFERRED` | Carrier actual process, labels, pickup/returns, package count, costs, time commitments, staff operations; gather quotes/contracts and operational evidence |
| Implementation | `NOT_STARTED*` (not evidenced) | FR/UAT + SOP: one dispatch event/reference per order, pick complete available eligible lots, test held/missing SKU -> pause & customer contact, accepted/rejected amendment, no auto partial dispatch, financial audit and order status, mobile/web notice bilingual |
| Launch | `CONDITIONAL` feature; existing global `BLOCKING` remains | Signed-off Ops/UAT, courier workflow and feasible charges/return process, reconciled order-to-delivery/payment records, safety/legal gate evidence. No launch approval inferred |

**Owners:** Project Owner (policy), Support/Operations/Logistics (workflow), Finance (COD/adjustments), Tech/QA (system + tests), carrier (evidence). **Next:** perform SOP/FR/UAT and evaluate separate GAP26 optional repeat-order scope candidate. No re-questioning GAP25.
