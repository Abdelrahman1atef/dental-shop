# 13 — GAP-23 Q1 / Out-of-stock SKU visibility & restock interest — APPROVED / C

| Field | Value |
|---|---|
| Document ID / version | `GAP23-OOS-VISIBILITY-2026-11-22.02` |
| Date | 2026-11-22 |
| Status | `ACTIVE / APPROVED` owner choice **C** for business principle only |
| Change summary | Recorded owner-approved option C. Interest channel/privacy/notification implementation remain open, not approved by implication |
| Next action | Convert C into requirements and evidence-gated privacy/operations tasks; candidate independent GAP24-Q1 only |

## Pre-question duplication / source review

- `01` GAP14 approved that stock cannot be oversold, 15-minute online payment reservation, COD reservation on order confirmation, QC/quarantine and FEFO. **Those rules do not determine whether a zero-available SKU should appear in customer search/catalogue.**
- `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` proposed `WEB-SS05` specifically tests prevention of selling the same item twice. It does not approve a catalogue display policy. All proposals remain `PROPOSED`, not owner decisions.
- `GAP18` requires AR+EN customer interfaces, `GAP21` requires a signed-in account to order, `GAP20` allows ordering 24/7; none states visibility for zero available-to-sell stock.
- This **is a business UX/scope choice** because it affects customer experience, product demand learning and communications. It is not a new rule allowing sale without stock.

## Original options for audit only — Q1 (now answered: C)

**For a listed SKU with zero units available for sale in the Pilot, what should the customer see?**

- **A — Hide it from catalogue and search:** show it again when available. Deep links must not falsely indicate stock.
- **B — Keep it visible as “Out of stock” but prevent addition to cart or checkout (recommendation):** supports demand visibility without accepting an unfulfillable order; no restock notification promised.
- **C — Allow a non-binding restock inquiry/waitlist:** SKU visible with a clear interest/request action, not an order and not an advance payment. Requires separate privacy/operational check and explicit sign-off on handling inquiries; **no preorder or delivery promise is approved**.
- **D — DEFER:** depend on customer research / product categories / operational demand evidence; set trigger and document owner.

**All options:** must maintain no overselling, no unauthorized restricted-product access, no payment for unavailable stock, and accurate AR/EN availability. Do not infer automatic stock reservation or a preorder system from any option.

**Owner:** Project Owner/PO. **BA decision stage close:** explicit answer or documented deferral with evidence trigger. **Implementation:** `NOT_STARTED*` (no evidence). **Launch:** `CONDITIONAL` to real stock synchronization, accurate cart/checkout blocking, AR/EN QA and compliance.


## Owner decision — Q1 / C (approved 2026-11-22)

> GAP-23 Q1: أختار C — عرض المنتجات غير المتوفرة مع إتاحة تسجيل اهتمام غير ملزم وإشعار محتمل بالتوفر، دون إنشاء طلب أو دفع مقدم، وتظل تفاصيل القناة والخصوصية والتنفيذ بحاجة مراجعة.

### Approved business principle

1. An SKU with **0 available-to-sell units remains visible** in customer catalogue/search/product page, labelled **currently unavailable** (accurate Arabic and English UI under GAP18).
2. Customer may **record a non-binding expression of interest** in restocking the SKU. This is **not** a sales order, sales reservation, deposit, pre-order, dispatch commitment, priority entitlement or future stock guarantee.
3. **No add-to-cart / purchase / payment** for the unavailable SKU. Stock availability and checkout safeguards from GAP14 remain in force; a notification cannot be promised as automatic or by any specified date.

### Open implementation/privacy dependencies (not approved)

- `DEFERRED / Legal & Privacy + Operations`: lawful basis, disclosure/consent and withdrawal mechanics for interest contact, approved communication channel, amount and retention of collected personal data, messaging vendor requirements, access permissions, send/manual/automatic flow and timing.
- `DEFERRED / Product & UX`: whether sign-in is required to register *interest* (GAP21 mandates sign-in for **purchase** only), presentation of interest request and potential duplicate requests. No unapproved UX policy assumed.
- Verify professional SKU visibility/eligibility rules with GAP06 legal categorization and avoid exposing restricted items improperly.
- `APPROVED` business choice is NOT privacy clearance or implementation signoff; no real contact campaign should start before these decisions are resolved based on evidence.

### Closure & acceptance

- **Decision:** `APPROVED` for visibility + non-binding interest principle only. Other noted choices formally `DEFERRED` until lawful/operations evidence.
- **Implementation:** `NOT_STARTED*` (no proof supplied). Functional tests for zero-stock visibility, AR/EN copy, interest submission without order or charge, API rejects zero-stock checkout and restores purchase only after verified stock availability; security/privacy and eligibility tests to be added upon approved design.
- **Launch:** `CONDITIONAL` until workflow, data handling and UAT verified. Original commercial/regulated product launch blockers unchanged.
- **Owner/roles:** Project Owner/PO; Product/UX/Tech/QA; Legal/Privacy and Operations for interest records/comms.
- **Next action:** draft FR/UAT, collect privacy/operations evidence; `GAP24-Q1` candidate on order amendment **not answered**.
