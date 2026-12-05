# 17 — GAP-27 Q1 / Clinic assistant drafts under a buyer account — APPROVED / A

| Field | Value |
|---|---|
| Version / date | `GAP27-ASSISTANT-DRAFTS-2026-11-22.02` / 2026-11-22 |
| Status | `ACTIVE / APPROVED / A` — Pilot delegation excluded; Post-Pilot proposal only |
| Change summary | Owner explicitly selected A: defer assistant delegated drafting feature until after Pilot; only eligible signed-in buyer prepares and confirms Pilot order |
| Next action | Remove restricted clinic-assistant draft delegation from initial Pilot backlog/acceptance scope; retain WEB-SS08 as noncommittal Post-Pilot candidate. Next distinct business question only if required. |

## Evidence of a distinct, nonduplicate business choice

- Source: `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` → `tables/requirements.csv` → `WEB-SS08` = «تفويض مساعد عيادة للمسودات دون دفع»، with acceptance «مساعد لا ينجح في اعتماد الطلب دون المالك», priority `P1`, Phase `P2 توسيع`. This is **PROPOSED**, not an approved requirement.
- Approved GAP21/A: buyer must sign in to complete purchase; says **nothing** about delegating preparatory drafts to another human. Approved GAP06 legal buyer/product eligibility and existing access controls remain binding.
- Approved GAP26/B: repeat purchase from buyer's *own* history into new cart; it does **not** authorize clinic assistants' access to customer history, creation of drafts, confirmation or payment.
- Scope question can be answered now: whether the initial 6-week Pilot should add optional controlled delegation as functionality, use manual collection, or exclude/ defer it. Exact legal entitlement and safe role system remain evidence and implementation work if feature chosen. The question is not a request to invent OTP/permissions/retention details.

## Q1 — HISTORICAL OPTIONS (ANSWERED A, 2026-11-22)

**هل نسمح لمساعد العيادة بإعداد مسودة مشتريات للعميل المفوِّض خلال الـPilot، من غير ما يقدر يأكد الطلب أو يدفع؟**

- **A — Defer feature until after Pilot (recommended):** Only the authorized buying customer account prepares/checks out orders. No assistant subaccount or delegated draft UI in first Pilot; keep `WEB-SS08` as post-Pilot proposal.
- **B — Include restricted delegated draft feature in Pilot:** After lawful account-owner authorization, assistant may prepare/edit **draft cart only** under restricted access. Authorized eligible buyer must review and explicitly confirm/check out/pay; assistant cannot create a confirmed order or pay. No assumption on security method, signed authority form, share of history, mobile parity, or eligibility by SKU.
- **C — Manual collaboration outside delegated app roles in Pilot:** Clinic assistant may send an item list to the authorized buyer through ordinary manual workflow, and buyer independently composes/checks out the cart under their own account. No delegated account or assistant app feature is authorized; precise business support process would be documented if chosen.
- **D — DEFER decision:** No assistant function approved yet; collect first Pilot buyer/clinic team research and technical/security/legal feasibility evidence, then ask only if a real scope trade-off remains.

**Decision criteria:** Explicit owner A/B/C/D or `DEFERRED` + named evidence. **Implementation:** `NOT_STARTED*` no documentary evidence; **Launch:** `CONDITIONAL` only if feature selected, with verified authorization/draft-only access/eligible buyer checkout tests. **Owners:** Owner/PO decision; Product/UX, Tech/Security/QA, Legal/Privacy evaluate roles/evidence. No new app, supplier workflow, COD exceptions, automatic purchase or unapproved buyer rights.


## OWNER APPROVAL / CURRENT OUTCOME — `GAP27-Q1 / A`

> GAP-27 Q1: أختار A — تأجيل خاصية تفويض مساعد العيادة وإعداد المسودات داخل النظام إلى ما بعد الـPilot؛ العميل المخول يجهز ويؤكد الطلب بنفسه.

- **Decision:** `APPROVED / A` for the initial Pilot: no in-system assistant subaccounts or draft-cart delegation. The eligible authorized buying customer prepares/checks out the order personally via the signed-in account. No surrogate confirmation/payment or delegated buyer access.
- **Classification nuance:** This is an **approved negative scope decision** (exclude/defer feature), *not* `DEFERRED` unanswered decision. The **possible future feature** remains `POST-PILOT PROPOSAL`, without any promised scope/date/budget.
- **FR/UAT:** Buyer-only purchase flows per GAP21 and GAP06. Do not build or require testing of a delegated-assistant workflow for Pilot; verify no unapproved alternative role can create/confirm/pay for orders. Reorder GAP26 remains authorized for the purchasing customer only.
- **Implementation:** `NOT_STARTED*` (lack of provided build evidence). **Launch:** `NON_BLOCKING` for omitted assistant feature. No impact on global `BLOCKING` launch gates.
- **Next action:** Correct traceability: `WEB-SS08` → Post-Pilot candidate, no requirement to implement in first Pilot. New `GAP28-Q1` about proactive order-status notifications is a separate **unanswered** Pilot-scope tradeoff based on proposed `MOB-SS05`; it does not extend confirmed-order status viewing or mandatory pre-second-attempt notice automatically.
