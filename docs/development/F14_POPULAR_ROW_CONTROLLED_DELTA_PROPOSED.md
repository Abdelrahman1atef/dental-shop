# Controlled delta — the "most ordered" row's source (extends F14-API-041 and F14-API-042)

**Status:** proposed, implemented.
**Owner's instruction:** `ingressevent-01M9QQ8KMKDTB9DNZ78JY503QT`, 2026-12-13 14:50:22 EET, from his verified
number, quoted as he typed it rather than tidied:

> الاكثر طلبه خليه ب switch يا auto من system يا الادم يضيف بنفسه

His spelling is his: the record's value is that the sentence is his, not a corrected version of it.

**Ownership note:** the two operation rows this extends are owned by
`F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md`, and `F03_STOREFRONT_CONTENT_CONTROLLED_DELTA_PROPOSED.md` is the
`controlledSource` of the `storefront-text` reads and writes. This document records one more body variant on the
same operation and the two tables behind it. The rows themselves stay in that delta's contract table.

## What it adds

No new operation, and no new path. `F14-API-041 GET /admin/settings/storefront-text` answers one more block,
`popular`, and `F14-API-042 PATCH /admin/settings/storefront-text` gains a fourth variant whose body is exactly
`{popular:{mode?, skus?}}`. Same `If-Match` on the document tag, same owner-only rule, same CSRF binding, one
audit row per write.

- `popular.mode` is `auto` or `manual`. `auto` ranks by what actually sold; with no sales it falls back to
  newest. The read answers `skus` in both modes, because the list is his either way: switching to `auto` and
  back must not lose the order he picked, so `mode` alone decides which source the storefront renders and an
  empty list means he has picked nothing yet.
- `popular.skus` is the ordered list he picks in `manual`: at most 12 entries, each
  `{sku_public_id, sku_code, name_ar, name_en, state}` where `state` is `available`, `sold_out`,
  `unpublished` or `missing`.

**The tag covers the whole document, this block included.** A screen that read the tag before another write
landed is refused, exactly as for the content blocks.

## Storage

`storefront_popular` is one row (`CHECK (id = 1)`): `mode` in `auto|manual`, a `version`, and `updated_by`
referencing `admin_users`. Shop-wide, not per locale: a row of products is not language-specific, and storing it
per locale would let the Arabic tab and the English tab disagree about what is popular.

`storefront_popular_skus` holds the order: `UNIQUE (sort_order)` and `UNIQUE (sku_id)`, `CHECK (sort_order < 12)`,
`sku_id` nullable with a foreign key to `skus(id)` that **nulls on delete rather than cascading**, and
`sku_code` snapshotted beside it.

That choice is the point of the table. A cascade would erase a row from a list he curated the moment the SKU
went, which is a silent edit of his screen. Instead a deleted entry keeps its place, keeps the code he picked it
by, and reads as `missing`. A write can keep such an entry (by its code) but cannot invent one: an entry with no
live SKU is accepted only when this list already held that code. The list is replaced wholesale in one
transaction that also bumps the parent version, so the order is the database's rather than a promise the write
path makes.

## What this does not decide

The public read that renders the row on the storefront (it lands with the home screen, which is what the row is
for), how `auto` counts sales beyond the ranking rule already in F06, and any per-locale variant of the list.

## Tests

`F14OwnerSettingsGrantMySqlTest` reaches the endpoint through the real owner login, TOTP exchange and ETag
chain: the default mode, the round trip of an order, `sold_out` and `unpublished` keeping their places, a
deleted SKU keeping its entry and its code through a reorder, a 412 under the tag the first save invalidated,
and a 422 for an id that is not a SKU with the list unchanged afterwards.
