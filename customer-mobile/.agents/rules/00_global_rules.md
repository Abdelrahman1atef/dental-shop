---
trigger: always_on
---

# 00. Global Rules — The One Document to Follow

This is the **master rule document** for every coding task in this repository. It overrides and
unifies all other `.agents/rules/*.md` files: when a deeper rule file contradicts this document,
**this document wins** — then fix the deeper file in the same change.

Each rule below has a dedicated **skill** in `.agents/skills/` (`global-rule-01-workflow` …
`global-rule-16-general`). Load the skill when a task focuses on that rule.

---

## 1. Workflow & Analysis (Pre-Coding)

Before generating any code, you MUST:

1. **Analyze existing project files**: Understand the current implementation and patterns.
2. **Understand folder structure**: Respect the established hierarchy.
3. **Identify feature organization**: Follow how features are currently separated.
4. **Search for reusable components**: Check for existing Cubits, Models, Repositories, and
   Custom Widgets.
5. **Reuse and Extend**: Always reuse existing components and extend features instead of
   creating duplicates.
6. **Never generate code blindly**: Ensure you understand the project context first.
7. **Respect existing structure**: If a structure (even if slightly different from these rules)
   exists and is consistent, adapt to it while maintaining high engineering principles.

---

## 2. Language & Communication

- Write code comments in English.
- Use English for variable names, class names, and function names.

---

## 3. Architecture & Structure (View-Section-Widget Pattern)

Feature layout (`lib/features/<name>/`):

| Folder | Contents |
| --- | --- |
| `cubit/` | `feature_cubit.dart` + `feature_states.dart` — business logic only. |
| `data/` | `data_source/` (incl. `feature_endpoints.dart`), `model/requests/`, `model/responses/`, `repo/`. |
| `di/` | `feature_di.dart`, registered via the locator. |
| `router/` | `feature_router.dart` + `feature_router_names.dart` (go_router). |
| `presentation/views/` | Stateless scaffold orchestrators, router entry points. No `BlocBuilder` here. |
| `presentation/sections/` | Logic hub — all Cubit interaction, `BlocBuilder`/`Listener`, dialogs. |
| `presentation/widgets/` | Pure UI, data in via params, callbacks out. Max ~100 lines per file. |

Shared foundation lives in `lib/core/` (network, theme, common widgets, services, session,
cache, validation, extensions, error, locator, router).

### Views — Scaffold only, nothing else

- A View contains **only** a `Scaffold`.
- **Never use the `appBar` slot** on `Scaffold` — it causes fixed-height issues, overlap
  problems and removes layout control. The AppBar lives inside the body as a normal widget.
- **No `SafeArea` — the design is edge-to-edge.** The `body` starts under the status bar and
  ends at the bottom of the phone. Status-bar / home-indicator space is the responsibility of
  the **AppBar/header widgets**, which read `MediaQuery.paddingOf(context)` and pad themselves
  (see §14).
- `body` receives exactly one section — a `XxxBodySection` — only.
- `floatingActionButton` and `bottomNavigationBar` slots still receive dedicated Sections.
- Zero logic, zero styling, zero `BlocBuilder` — pure wiring.

```dart
// ✅ correct — edge-to-edge, single BodySection, no SafeArea, no appBar slot
class ProductsView extends StatelessWidget {
  const ProductsView({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: const ProductsBodySection(),
      floatingActionButton: const ProductsFabSection(),
    );
  }
}
```

```dart
// 🚫 wrong — Scaffold appBar slot, and SafeArea instead of edge-to-edge
class ProductsView extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: ProductsAppBarSection(),           // 🚫 never use the appBar slot
      body: SafeArea(                            // 🚫 no SafeArea — edge-to-edge
        child: const ProductsBodySection(),
      ),
    );
  }
}
```

```dart
// 🚫 wrong — layout/styling/widgets directly in the view
class ProductsView extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Column(                              // 🚫 layout in view
        children: [
          ProductsAppBarSection(),
          Expanded(child: ProductsListSection()),
        ],
      ),
    );
  }
}
```

### Sections — logic + layout bridge, no styling

- Sections own **all state logic**: `BlocBuilder`, `BlocListener`, `BlocConsumer` live here only.
- Sections compose reusable widgets using `Row`, `Column`, and lightweight layout.
- Sections call cubit methods and pass data down to widgets as parameters.
- **Sections must NOT contain design code** — no colors, no padding, no decoration, no text styles.
- If a section grows large, extract inner parts into smaller widgets.
- **`XxxBodySection`** is always a `Column` — AppBar section on top, `Expanded` wrapping the
  scrollable content below.
- **AppBar sections** are plain `StatelessWidget` — no `PreferredSizeWidget`, no fixed height —
  just a normal widget inside the Column. They own the status-bar padding (§14).

```dart
// ✅ correct — Body section owns the full layout including AppBar
class ProductsBodySection extends StatelessWidget {
  const ProductsBodySection({super.key});

  @override
  Widget build(BuildContext context) {
    return Column(
      children: const [
        ProductsAppBarSection(),
        Expanded(child: ProductsListSection()),
      ],
    );
  }
}
```

```dart
// ✅ correct — AppBar section is a plain widget, no PreferredSizeWidget, no SafeArea
class ProductsAppBarSection extends StatelessWidget {
  const ProductsAppBarSection({super.key});

  @override
  Widget build(BuildContext context) {
    return CustomAppBar(title: 'products.title'.tr());
  }
}
```

### Widgets — pure UI, small, reusable

- Widgets are pure design — all data comes via constructor parameters.
- No cubit access (`context.read`) inside widgets.
- Max **~100 lines** per widget file — split aggressively into sub-widgets.
- Always use `const` constructors where possible.
- **10-file rule**: a `widgets/` (or `sections/`) folder holds at most 10 `.dart` files
  directly — the 11th forces grouping into subfolders, never merging files.

---

## 4. Custom Widget Policy

- **Never Repeat UI Code**: If UI appears more than once, extract a widget.
- **Core First**: Prefer existing core widgets first (e.g. `CustomButton`, `CustomTextField`,
  `CustomAppBar`, `AppStateMessage`, `StateBuilder`).
- **Reuse**: Reuse existing components whenever possible. If no widget exists, create a
  reusable one in `core/common/widgets/` when it is app-agnostic.

---

## 5. State Management

- Use **Cubit** (from `flutter_bloc`) — no Bloc, no Riverpod, no Provider.
- **One state class per feature** — named `<feature>_states.dart` (plural) — holding one or
  more typed `StateStatus<T>` fields from `lib/core/base/state_status.dart`, with a `copyWith`
  method. **Sealed state classes are NOT used.**
- The payload lives INSIDE the status: `StateStatus<List<ProductModel>> products` — never a
  bare status paired with a payload field of its own.
- `copyWith` is the sanctioned way to update state fields — it does not violate immutability.
- Cubit emits states only — no UI logic, no navigation inside cubit (use `NavigationService`).
- Always use `context.read<Cubit>()` — never `BlocProvider.of`.
- 🚫 No Equatable — no `==` or `hashCode` overrides on states.
- 🚫 No Freezed, no `@freezed`, no `copyWith` *generation*, no part files.
- 🚫 No build_runner generated code for state classes.
- 🚫 Never hand-roll the `isLoading`/`isError` ladder — render every `StateStatus` through
  `StateBuilder<T>`; error/empty placeholders come from `AppStateMessage`. (Only `submit`
  actions use `CustomButton(isLoading: ...)` + `BlocListener`.)

```dart
class ProductsStates {
  final StateStatus<List<ProductModel>> products;
  final StateStatus<bool> submit;

  const ProductsStates({required this.products, required this.submit});

  factory ProductsStates.initial() => ProductsStates(
    products: StateStatus<List<ProductModel>>.initial(),
    submit: StateStatus<bool>.initial(),
  );

  ProductsStates copyWith({
    StateStatus<List<ProductModel>>? products,
    StateStatus<bool>? submit,
  }) => ProductsStates(
    products: products ?? this.products,
    submit: submit ?? this.submit,
  );
}
```

- **Pagination**: always follow the `PagingController`-in-Cubit pattern from
  `.agents/rules/10_pagination_standard.md` (dispose it in `close()`), rendered with
  `StateBuilderPaginated` — never a hand-written paged list.

---

## 6. Data Models

- Models are **plain Dart classes** — no json_serializable, no Freezed, no generated code.
- Write `fromJson` / `toJson` manually (🔄 the next point overrides raw casts):
- In `fromJson` always use `ParseUtils` (`lib/core/utils/parse_utils.dart`) —
  `ParseUtils.ensureInt(json['id'])`, `ParseUtils.ensureString(json['name'])` — for type-safe
  parsing.
- One model class per file, in `data/model/requests/` or `data/model/responses/`.
- Request flows between layers via a dedicated Request Model — never scattered parameters.
- 🚫 No `@JsonSerializable`, no `@freezed`, no `.g.dart`, no part directives.

---

## 7. Dependency Injection

- Use **GetIt** (`lib/core/locator/`) as the service locator.
- Register all cubits, repositories, and data sources in feature `di/` modules, wired into the
  locator. Fetch with `sl<X>()` — never `get_it` singletons spread across features.

---

## 8. BlocProvider Placement — Router Only

- `BlocProvider` MUST be placed in the **feature router** — never inside a View, Section, or
  Widget.
- This ties the Cubit's lifetime to the route: disposed automatically when the user leaves.
- Trigger initial fetches inside `create:` with the cascade operator.

```dart
// ✅ correct — BlocProvider in the feature router
GoRoute(
  path: RouterNames.products,
  builder: (context, state) => BlocProvider(
    create: (_) => sl<ProductsCubit>()..getProducts(),
    child: const ProductsView(),
  ),
),
```

- 🚫 No `BlocProvider` inside Views, Sections, or Widgets — router only.
- 🚫 No `MultiBlocProvider` wrapping the whole app for feature-specific cubits — each route
  provides its own.

---

## 9. Networking & Results Handling

- Use **Dio** via the interface-based **`ApiConsumer`** — never Dio/http directly in a feature.
- Every backend response is envelope `{status, message, data}` → always wrap with
  **`GenericResponse<T>`** (`core/network/util/generic_response.dart`) — never a
  hand-written per-feature `XResponse` envelope.
- **`ApiResult<T>`** MUST wrap all API responses.
- **Fold Pattern**: always handle results with `.fold()`:

```dart
final result = await _repository.getProducts();
result.fold(
  onSuccess: (data) => emit(state.copyWith(products: StateStatus.success(data))),
  onFailure: (failure) => emit(state.copyWith(products: StateStatus.error(failure.message))),
);
```

- **Generics & Parsers**: API methods use generics and optional `parser` functions for model
  mapping.
- **Multipart**: use `isFormData: true` for file uploads.
- Endpoints come from the feature's `feature_endpoints.dart` — never inline URLs.

---

## 10. Data Layer (Repositories & Data Sources)

- **Data Sources Only**: All direct data operations (remote API calls, local database/cache
  queries) MUST happen inside the **Data Source**.
- **Repository Role**: The Repository MUST NOT interact with APIs or local storage directly —
  it calls the appropriate Data Source(s) and applies logic.
- **Data Merging & Syncing**: merging remote data with local data (or syncing) lives in the
  **Repository** — the single source of truth for the Cubit.

---

## 11. Error Handling & Failures

- **Centralized Error Handling**: Use `ErrorHandler.handleDioException()` or
  `ErrorHandler.handleException()` to convert errors into `Failure` types.
- **Failure Types**: use the specific classes derived from the base `Failure` class —
  `ServerFailure` (5xx/429), `ValidationFailure` (422, carries an `errors` map),
  `AuthFailure` (401), `PermissionFailure` (403), `NotFoundFailure` (404),
  `BadRequestFailure` (400), `TimeoutFailure`, `NoInternetFailure`, `NetworkFailure`,
  `CacheFailure`, `NoDataFailure`, `UnknownFailure`.
- **User Feedback**: use `failure.userMessage` for localized, user-friendly messages.

---

## 12. Localization

- All user-facing strings MUST be localized — no hardcoded strings in widgets, sections, or
  views.
- Use **easy_localization** with JSON files: `'feature.key'.tr()`.
- Keys are namespaced by feature (`'wallet.my_wallet'.tr()`), with shared
  `common.* / validation.* / errors.* / router.* / app.*` groups.
- Translation files: `assets/translations/{ar,en}.json` — ordered
  common-features-first then app-specific, one blank line between top-level objects
  (see `.agents/rules/09_coding_standards_quality.md`).
- The app is **Arabic-first** (`startLocale: ar`).
- 🚫 No `context.l10n` / ARB files — the `.tr()` JSON system is the standard.

---

## 13. Code Style & Quality

- **Naming**: camelCase for variables/functions, PascalCase for classes, snake_case for files.
- **SOLID**: Follow SOLID principles strictly.
- **Composition**: Prefer composition over inheritance.
- **Readability**: Keep files readable, maintainable, and avoid duplication.
- **Constants**: Use `const` constructors where possible; no magic numbers — use
  `AppSizes.*` / `AppSizes` values.
- **Imports**: inside `lib/`, always **relative** — never `package:<this_app>/...`, so
  features survive being copied between apps. `package:` only for third-party/SDK packages.
- **Spacing**: `16.ph` / `12.pw` extensions — never a raw `SizedBox` for spacing.
- **`dart analyze` MUST pass with zero warnings/errors** — mandatory.
- `dart format` is not enforced.

---

## 14. UI & Styling (Edge-to-Edge)

- **No Hardcoding**: never hardcode colors or text styles.
- **Theme Usage**: only `AppColors.*` and `AppStyles.*` / predefined text styles — never hex
  literals (`0x...`, `Color(0x...)`) in feature code.
- **Edge-to-Edge**: no `SafeArea` anywhere. The layout runs under the status bar and the
  bottom of the screen; **AppBar / header widgets** add the top inset themselves via
  `MediaQuery.paddingOf(context).top` (combined with their own height), and pinned bottom
  bars handle `MediaQuery.paddingOf(context).bottom`.
- **Responsive**: use responsive design patterns (`context.theme`, `context.colorScheme`,
  `context.isDark`, `AppSizes.screenPadding`).

```dart
// ✅ AppBar section pads itself for the status bar — edge-to-edge
class ProductsAppBarSection extends StatelessWidget {
  const ProductsAppBarSection({super.key});

  @override
  Widget build(BuildContext context) {
    final double topInset = MediaQuery.paddingOf(context).top;
    return Container(
      padding: EdgeInsetsDirectional.only(top: topInset),
      child: CustomAppBar(title: 'products.title'.tr()),
    );
  }
}
```

---

## 15. Forbidden Practices 🚫

- Logic, `BlocBuilder`, or widgets directly inside Views (Scaffold slots only).
- The `appBar` slot on `Scaffold` — the AppBar always lives inside the body Column as a plain
  widget.
- `SafeArea` anywhere — the app is edge-to-edge; headers own the insets.
- Design code, colors, padding, or decoration inside Sections.
- UI helper methods inside any class (`_buildHeader()`, `_buildCard()`, …) — use widget
  classes.
- Hardcoded colors or text styles.
- Business logic inside Widgets or Views.
- Direct API calls inside UI.
- Direct Database/API calls inside Repository (must use Data Source).
- Widget files over ~100 lines — split into sub-widgets.
- Duplicated features or code.
- Equatable, Freezed, or any generated code for states or models.
- json_serializable, `@JsonSerializable`, build_runner, `.g.dart`, `.freezed.dart` files.
- `context.read` inside Widgets.
- `dart analyze` warnings or errors left unresolved.
- `BlocProvider` inside Views, Sections, or Widgets — router only.
- `MultiBlocProvider` wrapping the whole app for feature-specific cubits.
- Hex color literals (`Color(0x...)`) in feature code.

---

## 16. General

- When creating new features, always create the full folder structure (cubit, data, di,
  router, presentation).
- Each presentation section type has its own file:
  `feature_appbar_section.dart`, `feature_body_section.dart`, `feature_fab_section.dart`.
- Write code like a Senior Flutter Engineer: Clean, Scalable, and Maintainable.
- **When a convention changes during work, or a rule contradicts the code, update the
  relevant `.agents/rules/*.md` (and the corresponding skill) in the same change — a stale
  rule is a bug.**