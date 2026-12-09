---
trigger: always_on
---

# 04. State Management with Cubit and StateStatus

> **Terminology and precedence:** despite this legacy filename, Customer Mobile uses
> Cubit only for feature state. `BlocBuilder`/`BlocListener` are Flutter widget APIs that
> can observe a Cubit; do not introduce event-driven `Bloc` classes. The master rule
> `00_global_rules.md` and `05_state_management` control any conflicting generic wording.

This document defines how to manage the application state using `flutter_bloc` and the `StateStatus` class for status tracking.

---

## 1. StateStatus & copyWith Pattern
All feature states MUST use a single state class (e.g. `MyState`) containing a `StateStatus` member to track loading/success/error/initial status, with a `copyWith` method. Sealed classes for states are NOT allowed.

**The data lives INSIDE the status.** `StateStatus<T>` is generic — put the payload in it as
`StateStatus<List<AuctionModel>> auctions` and read it as `state.auctions.data`. Never pair a bare
`StateStatus` with a separate field holding the same concern:

```dart
// WRONG — the payload is a field of its own next to a status
final StateStatus status;
final List<AuctionModel> auctions;

// RIGHT — one typed status per concern
final StateStatus<List<AuctionModel>> auctions;
```

A state may hold several statuses when it tracks several concerns (e.g. `auctions` and `submit`),
each typed with its own payload. Add a convenience getter when the UI needs a non-null default
(`List<AuctionModel> get items => auctions.data ?? const [];`).

| Status | Code / Property | Example |
| :--- | :--- | :--- |
| **`Initial`** | `StateStatus.initial()` / `isInitial` | `state.status.isInitial` |
| **`Loading`** | `StateStatus.loading()` / `isLoading` | `state.status.isLoading` |
| **`Success`** | `StateStatus.success(data)` / `isSuccess` | `state.status.isSuccess` |
| **`Error`** | `StateStatus.error(error)` / `isError` | `state.status.isError` |

---

## 2. UI Integration (The V-S-W Standard)

### State Flag Handling

**MANDATORY: never hand-roll the `isLoading` / `isError` / `isSuccess` ladder.** Every
`StateStatus` is rendered through `StateBuilder<T>`
(`lib/core/common/widgets/state/state_builder.dart`), which covers initial, loading, error,
success **and** the "loaded but empty" case in one place. See
`.agents/rules/07_core_widgets_design_system.md` for the full parameter guide.

```dart
BlocBuilder<MyCubit, MyState>(
  builder: (context, state) => StateBuilder<MyData>(
    status: state.status,
    // MANDATORY: keep the feature's skeleton — the default spinner is only a fallback
    loading: const MySkeletonWidget(),
    onRetry: context.read<MyCubit>().getData,
    emptyTitle: AppStrings.noItems.tr(),
    builder: (context, data) => SuccessWidget(data: data),
  ),
)
```

Error and empty placeholders come from `AppStateMessage` automatically — do not build them by
hand, and do not use the deprecated `AppErrorWidget` / `EmptyWidget` / `CustomEmptyState`.

Action statuses (submit, pay, cancel, send) are the exception: they stay on
`CustomButton(isLoading: state.submitStatus.isLoading)` plus a `BlocListener` for
snackbars/navigation, and must not go through `StateBuilder`.

---

## 3. Mandatory Developer Rules

### Architecture & Naming
- **State Status**: State files should be named `feature_states.dart` (plural) and contain a single state class with a `copyWith` method and one or more `StateStatus` fields from `lib/core/base/state_status.dart`.
- **Cubit Usage**: Use `Cubit` for most features unless complex event streams are required.
- **Initial Fetching**: Call data methods in the Cubit constructor or via the cascade operator `..` in `BlocProvider.create`.
- **Single File Principle**: Every Cubit and its States MUST reside in separate files.

### Logic & Error Handling
- **ApiResult**: (MANDATORY) Use `ApiResult` from `core/network/interfaces/api_result.dart` to handle data flow.
- **Repository Pattern**: Cubits call repositories, which return `ApiResult`.
- **No try/catch**: Use `.fold()` on `ApiResult` to handle success and failure.
- **Skeletonizer Loading**: (MANDATORY) When loading features or list views, always use `Skeletonizer` to render skeletonized versions of actual content widgets instead of a generic `CircularProgressIndicator` or raw loading spinner.

### Pagination (Infinite Scroll)
- **PagingController**: Use `PagingController` from `infinite_scroll_pagination` inside the Cubit.
- **Initialization**: Initialize it with `firstPageKey: 1`.
- **Lifecycle**: **CRITICAL**: Always `dispose()` the `PagingController` in the Cubit's `close()` method.
- **Data Flow**: The fetch method calls the repository, then uses `appendPage` or `appendLastPage` on the controller based on the result.
- **State Integration**: The Cubit often manages the `PagingController` directly, and the UI listens to its `addPageRequestListener`.
 
 ---
 
## 4. Efficiency & Performance
- **BlocSelector**: (RECOMMENDED) Use `BlocSelector` for building specific parts of the UI that only depend on a sub-property of the state, avoiding unnecessary rebuilds.
- **Logic Placement**: No heavy logic in `build()`. Keep the UI purely for presentation.
