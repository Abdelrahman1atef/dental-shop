import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:infinite_scroll_pagination/infinite_scroll_pagination.dart';
import 'package:skeletonizer/skeletonizer.dart';

import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import 'app_state_message.dart';

/// Builds the unified [PagedChildBuilderDelegate].
///
/// Prefer `StateBuilderPaginated`, which passes the controller once and wires
/// this up for you. Use this directly only for layouts `StateBuilderPaginated`
/// does not cover, such as `PagedGridView`.
abstract final class AppPagedDelegate {
  /// Number of skeleton rows drawn while the first page loads.
  static const int defaultSkeletonCount = 5;

  static PagedChildBuilderDelegate<ItemType> build<PageKeyType, ItemType>({
    required PagingController<PageKeyType, ItemType> controller,
    required ItemWidgetBuilder<ItemType> itemBuilder,
    Widget Function(int index)? skeletonItemBuilder,
    int skeletonCount = defaultSkeletonCount,
    EdgeInsetsGeometry? skeletonPadding,
    WidgetBuilder? firstPageLoading,
    String? emptyTitle,
    String? emptySubtitle,
    String? emptyImageKey,
    IconData? emptyIcon,
    String? emptyActionLabel,
    VoidCallback? onEmptyAction,
    Color? emptyIconColor,
    Color? emptyIconBackgroundColor,
    WidgetBuilder? emptyBuilder,
    String? errorTitle,
    String? errorMessage,
    String? retryLabel,
    WidgetBuilder? errorBuilder,
    EdgeInsetsGeometry? placeholderPadding,
    bool emptyIsCard = false,
    bool errorIsCard = true,
    VoidCallback? onRetry,
  }) {
    void retry() {
      controller.refresh();
      onRetry?.call();
    }

    // `controller.error` is nullable — reading it via `?.toString()` avoids
    // rendering the literal string "null" to the user.
    String resolveError() =>
        errorMessage ??
        controller.error?.toString() ??
        LocaleKeys.errors_generic.tr();

    // Placeholders are centered and padded here, so no call site has to wrap
    // them in Center/Padding by hand.
    Widget placeholder(Widget child) {
      final padded = placeholderPadding == null
          ? child
          : Padding(padding: placeholderPadding, child: child);
      return Center(child: padded);
    }

    return PagedChildBuilderDelegate<ItemType>(
      itemBuilder: itemBuilder,

      firstPageProgressIndicatorBuilder:
          firstPageLoading ??
          (skeletonItemBuilder == null
              ? null
              : (context) {
                  final column = Column(
                    mainAxisSize: MainAxisSize.min,
                    children: List.generate(skeletonCount, skeletonItemBuilder),
                  );
                  return Skeletonizer(
                    enabled: true,
                    child: skeletonPadding == null
                        ? column
                        : Padding(padding: skeletonPadding, child: column),
                  );
                }),

      newPageProgressIndicatorBuilder: (context) => Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 16),
          child: CircularProgressIndicator(color: AppColors.primary),
        ),
      ),

      firstPageErrorIndicatorBuilder: (context) =>
          errorBuilder?.call(context) ??
          placeholder(
            AppStateMessage.error(
              title: errorTitle,
              message: resolveError(),
              buttonLabel: retryLabel,
              onRetry: retry,
              isCard: errorIsCard,
            ),
          ),

      // A failed *next* page must not wipe the rows already on screen, so this
      // stays a compact inline retry rather than a full placeholder.
      newPageErrorIndicatorBuilder: (context) => Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 16),
          child: TextButton.icon(
            onPressed: retry,
            icon: const Icon(Icons.refresh_rounded, size: 18),
            label: Text(retryLabel ?? LocaleKeys.errors_retry.tr()),
          ),
        ),
      ),

      noItemsFoundIndicatorBuilder: (context) =>
          emptyBuilder?.call(context) ??
          placeholder(
            AppStateMessage.empty(
              title: emptyTitle ?? LocaleKeys.errors_no_data.tr(),
              subtitle: emptySubtitle,
              imageKey: emptyImageKey,
              icon: emptyIcon,
              actionLabel: emptyActionLabel,
              onAction: onEmptyAction,
              iconColor: emptyIconColor,
              iconBackgroundColor: emptyIconBackgroundColor,
              isCard: emptyIsCard,
            ),
          ),
    );
  }
}
