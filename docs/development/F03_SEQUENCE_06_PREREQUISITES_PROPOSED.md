# Sequence 6 — F03/F04/F08 cart, checkout, orders and payment (prerequisite boundary)

## 1. The finding, first

**Nothing in sequence 6 can be built yet.** This document is the evidence for that, row by row, and the smallest decision set that unlocks it. It proposes no schema, no route and no code, because every operation in the sequence would have to encode a decision the owner has not made: where a price comes from, who collects the money, and how a delivery address becomes a lawful zone.

That is a different answer from sequence 5, where one slice was genuinely buildable. Here the first operation in the sequence, `GET /cart`, is already downstream of two open decisions.

## 2. Cart — F03

- `F03-API-001` to `004` are the cart read, create, set-quantity and remove. They are priced: FR-ORD-007 (`docs/01_Database_Design_and_Rules_PROPOSED.md` line 2109) is *Require explicit assent to changed cart prices before confirming*, and BR-011 (line 2160) is *Cart price change requires explicit buyer acceptance pre confirmation*. A cart line therefore carries a price, and no price can exist: DG-05 blocks F10 price use, and the F10 price operations are unbuilt (sequence 5 boundary, section 1).
- `F03-API-003` also says *eligibility/availability indicative*, which is DG-06 (restricted SKU eligibility) and, for availability, the reservation rules that belong to sequence 7.
- `F03-API-005` delivery areas needs DG-03 and DEP-005 (*Delivery zones and address validation policy*, PRE-BUILD DECISION REQUIRED).
- `F03-API-006` operating hours needs DEP-021 (*Staffing business hours and SLA disclosures*, PRE-LAUNCH).
- `F03-API-007` preview computes prices and `F03-API-008` places the order, so both need prices, reservations and a payment path.

## 3. Orders — F04

- `F04-API-001`/`002` read orders that cannot exist yet.
- `004` cancel refunds and releases stock, which needs DEP-011 (*Refund deadline and alternate COD payout*, PRE-INTEGRATION).
- `005` reorder-cart needs DEP-025 (*Reorder unavailable items UX*, TECHNICAL DESIGN TBD).
- `006` to `009` amendment requests need DEP-024 (*Post-payment amendment feasibility*, PRE-INTEGRATION).
- `010` to `019` are the admin side of the same orders, and `012`/`017`/`019` carry the `G` flag, so they also need DEP-014's named independent reviewer.

## 4. Payments and finance — F08

- `F08-API-001` to `003` read and verify a payment, which needs DEP-006 (*Electronic payment provider and collection behavior*, PRE-INTEGRATION DECISION REQUIRED).
- `004` to `006` are COD collections, which need DEP-007 (*COD collector and settlement formats*, PRE-INTEGRATION).
- `007` to `009` settlements need DEP-034 (*Provider report extracts and settlement signoff*, PRE-INTEGRATION).
- `010` to `013` company receipts and allocations need the finance grant mapping that the F07 work already records as unresolved, and DEP-038 (*Daily log review and security incident response ownership*) for the operational evidence around them.

## 5. What this package proposes to build

Nothing. Specifically, and on purpose:

- **No `carts` or `cart_lines` table.** A cart line needs a price column, and a price column today would either be null (a shape the approved requirement does not describe) or hold a number nobody approved.
- **No `orders`, `order_lines` or reservation tables.** An order is a price snapshot plus a commitment, and neither side exists.
- **No payment, COD or settlement tables, and no provider client.** A provider integration encodes the provider's terms: its idempotency model, its settlement cycle and its refund window. Those are DEP-006, DEP-007 and DEP-011.
- **No delivery-area or operating-hours projection.** Empty tables that answer "no coverage" would look like a working check while encoding a policy nobody has set.

A cart that stored quantities and deferred every price to preview is sometimes suggested as a way to start. It is a real option, but it contradicts FR-ORD-007 and BR-011, which assume a cart whose price changes the buyer must assent to. It is a contract delta, and this package does not propose it on the owner's behalf.

## 6. The smallest decision set that unlocks the sequence

In the order that unblocks the most:

1. **Payment provider and terms (DEP-006).** Which provider, its fees, its settlement cycle and its refund window. This is item 1 of the decision sheet already with the owner, and it unblocks F08 and the online half of checkout.
2. **COD collector and settlement format (DEP-007).** Whether COD is offered at all, who collects, and what a settlement file looks like.
3. **Delivery zones and address validation (DEP-005, DG-03).** What makes an address lawful to deliver to, and what the customer sees when it is not.
4. **Pricing authority, the cost basis and the price floor (DG-05, DEP-015).** The same decisions that hold sequence 5 shut; without a price there is no cart line, no preview and no order.
5. **Refund deadline and alternate COD payout (DEP-011)**, **post-payment amendment (DEP-024)** and **settlement extracts (DEP-034)**, which shape cancellation, amendments and reconciliation respectively.

## 7. What happens when each answer arrives

The sequence then builds in this order, each step its own reviewed slice: cart with priced lines, then delivery-area and preview, then order placement with the price snapshot and reservation, then the provider integration for the online path, then COD collections and settlements. Each one will need its own boundary document, because each one carries a new dependency.

## 8. Explicitly excluded

Every F03, F04 and F08 operation, every reservation and stock-hold rule (sequence 7), notifications (sequence 9), and any provider or courier account. DG-01, DG-02, DG-03, DG-05, DG-06 and DG-07 remain open, as do DEP-002, DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038. This package closes none of them.
