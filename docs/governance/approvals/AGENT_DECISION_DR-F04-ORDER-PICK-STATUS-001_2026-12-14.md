# DR-F04-ORDER-PICK-STATUS-001 — the order detail says where its pick has got to

**Status:** recorded 2026-12-14 by the agent. The reviewer gates the code; the owner hears about the screen when it
lands and can refuse it then.
**Instrument:** agent decision record, the same instrument DR-F04-ORDER-RESERVATIONS-001 used for the same projection.

## The decision

`F04-API-011` (the order detail) gains one additive field:

```json
"pick": { "id": "…", "status": "picking | exception | packed | validated" }
```

`null` when the order has no pick. The list projection `F04-API-010` is untouched, so a page of orders costs the
queries it cost before.

## What grounds it

`F05-API-009` refuses a dispatch until the order is `packed` **and** its pick is `validated`
(`PickCommandService::writeDispatch`). The order becomes `packed` at `F05-API-007`, before validation, and the order
projection carried nothing about the pick. A console gating the handover on `order_state === 'packed'` therefore offers
a control whose only outcome is a refusal until somebody validates, which is the defect this console has now removed
three times in the picking panel.

The alternative - inferring the pick's state from the order's - cannot work: `packed` covers both "packed and waiting
for validation" and "packed and validated", and those are the two states the screen has to tell apart.

## What it exposes, and to whom

Only to a caller who already holds the order detail read. The pick's id and status expose no stock, no lot, no cost and
no other order; the status is the same four words the picking screen already shows to the same admin, and the id is the
one the picking read returns. The field cannot widen the projection: it is added after the authorization the controller
already applies, and an order with no pick carries `null` rather than a missing key, so a reader never has to tell
"no pick" from "not loaded".

## Acceptance

- The order detail carries `pick.id` and `pick.status` for an order with a pick, and `null` for one without.
- The list response is unchanged: no `pick` key, and its strict schema still passes.
- A session without the order detail read sees neither the field nor the route.
