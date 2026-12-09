---
name: global-rule-13-code-style
description: Load when writing or reviewing any Dart file — applies Global Rule 13: naming, SOLID, composition, const, relative imports, spacing extensions, zero-analyze.
---

# Skill: Global Rule 13 — Code Style & Quality

> For Customer Mobile, the required analyzer command is `flutter analyze`. The generic
> `dart analyze` wording below does not replace the Flutter project command. Do not run
> automatic formatting; see `09_coding_standards_quality.md`.

Source: `.agents/rules/00_global_rules.md` §13.

## The Rule

- **Naming**: camelCase variables/functions, PascalCase classes, snake_case files,
  private `_` for privates.
- **SOLID** strictly; **composition over inheritance**.
- **const** everywhere legal; no magic numbers — `AppSizes.*` / `AppSizes` values.
- **Relative imports inside `lib/`** — never `package:<this_app>/...` (features are copied
  between apps; `package:` only for third-party/SDK packages).
- **Spacing**: `16.ph` / `12.pw` extensions — never a raw `SizedBox` for spacing.
- **`dart analyze` MUST pass with zero warnings/errors.** (`dart format` is not enforced.)

## How to Apply

- `dart analyze` after every change set — treat warnings as fixes, not notes.
- New file → `relative` imports only; verify no `package:public_services/...` sneaks in.
- Spacing-only gaps use the `AppSizes` extension; structural gaps (12px between distinct
  blocks) stay explicit paddings from `core/theme/app_spacing.dart`.

## Focus Checklist

### Productivity
- Modern autocomplete + analyzer discipline: the compiler is the first reviewer.

### Code Quality
- `const` on every constructor & literal that compiles — analyzer will tell you (`use_const` lint).

### Scalability
- Relative imports mean a feature folder can be lifted into a new app without a package rename.

### Debug
- Zero-analyze baseline makes regressions stand out; a new warning after an edit points at the
  edit.
