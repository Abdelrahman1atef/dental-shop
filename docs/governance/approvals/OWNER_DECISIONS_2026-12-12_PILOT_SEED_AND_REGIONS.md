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

**Reading (agent's, not his):** his reason is that the seed is not real, so the values themselves do not matter, and the operative part of his answer is the requirement that follows it: he can change any of them from the admin page. So the seeded values stand as whatever the seed wrote, they are not evidence that he approved those numbers as commercial prices, and editability is the part that binds.

**What that requirement does not yet have.** The only approved writer of `skus.current_price` is `F10-API-007`, and its path needs a cost proof (`F10-API-003` to `005`), which does not exist yet. So "I can change them from the admin page" cannot be satisfied through F10 today, and the design proposes one pilot-scoped admin edit instead: owner-only, audited, marked as a pilot seed price, leaving F10's cost-proof requirement intact and untouched. That operation is the agent's proposal and is not authorized by this answer alone.

**Not decided by this:** the price values themselves, whether a pilot edit needs a reason, and whether the pilot edit survives once F10 price operations exist.

### 18. The seeded catalogue is buyable before publication is decided

**His words:** "٢ اه عادى"

**Reading (agent's, not his):** for the pilot, seeded products may be visible to the customer and buyable before DG-01 is answered. Visible is the operative word: `F02-API-002` is the public read and its projection carries `publication_status`, which starts at `draft`, so a SKU left at draft can be held by a cart only if someone already knows its id and no customer can find it. Taken with "اه عادى", the instruction is that the seed **publishes exactly the SKUs it creates** and nothing else.

**This is his instruction, not an inference.** The seed writes `publication_status = 'published'` on the SKUs it creates because that is what his answer asks for. It is scoped to the seed: any product he or anyone adds later is not covered, DG-01 stays open for it, and nothing in this record lets a non-seeded SKU be published.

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

## His answer on the refused delivery

**His words:** "اوك دا كويس" — his reply to a three-part proposal put to him on 2026-12-12 at 14:43. Source message `chatevent-01M9N4GBXY0000000000000000`.

The three parts were the agent's proposal, not his design, and his "اوك دا كويس" approves all three as put. They are recorded here as his instruction, with the proposal's own wording preserved so it is clear what he said yes to.

### 22. A refused delivery is returned in transit, not cancelled

**What he approved:**

1. A refused delivery moves the order to a returned-in-transit state, and the stock stays committed rather than going back to available.
2. When the shipping company actually hands the goods back, he marks it received: an intact return puts the quantity back into stock, a damaged one is written off as a loss.
3. A customer who refuses more than once moves to prepaid instead of cash on delivery.

**Reading (agent's, not his):** the collector is the shipping company, as he said when asked who collects the cash, and a refusal is not a cancellation: the goods are in transit back, so the stock is still committed and only the physical return settles it. The write-off is a loss with the order as its evidence, not an order-level number invented here. Repeat refusal is a rule about the customer, derived from their own order history rather than stored as a new flag.

**What this takes away from DEP-007.** DEP-007, the COD collector and settlement formats, no longer owns the door-refusal stock outcome: this answer does. DEP-007 keeps the settlement and reconciliation questions, and DR-PAY-COD-001's line that DEP-007 owns the refusal outcome is superseded in part by this item.

**Not decided by this:** how long a return may sit in transit before something else happens, who pays the return shipping, and whether a written-off return affects the customer's prepaid threshold.

## His answer on stock write-offs

**His words:** "تمام انا موافق" — his reply on 2026-12-12 at 15:02 to a message that put two options and recommended the first. Source message `chatevent-01M9N4MD3F0000000000000000`.

Two options were put to him: he approves his own stock write-offs for the pilot with a mandatory logged reason, or damaged returns are recorded but left unposted until someone else can approve them. His "انا موافق" is a yes to the option recommended, not his own wording, and it is recorded that way.

### 23. He approves his own write-offs for the pilot, with a reason, until there is a second admin

**What he approved:** the pilot rule. He approves his own stock write-offs with a mandatory reason recorded in the audit log, and the rule tightens to two-person approval once there are staff. He knows it applies to any stock write-off, not only a damaged return.

**Reading (agent's, not his):** this is a pilot concession with an explicit end condition, not the permanent design. The end condition is checkable rather than a promise: self-approval is allowed only while exactly one active admin exists, and the moment a second active admin exists the independent-checker requirement applies again on its own, without anyone remembering to change a setting. The reason is mandatory and lands in `audit_events`, so a write-off he approves alone still says why. This closes the gap item 22 left: a damaged return now posts through the write-off path instead of sitting unposted.

**What it does not do.** It does not suspend the reason, the audit row, the balance version check or the signed-delta derivation. It removes one thing only: the second signature, and only while he is the only admin.

**Not decided by this:** what a reason must contain, whether a write-off above a value needs anything more than a reason, and who the second approver is when staff arrive.

## What this does not authorize

No publication (DG-01 stays open beyond the seed), no provider integration (DEP-006), no COD (DEP-007), no refunds (DEP-011), no cancellation policy (DG-02), no price formula or posting (DG-05), and no change to who approves a price in the live catalogue (PERM-12).
