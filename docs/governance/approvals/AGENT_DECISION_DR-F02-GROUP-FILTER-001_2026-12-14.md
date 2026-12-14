# Decision — filtering a SKU list by product group (DR-F02-GROUP-FILTER-001)

**Date:** 2026-12-14
**Authority:** recorded by the implementation agent under the owner's direction to continue building. The
owner has not reviewed this delta; it is reversible and lives in the repo.
**Closes:** the gap that a SKU can be placed in a product group and no operation can list that group.

## The gap

`product_group_id` is on `AdminSku` (`02_API_Design_and_Rules_APPROVED.md:101`) and on `Sku` (`:97`). It is
accepted on create `F02-API-013` (`:295`) and on `F02-API-014` (`:296`), validated against `products`
(`backend/app/Catalog/DraftCatalogController.php:806`) and projected back (`:872`).

No list operation can filter by it. `F02-API-011` (`:293`) accepts `{category_id, publication_status,
search, sort_by}`; the backend's `skus()` accepts exactly those plus `sort_direction`, `page` and
`per_page` and rejects anything else. `F02-API-002` (`:280`), `F02-API-027` (`:282`) and `F02-API-030`
(`:285`) carry no group filter either. The only read that resolves a group is `F02-API-028`
`GET /catalog/products/{id}` (`backend/app/Catalog/PublicCatalogController.php:281`), which is public and
serves only published, priced variants.

So an admin can put a SKU in a group and cannot then see what else is in it, and a draft or disabled
sibling is unreachable from any surface at all.

## The delta

One optional filter on an existing operation, no new operation and no new permission code:

`F02-API-011 GET /admin/skus` gains `product_group_id?:id`, validated by the same shape the write side
already uses (`[1-9][0-9]{0,19}`, `DraftCatalogController.php:692`). It narrows the rows the caller may
already list; it does not address a different population.

How a value that resolves to nothing is answered, in exactly two cases:

- A value that does not match the id shape answers `422` in the operation's existing validation shape. It is
  not an id at all, and a filter is not a resource lookup.
- A well-formed id for a group that does not exist, or for a group whose rows the caller may not see,
  answers an empty list. The two answers are deliberately the same: a filter that tells them apart is a way
  to probe which groups exist.
- Ordering is the existing `sort_by` / `sort_direction`. No new sort keys.

**Not proposed:** the same filter on `F02-API-002`, `F02-API-027` or `F02-API-030`. The storefront already
answers "what else is in this product" through `F02-API-028`, which returns the product with its `variants`
in one answer, and every listed row carries `product_group_id` so a client can group a page without a
second call (`:280`). Adding a filter there would be a second way to ask the same question.

## The authorization consequence, stated as part of the delta

**A new filter on a list operation is a new way to ask for rows.** It must not become a new way to see
them. The filter is applied inside the query `F02-API-011` already runs under the caller's grant, and the
projection is the one that operation already applies: media only under `F02-API-026` and evidence only
under `F14-API-023` (`DraftCatalogController.php:158` region). The filter narrows the row set and touches
neither the grant check nor the projection.

That is a claim about code, so it ships with a test rather than a promise, and the test is part of this
delta, not a follow-up:

1. **The filter cannot return a row the unfiltered call would not return.** For one caller, take the
   unfiltered page set, then the filtered set for every group id in it; the second must be a subset of the
   first, row for row, including the projected media and evidence arrays.
2. **The filter cannot widen the projection.** A caller without `F02-API-026` gets rows whose `images` are
   empty whether or not the filter is present; the same for `F14-API-023` and `documents`.
3. **The filter cannot escape the grant.** A caller without `F02-API-011` is refused exactly as today, with
   or without the parameter.
4. **The parameter is not a wildcard.** An unparsable value is `422`; an unknown id is an empty list; no
   value means no filter, which is today's behaviour unchanged.

## Why the admin needs it

The product form can put a SKU in a group and then cannot show what the group holds, so grouping is a field
with no visible consequence: the reader sets it and nothing on the screen changes. A sibling list is the
only thing that makes the field mean something, and the admin is the only surface where a draft sibling
exists to be seen.

## What this does not decide

- Whether a group has an editable name, a shared image, or its own publication state. `products` exists as
  a table and this delta reads nothing from it but the id.
- Whether a SKU may change group after publication, and what that does to a published sibling list.
- Whether the storefront should ever show siblings. That is `F02-API-028`'s answer already and is not
  reopened here.

## Correction — 2026-12-14, the second half of test 4

The sentence above says a group "whose rows the caller may not see" answers the same empty list as an
unknown id. `F02-API-011` has no row-level visibility: the grant gates the media and evidence columns, not
the rows, so every caller holding `F02-API-011` sees every SKU row. There is no caller-specific row set for
that phrase to describe, and leaving it standing would read as a requirement the code meets when nothing
implements it.

What the tests pin instead, without changing this delta: an unknown id and a real group with no SKU answer
the same empty list, so the filter cannot be used to probe which groups exist. If row-level visibility is
wanted on this operation, it is its own decision with its own grant, not a case of this one.
