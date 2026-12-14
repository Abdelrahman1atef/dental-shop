# Decision — how a held lot is released (DR-F06-UNBLOCK-001)

**Date:** 2026-12-14
**Authority:** the owner's answer to the question put to him on 2026-12-14, message
`ingressevent-01M9RSMQGGNVQFXF01GXBJ6FHT` ("مش شرط شخص تانى بس تتسحل مين الى عمل دا و خلاص"): a second person is
not required, and the record says who did it. That settles *who* may lift a hold and that it is audited. The
group scope, the quantity's destination and the response shape below are this record's decisions, confirmed
by the main agent on 2026-12-14 01:10 EET, not his. Nothing here spends money or commits the shop to a third
party.
**Closes:** the gap `D-F06-HOLD-01` left open. That note denies F06-API-009 "unless separately accepted with
policy", and the policy is now accepted and written down here, so the operation can ship.

## The rule this departs from

S02 row 383 makes the response `Lot` 200, and `Lot` is a closed DTO. A group action has to say how big the
group is *before* it is confirmed: the screen warns him with the count at the moment he presses the button,
and `Lot` carries no group size — `active_holds[].scope` says a consignment hold exists, not how many lots it
covers. So the row becomes `Lot` plus `hold_group={scope:enum(lot,consignment), lot_count:uint}`, the schema
changes in the same commit, and this record is the instrument for the departure, as
`AGENT_DECISION_DR-F14-ROLE-CODES-001_2026-12-13.md` was for its own.

The alternative was a new filter on F06-API-001 so the screen could count the group from the lots list. That is
a larger contract change and it still puts the number somewhere he has to go and read rather than where the
action is.

## The shape

- **The hold is group-scoped, and so is its removal.** F06-API-007's systemic block writes one
  `lot_hold_events` row and one `lot_active_holds` row per lot of the receipt, with `scope='consignment'`.
  Unblocking any lot of that group lifts the whole group in one transaction: every lot in it returns to
  quarantine, one movement row per lot, and one audit event naming the group, the reason and the actor.
- **The quantity returns to quarantine, never to released.** An unblock says the protective hold is gone; it
  does not say the stock is saleable. A released bucket would let a lot that was blocked on suspicion become
  sellable without a fresh inspection. The owner was told this default and can change it.
- **A reason is required and audited**, the way the role-code write requires one. The input is the contract's
  `DecisionInput={reason:s500, evidence_id?:evidence|null}`. `lot_hold_events` allows one evidence document per
  event, and a group writes one event per lot, so a supplied document rides on the event of the lot the request
  named and the audit row names it for the whole group. The document has to be a QC inspection record, and
  staging one needs `F06-API-007`'s grant, because the inspection record is that operation's product: a role
  granted only `F06-API-009` lifts holds without attaching evidence.
- **Shelf-life eligibility is the one rule the codebase already has.** The comparison is
  `App\Inventory\LotShelfLife::allows`, the same call QC release and stock availability make; a lot past its
  shelf-life eligibility cannot be unblocked. This record does not add a second, stricter rule: a lot that is
  eligible for release and ineligible for unblock would be a trap rather than a safety control.
- **No different-admin requirement.** The owner may lift a hold himself; his answer above settles it, and the
  audit row is the control.
- **The `lot` scope is in the contract enum and nothing produces it yet.** The only writer of a hold today
  hardcodes `consignment` (F06-007's systemic block), so a `lot`-scoped hold is handled as a group of one and
  the branch is written for it; the draft enum keeps the value rather than narrowing it to what exists.
- **Partial group removal was considered and rejected.** Refusing an unblock until the lot's hold is the only
  one left deadlocks: every lot fails until another lot is lifted first, so a consignment block could never be
  lifted at all. A control nobody can satisfy is not a control.

## Where the group size comes from

The lot read (`F06-API-002`) reports `lot_count` on each active hold, computed by
`InventoryProjection::holdGroupLotCount`: every lot of that receipt for the consignment scope, one for the lot
scope, which is the same predicate the removal selects by. The unblock's `hold_group.lot_count` says what one
request lifted; the per-hold count says what a hold covers before anything is pressed. A screen therefore never
has to re-derive the rule from a receipt it may not be allowed to read, and a role holding `F06-API-009` without
`F06-API-005` can still warn with the right number.

## What this does not decide

The per-SKU shelf-life values. `DEP-012` (S05 line 251, Quality + Regulatory + Ops) stays open and owns the
thresholds Quality enters for each SKU; the comparison is code, the numbers are data. The admin-web screen is
its own slice: it reads `hold_group.lot_count` from this response and warns him with it before confirming.
