# F06-API-025 per-SKU stock total — proposed delta (DR-F06-SKU-STOCK-001)

**Status:** proposed. The gap was named to the owner in the assistant's own report of 2026-12-14
(`chatevent-01M9RSABGV0000000000000000`), item 2; the row and the read are the agent decision recorded in
`docs/governance/approvals/AGENT_DECISION_DR-F06-SKU-STOCK-001_2026-12-14.md`. He has not approved the row and has not
seen it. Under the arrangement he set on 2026-12-12 16:04 (`ingressevent-01M9N92WSFVJ5N79B3Y60XBWA3`): "تمام خلص كله راجعه عليهم و بعد كدا ادمج" - finish the work, review the pull requests, merge what passes - the agent settles the question and records it with its reason, the reviewer gates the code, and he hears about the new screen in the report and can refuse it then. He does not read pull requests, so nothing here may read as his acceptance of a row he never saw.

## Contract

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F06-API-025` | GET | /admin/inventory/stock | `{search?:s100,page?:uint,per_page?:1..100}` | `L(SkuStock)` — 200 |

`F06-API-025` is the next free id in the F06 range: `F06-API-024` is reserved by the count-candidate proposal
(`docs/development/F06_STAGE_03_PREREQUISITES_PROPOSED.md` says not to use it as a runtime operation), so nothing is
renumbered and the reserved id is left alone.

The guard the row carries: one row per SKU that has a lot, carrying the totals across its lots computed by the same
per-lot arithmetic the lot read states; opaque SKU public ID; receiving-only `PERM-08`; no cost fields;
`FR-INV-001`; `D-F06-SKU-STOCK-01`.

## What the row states, and why

- **A new read rather than a new field.** `F06-API-001` answers "which lots"; the owner's question is "how much of
  this SKU". A list of lots summed by the screen would be a second answer to the same question, and the two would
  disagree the first time one of them changed.
- **The totals come from one function.** `InventoryProjection::quantities` is where a lot's buckets become physical
  and available quantity; `lot()` states a lot with it and `skuStock()` sums it. `available_qty` therefore treats a
  blocked lot as unsellable in both reads, because it is the same code rather than the same intention.
- **`lot_count` is on the row** so the owner can see the total is spread over more than one lot without opening a
  second screen, and it is the count of the lots the total was summed from.
- **Only SKUs with a lot appear.** A SKU nobody received has nothing on the shelf; a row of zeros would suggest a
  stock record that does not exist.
- **No `sort_by`.** Ordering by a total is the low-stock question, which is a separate row and waits on F13's
  transport. The page is ordered by SKU code so it is stable.
- **Nothing else moves.** The permission stays `PERM-08`, the flags are `A; L`, and the response envelope and
  pagination are the ones every F06 list uses.

## What this delta does not decide

The low-stock threshold and its alert, transfers between locations, and whether a total should be sortable. None of
them is answered here.
