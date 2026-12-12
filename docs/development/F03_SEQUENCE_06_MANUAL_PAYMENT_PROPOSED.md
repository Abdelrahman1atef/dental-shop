# Sequence 6 — F03/F04 cart, checkout and orders on the manual payment path

**Status:** design proposal, revised after review. Nothing here is implemented.
**Supersedes in part:** `docs/development/F03_SEQUENCE_06_PREREQUISITES_PROPOSED.md`.

**Authority:** the operation identifiers in section 5 are declared here as a controlled delta under DR-PRC-PAY-001 (the manual payment path), DR-PAY-COD-001 and DR-PAY-COD-002 (cash on delivery and the refused delivery), DR-NOTIFY-001 (his confirmation), DR-REF-001 and DR-CONTENT-001 (the storefront text), DR-SEED-001 and DR-SEED-003 (the pilot price edit). This document is the overlay the index check reads for them.

## 1. What the owner decided

| His answer | Record | What it settles here |
|---|---|---|
| Countries and regions are switches; a country not opened does not appear for the customer | items 10 and 13, DR-DLV-001, DR-DLV-002 | Coverage is admin data. `GET /checkout/delivery-areas` reads it. Egypt first; no region named yet. |
| Shipping left empty for now | item 13, DR-DLV-002 | `shipping_amount` stays null, never zero. |
| InstaPay and Vodafone Cash, the customer chooses, sees the number, sends a screenshot | item 14, DR-PAY-MANUAL-001 | Manual method, two named options, a destination he enters. The screenshot is a claim, never proof. |
| WhatsApp only, no API; the order reaches him with the number, he contacts the customer and confirms | item 12, DR-NOTIFY-001 | No outbound message. His confirmation is the only exit from the waiting state. |
| Refund policy is words he sets in admin | item 11, DR-REF-001 | One editable text, no rules engine. |
| One plain block per payment option; the catalogue is seed data | items 15 and 16, DR-CONTENT-001 | Editable blocks, and a seeded catalogue with prices. |

## 2. What changed since the prerequisite boundary

`F03_SEQUENCE_06_PREREQUISITES_PROPOSED.md` refused the whole sequence. Delivery areas, the payment path and the notification half are now answered; operating hours (F03-API-006, DEP-021) stays refused and is not read or published here.

## 3. The price question, corrected

The first draft of this document argued from *"No formula/posting or F10 price use"* as though it were DG-05's registered text. It is not. It is a gloss in the integrated design's gate table (`docs/development/F07_F06_INTEGRATED_DESIGN_PROPOSED.md` line 255). DG-05's registered text is the order-contribution and success calculation: cost allocation, contribution, margin and reporting, verified formulas and rounding, BUILD-BLOCKING for reporting calculations. **Quantity times a seeded price at checkout is none of those**, so DG-05 does not block stages 3 to 5.

Two facts replace that argument, and both are narrower:

- **Only four F10 operations are cost-dependent.** `F10-API-003`, `004`, `005` and `007` need a cost proof or a cost snapshot. `F10-API-001` and `002` are reads and `006` is a reject. The blanket "F10 price use" reading was wrong in both directions.
- **The gate that does apply is the price projection invariant.** S01 line 1868 requires *"one current price projection matching activated history, no backdated rewrite"*, and `F10-API-007` is the only writer of `skus.current_price` (S01 line 283). Seeding that column creates a customer-facing price with no approval record and no history behind it.

**The choice, made and stated rather than hidden.** Two ways out: seed a matching activated `PriceChange` row so the invariant is literally true, or restate the invariant for seeded SKUs. This design takes the second. Fabricating activated price rows for demo data would manufacture approval records that never happened, and an honest recorded deviation is better than a false history. His seed instruction (item 16) is the authority: for SKUs created by seed, `current_price` is set by the seed and is the price of record, and the first change to it goes through F10 with a real approval. That deviation is recorded here as an accepted delta for seeded SKUs only, and it is what a reviewer should check rather than assume.

## 4. The gap the price question was hiding: which SKUs may a cart hold

A SKU starts as a draft and `current_price` starts null. Publication is DG-01, still open. So one of three must be true before a cart can hold anything:

1. the demo SKUs are published, which opens DG-01; or
2. the cart ignores SKU state, which is a publication hole dressed as a demo; or
3. stages 3 to 5 cannot be exercised at all.

`is_purchasable` exists in the approved cart DTOs with nothing in the documents defining what makes a SKU purchasable. **This is the owner's to answer**, and it has been put to him: whether seeded prices are the shop's approved prices, and whether seeded products may be visible and buyable before the publication question is decided. Stages 3 to 5 wait for that answer. Stages 1 and 2 do not.

## 5. Contract delta — seven operation IDs, and the index debt they carry

| Operation | Method and path | What it does | Authorized by |
|---|---|---|---|
| `F03-API-009` | `POST /orders/{id}/payment-proof` | The customer uploads the transfer screenshot for their own order: one image, size and type checked, stored privately. | item 14 |
| `F04-API-020` | `POST /admin/orders/{id}/confirm` | His confirmation, the only exit from `awaiting_customer_confirmation`. Owner-only, audited, idempotent. | item 12 |
| `F04-API-021` | `GET /admin/orders/{id}/payment-proof/content` | Admin-only read of the stored screenshot. The customer sees their own upload in the order detail they already have (`F04-API-002`), so this needs no eighth identifier. | item 14 |
| `F14-API-039` | `GET /admin/delivery-coverage` | The country and region tree with its switches. | item 10 |
| `F14-API-040` | `PUT /admin/delivery-coverage` | Replaces the tree under an ETag, one audit event per changed switch. | item 10 |
| `F14-API-041` | `GET /admin/settings/storefront-text` | The two payment blocks and the refund text. | items 11 and 15 |
| `F14-API-042` | `PATCH /admin/settings/storefront-text` | Writes one block under an ETag. | items 11 and 15 |

`F03-API-007` gains `payment_options` and a null `shipping_amount` in its response.

**The debt this creates, stated so it is paid rather than inherited.** These seven, plus `F14-API-037` and `F14-API-038` from the tax work, owe index rows in `docs/architecture/api-operation-index.json` and paths in `docs/architecture/openapi-draft.json`. `docs/audit/test_openapi_coverage.py` carries a hardcoded operation set, so nine identifiers need it extended rather than silently passing. That is a follow-up PR of its own, before stage 1 merges, not something to leave owed.

## 6. Data model

- `delivery_countries`, `delivery_regions`: code, names, `is_open`, sort, version, `updated_by`. Egypt seeded open (DR-DLV-002), no region seeded. Regions optional, so a country with no region row is delivered to as a whole.
- `payment_options`: `code` (`instapay`, `vodafone_cash`), `destination`, `instructions`, `is_enabled`. Seeded with both codes and empty destinations: an option with no destination is not shown.
- `storefront_texts`: `refund_policy`, version, `updated_by`. Its own table, because `admin_settings` has a key CHECK that keeps it the tax setting alone.
- `orders`, `order_lines`, `order_payment_proofs`. `shipping_amount` nullable. `order_lines` carries the approved `last_seen_unit_price`.
- Catalogue seed data: products, SKUs and prices as first-class seed rows, with the deviation in section 3.

## 7. Order lifecycle

```
awaiting_customer_confirmation --(F04-API-020, owner only)--> confirmed
awaiting_customer_confirmation --(F04-API-012, admin cancel)--> cancelled
```

The proof upload does not move the order: it attaches evidence. **Cancel inherits DG-02**, which the first draft of this document failed to mention: `F04-API-012` is not buildable as a plain state change until the cancellation and refund policy question is answered, so the cancel edge in stage 5 ships as a refused path with a named reason rather than a silent one.

## 8. Stages, one PR in review at a time

| Stage | Scope | Notes |
|---|---|---|
| 1 | Delivery coverage: `F14-API-039`/`040`, switches, `GET /checkout/delivery-areas` reading them | Buildable now. Started. |
| 2 | Storefront text: `F14-API-041`/`042`, customer-visible blocks | Buildable now. |
| 3 | Cart `F03-API-001` to `004` | Needs section 4's answer. Carries BR-011 and FR-ORD-007: explicit buyer assent to a changed cart price before confirming, and `cart_lines.last_seen_unit_price` on every line. |
| 4 | Preview `F03-API-007`, place `F03-API-008`, proof `F03-API-009` | Needs section 4's answer. Assent is enforced here, not only in the cart. |
| 5 | Admin order view `F04-API-010`/`011`, confirm `020`, proof read `021` | Needs section 4's answer. Cancel is gated by DG-02 as section 7 says. |

Every stage: unit, MySQL integration and smoke, its own branch, its own PR, reviewed before merge.

## 9. Research input for the checkout stage

The receipt-in-order flow is the one worth taking, because it replaces the WhatsApp step with something that survives: the upload lives on the order, the order stays pending until staff confirm, the form appears only on an unconfirmed manual-transfer order, and the receipt is visible to the customer and to the team and to nobody else. Those stores accept up to three files; this design takes one, because his words are "يبعت اسرين شوت منها" and one image is what he described. Widening it to a few files is a change to item 14 rather than a detail of it. That matches item 14 and the design's own rule that the screenshot is a claim, not proof.

Also worth taking, as text he writes rather than as code: the plain-language returns rules (unopened within a window, opened consumables excluded unless damaged or wrong, damage reported with a photo), a delivery promise per governorate once he prices shipping, a stock-honesty line on the product page, and a minimum remaining shelf life stated on everything shipped.

Left out, with reasons: a free-delivery threshold needs a shipping rule he has not set; equipment over a weight having its delivery confirmed by phone needs a rate model; a category price index and a quote-by-spreadsheet flow are catalogue and sales scope, not this sequence; and a single alphabetical grid of thousands of SKUs is the pattern to avoid, not to copy.

## 10. What this does not authorize

No publication (DG-01), no promotions (DG-04), no price formula or posting (DG-05), no eligibility rules (DG-06), no provider integration or payment record (DEP-006), no COD (DEP-007), no refunds (DEP-011), no cancellation policy (DG-02), no amendments (DEP-024), no reorder (DEP-025), no operating hours (DEP-021).

It claims no separation of duties: the confirmation is owner-only and he is the only admin (item 9), so it is not a second-approver control. And it designs no coverage-failure experience: DG-03's second half, what a customer sees when their address is not covered, stays open.

## 11. The operation index for this delta

The index check reads this document as the overlay for every identifier below, and each line names the decision row that authorizes it.

### The one controlled change to an approved row: `F03-API-005` audience

`F03-API-005` `GET /checkout/delivery-areas` is approved in S02 as a customer-audience read (`C; -`). This delta declares it **public** (`P; -`), and the index therefore carries this document as its overlay instead of the S02 table.

- **What changes:** the audience only. Same method, same path, same response shape, same rule that only switched-on places are returned.
- **Why:** the country selector has to work before a customer signs in, and the answer carries no personal data — it is the list of places the owner switched on, nothing else.
- **Authority:** FR-ACC-002 and the coverage decision itself (DR-DLV-001, DR-DLV-003). It is not a product decision and does not need one: no customer data is read or returned, and no gate is opened.
- **How it is reversed:** move the route inside the customer-authentication group, change the record's flags back to `C; -`, and drop the `controlledSource` so the S02 row governs again. One route line and one index record, no schema and no data.

| Operation | Method and path | Decision |
|---|---|---|
| `F03-API-005` | `GET /checkout/delivery-areas` | DR-DLV-001, DR-DLV-003 |
| `F03-API-009` | `POST /orders/{id}/payment-proof` | DR-PAY-MANUAL-001 |
| `F04-API-020` | `POST /admin/orders/{id}/confirm` | DR-NOTIFY-001 |
| `F04-API-021` | `GET /admin/orders/{id}/payment-proof/content` | DR-PAY-MANUAL-001 |
| `F04-API-022` | `POST /admin/orders/{id}/mark-collected` | DR-PAY-COD-001 |
| `F04-API-023` | `POST /admin/orders/{id}/return-received` | DR-PAY-COD-002 |
| `F14-API-039` | `GET /admin/delivery-coverage` | DR-DLV-001, DR-DLV-003 |
| `F14-API-040` | `PUT /admin/delivery-coverage` | DR-DLV-001, DR-DLV-003 |
| `F14-API-041` | `GET /admin/settings/storefront-text` | DR-REF-001, DR-CONTENT-001 |
| `F14-API-042` | `PATCH /admin/settings/storefront-text` | DR-REF-001, DR-CONTENT-001 |
| `F14-API-043` | `PATCH /admin/prices/seed` | DR-SEED-001, DR-SEED-003 |
