# Guest cart: a declared delta for F03-API-001 to 004

Status: proposed. The behaviour is authorized by the owner's message quoted
below; this document exists so the two approved documents that no longer describe
the code are corrected in the open rather than by silence.

## The authority

One message from the owner, 2026-12-12 22:46:02,
`wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDgwMjZCMjYzNTE2OUMwQ0JENgA=`:

> خلى فكره ال login لما يجيى يشترى فعلا مش لازم اول ما يدخل

The login belongs at the moment of buying, not at the door. That sentence is
what makes a cart a visitor may fill, with the account arriving at checkout,
the intended reading rather than a workaround.

## What this delta changes

**1. The actor class of four approved rows, and the rows themselves.** F03-API-001 `GET /cart`,
F03-API-002 `POST /cart`, F03-API-003 `PUT /cart/items/{skuId}` and F03-API-004
`DELETE /cart/items/{skuId}` are approved with principal `C` (an authenticated
customer). They become `C|G`: a customer from the session, or a visitor holding
the guest cart cookie. `G` is added to the auth legend in S02 line 19 as "a
visitor holding the guest cart cookie, own cart scope only", the four rows are
edited in place, and the four entries in
`docs/architecture/api-operation-index.json` move with them so the approved
document and the index agree. Nothing else in those rows changes: the absolute
quantity, the version tag on every write, the idempotency key and the price the
buyer saw all stay as approved.

**2. The `carts` table.** S01 describes the cart without an owner column for a
visitor. This delta adds:

- `customer_id` becomes nullable;
- `guest_token_hash CHAR(64) NULL`, the sha256 of the token in the guest cookie,
  so the raw token never reaches the database;
- `carts_one_owner`, a check that keeps exactly one of the two set on every row;
- `one_active_guest_cart`, a unique key on `(guest_token_hash, active_marker)`,
  which is what makes one active cart per visitor true when two requests open one
  at the same moment.

The existing `one_active_cart (customer_id, active_marker)` key still holds for
customers, because MySQL treats NULLs in a unique key as distinct.

## What this delta does not change, on purpose

**Orders stay customer-only.** S01 line 2320 lists `guest checkout` among the
things not to build, and S02 API-R054 reads "No guest order or saved addresses or
silent substitution." S01 line 1862 also says checkout validates a signed-in
principal. So the cart is open to a visitor and the order is not, which is what
the owner's sentence asks for: the login arrives at the moment of buying, before
the order exists. Nothing in this delta creates an account for a visitor, and
`orders.customer_id` stays `NOT NULL`.

**The address is not stored server-side for a visitor.** There is no
guest-reachable operation that takes an address, and the checkout quote keeps
only a hash of it. The delivery form survives the sign-in in the storefront, and
the cart merge carries the cart and the price the visitor saw.

## Declared drift, not introduced here

S01 line 663 declares `carts.state` as `('draft', 'converted', 'abandoned')`.
The migration that created the table uses `('active', 'ordered', 'abandoned')`,
and did so before this branch. The code is consistent with the migration and the
approved lifecycle wording (`active` cart, cart converted at order), so this
delta records the drift rather than silently matching one side to the other. If
the owner wants S01 to be the single source, the fix is a rename in a migration
of its own, not a quiet edit here.

## Two review notes, and how the code answers them

- **`__Host-` requires `Secure`, so a false secure flag over https would drop the
  cookie and break guest carts silently.** The guest cookie now carries `Secure`
  when either the configured flag or the request scheme says so, because the
  prefix is only accepted with that attribute. A plain-http local run still works
  with the flag off.
- **The `customer_identity.enabled` kill switch no longer covered the cart.** In
  the cart's optional mode the switch now decides the identity, not the cart: with
  identity off, the request continues as a visitor and no session is read, so the
  cart degrades to guest-only instead of the switch being bypassed.

## Consequences to keep in view

- A guest cart is reachable by anyone holding the token, which is the point; the
  token is 32 random bytes, stored only as a hash, in an HttpOnly, SameSite=Lax,
  `__Host-` cookie.
- A visitor's cart is abandoned, not deleted, when it is merged into a customer
  cart, so the history of what they filled is not lost.
- The one-active-cart rule is now enforced by two different mechanisms, a
  customer lock and a unique key, because a guest has no customer row to lock.
