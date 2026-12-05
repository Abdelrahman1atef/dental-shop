# Dental Pilot — Owner Decision Addendum and Gap-Review Administrative Closure

**Recorded:** 2026-11-22  
**Evidence:** Owner's explicit decision in this conversation (owner statement reproduced below).  
**Document control:** Addendum to active `PILOT-DECISIONS-2026-11-22.39` / Governance v39, **not a replacement or new governance baseline**.  
**Review:** `Gap_Review_Report_2026-11-22.md`, 62 findings A-01 through F-07; triage package prepared 2026-11-22.  
**Status:** `OWNER-APPROVED IN CHAT — ADMINISTRATIVE REVIEW CLOSURE ONLY`.

## Decision DR-CLOSE-001 — Approved Pilot application/seller scope

**Owner's exact statement (2026-11-22):**

> Scope: Keep the approved single-seller Pilot with Customer Web, Customer Mobile, and Super Admin; Supplier Dashboard later.

**Disposition:** APPROVED / CONFIRMED. The initial Pilot has exactly three applications: **Customer Web, Customer Mobile, Super Admin**. It is a **single-seller (1P)** owned-inventory business. Supplier Dashboard, supplier self-service and third-party marketplace onboarding are **excluded from the initial Pilot** and may be assessed in a later phase through explicit scope-change governance. This resolves the **A-01 provenance/confirmation request** without altering the already-approved v39 functional scope. A-02 remains held post-Pilot; no timeline or supplier-phase trigger was approved.

**Unchanged:** GAP01–37 including GAP28–36 approved Pilot features, existing Pilot volume targets, exclusions, finance approvals, app languages, order and inventory guardrails.

## Decision DR-CLOSE-002 — Gap-review disposition

**Owner's exact statement (2026-11-22):**

> Gap review closure: I approve administrative closure as TRIAGED / ACTIONS TRANSFERRED. This is not implementation or launch sign-off.

**Disposition:** APPROVED. Close the **review exercise** as `TRIAGED / ACTIONS TRANSFERRED` against all **62/62** tracked findings; preserve the underlying actions and source references. Review closure **does not** mean 62 requirements resolved, implemented or signed off. Each underlying finding remains `OPEN` until its particular acceptance evidence is reviewed, except A-01 which is resolved by the explicit owner confirmation, and issues held by approved scope boundaries are marked `HOLD` without changing v39.

**Governance restriction (exact owner statement, 2026-11-22):**

> Keep the existing v39 approved features unchanged unless I explicitly approve a scope change.

**Consequences:** A-04 capacity sequencing/cost assessment remains open, **not** a grant to remove or shift already-approved features to a later release. Existing legal/regulatory, tax, sourcing, storage, capital, payment/COD, courier, security/DR and operational evidence gates remain applicable. This is **not** SRS/ERD/API/UI design sign-off; it is **not** permission to start live trading or declare implementation readiness. The separate 7 launch-gate obligations remain open.

## Follow-on work disposition (no fresh approval implied)

| Item | State after this decision | Required evidence or timing |
|---|---|---|
| A-01 / scope provenance | **RESOLVED — OWNER CONFIRMED** | This addendum (verbatim owner statement) |
| A-02 / future supplier roadmap | **HOLD — POST-PILOT** | Explicit later scope-change decision if activated |
| A-04 / capacity and sequencing | **OPEN — ACTIONS TRANSFERRED** | Delivery estimate/plan; existing features cannot be removed without approval |
| Remaining design-affecting findings | **OPEN — ACTIONS TRANSFERRED** | Signed rule / model / test at the relevant module design checkpoint |
| Documentation-only findings | **OPEN — ACTIONS TRANSFERRED** | Versioned corrections checked by BA/QA/Tech |
| Evidence-dependent launch findings | **OPEN — ACTIONS TRANSFERRED** | Contracts, legal opinions, real operating plans and verified gates |
| `GAP17 Q21` Security/DR | **UNANSWERED / EVIDENCE-DEPENDENT** | Cost/risk/security review; no RPO/RTO value has been approved |

## Next design-critical question — DEC-02, finding B-01

**Owner input needed before checkout/order state-machine design:** For **COD orders**, exactly what event is `ORDER_CONFIRMED`, starting the **30-minute buyer self-cancellation window** and locking the price under GAP12/GAP14?

- **A — At successful COD order submission:** the system accepts checkout and issues an order number. Any additional *buyer confirmation of COD* is a distinct event; the existing 24-hour rule for COD orders not confirmed by the buyer remains in place. **Suggested for consistency** with the immediate reservation-on-creation rule, but **NOT APPROVED**.
- **B — At subsequent express buyer confirmation of COD:** the 30-minute window begins only when the buyer confirms; the earlier order submission is not this `ORDER_CONFIRMED` event. Design must separately protect the reservation and price rules. **NOT APPROVED**.
- **C — Different defined event:** Owner to specify exactly when, by whom and using which system event. **NOT APPROVED**.

**Source conflict requiring clarification:** v39 GAP12 states 30 minutes **from order confirmation**; v39 GAP14 reserves COD stock upon confirmation of order creation, expires COD orders **not confirmed by the customer** after 24 hours, and locks the price upon order confirmation. GAP20 allows 24/7 checkout but staffed processing only in published hours. Existing governance does **not** unambiguously equate these phrases to one timestamp. The 24-hour calendar-vs-working-time interpretation (B-02) remains a separate open subissue; **do not resolve it by assumption**.

## Filing/control notes

- No original v39 archive or development documentation was overwritten.
- These two decisions are effective by the owner's explicit recorded chat message; separate corporate signatures/evidence, if later required by project governance, remain distinct.
- This addendum is intended to accompany the updated gap register. Future answers should be appended as new dated decisions, not silently retroactively edited into old source decisions.
