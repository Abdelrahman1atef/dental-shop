# 16 — GAP-26 Q1 / Repeat order from past purchases (Customer Web & Mobile) — APPROVED / B

| Field | Value |
|---|---|
| Version / date | `GAP26-REORDER-SCOPE-2026-11-22.02` / 2026-11-22 |
| Status | `ACTIVE / APPROVED / B` — owner explicitly approved initial Pilot feature |
| Change summary | Owner B approved Web/Mobile reorder from purchase history in first Pilot release; historical P1/Phase P2 proposal does not define current scope |
| Next action | Define testable Web/Mobile reorder stories and acceptance criteria; independent `GAP27-Q1` draft-delegation scope candidate not yet answered |

## Why distinct and decidable

- GAP21/A mandates customer registration/sign-in before checkout, but **does not** decide whether a customer can copy old purchased items into a new cart from order history.
- GAP23/C handles out-of-stock SKU visibility and interest, not previous-purchase reorder.
- GAP24/A handles **edits to an already confirmed** order; GAP25/A handles **one consolidated shipment for each** customer order. A *fresh order created from a previous order* is different from either.
- Source `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` in `tables/requirements.csv` suggests `WEB-SS07` / `MOB-SS04` as **P1 / P2 expansion**, not approved P0. There is **no approved owner position** in current active GAP01–25 on a quick-reorder feature.
- This is a real **pilot feature scope** choice with a lower-scope default; it is not a forced missing security/technical parameter or a required legal conclusion. Existing customer checkout from catalog remains required.

## One potential owner business question — Q1 (UNANSWERED)

**هل عايز زر «إعادة طلب» من سجل مشتريات العميل على Customer Web وCustomer Mobile ضمن الـPilot، ولا نأجّله؟**

- **A — Exclude from Pilot / recommended:** Customer can order again through the ordinary catalog and checkout; **no special re-order button** in initial release. Add to post-Pilot backlog for real usage feedback.
- **B — Include re-order shortcut in Pilot:** On customer request, copy *only the prior item selections* to a **new cart**, show current price/pack/availability/eligibility and require new explicit customer confirmation/payment, never auto-submit/charge. Out-of-stock/restricted items cannot be purchased without current validation.
- **C — Shopping list only, no one-click copy of a past order:** Show past purchases for reference/favorites; users add products individually from current catalog, with all current controls.
- **D — DEFER:** Decide after short user research and engineering cost/priority evidence; log evidence required, no feature considered approved.

**Stage:** Decision `NEEDS_OWNER_DECISION`; Implementation `NOT_STARTED*` no evidence; Launch `CONDITIONAL` only if feature added, without changing global launch blockers. Owner Project Owner/PO; UX/Tech/QA responsible for effort and acceptance. No automatic pricing, backorder, buyer eligibility override, extra app or change to one-shipment rule.


## CURRENT OWNER APPROVAL — `GAP26-Q1 / B` (2026-11-22)

> GAP-26 Q1: أختار B — إضافة إعادة الطلب من سجل المشتريات في Customer Web/Mobile ضمن الـPilot، بحيث يتم إنشاء سلة جديدة والتحقق من البيانات والأسعار والمخزون والأهلية ثم تأكيد العميل، دون طلب أو دفع تلقائي.

**Decision:** `APPROVED / B` for Customer Web and Customer Mobile, Pilot release. Copy previous product selections into a **new cart** for fresh customer review. Check current stock, SKU/variant/pack/shade and price, buyer/SKU eligibility and cart rules, show changes clearly and require a new explicit order confirmation. Never replay a historical charge, create a new order automatically, reserve out-of-stock products, infer backorder or skip legal validation.

**Source precedence:** The proposed BA `WEB-SS07` & `MOB-SS04` describe reorder as P1/Phase P2 **PROPOSED**. Specific owner approval now includes this one feature in the Pilot; no bulk promotion of other P1/P2 backlog items.

**Excluded:** subscription-based repeats, auto-fulfillment, old saved prices, automatic payment, silent substitution, old eligibility authorization reuse, notification channel/marketing permissions, clinic assistant delegated drafts.

**Acceptance:** User signs in; selects prior order; system makes a new editable cart; reports changed/invalid/sold-out SKUs and current pricing clearly; after customer changes/confirmation follows the standard checkout without any charge until normal payment step; no duplicate charge/order without action; verify API level, error states, AR/EN across Web+Mobile, order→stock→finance audit. Reference GAP06, 14, 17, 21, 23, 25.

**Status:** Business `APPROVED / B`, Implementation `NOT_STARTED*` no supplied proof, Launch `CONDITIONAL` for tested function. All existing global `BLOCKING` gates unchanged. **Next:** FR/UAT with edge cases; raise independent `GAP27-Q1` business scope choice only. This historical document's earlier `UNANSWERED` section is superseded by this addendum.
