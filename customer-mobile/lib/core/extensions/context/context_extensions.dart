import 'package:flutter/material.dart';

import '../../theme/app_spacing.dart';

/// Shorthand access to `MediaQuery` and `Theme` from a `BuildContext`.
///
/// Always prefer these over `MediaQuery.of(context).size.height` and friends.
extension ContextExtensions on BuildContext {
  // === Size ===
  double get height => MediaQuery.sizeOf(this).height;
  double get width => MediaQuery.sizeOf(this).width;

  // === Theme ===
  ThemeData get theme => Theme.of(this);
  TextTheme get textTheme => Theme.of(this).textTheme;
  ColorScheme get colorScheme => Theme.of(this).colorScheme;
  bool get isDark => Theme.of(this).brightness == Brightness.dark;
  bool get isLight => Theme.of(this).brightness == Brightness.light;

  // === Insets ===
  /// Device bottom safe area plus the app's standard bottom spacing.
  double get bottomPadding =>
      MediaQuery.paddingOf(this).bottom + AppSizes.screenBottomPadding;

  /// Device bottom safe area only.
  double get safeBottomPadding => MediaQuery.paddingOf(this).bottom;
}
