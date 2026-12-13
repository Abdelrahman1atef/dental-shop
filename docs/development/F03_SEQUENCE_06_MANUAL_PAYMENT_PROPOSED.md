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
| Cash on delivery added at 14:41, after the payment decision | item 21, DR-PAY-COD-001 | A third option, code `cash_on_delivery`, with no destination and no screenshot: placed, then collected at the door, then marked collected by him through `F04-API-022`. |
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

**The choice, made and stated rather than hidden.** Two ways out: seed a matching activated `PriceChange` row so the invariant is literally true, or restate the invariant for seeded SKUs. This design takes the second. Fabricating activated price rows for demo data would manufacture approval records that never happened, and an honest recorded deviation is better than a false history. His seed instruction is the authority and is now recorded as a decision: DR-SEED-001 says the seeded prices are the shop's prices for the pilot, and DR-SEED-002 says the seeded catalogue may be bought before DG-01 is answered. For SKUs created by seed, `current_price` is set by the seed and is the price of record. That deviation is recorded here as an accepted delta for seeded SKUs only, and it is what a reviewer should check rather than assume.

## 4. Which SKUs a cart may hold — answered

A SKU starts as a draft and `current_price` starts null, and publication is DG-01, still open. The three ways out were: publish the demo SKUs, let the cart ignore SKU state, or never exercise stages 3 to 5.

**He answered on 2026-12-12: "٢ اه عادى"** — for the pilot the seeded products may be visible and buyable before the publication question is decided (DR-SEED-002), and the seed publishes exactly the SKUs it creates so a customer can find them. DG-01 stays open for anything beyond the seed, and no real or future catalogue entry inherits the permission.

**The rule needs a marker, because nothing in `skus` identifies a seeded row.** There is no seed, batch or provenance column today (`docs/01_Database_Design_and_Rules_PROPOSED.md`, the `skus` table), so "a SKU that came from the seed" would collapse into "a SKU that has a price", which is not the same rule and would make any later priced SKU buyable. Two ways out, and this design takes the first:

- **Declared schema delta:** `skus.seed_batch VARCHAR(40) NULL`, written by the seed. It **used to gate purchase**, because a priced SKU would otherwise have become buyable with no publication decision behind it. That decision now exists and is gated (`F02-API-016`, DR-F02-PUBLISH-001), so the marker no longer gates purchase: purchasable means `publication_status = 'published'` **and** `current_price IS NOT NULL`. The column stays live for the seed and for the seed price edit, and `SKU_NOT_SEEDED` is no longer emitted. A SKU that fails it can still be put in the cart, and the line comes back `is_purchasable: false` with a named code in its `issues` list (one of `SKU_NOT_FOUND`, `SKU_NOT_PUBLISHED`, `SKU_UNPRICED` or `PRICE_CHANGED`), which is the shape the approved `CartItem` DTO already carries. A silent false would tell the buyer nothing, and refusing the add would leave them holding a product page that says one thing and a cart that says another. The line cannot be priced into an order: the cart's `subtotal` is null while any line is unpurchasable. `publication_status` is the existing field, whose CHECK allows `draft`, `review`, `published` and `disabled`; "retired" in the first draft was a word for `disabled` and is now named as such. The column is a contract delta and needs its own acceptance, exactly like the `s40` narrowing in the F06 record.
- The alternative, dropping the marker and making the rule price-based and owner-only, was rejected because it is a hole rather than a trade-off: any SKU that F10 ever activates would become buyable with no publication decision at all, which is the exact thing DG-01 exists to prevent.

**Stages 3 to 5 are unblocked** on DR-SEED-001, DR-SEED-002 and DR-DLV-003, subject to that column being accepted.

**One requirement his answer created, which has no operation yet.** DR-SEED-001 also says every seeded price is editable from the admin surface. The only approved writer of `skus.current_price` is `F10-API-007`, whose path needs a cost proof that does not exist, so the requirement cannot be met through F10 today. He accepted that proposal on 2026-12-12 ("ماشى", DR-SEED-003), so it is `F14-API-043` `PATCH /admin/prices/seed`, owner-only and audited, editing a seeded SKU's price and recording it as a pilot price change. It follows the same conventions as every other admin write in this codebase: `If-Match` against the SKU's price version, an `Idempotency-Key` with the replay payload in `idempotency_records.safe_result`, and one `audit_events` row per accepted edit. It touches no F10 record and leaves the cost-proof requirement where it is.

**It is removed rather than left behind.** When `F10-API-007` becomes buildable, a follow-up migration drops the route and the operation, and any seeded SKU whose price was edited here keeps its price as the record of that edit. That removal is a named follow-up on the F10 sequence, not a promise in prose.

## 5. Contract delta — seven operation IDs, and the index debt they carry

| Operation | Method and path | What it does | Authorized by |
|---|---|---|---|
| `F03-API-009` | `POST /orders/{id}/payment-proof` | The customer uploads the transfer screenshot for their own order: one image, size and type checked, stored privately. | item 14 |
| `F04-API-020` | `POST /admin/orders/{id}/confirm` | His confirmation, the only exit from `created`. Owner-only, audited, idempotent. | item 12 |
| `F04-API-021` | `GET /admin/orders/{id}/payment-proof/content` | Admin-only read of the stored screenshot. The customer sees their own upload in the order detail they already have (`F04-API-002`), so this needs no eighth identifier. | item 14 |
| `F14-API-039` | `GET /admin/delivery-coverage` | The country and region tree with its switches. | item 10 |
| `F14-API-040` | `PUT /admin/delivery-coverage` | Replaces the tree under an ETag, one audit event per changed switch. | item 10 |
| `F14-API-041` | `GET /admin/settings/storefront-text` | The two payment blocks and the refund text. | items 11 and 15 |
| `F14-API-042` | `PATCH /admin/settings/storefront-text` | Writes one block under an ETag. | items 11 and 15 |
| `F14-API-043` | `PATCH /admin/prices/seed` | Pilot-scoped edit of a seeded SKU price, owner-only, audited, `If-Match` and idempotent. Accepted. | DR-SEED-003 |
| `F04-API-022` | `POST /admin/orders/{id}/mark-collected` | Records that the cash for a COD order was collected. Owner-only, audited, idempotent, and the only writer of `payment_state` on a COD order. | item 21, DR-PAY-COD-001 |
| `F04-API-023` | `POST /admin/orders/{id}/return-received` | Records the physical return of a refused order with its outcome, `intact` or `damaged`. Owner-only, audited, idempotent. Stock moves through the existing adjustment path, never here. | item 22, DR-PAY-COD-002 |

**The contract, one row per operation, so the gate can hold the index to it.** Method and path are stated for every
operation this document declares; a request or response cell reads `—` where the operation's shape is the one the
approved document already defines and this document adds nothing to it.

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F03-API-005` | GET | /checkout/delivery-areas | — | — |
| `F03-API-009` | POST | /orders/{id}/payment-proof | `multipart image` | `PaymentProof` — 201 |
| `F03-API-010` | GET | /checkout/storefront-text | `{locale?:enum(ar,en)}` | `CustomerStorefrontText` — 200, with `payment_options[].link` and `.qr` when set, `content.footer.address`, and `popular` as {mode,skus[]} of the sellable cards |
| `F04-API-020` | POST | /admin/orders/{id}/confirm | `{}` | `Order` — 200 |
| `F04-API-021` | GET | /admin/orders/{id}/payment-proof/content | `{}` | binary image — 200 |
| `F04-API-022` | POST | /admin/orders/{id}/mark-collected | `{}` | `Order` — 200 |
| `F04-API-023` | POST | /admin/orders/{id}/return-received | `{outcome:enum(intact,damaged),reason:s200}` | `Order` — 200 |
| `F14-API-039` | GET | /admin/delivery-coverage | `{}` | `DeliveryCoverage` — 200 |
| `F14-API-040` | PUT | /admin/delivery-coverage | — | `DeliveryCoverage` — 200 |
| `F14-API-041` | GET | /admin/settings/storefront-text | `{locale?:enum(ar,en)}` | `AdminStorefrontText` — 200, with `content`, `defaults`, `public_cache_seconds` and `popular` |
| `F14-API-042` | PATCH | /admin/settings/storefront-text | `{payment_option:{code,destination?,instructions?,link?,qr_evidence_id?,is_enabled?,sort_order?}} \| {refund_policy:s8000} \| {content:{hero?,trust?,topbar?,footer?},locale:enum(ar,en)} \| {popular:{mode?:enum(auto,manual),skus?:[{sku_public_id:nullable,sku_code}]}}` — exactly one of the four, never more | `AdminStorefrontText` — 200, `popular` included, `payment_options[].link` and `payment_options[].qr` when set |
| `F14-API-043` | PATCH | /admin/prices/seed | `{sku_id:id,price:money,reason:s200}` | `SeedPrice` — 200 |

**The `F14-API-043` request and response, stated here because the identifier had to be chosen.** It takes `{sku_id:id,price:money,reason:s200}` and returns `SeedPrice` `{id,sku_code,price,previous_price,reason,version}`. `sku_id` is the SKU's public id, the same identifier `F02-API-012` and `F02-API-014` carry in their paths and the one the SKU's ETag is built from, so the screen that shows a price can edit it without learning a second identifier. `price` is a money string as `DECIMAL(14,2)` stores it, and `reason` is what he typed. A SKU with no `seed_batch` is refused with 409 `INVALID_STATE_TRANSITION`: a price with no approval record behind it is the thing F10 exists to prevent, so the pilot route reaches seeded rows only.

`F03-API-007` gains `payment_options` and a null `shipping_amount` in its response. The approved `CheckoutPreview` DTO at S02 line 82 does not carry `payment_options`, so that field is this sequence's declared addition to the response; the amount field keeps the DTO's name, `delivery_fee`, and the `shipping_amount` used earlier in this paragraph is the same field under the name the schema uses.

**How the three options meet the approved two-value enum.** `CheckoutPreviewInput` and `PlaceOrder` take `payment_method: enum(cod, online)` (S02 line 82), which is a settlement class, not a list of brands. The mapping is fixed and total:

| Storefront option (`payment_options.code`) | `payment_method` |
|---|---|
| `instapay` | `online` |
| `vodafone_cash` | `online` |
| `cash_on_delivery` | `cod` |

So adding a fourth transfer option later is a row in `payment_options` and no contract change, while a genuinely new settlement class would be one.

**The rail is recorded on the order (schema delta, DR-PAY-MANUAL-001).** `orders.payment_method` is a settlement class, so an InstaPay transfer and a Vodafone Cash transfer were identical in the record and he had to guess which account to check. His words, `ingressevent-01M9N39JD1CE5RJDXXB5F93FK0` at 2026-12-12 14:22:54: "ما احنا حاليا معانا انستا باى و فودافون كاش هو هيختار و يظهله الرقم او الحساب الى هيحول عليه و يبعت اسرين شوت منها".

So `orders.payment_option_code VARCHAR(40) NULL` holds the `payment_options.code` the buyer picked, with a foreign key to that code and **no CHECK enumerating the values**. What a rail settles as moves onto the rail itself: `payment_options.settlement_class VARCHAR(20) NOT NULL`, `cod` or `online`, seeded for the three options he has. With the class on the row, **a fourth transfer option really is one catalogue row** — a code, a name, a destination and `online` — and a genuinely new settlement class is still a contract change. The column is nullable and **every order placed before it keeps NULL** — the rail was never recorded, and writing one in afterwards would be a false record rather than a recovery.

`PlaceOrder` gains `payment_option:s40`, and `Order` and `AdminOrder` gain `payment_option:s40|null`. Placement refuses an option the catalogue does not hold or has switched off (`PAYMENT_OPTION_UNAVAILABLE`) and an option whose settlement class is not the method sent (`PAYMENT_OPTION_MISMATCH`), and both refusals name the rail rather than saying the request is invalid, because the rail is what the owner reads later.

**The debt this creates, stated so it is paid rather than inherited.** These nine, plus `F14-API-043` (accepted, DR-SEED-003), plus `F14-API-037` and `F14-API-038` from the tax work, make **twelve identifiers** that owe index rows in `docs/architecture/api-operation-index.json` and paths in `docs/architecture/openapi-draft.json`. `docs/audit/test_openapi_coverage.py` carries a hardcoded operation set, so all twelve need it extended rather than silently passing. **Paid:** the eight that had none now have paths in the draft: `F03-API-009`, `F04-API-020`, `F04-API-021`, `F04-API-022`, `F04-API-023`, `F14-API-041`, `F14-API-042` and `F14-API-043`. `F14-API-037`, `038`, `039` and `040` already had theirs from the tax and delivery work, which is why the coverage count moved from 77 to 85 and not by twelve. The test names all twelve, so a path that disappears fails instead of quietly reducing the count.

## 6. Data model

- `delivery_countries`, `delivery_regions`: code, names, `is_open`, sort, version, `updated_by`. Egypt seeded open (DR-DLV-002) with exactly two governorates open inside it, Dakahlia and Cairo (DR-DLV-003); every other region is closed until he opens it. Regions stay optional, so a country with no region row is delivered to as a whole.
- `payment_options`: `code`, `destination` (nullable), `instructions`, `is_enabled`, plus `requires_destination` per row. The two transfer codes need a destination and are not shown without one; `cash_on_delivery` does not, and is shown as soon as it is enabled. Seeded with the three codes: the two transfers with empty destinations, and COD enabled because DR-PAY-COD-001 already made it his choice.
- `storefront_texts`: `refund_policy`, version, `updated_by`. Its own table, because `admin_settings` has a key CHECK that keeps it the tax setting alone.
- `orders`, `order_lines`, `order_payment_proofs`. `shipping_amount` nullable. `order_lines` carries the approved `last_seen_unit_price`.
- Catalogue seed data: products, SKUs and prices as first-class seed rows, with the deviation in section 3, `skus.seed_batch` set on every seeded row, and `publication_status = 'published'` on exactly those rows (DR-SEED-002).

## 7. Order lifecycle

```
created --(F04-API-020, owner only)--> confirmed
created --(F04-API-012, admin cancel)--> cancelled
picking | packed | handed_to_carrier --(refused at the door)--> return_to_sender
return_to_sender --(F04-API-023, owner only)--> return_in_progress
```

A transfer order waits in `created` with `payment_state = pending`. The first draft of this section called that state `awaiting_customer_confirmation`, which is not an `order_state` value, so it is corrected here under the section 9a rule rather than kept as a name the contract does not have. A cash-on-delivery order never waits: one successful checkout confirms it (DR-GAP14-COD-001).

Every name above is an approved value. `return_to_sender` and `return_in_progress` are `order_state` values (S01 line 699), and a refusal also moves `delivery_state.status` to `rts_pending`, then to `rts_received` when the goods are back (S01 line 851). The refusal edge starts from `picking`, `packed` or `handed_to_carrier`, not from `confirmed`, because a door refusal happens after the order left.

`confirmed` means he spoke to the customer and the order is real: for a transfer order the money is already in his account when he confirms, and for a COD order it is not.

**The refused delivery is a stock event with a named owner.** DR-PAY-COD-002 decided it, so it is not left to DEP-007 and not guessed: a refusal moves the order to `return_to_sender` with its stock still committed, and `F04-API-023` records the physical return with its outcome, `intact` or `damaged`, moving the order to `return_in_progress`. An intact return puts the quantity back into stock through the existing adjustment path; a damaged one is written off as a loss with the order as its evidence. Neither outcome is invented here: `F06-API-018` derives the signed delta and `F06-API-019` approves it, and for the pilot he approves his own write-offs with a mandatory reason (DR-INV-WRITE-001), a concession that ends by itself when a second active admin exists. A customer who refuses more than once is refused cash on delivery at checkout, derived from their own order history, with no new customer flag stored.

**`F04-API-022` writes `payment_state`, not `order_state`.** There is no `collected` state anywhere in the contract: `order_state` is `created, awaiting_payment, confirmed, picking, packed, handed_to_carrier, delivered, cancelled, return_to_sender, return_in_progress, closed, exception` (S01 line 699), and `payment_state` is `unpaid, pending, unknown, paid, failed, review_required` (S02 line 68). So marking the cash moves a COD order's `payment_state` to `paid`, and changes no `order_state` at all. An earlier draft of this document drew a `confirmed -> collected` edge; that state does not exist and the edge is gone.

The proof upload does not move the order: it attaches evidence. **Cancel inherits DG-02**, which the first draft of this document failed to mention: `F04-API-012` is not a plain state change: it needed the cancellation and refund policy answered first, and that answer is [DR-F04-CANCEL-001](../governance/approvals/AGENT_DECISION_DR-F04-CANCEL-001_2026-12-13.md). The cancel edge therefore ships as the decision describes it: legal from `created` and `confirmed`, free while payment is unverified, owner-only with a recorded refund once it is verified, and terminal. The earlier text here said the edge ships as a refused path with a named reason, which stopped being true when the decision landed.

## 8. Stages, one PR in review at a time

| Stage | Scope | Notes |
|---|---|---|
| 1 | Delivery coverage: `F14-API-039`/`040`, switches, `GET /checkout/delivery-areas` reading them. The seed opens Egypt with Dakahlia and Cairo (DR-DLV-003). | Buildable now. Started. |
| 2 | Storefront text: `F14-API-041`/`042`, customer-visible blocks | Buildable now. |
| 3 | Cart `F03-API-001` to `004` | Carries BR-011 and FR-ORD-007: explicit buyer assent to a changed cart price before confirming, and `cart_lines.last_seen_unit_price` on every line. |
| 4 | Preview `F03-API-007`, place `F03-API-008`, proof `F03-API-009` | Assent is enforced here, not only in the cart. |
| 5 | Admin order view `F04-API-010`/`011`, confirm `020`, proof read `021`, mark collected `022` | Cancel is gated by DG-02 as section 7 says. `022` is COD-only and idempotent. |

Every stage: unit, MySQL integration and smoke, its own branch, its own PR, reviewed before merge.

## 9. Research input for the checkout stage

The receipt-in-order flow is the one worth taking, because it replaces the WhatsApp step with something that survives: the upload lives on the order, the order stays pending until staff confirm, the form appears only on an unconfirmed manual-transfer order, and the receipt is visible to the customer and to the team and to nobody else. Those stores accept up to three files; this design takes one, because his words are "يبعت اسرين شوت منها" and one image is what he described. Widening it to a few files is a change to item 14 rather than a detail of it. That matches item 14 and the design's own rule that the screenshot is a claim, not proof.

Also worth taking, as text he writes rather than as code: the plain-language returns rules (unopened within a window, opened consumables excluded unless damaged or wrong, damage reported with a photo), a delivery promise per governorate once he prices shipping, a stock-honesty line on the product page, and a minimum remaining shelf life stated on everything shipped.

Left out, with reasons: a free-delivery threshold needs a shipping rule he has not set; equipment over a weight having its delivery confirmed by phone needs a rate model; a category price index and a quote-by-spreadsheet flow are catalogue and sales scope, not this sequence; and a single alphabetical grid of thousands of SKUs is the pattern to avoid, not to copy.

## 9a. One rule for every lifecycle in this sequence

**Lifecycle diagrams and state names use values that exist in S01 or S02, quoted, and nothing else.** A state name that is not in an approved enum is a contract delta, declared like any other, not a label invented for a diagram. Three invented names have already been caught in this sequence (`collected`, `returned_in_transit`, `returned_received`), which is why the rule is written down rather than remembered.

## 10. What this does not authorize

No publication beyond the seed (DG-01), no promotions (DG-04), no price formula or posting (DG-05), no eligibility rules (DG-06), no provider integration or payment record (DEP-006), no refunds (DEP-011), no cancellation policy (DG-02), no amendments (DEP-024), no reorder (DEP-025), no operating hours (DEP-021).

The write-off concession does not travel: it covers the second signature on a stock write-off while he is the only admin, and nothing else in the adjustment path is relaxed.

**Cash on delivery is in scope, bounded by what is already decided.** DR-GAP14-COD-001 fixes single confirmation, stock reservation, price lock and the 30-minute self-cancellation, so a COD order follows those and nothing parallel is invented. This sequence adds three things for it: the `cash_on_delivery` option, `F04-API-022` to record the cash, and `F04-API-023` for the return of a refused order, whose stock outcome DR-PAY-COD-002 decided. DEP-007 keeps the settlement and reconciliation questions, so the cash is not reconciled here.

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
| `F03-API-010` | `GET /checkout/storefront-text` | DR-REF-001, DR-CONTENT-001, DR-PAY-MANUAL-001 |
