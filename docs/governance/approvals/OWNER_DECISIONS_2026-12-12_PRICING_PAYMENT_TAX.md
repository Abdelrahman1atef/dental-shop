# Owner decision — pricing, payment, tax and the remaining gates

**Date:** 2026-12-12
**Authority:** Explicit owner answers to the nine-item decision sheet, relayed in his own words.
**Scope:** Decisions only. Each one records what it unblocks and what stays open; none of them authorizes a release, an operational account or a gate closure beyond the sentence quoted.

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

## Still open

**3. The price basis** — what a price must be checked against when it is entered. He asked for an explanation; the answer is with him.
**5. Cost types** — the five proposed values. He asked for an explanation; the answer is with him.
**9. Independent approver** — whether the role that approves owner-drafted POs and counts also covers order cancellations and amendments. He asked for an explanation; the answer is with him.

## What this does not authorize

No payment integration, no checkout, no order placement, no price activation, no publication, no tax computation. DG-01, DG-03, DG-04, DG-05, DG-06 and DG-07 remain open, as do DEP-005, DEP-006, DEP-007, DEP-011, DEP-014, DEP-015, DEP-021, DEP-022, DEP-024, DEP-025, DEP-034 and DEP-038.
