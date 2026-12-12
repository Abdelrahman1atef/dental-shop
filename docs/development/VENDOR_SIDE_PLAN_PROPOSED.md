# Vendor side: implementation plan

Status: plan only. Nothing here is built, no branch, no migration.

Owner's decision, 2026-12-12 23:17: the vendor side does not start now. It is
written down so it can be picked up as a whole rather than rediscovered.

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
  approved price), 017 unpublish, 018/019 documents and their review with
  `DecisionInput` (reason plus evidence), 020/021 media.
- **Roles and permissions**: `admin_roles`, `admin_role_assignments`, operation
  codes per API row, `authorize($request, 'F02-API-0xx', PERMS)` at the
  enforcing line.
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

**About three weeks of focused work** (21-30 days): two weeks for identity,
ownership, catalogue and moderation, one week for commission, statement and
screens. Phase 1 is 25% of the whole and should not be compressed.

## Contract effects, all declared

- A new principal type (vendor) is in neither S01 nor S02.
- `skus.vendor_id` is a schema delta.
- `vendors` and `vendors.commission_rate` are new tables and columns.
- `order_lines.vendor_id` is a snapshot column on an existing table.
- New F02/F04 operation rows for the vendor surface and the statement, and the
  operation-count pin moves with them.
- DG-01's publication grant is written for staff; a vendor moving `draft →
  review` needs its own grant, not a widened staff one.

None of these is payment, so under the owner's standing instruction they are
decisions taken and recorded here rather than questions for him. The two that
are his: **the commission rate itself**, and **any payout**.

## What does not move

The public catalogue (published only), cart, checkout, orders, stock,
reservations and pricing. A vendor submitting products touches none of them,
because an unpublished SKU is already invisible and unsellable.
