# 20 — GAP-30 Q1 / Per-order delivery address; saved addresses and branches out of Pilot

| Control | Value |
|---|---|
| Version / date | `GAP30-MULTIADDRESS-2026-11-22.02` / 2026-11-22 |
| Status | `OWNER-APPROVED / A` business scope; `WORKING` implementation evidence and acceptance specifications |
| Change summary | Owner chose per-order address entry for first Pilot, without saved multiple-address directory or clinic branch management |
| Next action | Map checkout/address steps to Web/Mobile FR/UAT; collect area, courier and privacy evidence; do not reopen multiple-address/branch scope question |

## Authority and exact answer

**Owner:** «GAP-30 Q1: أختار A — عنوان توصيل يُدخل لكل طلب خلال الـPilot، ويمكن أن يختلف من طلب لآخر، دون دفتر عناوين محفوظة أو إدارة فروع. سجّل القرار أو التأجيل وفق حالته، وحدّث الوثائق والأرشيف ونقطة الاستئناف، وانتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض تفاصيل إضافية.»

**Authority:** `GAP30-Q1 / A`, decision baseline `PILOT-DECISIONS-2026-11-22.32`. Distinct from PROPOSED `MOB-SS06`/`WEB-SS09`, which describe branch capabilities in a later phase and are not approved for first Pilot.

## Approved business rule

1. Customer must supply a **delivery address for every newly created order**, either in Customer Web or Customer Mobile. It may differ from other orders.
2. The first Pilot does **not** include an address book of reusable saved shipping addresses or customer-side clinic branch management, branch-specific profiles, separate branch permissions or branch-spend reports.
3. Each confirmed order must still preserve the **actual address tied to that order** to enable fulfillment, delivery evidence and legally required records, under privacy and access rules; it is not a customer address-book feature.
4. GAP21 account/login is required for purchase. GAP24 manual amendment requests **before carrier handover** are unchanged, not a guarantee of modification. The geographic Pilot area and courier rules are still `DEFERRED` under GAP04/GAP08.
5. No automatic location, shipping price, postcode, map provider, saved address reuse, retention period, or courier interface is implied.

## Closure and controls

- **Decision:** `APPROVED / A` for first-Pilot scope. **Implementation:** `NOT_STARTED*` — no evidence available. **Launch:** `CONDITIONAL` for valid address handling, with pre-existing Legal/Logistics `BLOCKING`; excluded advanced address and branch features `NON_BLOCKING`.
- **Owner/PO:** confirms scope; **Product/UX + Tech/QA:** design and test; **Operations/Courier:** requirements/coverage; **Legal/Privacy:** collection, sharing and retention rules.
- **BA stage closed when:** this owner choice recorded in 01, 02, 04 and handoff; evidence-gated address-format/coverage/privacy tasks have owners and are not silently approved.
- **UAT / implementation:** signed-in customer checkout on both Web/Mobile prevents confirmation without address; orders can have distinct shipping addresses; changing an order's address follows GAP24 manual support path; no saved address-book/clinic branch views; AR/EN rendering is verified; invalid/out-of-area addresses rejected according to later approved criteria; persist a traceable order address with legally reviewed access/retention.
- **Launch satisfaction:** credible UAT evidence plus actual courier service zones and written privacy/logistics policy. No launch gate marked satisfied by this document.
