# Pick, pack and dispatch — the slice that takes stock off the shelf for a sale

**Status:** proposed. No code, no route and no migration is authorized by this document alone. It scopes the work; each
pull request still has to name what it changes and why.

## Why this is the next piece

A placed order now holds its stock: placement writes a `reservations` row per line and lot, `status = 'held'`, with the
fifteen-minute window for an online order and no window for cash, and the sweep releases a hold that lapses unpaid.
Nothing consumes a hold, so a sale never takes a unit off the shelf. A paid order that has been handed to a carrier
still reports its units as released stock, and its holds sit in `held` until they lapse. `F05-API-009` is the approved
consumer, and its row says so in the words "consume reserved/physical atomically".

## What exists on main

- `reservations`, from `2026_12_13_000006_create_reservation_tables.php`: `status IN ('held','committed','consumed',
  'released','exception')`, `expires_at`, `operation_key` unique, and indexes on `(status,expires_at,id)`,
  `(sku_id,status)`, `(order_id,status)`, `(order_line_id,status)`.
- `StockReservationService::reserve()` and `release()`. There is no consume.
- `orders.order_state` already carries `picking`, `packed` and `handed_to_carrier`; `delivery_state` carries
  `not_dispatched` and `handed_over`.
- No `picks`, `pick_lines` or `shipments` table, no `/admin/picks` route, and no `Pick` or `Shipment` projection.
- The nine approved operation rows `F05-API-001` through `F05-API-009`, which are the contract this slice implements.

## The state machine, and the one place the contract and the schema disagree

The pick has `picking`, `packed`, `validated`, and `exception` as a side state that pauses it. The order has
`confirmed`, `picking`, `packed`, `handed_to_carrier`. There is no `validated` order state, so validation is a property
of the pick revision rather than a shop-level state: the order moves to `packed` at `F05-API-007` and stays there
through `F05-API-008`, and `F05-API-009` requires a pick at `validated` before it will hand anything over. Written down
because a reader will look for an order state that does not exist.

## The tables this needs

| Table | Shape | Why |
|---|---|---|
| `picks` | `order_id` unique, `status IN ('picking','exception','packed','validated')`, `revision`, `version`, `packed_at`, `validated_at` | one pick per order, so a second pick cannot allocate the same holds twice |
| `pick_lines` | `pick_id`, `reservation_id`, `lot_id` NULL, `quantity`, `status IN ('allocated','reversed')` | one line per reservation, and the lot is the reservation's own, not a fresh choice |
| `pick_lines` effective-allocation key | generated `IF(status = 'allocated', reservation_id, NULL)` under a unique index | MySQL has no partial index, so this is how "no duplicate effective allocation" is enforced by the database rather than by a read-then-write |
| `pick_exceptions` | `pick_line_id` or `reservation_id`, `reason`, `evidence_id` NULL, `created_at` | a short, damaged or invalid lot pauses the pick without splitting it or substituting silently |
| `pick_reversals` | `pick_line_id`, `reason`, `evidence_id` NULL, `created_at` | append-only, pre-handover only, and the reservation stays protected until the reversal is resolved |
| `shipments` | `order_id` unique, `carrier_code`, `carrier_reference`, `handover_at`, `evidence_id`, `dispatched_by`, `created_at` | one full validated shipment per order; the row is the record of the physical handover |

Every check constraint that can be expressed in the schema belongs in it: `quantity > 0`, the FK to `reservations`, the
FK to `lots`, and the FK to `orders`. A rule enforced only in PHP is a rule the next writer can skip.

## First-expired-first-out is decided at placement, not at pick

`reservations` already names the lot, chosen by `StockReservationService::eligibleBalances()` in expiry order. So
`F05-API-003` takes a `reservation_id` and a quantity and validates that the quantity is within what that reservation
still has unallocated. A pick therefore cannot choose a different lot than the hold chose, which is what makes the
expiry rule hold end to end rather than only at the moment of sale.

A pick that genuinely needs another lot is `F05-API-006`, the allocation endpoint: a replacement against a currently
reserved eligible lot, preserving the history of the line it replaces, and refusing a second effective allocation for
the same reservation.

## Consumption at handover, `F05-API-009`

One transaction, in this lock order, because the order of the locks is what keeps two dispatch paths and the placement
path from deadlocking:

1. Lock the order row. It is the serialization point the payment-proof upload and the hold sweep already use.
2. Re-check under that lock: the order is in the state dispatch requires, the pick is `validated`, the quantities are
   the whole order's, and the handover evidence was staged by this actor in this session.
3. Lock the order's `reservations` by `id` ascending. Every one must be `held` and not past `expires_at`. A lapsed hold
   is refused rather than consumed: the sweep owns releasing it, and a dispatch that consumed it would take stock for
   an order that had already lost its claim.
4. Lock the balance rows in the order `eligibleBalances()` takes them, expiry date first, then `lot_id`, then `id`, so
   placement and dispatch cannot deadlock against each other by taking the same two lots from opposite ends.
5. Per reservation: `released_qty -= quantity`, `reserved_qty -= quantity`, `version += 1`; the reservation becomes
   `consumed` with `consumed_at` set.
6. One `stock_movements` row per line: `movement_type = 'dispatch_handover'`, `released_delta = -quantity`,
   `source_type = 'shipment'`, `source_id` the shipment, `operation_key` per line, and `lot_id` the reservation's lot or
   NULL for an untracked SKU. The ledger is a record of what actually left a shelf, which is what this movement is.
7. The order becomes `handed_to_carrier` / `handed_over`; the shipment row carries the carrier fields and the evidence;
   an audit event is written.

Nothing outside the transaction. There is no carrier integration yet, and putting a network call inside the dispatch
transaction would hold row locks for the length of somebody else's HTTP request. `DEP-008`'s "booking outside the
transaction, unknown booking is not a duplicate" is satisfied by there being no booking in this slice; when there is
one, it wraps this transaction rather than joining it.

## Refusals

Reuse the codes that exist. The new ones this slice introduces, each with the state it guards:

| Code | Status | When |
|---|---|---|
| `PICK_ALREADY_EXISTS` | 409 | a second pick for an order that has one |
| `PICK_NOT_VALIDATED` | 409 | dispatch before `F05-API-008` |
| `HOLD_LAPSED` | 409 | dispatch finds a reservation past its window |
| `PARTIAL_HANDOVER` | 409 | dispatch whose lines are not the whole order |
| `ALLOCATION_MISMATCH` | 409 | a pick line whose lot is not the reservation's, or whose quantity exceeds it |
| `HANDOVER_EVIDENCE_REQUIRED` | 422 | dispatch without a staged handover document |

`412` for an ETag conflict, `404` for anything out of scope, and `409` for a state that does not allow the move stay as
they are everywhere else in the repo.

## Tests, and the input that makes each one fail

- **Two dispatches of one order, in parallel.** One 200, one 409, and `released_qty` drops exactly once. A sequential
  test passes against an implementation with no lock at all, so this one has to run the two requests against the same
  database at the same time.
- **Dispatch of a lapsed hold.** Refused with `HOLD_LAPSED`, and the sweep still releases that hold exactly once.
- **Dispatch while the sweep runs.** Neither double-releases nor double-consumes; the reservation ends in exactly one
  of `released` or `consumed`.
- **Partial handover.** Refused, and nothing changes.
- **A pick line for another order's reservation.** 404, and no line is written.
- **A pick quantity above the reservation.** Refused, and the balance is untouched.
- **Dispatch without evidence.** Refused before any write.

## Seed

The preview needs an order that can be picked, or the pick screens have nothing to show: one confirmed order with its
holds and a pickable reservation, on SKUs the demo catalogue already has. The pull request that adds it says what the
seed now shows.

## Sequencing

Three pull requests, in this order, each with its own tests:

1. The tables, plus `F05-API-001`, `002` and `003`: read a pick, read one, create one.
2. `F05-API-004`, `005` and `006`: exceptions, reversals and re-allocations.
3. `F05-API-007`, `008` and `009`: pack, validate, dispatch with the consumption above.

The slice is not done when a pick can be created. It is done when a dispatch takes the units off the shelf, and the
concurrency test above is the evidence that it does so once.

## What this does not cover

Returns and return-to-sender, carrier integration and booking, delivery tracking after handover, and `F05-API-010` and
beyond. They stay out until this slice has shipped and the shop has a real handover to point at.
