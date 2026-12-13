# Sale depletion — design, for review before code

**Status:** proposed. No code, no route and no migration is authorized by this document.

## The gap, in one sentence

The shop cannot sell a batch-tracked SKU at all, and nothing reserves stock, so `stock_balances.reserved_qty` is
always zero and the in-stock filter tells the truth only because nobody has ever taken anything off a shelf.

The three facts that establish it, all on main:

- `backend/app/Checkout/CheckoutService.php:199` refuses a batch-tracked SKU outright: `self::refuse(422,
  'STOCK_TRACKING_UNSUPPORTED')`. Every seeded product is `tracking_mode = 'untracked'`, which is why the preview
  shop works and why the gap has stayed invisible.
- `backend/app/Orders/CustomerOrderService.php:83` and `backend/app/Orders/AdminOrderService.php:105` both write
  `'stock_released' => false` into their audit rows with the comment that no order holds stock yet.
- `backend/app/Catalog/PublicCatalogProjection.php:279` already subtracts `reserved_qty` from `released_qty` in the
  in-stock filter, so the read side is built for reservations that no writer creates.

S01 already defines the missing table (`reservations`, under F03, with `status IN ('held','committed','consumed',
'released','exception')`, `expires_at`, `released_at`, `committed_at`, `operation_key`), and
`stock_balances.reserved_qty` exists with `CHECK (reserved_qty <= released_qty)`. No migration creates
`reservations`. So this is a build against an approved physical design, not a new one.

## The rules already decided, which this design must obey

- **DR-GAP14-COD-001:** "Successful COD Checkout confirms once, reserves stock, locks price and starts 30-minute
  self-cancellation. No second confirmation or 24-hour expiry for its absence. Electronic 15-minute hold unchanged."
- **DR-PAY-COD-001** inherits that and leaves the collector and the refusal-at-the-door outcome to DEP-007 and
  DR-PAY-COD-002.
- **S02 `F03-API-008`:** "verify quote/cart under lock; stock+order+snapshot+cart atomic".
- **S02 `F03-API-002` and `F03-API-007`:** the cart and the checkout preview take "no reserve" and "no reservation".
  A cart is not a hold. Only placement is.
- **S02 `F02-API-002`:** the listing says a SKU is in stock by the same predicate a buyer is refused by, so the
  filter and the placement must agree after reservations exist.

## 1. Reservation happens at placement, in the transaction that already exists

`CheckoutService` already runs placement in one `DB::transaction` that writes the order, the address, the lines and
the cart state. The reservation joins that transaction: for every line whose SKU is `tracking_mode = 'batch'`, one
`reservations` row per chosen lot with `status = 'held'`, `quantity` taken from the line, `expires_at` from the
order's own window, and `operation_key = 'order:'.order_id.':line:'.line_key.':lot:'.lot_id` so a replay cannot
double-reserve.

`stock_balances.reserved_qty` moves by the same quantity in the same transaction, and a `stock_movements` row records
it with `movement_type = 'reservation_held'`, `source_type = 'order'`, `source_id = order_id`. The movement's deltas
are all zero for a reservation, which the existing `C(released_delta<>0 OR quarantine_delta<>0 OR blocked_delta<>0)`
CHECK refuses: so the reservation is recorded as a movement **only if that CHECK is relaxed for reservation types**,
otherwise the reservation is carried by the `reservations` row alone and `stock_movements` stays a record of physical
bucket changes. **I recommend the second**: a hold is not a physical movement, and the ledger should not have to
pretend it is.

The `STOCK_TRACKING_UNSUPPORTED` refusal goes away. That is a refusal turning into a success, so it is named here and
in the PR body: it existed because there was no way to reserve, and it would otherwise silently keep batch-tracked
products unsellable long after the reason was gone.

## 2. Which lot is taken

First-expired-first-out, over the lots the in-stock filter already counts: `lots.blocked = 0`, and
`lots.expiry_date IS NULL OR lots.expiry_date >= today`. On top of that, a lot is eligible only while it keeps the
SKU's own shelf-life rule: a batch SKU with `min_remaining_days` refuses a lot whose remaining days are below it, and
`near_expiry_days` marks the lot as near expiry for the pick screen rather than excluding it.

If the eligible quantity across those lots is less than the line's quantity, placement is refused with `409
STOCK_INSUFFICIENT` naming the SKU code, and nothing is reserved: a partial reservation would ship half an order
against a quote that promised all of it. That matches "quote only complete".

## 3. Release: the three paths that already exist, and one that does not

- **Buyer cancel** (`F04-API-004`, already merged): releases the order's held reservations inside its transaction,
  sets `released_at`, returns `reserved_qty`, and turns the audit flag `stock_released` true. The comment in
  `CustomerOrderService` says the release "joins this transaction when reservation and depletion land" — this is that.
- **Admin cancel** (`F04-API-012`): the same release, under the same lock, for the same reason.
- **Expiry** (new, and the only genuinely new mechanism): the COD window is already written on the order as
  `self_cancel_until` (30 minutes), and an online order holds 15 minutes. A scheduled command
  `orders:release-expired-holds` runs every minute, takes reservations whose `expires_at` has passed while still
  `held`, releases them, and moves an unpaid order to `cancelled` with `reason = 'hold_expired'` and an audit row.
  It is a console command, not an operation: nobody calls it, and it must not become an admin button that quietly
  frees stock under a screen.
- **Refused at the door** (DR-PAY-COD-002, DEP-007): the reservation is already `consumed` by then, so the outcome is
  a return to stock, not a release. That path stays out of scope until DEP-007 answers, and this document does not
  pretend to decide it.

## 4. Consumption is a physical act, so it belongs where stock leaves

Two candidates, and they are different facts:

- **Consume when the order is handed to the carrier.** The shelf is empty at that moment, which is what the balance
  is for.
- **Consume when the cash is collected** (`F04-API-022`). That is a payment fact, and a refused delivery would then
  need a compensating return that a handed-over order does not.

I propose consuming at `handed_to_carrier`, with the pick/pack path (F05) as the future home of the same effect, and
`F04-API-022` staying a payment-only transition as its own row already says. The reservation carries the intent until
then, so a long delivery window does not silently free stock that is already packed.

## 5. Concurrency, idempotency and arithmetic

- Rows are locked in ascending `lot_id` order before any write, so two placements cannot deadlock against each other
  while holding half a pick.
- `stock_balances.version` increments on every change, and a mismatch aborts the transaction rather than retrying
  inside it.
- `reservations.operation_key` is unique: a replayed placement reserves once.
- `CHECK (reserved_qty <= released_qty)` stays the last line of defence, and the code refuses before it fires so the
  buyer gets a named code rather than a 500.
- Release is idempotent by status: a reservation already `released` is not released again, and the audit says so.

## 6. What this changes for a buyer

- A batch-tracked SKU can be bought, which is the point.
- The listing subtracts what is held, so a SKU whose stock is fully reserved disappears from the shop instead of
  being refused at checkout. The filter and the placement stay one predicate.
- A cart still holds nothing. The 15-minute and 30-minute windows start at placement, as DR-GAP14-COD-001 says.

## The two PRs

1. **Reservations and release.** Create `reservations`; reserve at placement; remove `STOCK_TRACKING_UNSUPPORTED`;
   release in buyer cancel and admin cancel; `stock_released` becomes true in both audits; `STOCK_INSUFFICIENT`.
2. **Consumption and expiry.** Consume at `handed_to_carrier`; the `orders:release-expired-holds` command and its
   schedule; expiry-aware lot choice (`min_remaining_days`, `near_expiry_days`); the seed gains one batch-tracked
   product so the case is visible in the preview shop.

## Tests

- Placement reserves exactly the line quantities, against the earliest-expiring eligible lots, and the balance row's
  `reserved_qty` moves with it.
- A second placement that would exceed what is left is refused with `STOCK_INSUFFICIENT` and reserves nothing.
- A blocked lot and a lot inside the SKU's `min_remaining_days` are never chosen.
- Buyer cancel and admin cancel each release once and only once, and the audit flag turns true.
- A replayed placement (same key) reserves once.
- The expiry command releases a held reservation past its deadline and leaves an unexpired one alone.
- The listing filter and the placement agree: a fully reserved SKU is not in the listing and is refused at placement.
- Consumption at `handed_to_carrier` moves `released_qty` down and `reserved_qty` with it, leaving no ghost hold.

## What this does not decide, and needs a word before code

1. **Consume at handed-over, or at cash collected?** I recommend handed-over, above. If the shop wants the balance to
   follow the money instead, the refusal-at-the-door path needs a compensating return on day one.
2. **Is an untracked SKU still always in stock?** Today it is, and every seeded product is untracked. Once batch
   products are sellable, an untracked product is the one nobody counts, which is fine for consumables but should be
   a stated rule rather than an accident of the seed.
3. **Does the sweep also cancel an unpaid online order at 15 minutes?** DR-GAP14-COD-001 says the electronic hold is
   15 minutes; it does not say what the customer is told when it lapses. My proposal: the order is cancelled with
   `hold_expired`, the cart is left alone, and the customer sees the reason on the order.
4. **A named code for "not enough stock"**: `STOCK_INSUFFICIENT`, with the SKU code and the quantity available in the
   message, because the buyer's next question is how many there are.
