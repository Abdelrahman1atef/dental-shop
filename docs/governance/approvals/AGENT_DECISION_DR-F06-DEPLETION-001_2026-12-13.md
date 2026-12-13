# Decision — how a placed order holds its stock (DR-F06-DEPLETION-001)

**Date:** 2026-12-13
**Authority:** the owner's standing instruction to settle business and product questions by research and record the
decision with its reason, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=` (2026-12-12). Nothing
here spends money or commits the shop to a third party.
**Decided by:** this agent, under that instruction. Not a sentence of his, and recorded as ours.
**Closes:** the gap that made a batch-tracked SKU unsellable and left `stock_balances.reserved_qty` at zero forever.

## The problem

Placement refused every batch-tracked SKU with `422 STOCK_TRACKING_UNSUPPORTED`, because there was no way to hold
stock for one, and no path in the tree wrote a reservation. The listing's in-stock filter already subtracted
`reserved_qty` from `released_qty`, so the read side was built for holds that no writer created. The whole current
catalogue is untracked, which is why a shop that cannot hold stock still looked alive.

## The decisions

**1. A hold is taken at placement, in the transaction that already writes the order, the lines and the cart.** S02
`F03-API-008` says "stock+order+snapshot+cart atomic", and the cart and preview cells already say a cart and a quote
reserve nothing. So placement is the only moment, and a placement that cannot hold its stock is not a placement.

**2. An untracked SKU is counted without lots.** One aggregate `stock_balances` row per SKU, `lot_id` null, and
reservation and depletion apply to it exactly as to a tracked one, with no lot to pick and no expiry to honour. This
is the case that matters first, because it is the whole current catalogue. It needs a declared schema delta: `lot_id`
nullable plus `sku_id` on `stock_balances` and on `reservations`, since S01 describes both as one row per lot.

**3. The seed bridge, and why it exists.** Nothing writes stock for an untracked SKU today, so without a starting
level every seeded product would be unsellable the moment placement reserved. The seed therefore writes 500 units per
untracked SKU, only when the SKU has no balance row at all, so a level he changes by hand is never reset. **This is a
bridge and not a mechanism**, and the follow-up that makes receiving write the aggregate row removes it.

**4. Consumption is at handover.** The ledger follows the goods, not the money, and here the money arrives by a manual
transfer at an unpredictable moment. The refused-at-door return stays out of scope until DEP-007 answers.

**5. The hold windows are the approved ones.** DR-GAP14-COD-001 (2026-11-22) decides them: the online payment
reservation is fifteen minutes with the payment status verified before release; cash on delivery reserves at order
confirmation with no hold-expiry timer and is released only by a valid cancel, a delivery failure or a return. Its
narrow-interpretation clause forbids inventing a substitute deadline, so an earlier draft of the design that proposed a
24-hour transfer deadline is withdrawn rather than shipped. A transfer has no approved window, and none is created
here; if one is wanted it is his decision, not ours.

**6. Insufficient stock refuses the whole placement, with the approved code.** `INSUFFICIENT_STOCK` is S02 line 33's
name and `CountCommandService` already emits it, so no second name is introduced. A partial hold is worse than a
refusal: it leaves the buyer with an order the shop cannot fill and no way to tell which line caused it.

**7. No per-order cap line.** The reservation is a straight hold of what the line asks for; a cap per order is not in
any approved record and is not invented here.

## Why the untracked row needs a functional unique key

`UNIQUE (sku_id, lot_id)` does not make an untracked SKU's row unique, because MySQL treats NULLs as distinct and two
aggregate rows would then be allowed for one SKU. The delta uses a generated `lot_key` column
(`COALESCE(lot_id, 0)`) under `UNIQUE (sku_id, lot_key)` so the database itself refuses a second aggregate row.

## Added at review, 2026-12-13: what may release a hold

**Decided by:** main, in review of the first depletion PR. Recorded here because it belongs with the hold rules and not
in a later document's footnote.

A hold whose window has passed is not automatically an expired hold. The sweep releases a hold only when all three of
these are true, checked in this order:

1. the window has passed;
2. no payment is recorded against the order and no claim of one exists;
3. no verification is pending.

A transfer claim waiting for the owner's word is not an expired hold. Releasing it would put an item back on sale that
the buyer has already paid for, while nobody has looked at the claim yet, which is the failure the reservation exists to
prevent. Anything pending therefore holds and goes to the owner's queue, and `HOLD_EXPIRED` is emitted only for the case
that actually released: a code that fires on a hold still standing would make the audit say stock came back when it did
not.

## What this does not decide

What a delivery failure or a return does to stock beyond releasing the hold (DEP-007 and DR-PAY-COD-002 own the
refused-at-door outcome), whether a transfer should have a deadline of its own (his call, not ours), and any cap on
the quantity one order may hold.
