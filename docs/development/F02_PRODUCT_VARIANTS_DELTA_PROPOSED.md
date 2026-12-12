# F02 product variants: declared contract delta

## Authority

- The owner approved product options on 2026-12-12 at 22:54 EET, WhatsApp message
  `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDc2MjcwQ0Y4MzkyQjhBREZENgA=`, in his
  words: "اه خلصه الوقتى مع باقى الشغل".
- Why he wants them, the same evening at 22:52 EET, message
  `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMEMxQTM0MDhGRTQ3Q0U0ODUwNwA=`, in his
  words: "seed دا مجرد حاجه ليه انا عشان اشوف ال تصميم و اجرب كل ال feature بتاع انواع المنتجات زى المنتج ليه احجام ولا لا نوع المنتج ليه لون ولا لا نفس الافكااااار دى"

A product may have options, a size or a colour, with one SKU per combination. Until now the schema
had no grouping at all: `skus` was the only sellable unit, `shade` and
`pack_variant` were free text on the SKU, and no table, column or DTO linked two
SKUs as the same product.

This document is the delta. `docs/01_Database_Design_and_Rules_PROPOSED.md` is
hash-pinned by `docs/audit/validate_foundation.py` (line 13), so the schema
change is recorded here rather than edited into the pinned document.

## What changes

**Schema, added by migration in the implementation step:**

- `products`: `id`, `created_at`, `updated_at`, `category_id` (FK, restrict),
  `name_ar` s255, `name_en` s255, `description_ar` text null, `description_en`
  text null, `brand` s120 null, `version`. Index `I(category_id,id)`. A product
  carries no price and no stock: both stay the SKUs' answers.
- `skus.product_group_id`: `BIGINT UNSIGNED NULL` FK to `products`, restrict.
  Null is lawful and means "this SKU is its own product", which is every SKU the
  seed writes today. Index `I(product_group_id,publication_status,id)`.
- `sku_option_values`: `id`, `created_at`, `updated_at`, `sku_id` (FK, cascade),
  `option_code` s40, `option_name_ar` s80, `option_name_en` s80, `value_ar` s80,
  `value_en` s80, `sort_order`, `version`. `U(sku_id,option_code)` so one SKU
  holds at most one value per axis. No rows means no options.

**How the product's derived fields are decided** (stated here because a product
holds no price and no stock of its own, and any-versus-all decides what a grid
card's buy button does): every field is the product's published variants read
together. `is_purchasable` is true when at least one published variant is
purchasable; `in_stock` is true when at least one purchasable variant is in
stock; `eligibility_status` is the most permissive of those variants in the order
`eligible`, `sign_in_required`, `unknown`, `ineligible`; `variant_count` is the
number of published variants, the same set the detail returns; `price_from` and
`price_to` are the range over the purchasable variants, null when none is
purchasable. A product with nothing purchasable has no `price_from`, so it sorts
last under `sort_by=price_from` rather than first, which is what MySQL would do
with a null by default. None of these is a new rule: each is the SKU's own
answer, read across the group.

**Contract, in `docs/02_API_Design_and_Rules_APPROVED.md`:**

- New `Product` DTO and new `OptionValue` DTO.
- `Sku` and `AdminSku` gain `product_group_id` and `option_values`.
- F02-API-002 gains a `product_group_id` filter and its guard text now says every
  row carries the grouping so a client can group without a second call.
- F02-API-013 and F02-API-014 gain `product_group_id` and `option_values`, with
  PATCH semantics spelled out: an absent `option_values` keeps the stored rows,
  an explicit empty array clears them.
- Two new rows: `F02-API-027 GET /catalog/products` (public list, one row per
  product, `variants` omitted) and `F02-API-028 GET /catalog/products/{id}`
  (public detail, the product with its `variants` in one answer).

**Gate pins, because the gate counts operations:**

- `docs/audit/validate_foundation.py`: 275 → 277 source operations.
- `docs/audit/test_openapi_coverage.py`: 304 → 306 records.

## Why the list stays SKU-shaped and the grid does not

F02-API-002 keeps returning `L(Sku)` and each row now carries
`product_group_id`; the browsing grid reads **F02-API-027**, which is
product-shaped. The reason is that a grid card is a product (one name, one price
range, one stock answer) while the cart, the order and the stock all speak SKU.
Giving the grid its own product-shaped read keeps both honest and leaves nothing
for a screen to discover at runtime: the grid calls 027, the product page calls
028, and anything that needs to resolve a SKU back to its product uses the field
on the SKU.

## What does not change

Cart, checkout, order, stock, reservation and pricing. Every line still points
at a SKU, so a combination is a SKU and nothing downstream moves.

## How to reverse it

Drop `sku_option_values`, drop `skus.product_group_id`, drop `products`, restore
the two gate pins to 275 and 304, and remove the `Product` and `OptionValue`
DTOs plus the two F02-API-027/028 rows and the added fields. No existing row
loses a value: the new columns are nullable and the new tables are additive.

## Not in this step

The migration, the seed and the product page. The migration and its tests land
with the seed step, the screens after that.
