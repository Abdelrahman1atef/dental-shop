# Vendor side: implementation plan

Status: plan only. Nothing here is built, no branch, no migration.

## Authority, quoted

- 2026-12-12 23:13:16 EET, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDUzRjRERjMxMjk4QkVDRDkwMAA=`,
  his words: "فل عليك و صح منضمن الحسبان هنحتاج نضيف فى السيستم جزء جديد و هو هيبقا فيه شخص او متجر او مورد يقدر يخش و يضيف المنتجات بتاعته او اى حاجه تخصه فى السيستم و الادمن يراجعها دى ممكن تاخد وقت اد ايه ؟"
- 2026-12-12 23:16:02 EET, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDc1NEI3RTdEMEUyMEIwRjQ5RgA=`,
  his words: "لاهو ملوش دعوه بغيره و هيبقا فى الاغلب احنا كا متجر و نعرض منتجه فى متجرنا هيبقا بعموله متفق عليها"
- 2026-12-12 23:17:46 EET, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDQyNzVCNzI4QjcwNkVGREQyRQA=`,
  his words: "لا الجزء دا بس هنجهزه كا خطه تنفيز نخاص بس الى كنا شغلين عليه نجربه و بعد كدا نضيف دا"
  — that is the decision this document records: finish and test what is in flight, and
  the vendor side is a separate plan for later.
- 2026-12-12 23:10:41 EET, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`,
  his words: "لو محتاجه قرار تجارى او بسنيس ابقا ابحث عنه على النت على احسن طريقه للمعالجه عشان انا لو طولت و مردتش عليك"
  — the standing instruction this plan applies to the decisions it takes itself.

He approved **the direction and the model**. He has not approved any of the schema
or contract changes below; each is marked as a proposed delta that needs his word
before its phase starts.

The model, from his own description: a vendor (a person, a shop or a supplier)
signs in, adds their own products, and an admin reviews them before they go
live. **The shop sells and takes the money**; the vendor never sees another
vendor's products and never handles payment. The shop earns an **agreed
commission** on what the vendor's products sell.

That is the restricted model, and it is the one this plan covers. It excludes
marketplace payouts, per-vendor order handling, vendor fulfilment and vendor
reporting beyond their own statement.

## What already exists (do not rebuild)

- **The publication machine**: `skus.publication_status` is
  `draft, review, published, disabled`, enforced by CHECK, with
  F02-API-015 submit-review, 016 publish (DG-01 publication grant plus an
  approved price), 017 unpublish, 018/019 documents and their review, where
  F02-API-019 takes `{decision, reason}` and the evidence is optional in
  `DecisionInput`, and 020/021 media.
- **Roles and permissions**: `admin_roles`, `admin_role_assignments`, and the
  operation id as the second argument at every enforcing line, with a third
  argument that differs by controller: a permission-code array in
  `PurchasingAuthorization::authorize($request, 'F07-API-0xx', ['PERM-06'])`
  and a bool write flag in `CatalogEvidenceController::authorize($request,
  $operation, true)` (line 420 in the current tree), which is the shape an
  F02 reader meets first.
- **The admin surface** that already renders drafts, evidence and publication
  (the DraftCatalog panel), and the universal admin audit.
- **Order attribution chain**: order line → `skus.id` → vendor, once the SKU
  carries a vendor.

## Phases, riskiest first

**Phase 1 — vendor identity and scoping (5-7 days).**
`vendors` table; vendor accounts as a scoped principal (either an
`admin_users` row with a vendor role and `vendor_id`, or a dedicated guard, to be
decided in the delta); vendor sessions reusing the admin session machinery; a
`vendor_id` on the request context; a scope check at every catalogue query, with
a test per query that a vendor cannot read or write another vendor's rows. This
is first because a scoping miss is the one defect that leaks one vendor's data to
another, and everything after it depends on the scope existing.

**Phase 2 — ownership (2-3 days).**
`skus.vendor_id` nullable (today's catalogue stays vendor-less and unchanged),
indexes for the scoped reads, and the scoped list/detail paths. A null vendor
means the shop's own SKU, which is what every existing row is.

**Phase 3 — the vendor's own catalogue (4-6 days).**
Create and edit their SKUs, evidence and media, reusing the F02 commands with
their validations, reachable only inside the vendor scope. Publication stays out
of their hands: they can move `draft → review`, nothing further.

**Phase 4 — moderation (3-4 days).**
A queue of products in `review`, approve or reject with a mandatory reason, and
the vendor told why. The approved enum has no `rejected` state, so the decision
to record is: reject lands as `disabled` plus the recorded reason (no contract
change), or the enum gains a state (a declared contract delta). This plan takes
the first, because it needs no contract change and loses nothing the vendor
needs to see.

**Phase 5 — commission rate and the order-line snapshot (1-2 days).**
`vendors.commission_rate` (percentage, two decimals, 0-100, audited), and a
`vendor_id` snapshot written onto the order line at placement, so a statement
never changes when a SKU later moves to another vendor.

**Phase 6 — the period statement (2-3 days).**
Per vendor per period: gross sales, the shop's commission, the amount due. The
counting rule, decided here and to be recorded in the delta: a sale is an order
whose `payment_state` is `paid` (which mark-collected already sets); a returned
order reverses its line; refunds and settlement are DEP-007 and out of scope. The
statement is a **statement, not a payout**: paying a vendor is money leaving the
shop and stays the owner's decision.

**Phase 7 — screens (2-3 days).**
The moderation queue on the admin side, the vendor's own product list and
editor, and the statement read-only for the vendor, all reusing the table and
filter components that exist.

**Phase 8 — contract and gates (1-2 days).**
A `Vendor`, `VendorStatement` and `VendorProduct` DTO set, the new operation rows
for the vendor surface and the statement, and the `validate_foundation.py`
operation-count pin moving with them.

## Total

**About three weeks of focused work** (20-30 days: the phase ranges add up to
20 at the low end and 30 at the high): two weeks for identity, ownership,
catalogue and moderation, one week for commission, statement and screens. Phase 1
is about a quarter of the whole and should not be compressed.

## Contract effects: proposed deltas, none approved

Each of these is a change to an approved contract or a pinned schema, so each
needs the owner's word before the phase that needs it starts. They are listed
here so the scope is visible, not because they are settled.

| Proposed delta | Needs approval before | Why it is needed |
|---|---|---|
| A new principal type (vendor) in S01 and S02 | Phase 1 | Neither document has a third principal; admins and customers are the only two. |
| `vendors` table and `vendors.commission_rate` | Phases 1 and 5 | Nothing holds a vendor or their rate today. |
| `skus.vendor_id` (nullable) | Phase 2 | Ownership; null keeps today's catalogue unchanged. |
| `order_lines.vendor_id` snapshot | Phase 5 | Attribution must not change when a SKU moves vendor. |
| New vendor operation rows in S02, and the moved `validate_foundation.py` operation-count pin | Phases 3, 4 and 6 | Every new endpoint is a row, and the gate counts rows. |
| A vendor grant for `draft → review`, separate from DG-01 | Phase 3 | DG-01's publication grant is written for staff; widening it would let a vendor publish. |
| Reject as `disabled` plus a recorded reason | Phase 4 | `rejected` is not in the approved publication enum; this avoids a contract change, and is stated so the choice is visible. |

What is not a question for him, under the standing instruction above: the
internal shape of any of these, the counting rule for the statement, and the
screens. What is his: **each delta in the table**, **the commission rate
itself**, and **any payout**.

## What does not move

The public catalogue (published only), cart, checkout, orders, stock,
reservations and pricing. A vendor submitting products touches none of them,
because an unpublished SKU is already invisible and unsellable.
