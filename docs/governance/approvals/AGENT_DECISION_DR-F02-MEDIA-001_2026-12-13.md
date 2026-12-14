# Decision — the public photograph of a product (DR-F02-MEDIA-001)

**Date:** 2026-12-13
**Authority:** the owner's standing instruction to settle business and product questions by research and
record the decision with its reason, `wamid.HBgMMjAxMDIyMzIyNzQyFQIAEhgWM0VCMDg1QjAyNkI4RTY2OEU3M0Y0NQA=`
(2026-12-12). Nothing here spends money or commits the shop to a third party.
**Authorizes:** `F02-API-029` `GET /catalog/skus/{id}/images/{media}`, whose guards state this decision. Added
2026-12-14, when the citation rule found that this record named no operation and no row cited it.
**Closes:** the empty `images` list the public catalogue has carried since the storefront was built, and the
question the draft catalogue design left open when it declined to serve media publicly until the shape was
decided.

## The rule this departs from

S02 line 611 says: "public product images re-encoded with metadata stripped, separate storage, no evidence
public."

Two of those three hold already, at upload, before anything is stored:

- **Re-encoded with metadata stripped.** `CatalogUploadProcessor::prepare` (`backend/app/Catalog/CatalogUploadProcessor.php:12`)
  sends every `media` upload through `reencodeImage` (`:41`, `:65`), which decodes the source with
  `imagecreatefromstring` (`:71`) and writes a fresh JPEG or PNG from the pixel buffer with `imagejpeg` or
  `imagepng` (`:82`, inside `:69-99`). A fresh encode carries no EXIF, no ICC profile and no ancillary chunk
  from the source, and **the store writes that output, not the upload**: the bytes in `media/` are the
  re-encoded copy. Nothing is stripped at read time because there is nothing left to strip.
- **Scanned before it is stored.** `CatalogEvidenceController.php:173` scans and `:174` stores, in that order,
  and outside tests the scanner is `FailClosedCatalogScanner` (`backend/app/Catalog/FailClosedCatalogScanner.php:7`,
  bound in `CatalogServiceProvider.php:16`), which throws `503` rather than pass an object it could not verify.
  So the public route can only ever serve an object that already passed a scanner.
- **No evidence public.** The route resolves rows in `sku_media` only
  (`backend/app/Catalog/PublicCatalogController.php`, `image()`), and `sku_media` is the public-image table.
  `product_documents` and `document_evidence` are unreachable from it, and the draft-only document rules are
  untouched.

**The real departure is the third: separate storage.** There is one private store, `catalog_private`, and
media objects live in it under a `media/` key (`CatalogPrivateStorage::store`, `backend/app/Catalog/CatalogPrivateStorage.php:18`),
the same store evidence uses under `evidence/`. The separation that exists is by key prefix and by table,
not by disk, and public delivery happens through this application route rather than through a web server
pointed at a public directory.

## Why that is safe, and what it costs

- The route never accepts a storage key. It takes the SKU id and the media id, both numeric, and reads the
  key from the row, so a caller cannot name an object.
- The bytes are bounded and sniffed again on read, exactly as the admin preview does
  (`PublicCatalogController::publicImage`): not a JPEG or a PNG is `503`, and so is anything whose dimensions
  no browser should decode.
- What may be read is decided by `publication_status = 'published'`, which is the same decision that puts the
  product in front of a buyer at all. Serving a published product's photograph publicly is what publishing
  means; it is not a second disclosure decision.
- The cost is that a public read now touches the same disk as private evidence, so the disk is no longer
  reachable only by authenticated code. The mitigation is the route shape above rather than a second disk.
  If a later deployment wants the separation in hardware, it is a storage profile change behind this same
  operation, and this record does not stand in its way.

## What this does not decide

**Image rights, and whether a supplier's photograph may be shown to the public, are the owner's answer, not
this record's.** DEP-017 (the scanner mechanism), DEP-018 and DEP-036 (image rights and the synthetic
profile) gate going live and are untouched here. So is DEP-022. This record decides the shape of the read,
not whether the shop may go live with it.
