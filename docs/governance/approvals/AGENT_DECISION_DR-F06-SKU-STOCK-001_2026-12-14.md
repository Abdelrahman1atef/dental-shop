# DR-F06-SKU-STOCK-001 — the per-SKU total across lots

**Status:** recorded 2026-12-14 by the agent. The reviewer gates the code; the owner hears about the screen when it lands and can refuse it then.
**Instrument:** agent decision record plus a proposed delta (`docs/development/F06_SKU_STOCK_DELTA_PROPOSED.md`),
the same instrument DR-F14-ROLE-CODES-001 and DR-F06-UNBLOCK-001 used.

## The decision

`F06-API-025 GET /admin/inventory/stock` returns one row per SKU that has a lot: the SKU's opaque public ID, its
code, how many lots it has, and the totals of released, quarantine, blocked, reserved, physical and available
quantity across those lots. Read-only, receiving scope `PERM-08`, no new permission code, no write.

## What grounds it, and what does not

The assistant's own report to the owner on 2026-12-14 (`chatevent-01M9RSABGV0000000000000000`) lists five real gaps
in the inventory surface; the second is "no screen says the total of one SKU across its lots". That is where this
comes from.

**The owner has not asked for this in his own words, and has not approved it.** Unlike the unblock policy, which he
answered directly (`ingressevent-01M9RSMQGGNVQFXF01GXBJ6FHT`), this row is the agent's decision: Under the arrangement he set on 2026-12-12 16:04 (`ingressevent-01M9N92WSFVJ5N79B3Y60XBWA3`): "تمام خلص كله راجعه عليهم و بعد كدا ادمج" - finish the work, review the pull requests, merge what passes - the agent settles the question and records it with its reason, the reviewer gates the code, and he hears about the new screen in the report and can refuse it then. He does not read pull requests, so nothing here may read as his acceptance of a row he never saw.

## Why a new operation rather than an existing one

- **`F06-API-001` lists lots, not SKUs.** Its response is `L(Lot)`; a screen that added those rows up would be a
  second arithmetic answering a question the server can answer once, which is the failure the release screen had.
- **`F06-API-002` reads one lot.** A total reached by opening a lot first is a total the owner has to hunt for.
- **`F06-API-024` is not available.** It is reserved by the count-candidate proposal
  (`docs/development/F06_STAGE_03_PREREQUISITES_PROPOSED.md`: "do not create aliases for it or use it as a runtime
  operation"), so this row takes the next free identifier rather than colliding with a pending design.

## The rule this row has to keep

The total is the sum of the per-lot numbers the lot read states, computed by the one function that states them
(`InventoryProjection::quantities`), so the two cannot drift. A blocked lot contributes nothing available, which is
the same rule in both reads because it is the same code. The test compares the SKU row to the lot read's own
numbers for that SKU, rather than to a second expectation written beside it.

## What this decision does not decide

- **Low-stock alerts** (item 4 of the same list): a threshold comparison and a notification are a different row, and
  F13's transport does not exist.
- **Ordering by a total.** `sort_by` is deliberately absent from the row: "which SKU is lowest" is the low-stock
  question, and this read answers "how much of this SKU is there".
- **Transfers and multiple locations** (item 3): the shop has one location. A transfer surface would invent a rule
  the owner has not stated.
- **Names.** The row carries the SKU code and the opaque public ID, not the product name: names are the catalog's
  projection, and the inventory reads have never carried them.
