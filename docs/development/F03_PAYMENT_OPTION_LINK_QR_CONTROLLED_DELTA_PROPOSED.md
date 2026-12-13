# Controlled delta — a payment option's link and QR (extends F14-API-042 and F03-API-010)

**Status:** proposed, implemented.
**Owner's instruction, and what it does not say:** `ingressevent-01M9N39JD1CE5RJDXXB5F93FK0` sets the manual payment
flow: Egypt first, shipping set aside for now, InstaPay and Vodafone Cash, the buyer chooses and is shown the number or
account to send to and sends a screenshot of the transfer, and the data stays demo data for now.
`ingressevent-01M9QAHXS5ZJ705H6KM8WMZN23`, 2026-12-13 11:08:16 EET, asks that everything the storefront shows be
changeable from the admin panel, with the web front and the mobile app both reading it dynamically.

Neither sentence names a link or a QR. This delta is the reading of them: an instruction the buyer has to follow is one
of the things he changes without a deploy, and a payment instruction that shows where to send money is exactly the kind
of text that carries a destination link and, in Egypt, a QR. The columns are therefore this agent's decision under the
standing grant to settle business questions by research, recorded here as the agent's decision and not as his words.

**Ownership note:** the two operation rows this extends are owned by `F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md`, and
`F03_STOREFRONT_CONTENT_CONTROLLED_DELTA_PROPOSED.md` is the `controlledSource` of the `storefront-text` reads and
writes. The rows stay in that delta's contract table; this document records the extra body keys and the answer shape.

## What it adds

No new operation and no new path.

- `F14-API-042 PATCH /admin/settings/storefront-text` — the `payment_option` variant's body is now seven keys:
  `{payment_option:{code,destination?,instructions?,link?,qr_evidence_id?,is_enabled?,sort_order?}}`. It was five.
  `link` must be an absolute `http` or `https` URL; `qr_evidence_id` must name a `payment_qr` document staged by the
  same admin. Same `If-Match` on the document tag, same owner-only rule, same one audit row per write.
- `F03-API-010 GET /checkout/storefront-text` — each entry of `payment_options` now carries `link` when one is set, and
  `qr` as `{mime_type, base64}` when a QR is attached. An option with no link renders no link and one with no QR renders
  no image; neither is an empty string.

## Why the QR is bytes and not a URL

The QR is a `document_evidence` row in private catalogue storage, like every other piece of evidence in this repo. A URL
into that storage would have to be either public, which publishes a shop's payment account image to anyone who guesses
it, or a signed link that expires, which the storefront cannot refresh because it renders the whole block in one
response. Embedding the bytes keeps the document private, keeps the read one request, and keeps the storefront from
needing a second endpoint that serves one image per option. The size is bounded by the same media limits the catalogue's
image pipeline already enforces, and the read re-checks the mime type and decodes before it answers, so a stored file
that is not an image answers without a QR rather than with a broken one.

## Storage

`payment_options.link` is `VARCHAR(500) NULL`. `payment_options.qr_evidence_id` is a nullable foreign key to
`document_evidence(id)` with `ON DELETE RESTRICT`, so a document that a live option points at cannot be removed. The
`payment_qr` document type is added to both CHECKs that name document types, by reading the live clause, asserting the
type an earlier feature depends on is present and the new one is absent, and writing the full list back.

`down()` refuses to run while any option holds a link or a QR: both are the owner's own words or his own upload, and
dropping the columns would delete them with no record.

## Tests

`F03StorefrontTextMySqlTest` covers the write and the read: a link is accepted and served, a relative or non-http link is
refused, a QR staged by another admin is refused, an option with neither renders neither key, and a stored PNG comes back
as `{mime_type, base64}` through the same fixture the catalogue uses for product images.
