# Controlled delta — cash-on-delivery collections (extends F08-API-004, 005 and 006)

**Status:** proposed, implemented.
**Authority:** `F08-API-004`, `005` and `006` are the rows this slice implements, and **DR-GAP14-COD-001** is the decision
behind cash on delivery: one successful checkout confirms a COD order, reserves its stock, locks its price and starts the
30-minute self-cancellation. `DEP-007` keeps the settlement and reconciliation questions, which is why this slice records
the collection and stops there. The InstaPay message (`ingressevent-01M9N39JD1CE5RJDXXB5F93FK0`) is cited in the F03
sequence for the manual-transfer flow; it never mentions cash on delivery, so it is not the authority here.

**Ownership note:** the three operation rows are owned by the F08 contract. This document records every difference
between what those rows assume and what this slice actually stores, with the reason for each.

## What it adds

- `cod_collections`: one row per handover, `UNIQUE shipment_id`, carrying the gross amount, the collection moment, the
  contract remittance due date, the receipt document, who recorded it and a deterministic `operation_key`.
- `POST /admin/cod-collections` (F08-API-006), `GET /admin/cod-collections` (004) and `GET /admin/cod-collections/{id}`
  (005).
- A named document type, `cod_collection_receipt`, added to both document-type CHECKs in the read-assert-write shape, so
  the receipt the collection rests on cannot be a product photo.

## Every difference from the shape the contract assumes

| Difference | Why |
|---|---|
| `gross_collected` is `DECIMAL(14,2)` | It matches `orders.grand_total`. A narrower type would have to be widened the first time an order total and a collection disagreed, and widening a column on a live ledger is a migration nobody wants. |
| The collection has **no version column and no ETag** | It is immutable by design: a correction is a new record or a dispute, not an edit. A version tag that can never change invites conditional requests against nothing, so `F08-API-006` says "immutable, no version tag" in its row instead of shipping one. |
| `status` declares `pending`, `collected`, `disputed` but this slice only writes `collected` | The column would otherwise change shape when the dispute path lands. The value is declared, the writer is not, and a reader can already tell the difference between a collection and a disputed one. |
| `currency` is not stored; the projection returns `EGP` | The shop is Egypt-only and prices in one currency, which `skus.currency` and `orders.currency` already fix at `EGP`. A per-row currency column would be a column that always holds the same value until the day it silently does not. If the shop ever sells in a second currency, that is a delta with its own migration. |
| No fee, net or settlement figure is stored or returned | Those belong to a settlement, which is `F08-API-009` and does not exist yet. A collection records what the courier reported, not what the shop will eventually bank. |
| The receipt type is named `cod_collection_receipt` | The contract says `evidence_id:evidence`. A type is what makes that mean a receipt rather than any document in the system, the same way `dispatch_handover` names the handover proof. |
| The write refuses an order whose `payment_method` is not `cod` | A ledger that can hold both a card payment and cash for one order is an error nobody notices until reconciliation. `orders.payment_method` already carries the answer, so the refusal costs one join. |

## Refusals

| Code | Status | When |
|---|---|---|
| `INVALID_STATE_TRANSITION` | 409 | a second collection for the same shipment, or a shipment whose order is not cash on delivery |
| `VALIDATION_ERROR` | 422 | a receipt that is missing, not a `cod_collection_receipt`, or staged by another admin; a body that does not parse |
| `RESOURCE_NOT_FOUND` | 404 | a shipment that does not exist, which is the same answer an out-of-scope id gives everywhere |

## Tests

`F08CodCollectionMySqlTest`: a collection recorded once and read back, the same key replaying instead of recording
twice, a second collection refused with the original amount untouched, another admin's receipt refused, a non-COD order
refused, and the list's four axes - `shipment_id`, `status`, `sort_by` with an unlisted axis refused, and pagination -
each with the empty answer that proves the filter was applied rather than ignored.
