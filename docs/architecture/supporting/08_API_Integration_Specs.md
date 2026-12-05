# 08 — API & Integration Specification

**DOCUMENT STATUS:** Draft engineering specification, **not** Owner approval of implementation or launch. Source baseline Governance v39 + approved owner addenda `DR-CLOSE-001/002`, `DR-GAP14-COD-001`, `DR-C02-CONTACT-001` dated 2026-11-22; documentation revision v1.1 (DESIGN INPUT). All `UNVERIFIED` implementation marks mean no test/build evidence supplied, not proof nothing has been built.

## 1. Design status, security and layering

**API endpoints below are PROPOSED resource contracts**, not deployed interfaces nor owner-approved software design. `v1` path names are examples and require architecture review; no PSP, courier, SMS, push or tax provider has been chosen. External distributors are **off-platform** and receive no supplier API or dashboard. The only clients are Customer Web, Customer Mobile and Super Admin.

**Identity boundary:** customer token/session cannot invoke admin endpoints. Owner/staff each have individual accounts; all users with access to finance records require 2FA; approvals are server-enforced and bound to immutable actor/time/approval action. Do not trust a request body declaring `is_owner`. Claims of buyer identity/eligibility cannot be inferred from unaudited free-text professions.

## 2. Contract conventions (candidate)

**Owner-approved account fields:** Egyptian mobile is required for account registration; email is optional. Normalization/verification/duplicate and account recovery are security-design items (not approved OTP). Contacting a buyer operationally does **not** grant marketing permission; choose notification channels at integration review.


- Transport HTTPS, JSON in UTF-8, no API-key secrets in client applications; Arabic/English via `Accept-Language` without translating SKU identifiers and manufacturer symbols.
- Candidate headers: `Authorization: Bearer <session>` (or equivalent secure session), `Idempotency-Key`, `X-Request-ID`, `If-Match` for optimistic concurrency. Final auth transport `TECHNICAL DESIGN TBD`.
- Money as **integer minor units + ISO currency** (for Egyptian pound `EGP`, fractional-unit/tax handling to be validated by accounting); never binary float; prices and legal tax presentation pending review.
- Candidate envelope: `{data, meta: {request_id, record_version, decision_status}, errors: [{code, message, field}]}`. `NOT_CONFIGURED` provider/threshold blocks action rather than invoking defaults.
- Error suggestions: `AUTH_REQUIRED`, `ACCESS_DENIED`, `SKU_NOT_ELIGIBLE`, `STOCK_UNAVAILABLE`, `PRICE_CHANGED_RECONFIRM`, `HOLD_EXPIRED`, `PAYMENT_UNKNOWN`, `OWNER_APPROVAL_REQUIRED`, `ALREADY_PROCESSED`, `POLICY_NOT_APPROVED`, `QUALITY_HOLD`, `CARRIER_EVENT_UNVERIFIED`. Codes are technical design, not customer policy.
- Approval/correction operations require durable audit event, authorization, payload hashes/correlations and business record versions. Log minimal PII; retention TBD (`DEP-017`).

## 3. Candidate API inventory with gating

| Verb | Proposed route | Principal | Semantics | Unresolved dependency | FR |
| --- | --- | --- | --- | --- | --- |
| GET | /catalog/skus | Customer Web/Mobile; anonymous browse if lawful | SKU, availability incl OOS, eligibility labels | DEP-002,DEP-036 | FR-CAT-001,FR-CAT-003 |
| GET | /catalog/skus/{skuId} | Customer Web/Mobile | Pack/variant, legal claims, QC eligible status | DEP-002,DEP-036 | FR-CAT-003 |
| POST | /auth/register | Customer Web/Mobile | Create account: Egyptian mobile required, email optional; OTP/provider/verification design pending | DEP-022,DEP-017 | FR-ACC-001,FR-ACC-005 |
| POST | /auth/session | Customer Web/Mobile | Sign in; provider/mechanism TBD | DEP-022 | FR-ACC-001 |
| POST | /restock-interests | Customer; access/consent TBD | Nonbinding interest record; no reservation | DEP-023 | FR-CAT-002 |
| POST | /checkout/holds | Signed-in eligible buyer | 15min stock hold; atomic reservation | DEP-002,DEP-006,DEP-012 | FR-ORD-008 |
| POST | /orders | Signed-in eligible buyer | Per-order address; price assent; online vs COD; COD one-step finalization and stock reservation; idempotent | DEP-005,DEP-006,DEP-007 | FR-ORD-005,FR-ORD-006,FR-ORD-007 |
| GET | /orders | Signed-in buyer | Own order history; no personal analytics | DEP-022 | FR-ORD-004,FR-OUT-002 |
| GET | /orders/{id} | Order owner | Separate finance/fulfillment/refund display | DEP-022 | FR-ORD-001 |
| POST | /orders/{id}/cancel | Order owner | 30min self-cancel then support request | DEP-011 | FR-ORD-001 |
| POST | /orders/{id}/amendment-requests | Order owner / support assisted | Manual request before carrier handover | DEP-024 | FR-ORD-002 |
| POST | /orders/{id}/reorder-cart | Order owner | New cart with current validation | DEP-025 | FR-ORD-004 |
| POST | /returns | Order owner | Case initiation, legal policy validated | DEP-010 | FR-RET-002 |
| POST | /mobile/push-subscriptions | Signed-in mobile buyer | Optional permission/grant/revoke device token | DEP-026 | FR-NTF-001 |
| GET | /admin/alerts | Authorized staff | Near-expiry/low-stock alerts separately labeled | DEP-027,DEP-030 | FR-INV-004,FR-INV-005 |
| POST | /admin/purchase-orders | Admin purchaser | Draft PO and source evidence | DEP-004,DEP-014 | FR-PUR-001 |
| POST | /admin/purchase-orders/{id}/approve | Owner | Owner approval before distributor commitment | DEP-014 | FR-PUR-001 |
| POST | /admin/receipts | Admin QA/stock | Actual GRN + partial qty + lot & QC result | DEP-012 | FR-INV-001 |
| POST | /admin/stock-adjustments/{id}/approve | Independent eligible checker | Every adjustment requires independent second person | DEP-014 | FR-INV-003 |
| GET | /admin/distributor-quotes/compare | Internal purchasing | Price/terms/quality documented; no auto selection | DEP-033 | FR-PUR-002 |
| POST | /admin/distributor-claims | Purchasing/finance | Distributor return/credit claim distinct from RMA | DEP-031 | FR-PUR-003 |
| POST | /admin/landed-costs | Finance/stock | Actual direct/shared cost allocation trace | DEP-013 | FR-PUR-004 |
| POST | /admin/orders/{id}/dispatch | Fulfillment | One carrier consignment after all picks validated | DEP-008 | FR-ORD-003 |
| POST | /admin/shipments/{id}/attempts | Operations | Proof, attempt <=2; prior notification before second | DEP-008 | FR-NTF-002 |
| POST | /admin/returns/{id}/qc | Authorized QC | Disposition/release only after quarantine review | DEP-010 | FR-RET-001 |
| POST | /admin/refunds/{id}/approve | Owner | Approval, original payment and provider-verified completion | DEP-011 | FR-PAY-003 |
| POST | /admin/reconciliations | Finance preparer | Daily checks, weekly owner approval, mismatches | DEP-034 | FR-PAY-006 |
| POST | /admin/finance-adjustments | Finance preparer + owner approval | Append-only correction and linked original entry | DEP-018 | FR-PAY-007 |
| POST | /admin/chargebacks | Finance preparer | Dispute evidence/decision/fees independent | DEP-006 | FR-PAY-004 |
| GET | /admin/reports/pilot | Owner/authorized admin | Pilot KPI and three-level profitability | DEP-013,DEP-037 | FR-ANL-001,FR-ANL-002 |
| GET | /admin/reports/delivery | Owner/authorized admin | Verified delivery fees/attempts by area | DEP-028 | FR-ANL-003 |
| GET | /admin/reports/margins | Owner/authorized admin | SKU/category margins with returns/discounts | DEP-029 | FR-ANL-004 |
| POST | /admin/bundles | Authorized admin | Draft only pending approved commercial policy | DEP-032 | FR-PRC-003 |
| POST | /admin/campaigns | Authorized admin | Draft only until owner-approved price/discount | DEP-015,DEP-040 | FR-PRC-004 |
| POST | /admin/cod-reviews/{id}/approve | Owner | Per-customer manual review, no automatic restriction | DEP-020 | FR-COD-001 |
| GET | /admin/audit-events | Authorized auditor/staff | Tamper-evident access and finance events | DEP-017,DEP-018 | FR-AUD-002 |
| POST | /webhooks/payment | PSP signed server-to-server | Verify authenticity, idempotent payment event | DEP-006 | FR-PAY-001,FR-PAY-002 |
| POST | /webhooks/carrier | Courier signed server-to-server IF vendor supports | Provider evidence only; manual import fallback | DEP-008 | FR-ORD-003 |

## 4. Checkout atomicity, delayed payment and state consistency

`POST /checkout/holds` must take an atomic stock-reservation lock/version and return `expires_at` computed from **approved 15-minute** duration; payments are provider initiated only when stock/eligibility/price have been validated. `POST /orders` must be idempotent for same customer/checkout attempt; persistent order price snapshot is independent of any future price/campaign changes. Any price delta from current cart returns `PRICE_CHANGED_RECONFIRM` with updated totals for explicit buyer acceptance. A COD order is accepted and confirmed on the **single successful buyer Checkout action**; it reserves stock, snapshots the price, and starts the approved 30-minute self-cancellation window. There is no separate buyer COD confirmation endpoint/event required, and **no 24-hour cancellation/release triggered by lack of a second confirmation**. Other lawful cancellation, stock and payment controls remain unchanged. Do not assume these choices specify particular PSP capture mode; confirm ability to charge immediately.

For a signed, duplicate or delayed webhook: verify signature and provider reference, de-duplicate by `(provider, provider_event_id)` plus business payment identity, reconcile **actual** money event, and return provider-appropriate acknowledgement. If money arrived but no valid order exists, record unallocated receipt in suspense and allow order completion only after stock/price review and **customer agreement**, else route to owner-approved verified refund. When charge success is received after hold expiry, **never** assume the released stock remains available. Before releasing a hold, inspect the PSP for an in-flight/unknown charge where partner capability permits. Handle concurrency, time zones, clock skew and retries with deterministic tests. Exact provider retry/ack codes remain `DEP-006`.

## 5. COD/reconciliation ledger semantics

Store separately: order due; courier-collected COD gross; contractually allowed fees/deductions; courier payable/receivable net; actual bank credit or documented company cash; unmatched items; refund pending/completed; chargeback principal and fee; owner-reviewed correction. Source evidence and settlement references are mandatory. `delivered != company_cash_received != reconciled`. On first business day after agreed remittance date overdue receivable recorded; unresolved discrepancies investigated immediately and escalated after **two business days**. Manual ledger import is a conditional operating option (`ADM-SS09`) but does not remove 2FA/accountability/owner signoff.

## 6. Proposed event and data contracts

| Event | Publisher | Consumer / effect | Required evidence | Failure route |
| --- | --- | --- | --- | --- |
| order.confirmed | OrderService | Inventory/fulfillment status, optional mobile push | order id, price snapshot, approved buyer and address | Outbox retry without new order |
| payment.updated | Verified PSP adapter | Finance suspense/order allocation | provider operation and signature | UNKNOWN/PENDING + staff follow-up |
| reservation.expired | Reservation engine | Release only after payment state check | hold id, expires, PSP verify result | Hold EXCEPTION while money unknown |
| cod.remittance.recorded | Finance/courier import | Reconciliation | gross/fee/net, actual company receipt proof | Open variance / late receivable |
| shipment.attempt.recorded | Courier or Ops | Delivery attempts/cases, mobile status | attempt no, objective reason, notice before #2 | Reject attempt #3 or missing notice |
| return.qc.completed | Quality Ops | Inventory disposition & refund recommendation | arrival time, lot, inspector, evidence | Hold quarantine on missing result |
| refund.updated | PSP/Finance | Order refund status and reconciliation | owner signoff, origin refs, completion proof | Do not blindly retry unknown |
| stock.threshold.crossed | Inventory engine | Super Admin in-app alerts | SKU approved trigger/threshold | No external message or automatic PO |
| lot.expiry.warning | Quality/inventory engine | Super Admin visual and proactive alert | lot date and per-SKU approved threshold | No auto disposal/price change |
| price.change.approved | Owner admin | Catalog published price after guard | price draft, landed cost, loss budget status | Reject below-cost without approved exception |
| security.suspicious.detected | Security audit | Immediate owner escalation | actor/time/action and review record | Keep audit event even if push fails |

## 7. Integration decision table

| Integration | Current status | Earliest valid binding step | Hard stop |
|---|---|---|---|
| PSP online charge/refund/chargeback | **NOT SELECTED** (GAP07/17) | `DEP-006` complete, signed provider spec + staging tests | Never present sandbox success as paid real order |
| COD carrier and remittance | **NOT SELECTED** (GAP07/08) | `DEP-007/008/034`, agreed settlement statements and evidence | Never mark carrier cash as received by company |
| Courier handover/POD/RMA | **NOT SELECTED** (GAP08/12/25) | Provider terms and adapter acceptance or controlled manual proof | No third attempt, no split shipping, no invented delivery fee |
| Mobile Push | **OPTIONAL FEATURE APPROVED**; provider/consent TBD (GAP28) | `DEP-026` with privacy/permission and error handling | Do not send marketing or promise delivery |
| Restock contact | **NONBINDING INTEREST APPROVED**; channel TBD (GAP23) | `DEP-023` legal consent + channel review | No unsolicited message or preorder collection |
| Distributor communications | **OFF-PLATFORM, HUMAN** (GAP05/15/36) | Approved PO + external supplier agreement | No supplier login, 3P API, auto purchase or payout |

## 8. Test harness and contract validation

Pre-integration mocks may exercise recorded `success, pending, failed, duplicate, late, reversed, refunded, unknown` payment events; COD delayed remittance with unapproved deduction; carrier no-POD, second attempt before notice, two failures/RTS; partial PO/GRN; stock race; missing SKU shelf-life; invalid eligibility; malformed webhook/signature; duplicate refund and unauthorized price change. E2E tests must link to `TC-*` in the traceability matrix and include AR/EN plus permissions. Restore drills and data-privacy signoffs require actual policies, not this API draft.

## 9. Baseline contract corrections and Customer Service

Maintained route/resource aliases and source-reference corrections are in [shared contracts](../contracts.md#contract-aliases-and-reference-corrections). Feature reference lists preserve imported values as provenance, not a second route inventory. Technical lead owns transport/naming/idempotency/concurrency and adapter contracts; domain feature owns permissions, evidence guards and business effects. Security reviews grants; Finance/Legal/Ops supply their dependency evidence. Only existing approved owner decisions establish business policy.

The following candidate resources fill documented technical gaps without granting business rights:

| Routes / operation | Owner | Boundary |
|---|---|---|
| POST /support-cases; GET /support-cases; GET /support-cases/{id}; POST /admin/support-cases/{id}/events | F12 | Minimum request/result, data, access checks, transitions and unresolved CS-01 in [F12](../../features/F12.md#minimum-complaint-persistence-and-integration-contract) |
| POST /admin/refunds | F09 | Prepare draft only; separate owner approval and actual execution proof |
| POST /admin/skus/{id}/publish | F02 | Legal/QC/price guards; final publication grants DG-01 unresolved |
| POST /admin/auth/login | F14 | Named account and mandatory financial-access 2FA; mechanism DEP-018 |
| POST /admin/approvals/{id}/approve | F14 with domain owner | Resolve typed operation; enforce owner-only and independent-checker constraints rather than generic privilege |

All case operations enforce authentication, ownership/explicit staff grant, minimal PII, record-version checks, request correlation, safe error messages and audit history. Cases do not execute finance or inventory changes. Business resolution/escalation and reopening policy remain CS-01; no provider or SLA is selected.

## 10. Domain operation gaps recovered from source requirements

| Proposed route | Principal / guard | Owner |
|---|---|---|
| POST /admin/picks | Explicitly authorized inventory/fulfillment; actual lot, FEFO and complete-line validation before dispatch | F06/F05 |
| POST /admin/prices/{id}/approve | Owner only; current cost, before/after/reason/time; approved order snapshots unchanged | F10 |
| POST /admin/promotions/{id}/approve | Owner only after approved policy; no below-cost effect without numerical loss budget plus specific approval | F10 |

Resource draft creation/read/query operations not explicitly enumerated remain architecture work under the owning feature, not permission to expose a generic write endpoint. The maintained per-requirement operation/entity indexes in each feature correct the coarse inherited P0 indexes. Security and domain guards apply on every mutation.
