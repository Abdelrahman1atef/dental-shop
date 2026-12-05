---
name: global-rule-05-state-management
description: Load when creating or editing any cubit or states file, or rendering state in sections — applies Global Rule 05: one state class + StateStatus + copyWith, StateBuilder rendering, no Equatable/Freezed/sealed/generated code.
---

# Skill: Global Rule 05 — State Management (Cubit + StateStatus)

Source: `.agents/rules/00_global_rules.md` §5.

## The Rule

- **Cubit only** (flutter_bloc). No Bloc, Riverpod, or Provider.
- **One state class per feature** (`<feature>_states.dart`, plural name) holding one or more
  typed `StateStatus<T>` fields + a `copyWith`. **Sealed classes are NOT used.**
- Payload lives inside the status (`StateStatus<List<X>> items`) — never a bare status next to
  a parallel payload field.
- Cubit emits states only — no navigation (use `NavigationService`), no UI logic.
- Use `context.read<Cubit>()` — never `BlocProvider.of`.
- Render every `StateStatus` through **`StateBuilder<T>`** with the feature's `Skeletonizer`
  skeleton; errors/empties come from `AppStateMessage`. Only submit-actions use
  `CustomButton(isLoading:)` + `BlocListener`.
- 🚫 No Equatable `==`/`hashCode`, no `@freezed`, no part files, no build_runner.
- Pagination: `PagingController`-in-Cubit (`.agents/rules/10_pagination_standard.md`),
  disposed in `close()`, rendered with `StateBuilderPaginated`.

## How to Apply

- `final StateStatus<T> x;` → `.initial() / .loading() / .success(data) / .error(msg)`.
- Emit via `state.copyWith(...)` — never build a state from scratch mid-flow.
- Two concerns per screen = two `StateStatus` fields (e.g. `list` + `submit`).
- Fetch on entry with the router's `create: (_) => sl<XCubit>()..load()` — never in `initState` of a widget.

## Focus Checklist

### Productivity
- Copy the closest sibling `*_states.dart` and rename — 95% of the shape is identical.

### Code Quality
- States file stays under ~60 lines: fields + initial + copyWith only. Heavy logic goes to the
  cubit, parsing to the models.

### Scalability
- New status = one typed field + one `StateBuilder` branch — no new state classes.

### Debug
- Keep an eye on `state.status` transitions via the states file alone — every branch is
  visible in one `StateBuilder`.
- The failure message is one hop: `failure.userMessage` in the section, not buried
  in the cubit.