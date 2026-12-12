# Owner decision — the pilot seed: prices, purchasability and the two governorates

**Date:** 2026-12-12
**Authority:** The owner's own messages, quoted verbatim below.
**Scope:** Decisions only. Each entry quotes him, then gives the agent's reading under a separate heading, then says what stays undecided.

This continues `OWNER_DECISIONS_2026-12-12_PRICING_PAYMENT_TAX.md` (items 1 to 9), `OWNER_DECISIONS_2026-12-12_DELIVERY_REFUND_NOTIFICATIONS.md` (items 10 to 12) and `OWNER_DECISIONS_2026-12-12_CHECKOUT_CONTENT.md` (items 13 to 16), and keeps the item numbering.

## His message, in full

> ١ Seed كدا كدا مش حقيقى فا مش فارقه
> و اكيد اقدر اغيرها من صفحه الادمن
> ٢ اه عادى
> ٣ وضح النقطه دى اكتر
> ٤ مصر  محافظه الدقهليه و القاهره

He asked for the questions in one list and answered them numbered in one message. Item 3 of his answer asks for more explanation and decides nothing; the agent's explanation follows separately.

## The decisions

### 17. The seeded prices stand, and he can change them from admin

**His words:** "١ Seed كدا كدا مش حقيقى فا مش فارقه / و اكيد اقدر اغيرها من صفحه الادمن"

**Reading (agent's, not his):** the seeded prices are the shop's prices for the pilot. They are not a placeholder to be ignored, and they are not approved through F10 either: they are seed data, and the record of that deviation is in the sequence 6 design's section 3. The second half is a requirement, not a remark: every seeded price must be editable from the admin surface by him.

**What that requirement does not yet have.** The only approved writer of `skus.current_price` is `F10-API-007`, and its path needs a cost proof (`F10-API-003` to `005`), which does not exist yet. So "I can change them from the admin page" cannot be satisfied through F10 today, and the design proposes one pilot-scoped admin edit instead: owner-only, audited, marked as a pilot seed price, leaving F10's cost-proof requirement intact and untouched. That operation is the agent's proposal and is not authorized by this answer alone.

**Not decided by this:** the price values themselves, whether a pilot edit needs a reason, and whether the pilot edit survives once F10 price operations exist.

### 18. The seeded catalogue is buyable before publication is decided

**His words:** "٢ اه عادى"

**Reading (agent's, not his):** for the pilot, seeded products may be visible to the customer and buyable, before DG-01 is answered. This is a decision about the seed only. DG-01 stays open for anything beyond it: no real product, no supplier product and no future catalogue entry inherits this permission, and publication of the live catalogue still needs DG-01, its actor matrix, legal and QC review and an approved price.

**Not decided by this:** what a customer sees about stock, and whether a seeded product can be bought once its seed price is edited by hand.

### 19. The regions are Dakahlia and Cairo

**His words:** "٤ مصر  محافظه الدقهليه و القاهره"

**Reading (agent's, not his):** the country switch opens Egypt, and inside Egypt exactly two governorates are open, Dakahlia and Cairo. Every other governorate is closed, absent from the customer's selector and unreachable by URL or API, until he opens it from the admin surface. Both are seeded open, which is what the delivery coverage migration does.

**Not decided by this:** shipping cost for either governorate, whether delivery is same-day or scheduled, and whether the two are priced the same.

## His next message, in full

> ماشى بس بردو هنضيف فكره الدفع عند الاستلام دى مهمه بردو

### 20. The pilot-scoped price edit is accepted

**His words:** "ماشى" — the first word of the message above, answering the proposal put to him for `F14-API-043`.

**Reading (agent's, not his):** the pilot-scoped direct edit of a seeded price is accepted as proposed: owner-only, audited, no approval step, touching no F10 record, and leaving F10's cost-proof requirement exactly where it is. It is the tenth identifier in the index debt and needs an index row and an OpenAPI path before stage 1 merges, like the other nine.

**Not decided by this:** whether a pilot price edit needs a reason or a note, and when the pilot path stops being used once F10 price operations exist.

### 21. Cash on delivery is added as a third payment option

**His words:** "بس بردو هنضيف فكره الدفع عند الاستلام دى مهمه بردو" — added by him on 2026-12-12 at 14:41, after the payment decision of the same day, and **not** part of it. The earlier record has two options, InstaPay and Vodafone Cash, and this message is the first mention of cash on delivery anywhere in the record.

**Reading (agent's, not his):** COD becomes a distinct payment method with its own lifecycle rather than a third line of instruction text: the order is placed with no transfer and no screenshot, the money is collected at the door, and the admin marks it collected with the same discipline as the transfer confirmation, including what happens when the customer refuses the order at the door.

**What COD already carries, which his words do not settle.** The register is not blank here, and this is not a new capability:

- **DR-GAP14-COD-001** already decides that a successful COD checkout confirms once, reserves stock, locks the price and starts a 30-minute self-cancellation, with no second confirmation and no 24-hour expiry for its absence.
- **DEP-007**, the COD collector and settlement formats, is still PRE-INTEGRATION DECISION REQUIRED. Who collects, how the cash is reconciled and what a refused order does to stock are its questions, not the agent's.

So COD is buildable only as far as those two allow, and the refusal-at-the-door path cannot be designed until DEP-007 is answered. That is stated here rather than left for the design to discover.

**Not decided by this:** who collects the cash, the settlement format, the refusal-at-the-door outcome, whether a COD order needs a phone confirmation before dispatch (it does under item 12's flow, which is the same call), and whether COD is offered for both governorates.

## What this does not authorize

No publication (DG-01 stays open beyond the seed), no provider integration (DEP-006), no COD (DEP-007), no refunds (DEP-011), no cancellation policy (DG-02), no price formula or posting (DG-05), and no change to who approves a price in the live catalogue (PERM-12).
