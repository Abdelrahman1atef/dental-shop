---
name: global-rule-08-blocprovider-placement
description: Load when adding or editing any route or screen wiring — applies Global Rule 08: BlocProvider goes in the feature router only, tied to the route lifecycle.
---

# Skill: Global Rule 08 — BlocProvider Placement (Router Only)

Source: `.agents/rules/00_global_rules.md` §8.

## The Rule

- `BlocProvider` MUST be in the **feature router** (`router/feature_router.dart`) — never in a
  View, Section, or Widget.
- Cubit lifetime is tied to the route: disposed automatically when the route pops.
- Start async work inside `create:` with the cascade operator.
- 🚫 No `MultiBlocProvider` wrapping the whole app for feature cubits — each route provides its own.

## How to Apply

```dart
GoRoute(
  path: RouterNames.products,
  builder: (context, state) => BlocProvider(
    create: (_) => sl<ProductsCubit>()..getProducts(),
    child: const ProductsView(),
  ),
),
```

- If a screen needs several cubits, use nested `BlocProvider`s (or `MultiBlocProvider`) *inside
  the route builder* — still router territory.
- Pass route params (e.g. `auctionId`) to both the cubit method and the view constructor.

## Focus Checklist

### Productivity
- Routing creates the cubit and kicks off the first fetch in one line — no init ceremony.

### Code Quality
- Views stay constructible in isolation (`const ProductsView()`), which keeps them testable.

### Scalability
- Cubit garbage-collection is automatic; reopening a screen gets a fresh state. No manual
  dispose wiring outside the cubit's `close()`.

### Debug
- State resets on back-navigation are expected (new provider per route push) — if a screen must
  survive, the state belongs in a higher route, not in a widget-level provider.