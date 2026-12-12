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

## What this does not authorize

No publication (DG-01 stays open beyond the seed), no provider integration (DEP-006), no COD (DEP-007), no refunds (DEP-011), no cancellation policy (DG-02), no price formula or posting (DG-05), and no change to who approves a price in the live catalogue (PERM-12).
