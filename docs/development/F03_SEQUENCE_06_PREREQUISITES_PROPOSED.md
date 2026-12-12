# Sequence 6 — F03/F04/F08 cart, checkout, orders and payment (prerequisite boundary)

## 1. The finding, first

**Nothing in sequence 6 can be built yet.** This document is the evidence for that, row by row, and the smallest decision set that unlocks it. It proposes no schema, no route and no code, because every operation in the sequence would have to encode a decision the owner has not made: where a price comes from, who collects the money, and how a delivery address becomes a lawful zone.

That is a different answer from sequence 5, where one slice was genuinely buildable. Here the first operation in the sequence, `GET /cart`, is already downstream of two open decisions.

## 2. Cart — F03

- `F03-API-001` to `004` are the cart read, create, set-quantity and remove. They are priced: FR-ORD-007 (`docs/01_Database_Design_and_Rules_PROPOSED.md` line 2109) is *Require explicit assent to changed cart prices before confirming*, and BR-011 (line 2160) is *Cart price change requires explicit buyer acceptance pre confirmation*. A cart line therefore carries a price, and no price can exist: DG-05 blocks F10 price use, and the F10 price operations are unbuilt (sequence 5 boundary, section 1).
- `F03-API-003` also says *eligibility/availability indicative*, which is DG-06 (restricted SKU eligibility) and, for availability, the reservation rules that belong to sequence 7.
- `F03-API-005` delivery areas needs DG-03 and DEP-005 (*Delivery zones and address validation policy*, PRE-BUILD DECISION REQUIRED).
- `F03-API-006` operating hours is the closest thing in the sequence to buildable, being a read-only projection with no money in it, and it is still refused: DEP-021 (*Staffing business hours and SLA disclosures*) is PRE-LAUNCH DECISION REQUIRED and BLOCKING for the module, so the hours it would publish do not exist.
- `F03-API-007` preview computes prices and `F03-API-008` places the order, so both need prices, reservations and a payment path.

## 3. Orders — F04

- `F04-API-001`/`002` read orders that cannot exist yet.
- `004` cancel releases safe stock and is separate from any refund (S02 line 321); the refund side needs DEP-011 (*Refund deadline and alternate COD payout*, PRE-INTEGRATION).
- `005` reorder-cart needs DEP-025 (*Reorder unavailable items UX*, TECHNICAL DESIGN TBD).
- `006` to `009` amendment requests need DEP-024 (*Post-payment amendment feasibility*, PRE-INTEGRATION).
- `010` to `019` are the admin side of the same orders, and `012`/`017`/`019` carry the `G` flag, so each needs a named independent approver. DEP-014 is the only row for that role, and its recorded scope is *Independent approver for owner-drafted POs and counts* (GAP-15/GAP-11, impact *SoD operating readiness*). Extending it to order cancellation and amendments is therefore a decision for the owner, not an assumption this document can make.

## 4. Payments and finance — F08

- `F08-API-001` to `003` read and verify a payment, which needs DEP-006 (*Electronic payment provider and collection behavior*, PRE-INTEGRATION DECISION REQUIRED).
- `004` to `006` are COD collections, which need DEP-007 (*COD collector and settlement formats*, PRE-INTEGRATION).
- `007` to `009` settlements need DEP-034 (*Provider report extracts and settlement signoff*, PRE-INTEGRATION).
- `010` to `013` company receipts and allocations need the PERM-16 finance mapping, and DEP-038 (*Daily log review and security incident response ownership*) for the operational evidence around them. That is distinct from F14-API-013, which stays gated for its own unresolved role mapping (`docs/development/REVIEW_FINDINGS.md` line 141, DEP-018).

## 5. What this package proposes to build

Nothing. Specifically, and on purpose:

- **No `carts` or `cart_lines` table.** A null price is not the obstacle: the approved shape already allows one. `CartItem` carries `unit_price:money|null` and `line_total:money|null` with `is_purchasable` and `issues` (S02 line 80), `Cart` carries `subtotal:money|null` (line 111), and `cart_lines` has `last_seen_unit_price DECIMAL(14,2) NULL` with the note that a displayed price is not final (S01 line 673). The obstacle is the other half: with DG-05 shut, preview cannot price either, so every line stays `is_purchasable: false`, the subtotal stays null, and no order can ever be placed. Building that is building "add to cart, cannot buy".
- **No `orders`, `order_lines` or reservation tables.** An order is a price snapshot plus a commitment, and neither side exists.
- **No payment, COD or settlement tables, and no provider client.** A provider integration encodes the provider's terms: its idempotency model, its settlement cycle and its refund window. Those are DEP-006, DEP-007 and DEP-011.
- **No delivery-area or operating-hours projection.** Empty tables that answer "no coverage" would look like a working check while encoding a policy nobody has set.

A cart that stores quantities and defers every price to preview is therefore **not** a contract delta, and the earlier draft of this section was wrong to call it one: the null-price line with `is_purchasable: false` is the approved shape. It is a sequencing dead end instead, for the reason above. Nothing is gained by building it before the price basis exists, and the honest label is "add to cart, cannot buy".

## 6. The smallest decision set that unlocks the sequence

In the order that unblocks the most:

1. **Payment provider and terms (DEP-006).** Which provider, its fees, its settlement cycle and its refund window. Four of the decisions have already been put to the owner as items 1, 2, 3 and 4 of the eight-item decision sheet: the payment provider and terms (DEP-006), the COD collector and settlement format (DEP-007), delivery zones and address validation (DEP-005, DG-03), and pricing authority with the cost basis and price floor (DG-05, DEP-015). What this document adds is the sequence order and the fifth group below.
2. **COD collector and settlement format (DEP-007).** Whether COD is offered at all, who collects, and what a settlement file looks like.
3. **Delivery zones and address validation (DEP-005, DG-03).** What makes an address lawful to deliver to, and what the customer sees when it is not.
4. **Pricing authority, the cost basis and the price floor (DG-05, DEP-015).** The same decisions that hold sequence 5 shut; without a price there is no cart line, no preview and no order.
5. **Refund deadline and alternate COD payout (DEP-011)**, **post-payment amendment (DEP-024)** and **settlement extracts (DEP-034)**, which shape cancellation, amendments and reconciliation respectively.

## 7. What happens when each answer arrives

The sequence then builds in this order, each step its own reviewed slice: cart with priced lines, then delivery-area and preview, then order placement with the price snapshot and reservation, then the provider integration for the online path, then COD collections and settlements. Each one will need its own boundary document, because each one carries a new dependency.

## 8. Explicitly excluded

Every F03, F04 and F08 operation, every reservation and stock-hold rule (sequence 7), notifications (sequence 9), and any provider or courier account. DG-01, DG-02, DG-03, DG-05, DG-06 and DG-07 remain open, as do DEP-002, DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038. This package closes none of them.
