# DR-F04-ORDER-RESERVATIONS-001 — the order detail carries its holds

**Status:** recorded 2026-12-14 by the agent. The reviewer gates the code; the owner hears about the screen when it
lands and can refuse it then.
**Instrument:** agent decision record plus a proposed delta
(`docs/development/F05_SLICE_01_PREREQUISITE_DELTAS_PROPOSED.md`), the same instrument DR-F06-SKU-STOCK-001 and
DR-F14-ROLE-CODES-001 used.

## The decision

`F04-API-011 GET /admin/orders/{id}` returns the approved `AdminOrder` plus `reservations: Reservation[]`:
`{id, order_line_id, sku_id, lot_id, quantity, status, expires_at}`, ordered by id, empty array when the order holds
nothing. The list operation `F04-API-010` is unchanged.

## What grounds it, and what does not

`F05-API-003`'s approved body names a `reservation_id` per line. `AdminOrderProjection::order()` carries the order and
its lines and no reservation id; `F05-API-001` lists picks, which only exist after one is created. So the picking screen
has nothing to build a create body from. That is the whole ground for this row: a screen that cannot start a pick is
not a screen.

**The owner has not asked for this in his own words, and has not approved it.** Under the arrangement he set on
2026-12-12 16:04 (`ingressevent-01M9N92WSFVJ5N79B3Y60XBWA3`): "تمام خلص كله راجعه عليهم و بعد كدا ادمج" - finish the
work, review the pull requests, merge what passes - the agent settles the question and records it with its reason, the
reviewer gates the code, and he hears about the new screen in the report and can refuse it then. He does not read pull
requests, so nothing here may read as his acceptance of a row he never saw.

## Why the order detail rather than a new operation

- **A new read would be a new operation id and a new grant**, for one field the order detail already has the authority
  to show. `F04-API-011` is the operation whose job is "the order, in full".
- **`F05-API-001` cannot answer it.** It lists picks. An order with no pick yet - the exact state the screen has to act
  on - has no pick to read.
- **The list must not grow it.** `F04-API-010` is a page of orders; one query per order for holds is a cost nobody
  asked for, and the list has no use for the field.

## What it exposes

To a caller holding `F04-API-011`'s grant: which lot an order's hold sits on, how many units of it, and whether the hold
is still `held`. The lot id is the only identifier not already in the order's own lines, and a lot carries no cost, no
supplier and no price. The query is scoped to the order being read, so no other order's holds can appear, and the field
is added after the authorization the controller already applies, so a caller without the grant gets today's 403 and no
body.

## Acceptance

- A session without the grant still gets 403, and its body carries no `reservations` key.
- An order with no holds returns `reservations: []`, present and empty.
- The field carries that order's holds and no other order's.
- `F04-API-010`'s response is unchanged.
