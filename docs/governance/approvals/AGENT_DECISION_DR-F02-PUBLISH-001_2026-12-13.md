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
| Legal and QC document approval | **Waived by the owner** | The operation that would record it, `F02-API-019`, has no route and no controller. His position (2026-12-13 09:11, `ingressevent-01M9Q3VK7C0EZW2EG5MW1557JH`, an attachment: the record carries the attachment marker and no transcript, so what follows is our account of it, not his words): sourcing and the documentation behind it are the shop owner's responsibility and outside what the system verifies. Asked again, he dropped the record too (09:15, `ingressevent-01M9Q42GA8655W974KZGEVZZ19`): "خلاص فكك منه كدا كدا هبقا عارف من الموردين ايه المنتجات الى هينشروها عندى". The supplier relationship already tells him what is being listed, and a stored record of an unassessed gate buys him nothing. |
| Restricted-product eligibility (DG-06) | **Waived by the owner**, on the same decision | `F02-API-024` and `F02-API-025` have no routes either, and the same reasoning applies. |

## What the code enforces, and what the record carries

Publish requires an approved price, at least one image, and the owner's own authority, which is the
account holding the code. That is the whole condition. The audit row records who published, when and why,
which is ordinary and costs nothing.

**The gates are not in the response or in the audit row.** They were considered, the operations that would
satisfy them do not exist, and the owner waived them in the sentence quoted in the table above. This
record is where that waiver lives: without it, the code would contradict S02 line 296 with nothing to
show why, and the next reader would take it for an oversight.

**This record must never be read as saying the gates were assessed and passed.** They were not assessed.
Publishing proceeds on his decision that sourcing and its documentation sit outside the system.

## The last image

Publish requires an image, so the rule is held as an invariant rather than a one-time check: unlinking the
last image of a published product is refused, and the owner unpublishes first if he wants a product
stripped. The alternative, letting the last image go and showing a pictureless product, produces a state
that appears a month after launch and cannot be told apart from a mistake.

## What the record must never say

That the legal and eligibility gates were assessed and passed. They were not assessed. Publishing proceeds
because the owner placed sourcing and its documentation outside the system, and that is the reason on
record.

## What this does not decide

Unpublishing (`F02-API-017`, still unrouted), document approval (`F02-API-019`), eligibility rules
(`F02-API-024/025`), and whether any catalogue item needs regulatory registration, which is the owner's
answer to give.
