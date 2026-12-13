# F03 cart add refusal: controlled delta

Applies to `F03-API-003 PUT /cart/items/{sku_id}`. This changes when the existing publication and price rules are checked, without changing what a buyer is allowed to buy.

Previously the cart accepted an unpublished or unpriced SKU and returned a line with `is_purchasable: false` and an issue. The cart looked like it contained a product the customer could buy, even though checkout would refuse it. The write now uses the public catalogue's publication and price rules: an unpublished SKU returns `409 SKU_NOT_PUBLISHED`; a published SKU with no price returns `409 SKU_UNPRICED`. Neither refusal changes the cart, its lines or its version. An unknown SKU remains `404`.

Stock and eligibility remain indicative at add time. This write neither promises stock nor reserves it. Checkout retains its own stock checks and still catches a product that becomes unavailable after it was added. Existing lines can still be removed, and price assent and cart preconditions stay unchanged.

The S02 operation row and index record the guard, and the S02 error registry lists both localized 409 codes. The unpublished-SKU test now expects refusal rather than a successful unavailable line. A separate checkout case adds a published SKU, withdraws it and verifies that checkout still blocks the quote. No seed or schema changes.
