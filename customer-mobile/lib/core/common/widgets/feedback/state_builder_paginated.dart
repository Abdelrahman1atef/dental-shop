import 'package:flutter/material.dart';
import 'package:infinite_scroll_pagination/infinite_scroll_pagination.dart';

import 'app_paged_delegate.dart';

/// The pagination counterpart of `StateBuilder`: a paginated list with
/// the app's unified skeleton / spinner / error / empty states already wired
/// in.
///
/// A feature passes the controller **once** and describes its rows — nothing
/// else. No `PagedChildBuilderDelegate`, no `Skeletonizer(Column(...))`, no
/// `Center(AppStateMessage.empty(...))`, no retry plumbing.
///
/// ```dart
/// AppPagedList<int, ItemModel>(
///   controller: cubit.pagingController,
///   padding: const EdgeInsets.all(16),
///   itemBuilder: (context, tx, _) => ItemTile(item: tx),
///   skeletonItems: ItemModel.mock,
///   emptyTitle: LocaleKeys.errors_no_data.tr(),
///   emptyImageKey: 'empty',
/// )
/// ```
///
/// Use `sliver: true` inside a `CustomScrollView`, and pass
/// [separatorBuilder] for a separated list. For a grid — or any layout this
/// does not cover — build the delegate directly with [AppPagedDelegate.build]
/// so the placeholders still come from one place.
class StateBuilderPaginated<PageKeyType, ItemType> extends StatelessWidget {
  const StateBuilderPaginated({
    super.key,
    required this.controller,
    required this.itemBuilder,
    this.sliver = false,
    this.separatorBuilder,
    this.padding,
    this.physics,
    this.shrinkWrap = false,
    this.reverse = false,
    this.skeletonItems,
    this.skeletonItemBuilder,
    this.skeletonCount = AppPagedDelegate.defaultSkeletonCount,
    this.skeletonPadding,
    this.firstPageLoading,
    this.emptyTitle,
    this.emptySubtitle,
    this.emptyImageKey,
    this.emptyIcon,
    this.emptyActionLabel,
    this.onEmptyAction,
    this.emptyIconColor,
    this.emptyIconBackgroundColor,
    this.emptyBuilder,
    this.errorTitle,
    this.errorMessage,
    this.retryLabel,
    this.errorBuilder,
    this.placeholderPadding,
    this.emptyIsCard = false,
    this.errorIsCard = true,
    this.onRetry,
  });

  final PagingController<PageKeyType, ItemType> controller;
  final ItemWidgetBuilder<ItemType> itemBuilder;

  /// Renders as a sliver, for use inside a `CustomScrollView`.
  final bool sliver;

  /// Makes it a separated list.
  final IndexedWidgetBuilder? separatorBuilder;

  final EdgeInsetsGeometry? padding;
  final ScrollPhysics? physics;
  final bool shrinkWrap;
  final bool reverse;

  /// Mock rows for the first-page skeleton, rendered through [itemBuilder] so
  /// the skeleton is the real row shape — no duplicated tile code. Prefer this
  /// over [skeletonItemBuilder].
  final List<ItemType>? skeletonItems;

  /// Escape hatch for when the skeleton row differs from the real row (e.g.
  /// [itemBuilder] reads neighbouring items to draw section headers).
  final Widget Function(int index)? skeletonItemBuilder;

  /// Row count when using [skeletonItemBuilder]. With [skeletonItems] the list
  /// length wins.
  final int skeletonCount;

  /// Padding around the whole skeleton block. Defaults to [padding].
  final EdgeInsetsGeometry? skeletonPadding;

  /// Full replacement for the first-page loading UI, for features with a
  /// dedicated `*SkeletonWidget`. Wins over the skeleton parameters.
  final WidgetBuilder? firstPageLoading;

  final String? emptyTitle;
  final String? emptySubtitle;
  final String? emptyImageKey;
  final IconData? emptyIcon;
  final String? emptyActionLabel;
  final VoidCallback? onEmptyAction;
  final Color? emptyIconColor;
  final Color? emptyIconBackgroundColor;
  final WidgetBuilder? emptyBuilder;

  final String? errorTitle;
  final String? errorMessage;
  final String? retryLabel;
  final WidgetBuilder? errorBuilder;

  /// Padding around the error/empty placeholders, which are centered already.
  final EdgeInsetsGeometry? placeholderPadding;

  /// Empty states read as part of the page, errors read as a raised card —
  /// the app-wide defaults, so call sites normally leave both alone.
  final bool emptyIsCard;
  final bool errorIsCard;

  /// Extra work on retry. [controller.refresh] is always called for you.
  final VoidCallback? onRetry;

  PagedChildBuilderDelegate<ItemType> _delegate(BuildContext context) {
    return AppPagedDelegate.build<PageKeyType, ItemType>(
      controller: controller,
      itemBuilder: itemBuilder,
      skeletonItemBuilder:
          skeletonItemBuilder ??
          (skeletonItems == null
              ? null
              : (i) => itemBuilder(context, skeletonItems![i], i)),
      skeletonCount: skeletonItems?.length ?? skeletonCount,
      skeletonPadding: skeletonPadding ?? padding,
      firstPageLoading: firstPageLoading,
      emptyTitle: emptyTitle,
      emptySubtitle: emptySubtitle,
      emptyImageKey: emptyImageKey,
      emptyIcon: emptyIcon,
      emptyActionLabel: emptyActionLabel,
      onEmptyAction: onEmptyAction,
      emptyIconColor: emptyIconColor,
      emptyIconBackgroundColor: emptyIconBackgroundColor,
      emptyBuilder: emptyBuilder,
      errorTitle: errorTitle,
      errorMessage: errorMessage,
      retryLabel: retryLabel,
      errorBuilder: errorBuilder,
      placeholderPadding: placeholderPadding,
      emptyIsCard: emptyIsCard,
      errorIsCard: errorIsCard,
      onRetry: onRetry,
    );
  }

  @override
  Widget build(BuildContext context) {
    final delegate = _delegate(context);

    if (sliver) {
      final list = separatorBuilder == null
          ? PagedSliverList<PageKeyType, ItemType>(
              pagingController: controller,
              builderDelegate: delegate,
            )
          : PagedSliverList<PageKeyType, ItemType>.separated(
              pagingController: controller,
              builderDelegate: delegate,
              separatorBuilder: separatorBuilder!,
            );
      // A sliver takes its padding from a SliverPadding, not a padding arg.
      return padding == null
          ? list
          : SliverPadding(padding: padding!, sliver: list);
    }

    if (separatorBuilder == null) {
      return PagedListView<PageKeyType, ItemType>(
        pagingController: controller,
        builderDelegate: delegate,
        padding: padding,
        physics: physics,
        shrinkWrap: shrinkWrap,
        reverse: reverse,
      );
    }

    return PagedListView<PageKeyType, ItemType>.separated(
      pagingController: controller,
      builderDelegate: delegate,
      separatorBuilder: separatorBuilder!,
      padding: padding,
      physics: physics,
      shrinkWrap: shrinkWrap,
      reverse: reverse,
    );
  }
}
