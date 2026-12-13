# Controlled delta — the storefront chrome he writes (extends F03-API-010, F14-API-041 and F14-API-042)

**Status:** proposed, implemented.
**Owner's instruction:** `ingressevent-01M9QAHXS5ZJ705H6KM8WMZN23`, 2026-12-13 11:08:16 EET, from his
verified number, quoted as he typed it rather than tidied:

> بص حاول كل المحتواى دا اقدر اغيره و اتحكم فيه من صفحه الادمن عايذ اخلى ال front و ال mobile dynamic و الادمن يتحكم فيه براحه خاااالص

His spelling is his: the record's value is that the sentence is his, not a corrected version of it.

**Ownership note:** the three operation rows this extends are owned by
`F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md`, which stays their `controlledSource`. This document records the
extension; the rows themselves live in that delta's contract table and moved there, so the two never disagree.

## What it adds

No new operation. One public read and one owner-only write already exist for storefront text, and a second way
to store the same thing is what the instruction above argues against.

- `F03-API-010 GET /checkout/storefront-text` takes `?locale=ar|en` (default `ar`) and its answer gains
  `content: {hero:{title,subtitle,cta_label}, trust:[{title,subtitle}], topbar:{phone,hours,notice},
  footer:{note,address}}`, **resolved**: a stored value wins, an empty one falls back to the built-in default, because
  an empty hero is a state the shop cannot be in. Public and cacheable for 60 seconds with the document tag.
- `F14-API-041 GET /admin/settings/storefront-text` takes the same `locale` and answers the **stored** values
  with `null` where nothing is stored, beside `defaults` and `public_cache_seconds`. An empty field never looks
  like a saved value on his screen, and the number is what the admin screen says out loud, because he will save
  a title, look at the shop, see the old one and conclude it did not save.
- `F14-API-042 PATCH /admin/settings/storefront-text` gains a third variant: the body is exactly one of
  `{payment_option}`, `{refund_policy}`, `{content:{...},locale}`. Same `If-Match`, same owner-only rule, same
  CSRF binding, one audit row per write.

**The tag covers the whole document, both locales included.** One screen cannot overwrite the other's blocks
with a tag it read before that write landed.

## Storage

`storefront_content` holds one row per locale, every text column `NOT NULL DEFAULT ''`, where `''` means
nothing stored. `storefront_content_trust_items` holds the ordered strip: `UNIQUE (locale, sort_order)`,
`CHECK (sort_order < 6)`, both texts non-empty. The list is replaced wholesale in one transaction that also
bumps the parent version, so the order is the database's and not a promise the write path makes.

## Plain text only

Every value is trimmed and bounded, control characters are refused, and a `<` or a `>` is refused with
`STOREFRONT_CONTENT_HTML_REJECTED`, whose message names the two characters in his words: "الرموز < و > غير
مسموحة في النصوص". A content screen that answers "invalid" to a character he cannot see is the thing that
stops him using it. Nothing is escaped or rewritten on the way out: the public read serves what was stored.

## What this does not decide

Any storefront text not named here (product copy lives on the product, and the refund policy stays where it
is), per-locale versions of the payment options, and any content approval workflow: the owner writes, the
owner publishes, which is the same rule the rest of the storefront text follows.
