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
- The tables this document designs, built since it was written: `picks`, `pick_pack_lines`, `pick_exceptions`,
  `pick_reversals` and `shipments` from `2026_12_13_000008_create_pick_pack_tables.php`, with the shape below - the
  unique `order_id` on `picks`, the status enums, and the generated effective-allocation key.
- The routes and both controllers: `PickReadController` (`F05-API-001`, `002`) and `PickCommandController`
  (`F05-API-003` to `009`) in `app/Picking/`, wired at `routes/api.php:203-224`, with `PickProjection`,
  `PickCommandService` and twelve tests in `tests/Feature/F05PickMySqlTest.php`. The permission codes below exist and
  the grant migrations name `AdminIdentity::PICKING`.
- The nine approved operation rows `F05-API-001` through `F05-API-009`, which are the contract this slice implements.
- What is still missing is the console: no admin-web screen reads or drives any of it. That is the slice this document
  is now the contract for, and `F05_SLICE_01_PREREQUISITE_DELTAS_PROPOSED.md` records the two deltas the first screen
  needs.

The operation rows name their permission `PERM-13`, and that permission has no code in this codebase yet. The codes
this slice adds are `PERM-F05-PICK-READ` and `PERM-F05-PICK-WRITE`, named the way every other feature's permissions are
named, and `PERM-13` denotes them: one permission with one code, not two identifiers for the same thing. They are
provisioned by a grant migration that applies `AdminIdentity::PICKING`, the same constant `bootstrap()` merges for a
fresh install, so the install path and the upgrade path cannot drift.

## The state machine, and the one place the contract and the schema disagree

The pick has `picking`, `packed`, `validated`, and `exception` as a side state that pauses it. `exception` is
entered by `F05-API-004` and left by the operation that resolves the pause, which is a reversal (`F05-API-005`) or
a re-allocation (`F05-API-006`) that leaves every line of the pick allocated: the pick returns to `picking` then,
and only then. Without that exit written down, `exception` is a state nothing leaves. The order has
`confirmed`, `picking`, `packed`, `handed_to_carrier`. There is no `validated` order state, so validation is a property
of the pick revision rather than a shop-level state: the order moves to `packed` at `F05-API-007` and stays there
through `F05-API-008`, and `F05-API-009` requires a pick at `validated` before it will hand anything over. Written down
because a reader will look for an order state that does not exist.

### Re-packing after a pause, and what validation re-checks

Two edges of that machine, written down because the implementation found them by walking into them:

- `F05-API-007` accepts an order whose state is already `packed` when its pick has returned to `picking`. A problem
  recorded on a packed pick pauses the pick and leaves the order packed, and the only way out of a pause is a reversal
  or a re-allocation, which returns the pick to `picking`. Refusing the second pack there would make the pause a
  one-way door: never packed again, never validated, never dispatched. Every other order state is still refused.
- `F05-API-008` re-checks what `F05-API-007` checked. A packed pick whose line was given up afterwards is no longer
  complete, and validating it would hand `F05-API-009` a pick whose quantities do not match its holds, which dispatch
  would then refuse with the order already stranded. Validation therefore runs the same completeness check packing
  runs, and refuses with `INVALID_STATE_TRANSITION` when it fails.

  That check comes before the evidence check, which changes a precedence: a packed pick that is no longer complete
  with an unstaged `evidence_id` now answers `409 INVALID_STATE_TRANSITION` where it used to answer
  `422 VALIDATION_ERROR`. Deliberate - the state of the pick is the larger fact, and a 422 would send the caller to
  fix an input when the pick itself is wrong.

## The tables this needs

| Table | Shape | Why |
|---|---|---|
| `picks` | `order_id` unique, `status IN ('picking','exception','packed','validated')`, `revision`, `version`, `packed_at`, `validated_at` | one pick per order, so a second pick cannot allocate the same holds twice |
| `pick_pack_lines` | `pick_id`, `reservation_id`, `lot_id` NULL, `quantity`, `status IN ('allocated','reversed')` | one line per reservation, and the lot is the reservation's own, not a fresh choice. The approved identifier is `pick_pack_line_id`, not `pick_line_id`, so the column and every payload follow it |
| `pick_pack_lines` effective-allocation key | generated `IF(status = 'allocated', reservation_id, NULL)` under a unique index | MySQL has no partial index, so this is how "no duplicate effective allocation" is enforced by the database rather than by a read-then-write |
| `pick_exceptions` | `pick_pack_line_id` or `reservation_id`, `reason`, `evidence_id` NULL, `created_at` | a short, damaged or invalid lot pauses the pick without splitting it or substituting silently |
| `pick_reversals` | `pick_pack_line_id`, `reason`, `evidence_id` NULL, `created_at` | append-only, pre-handover only, and the reservation stays protected until the reversal is resolved |
| `shipments` | `order_id` unique, `carrier_code`, `carrier_reference`, `handover_at`, `evidence_id`, `dispatched_by`, `created_at` | one full validated shipment per order; the row is the record of the physical handover |

Every check constraint that can be expressed in the schema belongs in it: `quantity > 0`, the FK to `reservations`, the
FK to `lots`, and the FK to `orders`. A rule enforced only in PHP is a rule the next writer can skip.

## One enum value nothing writes

`reservations.status` includes `committed` and no code writes it. This slice does not invent a writer for it either: a
hold is `held` until it is `consumed` at handover or `released` by the sweep or a cancel. If payment verification ever
needs a state between the two, it belongs there, next to the code that verifies a payment, not in the dispatch path
where a third state would have to be re-checked on every move.

## First-expired-first-out is decided at placement, not at pick

`reservations` already names the lot, chosen by `StockReservationService::eligibleBalances()` in expiry order. So
`F05-API-003` takes a `reservation_id` and a quantity and validates that the quantity is within what that reservation
still has unallocated. A pick therefore cannot choose a different lot than the hold chose, which is what makes the
expiry rule hold end to end rather than only at the moment of sale.

A pick that genuinely needs another lot is `F05-API-006`, the allocation endpoint. Its answer is `Pick` — 200, not the 201 the index row carried: it appends to an existing pick and creates nothing a caller could address by a new Location, and the approved row's "201 (existing 200 if specified)" is resolved to the existing case. Its approved body is
`{items:{reservation_id,quantity}[]}` and it carries no field naming the line a replacement replaces, so what it does
has to be stated rather than assumed: it appends allocations against reservations the order already holds, and when a
line already has an effective allocation for that reservation the earlier line becomes `reversed` with the reason
recorded, which preserves the history the row asks for and keeps one effective allocation per reservation. It refuses a
quantity above what the reservation still has with `ALLOCATION_EXCEEDED`.

A genuine re-allocation onto a *different* lot needs a reservation on that lot, and the only writer of reservations
today is placement. So this endpoint re-allocates among the reservations the order already holds and does not create
new ones. If the shop needs to move a line to a lot the order never reserved, that is a controlled delta to the
operation row, not a quiet second meaning for this body.

## Consumption at handover, `F05-API-009`

One transaction, in this lock order, because the order of the locks is what keeps two dispatch paths and the placement
path from deadlocking:

1. Lock the order row. It is the serialization point the payment-proof upload and the hold sweep already use.
2. Re-check under that lock: the order is in the state dispatch requires, the pick is `validated`, the quantities are
   the whole order's, and the handover evidence was staged by this actor in this session.
3. Lock the order's `reservations` by `id` ascending. Every one must be `held`, and that is the whole test: dispatch
   does not read `expires_at`. `ExpiredHoldRelease` is the only thing that decides a lapse, and it releases only when
   the window has passed *and* nothing is paid *and* nothing claims to be *and* nothing is pending. A dispatch that
   applied "past `expires_at`" itself would refuse the ordinary case, an online order paid at minute three and handed
   over at minute twenty. If the sweep did release the row, the row says `released` and dispatch refuses with
   `HOLD_EXPIRED`, which is the code S02 already carries for it.
4. Lock the balance rows in exactly the order `eligibleBalances()` takes them: `CASE WHEN lots.expiry_date IS NULL THEN 1
   ELSE 0 END`, then `lots.expiry_date`, then `stock_balances.lot_id`, then `stock_balances.id`. The `CASE` is not
   decoration: without it a lot with no expiry date sorts first instead of last, so a dispatch and a placement would
   take the same two lots in opposite orders, which is the deadlock this paragraph exists to prevent.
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

## The handover evidence needs a document type, on two tables

`F05-API-009` takes an `evidence_id`, and a document type is only accepted where a CHECK names it. There are two such
CHECKs and both have to learn `dispatch_handover`: `procurement_evidence_staging` under `procurement_staging_type_check`,
and `document_evidence` under `document_evidence_type_check`. `2026_12_10_000001` alters both with the same value list
for exactly this reason, and a value added only to staging stages fine and then fails when the document row is written.

The shape those precedents use, and the shape this slice follows, is read, assert, then write:

1. Read the live clause out of `information_schema.CHECK_CONSTRAINTS`.
2. Assert the types this feature depends on are there and the new value is not, in the precedents' own form:
   `abort_unless(str_contains($clause, '<a type an earlier feature needs>') && ! str_contains($clause, 'dispatch_handover'), 409)`.
   That assertion is what makes the migration safe: without it, a clause that had already lost a value would be
   rewritten without it and nothing would say so.
3. Drop the constraint and add it back with the full list, by hand, as `2026_12_09_000002` and `2026_12_10_000001` do.

The precedents do not append blindly, and neither does this one: the hand-written list is the record of what the column
accepts, and the assertion in the middle is what keeps it complete.

## Refusals

This slice introduces no new code. S02 already carries the ones it needs, and a second name for the same refusal is
how two screens end up telling the owner different things about one state:

| Code | Status | When |
|---|---|---|
| `HOLD_EXPIRED` | 409 | a reservation the order needs is `released` rather than `held`, which means the sweep already gave the stock back |
| `ALLOCATION_EXCEEDED` | 409 | a pick line whose quantity is above what its reservation still has, or whose lot is not the reservation's |
| `INVALID_STATE_TRANSITION` | 409 | a second pick for an order that has one, a pick that is not `validated` when dispatch needs it, a handover that is not the whole order, a packed or validated move from a state that does not allow it, a pack of an order that is neither `picking` nor `packed`, and a validation of a packed pick that is no longer complete |
| `VALIDATION_ERROR` | 422 | a missing or unstaged `evidence_id`, and a body that does not parse |

`412` for an ETag conflict and `404` for anything out of scope stay as they are everywhere else in the repo.

## Tests, and the input that makes each one fail

- **Two dispatches of one order, in parallel.** One 200, one 409, and `released_qty` drops exactly once. A sequential
  test passes against an implementation with no lock at all, so this one has to run the two requests against the same
  database at the same time.
- **Dispatch of an ordinary paid order past the hold window.** An online order paid at minute three and dispatched at
  minute twenty must succeed. This is the test that fails if dispatch reads `expires_at` itself, which is the mistake
  the rule above exists to prevent.
- **Dispatch of an order whose holds the sweep released.** Refused with `HOLD_EXPIRED`, and the stock stays where the
  sweep put it.
- **Dispatch while the sweep runs.** Neither double-releases nor double-consumes; the reservation ends in exactly one
  of `released` or `consumed`.
- **Partial handover.** Refused, and nothing changes.
- **A pick line for another order's reservation.** 404, and no line is written.
- **A pick quantity above the reservation.** Refused, and the balance is untouched.
- **Dispatch without evidence.** Refused before any write.

## The delta against S01 that the demo order needs

`orders` is an approved table, and `F04-API-010 GET /admin/orders` is an approved operation whose response is
`L(AdminOrder)`. Adding `orders.seed_batch` is therefore a controlled delta on both, not a private detail of the seed,
and it is declared here the way this repo declares one: a named change, the reason, and the acceptance it needs of its
own.

| Change | Shape | Why |
|---|---|---|
| `orders.seed_batch` | `VARCHAR(60) NULL`, following `skus.seed_batch` | a seeded order has to be distinguishable from a real sale. `orders` has no column for it and the row is otherwise indistinguishable: same states, same totals, same customer shape |
| `F04-API-010 GET /admin/orders` response | each `AdminOrder` gains the marker, null for a real order | the owner's orders list is where a demo order would otherwise read as a sale. A marker the list does not show is a column nobody reads |
| `F04-API-011 GET /admin/orders/{id}` response | the same marker | the detail screen shows the same row as the list, and a marker that appears in one and not the other is worse than neither |
| `reservations.consumed_at` | `DATETIME(6) NULL`, beside `committed_at` and `released_at` | `reservations.status` has carried `consumed` since the table was created and the table has nowhere to record when it happened, so a consumed hold would lose its moment. `F05-API-009` is the only writer, and it sets the column in the same transaction that moves the status. Acceptance: the column is nullable, so every existing row stays valid; `down()` refuses to drop it while any row holds a value, because the moment of a consumption is not reconstructable from anything else |

Like the nullable-lot columns in `F06_SALE_DEPLETION_PROPOSED.md`, this is a declared schema and contract delta and
needs its own acceptance before the code that writes it lands.

## Seed

The preview needs an order that can be picked, or the pick screens have nothing to show: one confirmed order with its
holds and a pickable reservation, on SKUs the demo catalogue already has. It carries `orders.seed_batch` and the admin
order list shows the marker beside it, because a seeded order with nothing marking it reads as a real sale in the
owner's list. The pull request that adds it says what the seed now shows.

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
