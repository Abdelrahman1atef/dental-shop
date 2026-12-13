# F03 cart add publication and price refusal: controlled delta

**Authority:** The engineering agent recorded [DR-F02-PUBLISH-001](../governance/approvals/AGENT_DECISION_DR-F02-PUBLISH-001_2026-12-13.md) on 2026-12-13 under the shop owner's standing delegation of 2026-12-12. It requires an approved price before publication. Accepting a SKU that is unpublished or lacks a price was inconsistent with the existing sellability rule. This delta changes when the rule is applied; it does not invent a new restriction on what the shop may sell.

## F03-API-003: add and quantity changes

The [earlier cart delta](F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md) allowed an unpublished or unpriced SKU into a cart and returned `is_purchasable: false` with an issue. That put a product in the basket even though checkout would refuse it. `PUT /cart/items/{sku_id}` now checks the same publication and price rules as the public catalogue. An unpublished SKU returns `409 SKU_NOT_PUBLISHED`; a published SKU without a price returns `409 SKU_UNPRICED`. An unknown SKU still returns `404`. Both conflict messages are localized in Arabic and English. The catalogue already excludes an unpublished or unpriced SKU, so an open page showing it reflects an earlier catalogue state. Neither conflict changes the cart, its lines, or its ETag.

The same check applies to quantity changes on an existing line. If the product is withdrawn or loses its price after it was added, the buyer can remove the line with `F03-API-004`; they cannot change its quantity while it is unavailable. Sign-in still merges existing guest lines without rechecking publication and price: this transfers a line added while the SKU was on sale rather than adding a new product. A line that becomes unavailable stays visible with its issue, and checkout still refuses it. This also preserves any guest lines left over from before the new check.

Stock and eligibility remain indicative at add time. The write neither promises nor reserves stock. Checkout still applies its own checks. Price assent and cart preconditions are unchanged.

The S02 operation row and index record the guard, and the S02 error registry lists both localized 409 codes. The unpublished-SKU test now expects refusal rather than a successful unavailable line. The checkout regression adds a published SKU, withdraws it, and verifies that checkout blocks the quote. No seed or schema changes.
