# 10. Pagination Standard (Infinite Scroll Pagination)

This document defines the mandatory pattern for implementing infinite scrolling (Pagination) using the `infinite_scroll_pagination` package. **NEVER** reinvent this logic.

---

## 1. Architecture Layers

### Domain Layer (Results)
The API response is authoritative for server-backed pagination. S02 list responses expose `current_page`, `per_page`, `total`, `last_page`, and `has_more`; preserve this metadata through the repository. Do not infer the last page from a short page because filtering, authorization, or a changing dataset can make row count misleading. A non-API local adapter may infer exhaustion only when its own contract explicitly defines a fixed page size and the transport supplies no pagination metadata.

### Logic Layer (Cubit)
The `Cubit` is responsible for managing the `PagingController`. Do not introduce Bloc event/state architecture; the project master rule is Cubit-only.

**Mandatory Patterns:**
1.  **Initialize**: Create the `PagingController` in the Cubit.
2.  **Listen**: Add a listener for page requests in the constructor.
3.  **Fetch**: Implement a fetch method that calls the Repository and updates the controller.
4.  **Dispose**: Always dispose of the `PagingController` in the `close()` method.

```dart
class MyCubit extends Cubit<MyState> {
  final MyRepository _repository;
  
  // 1. Initialize Controller
  final PagingController<int, MyEntity> pagingController = 
      PagingController(firstPageKey: 1);

  MyCubit(this._repository) : super(MyInitial()) {
    // 2. Add Listener
    pagingController.addPageRequestListener((pageKey) {
      _fetchPage(pageKey);
    });
  }

  // 3. Fetch Logic
  Future<void> _fetchPage(int pageKey) async {
    final result = await _repository.getItems(pageKey);
    
    result.fold(
      onSuccess: (result) {
        final items = result.data;
        if (!result.pagination.hasMore) {
          pagingController.appendLastPage(items);
        } else {
          pagingController.appendPage(items, result.pagination.currentPage + 1);
        }
      },
      onFailure: (error) {
        pagingController.error = error;
      },
    );
  }

  @override
  Future<void> close() {
    // 4. Dispose
    pagingController.dispose();
    return super.close();
  }
}
```

---

## 2. UI Layer (`PagedListView` / `PagedGridView`)
Use the widgets provided by `infinite_scroll_pagination`.

**MANDATORY: never write `PagedListView` / `PagedSliverList` / `PagedChildBuilderDelegate` by
hand.** Always use `StateBuilderPaginated<PageKeyType, ItemType>` from
`lib/core/common/widgets/state/state_builder_paginated.dart` — the pagination counterpart of
`StateBuilder`. You pass the controller **once** and describe the rows; it supplies the
first-page skeleton, the next-page spinner, the error placeholder wired to `controller.refresh()`,
an inline retry for a failed next page, and the empty placeholder — all from the unified
`AppStateMessage`.

```dart
StateBuilderPaginated<int, MyEntity>(
  controller: cubit.pagingController,
  padding: const EdgeInsets.all(16),
  itemBuilder: (context, item, index) => MyItemWidget(item: item),
  // MANDATORY: skeletonized mock rows, never a spinner, for the first page
  skeletonItems: MyEntity.mocks,
  emptyTitle: 'my_feature.no_items'.tr(),
)
```

Variants: `sliver: true` inside a `CustomScrollView`; `separatorBuilder:` for a separated list.

**Mandatory Requirements:**
1.  **Controller**: passed once, to `StateBuilderPaginated`. Never also to an inner paged widget.
2.  **ItemBuilder**: define how to render each item — once. It is reused for the skeleton.
3.  **Placeholders**: never build empty/error views by hand and never wrap them in
    `Center`/`Padding` at the call site — they are centered for you. Pass the scalars
    (`emptyTitle`, `emptySubtitle`, `emptyImageKey`, `emptyIcon`, `emptyActionLabel`,
    `onEmptyAction`, `errorTitle`, `retryLabel`, `placeholderPadding`). `emptyBuilder` /
    `errorBuilder` exist only for genuinely bespoke placeholders.
4.  **Loading & Shimmers**: (MANDATORY) the first page is always skeletonized mock widgets. Prefer
    `skeletonItems: <mock list>` — it renders the mocks through your `itemBuilder`, so the skeleton
    can never drift from the real row. Use `skeletonItemBuilder` only when the real row depends on
    neighbouring items (e.g. day-group headers), and `firstPageLoading` only for a dedicated
    `*SkeletonWidget`. Never a spinner for the first page.
5.  **Errors**: do **not** pass `errorMessage: controller.error?.toString()` — it falls back to it
    safely already. Do not pass `onRetry` unless you need work beyond `refresh()`.
6.  **Other layouts**: for a `PagedGridView` or anything `StateBuilderPaginated` does not cover, build the
    delegate with `AppPagedDelegate.build(...)` (same file) so the placeholders still come from one
    place.

---

## 3. Summary of Responsibilities
1.  **`PagingController`**: The single source of truth for the list state (items, error, next page).
2.  **`Cubit`**: The logic hub that handles the data fetching and pushes it to the controller.
3.  **`Repository`**: Returns `ApiResult<List<T>>`.

---

## 4. Best Practices
- **Page Size**: Always use `ConstantsManager.pageSize` (default 20).
- **Refresh**: Use `pagingController.refresh()` to reload the list from the first page.
- **Retry**: Use `pagingController.retryLastFailedRequest()` for error recovery.
