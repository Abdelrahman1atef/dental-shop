# Decision — publishing a product (DR-F02-PUBLISH-001)

**Date:** 2026-12-13
**Authority:** the owner's standing instruction to settle business and product questions by research and
record the decision with its reason, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`
(2026-12-12). Nothing here spends money or commits the shop to a third party.
**Closes:** the question `F02-API-016` left open, since the operation was approved in S02 with no route and
no controller, and the only published rows in the tree were the seed batch.

## The lifecycle

`draft -> review -> published`, with `disabled` as the exit an unpublish takes. S02 declares both edges and
they ship together: `F02-API-015` submit-review and `F02-API-016` publish. A publish-only implementation
would have refused every SKU in the tree, because nothing could reach `review`.

**Why review is its own step.** It keeps a half-finished draft one deliberate action away from the
storefront rather than one click, and it is where the shop says "this is ready to be judged" without
saying "buy it".

## What publish requires

| Condition | State | Why |
|---|---|---|
| Approved price (`skus.current_price` not null) | Enforced | A product with no price cannot be sold, and the storefront would show a broken row. |
| At least one image | Enforced | The storefront is a grid of pictures; a product without one is invisible in practice. |
| Publishing authority (DG-01) | Owner | The decision to put something in front of a buyer is the owner's, and only the owner role holds the code. |
| Legal and QC document approval | **Not assessed** | The operation that would record it, `F02-API-019`, has no route and no controller. Whether any item in the catalogue needs registration is an open question for the owner, not something this document settles. |
| Restricted-product eligibility (DG-06) | **Not assessed** | `F02-API-024` and `F02-API-025` have no routes either. |

The two unassessed gates are written into the audit row of every publish as `not_assessed`, next to the
gates that are satisfied. They are not treated as passed, and they are not silently dropped: the record
says which questions were asked and which could not be answered yet. A field that shows them at the moment
of publishing belongs in the response DTO, which is a contract change and lands with the registry pass
rather than being invented here.

## The last image

Publish requires an image, so the rule is held as an invariant rather than a one-time check: unlinking the
last image of a published product is refused, and the owner unpublishes first if he wants a product
stripped. The alternative, letting the last image go and showing a pictureless product, produces a state
that appears a month after launch and cannot be told apart from a mistake.

## What this does not decide

Unpublishing (`F02-API-017`, still unrouted), document approval (`F02-API-019`), eligibility rules
(`F02-API-024/025`), and whether any catalogue item needs regulatory registration, which is the owner's
answer to give.
