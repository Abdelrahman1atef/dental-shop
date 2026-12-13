# Decision — what the catalogue lists, and the counts that describe it (DR-F02-CATALOG-001)

**Date:** 2026-12-13
**Authority:** the owner's standing instruction to settle business and product questions by research and
record the decision with its reason, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`
(2026-12-12). Nothing here spends money or commits the shop to a third party.
**Decided by:** this agent, under that instruction. Not a sentence of his, and recorded as ours.
**Closes:** the disagreement between the facets and the listing, which the storefront design surfaced.

## The problem

The facets were to count published rows that carry a price, because a count that includes a row nobody can
buy promises a product the shop does not have. The listing, meanwhile, showed every published row and marked
the unpriced ones `is_purchasable: false`. Two answers to "what is for sale", and the buyer meets the
difference as a product page with no way to buy it.

## The decision

**One population, and it is what can be bought: `publication_status = 'published'` and `current_price IS NOT
NULL`.** The listing, the grid, a product's variants and the facets all use it, so they agree by
construction rather than by two queries being kept in step. A published row with no price is not offered at
all: the shop has not decided to sell it yet, and showing it opens a product the buyer cannot put in a cart.

The alternative — listing unpriced rows and refusing them at the cart — was rejected because the refusal
already exists at the cart and the listing was the second place saying something different. A catalogue is a
promise that what is on the shelf can be bought.

## Why the count can then be trusted

Because the invariant is enforced where it could break. A published SKU cannot have its price cleared: no
write path in the tree clears `current_price` (the SKU patch does not carry it, and the pilot price write
`F14-API-043` requires a money string and refuses anything else), so the invariant holds by construction
today, and the delta says so rather than leaving it as a hope. When a price-editing operation lands, clearing
a price on a published SKU must be refused there, in the same commit as the write.

## What this does not decide

Whether an unpriced row should ever be shown as "coming soon" (it should not, until he asks for it), any
price-approval policy (F10 owns that), and the visibility of a product whose every variant is unpriced, which
follows from the rule above and answers 404 like a product that does not exist.
