# Controlled delta — the public photograph of a SKU (F02-API-029)

**Status:** proposed, implemented behind the release gates below.
**Decision:** DR-F02-MEDIA-001
**Closes:** the gap that left every public `images` list empty, so a storefront built on this contract
had nothing to show a buyer.

## The operation

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F02-API-029` | GET | /catalog/skus/{id}/images/{media} | `{}` | `binary image/jpeg or image/png` — 200 |

The guards, stated here because the contract table carries four cells and no room for them: published
SKU only; unlinked media and a media row belonging to another SKU answer 404; the response carries a
strong validator and a public cache directive; PERM-01; FR-CAT-001.

Public by flag, so it reads no customer session. It serves the same private objects the admin preview
(`F02-API-026`) serves, with the same sniffing and the same dimension bounds: a file that is not a JPEG
or a PNG, or one whose dimensions no browser should decode, is refused as `503` rather than served.

**Those objects are the re-encoded copy, not the original upload.** Every `media` upload goes through
`CatalogUploadProcessor::reencodeImage`, which decodes the source and writes a fresh JPEG or PNG from the
pixel buffer, so EXIF, ICC and every ancillary chunk are gone before the object is stored, and the scan runs
before the store. What this route serves has therefore already been stripped and already passed a scanner.
The decision record is DR-F02-MEDIA-001.

**What a stranger may see is decided by one rule.** `publication_status = 'published'`. A draft, a SKU
under review and a disabled SKU all answer `404`, not `403`, for the reason the detail route already
answers that way: a visitor has no business learning that an unpublished product exists. A media row
whose `unlinked_at` is set is gone, and a media row belonging to another SKU is not found through this
path.

## The URL the projection emits

`/api/v1/catalog/skus/{sku id}/images/{media id}`, built in the projection, never stored.

The identifier in the path is the same `id` the public `Sku` and `Product` DTOs already carry, so a
client concatenates nothing and learns no second identifier. The form matters more than it looks: the
client accepts an absolute `http(s)` URL or a path rooted at the site, and drops anything else without
failing the parse, so a storage key or a scheme-relative path would leave a product with no picture and
no error to show for it. The test asserts the exact string for that reason.

## Order, and what is not added

`images` is ordered by `sort_order`, then by id. The first entry is the one a grid shows, and there is no
primary flag and no reorder operation: a second field saying "this one is first" would be a second thing
to keep in step with the first, and the owner already sets the order when he uploads. The `Media` DTO is
unchanged.

A `Product` carries the images of its **published** variants in that same order, so the browsing grid has
a picture without a second call. Its detail answer still carries the variants, each with its own images.

## The pack line the card leads with

`Product` gains `pack_variants` in its DTO at S02 line 99 as well as in the projection: the distinct pack
lines of its **published** variants, in variant order,
each one the bilingual string `skus.pack_variant` already stores (`علبة 100 / box of 100`). No second
shape is invented for it and nothing is translated again.

A list rather than one string, because a product group is exactly the case where the packs differ. The
card can print the first, join them, or print the pair; what it must not do is print one variant's pack as
the group's, which is a claim about the other variants that nothing supports. A draft variant's pack is not
in the list, for the same reason its image is not.

## Caching

`Cache-Control: max-age=300, public` with a strong `ETag` derived from the stored object. The bytes behind
a URL change only when the owner replaces the image, which changes the storage key, so the validator is
stable and a conditional request answers `304`. Five minutes is short enough that a replaced photograph
stops being served quickly and long enough that a grid does not re-fetch on every scroll.

## What this does not decide

Image rights and the synthetic-profile question (DEP-036) gate *going live*, not the shape of this
operation. Public delivery to a real visitor also waits on DEP-017 and DEP-018 like the rest of the
storefront. Nothing here changes the admin preview, the upload rules, or which media a draft may hold.
