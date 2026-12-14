# DR-F05-SESSION-GRANT-001 — the session tells the client it may pick

**Status:** recorded 2026-12-14 by the agent. The reviewer gates the code; the owner hears about the screen when it
lands and can refuse it then.
**Instrument:** agent decision record plus a proposed delta
(`docs/development/F05_SLICE_01_PREREQUISITE_DELTAS_PROPOSED.md`), the same instrument DR-F06-SKU-STOCK-001 used.

## The decision

`AdminIdentity::PURCHASING_SOURCE_PERMISSIONS` gains the nine F05 rows - `F05-API-001` and `002` against
`PERM-F05-PICK-READ`, `F05-API-003` through `009` against `PERM-F05-PICK-WRITE` - and `PURCHASING_READ` gains the two
reads, so the session's `purchasing_access` reports them. `admin-web/src/test/adminSessionInventory.json` is
regenerated from `AdminIdentity::sessionInventory()`.

## What grounds it, and what does not

`purchasingProjection()` walks that map, and the map had no F05 rows, so `purchasing_access.read_operations` and
`write_operations` never carried `F05-API-00x`. A picking panel gating the way `SkuPublicationPanel` does - on
`access.write_operations.includes("F05-API-003")` - would read "not granted" for every step even for an owner who holds
`PERM-F05-PICK-WRITE`, which is the defect this row removes.

**The owner has not asked for this in his own words, and has not approved it.** Under the arrangement he set on
2026-12-12 16:04 (`ingressevent-01M9N92WSFVJ5N79B3Y60XBWA3`): "تمام خلص كله راجعه عليهم و بعد كدا ادمج" - finish the
work, review the pull requests, merge what passes - the agent settles the question and records it with its reason, the
reviewer gates the code, and he hears about the new screen in the report and can refuse it then. He does not read pull
requests, so nothing here may read as his acceptance of a row he never saw.

## It adds no grant the server did not already enforce

The nine operations are already in `AdminIdentity::PICKING`, already granted by `2026_12_13_000009` and
`2026_12_13_000011`, and already enforced on every call by `PurchasingAuthorization::authorize()`. This row changes what
the session *reports* about the caller's own grants, not what any call permits. A session that lists an operation it
does not hold is impossible: the projection computes each row from the caller's live role assignments under the same
proof rule the command applies.

## Acceptance

- `AdminSessionInventoryTest` passes against the regenerated export: the committed file and `sessionInventory()` agree.
- An owner session reports `F05-API-001` and `002` under `read_operations` and `003` to `009` under `write_operations`.
- A session without the picking grant reports neither, and every F05 call it makes still answers 403 - the projection
  and the command agree in both directions.
- The proof rule is unchanged: the rows are omitted when the caller is an owner or MFA-initialized user without a live
  MFA proof, exactly as the other purchasing rows are.
