# F06-API-009 unblock — proposed delta (DR-F06-UNBLOCK-001)

**Status:** proposed. The owner answered the hold policy on 2026-12-14 (message
`ingressevent-01M9RSMQGGNVQFXF01GXBJ6FHT`); the response amendment and the group scope are the agent decision
recorded in `docs/governance/approvals/AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md`.

## The row as it stood

| Operation | Request | Response | Guard |
|---|---|---|---|
| F06-API-009 `POST /admin/inventory/lots/{id}/unblock` | `DecisionInput` | `Lot` — 200 | QC evidence and legal shelf-life eligibility; cannot release blocked/quarantine stock merely by unblocking; FR-INV-002/005; PERM-09; DEP-012 |

## The row as proposed

| Operation | Request | Response | Guard |
|---|---|---|---|
| F06-API-009 `POST /admin/inventory/lots/{id}/unblock` | `DecisionInput` | `Lot + hold_group{scope,lot_count}` — 200 | QC evidence and legal shelf-life eligibility; cannot release blocked/quarantine stock merely by unblocking; the hold is group-scoped, so removing it covers every lot of that consignment in one transaction and what it held returns to quarantine; FR-INV-002/005; PERM-09; DEP-012 |

## What changed and why

- **`hold_group{scope,lot_count}` is added to the response.** The removal is group-scoped because a hold written by
  F06-007's systemic block covers every lot of that receipt, and a group action has to say how big the group is
  before it is confirmed. `Lot` carries no group size, so the screen could not warn him otherwise. The count sits
  where the action is rather than on a list he has to go and read.
- **The guard states the group scope and the destination.** The quantity returns to quarantine, never to released:
  lifting a hold says the stock is no longer suspect, not that it is saleable.
- **The evidence clause is stated.** A supplied `evidence_id` must be a QC inspection record, and staging one
  requires `F06-API-007`'s grant because that is the operation that produces it. The unblock reads the document
  it is handed; it does not let a role granted only `F06-API-009` attach one.
- **Nothing else moves.** The input stays `DecisionInput`, the flags stay `A; I,V,G`, the permission stays
  `PERM-09`, and DEP-012 keeps its hold on the per-SKU threshold values.

## What this delta does not decide

The per-SKU shelf-life values (DEP-012, Quality + Regulatory + Ops). The comparison is code and is the same call
release and availability make; the numbers are data Quality enters.

## The lot read's row, amended in the same decision

| Operation | Response | Guard |
|---|---|---|
| F06-API-002 `GET /admin/inventory/lots/{id}` | `Lot` — 200 | ... active hold identities each carrying the number of lots the hold covers (`lot_count`, the same predicate the unblock removes by) ... |

The count is added to each entry of `active_holds`, so the size of a group is readable before a release is
confirmed and comes from the operation's own rule rather than from the screen counting a receipt.
