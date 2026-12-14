# F05 slice 1 — the two deltas the picking screen needs (DR-F04-ORDER-RESERVATIONS-001, DR-F05-SESSION-GRANT-001)

**Status:** proposed. Both are the agent's decision, recorded in
`docs/governance/approvals/AGENT_DECISION_DR-F04-ORDER-RESERVATIONS-001_2026-12-14.md` and
`AGENT_DECISION_DR-F05-SESSION-GRANT-001_2026-12-14.md`. The reviewer gates the code; the owner hears about the screen
when it lands and can refuse it then. He has not seen either row.

The F05 backend exists on main (tables, routes, both controllers, twelve tests). What does not exist is any way for
the console to read an order's holds or to learn that the caller may pick at all. These two deltas are the smallest
honest additions that make the first screen buildable, and neither invents an endpoint.

## Delta 1 — `F04-API-011 GET /admin/orders/{id}` carries the order's holds

| Operation | Method | Path | Response |
|---|---|---|---|
| `F04-API-011` | GET | /admin/orders/{id} | `AdminOrder` — 200, now with `reservations: Reservation[]` |

`Reservation` is `{id, order_line_id, sku_id, lot_id, quantity, status, expires_at}`, decimal strings for ids and an
ISO moment for `expires_at`, ordered by `id`.

**Why it is needed.** `F05-API-003`'s body is `{order_id, items:[{reservation_id, quantity}]}`. Nothing the console can
read carries a reservation id: `AdminOrderProjection::order()` returns the order and its lines, `F05-API-001` lists
picks that only exist after one is created. Without this field the picking screen can describe a pick and never start
one, which is a screen that cannot do its job.

**What it exposes, and to whom.** The field is added in the projection, after the authorization the controller already
applies, so a caller without `F04-API-011`'s grant gets exactly what they get today: 403 and no body. To a caller who
holds that grant it exposes which lot an order's hold sits on, how many units, and whether the hold is still held. The
lot id is the only identifier not already present in the order's own lines, and a lot carries no cost, no supplier and
no price. No other order's holds can appear: the query is `where order_id = the order being read`.

**Detail only.** The list projection (`F04-API-010`) is untouched, so a page of orders costs the queries it cost
before. An order with no holds carries `reservations: []` rather than a missing key, so a reader never has to tell "no
holds" from "not loaded".

**Acceptance the row names.**
- The new field cannot widen the projection: a session without the grant still gets 403 and a body with no
  `reservations` key.
- `reservations` is present and empty for an order with no holds.
- It carries the holds of that order and no other: a second order's reservation never appears.
- The list response is unchanged, byte for byte.

## Delta 2 — the session projects the picking grant

`AdminIdentity::purchasingProjection()` walks `PURCHASING_SOURCE_PERMISSIONS`, and that map had no F05 rows, so
`purchasing_access.read_operations` and `write_operations` never contained `F05-API-00x` - a panel gating the way
`SkuPublicationPanel` does would read "not granted" for every step, for an owner who holds `PERM-F05-PICK-WRITE`.

| Change | Effect |
|---|---|
| nine `F05-API-00x` rows added to `PURCHASING_SOURCE_PERMISSIONS` | the projection can emit them at all |
| `F05-API-001`, `F05-API-002` added to `PURCHASING_READ` | the two reads land in `read_operations`, not `write_operations` |
| `admin-web/src/test/adminSessionInventory.json` regenerated | `AdminSessionInventoryTest` compares the committed export against the live projection and fails on a mismatch |

**It adds no grant the server did not already enforce.** The nine rows are already in `AdminIdentity::PICKING`, already
granted by `2026_12_13_000009` and `2026_12_13_000011`, and already enforced by `PurchasingAuthorization` on every
call. This change makes the session tell the client what the server already knows; it grants nothing.

## What these deltas do not decide

The proof level. `PurchasingAuthorization` requires `proof($session, 'mfa')` for these writes - plain MFA, not fresh -
and F05 is not in its finance class, so the requirement bites only for an owner or an MFA-initialized user. The screen
therefore gates on `mfa_verified` and not on `fresh_mfa_expires_at`, which is what the publication panel uses and would
be stricter than the server.

Nothing else moves: no new operation id, no new permission code, no change to any request body, and no change to
`F04-API-010`.
