# Controlled delta — delivery costs and operating expenses (implements F11-API-005, 006, 007 and 008)

**Status:** proposed, implemented.
**Authority:** `F11-API-005`, `006`, `007` and `008` are the rows this slice implements
(`docs/02_API_Design_and_Rules_APPROVED.md` lines 539 to 542), with `FR-ANL-002` and `FR-ANL-003` as their requirements and
`DG-05` as the measurement rule that governs what a cost figure may be used for. `F11-API-001` to `004` — the pilot,
contribution, delivery and margin reports — are **not** built here; section 2 gives the input each one is missing.

**Ownership note:** the four operation rows belong to the F11 contract. This document records every difference between what
those rows assume and what this slice stores, with the reason for each.

**Decision record:** building the two records first, and leaving the four reports unbuilt, is a decision this agent took
under the owner's standing grant to settle a business question without waiting for him (WhatsApp, 2026-12-12 23:10:41 EET,
`wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`): "لو محتاجه قرار تجارى او بسنيس ابقا ابحث عنه على النت
على احسن طريقه للمعالجه عشان انا لو طولت و مردتش عليك". It is the agent's decision, not the owner's sentence, and it changes
no money movement: nothing here pays, collects or refunds. The coordinating agent's instruction on the same point was
explicit — build `005` to `008`, leave `001` to `004` declared and ungranted, and do not build a report over unverified
payment state behind a "provisional" label. A number that reads as revenue and is not verified revenue is worse than no
number, and the label is the first thing dropped when someone screenshots it.

## 1. What it adds

- `shipment_costs`: one row per shipment and cost type, `amount` either a known figure or an explicit null, the receipt
  the figure rests on, who recorded it and a deterministic `operation_key`.
- `operating_expenses`: one row per expense type and day, classified `fixed`, `variable` or `unclassified`, optionally
  against one order, always with its receipt.
- `GET /admin/shipment-costs` (`F11-API-005`), `POST /admin/shipment-costs` (`006`), `GET /admin/operating-expenses`
  (`007`) and `POST /admin/operating-expenses` (`008`).
- A named document type, `expense_evidence`, added to both document-type CHECKs in the read-assert-write shape, so a
  receipt for money the shop spent cannot be a product photo.
- `PERM-19` (reporting) for an owner provisioned before these routes existed, through a grant migration that has both
  paths — the existing owner and a freshly provisioned one — tested.

## 2. What is not built, and the input each operation is missing

| Operation | Missing input |
|---|---|
| `F11-API-001` `GET /admin/reports/pilot` | No `payments` table exists, so "verified payment" has no record to count: the provider and its collection behaviour are `DEP-006`, still open. A pilot report built on `orders.payment_state` would count a state a customer's checkout wrote about itself as a payment the shop verified. |
| `F11-API-002` `GET /admin/reports/contribution` | The same verified payment fact, plus the fixed-cost allocation the contribution formula needs (`DG-05`). |
| `F11-API-003` `GET /admin/reports/delivery` | Delivery attempts: `F05-API-013` is not built, so there is no attempt to attribute a cost to, and the `region_code` axis needs the delivery zones `DG-03`/`DEP-005` has not settled. |
| `F11-API-004` `GET /admin/reports/margins` | A lot cost basis. `DG-05` governs the approved formulas and the values they may not fabricate; without it a margin row is arithmetic over numbers nobody approved. |

None of the four has a route, and no permission code was granted for one. "Ungranted" here means there is nothing to
grant: a route that answered `403` would look like a feature waiting on a permission rather than a feature waiting on its
inputs, which is the more expensive misreading.

## 3. Every difference from the shape the contract assumes

| Difference | Why |
|---|---|
| `delivery_attempt_id` is absent from the cost record and from the request | `F11-API-006` names it, and there is no delivery-attempts table in this schema: `F05-API-013` is not built. A nullable column pointing at a table nobody has built is a column somebody fills with a number that means nothing, and it would pass every check while carrying no reference. The column arrives with the table, in the slice that builds the table. |
| `amount` on a shipment cost may be `NULL`, and the null is a fact | `F11-API-006` says "unknown null", and it means it: "we do not know what this delivery cost" is not zero. `CHECK (amount IS NULL OR evidence_id IS NOT NULL)` enforces the other half — a known figure has a receipt. A report that reads these rows has to be able to say *incomplete* rather than count a zero, which is why the projection returns the null as a null. |
| Neither record has a version column, and neither response carries an ETag | Both are append-only: a correction is another row that names what it corrects, never an edit of a figure somebody already reported. A version tag that can never change invites conditional requests against nothing, so `F11-API-006` and `008` say "immutable, no version tag" in their rows instead of shipping one. |
| `currency` is not stored; the projection returns `EGP` | The shop is Egypt-only and prices in one currency, which `skus.currency` and `orders.currency` already fix at `EGP`. A per-row currency column would be a column that always holds the same value until the day it silently does not. A second currency is a delta with its own migration. |
| The receipt type is named `expense_evidence`, and the write requires it to be that type and to have been staged by the same admin | The contract says `evidence_id:evidence`. A type is what makes that mean a receipt rather than any document in the system, the same way `dispatch_handover` and `cod_collection_receipt` name theirs. The same-admin rule is what stops one admin attaching another's document to a figure they reported. |
| The `operation_key` is deterministic: `F11-006:<shipment>:<cost_type>` and `F11-008:<expense_type>:<incurred_on>` | The rows require "no double counting". An idempotency key alone stops a replayed request, not a second request with a fresh key, so the uniqueness lives in a key derived from the fact being recorded. The consequence is declared rather than hidden: **one cost of a type per shipment, and one expense of a type per day.** A genuine second cost of the same type on the same shipment needs a distinguishing record, which is a delta with its own migration, not a column that makes the key ambiguous. |
| Both lists accept `sort_direction`, `page` and `per_page`, and the expense list filters `incurred_on` by `from`/`to` | The rows name only `sort_by`, and every other admin list in this codebase carries the same envelope (`docs/02_API_Design_and_Rules_APPROVED.md`, pagination contract). A list that paginates differently from its neighbours is a client bug waiting to be written. An unlisted `sort_by` value is refused, not ignored. |
| An expense's `incurred_on` may not be in the future | The rows do not say it. A cost the shop has not incurred yet is a budget, and a budget in the expense record would be counted as money already spent. The refusal is one comparison and it is asserted in the tests. |
| `PERM-19` is granted for `005` to `008`, although those four rows do not name a permission code | `F11-API-001` to `004` name `PERM-19`, and all eight operations are the same reporting surface read by the same person. Granting the records while leaving the reports behind a different code would invent a second reporting role nobody asked for. `F11-API-008` carries the `G` flag, so the independent-approver question stays open: this slice records an expense an admin entered with a receipt; it approves nothing. |
| The two record types are the only things this slice writes | No ledger entry, no payment, no settlement, no stock movement. A cost is what the shop spent, recorded as an observation; the reconciliation of those observations against money that actually left an account belongs to the settlement and receipt slices (`F08-API-009` onward), which are not built. |

## 4. Refusals

| Code | Status | When |
|---|---|---|
| `INVALID_STATE_TRANSITION` | 409 | a second cost of the same type for one shipment, or a second expense of the same type on one day, by the deterministic key |
| `VALIDATION_ERROR` | 422 | a known amount with no receipt, a receipt that is not `expense_evidence` or was staged by another admin, an unlisted classification, an amount that is not a two-decimal string, a future `incurred_on`, an unknown body field, an unlisted `sort_by` or filter value |
| `RESOURCE_NOT_FOUND` | 404 | a shipment or an order that does not exist, which is the same answer an out-of-scope id gives everywhere |
| — (framework `400`) | 400 | an unknown query parameter on either list, refused by the shared read boundary rather than ignored |

## 5. Tests

`F11CostExpenseMySqlTest`: a shipment cost recorded with a known amount and read back, a cost recorded with a null
amount and read back as a null rather than a zero, a known amount without a receipt refused, the same cost type recorded
twice refused with the first row untouched, an expense recorded, classified and read back through the date and
classification filters, and an expense whose receipt belongs to another admin refused. The grant migration has its own
test on both paths: the existing owner gains `PERM-19` and loses only that on `down()`, and a freshly provisioned owner
carries it from `bootstrap()`.
