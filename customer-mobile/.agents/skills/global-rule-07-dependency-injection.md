---
name: global-rule-07-dependency-injection
description: Load when wiring new cubits, repos, data sources, or services into the app — applies Global Rule 07: GetIt locator, feature DI modules, sl<X>() resolution.
---

# Skill: Global Rule 07 — Dependency Injection (GetIt)

Source: `.agents/rules/00_global_rules.md` §7.

## The Rule

- **GetIt** (`lib/core/locator/`) is the single service locator.
- Every feature registers its cubits, repositories, and data sources in its own `di/` module
  (`feature_di.dart`), wired into the locator.
- Resolve with `sl<XCubit>()` — router `create:` uses it; never `GetIt.I` sprinkled
  around, never manual `X()` construction inside widgets.

## How to Apply

- Look at `lib/features/wallet/di/wallet_di.dart` as the canonical module.
- Register lazy singletons (`registerLazySingleton`) for data sources/repos, and cubits via the
  locator so routes can `..init()` them.
- Keep `ServiceLocator.init()` order in `main.dart` in mind — session/Hive must be ready before
  features that depend on it are resolved.

## Focus Checklist

### Productivity
- Adding a feature = one `feature_di.dart` + one registration call in the locator — nothing else.

### Code Quality
- No `GlobalKey`s, no service singletons captured in widgets — everything flows through `locator`.

### Scalability
- Modules are swapped per feature without touching callers (interface + impl in one repo file).

### Debug
- A missing registration fails loudly at `sl<X>()` — grep `register` for the exact name;
  a wrong lifecycle shows up as a disposed-cubit error, never inside business code.