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
],
```

And `ProcurementEvidenceController::authorizeType` gains its arm, `'dispatch_handover' => ['PERM-F05-PICK-WRITE']`. A
type in `TYPES` without an arm there falls to the `default => abort(404)`, which is what the first version of this
change did: the session offered the type and every upload of it answered 404. An existing test,
`test_every_declared_upload_type_reaches_authentication_not_the_default_refusal`, is exactly that guard, and it is what
caught the omission.

`admin-web/src/test/adminSessionInventory.json` is updated to match `AdminIdentity::sessionInventory()`.

## What grounds it

`F05-API-009` requires a `document_evidence` row of type `dispatch_handover`, provided by the acting admin
(`PickCommandService::assertHandoverEvidence`, and the CHECK the migration `2026_12_13_000012` added). The console can
stage only the types the session's `procurement_evidence_types` names, and that list did not contain the type. So the
last stage of the console had no evidence id to send and no way to make one: every dispatch it could have sent was a
422 by construction, and no screen could honestly be built.

## Who gains it, and what they gain

Only an admin who holds `PERM-F05-PICK-WRITE`, which is the permission behind `F05-API-009` itself. What they can do
that they could not do before is stage and read back one document type: the handover paper for an order they were
already permitted to hand over. They cannot dispatch an order they could not dispatch before and gain no access to any
other order, lot, price or supplier record.

The content read (`F14-API-036`) is deliberately not offered for this type. Reading the bytes needs a parent binding,
and a handover document's parent is the shipment that names it, which `parentReadOperation` and `boundParent` do not
define yet: they would fall to the quote-read default and a binding that does not exist. Offering it would put a type in
the session's read list that the endpoint answers 404 for, which is the same mistake in the other direction. When a
shipment parent binding is written, the 036 rule and the two controller arms go in together.

The type is not offered to a session without that permission, and a session that lists it always has the permission:
the projection computes each row from the caller's live role assignments under the same proof rule the command applies.

**Corrected 2026-12-15, from the CI run:** the owner is offered it under `F14-API-034` only. `bootstrap()` gives him
`F14-API-034` through `OWNER_RECEIPT_INTAKE` and gives him neither `035` nor `036` for any evidence type, so the row
for those two operations does not exist for him at all. Reading a handover document back therefore needs a role that
carries `036`, which is the shape every other evidence type already has, and it is not something this record widens.
The first version of the test asserted all three operations for the owner and CI refused it; the test now asserts the
staff role for all three and the owner for `034` alone.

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

## The third list: what the endpoint stages (added 2026-12-15)

The grant list is what the session *offers*; `ProcurementEvidenceController::TYPES` is what `F14-API-034` *accepts*, and
after the first two lists moved the third had not: staging a `dispatch_handover` answered 422 `VALIDATION_ERROR` on the
type alone, so the console could offer a document it could never upload. The type joins that list in this slice.

Two tests carry it in `F05PickGrantMySqlTest`. The first stages a handover document as an owner and asserts the row is
written with that type, then asks for the same type from a session holding only the order read and asserts 403 with no
second row: the grant is enforced where the bytes are written, not only in the menu. The second reflects the endpoint's
list and asserts `PROCUREMENT_EVIDENCE_TYPES` is a subset of it, which is the check that would have caught this gap and
the one that keeps the two lists from drifting again. The endpoint may name more types than the session offers
(`payment_qr` is staged by the storefront path), so the assertion is one-directional.

## Acceptance

- `AdminSessionInventoryTest` passes against the regenerated export: the committed file and `sessionInventory()` agree.
- An owner session reports `dispatch_handover` under `F14-API-034`, `035` and `036`.
- A session without `PERM-F05-PICK-WRITE` reports it under none of them, and every dispatch it makes still answers 403.
- The type stages: an owner's `dispatch_handover` upload is 201 with the row written as that type, and the same upload
  from a session without the pick write is 403 with nothing written.
- Every type the session offers is one the staging endpoint accepts.
- The proof rule is unchanged: the rows are omitted when the caller is an owner or MFA-initialized user without a live
  MFA proof, exactly as the other evidence types are.
