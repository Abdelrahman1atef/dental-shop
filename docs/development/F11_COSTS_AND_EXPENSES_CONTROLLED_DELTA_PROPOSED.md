# Controlled delta — delivery costs and operating expenses (implements F11-API-005, 006, 007 and 008)

**Status:** proposed, implemented.
**Authority:** `F11-API-005`, `006`, `007` and `008` are the rows this slice implements
(`docs/02_API_Design_and_Rules_APPROVED.md` lines 539 to 542), with `FR-ANL-002` and `FR-ANL-003` as their requirements and
`DG-05` as the measurement rule that governs what a cost figure may be used for. `F11-API-001` to `004` — the pilot,
contribution, delivery and margin reports — are **not** built here; section 2 gives the input each one is missing.

**Ownership note:** the four operation rows belong to the F11 contract. This document records every difference between what
those rows assume, what the S01 table shape proposes, and what this slice stores, with the reason for each.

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
  the figure rests on, who recorded it and an `operation_key` naming the request that wrote it.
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

## 3. Departures from the S01 table shape

`docs/01_Database_Design_and_Rules_PROPOSED.md` (lines 1443 to 1477) proposes both tables. Every difference:

| Table | S01 | Stored | Why |
|---|---|---|---|
| `shipment_costs` | `delivery_attempt_id` column | absent | `F05-API-013` is not built, so there is no delivery-attempts table to reference. A nullable column pointing at a table nobody has built is a column somebody fills with a number that means nothing, and it would pass every check while carrying no reference. The column arrives with the table. |
| `shipment_costs` | `currency CHAR(3) NOT NULL DEFAULT 'EGP'` with `CHECK value = 'EGP'` | absent | The shop is Egypt-only and prices in one currency, which `skus.currency` and `orders.currency` already fix. A column that always holds the same value is a column that will one day silently hold another, and the CHECK would then be the only thing keeping the promise. |
| `shipment_costs` | no actor column | `recorded_by` added, `NOT NULL`, FK to `admin_users` | A figure with no author cannot be audited, and the same-admin receipt rule has nothing to compare against. `operating_expenses` gets the same column for the same reason. |
| `shipment_costs` | `I(shipment_id, cost_type)` | `U(shipment_id, cost_type)` | The two columns are not only a lookup, they are the identity of the fact: one courier fee per handover. Uniqueness belongs in the index rather than in a key built from text an admin typed. The index compares under the column's collation, so `Courier_Fee` and `courier_fee` are one cost. |
| `shipment_costs` | no second index | `I(shipment_id, id)` added | The list filters by shipment and orders by id; the unique index above leads on the same column but not in that order. |
| `shipment_costs` | no CHECKs beyond the FKs | `CHECK (amount IS NULL OR amount >= 0)`, `CHECK (amount IS NULL OR evidence_id IS NOT NULL)` | The first is the obvious one. The second is the rule the operation row states — "actual evidence required if amount known" — written where it cannot be bypassed by a code path that forgets the body check. |
| `operating_expenses` | `currency CHAR(3) NOT NULL DEFAULT 'EGP'` | absent | Same reason as the cost table. |
| `operating_expenses` | no actor column | `recorded_by` added | Same reason as the cost table. |
| `operating_expenses` | `classification VARCHAR(40)` | `VARCHAR(20)` | The longest declared value is `unclassified`; the CHECK is the authority on what the column may hold, and the width is not. |
| `operating_expenses` | `U(operation_key)` and `C(amount>0)` only | `U(expense_type, incurred_on)` and `I(incurred_on, id)` added | One expense of a type per day is the identity of the fact, so it is an index and not a convention; the second index serves the date-window list. `C(amount>0)` is unchanged. |

## 4. Every other difference from the shape the contract assumes

| Difference | Why |
|---|---|
| `amount` on a shipment cost may be `NULL`, and the null is a fact | `F11-API-006` says "unknown null", and it means it: "we do not know what this delivery cost" is not zero. The projection returns the null as a null so a report can say *incomplete* rather than count a zero. |
| The receipt is checked whenever one is named, not only when the amount is known | An unknown amount does not make another admin's document attachable, and an id that does not exist has to answer `422` from the body check rather than reach the foreign key as a server error. A known amount with no receipt is refused on the same path. |
| Neither record has a version column, and neither response carries an ETag | Both are append-only: a correction is another row that names what it corrects, never an edit of a figure somebody already reported. A version tag that can never change invites conditional requests against nothing, so `F11-API-006` and `008` say "immutable, no version tag" in their rows instead of shipping one. |
| `currency` is not stored; the projection returns `EGP` | Section 3 gives the reason; the operation rows still need the field, so it is projected rather than omitted. |
| The receipt type is named `expense_evidence`, and the write requires it to be that type and to have been staged by the same admin | The contract says `evidence_id:evidence`. A type is what makes that mean a receipt rather than any document in the system, the same way `dispatch_handover` and `cod_collection_receipt` name theirs. |
| Two keys with two jobs: `operation_key` names the request that wrote the row, and a unique index on the fact's own columns refuses a duplicate | `operation_key` carries ids and the request's idempotency key only — `F11-006:<idempotency key>:<shipment>` and `F11-008:<idempotency key>:<incurred_on>` — because the column is ascii and a cost type written in Arabic would fail the insert instead of recording the cost. The "no double counting" rule lives in `U(shipment_id, cost_type)` and `U(expense_type, incurred_on)`, which compare under the column's collation. A duplicate answers `409` from a read for the ordinary case and from the unique index, mapped `1062` to `409`, when two requests pass that read together. |
| A cost type and an expense type are compared case-insensitively | "Courier Fee" and "courier fee" are one cost, and "Rent" and "rent" are one expense: the unique indexes compare under the column's collation, and the writes store what the admin typed rather than rewriting it. |
| Consequence of that uniqueness, stated plainly | **One cost of a type per shipment, and one expense of a type per day.** A genuine second cost of the same type on the same shipment needs a distinguishing record, which is a delta with its own migration, not a column that makes the key ambiguous. |
| Both lists accept `sort_direction`, `page` and `per_page`, and the expense list filters `incurred_on` by `from`/`to` | The rows name only `sort_by`, and every other admin list in this codebase carries the same envelope. A list that paginates differently from its neighbours is a client bug waiting to be written. An unlisted `sort_by` value is refused, not ignored. |
| An expense's `incurred_on` may not be later than today | The rows do not say it. A cost the shop has not incurred yet is a budget, and a budget in the expense record would be counted as money already spent. Today is allowed; tomorrow is the first date that is not. |
| `PERM-19` is granted for `005` to `008`, although those four rows do not name a permission code | `F11-API-001` to `004` name `PERM-19`, and all eight operations are the same reporting surface read by the same person. Granting the records while leaving the reports behind a different code would invent a second reporting role nobody asked for. |
| `F11-API-008`'s "no duplicate shipment or landed cost" clause is a judgement this slice does not implement as a cross-table check | The clause asks that an expense not restate a landed cost. The two records are different facts: a landed cost is attributed to a shipment by the receipt that created it (`F06-API-006` writes it, and that table is the one place it can exist), while an operating expense is a cost with no shipment. A check would have to guess that a `rent` expense is or is not a landed cost from text an admin typed, and a guess that refuses a real expense is worse than the duplicate it prevents. What this slice does enforce is that the same expense cannot be recorded twice in its own table, by `U(expense_type, incurred_on)`. If the owner wants a hard cross-table rule, it needs a field to decide on — a linked shipment or a cost category that maps to one — and that is a delta, not a lookup. |
| The two record types are the only things this slice writes | No ledger entry, no payment, no settlement, no stock movement. A cost is what the shop spent, recorded as an observation; reconciling those observations against money that actually left an account belongs to the settlement and receipt slices (`F08-API-009` onward), which are not built. `F11-API-008` also carries the `G` flag, so the independent-approver question stays open: this slice records an expense an admin entered with a receipt; it approves nothing. |

## 5. Refusals

| Code | Status | When |
|---|---|---|
| `INVALID_STATE_TRANSITION` | 409 | a second cost of the same type for one shipment, or a second expense of the same type on one day, whether it is caught by the read or by the unique index when two requests race |
| `VALIDATION_ERROR` | 422 | a known amount with no receipt; a receipt that is not `expense_evidence`, was staged by another admin, does not exist, or is not an id at all; a missing receipt on an expense; an unlisted classification; an amount that is not a two-decimal string; an `incurred_on` later than today; an unknown body field; an unlisted `sort_by` or filter value |
| `RESOURCE_NOT_FOUND` | 404 | a shipment or an order that does not exist, which is the same answer an out-of-scope id gives everywhere |
| — (framework `400`) | 400 | an unknown query parameter on either list, refused by the shared read boundary rather than ignored |

## 6. Tests

`F11CostExpenseMySqlTest`: a shipment cost recorded with a known amount and read back; a cost recorded with a null
amount and read back as a null rather than a zero; a known amount without a receipt refused; the same cost type recorded
twice refused with the first row untouched; a null-amount cost carrying another admin's receipt refused, and one naming
an id that does not exist refused with `422` rather than a server error; an expense recorded, classified and read back
through the date and classification filters; an expense whose receipt belongs to another admin refused; an expense with
no receipt, or a receipt that is not an id, refused as a bad request rather than a missing one; an expense dated tomorrow
refused; and the same expense type typed in another case on the same day refused, with one row left in the table.

`F11ReportingGrantMySqlTest`: the grant migration on both paths — a freshly provisioned owner holds every reporting
code, and an owner that predates them gains them from the migration, which audits once, is a no-op on a second run, and
whose `down()` removes only what it added.
