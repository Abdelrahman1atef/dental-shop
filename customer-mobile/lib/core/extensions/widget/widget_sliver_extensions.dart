import 'package:flutter/material.dart';

import '../../theme/app_spacing.dart';

/// Wrapping a box widget so it can sit inside a `CustomScrollView`.
/// For a plain wrap use `toSliver()` from the layout extensions.
extension WidgetSliverExtensions on Widget {
  /// Wraps this widget in a `SliverToBoxAdapter` with the standard horizontal
  /// screen padding.
  SliverToBoxAdapter get sliverPadding => SliverToBoxAdapter(
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: AppSizes.s16),
      child: this,
    ),
  );
}
