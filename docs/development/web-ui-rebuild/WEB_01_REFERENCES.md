# WEB-01 · Revision 2 visual review

[Current implementation and phase authorization](WEB_DELIVERY.md) supersede earlier holds and font references. Original evidence remains dated to its baseline.

17 December 2026 · 48 standalone SVG compositions · synthetic data · awaiting owner review

Use each row to compare the same task across widths and reading directions. Both palettes are proposals. Font rendering depends on the viewer's installed fonts. The first two studies remain available in the [sizing audit](WEB_01_AUDIT.md).

|Task and theme|390 Arabic|390 English|1440 Arabic|1440 English|
|---|---|---|---|---|
|Home · light|[AR 390](references/home-390-ar-light.svg)|[EN 390](references/home-390-en-light.svg)|[AR 1440](references/home-1440-ar-light.svg)|[EN 1440](references/home-1440-en-light.svg)|
|Home · dark|[AR 390](references/home-390-ar-dark.svg)|[EN 390](references/home-390-en-dark.svg)|[AR 1440](references/home-1440-ar-dark.svg)|[EN 1440](references/home-1440-en-dark.svg)|
|Catalogue · light|[AR 390](references/catalogue-390-ar-light.svg)|[EN 390](references/catalogue-390-en-light.svg)|[AR 1440](references/catalogue-1440-ar-light.svg)|[EN 1440](references/catalogue-1440-en-light.svg)|
|Catalogue · dark|[AR 390](references/catalogue-390-ar-dark.svg)|[EN 390](references/catalogue-390-en-dark.svg)|[AR 1440](references/catalogue-1440-ar-dark.svg)|[EN 1440](references/catalogue-1440-en-dark.svg)|
|Product · light|[AR 390](references/product-390-ar-light.svg)|[EN 390](references/product-390-en-light.svg)|[AR 1440](references/product-1440-ar-light.svg)|[EN 1440](references/product-1440-en-light.svg)|
|Product · dark|[AR 390](references/product-390-ar-dark.svg)|[EN 390](references/product-390-en-dark.svg)|[AR 1440](references/product-1440-ar-dark.svg)|[EN 1440](references/product-1440-en-dark.svg)|
|Checkout · light|[AR 390](references/checkout-390-ar-light.svg)|[EN 390](references/checkout-390-en-light.svg)|[AR 1440](references/checkout-1440-ar-light.svg)|[EN 1440](references/checkout-1440-en-light.svg)|
|Checkout · dark|[AR 390](references/checkout-390-ar-dark.svg)|[EN 390](references/checkout-390-en-dark.svg)|[AR 1440](references/checkout-1440-ar-dark.svg)|[EN 1440](references/checkout-1440-en-dark.svg)|
|Orders · light|[AR 390](references/orders-390-ar-light.svg)|[EN 390](references/orders-390-en-light.svg)|[AR 1440](references/orders-1440-ar-light.svg)|[EN 1440](references/orders-1440-en-light.svg)|
|Orders · dark|[AR 390](references/orders-390-ar-dark.svg)|[EN 390](references/orders-390-en-dark.svg)|[AR 1440](references/orders-1440-ar-dark.svg)|[EN 1440](references/orders-1440-en-dark.svg)|
|Coverage · light|[AR 390](references/coverage-390-ar-light.svg)|[EN 390](references/coverage-390-en-light.svg)|[AR 1440](references/coverage-1440-ar-light.svg)|[EN 1440](references/coverage-1440-en-light.svg)|
|Coverage · dark|[AR 390](references/coverage-390-ar-dark.svg)|[EN 390](references/coverage-390-en-dark.svg)|[AR 1440](references/coverage-1440-ar-dark.svg)|[EN 1440](references/coverage-1440-en-dark.svg)|

## Decisions to review

1. Keep two columns on phones with separate shade, pack and price lines. The desktop catalogue uses the draft 216px rail. Confirm whether to keep this layout when the two draft owners reconcile their work.
2. Use 44px form controls and 36px desktop row actions. The phone order list proposes one compact block per order with a 44px action. This departs from the scrollable table preference in the design gate. Keep the semantic table and labelled scroll fallback until equivalent field association and keyboard behavior are verified.
3. Review the light navy and teal direction alongside the dark surfaces and brighter action color. These are static samples only. No preference, default theme or persistence decision is implied.

## Source boundaries

|Design unit|Existing controller|What the composition tests|
|---|---|---|
|CW08–11|HomePage|Order by code, quantity, discovery and popular items. Keep localized storefront text and the existing quick-order flow.|
|CW12–15|CatalogPage|Restorative filter, sort, availability and mixed codes. The unavailable SKU remains visible. Preserve #363 state coverage and #364 facet cancellation. No new brand endpoint.|
|CW16–18|ProductPage|Shade and unit sample with one selected combination. The API determines which axes exist. Keep the axis-free purchase path.|
|CW29–36|CheckoutPage|Signed-in preview with COD, per-order address and server totals. Delivery is illustrative. Keep preview invalidation, other authorized payment options and proof recovery. UX-001 remains open.|
|AW15|OrdersPanel|Navigation subset, filters and detail entry. Retain all seven fields, pagination and grant checks. No new status transition.|
|AW32|DeliveryCoveragePanel|Existing country and region controls with failed save and retained edits. F14-API-039 read and F14-API-040 write permissions remain independent. No retry automation.|

Views are representative sections. They omit some navigation, data rows, pagination and alternate states. Use the screen indexes and operation matrix for actual behavior. The simplified wordmark and pack illustrations are placeholders. No design authorizes a new action, data model or permission.

## Automated evidence

Checked all 48 filenames, SVG parsing, allowed elements, locale and width, Arabic text direction, panel bounds and product illustration envelopes. Sampled 1,396 main-layout text nodes against their background fills. Lowest contrast was 4.56 to 1. Windows GDI Arial fallback widths found no enclosing-box overflow or same-baseline text overlap. This excludes illustration labels and does not establish actual Inter/Cairo shaping, vertical text fit, zoom, responsive reflow, focus, interaction or WCAG conformance. No browser, screenshots or rendered visual review.

Reviewer and decision pending. Record requested revisions and owner sign-off in [DESIGN_SYSTEM](DESIGN_SYSTEM.md). See the current delivery report for subsequent implementation.
