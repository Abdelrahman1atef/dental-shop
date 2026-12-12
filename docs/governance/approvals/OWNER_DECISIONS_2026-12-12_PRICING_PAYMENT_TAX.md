# Owner decision — pricing, payment, tax and the remaining gates

**Date:** 2026-12-12
**Authority:** The owner's own messages, quoted verbatim below.
**Scope:** Decisions only. Each entry quotes him, then gives the agent's reading under a separate heading, then says what stays undecided. Nothing here authorizes a release, an operational account or a gate closure beyond what his words say.

Quotations are his messages as written, including spelling and spacing. They are not corrected, tidied or summarised. Everything under **Reading** is the agent's, and is labelled as such so it is never mistaken for his.

## The sheet, in his order

### 1. Payment — the provider question is dropped, manual only

**His words, first answer:** "نيبقا محلى على نكبر شويه ممكن نستعمل insta pay او فودافون كاش"

**His words, when it came back to him:** "لا فكك من دى الوقتى خليها موجوده فكرتها حلوه بس مش معايا اى حاجه منها الوقتى، فا هنعتمد الطريقه اليدوى بس حاليا"

**Reading (agent's, not his):** the provider question is deferred. The idea stays on record, including the InstaPay-versus-wallet comparison, for the day he has the bank account and the merchant contract. Until then the payment path is manual only: nothing integrates a provider, and no code assumes one exists.

**Not decided by this:** which provider, its fees, its settlement cycle or its refund window. Also not decided here: the exact manual flow. What the manual path must respect is the approved model, where the method is a payment method, the confirmation is an admin operation with its own permission and its own audit trail, and nothing is marked paid by anything but his confirmation.

### 2. Who sets the price

**His words:** "على حسب كا المورد او المنتج يجى و احنا طدا كدا الى هنحط السعر مش هيبقا اتوماتط يعنى فى الحجات دى"

**Reading (agent's, not his):** prices are typed by a person, per supplier or product, and are not computed.

**Not decided by this:** who approves a price. PERM-12's owner-only approval rule is untouched, and nothing here says a price may be created without the cost proof S02 already requires of it.

### 3. The price basis

**His words:** "اشرح اكتر", then, after the explanation: "اوك"

**Reading (agent's, not his):** he assented to the explanation, whose decided part is that the cost is shown beside the price and never computed into it. No price is derived and no margin is enforced.

**Not decided by this:** where the shown cost is read from, whether it is a projection or a stored value, and what review that projection needs. Those are the agent's proposal, not his answer, and they are not built on the strength of "اوك".

### 4. Landed cost

**His words:** "دى بردو هتبقا كله يدوى لسه الدنيا بسيطه هيبقا اجنا بنتعمال مع موردين من جوا البلد مش احنا الل هنستورد الوقتى خالص و الشحن هيبقا مع شكره شحن على حسب شروطها بقا"

**Reading (agent's, not his):** landed cost stays manual, suppliers are domestic, nothing is imported for now, entirely, and shipping is bought from a carrier on the carrier's terms. No allocation engine and no customs in the live path today.

**Not decided by this:** any permanent exclusion. This is the state of the business now.

### 5. Cost types

**His words:** "وضح اكتر", then: "حلاص سيب الكل عادى"

**Reading (agent's, not his):** the five cost types he was shown stay as they are, customs included, even though nothing is imported today.

**Not decided by this:** the storage consequence. That the CHECK and the Admin Web enum follow from keeping five types is the agent's engineering reading, and it is recorded as such rather than as his approval.

### 6. Tax

**His words:** "لا خليها على جنب و هتتسجل يدوى ممكن طريقه الضل نخلى فى اعدادات الادمن مكن عشان نخليها متمركزه فىومكان واحد و بعدين ممكن نغيرها على كل منتج لو احتاجنا"

**Reading (agent's, not his):** tax is set aside for now and recorded by hand; he wants one place in the admin settings so it sits in one spot, with a per-product change later if needed.

**Not decided by this:** the label, the rate, and the shape of the setting. The design in `docs/development/F14_TAX_SETTING_PROPOSED.md` is the agent's proposal for that shape.

### 7. Currency

**His words:** "حاليا كله جنيه"

**Reading (agent's, not his):** EGP only for now, which matches the existing `currency = 'EGP'` checks.

### 8. Admin and policy actions

**His words:** "دا كدا كدا كله من صفحه الادمن اى حاجه تخص الباند دا هتبقا من عند الادمن", then, asked to clarify: "اه ايه حاجه تخصص السياسات اى حاجه محتاج الادمن دا كله هيبقا انا"

**Reading (agent's, not his):** everything that needs an admin happens in the admin surface, and every policy decision and every admin-gated action sits with him personally.

**Not decided by this:** what may now be done. This says who acts, not what is allowed. It grants no bundle composition anywhere and opens no publication gate; those still need DG-01's actor matrix, legal and QC review and an approved price.

### 9. Permissions and the independent approver

**His words:** "اشرح اكتر", then: "انا لوحدى الوقتى بس سيب فكره الصلاحيات عشان بعدين لما نكبر و ندخلص موظفين نقدر نتحكم مين يشوف ايه"

**Reading (agent's, not his):** he is the only user now, and he wants the permissions idea kept so that when staff are hired the control over who sees what is already there.

**Not decided by this:** whether a single user may proceed without a second approver. His words keep the model for later; they do not suspend the control, and the question of what a lone operator may do without a second signature stays open.

## What this does not authorize

No payment integration, no checkout, no order placement, no price activation, no publication, no tax computation, and no change to who approves what. DG-01, DG-03, DG-04, DG-05, DG-06 and DG-07 remain open, as do DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038.
