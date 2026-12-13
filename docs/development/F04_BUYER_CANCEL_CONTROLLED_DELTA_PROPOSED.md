# Controlled delta — the buyer's own cancel (F04-API-004)

**Status:** proposed, implemented.
**Decision:** DR-F04-CANCEL-001, rule 5
(`docs/governance/approvals/AGENT_DECISION_DR-F04-CANCEL-001_2026-12-13.md`).

## Why it exists

`F04-API-004` was approved in S02 with no route and no controller, and `orders.self_cancel_until` was
written for cash on delivery at placement and read by both order projections while nothing enforced it. So
every cancellation the policy already allows became a message to the owner and a manual action by him.

## The operation

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F04-API-004` | POST | /orders/{id}/cancel | `{reason?:s500\|null}` | `Order` — 200 |

Guards, stated here because the contract table has four cells and no room for them: the customer's own
session authorizes it and the row is scoped to that customer, so somebody else's order answers the same 404
as one that does not exist; `If-Match` carries the order's version, so a cancel races a change rather than
overwriting it; the order must be at `created` or `confirmed`; `payment_state = 'paid'` refuses with
`OWNER_APPROVAL_REQUIRED`, because once the money is in the shop's hands the decision is the owner's;
`payment_state = 'review_required'` refuses with `INVALID_STATE_TRANSITION`, because someone is looking at a
proof that did not add up and withdrawing the order would destroy the evidence of what the buyer submitted;
`failed` and `unknown` are cancellable, since neither is a settled payment; `Idempotency-Key` is required; the audit row records the customer as the actor, `refund_state: none` and
`stock_released: false`, which is what happened rather than what a later slice will do. FR-ORD-001; PERM-03.

## The one place this reads the approved row narrowly, and why

S02's row says "<=30m inclusive and state safe". DR-F04-CANCEL-001 rule 5 puts that window on the cash-on-
delivery order alone, and the decision record is the later, reasoned authority for the buyer's cancel: for a
transfer order the predicate is the unverified payment by itself, because the shop is holding nothing and
the buyer should not be punished for the shop's delay by a wall clock. So the window is enforced for cash on
delivery, where it is what stops a cancel after the parcel is packed, and a transfer order is bounded by
`payment_state` instead. The refusal is `CANCEL_WINDOW_CLOSED`, the code the approved row names, and the
window **fails closed**: a null `self_cancel_until` refuses rather than reading as open-ended, because
placement always writes one and a missing one is not a record placement produced.

## What it does not decide

Refund mechanics (none can arise here: a verified payment refuses the buyer's cancel), stock release and
reservation (their own slice; the `stock_released` flag turns true with them), and line-level or partial
cancellation (not in the pilot).
