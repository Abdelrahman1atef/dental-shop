# DR-F05-DISPATCH-EVIDENCE-GRANT-001 — the session lets the dispatcher stage the handover document

**Status:** recorded 2026-12-14 by the agent. The reviewer gates the code; the owner hears about the screen when it
lands and can refuse it then.
**Instrument:** agent decision record, the same instrument DR-F05-SESSION-GRANT-001 and DR-F06-SKU-STOCK-001 used.

## The decision

`AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` gains `dispatch_handover`, and `EVIDENCE_GRANT_RULES` gains its rule:

```php
'dispatch_handover' => [
    ['F14-API-034', ['PERM-F05-PICK-WRITE'], []],
    ['F14-API-035', ['PERM-F05-PICK-WRITE'], []],
    ['F14-API-036', ['PERM-F05-PICK-WRITE'], ['F05-API-009']],
],
```

`admin-web/src/test/adminSessionInventory.json` is updated to match `AdminIdentity::sessionInventory()`.

## What grounds it

`F05-API-009` requires a `document_evidence` row of type `dispatch_handover`, provided by the acting admin
(`PickCommandService::assertHandoverEvidence`, and the CHECK the migration `2026_12_13_000012` added). The console can
stage only the types the session's `procurement_evidence_types` names, and that list did not contain the type. So the
last stage of the console had no evidence id to send and no way to make one: every dispatch it could have sent was a
422 by construction, and no screen could honestly be built.

## Who gains it, and what they gain

Only an admin who holds `PERM-F05-PICK-WRITE`, which is the permission behind `F05-API-009` itself. What they can do
that they could not do before is stage, read back and attach one document type: the handover paper for an order they
were already permitted to hand over. They cannot dispatch an order they could not dispatch before, cannot read a
handover document without `F05-API-009` as well (the content rule names it as a required parent), and gain no access to
any other order, lot, price or supplier record.

The type is not offered to a session without that permission, and a session that lists it always has the permission:
the projection computes each row from the caller's live role assignments under the same proof rule the command applies.

## The two lists have to move together

The migration that added `dispatch_handover` to the two CHECK constraints did not add it to
`PROCUREMENT_EVIDENCE_TYPES`, which is exactly how this gap was created: a value the schema accepts, that the grant list
never offers, so the feature that needed it could not use it and nothing failed. **Any future type added to a
`document_type` CHECK has to be added to `PROCUREMENT_EVIDENCE_TYPES` and to `EVIDENCE_GRANT_RULES` in the same
change.** The projection throws on a type with no rule, so a half-done addition fails loudly; a type in neither list
fails silently, which is the case this record exists to close.

Checked while here: of the types the two CHECKs accept, `dispatch_handover` was the only one missing from the grant
list. `catalog_product_evidence` is also absent, and belongs to the catalog surface, which grants its own type outside
this list; every other value is present.

## Acceptance

- `AdminSessionInventoryTest` passes against the regenerated export: the committed file and `sessionInventory()` agree.
- An owner session reports `dispatch_handover` under `F14-API-034`, `035` and `036`.
- A session without `PERM-F05-PICK-WRITE` reports it under none of them, and every dispatch it makes still answers 403.
- The proof rule is unchanged: the rows are omitted when the caller is an owner or MFA-initialized user without a live
  MFA proof, exactly as the other evidence types are.
