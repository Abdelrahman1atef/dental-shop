# Decision — order cancellation and refund (DR-F04-CANCEL-001)

**Date:** 2026-12-13
**Authority:** the owner's standing instruction to settle business and product questions by research and
record the decision with its reason, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`
(2026-12-12): "لو محتاجه قرار تجارى او بسنيس ابقا ابحث عنه على النت على احسن طريقه للمعالجه عشان انا لو طولت و
مردتش عليك". Money stays with him: nothing here moves money, and a refund is settled by him out of band.
**Closes:** the cancellation and refund question that `docs/development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md`
section 7 attaches to `F04-API-012` and calls DG-02. Note that `docs/governance/gates.md` words DG-02 as
"Missing products and customer non-response before dispatch", so this decision closes the cancellation
question the delta attached to that gate rather than rewriting the gate row.
**Shape of the payment model it fits:** the buyer pays InstaPay or Vodafone Cash, uploads a screenshot, and
the shop verifies; or pays cash at the door. The rail is recorded on the order, and no provider integration
exists (`DEP-006`).

## What the record can express today

`orders.order_state` is `created, awaiting_payment, confirmed, picking, packed, handed_to_carrier, delivered,
cancelled, return_to_sender, return_in_progress, closed, exception`. `orders.payment_state` is `unpaid,
pending, unknown, paid, failed, review_required` (both CHECK-constrained,
`backend/database/migrations/2026_12_12_000008_create_order_tables.php`).

- A transfer order is placed at `created` with `payment_state = pending`
  (`backend/app/Checkout/CheckoutService.php`). The owner's `F04-API-020` confirmation writes
  `order_state = confirmed` and `confirmed_at`; under the manual model that confirmation is the act of
  verifying the money, because he only confirms once it is in his account.
- A cash-on-delivery order is placed at `created` with `payment_state = unpaid`, and `F04-API-022`
  `markCollected` is the only writer of `payment_state = paid` (`backend/app/Orders/AdminOrderService.php`).

## Rules, and why each one

**1. Cancellation is free and immediate while payment is not verified.**
No money has moved, so there is nothing to reverse and no one to ask. Charging or gating here would punish
the buyer for the shop's own delay. The order must still be at `created` or `confirmed`.

**Amended 2026-12-13, decided by this agent under the owner's standing instruction and recorded with its
reason.** The instruction is the same grant this record already cites,
`wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`: he asked to be
spared the business questions and to have them researched, decided and recorded instead. This amendment is one
of those decisions, not a sentence of his, and it is written here as such so the next reader can tell which
parts of this record are his words and which are ours. The predicate is
"may cancel unless `payment_state` is `paid` or `review_required`", not the narrower "in (`unpaid`,
`pending`)" this rule first said. `failed` and `unknown` are cancellable, because neither is a settled
payment and nothing is in dispute. `review_required` is not cancellable by the buyer at all, for a reason of
its own: that state means someone is looking at a proof that did not add up, and letting the buyer withdraw
the order at that moment destroys the evidence of what they submitted. `paid` stays the owner's decision.

**2. Once payment is verified the buyer cannot cancel; only the owner can, and cancelling records a refund
owed rather than moving money.**
The shop is holding the buyer's money, so the decision to give it back is the owner's alone. The system
records the debt and stops there: settlement is manual and out of band, exactly as the payment arrived, and
he approves it. Automating a reversal would invent a provider integration the pilot does not have.

**3. A cancelled order restores stock in the same transaction as the status change.**
Stated so that a cancel can never leave inventory wrong. **Today no order holds stock:** placement writes no
reservation, `stock_balances.reserved_qty` exists and defaults to 0, and nothing outside
`backend/app/Inventory` writes the balance rows, where only receiving and count adjustments move
`released_qty`. So the cancel path writes no stock and records `stock_released: false` in its audit
metadata, which states what happened instead of implying a release. When reservation and depletion land,
the release joins this transaction and the flag becomes true. Sale depletion is its own slice and is not
built here.

**4. Cancellation is terminal.**
A cancelled order is a final state and is not reopened; a buyer who wants the goods again places a new
order. Reopening would need the stock, the price assent and the payment verification re-established, and
each of those is a fresh act, not a state flip.

## Where a cancel is legal

`created` and `confirmed` only. `picking`, `packed`, `handed_to_carrier` and `delivered` belong to the
refusal and return path (`F04-API-023`), not to cancellation; `cancelled`, `closed`, `exception`,
`return_to_sender` and `return_in_progress` refuse.

| Method | Order state | Payment state | Who may cancel | Effect |
|---|---|---|---|---|
| either | `created` | `unpaid` / `pending` | admin (owner), and the buyer within rule 5 | `cancelled`, no refund recorded, `stock_released: false` |
| transfer | `confirmed` | `paid` | owner only | `cancelled`, refund owed for `grand_total` |
| cash on delivery | `confirmed` | `unpaid` | admin (owner), and the buyer within the window in rule 5 | `cancelled`, no refund recorded |

## The one record fix this needs

A transfer order keeps `payment_state = pending` forever today, including after the money is verified,
because `F04-API-020` never writes `payment_state`. That leaves "verified" with two different keys
(`paid` for cash, `confirmed` for a transfer), which is how a policy quietly forks. So `confirm` writes
`payment_state = paid` for an online order, and `paid` becomes the single predicate for rule 2. The
cash-on-delivery path keeps `unpaid` until `markCollected`, because the money really has not arrived.

## Refund recording

`orders.refund_owed_amount DECIMAL(14,2) NULL` and `orders.refund_state VARCHAR(20) NOT NULL DEFAULT 'none'`
with `refund_state IN ('none','owed','settled')`. Cancelling a verified order sets `refund_state = 'owed'`
and `refund_owed_amount = grand_total`; the owner settles it out of band and marks it `settled`. One debt per
order is the right shape at this scale; a refund ledger is not needed until refunds become partial or
repeated.

## Rule 5 — the buyer's own cancel

`orders.self_cancel_until` is written for cash on delivery at placement and read by both projections, but
nothing enforced it. It bounds the buyer's own cancel, which this decision adds: the buyer may cancel while payment is not
verified and the order has not moved past `confirmed`, and for cash on delivery also only until
`self_cancel_until`, because cash is unverified until collection and the window is what stops a buyer
cancelling after the parcel is packed. For a transfer order the predicate is the unverified payment alone.
This is rule 1 seen from the buyer's side and removes manual work from the owner rather than adding it.

**The window fails closed.** Placement always writes `self_cancel_until` for cash on delivery, so a null one
is not "no window" but a record that is not what placement writes, and reading it as open-ended is how a
missing value becomes a cancel after the parcel is packed. A null refuses with `CANCEL_WINDOW_CLOSED`.

## What this does not decide

Refund mechanics and timing (manual, his call), sale depletion and reservation (its own slice), the
post-dispatch return path (`F04-API-023`, already decided), and any partial cancellation or line-level
cancellation (not in the pilot).
