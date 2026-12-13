# Pilot catalogue price editing: proposed controlled delta

Status: controlled implementation for independent review. Scope decision: authenticated app message `ingressevent-01M9R7NM5WCXWXVDPHZ4JS838R`, 2026-12-13 19:37:06 EET, asks for dynamic control; response `chatevent-01M9R7P04E0000000000000000` explains direct selling-price editing, compare-at and advisory costs. The 20:04:33 EET engineering direction interprets this for implementation: the owner records or revises a manually entered EGP unit cost for a receipt line with typed evidence; it is not an accounting or supplier approval. This is the engineering decision, not a separately quoted owner instruction. The earlier Dec 12 pricing decision remains historical.

## Purpose and boundary

The F02 dashboard can create a SKU but cannot set its selling price. Its review and publish actions currently refuse a SKU without a price, and the only available writer, F14-API-043, is for seeded SKUs. This proposal puts an owner-only price edit beside each SKU in the catalogue dashboard, including after publication. The value is entered by hand. An edit does not publish, change stock, rewrite an existing order, commit a purchase order or move money. Publication and legal/QC checks stay in place.

This is a deliberate pilot change to the F10-API-003..007 pricing design and the missing/below-cost gate in FR-PRC-001/002 and BR-034/035. The proposal is for the authenticated owner to set a price directly. The cost number is advisory: missing or incomplete cost is shown as unavailable; a selling price strictly below the available basis saves and returns a warning. Equality returns no warning. No automatic repricing occurs as the basis changes. Do not ship a second independently usable writer: retire the seeded-price control when its callers switch to the catalogue price editor, while preserving historical audit records. Do not reuse F10 activation IDs for the proposed different behavior.

## Write contract

Use a dedicated price-only PATCH on the SKU, linked from the catalogue rather than making the draft-only metadata mutation support published SKUs. Bind the request to the SKU ETag and an idempotency key; reauthorize the owner with the exact operation grant, current MFA and CSRF, and check the ETag under a row lock. Keep old/new price and compare-at, actor, optional reason, before/after version and request correlation in the audit record. An exact replay returns the same result without a second write. Persist EGP amounts as decimal strings, not floats. Storefront clients only receive a compare-at value when it is strictly above the selling price; admin can see and clear a stored comparison. The comparison field is display-only and never enters checkout, tax, order totals, or reporting arithmetic. Do not infer a previous price from a price range, wholesale cost or the old SKU value.

## Cost basis

The owner records a six-decimal EGP unit cost against an existing receipt line and session-bound evidence of type `receipt_pricing_cost`, using the private staging operation. Revisions append; no overwrite, posting, derivation from a PO unit price or deriving a unit cost from an F07 document amount. No supplier action. For batch SKUs, weight current approved costs by released quantity minus reservations on unblocked, unexpired lots. A positive-weight lot with no approved cost makes the basis unavailable. For untracked SKUs, use the cumulative approved-receipt average, weighted by received quantity, counting one current approved version per receipt line. An untracked receipt line without a recorded cost makes the whole basis unavailable; never show the costed subset as a complete average. This is a pricing input, not perpetual moving-average inventory accounting. No tracking conversion. Compare exact weighted numerator and denominator; display rounding cannot create or remove a warning.

## Tests and demonstration

Synthetic examples: a new owner SKU sets both prices before receipt evidence exists; a tracked or untracked SKU saves a below-cost price with the distinct basis and a warning; equality saves with no warning; below/equal compare-at does not appear on the storefront; clearing compare-at removes it; stale edits change nothing; a staff user cannot write even if they can edit product metadata; a retry adds no audit row; and a previously confirmed order retains its old snapshot. Test cost projection with two receipts carrying distinct amounts and quantities and with missing evidence. Show both labelled advisory bases and the no-basis case in preview data. Do not seed a real supplier or publish an invented previous price.

Separate decisions: F06 receipt/QC access and the DEP-014 owner-authored PO exception are not authorized by this delta. They require their own scope and confirmation. No grants or compatibility exceptions are included here.

## Operation contracts

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F02-API-031` | PATCH | /admin/skus/{id}/price | `{price:money,compare_at_price:money_or_null,reason?:s200_or_null}` | `CatalogPrice` — 200 |
| `F02-API-032` | PATCH | /admin/receipt-lines/{id}/pricing-cost | `{unit_cost:cost6,evidence_id:id,reason:s200}` | `ReceiptPricingCost` — 200 |
| `F14-API-043` | PATCH | /admin/prices/seed | `{sku_id:id,price:money,reason:s200}` | Retired; no route |

The historical F14 route has no live writer after this change; the existing seed marker and historical audit stay. F02-031 uses the SKU tag and the exact owner operation/permission. F02-032 requires the exact owner operation/permission and F06-005 in that same role, before mutation or replay. Its validator is `"receipt-cost-{id}-v{version}"` and version zero means no cost recorded. Receipt detail exposes the validator and amount only to the same owner scope. The private evidence staging operation F14-034 requires the same parent grants for this type. No new generic evidence read access.

Compare-at is only projected on an applicable SKU when strictly above its selling price. A product card gets it only for a one-variant product; a multi-variant card does not imply a group-wide previous price. The selected variant can show its own prior comparison on the detail page. No Flutter code changes.

## Physical schema (effective S01 overlay)

```sql
ALTER TABLE skus
  ADD compare_at_price DECIMAL(14,2) NULL,
  ADD CONSTRAINT sku_compare_at_nonnegative CHECK (compare_at_price >= 0);

CREATE TABLE receipt_pricing_costs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_line_id BIGINT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL,
  unit_cost DECIMAL(18,6) NOT NULL,
  evidence_id BIGINT UNSIGNED NOT NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(200) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY receipt_pricing_costs_line_version (receipt_line_id,version),
  FOREIGN KEY (receipt_line_id) REFERENCES receipt_lines(id) ON DELETE RESTRICT,
  FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
  FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
  CHECK (unit_cost >= 0 AND version >= 1 AND reason <> '')
) ENGINE=InnoDB;
```

A null compare-at value means none. Each append-only receipt cost version is per receipt line and currency is EGP by contract. The staging and document CHECKs each add `receipt_pricing_cost` to their existing IN list. No ledger table, production migration permission, checkout amount or historical order snapshot changes.
