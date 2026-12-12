# Owner decision — checkout content: countries, payment options and admin text

**Date:** 2026-12-12
**Authority:** The owner's own messages, quoted verbatim below.
**Scope:** Decisions only. Each entry quotes him, then gives the agent's reading under a separate heading, then says what stays undecided. Nothing here authorizes a checkout, an order, a payment, a publication or a gate closure beyond what his words say.

Quotations are his messages as the channel recorded them, copied from the stored message text rather than from a relay of it, spelling and spacing included. Everything under **Reading** is the agent's, and is labelled as such so it is never mistaken for his.

This continues `OWNER_DECISIONS_2026-12-12_PRICING_PAYMENT_TAX.md` (items 1 to 9) and `OWNER_DECISIONS_2026-12-12_DELIVERY_REFUND_NOTIFICATIONS.md` (items 10 to 12), and keeps the item numbering.

## His message, in full

> ااول بلد مصر و الشحن خليه على جنب فاضى الوقتى . ما احنا حاليا معانا انستا باى و فودافون كاش هو هيختار و يظهله الرقم او الحساب الى هيحول عليه و يبعت اسرين شوت منها 
> و طبعا محتاج مكن انك تكتب الحجات دى بصوره واضحه و بسيطه . خليها بيانات تجريبيه حاليا

He was answering three questions put to him at 14:20 local time: which countries and regions to open and what shipping costs, what the payment instructions should say, and whether he has real products and prices or wants demo data.

## The decisions

### 13. Countries and shipping — Egypt only, shipping left empty

**His words (the first part of the message above):** "ااول بلد مصر و الشحن خليه على جنب فاضى الوقتى"

**Reading (agent's, not his):** Egypt is the first, and for now the only, country switched on. Its regions are still his to name; none are opened by this. Shipping is not priced yet: the field exists and stays empty, and it does not silently become zero. An order placed while it is empty therefore has no shipping charge rather than a free one, and the customer is not shown a shipping figure that nobody set.

**Not decided by this:** the regions inside Egypt, the shipping rate for any region, and whether shipping is flat or per region. All three stay open.

### 14. Payment — two manual transfer options the customer chooses between

**His words (the middle of the message above):** "ما احنا حاليا معانا انستا باى و فودافون كاش هو هيختار و يظهله الرقم او الحساب الى هيحول عليه و يبعت اسرين شوت منها"

**Reading (agent's, not his):** the manual payment method carries two named options, InstaPay and Vodafone Cash. For each, the customer is shown the destination he entered in admin, the number or account to transfer to, chooses one, transfers, and uploads a screenshot of the transfer. The screenshot is the customer's claim, not proof: nothing verifies it, nothing reads it, and it never marks an order paid. He checks it against his own bank or wallet notification, and his confirmation is the only thing that moves the order on.

**What this does to item 1 of the first record: nothing.** That answer deferred a provider integration, and "مش معايا اى حاجه منها" is about the provider plan and the bank account and merchant contract it needs. It did not say he lacked the two transfer options, and the same item left the exact manual flow undecided on purpose. This answers that open question: the flow is two named destinations he enters in admin, a screenshot from the customer, and his own confirmation. No earlier decision is reversed, and no provider integration, API, merchant contract or automation follows.

**Not decided by this:** the two destination numbers or accounts themselves, the exact instruction text, whether a transfer reference is recorded, and what happens to an order whose screenshot he rejects.

### 15. A place to write it, and demo data for now

**His words (the last part of the message above):** "و طبعا محتاج مكن انك تكتب الحجات دى بصوره واضحه و بسيطه . خليها بيانات تجريبيه حاليا"

**Reading (agent's, not his):** he needs one plain editable block per payment option, holding the destination and short instructions, written the way he would say it and shown to the customer exactly as he wrote it. The catalogue may be seeded with demo products and prices for now instead of waiting for his real ones.

**Not decided by this:** the words themselves, which he writes. Demo data is not publication: seeding demo products opens no publication gate, and DG-01, the price activation rules and the owner-only approval on a price are untouched by it.

### 16. The catalogue is seed data

**His words:**

> لا خليها كلها من seed من مواقعد بنفس الفكره كدا 
> و بردو لو لقيت افكار ui و خدمات همو بيقدموها ابقا عرفنى

**Reading (agent's, not his):** the catalogue is seeded as real seed data rather than as a placeholder that has to be replaced: products, SKUs and their prices go in as first-class seed rows, so a re-seed is repeatable and the same rows come back. The second line is a standing request rather than a decision about this sequence: when comparable dental-supply commerce is looked at, the UI ideas and the services those businesses offer come back to him for him to choose from, not into the build as an agent's pick.

**Not decided by this:** the products, the prices and the images themselves. Seed data is still not publication, and no price activation follows from seeding one.

## What this does not authorize

No checkout, no order placement, no payment of any kind, no automatic verification of a transfer, no publication of the catalogue, and no change to who approves what. DG-01, DG-03, DG-04, DG-05, DG-06 and DG-07 remain open, as do DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038. DEP-006, the payment provider and its terms, stays deferred exactly as item 1 recorded it.
