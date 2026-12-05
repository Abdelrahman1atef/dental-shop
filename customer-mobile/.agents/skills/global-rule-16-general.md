---
name: global-rule-16-general
description: Load when creating a brand-new feature folder or scaffolding a new screen — applies Global Rule 16: full feature skeleton, per-section-type files, senior-quality code.
---

# Skill: Global Rule 16 — General (New Features & Scaffolding)

Source: `.agents/rules/00_global_rules.md` §16.

## The Rule

- New features get the **full folder structure**: `cubit/`, `data/` (`data_source/`, `model/
  requests/`, `model/responses/`, `repo/`), `di/`, `router/`, `presentation/` (`views/`,
  `sections/`, `widgets/`).
- One file per section type: `feature_appbar_section.dart`, `feature_body_section.dart`,
  `feature_fab_section.dart`.
- Write like a Senior Flutter Engineer: Clean, Scalable, Maintainable.
- When a convention changes during work, or a rule contradicts the code → update the
  `.agents/rules/*.md` and the matching skill in the same change (a stale rule is a bug).

## How to Apply (scaffold order)

1. Run the `create-feature` workflow (`.agents/workflows/create-feature.md`) as the skeleton.
2. `data/` first: endpoints file → request/response models (`ParseUtils`) → data source →
   repo returning `ApiResult<T>`.
3. `cubit/`: states (`StateStatus` + `copyWith`) → cubit consuming the repo via `.fold()`.
4. `di/feature_di.dart` → register in `core/locator/`.
5. `router/`: route names + `GoRoute` with `BlocProvider(create: ...)`.
6. `presentation/`: view (Scaffold, one BodySection) → body/appbar/fab sections →
   widgets (< 100 lines each).
7. Translation keys in `{ar,en}.json` for every user-facing string.
8. `dart analyze` clean, and run `global-rule-15-forbidden-practices` self-review.

## Focus Checklist

### Productivity
- The feature skeleton is standardized, so each new feature delays zero decisions — copy it.

### Code Quality
- Follow the `wallet` feature as the reference implementation of the full stack.

### Scalability
- Every folder has one job; a 37th feature lands the same way the 1st did.

### Debug
- Consistent structure means the known-debug recipe applies everywhere:
  `fold()` failure → `userMessage`; rendering issue → `StateBuilder`; layout issue → edge-to-edge
  header inset.