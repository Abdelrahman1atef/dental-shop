---
name: global-rule-04-custom-widgets
description: Load when adding any UI component or noticing repeated UI in this repo — applies Global Rule 04: never repeat UI code; core-first reuse; extract reusable widgets.
---

# Skill: Global Rule 04 — Custom Widget Policy

Source: `.agents/rules/00_global_rules.md` §4.

## The Rule

- **Never Repeat UI Code**: if the same UI appears more than once, extract a widget.
- **Core First**: prefer existing core widgets (`CustomButton`, `CustomTextField`, `CustomAppBar`,
  `AppStateMessage`, `StateBuilder`, `AppGlassContainer`, ...) before anything else.
- **Reuse**: if no widget exists, create a reusable one — in `core/common/widgets/` when it is
  app-agnostic, in the feature's `widgets/` when feature-specific.

## How to Apply

- Grep `lib/core/common/widgets/` before drawing any raw Material widget.
- When a second screen needs a widget built for the first, promote it to `core/` in the same
  change (and keep it generic — no client-specific strings).
- Group core widgets into existing subfolders (`buttons/`, `inputs/`, `state/`, `layout/`, ...).

## Focus Checklist

### Productivity
- One `app_search` in core saves 20 copies — search core first, always.

### Code Quality
- A reusable widget has a `const` constructor, typed params, and `key` passed through.

### Scalability
- New features compose from `core/` instead of forking it.

### Debug
- A widget changed in `core/` fixes every screen that uses it — one grep for the class name
  tells you the blast radius.