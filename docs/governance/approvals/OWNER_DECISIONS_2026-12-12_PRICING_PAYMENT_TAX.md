# Owner decision — pricing, payment, tax and the remaining gates

**Date:** 2026-12-12
**Authority:** Explicit owner answers to the nine-item decision sheet, relayed in his own words.
**Scope:** Decisions only. Each one records what it unblocks and what stays open; none of them authorizes a release, an operational account or a gate closure beyond the sentence quoted. All nine items of the decision sheet are answered below.

Quotations are the owner's words as they were relayed; the English reading under each quotation is the agent's, not his.

## Decided

**1. Payment — local, InstaPay or Vodafone Cash for now.**
His words: "نيبقا محلى على نكبر شويه ممكن نستعمل insta pay او فودافون كاش".
Effect: the provider decision is a local Egyptian provider, with InstaPay and Vodafone Cash the two named candidates. Neither is chosen and no terms are set, so nothing payment-related is built. The next step is a comparison of those two specific options, not a general market scan. DEP-006 stays open.

**2. Pricing authority — entered by hand, per supplier or product.**
His words: "على حسب كل مورد او المنتج، احنا اللي هنحط السعر مش هيبقا أوتوماتيك".
Effect: prices are typed by a person, not computed. No formula, no margin engine, no automatic derivation from cost. This is what PERM-12 already reserves for the owner at approval, and it means F10 price drafting does not depend on a costing model.

**4. Landed cost — all manual, domestic suppliers, no importing.**
His words: "كله يدوى لسه الدنيا بسيطة، بنتعامل مع موردين من جوا البلد مش احنا اللي هنستورد الوقتى خالص، والشحن مع شركة شحن على حسب شروطها".
Effect: no allocation engine and no customs in the live path. The captured landed-cost rows stay as they are, recorded by hand from a document. Shipping is bought from a carrier on the carrier's terms, so nothing here designs freight calculation.

**6. Tax — set aside, recorded by hand, one admin setting.**
His words: "لا خليها على جنب وهتتسجل يدوى، ممكن نخلي في إعدادات الأدمن مكان عشان تبقى متمركزة في مكان واحد وبعدين نغيرها لكل منتج لو احتاجنا".
Effect: one admin-level tax setting, with a per-product override deferred. Recording is manual: no tax is computed on a price, a cost or an order. This is the clearest thing to build from the sheet and it is designed in `docs/development/F14_TAX_SETTING_PROPOSED.md`.

**7. Currency — EGP only for now.**
His words: "حاليا كله جنيه".
Effect: matches the existing `currency = 'EGP'` checks; no conversion field is built.

**8. Publication — admin side only.**
His words: "دا كدا كلا كله من صفحة الأدمن، أي حاجة تخص الباندل تبقى من عند الأدمن".
Effect: everything that publishes or composes a bundle happens in the admin surface, not a customer or supplier surface. It does not by itself open the publication gates: DG-01's actor matrix, legal and QC review, and an approved price are still required before an SKU can be published.

**3. Price basis — the cost is shown beside the price, never computed into it.**
His words: "اوك".
Effect: he accepted the explanation, which is that he types the price himself and the system shows him the cost, purchase plus shipping, beside the price field so he can see his margin while he decides. It is a side-by-side display, not a formula: no price is derived, no margin is enforced, and no cost figure is stored on the price. The display reads the recorded cost facts, the receipt line's unit cost and the captured landed-cost rows, and it is a projection rather than a stored value, so it needs its own S02 review before it is built.

**5. Cost types — all five stay, customs included.**
His words: "خلص سيب الكل عادي".
Effect: freight, customs, handling, insurance and other are the confirmed list, even though nothing is imported today. The narrowing the sequence 5 design named as a contract delta is now approved, so the CHECK and the Admin Web enum are no longer a proposal.

**9. Independent approver — the rule stays designed and wired, but one person does not block himself.**
His words: "انا لوحدى الوقتى بس سيب فكرة الصلاحيات عشان بعدين لما نكبر و ندخل موظفين نقدر نتحكم مين يشوف ايه".
Effect: he is the only user for now, so no two-person requirement blocks a single-user operation. The permission structure stays in place, including the independent-approver role, so that when staff are hired the control is already there and only needs assignment. The question of whether that role covers cancellations and amendments is answered by the same sentence: the role exists and is wired, and its assignment becomes relevant when a second person exists.

## Still open

Nothing on the sheet. All nine are decided. What remains open are the repository gates those decisions do not close: DEP-006 and DEP-007 still need the provider and COD terms, DG-01 the publication actor matrix, DG-03 delivery coverage, and DG-07 the invoice and finance design.

## What this does not authorize

No payment integration, no checkout, no order placement, no price activation, no publication, no tax computation. DG-01, DG-03, DG-04, DG-05, DG-06 and DG-07 remain open, as do DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038.
