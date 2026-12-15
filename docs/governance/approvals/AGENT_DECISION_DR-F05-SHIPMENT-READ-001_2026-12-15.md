# DR-F05-SHIPMENT-READ-001 — the shipment read side answers what a row has, and refuses what it cannot vouch for

**Status:** recorded 2026-12-15 by the agent. The reviewer gates the code; the owner hears about the screen when it
lands and can refuse it then.
**Instrument:** agent decision record, the same instrument DR-F04-ORDER-PICK-STATUS-001 used for the same kind of
projection decision.

## The decision

`F05-API-010` and `F05-API-011` ship as reads over `shipments`, and their two contract rows change in two ways:

1. The list takes `order_id?`, `order_number?`, `carrier_code?`, `from?`, `to?` and `sort_by?=id|handover_at`. It does
   **not** take `status` or `search`, which the rows previously declared. `shipments` has no status column, and five of
   the six states the row listed (`in_delivery`, `delivered`, `rts_pending`, `rts_received` and `ready`) only become
   real once delivery attempts (`F05-API-013`) and the return receipt (`F05-API-014`) exist, both of which are excluded
   from this slice behind DEP-008 and DEP-020. A filter offering one truthful value, `handed_over`, is decoration that
   reads like a capability. `search` had no named field to search and nothing implements it.
2. The detail answers `409 INVALID_STATE_TRANSITION` when the shipment's document is not the one its own handover
   consumed: no staging row at all, a stage still `staged`, or a stage of another document type. The row previously
   said only "resolve resource within scope".

## What grounds it

A shipment names its handover document through `shipments.evidence_id`, a plain foreign key. The record that a person
chose that paper in a session is a separate row in `procurement_evidence_staging`, and `F05-API-009` consumes it. Three
rows, one event. The detail renders them as one object so a caller cannot join them wrongly, and refuses rather than
drawing a shipment whose document nothing consumed, because a screen that showed the document anyway would be showing a
handover nobody can vouch for. The layer under that is the schema: `shipments_evidence_id_unique` already stops one
document backing two parcels.

## What it exposes, and to whom

Only to a caller who already holds `PERM-F05-PICK-READ` through `F05-API-010` or `F05-API-011`. The list exposes the
order id and number, the carrier code and reference, and two moments. The detail adds the dispatching admin's id and the
document's id, type, original name, mime type, byte size, staged moment and consumed moment. No price, no cost, no
customer detail, no other order. Both routes are reads: nothing in them writes, and the tests pin that by route method
and by row snapshot.

## Acceptance

- The list filters on the order, the carrier and a handover date range, and answers 400 for a parameter it does not
  take, including `status`.
- The detail answers the document, its staging and its consumption as one object, and 409 when the three rows disagree.
- Neither route writes: no non-GET route exists under `admin/shipments`, and the shipment, order and document rows are
  identical before and after a detail read.
- A session without `PERM-F05-PICK-READ` is refused by both routes.

## Frames

No frame exists in this branch, and none is cited here. The admin app has no job that boots the real stack: the "Buy one
product end to end" job runs MySQL, Laravel and the storefront, and the admin Playwright specs stub their responses. The
branch that adds an admin journey to that job, and produces the list and refused-detail frames from it, is
`feat/admin-e2e-journey`; a later commit amends this record when those frames land. Until then the layout of this screen
is unreviewed, and this record says so rather than pointing at a picture that is not there.
