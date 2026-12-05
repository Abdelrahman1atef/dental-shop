# 07. Core Widgets and Design System

This document defines the mandatory core widgets in `lib/core/common/widgets/` to maintain visual consistency.

---

## 1. General Principles
- **Project Widgets First**: Never use standard Flutter widgets (ElevatedButton, TextField, etc.) if a project-specific version exists.
- **Consistency**: Use these widgets to ensure the "AlMasader" design language is applied correctly.
- **Strict Enforcement**: NEVER use colors outside the predefined palette or change design constants unless explicitly requested. Ask clarifying questions before any design-system-level changes.

---

## 2. Widget Categories

### Typography & Headers
- **`SectionHeader`**: Standard header for sections with "View All" action.
- **Text Styles**: Use `AppStyles` (from `app_typography.dart`) via `context.textTheme`.

### Actions
- **`CustomButton`**: Primary action button. Supports loading, outline, and gradient types.
  Variants: `CustomButtonVariant.primary`, `.secondary`, `.outline`, `.ghost`, `.danger`.
- **`AppBottomNavigationBar`**: Custom bottom nav bar.

### Input Fields
- **`CustomTextField`**: Standard text input field. Supports prefixes, suffixes, and validation.

### Design Elements
- **`AppGlassContainer`**: Base glass container for blur effects.
- **`AppGlassCard`**: Styled glass card for list items.
- **`CustomImage`**: (MANDATORY) Wrapper for all image handling (Network or Local). Use `isNetwork: false` for local assets retrieved via the `Photo` extension.

### Feedback & States (MANDATORY)

Two widgets, in `lib/core/common/widgets/state/`, cover every non-content state in the app.
Nothing else may be used, and no feature may hand-roll its own placeholder.

- **`StateBuilder<T>`** (`state_builder.dart`) — **the only way to render a
  `StateStatus<T>` into UI.** The class is declared as `StateBuilder<T>`; the file also
  exports `typedef StateBuilder<T> = StateBuilder<T>`, so both spellings compile and
  mean the same widget. Prefer `StateBuilder<T>` in new code.
  A section must never write
  `if (status.isLoading) ... else if (status.isError) ...` by hand. It resolves all four statuses
  plus the "loaded but empty" case (null data, empty `Iterable`/`Map`, or a custom `isEmpty`
  predicate):

  ```dart
  BlocBuilder<WalletCubit, WalletState>(
    builder: (context, state) => StateBuilder<List<Transaction>>(
      status: state.transactions,
      onRetry: context.read<WalletCubit>().getTransactions,
      loading: const WalletSkeletonWidget(),   // keep the feature's skeleton
      emptyTitle: AppStrings.noTransactions.tr(),
      builder: (context, items) => TransactionsList(items: items),
    ),
  )
  ```

  Rules when using it:
  - Always pass `loading:` when the feature already has a skeleton (`*SkeletonWidget` or
    `Skeletonizer` over a mock model). The default spinner is a fallback, not the target look.
    The idiom is to extract the body into `Widget _buildBody(context, data)` and pass
    `loading: Skeletonizer(enabled: true, child: _buildBody(context, Model.mock))`.
  - For a page holding a single nullable object, null data is a failure, not an empty list —
    pass `onEmpty: AppStateMessage.error(message: 'errors.title'.tr(), onRetry: ...)`.
  - Use `keepDataOnRefresh: true` so a pull-to-refresh (or a failed refresh) does not wipe
    content that is already on screen.
  - Action statuses (submit, pay, cancel, send) do **not** go through it — they drive
    `CustomButton(isLoading: ...)` and listener snackbars as before.
  - Paginated lists stay on `infinite_scroll_pagination`; their `PagedChildBuilderDelegate`
    error/empty builders return `AppStateMessage` directly.

- **`StateBuilderPaginated`** (`state_builder_paginated.dart`) — **the pagination counterpart of
  `StateBuilder`, and the only way to build a paginated list.** Paginated lists carry their
  states in the `PagingController`, not in a `StateStatus`, so they use this instead of
  `PagedListView` / `PagedSliverList` / `PagedChildBuilderDelegate`:

  ```dart
  StateBuilderPaginated<int, WalletTransactionModel>(
    controller: cubit.pagingController,          // passed once
    sliver: true,                                // inside a CustomScrollView
    padding: const EdgeInsets.symmetric(horizontal: 16),
    itemBuilder: (context, tx, _) => WalletTransactionTile(transaction: tx),
    skeletonItems: WalletTransactionModel.mockTransactions.take(5).toList(),
    emptyTitle: 'wallet.no_transactions'.tr(),
    emptySubtitle: 'wallet.transactions_will_appear'.tr(),
    emptyImageKey: 'empty_wallet',
  )
  ```

  It supplies, for free: the first-page skeleton, the standard next-page spinner, the first-page
  error placeholder wired to `controller.refresh()`, a compact inline retry for a failed *next*
  page (so loaded rows are never wiped), and the empty placeholder — all centered and padded.
  Rules:
  - Never write `firstPageProgressIndicatorBuilder` / `firstPageErrorIndicatorBuilder` /
    `noItemsFoundIndicatorBuilder` / `newPageProgressIndicatorBuilder` by hand again, and never
    wrap a placeholder in `Center` / `Padding` at the call site — use `placeholderPadding`.
  - Prefer `skeletonItems: <mock list>`: the mocks are rendered through your own `itemBuilder`, so
    the skeleton cannot drift from the real row. `skeletonItemBuilder` is for rows that depend on
    neighbouring items; `firstPageLoading` is for a dedicated `*SkeletonWidget`.
  - Do **not** pass `errorMessage: controller.error?.toString()` — it already falls back to it
    safely (a raw `controller.error.toString()` renders the literal string `"null"`).
  - Pass `onRetry:` only for work *beyond* `controller.refresh()`, which is always called.
  - Defaults match the app's design: empty states are plain (`emptyIsCard: false`), errors are
    raised cards (`errorIsCard: true`). Override only with a design reason.
  - `AppPagedDelegate.build(...)` (same file) is the low-level escape hatch for layouts this does
    not cover, such as `PagedGridView`.

- **Grids: `AutoHeightGridView`** (`package:auto_height_grid_view`) — (MANDATORY) every grid uses
  it. Never `GridView.count` / `GridView.builder` with a `childAspectRatio` or a `mainAxisExtent`.

  A fixed ratio is measured off one language's copy and clips the other: the app is Arabic **and**
  English, and "أتوماتيك" and "Automatic transmission" do not occupy the same box. `AutoHeightGridView`
  sizes each row to its own tallest cell, so a value that wraps grows the row instead of overflowing.

  ```dart
  AutoHeightGridView(
    itemCount: items.length,
    crossAxisCount: 3,
    crossAxisSpacing: AppSizes.s4,
    mainAxisSpacing: AppSizes.s10,
    padding: const EdgeInsets.all(AppSizes.s24),
    builder: (context, index) => MyCard(item: items[index]),
  )
  ```

  - The design's cell height goes on the **cell** as `BoxConstraints(minHeight: ...)` — a floor,
    never a fixed `height:`, or the auto-sizing has nothing to do.
  - Give wrapping text `maxLines: 2` rather than `1`; that is what the row growth is for.
  - It is a `ListView` underneath, so `physics`, `controller`, `shrinkWrap` and `padding` behave
    as usual and it composes with `RefreshIndicator`. Inside a `SingleChildScrollView`, pass
    `shrinkWrap: true` + `physics: NeverScrollableScrollPhysics()` as with any nested list.
  - **Never pass `rowCrossAxisAlignment: CrossAxisAlignment.stretch`.** Each row is a `Row` inside
    that vertical `ListView`, so its cross axis is *unbounded* height — `stretch` asks the cells to
    be infinitely tall and throws `RenderBox was not laid out`. Leave the default (`start`); to make
    cells in a row look even, give them a shared `minHeight` instead.

- **`AppStateMessage`** (`app_state_message.dart`) — the single placeholder visual, used through
  `AppStateMessage.error(...)` and `AppStateMessage.empty(...)`. `StateBuilder` and
  `AppPagedDelegate` render it for you; you rarely need to call it directly.

  The look, straight from the design: a large thin-stroke glyph (80dp, `AppStateMessage.defaultIconSize`)
  in the state's accent — `AppColors.textSecondary` for empty, `AppColors.error` for error —
  then `AppSizes.s20`, then one calm line of `AppStyles.s18Regular` (muted for empty, primary
  for error), an optional `s14Regular` secondary subtitle, and a pill `CustomButton` action.

  - **No badge by default.** The glyph stands on its own. Pass `iconBackgroundColor` to get the
    legacy tinted disc back — that is the only thing that switches the badge on.
  - **`iconSize`** overrides the illustration's side.
  - **`imageKey`** renders `assets/icons/<key>.svg` as the glyph, tinted with the accent —
    that is how a feature supplies its own illustration (`emptyImageKey:` on
    `StateBuilder` / `StateBuilderPaginated` reaches it).
  - **`isCard: true`** wraps the content in `AppColors.surface` + `AppColors.border` at
    `AppSizes.r16`. There is no white fill and no drop shadow — the palette is dark.
  - Every parameter that existed before the restyle still exists and still means the same
    thing; `iconSize` is the only addition.

- `AppErrorWidget`, `EmptyWidget` and `CustomEmptyState` are **deprecated** wrappers kept only for
  backwards compatibility. They have zero call sites — never introduce a new one.

- **`RequireAuth`** (`common/widgets/auth/require_auth.dart`) — (MANDATORY) **the single place the
  "you must sign in" rule lives.** The SRS closes most of the app to a guest: a visitor browses
  auctions and reads details, nothing more. Never re-implement that check in a feature.

  A protected screen wraps its content once, in its route:

  ```dart
  GoRoute(
    path: MyOrdersRoutes.myOrders,
    builder: (context, state) => const RequireAuth(child: MyOrdersView()),
  )
  ```

  - A screen rendered as a **bottom-navigation tab** has no `GoRoute`, so it wraps itself in its own
    view and passes `wrapInScreen: true` (the gate then supplies the `Scaffold`).
  - It listens to `UserSession.authNotifier`, so signing in swaps the gate for the real screen with
    no navigation.
  - Do **not** add a second `UserSession.isAuthenticated` check inside a gated screen — being built
    already means there is a session. Guest checks stay only on screens that are *partly* open, like
    home and the auction details.
  - `RequireAuthBottomSheet` (`common/widgets/sheets/`) is the other half of the pair: use it for a
    single gated **action** on an otherwise public screen; use `RequireAuth` for a whole gated
    **screen**.

- **`AppAuthRequiredWidget`**: View for when authentication is needed.

### Pagination
- **`PagedListView/PagedGridView`**: Use from `infinite_scroll_pagination` for all lists/grids requiring pagination.

---

### Bottom sheets (MANDATORY)

**Every bottom sheet in the app is the core one. A feature never draws its own panel and never
calls `showModalBottomSheet` itself.** Two pieces, always used together:

- **`Alerts.bottomSheet<T>(context, child: ...)`** (`core/services/alerts.dart`) — how a sheet is
  *opened*. It owns `useRootNavigator: true`, the barrier, the drag handle and the scroll
  behaviour, and it returns the sheet's result. A raw `showModalBottomSheet` in a feature is a bug.
- **`AppSheet`** (`core/common/widgets/sheets/app_sheet.dart`) — the panel the content is *drawn
  on*: `AppColors.surface`, a 24dp top radius, 24dp sides, 32dp top, `24 + safeBottom` at the
  bottom, **full screen width**, and a height cap so a long sheet scrolls instead of running past
  the top of the screen. Never put a `width:` on a sheet's own content — the panel is already
  full-bleed, and `Alerts.bottomSheet` lifts Material 3's 640dp cap so it stays that way on a
  tablet.
  Pass `maxHeightFactor` to lower the cap (a picker usually wants `0.7`); never re-create the
  `Container` + `BoxDecoration` + padding by hand.

```dart
// opening it — in the section
Alerts.bottomSheet<bool>(
  context,
  isShape: false,
  backgroundColor: AppColors.transparent,   // AppSheet paints the surface itself
  child: const MyConfirmationSheet(),
);

// the body — its own widget class, in its own file (rule 03)
class MyConfirmationSheet extends StatelessWidget {
  @override
  Widget build(BuildContext context) =>
      AppSheet(child: Column(mainAxisSize: MainAxisSize.min, children: [...]));
}
```

Closing a sheet that returns a value uses `Navigator.of(context, rootNavigator: true).pop(value)`,
**not** `context.pop()` — the sheet rides the root navigator, so `context.pop()` would close the
screen underneath it instead.

`AppActionBottomSheet` (same folder) is an older confirm/cancel sheet with light-theme colours and
zero call sites — do not introduce a new one.

---

### 3. Specialized Layouts
- **`CustomAppBar`**: Standard app bar with leading/trailing support.

---

## 4. Usage Rules
- **Spacing**: Always combine these widgets with `.ph` and `.pw` for spacing.
- **Theming**: These widgets are already hooked into `context.theme`. Avoid passing raw colors.
