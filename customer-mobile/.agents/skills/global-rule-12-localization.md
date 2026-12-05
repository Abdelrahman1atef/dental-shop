---
name: global-rule-12-localization
description: Load when adding any user-facing string, translation key, or editing assets/translations — applies Global Rule 12: easy_localization JSON, 'feature.key'.tr(), Arabic-first, no ARB/l10n.
---

# Skill: Global Rule 12 — Localization ('.tr()' JSON)

Source: `.agents/rules/00_global_rules.md` §12.

## The Rule

- Every user-facing string is **localized** — zero hardcoded strings in widgets/sections/views.
- Use **easy_localization** with JSON: `'feature.key'.tr()`.
- Keys are namespaced by feature (`'wallet.my_wallet'.tr()`), with shared groups
  `common.* / validation.* / errors.* / router.* / app.*`.
- Files: `assets/translations/{ar,en}.json` — ordered common-features-first then
  app-specific, **one blank line between top-level objects**.
- The app is **Arabic-first** (`startLocale: ar`).
- 🚫 No `context.l10n` / ARB files — the `.tr()` JSON system is the standard.

## How to Apply

```dart
Text('wallet.my_wallet'.tr())
// keys:
"my_wallet": "المحفظة",        // ar, English value in en.json
```

- Add the key to **both** `ar.json` and `en.json` in the same change.
- Parameterized strings: easy_localization `'key'.tr(args: [...])` / `namedArgs: {...}`.
- Comment-keys in `en.json` may hold English; the Arabic file is the source of truth for RTL
  phrasing.

## Focus Checklist

### Productivity
- Copy the key style of the sibling feature; the translation objects are alphabetical /
  grouped by screen — append in the right group to keep diffs tiny.

### Code Quality
- Grep check: no Arabic literal should survive inside a Dart string in `presentation/`.

### Scalability
- New language = new `assets/translations/<lang>.json` + locale config — zero code changes.

### Debug
- A missing key renders the raw key name — the mismatch is visible immediately; search the
  exact key in both JSON files.