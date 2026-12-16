# shared/design

The one authored source of the KelanCare design layer. Neither application imports this folder.

## Why copies instead of a package

`docs/04_React_Web_Architecture_and_Rules_APPROVED.md` §2 keeps the two React apps independent: no
cross-app imports, no required shared package. §16 D16 asks for one token vocabulary with values
set once. Both are satisfied by authoring here, copying into each app's `core/theme/`, and failing
the build when a copy drifts: `src/core/theme/design.contract.test.ts` compares the app's
`tokens.css`, `base.css` and `components.css` against these files byte for byte.

## Changing a token

1. Edit the file here.
2. Copy it to `customer-web/src/core/theme/` and `admin-web/src/core/theme/`.
3. Run `npm run test` in both apps. If a copy is stale, the contract test names the file.

Never edit an app's copy directly: the next run of the test will fail and the fix is to re-copy,
which throws the edit away.

## What may hold a raw value

- `tokens.css` — everything. This is the only file where a colour, a size or a radius is a literal.
- `components.css` — optical sizes inside a component (a 6px gap inside a pill, a 32px pager
  button). Nowhere else.
- `base.css` — nothing; it only reads tokens.

Feature CSS in either app may not introduce a literal colour, size or radius. The contract test
counts literals in the app stylesheet and fails if the count goes up; each screen slice lowers it.

## What is not mirrored here

`customer-web/src/core/theme/shell.css` and `storefront.css` are app-owned: the storefront's frame and
page layers. They have no twin in this folder and no byte-for-byte check, on purpose. They read the
tokens defined here and nothing else; each has its own literal budget in the app's
`design.contract.test.ts`. Do not copy either into `shared/design/`, because the identity test would
then fail with nothing to say why. (Carry-over from the #355 review, not new work in this slice.)
