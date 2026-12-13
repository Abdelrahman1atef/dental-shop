# Controlled delta — the counts a listing needs (F02-API-030, and a pack filter on F02-API-002)

**Status:** proposed, implemented.
**Decision:** DR-F02-CATALOG-001 (this delta, below).

## Why it exists

The storefront design puts a count beside every speciality ("٤ أصناف · ٢٢ كودًا") and filters the listing
by pack size. Neither could be answered from the contract: the categories projection carries no counts, and
the listing has no pack filter, so a client could only filter the page it was holding, which lies past one
page.

## The operation

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F02-API-030` | GET | /catalog/facets | `{}` | `Facets` — 200 |

`Facets` is `{categories: [{id, parent_id, name_ar, name_en, active, version, product_count, sku_count}],
packs: [{pack_variant, sku_count}]}`.

**One population for both answers: a row counts when `publication_status = 'published'` and
`current_price IS NOT NULL`.** That is the rule the catalogue already uses for `is_purchasable`, and it is
the point of the whole thing: a count that includes an unpublished or unpriced row promises a product the
shop cannot sell, and the buyer finds an empty shelf behind the number.

`product_count` counts the **product groups** with at least one such SKU, because the storefront's grid is a
grid of products (`F02-API-027` reads the products table); `sku_count` counts the codes, which is what a
buyer actually chooses between. **A SKU with no product group counts as its own product**: the grid has no
other way to show it, and `count(distinct product_group_id)` drops a NULL without saying so, which would
count codes the grid cannot reach. An active category with nothing to sell answers `0` rather than being
omitted: a speciality that exists and is empty is a fact the shop may want to show.

`packs` carries the pack lines and their code counts, and it is the same set the new `pack_variant` filter
accepts, so a facet can never offer a value the filter refuses or hide one it accepts.

## The listing now shows what the counts count

DR-F02-CATALOG-001 settles it: `F02-API-002`, `F02-API-027`, `F02-API-028` and the facets share one population,
published and priced. Before this, the listing showed every published row and marked the unpriced ones
`is_purchasable: false`, so the buyer met the disagreement between the counts and the listing as a product
page with no way to buy it. **The count and the destination now agree because the destination changed, not the
number.** A published row with no price is not offered at all.

**And the invariant is closed where it could break.** A published SKU cannot have its price cleared. No write
path in the tree clears `current_price` — the SKU patch does not carry the field, and the pilot price write
`F14-API-043` requires a money string — so it holds by construction today, and the decision record says that
when a price-editing operation lands, refusing to clear a published SKU's price is part of that commit.
`F02PublishMySqlTest::test_a_published_sku_cannot_have_its_price_cleared` is what holds it: three ways of
sending no price at the pilot edit, a real price accepted on the same row, and the catalogue write refusing the
field outright. A writer added later that accepts a null fails that test rather than emptying a shelf price.

**`is_purchasable` and `price_from` stay in the DTOs.** They are unreachable in a listing today, and that is not
the same as wrong: `is_purchasable` is the honest state of a row wherever a row is read, and it is where a
price-on-request path would attach, which is a real pattern in this trade and a plausible next request. The
storefront's `!is_purchasable` branches stay for the same reason, with a comment saying when they can fire,
rather than being deleted as dead code that a later feature would have to rediscover.

## The change to an approved row

`F02-API-002` (`GET /catalog/skus`) gains `pack_variant?:s180` and `code?:s80` in its request. It runs in SQL, before the
page is cut, for the same reason the `in-stock` filter does: filtering the page in hand would answer a
different question from the one the buyer asked, and `total` would describe a set the caller never sees.

## The exact code filter

`F02-API-002` also gains `code?:s80`: an equality on `sku_code`, case-insensitive, applied in SQL before the page is
cut. The quick-order panel asks for a code rather than searching for one, and it cannot do that honestly on `search`,
which is a LIKE over the names, the brand and the code: a short code such as `A2` matches every composite in that
shade, and the exact match can sit on a later page while the panel tells the buyer no such item exists. Equality is
the only shape that answers "does this code exist" rather than "what looks like this code". The filter combines with
the rest of the request the way `pack_variant` does, so a code inside a category or a pack filter still answers for
that code.

## What this does not decide

Price-range or brand facets (the design does not ask for them yet, and each is a row here rather than a new
endpoint), per-category counts of anything other than published and priced rows, and any cache lifetime
beyond the sixty seconds this answers with.
