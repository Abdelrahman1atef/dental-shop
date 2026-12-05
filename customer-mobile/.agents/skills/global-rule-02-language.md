---
name: global-rule-02-language
description: Load when writing or reviewing any Dart code in this repo — applies Global Rule 02: English comments and English identifiers only.
---

# Skill: Global Rule 02 — Language & Communication

Source: `.agents/rules/00_global_rules.md` §2.

## The Rule

- Write code comments in English.
- Use English for variable names, class names, and function names.

## How to Apply

- Any doc comment (`///`) or inline comment (`//`) is English. Arabic belongs only in
  `assets/translations/*.json` values — never in code strings or comments.
- Identifiers: `isBalanceVisible`, `getProfile`, `AuctionModel` — transliterate Arabic screen
  names in comments as `"المحفظة" (wallet)` when helpful, but keep the prose English.
- UI strings are translation keys (`'wallet.my_wallet'.tr()`) — key names are English.

## Focus Checklist

### Productivity
- Copy the doc-comment style of the neighboring file (many files quote the SRS use case in
  Arabic — that is accepted only inside otherwise-English comments).

### Code Quality
- No mixed-language identifiers (`walletPageWallet`) and no transliterated names.

### Scalability
- Files travel between apps; English comments + keys keep them copy-safe.

### Debug
- grep for Arabic is easy (`[\u0600-\u06FF]`) — a clean hit list should show zero in code
  strings.