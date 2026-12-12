# Owner decision — delivery coverage, refund policy and notifications

**Date:** 2026-12-12
**Authority:** The owner's own messages, quoted verbatim below.
**Scope:** Decisions only. Each entry quotes him, then gives the agent's reading under a separate heading, then says what stays undecided. Nothing here authorizes a checkout, an order, a message to a customer or a gate closure beyond what his words say.

Quotations are his messages as the channel recorded them, copied from the stored message text rather than from a summary of it, spelling, spacing and line breaks included. Everything under **Reading** is the agent's, and is labelled as such so it is never mistaken for his.

This continues `OWNER_DECISIONS_2026-12-12_PRICING_PAYMENT_TAX.md` and keeps its item numbering, so items 10 to 12 below follow the nine in that record.

## His two messages, in full

> طب بنسبا ل دى عشان نعمل اساس كويس عايذك تعمل switch كدا ل كل البلاد و لو اخترنا بلد غير مش هيبقا تظهر عندى العميل مكان لأختيار البلاد و كل بلد نفتحها نبقا تظهر عندو 
و نفس الفكره فى الناطق . سياسه الاسترجاع دى بقا انت محتاجها كا كلام وخلاص دى هتبقا بردو تتظبط من عند الادمن . ايه قرار الاشعرات دا

> واتس اب بس مش هيبقا api حاليا هيظهرلى كا ادمن رقمه و انا ادخل اتواصل معاه و اأكد الطلب و بعد التأكيد نكمل المراحل

Both are his messages of 2026-12-12, at 14:18 and 14:20 local time. He asked what the notification decision was in the first of them; the second is his answer.

## The decisions

### 10. Delivery coverage — a switch per country and a switch per region

**His words (the delivery part of the first message above, quoted whole for that part):**

> طب بنسبا ل دى عشان نعمل اساس كويس عايذك تعمل switch كدا ل كل البلاد و لو اخترنا بلد غير مش هيبقا تظهر عندى العميل مكان لأختيار البلاد و كل بلد نفتحها نبقا تظهر عندو 
> و نفس الفكره فى الناطق

**Reading (agent's, not his):** the countries we deliver to are admin data, not a list in code. Each country has a switch, and each region inside a country has its own switch. A country that is switched off does not appear in the customer's country selector at all: it is absent, not shown greyed out, and it is unreachable by URL or API as well, because the customer surface reads the same admin list. A country that is switched on appears for the customer, with its own regions, and a region that is off inside an open country is the same absence one level down. Changing a switch is an admin mutation with an audit trail, like every other admin mutation.

**Not decided by this:** the regions inside any country, what shipping costs per country or per region, which address fields are collected, and whether a rate is set per country or per region. Those were put to him at 14:20 local time and are unanswered. Which country is opened first is answered, in item 13 below.

**What this does answer:** DEP-005, *Delivery zones and address validation policy*, asks what coverage we offer. This is the coverage answer: whatever is switched on, and nothing else. DEP-005's second half, what makes an address lawful to deliver to and what the customer sees when it is not, is not answered here, and the dependency stays CONDITIONAL / DESIGN-BLOCKING in `docs/delivery/` until the country list, the rates and the address fields are set. This record does not change that status.

### 11. Refund policy — words he edits in admin

**His words (the same message, next sentence):** "سياسه الاسترجاع دى بقا انت محتاجها كا كلام وخلاص دى هتبقا بردو تتظبط من عند الادمن"

**Reading (agent's, not his):** the refund policy is one text he writes and edits from the admin surface, and the customer sees that text where a refund is relevant. It is not a rules engine: this decides no eligibility calculation, no automatic refund and no window enforced in code.

**Not decided by this:** the text itself, the exact places the customer sees it, and whether a refund window is ever enforced rather than stated.

### 12. Notifications — WhatsApp by hand, no automation

**His words:** "واتس اب بس مش هيبقا api حاليا هيظهرلى كا ادمن رقمه و انا ادخل اتواصل معاه و اأكد الطلب و بعد التأكيد نكمل المراحل"

**Reading (agent's, not his):** there is no outbound automation in this phase. No SMS, no email, no push, no WhatsApp Business API, and nothing is sent by the system on his behalf. The order arrives in the admin surface carrying the customer's phone number; he opens WhatsApp himself, talks to the customer and confirms the order; the order moves to its next stage only after that confirmation. So the notification half of sequence 9 is admin-side surfaces rather than a messaging integration: the number on the order, a direct wa.me link with the order reference filled in, and a confirmation that is an explicit admin action with its own permission and its own audit trail. The order lifecycle needs a waiting-for-customer-confirmation state, and nothing but his confirmation moves an order out of it.

**What this sets aside:** the provider direction approved on 2026-12-06 in DR-F13-COMMS-001 — Gmail API as the initial operational email provider and FCM for optional order-status push. For this phase that direction is deferred, not revoked: nothing here authorizes building either, and re-opening an automated channel needs a new decision from him. C-14 notification evidence stays open.

**Not decided by this:** the wording of the WhatsApp message, whether any record of the conversation is kept, and when the number stops being shown on the order.

## What this does not authorize

No checkout, no order placement, no automatic message of any kind, no courier or provider integration, no refund automation, and no change to who approves what. DG-01, DG-03, DG-04, DG-05, DG-06 and DG-07 remain open, as do DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038.
