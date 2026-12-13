# Pilot catalogue price editing: proposed controlled delta

Status: draft for review. This draft does not change a price, a permission or a release gate. Record the owner's exact decision and its scope before enabling the parts that change existing approval or below-cost controls.

## Purpose and boundary

The F02 dashboard can create a SKU but cannot set its selling price. Its review and publish actions currently refuse a SKU without a price, and the only available writer, F14-API-043, is for seeded SKUs. This proposal puts an owner-only price edit beside each SKU in the catalogue dashboard, including after publication. The value is entered by hand. An edit does not publish, change stock, rewrite an existing order, commit a purchase order or move money. Publication and legal/QC checks stay in place.

This is a deliberate pilot change to the F10-API-003..007 pricing design and the missing/below-cost gate in FR-PRC-001/002 and BR-034/035. The proposal is for the authenticated owner to set a price directly. The cost number is advisory: missing or incomplete cost is shown as unavailable; a selling price strictly below the available basis saves and returns a warning. Equality returns no warning. No automatic repricing occurs as the basis changes. Do not ship a second independently usable writer: retire the seeded-price control when its callers switch to the catalogue price editor, while preserving historical audit records. Do not reuse F10 activation IDs for the proposed different behavior.

## Write contract to review

Use a dedicated price-only PATCH on the SKU, linked from the catalogue rather than making the draft-only metadata mutation support published SKUs. Bind the request to the SKU ETag and an idempotency key; reauthorize the owner with the exact operation grant, current MFA and CSRF, and check the ETag under a row lock. Keep old/new price and compare-at, actor, reason, before/after version and request correlation in the audit record. An exact replay returns the same result without a second write. Persist EGP amounts as decimal strings, not floats. Storefront clients only receive a compare-at value when it is strictly above the selling price; admin can see and clear a stored comparison. The comparison field is display-only and never enters checkout, tax, order totals, or reporting arithmetic. Do not infer a previous price from a price range, wholesale cost or the old SKU value.

## Cost basis

Use the pricing-only receipt review described in the companion working design. It supplies an approved six-decimal per-unit cost with its receipt evidence, not a ledger value. For batch SKUs, weight current approved costs by released quantity minus reservations on unblocked, unexpired lots. A positive-weight lot with no approved cost makes the basis unavailable. For untracked SKUs, use the cumulative approved-receipt average, weighted by received quantity, counting one current approved version per receipt. This is a pricing input, not perpetual moving-average inventory accounting. No tracking conversion. Compare exact weighted numerator and denominator; display rounding cannot create or remove a warning.

## Tests and demonstration

Synthetic examples: a new owner SKU sets both prices before receipt evidence exists; a tracked or untracked SKU saves a below-cost price with the distinct basis and a warning; equality saves with no warning; below/equal compare-at does not appear on the storefront; clearing compare-at removes it; stale edits change nothing; a staff user cannot write even if they can edit product metadata; a retry adds no audit row; and a previously confirmed order retains its old snapshot. Test cost projection with two receipts carrying distinct amounts and quantities and with missing evidence. Show both labelled advisory bases and the no-basis case in preview data. Do not seed a real supplier or publish an invented previous price.

Separate decisions: F06 receipt/QC access and the DEP-014 owner-authored PO exception are not authorized by this delta. They require their own scope and confirmation. No grants or compatibility exceptions are included here.
